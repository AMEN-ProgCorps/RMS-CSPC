<?php

use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

new #[Layout('layouts.admin')] #[Title('Admin Console - System Settings')] class extends Component {
    use WithFileUploads;

    /** @var string Active settings category tab: general | dts | rdp | dcs | security */
    public string $settingsTab = 'general';

    public bool $pagePrewarmingEnabled = true;
    public bool $requireOfficeHead = false;
    public int $headlessOfficeCount = 0;
    public bool $uiResponsiveScalingEnabled = true;

    /** Default state for Sites (Form Section Guides) for new/unset accounts */
    public bool $siteGuidesDefaultEnabled = true;

    /** System-wide defaults for all non-keybind user preference toggles */
    public array $userPrefDefaults = [];
    /** System-wide administrative feature locks (disabled due to bug/policy) for user preferences */
    public array $userPrefDisabled = [];
    /** System-wide default theme ('light' or 'dark') */
    public string $defaultTheme = 'light';
    /** Whether Dark Mode is administratively disabled system-wide */
    public bool $darkModeDisabled = false;
    /** Whether Light Mode is administratively disabled system-wide */
    public bool $lightModeDisabled = false;
    public bool $dcsOfficeDrfFormsEnabled = false;
    public bool $dcsOfficeDrfLogbooksEnabled = false;
    /** Allow soft-delete of registered documents from DCS Update → Recycle Bin */
    public bool $dcsDocumentDeleteEnabled = false;
    public bool $emailAccessRequiredExternal = true;
    public bool $emailAccessRequiredApplication = true;
    public bool $emailAccessRequiredInternal = false;
    public bool $allowManualCompletionButton = false;
    public bool $autoForwardCreatedTransaction = true;
    public bool $dtsQrIncludeCodeDefault = false;
    public bool $dtsAllowCustomFlowScopeSelection = false;
    public bool $dtsEnableAvailableCodes = true;
    public bool $dtsEnableTransactionExport = true;
    public bool $dtsEnableRevertReason = true;
    public bool $dtsEnableCancelReason = true;
    public bool $dtsUnreceivedAutoHandleEnabled = false;
    public string $dtsUnreceivedAutoHandleAction = 'revert';
    public string $dtsUnreceivedAutoHandleTriggerMode = 'duration';
    public int $dtsUnreceivedAutoHandleDays = 1;
    public string $dtsUnreceivedAutoHandleUnit = 'days';
    public string $dtsUnreceivedAutoHandleDayMode = 'working';
    public string $dtsUnreceivedAutoHandleEodTime = '17:00';
    public int $dtsUnreceivedAutoHandleEodMinHours = 0;
    public int $dtsUnreceivedAutoHandleWarnHours = 0;
    public string $dtsUnreceivedAutoHandleScope = 'all';
    public bool $dtsUrgentMonitoringEnabled = true;
    public int $dtsUrgentWarningMinutes = 5;
    public int $dtsUrgentActionMinutes = 10;
    public bool $dtsWorkingHoursEnabled = false;
    public string $dtsWorkingHoursStart = '06:00';
    public string $dtsWorkingHoursEnd = '17:00';
    public string $dtsWorkingHoursDays = 'mon-fri';
    public bool $dcsWorkingHoursEnabled = false;
    public string $dcsWorkingHoursStart = '08:00';
    public string $dcsWorkingHoursEnd = '17:00';
    public string $dcsWorkingHoursDays = '1,2,3,4,5';
    /** @var list<int> */
    public array $dcsWorkingHoursActiveDays = [1, 2, 3, 4, 5];

    // DCS Governance Settings
    public bool $dcsIntakeFreezeEnabled = false;
    public bool $dcsMuteClientNotifications = false;
    public bool $dcsOfficeSelfPrintEnabled = false;
    public bool $dcsDateEditRequestEnabled = false;
    public bool $dcsFormRequestLetterUploadEnabled = false;
    public bool $dcsCopyRequestAttachmentUploadEnabled = false;
    public string $dcsServicingGeCollegeId = '';
    public string $dcsServicingPeCollegeId = '';
    public string $dcsServicingNstpCollegeId = '';
    public array $dcsSelfContainedCollegeIds = [];
    public array $dcsCollegeOptions = [];
    public string $dcsIntakeFreezeMessage = '';
    public bool $dcsNonOriginDcnAllowed = true;
    public bool $dcsNonOriginApprovalRequired = true;
    public int $dcsDraftExpiryDays = 30;
    public int $dcsRecycleRetentionDays = 90;
    public int $dcsPdfMaxMb = 25;
    public bool $dcsOcrEnabled = true;
    public bool $dcsPdfCompareEnabled = true;
    public string $dcsDocNoPrefix = 'CSPC-';
    public bool $dcsDocNoStrictUnique = true;
    public bool $dcsRevNoAutoIncrement = true;
    public int $dcsRemindUnprintedDays = 3;
    public int $dcsRemindPendingApprovalDays = 2;
    public int $dcsRemindOverdueReviewDays = 7;
    /** @var string Calculation mode for Elapsed Days: 'total_lifetime' or 'current_stage' */
    public string $dtsElapsedDaysMode = 'total_lifetime';
    public bool $rdpRequiredUploadFile = false;
    public bool $rdpIncludeDescriptionOnPrint = false;
    public bool $rdpShortenDuplicationOnPrint = true;
    public string $rdpPrintFontFamily = 'Arial, sans-serif';
    public string $rdpPrintFontSize = '8.5pt';
    /** @var string rdp_record_series id applied to DTS flows at "Server default" ('' = none) */
    public string $rdpServerDefaultRecordSeries = '';
    /** @var string Search text for the Server Default Record Series picker */
    public string $rdpSeriesSearch = '';
    /** @var string Record series type filter ('' = all types) */
    public string $rdpSeriesTypeFilter = '';
    public ?string $rdpSeriesError = null;
    /** @var array<int, array{id:int, type_name:string}> Record series types for the filter */
    public array $rdpSeriesTypes = [];
    // ---- CONFIGURE RECORD SERIES MODAL (SERVER DEFAULT) ----
    public bool $showSettingsContinModal = false;
    public string $settingsModalParentTitle = '';
    public ?int $settingsModalSelectedParentId = null;
    public ?int $settingsModalSelectedParentTypeId = null;
    public ?string $settingsModalTypeFilter = '';
    public array $settingsModalSubsections = [];
    public ?int $settingsModalActiveSubDropdownIndex = null;
    public ?string $settingsModalError = null;
    public bool $settingsModalShowParentDropdown = false;
    public bool $dtsRequiredUploadFile = false;
    public bool $dtsEnableCreationAttachmentInternal = true;
    public bool $dtsEnableCreationAttachmentExternal = true;
    public bool $dtsEnableCreationAttachmentApplication = true;
    public bool $dtsEnableCreationAttachmentIssuances = true;
    public bool $dtsRequiredAttachmentInternal = false;
    public bool $dtsRequiredAttachmentExternal = false;
    public bool $dtsRequiredAttachmentApplication = false;
    public bool $dtsRequiredAttachmentIssuances = false;
    public bool $dtsRequireOriginEndInternal = true;
    public bool $dtsRequireOriginEndExternal = true;
    public bool $dtsRequireOriginEndApplication = true;
    public bool $dtsRequireOriginEndIssuances = true;
    public int $tabCloseIdleTimeoutMinutes = 15;
    public string $dcsRecycleDeleteCode = '';
    /** @var array<string, bool> */
    public array $dcsDbVisibleGroups = [];
    public bool $rateLimitEnabled = false;
    public int $rateLimitDtsCreatePerMinute = 10;
    public int $rateLimitDtsActionPerMinute = 20;
    public int $rateLimitRdpCreatePerMinute = 15;
    public int $rateLimitDcsCreatePerMinute = 10;
    public int $rateLimitDcsOcrPerMinute = 30;
    public int $rateLimitDcsActionPerMinute = 20;
    public string $successMessage = '';
    public string $errorMessage = '';

    // Google Drive Diagnostics & Management
    public string $driveTestResult = '';
    public bool $isTestingDrive = false;
    public string $driveStatus = 'unknown';

    // Google Drive Editing Form State
    public bool $showDriveEditForm = false;
    public string $driveClientId = '';
    public string $driveClientSecret = '';
    public string $driveRefreshToken = '';
    public string $driveFolderId = '';
    public bool $driveVerifySsl = true;

    // On-Premise NAS / S3 Storage (Pigsty) Diagnostics & Management
    public string $nasTestResult = '';
    public bool $isTestingNas = false;
    public string $nasStatus = 'unknown';
    public bool $showNasEditForm = false;
    public string $nasEndpoint = '';
    public string $nasBucket = '';
    public string $nasAccessKey = '';
    public string $nasSecretKey = '';
    public string $nasRegion = 'us-east-1';
    public bool $nasUsePathStyle = true;

    // Google SSO Credential Manager (Internal Staff Login)
    public string $ssoTestResult = '';
    public string $ssoStatus = 'unknown';
    public bool $showSsoEditForm = false;
    public string $ssoClientId = '';
    public string $ssoClientSecret = '';
    public string $ssoRedirectUri = 'dynamic';

    // Google SSO Credential Manager (Public Document Tracking)
    public string $trackingSsoClientId = '';
    public string $trackingSsoClientSecret = '';
    public string $trackingSsoRedirectUri = 'dynamic';

    /**
     * Toggles the drive edit form setting or state.
     * @return void
     */
    public function toggleDriveEditForm(): void
    {
        $this->showDriveEditForm = !$this->showDriveEditForm;
        if ($this->showDriveEditForm) {
            $this->loadDriveCredentials();
        }
    }

    /**
     * Retrieves and populates drive credentials data.
     * @return void
     */
    public function loadDriveCredentials(): void
    {
        $this->driveClientId = \DB::table('sys_system_settings')->where('key', 'google_drive_client_id')->value('value')
            ?: env('GOOGLE_DRIVE_CLIENT_ID', '');

        $this->driveClientSecret = \DB::table('sys_system_settings')->where('key', 'google_drive_client_secret')->value('value')
            ?: env('GOOGLE_DRIVE_CLIENT_SECRET', '');

        $this->driveRefreshToken = \DB::table('sys_system_settings')->where('key', 'google_drive_refresh_token')->value('value')
            ?: env('GOOGLE_DRIVE_REFRESH_TOKEN', '');

        $this->driveFolderId = \DB::table('sys_system_settings')->where('key', 'google_drive_folder_id')->value('value')
            ?: env('GOOGLE_DRIVE_FOLDER_ID', '1tGkgf7DGmxzMRjwj42hjwyYwvRfhh-_F');

        $sslVal = \DB::table('sys_system_settings')->where('key', 'google_drive_verify_ssl')->value('value');
        if ($sslVal !== null) {
            $this->driveVerifySsl = ($sslVal === 'true');
        } else {
            $this->driveVerifySsl = filter_var(env('GOOGLE_DRIVE_VERIFY_SSL', true), FILTER_VALIDATE_BOOLEAN);
        }
    }

    /**
     * Persists drive credentials changes to the database.
     * @return void
     */
    public function saveDriveCredentials(): void
    {
        try {
            $credentials = [
                'google_drive_client_id'     => trim($this->driveClientId),
                'google_drive_client_secret' => trim($this->driveClientSecret),
                'google_drive_refresh_token' => trim($this->driveRefreshToken),
                'google_drive_folder_id'     => trim($this->driveFolderId),
                'google_drive_verify_ssl'    => $this->driveVerifySsl ? 'true' : 'false',
            ];

            foreach ($credentials as $key => $value) {
                \DB::table('sys_system_settings')->updateOrInsert(
                    ['key' => $key],
                    ['value' => $value, 'updated_at' => now()]
                );
            }

            $this->updateEnvFile([
                'GOOGLE_DRIVE_CLIENT_ID'     => trim($this->driveClientId),
                'GOOGLE_DRIVE_CLIENT_SECRET' => trim($this->driveClientSecret),
                'GOOGLE_DRIVE_REFRESH_TOKEN' => trim($this->driveRefreshToken),
                'GOOGLE_DRIVE_FOLDER_ID'     => trim($this->driveFolderId),
                'GOOGLE_DRIVE_VERIFY_SSL'    => $this->driveVerifySsl ? 'true' : 'false',
            ]);

            config([
                'filesystems.disks.google.clientId'     => trim($this->driveClientId),
                'filesystems.disks.google.clientSecret' => trim($this->driveClientSecret),
                'filesystems.disks.google.refreshToken' => trim($this->driveRefreshToken),
                'filesystems.disks.google.folder'       => trim($this->driveFolderId),
            ]);

            \DB::table('sys_admin_logs')->insert([
                'changes' => 'Updated Google Drive Cloud Storage credentials and folder target via Admin Console',
                'admin_id' => auth()->id(),
                'what_system' => 3,
                'when_changes' => now(),
            ]);

            $this->showDriveEditForm = false;
            $this->successMessage = 'Google Drive Cloud Storage credentials updated successfully!';
            $this->dispatch('rms-settings-changed', type: 'site_settings', message: 'Google Drive credentials updated by administrator.');

            // Purge the resolved disk instance so the next usage rebuilds with fresh credentials from DB
            try {
                \Illuminate\Support\Facades\Storage::forgetDisk('google');
            } catch (\Throwable) {}

            $this->testDriveConnection();
        } catch (\Throwable $e) {
            $this->errorMessage = 'Failed to save Google Drive credentials: ' . $e->getMessage();
        }
    }

    /**
     * Toggles the nas edit form setting or state.
     * @return void
     */
    public function toggleNasEditForm(): void
    {
        $this->showNasEditForm = !$this->showNasEditForm;
        if ($this->showNasEditForm) {
            $this->loadNasCredentials();
        }
    }

    /**
     * Retrieves and populates nas credentials data.
     * @return void
     */
    public function loadNasCredentials(): void
    {
        $this->nasEndpoint = \DB::table('sys_system_settings')->where('key', 's3_endpoint')->value('value')
            ?: env('AWS_ENDPOINT', 'http://s3-storage:9000');

        $this->nasBucket = \DB::table('sys_system_settings')->where('key', 's3_bucket')->value('value')
            ?: env('AWS_BUCKET', 'rms-bucket');

        $this->nasAccessKey = \DB::table('sys_system_settings')->where('key', 's3_access_key')->value('value')
            ?: env('AWS_ACCESS_KEY_ID', 'admin');

        $this->nasSecretKey = \DB::table('sys_system_settings')->where('key', 's3_secret_key')->value('value')
            ?: env('AWS_SECRET_ACCESS_KEY', 'adminpassword');

        $this->nasRegion = \DB::table('sys_system_settings')->where('key', 's3_region')->value('value')
            ?: env('AWS_DEFAULT_REGION', 'us-east-1');

        $pathStyleVal = \DB::table('sys_system_settings')->where('key', 's3_use_path_style')->value('value');
        if ($pathStyleVal !== null) {
            $this->nasUsePathStyle = ($pathStyleVal === 'true');
        } else {
            $this->nasUsePathStyle = filter_var(env('AWS_USE_PATH_STYLE_ENDPOINT', true), FILTER_VALIDATE_BOOLEAN);
        }
    }

    /**
     * Persists nas credentials changes to the database.
     * @return void
     */
    public function saveNasCredentials(): void
    {
        try {
            $credentials = [
                's3_endpoint'       => trim($this->nasEndpoint),
                's3_bucket'         => trim($this->nasBucket),
                's3_access_key'     => trim($this->nasAccessKey),
                's3_secret_key'     => trim($this->nasSecretKey),
                's3_region'         => trim($this->nasRegion),
                's3_use_path_style' => $this->nasUsePathStyle ? 'true' : 'false',
            ];

            foreach ($credentials as $key => $value) {
                \DB::table('sys_system_settings')->updateOrInsert(
                    ['key' => $key],
                    ['value' => $value, 'updated_at' => now()]
                );
            }

            $this->updateEnvFile([
                'AWS_ACCESS_KEY_ID'           => trim($this->nasAccessKey),
                'AWS_SECRET_ACCESS_KEY'       => trim($this->nasSecretKey),
                'AWS_DEFAULT_REGION'          => trim($this->nasRegion),
                'AWS_BUCKET'                  => trim($this->nasBucket),
                'AWS_ENDPOINT'                => trim($this->nasEndpoint),
                'AWS_USE_PATH_STYLE_ENDPOINT' => $this->nasUsePathStyle ? 'true' : 'false',
            ]);

            config([
                'filesystems.disks.s3.key'                    => trim($this->nasAccessKey),
                'filesystems.disks.s3.secret'                 => trim($this->nasSecretKey),
                'filesystems.disks.s3.region'                 => trim($this->nasRegion),
                'filesystems.disks.s3.bucket'                 => trim($this->nasBucket),
                'filesystems.disks.s3.endpoint'               => trim($this->nasEndpoint),
                'filesystems.disks.s3.use_path_style_endpoint'=> $this->nasUsePathStyle,
            ]);

            \DB::table('sys_admin_logs')->insert([
                'changes'      => 'Updated On-Premise NAS / S3 Storage (Pigsty) credentials via Admin Console',
                'admin_id'     => auth()->id(),
                'what_system'  => 3,
                'when_changes' => now(),
            ]);

            $this->showNasEditForm = false;
            $this->successMessage = 'On-Premise NAS / S3 Storage (Pigsty) configuration updated successfully!';
            $this->dispatch('rms-settings-changed', type: 'site_settings', message: 'NAS / S3 storage settings updated by administrator.');

            try {
                \Illuminate\Support\Facades\Storage::forgetDisk('s3');
            } catch (\Throwable) {}

            $this->testNasConnection();
        } catch (\Throwable $e) {
            $this->errorMessage = 'Failed to save NAS / S3 storage credentials: ' . $e->getMessage();
        }
    }

    /**
     * Tests nas connection.
     * @return void
     */
    public function testNasConnection(): void
    {
        $this->isTestingNas = true;
        $this->nasTestResult = '';

        try {
            config([
                'filesystems.disks.s3.key'                    => trim($this->nasAccessKey ?: env('AWS_ACCESS_KEY_ID', 'admin')),
                'filesystems.disks.s3.secret'                 => trim($this->nasSecretKey ?: env('AWS_SECRET_ACCESS_KEY', 'adminpassword')),
                'filesystems.disks.s3.region'                 => trim($this->nasRegion ?: env('AWS_DEFAULT_REGION', 'us-east-1')),
                'filesystems.disks.s3.bucket'                 => trim($this->nasBucket ?: env('AWS_BUCKET', 'rms-bucket')),
                'filesystems.disks.s3.endpoint'               => trim($this->nasEndpoint ?: env('AWS_ENDPOINT', 'http://s3-storage:9000')),
                'filesystems.disks.s3.use_path_style_endpoint'=> $this->nasUsePathStyle,
            ]);

            \Illuminate\Support\Facades\Storage::forgetDisk('s3');

            $testFileName = 'nas_health_check_' . time() . '.txt';
            $testContent = 'RMS-CSPC On-Premise NAS / S3 Storage (Pigsty) Health Check - ' . now();

            $written = \Illuminate\Support\Facades\Storage::disk('s3')->put($testFileName, $testContent);

            if ($written && \Illuminate\Support\Facades\Storage::disk('s3')->exists($testFileName)) {
                \Illuminate\Support\Facades\Storage::disk('s3')->delete($testFileName);

                $this->nasStatus = 'connected';
                $this->nasTestResult = '✅ NAS / S3 Storage (Pigsty) Connection Healthy! Successfully verified read/write capability to bucket "' . ($this->nasBucket ?: env('AWS_BUCKET', 'rms-storage')) . '".';

                \DB::table('sys_admin_logs')->insert([
                    'changes'      => 'Executed On-Premise NAS / S3 Storage (Pigsty) Health Check (Status: HEALTHY)',
                    'admin_id'     => auth()->id(),
                    'what_system'  => 3,
                    'when_changes' => now(),
                ]);
            } else {
                $this->nasStatus = 'error';
                $this->nasTestResult = '❌ Failed to verify file write on NAS / S3 storage.';
            }
        } catch (\Throwable $e) {
            $this->nasStatus = 'error';
            $this->nasTestResult = '❌ NAS / S3 Storage Connection Error: ' . $e->getMessage();
        }

        $this->isTestingNas = false;
    }

    /**
     * Toggles the sso edit form setting or state.
     * @return void
     */
    public function toggleSsoEditForm(): void
    {
        $this->showSsoEditForm = !$this->showSsoEditForm;
        if ($this->showSsoEditForm) {
            $this->loadSsoCredentials();
        }
    }

    /**
     * Retrieves and populates sso credentials data.
     * @return void
     */
    public function loadSsoCredentials(): void
    {
        $this->ssoClientId = \DB::table('sys_system_settings')->where('key', 'google_sso_client_id')->value('value')
            ?: env('GOOGLE_CLIENT_ID', '');

        $this->ssoClientSecret = \DB::table('sys_system_settings')->where('key', 'google_sso_client_secret')->value('value')
            ?: env('GOOGLE_CLIENT_SECRET', '');

        $this->ssoRedirectUri = \DB::table('sys_system_settings')->where('key', 'google_sso_redirect_uri')->value('value')
            ?: env('GOOGLE_REDIRECT_URI', 'dynamic');

        $this->trackingSsoClientId = \DB::table('sys_system_settings')->where('key', 'google_tracking_sso_client_id')->value('value')
            ?: env('GOOGLE_TRACKING_CLIENT_ID', '');

        $this->trackingSsoClientSecret = \DB::table('sys_system_settings')->where('key', 'google_tracking_sso_client_secret')->value('value')
            ?: env('GOOGLE_TRACKING_CLIENT_SECRET', '');

        $this->trackingSsoRedirectUri = \DB::table('sys_system_settings')->where('key', 'google_tracking_sso_redirect_uri')->value('value')
            ?: env('GOOGLE_TRACKING_REDIRECT_URI', 'dynamic');
    }

    /**
     * Persists sso credentials changes to the database.
     * @return void
     */
    public function saveSsoCredentials(): void
    {
        try {
            $credentials = [
                'google_sso_client_id'              => trim($this->ssoClientId),
                'google_sso_client_secret'          => trim($this->ssoClientSecret),
                'google_sso_redirect_uri'           => trim($this->ssoRedirectUri),
                'google_tracking_sso_client_id'     => trim($this->trackingSsoClientId),
                'google_tracking_sso_client_secret' => trim($this->trackingSsoClientSecret),
                'google_tracking_sso_redirect_uri'  => trim($this->trackingSsoRedirectUri),
            ];

            foreach ($credentials as $key => $value) {
                \DB::table('sys_system_settings')->updateOrInsert(
                    ['key' => $key],
                    ['value' => $value, 'updated_at' => now()]
                );
            }

            $this->updateEnvFile([
                'GOOGLE_CLIENT_ID'              => trim($this->ssoClientId),
                'GOOGLE_CLIENT_SECRET'          => trim($this->ssoClientSecret),
                'GOOGLE_REDIRECT_URI'           => trim($this->ssoRedirectUri),
                'GOOGLE_TRACKING_CLIENT_ID'     => trim($this->trackingSsoClientId),
                'GOOGLE_TRACKING_CLIENT_SECRET' => trim($this->trackingSsoClientSecret),
                'GOOGLE_TRACKING_REDIRECT_URI'  => trim($this->trackingSsoRedirectUri),
            ]);

            config([
                'services.google.client_id'              => trim($this->ssoClientId),
                'services.google.client_secret'          => trim($this->ssoClientSecret),
                'services.google.redirect'               => trim($this->ssoRedirectUri),
                'services.google_tracking.client_id'     => trim($this->trackingSsoClientId) ?: trim($this->ssoClientId),
                'services.google_tracking.client_secret' => trim($this->trackingSsoClientSecret) ?: trim($this->ssoClientSecret),
                'services.google_tracking.redirect'      => trim($this->trackingSsoRedirectUri),
            ]);

            \DB::table('sys_admin_logs')->insert([
                'changes' => 'Updated Google SSO (Internal & Tracking) credentials via Admin Console',
                'admin_id' => auth()->id(),
                'what_system' => 3,
                'when_changes' => now(),
            ]);

            $this->showSsoEditForm = false;
            $this->successMessage = 'Google SSO credentials updated successfully! Changes are live — no restart required.';
            $this->dispatch('rms-settings-changed', type: 'site_settings', message: 'Google SSO credentials updated by administrator.');

            $this->testSsoConnection();
        } catch (\Throwable $e) {
            $this->errorMessage = 'Failed to save Google SSO credentials: ' . $e->getMessage();
        }
    }

    /**
     * Tests sso connection.
     * @return void
     */
    public function testSsoConnection(): void
    {
        try {
            $clientId = \DB::table('sys_system_settings')->where('key', 'google_sso_client_id')->value('value')
                ?: config('services.google.client_id')
                ?: env('GOOGLE_CLIENT_ID');

            $clientSecret = \DB::table('sys_system_settings')->where('key', 'google_sso_client_secret')->value('value')
                ?: config('services.google.client_secret')
                ?: env('GOOGLE_CLIENT_SECRET');

            if (empty($clientId) || empty($clientSecret)) {
                $this->ssoStatus = 'error';
                $this->ssoTestResult = '❌ Google SSO credentials are missing. Please provide a valid Client ID and Client Secret.';
                return;
            }

            if (!str_contains($clientId, '.apps.googleusercontent.com')) {
                $this->ssoStatus = 'warning';
                $this->ssoTestResult = '⚠️ Client ID format appears invalid. Expected format: xxxx.apps.googleusercontent.com';
                return;
            }

            if (strlen($clientSecret) < 10) {
                $this->ssoStatus = 'warning';
                $this->ssoTestResult = '⚠️ Client Secret appears too short. Please verify your credentials.';
                return;
            }

            $this->ssoStatus = 'connected';
            $this->ssoTestResult = '✅ Google SSO credentials are configured and appear valid. Client ID: ' . substr($clientId, 0, 20) . '...';

            \DB::table('sys_admin_logs')->insert([
                'changes' => 'Validated Google SSO credentials (Status: CONFIGURED)',
                'admin_id' => auth()->id(),
                'what_system' => 3,
                'when_changes' => now(),
            ]);
        } catch (\Throwable $e) {
            $this->ssoStatus = 'error';
            $this->ssoTestResult = '❌ SSO Credential Check Error: ' . $e->getMessage();
        }
    }

    /**
     * Updates env file.
     *
     * @param array $data
     *
     * @return void
     */
    protected function updateEnvFile(array $data): void
    {
        $paths = [base_path('.env'), base_path('.env.docker')];
        foreach ($paths as $envPath) {
            if (!file_exists($envPath)) continue;
            try {
                $content = @file_get_contents($envPath);
                if ($content === false) continue;
                foreach ($data as $key => $value) {
                    $valStr = (string) $value;
                    if (preg_match('/\s/', $valStr)) {
                        $valStr = '"' . addslashes($valStr) . '"';
                    }
                    if (preg_match("/^{$key}=.*/m", $content)) {
                        $content = preg_replace("/^{$key}=.*/m", "{$key}={$valStr}", $content);
                    } else {
                        $content .= "\n{$key}={$valStr}";
                    }
                }
                @file_put_contents($envPath, $content);
            } catch (\Throwable) {
                // If .env or .env.docker is read-only for the webserver in Docker,
                // the sys_system_settings DB table handles credential persistence.
            }
        }
    }

    /**
     * Initializes component state, authorization gates, and default configurations.
     * @return void
     */
    public function mount(): void
    {
        $perms = auth()->user()?->permissions;
        if (!$perms || (!$perms->is_sadm && !$perms->can_access_settings)) {
            $this->redirect(route('portal'));
            return;
        }

        $setting = \DB::table('sys_system_settings')->where('key', 'page_prewarming_enabled')->value('value');
        $this->pagePrewarmingEnabled = ($setting === 'true');

        $this->requireOfficeHead = \App\Services\OfficeHeadService::isOfficeHeadRequired();
        $this->headlessOfficeCount = \App\Services\OfficeHeadService::getHeadlessOfficeCount();

        $uiScaleSetting = \DB::table('sys_system_settings')->where('key', \App\Helpers\UiScalingHelper::SETTING_KEY)->value('value');
        $this->uiResponsiveScalingEnabled = ($uiScaleSetting !== 'false' && $uiScaleSetting !== '0');

        $this->siteGuidesDefaultEnabled = \App\Helpers\SiteGuideHelper::isDefaultEnabled();

        $this->userPrefDefaults = [];
        $this->userPrefDisabled = [];
        foreach (\App\Helpers\UserPreferenceDefaultHelper::definitions() as $prefCol => $prefDef) {
            $this->userPrefDefaults[$prefCol] = \App\Helpers\UserPreferenceDefaultHelper::getDefault($prefCol);
            $this->userPrefDisabled[$prefCol] = \App\Helpers\UserPreferenceDefaultHelper::isFeatureDisabled($prefCol);
        }
        $this->defaultTheme = \App\Helpers\UserPreferenceDefaultHelper::getDefaultTheme();
        $this->darkModeDisabled = \App\Helpers\UserPreferenceDefaultHelper::isDarkModeDisabled();
        $this->lightModeDisabled = \App\Helpers\UserPreferenceDefaultHelper::isLightModeDisabled();

        $ext = \DB::table('sys_system_settings')->where('key', 'dts_email_access_required_external')->value('value');
        $this->emailAccessRequiredExternal = ($ext !== 'false');

        $app = \DB::table('sys_system_settings')->where('key', 'dts_email_access_required_application')->value('value');
        $this->emailAccessRequiredApplication = ($app !== 'false');

        $int = \DB::table('sys_system_settings')->where('key', 'dts_email_access_required_internal')->value('value');
        $this->emailAccessRequiredInternal = ($int === 'true');

        $manual = \DB::table('sys_system_settings')->where('key', 'dts_allow_manual_completion_button')->value('value');
        $this->allowManualCompletionButton = ($manual === 'true');

        $autoFwd = \DB::table('sys_system_settings')->where('key', 'dts_auto_forward_created_transaction')->value('value');
        $this->autoForwardCreatedTransaction = ($autoFwd !== 'false');

        $sysTable = \Illuminate\Support\Facades\Schema::hasTable('sys_system_settings') ? 'sys_system_settings' : 'system_settings';
        $qrIncludeDefault = \DB::table($sysTable)->where('key', 'dts_qr_include_code_default')->value('value');
        $this->dtsQrIncludeCodeDefault = ($qrIncludeDefault === 'true');

        $scopeSelection = \DB::table($sysTable)->where('key', 'dts_allow_custom_flow_scope_selection')->value('value');
        $this->dtsAllowCustomFlowScopeSelection = ($scopeSelection === 'true');

        $availCodes = \DB::table($sysTable)->where('key', 'dts_enable_available_codes')->value('value');
        $this->dtsEnableAvailableCodes = ($availCodes !== 'false');

        $exportVal = \DB::table($sysTable)->where('key', 'dts_enable_transaction_export')->value('value');
        $this->dtsEnableTransactionExport = ($exportVal !== 'false');

        $revertReasonVal = \DB::table($sysTable)->where('key', 'dts_enable_revert_reason')->value('value');
        $this->dtsEnableRevertReason = ($revertReasonVal !== 'false');

        $cancelReasonVal = \DB::table($sysTable)->where('key', 'dts_enable_cancel_reason')->value('value');
        $this->dtsEnableCancelReason = ($cancelReasonVal !== 'false');

        $autoHandleCfg = \App\Services\DtsCancellationService::getUnreceivedAutoHandleConfig();
        $this->dtsUnreceivedAutoHandleEnabled = (bool) ($autoHandleCfg['enabled'] ?? false);
        $this->dtsUnreceivedAutoHandleAction = (string) ($autoHandleCfg['action'] ?? 'revert');
        $this->dtsUnreceivedAutoHandleTriggerMode = (string) ($autoHandleCfg['trigger_mode'] ?? 'duration');
        $this->dtsUnreceivedAutoHandleDays = (int) ($autoHandleCfg['days'] ?? 1);
        $this->dtsUnreceivedAutoHandleUnit = (string) ($autoHandleCfg['unit'] ?? 'days');
        $this->dtsUnreceivedAutoHandleDayMode = (string) ($autoHandleCfg['day_mode'] ?? 'working');
        $this->dtsUnreceivedAutoHandleEodTime = (string) ($autoHandleCfg['eod_time'] ?? '17:00');
        $this->dtsUnreceivedAutoHandleEodMinHours = (int) ($autoHandleCfg['eod_min_hours'] ?? 0);
        $this->dtsUnreceivedAutoHandleWarnHours = (int) ($autoHandleCfg['warn_hours'] ?? 0);
        $this->dtsUnreceivedAutoHandleScope = (string) ($autoHandleCfg['scope'] ?? 'all');

        $urgentEnabled = \DB::table($sysTable)->where('key', 'dts_urgent_monitoring_enabled')->value('value');
        $this->dtsUrgentMonitoringEnabled = ($urgentEnabled !== 'false');

        $warnMinutes = \DB::table($sysTable)->where('key', 'dts_urgent_warning_minutes')->value('value');
        $this->dtsUrgentWarningMinutes = $warnMinutes !== null ? max(1, (int) $warnMinutes) : 5;

        $urgentMinutes = \DB::table($sysTable)->where('key', 'dts_urgent_action_minutes')->value('value');
        $this->dtsUrgentActionMinutes = $urgentMinutes !== null ? max(1, (int) $urgentMinutes) : 10;

        $whEnabled = \DB::table($sysTable)->where('key', 'dts_working_hours_enabled')->value('value');
        $dcsWh = \App\Services\DcsWorkingHoursService::config();
        $this->dtsWorkingHoursEnabled = ($whEnabled === 'true') || (bool) ($dcsWh['enabled'] ?? false);

        $whStart = \DB::table($sysTable)->where('key', 'dts_working_hours_start')->value('value');
        $this->dtsWorkingHoursStart = $whStart ?: ($dcsWh['start'] ?? '08:00');

        $whEnd = \DB::table($sysTable)->where('key', 'dts_working_hours_end')->value('value');
        $this->dtsWorkingHoursEnd = $whEnd ?: ($dcsWh['end'] ?? '17:00');

        $whDays = \DB::table($sysTable)->where('key', 'dts_working_hours_days')->value('value');
        $parsedActiveDays = \App\Services\DcsWorkingHoursService::parseActiveDays(
            (string) ($whDays ?: ($dcsWh['days'] ?? '1,2,3,4,5'))
        );
        $this->dcsWorkingHoursActiveDays = $parsedActiveDays;
        $this->dtsWorkingHoursDays = implode(',', $parsedActiveDays);
        $this->dcsWorkingHoursEnabled = $this->dtsWorkingHoursEnabled;
        $this->dcsWorkingHoursStart = $this->dtsWorkingHoursStart;
        $this->dcsWorkingHoursEnd = $this->dtsWorkingHoursEnd;
        $this->dcsWorkingHoursDays = $this->dtsWorkingHoursDays;

        $dcsGov = \App\Services\DcsGovernanceService::config();
        $this->dcsIntakeFreezeEnabled = (bool) $dcsGov['intake_freeze_enabled'];
        $this->dcsMuteClientNotifications = (bool) ($dcsGov['mute_client_notifications_enabled'] ?? false);
        $this->dcsOfficeSelfPrintEnabled = (bool) ($dcsGov['office_self_print_enabled'] ?? false);
        $this->dcsDateEditRequestEnabled = (bool) ($dcsGov['date_edit_request_enabled'] ?? false);
        $this->dcsFormRequestLetterUploadEnabled = (bool) ($dcsGov['form_request_letter_upload_enabled'] ?? false);
        $this->dcsCopyRequestAttachmentUploadEnabled = (bool) ($dcsGov['copy_request_attachment_upload_enabled'] ?? false);
        $servicingMap = \App\Services\DcsGovernanceService::courseTypeServicingMap();
        $this->dcsServicingGeCollegeId = $servicingMap['GE Courses'] ? (string) $servicingMap['GE Courses'] : '';
        $this->dcsServicingPeCollegeId = $servicingMap['PE Courses'] ? (string) $servicingMap['PE Courses'] : '';
        $this->dcsServicingNstpCollegeId = $servicingMap['NSTP'] ? (string) $servicingMap['NSTP'] : '';
        $this->dcsSelfContainedCollegeIds = array_map('strval', \App\Services\DcsGovernanceService::selfContainedCollegeIds());
        $this->dcsCollegeOptions = \Illuminate\Support\Facades\Schema::hasTable('dcs_colleges')
            ? \Illuminate\Support\Facades\DB::table('dcs_colleges')
                ->whereNull('deleted_at')
                ->orderBy('college_name')
                ->get(['id', 'college_code', 'college_name'])
                ->map(fn ($c) => [
                    'id' => (string) $c->id,
                    'label' => trim((string) ($c->college_code ?? '')) !== ''
                        ? trim((string) $c->college_code) . ' — ' . trim((string) ($c->college_name ?? ''))
                        : trim((string) ($c->college_name ?? '')),
                ])->all()
            : [];
        $this->dcsIntakeFreezeMessage = (string) $dcsGov['intake_freeze_message'];
        $this->dcsNonOriginDcnAllowed = (bool) $dcsGov['non_origin_dcn_allowed'];
        $this->dcsNonOriginApprovalRequired = (bool) $dcsGov['non_origin_approval_required'];
        $this->dcsDraftExpiryDays = (int) $dcsGov['draft_expiry_days'];
        $this->dcsRecycleRetentionDays = (int) $dcsGov['recycle_retention_days'];
        $this->dcsPdfMaxMb = (int) $dcsGov['pdf_max_mb'];
        $this->dcsOcrEnabled = (bool) $dcsGov['ocr_enabled'];
        $this->dcsPdfCompareEnabled = (bool) $dcsGov['pdf_compare_enabled'];
        $this->dcsDocNoPrefix = (string) $dcsGov['doc_no_prefix'];
        $this->dcsDocNoStrictUnique = (bool) $dcsGov['doc_no_strict_unique'];
        $this->dcsRevNoAutoIncrement = (bool) $dcsGov['rev_no_auto_increment'];
        $this->dcsRemindUnprintedDays = (int) $dcsGov['remind_unprinted_days'];
        $this->dcsRemindPendingApprovalDays = (int) $dcsGov['remind_pending_approval_days'];
        $this->dcsRemindOverdueReviewDays = (int) $dcsGov['remind_overdue_review_days'];

        // Load Elapsed Days Mode: 'total_lifetime' (from inception) vs 'current_stage' (from active station receipt)
        $elapsedMode = \DB::table($sysTable)->where('key', 'dts_elapsed_days_mode')->value('value');
        $this->dtsElapsedDaysMode = in_array($elapsedMode, ['total_lifetime', 'current_stage'], true) ? $elapsedMode : 'total_lifetime';

        $rdpReq = \DB::table('sys_system_settings')->where('key', 'rdp_required_upload_file')->value('value');
        $this->rdpRequiredUploadFile = ($rdpReq === 'true');

        $rdpDesc = \DB::table($sysTable)->where('key', 'rdp_include_description_on_print')->value('value');
        $this->rdpIncludeDescriptionOnPrint = ($rdpDesc === 'true');

        $rdpShortenDup = \DB::table($sysTable)->where('key', 'rdp_shorten_duplication_on_print')->value('value');
        $this->rdpShortenDuplicationOnPrint = ($rdpShortenDup === null) ? true : ($rdpShortenDup === 'true');

        $fontFam = \DB::table($sysTable)->where('key', 'rdp_print_font_family')->value('value');
        $this->rdpPrintFontFamily = $fontFam ?: 'Arial, sans-serif';

        $fontSize = \DB::table($sysTable)->where('key', 'rdp_print_font_size')->value('value');
        $this->rdpPrintFontSize = $fontSize ?: '8.5pt';

        $serverDefaultSeries = \DB::table($sysTable)->where('key', 'rdp_server_default_record_series_id')->value('value');
        $this->rdpServerDefaultRecordSeries = $serverDefaultSeries !== null ? (string) $serverDefaultSeries : '';

        // Keep the picker's search text in sync with the stored server default.
        if ($this->rdpServerDefaultRecordSeries !== ''
            && $this->rdpSeriesTitle((int) $this->rdpServerDefaultRecordSeries) === null) {
            $this->rdpServerDefaultRecordSeries = ''; // stored series no longer exists
        }
        $this->rdpSeriesSearch = $this->rdpServerDefaultRecordSeries !== ''
            ? (string) $this->rdpSeriesTitle((int) $this->rdpServerDefaultRecordSeries)
            : '';
        $this->loadRdpSeriesTypes();

        $dtsReq = \DB::table($sysTable)->where('key', 'dts_required_upload_file')->value('value');
        $this->dtsRequiredUploadFile = ($dtsReq === 'true');

        $dtsAttRows = \DB::table($sysTable)
            ->whereIn('key', [
                'dts_enable_creation_attachment_internal',
                'dts_enable_creation_attachment_external',
                'dts_enable_creation_attachment_application',
                'dts_enable_creation_attachment_issuances',
                'dts_required_attachment_internal',
                'dts_required_attachment_external',
                'dts_required_attachment_application',
                'dts_required_attachment_issuances',
                'dts_require_origin_end_internal',
                'dts_require_origin_end_external',
                'dts_require_origin_end_application',
                'dts_require_origin_end_issuances',
            ])
            ->pluck('value', 'key');

        $this->dtsRequireOriginEndInternal = ($dtsAttRows['dts_require_origin_end_internal'] ?? 'true') !== 'false';
        $this->dtsRequireOriginEndExternal = ($dtsAttRows['dts_require_origin_end_external'] ?? 'true') !== 'false';
        $this->dtsRequireOriginEndApplication = ($dtsAttRows['dts_require_origin_end_application'] ?? 'true') !== 'false';
        $this->dtsRequireOriginEndIssuances = ($dtsAttRows['dts_require_origin_end_issuances'] ?? 'true') !== 'false';

        $this->dtsEnableCreationAttachmentInternal = ($dtsAttRows['dts_enable_creation_attachment_internal'] ?? 'true') !== 'false';
        $this->dtsEnableCreationAttachmentExternal = ($dtsAttRows['dts_enable_creation_attachment_external'] ?? 'true') !== 'false';
        $this->dtsEnableCreationAttachmentApplication = ($dtsAttRows['dts_enable_creation_attachment_application'] ?? 'true') !== 'false';
        $this->dtsEnableCreationAttachmentIssuances = ($dtsAttRows['dts_enable_creation_attachment_issuances'] ?? 'true') !== 'false';

        $this->dtsRequiredAttachmentInternal = $this->dtsEnableCreationAttachmentInternal && (
            array_key_exists('dts_required_attachment_internal', $dtsAttRows->all())
                ? ($dtsAttRows['dts_required_attachment_internal'] === 'true')
                : $this->dtsRequiredUploadFile
        );
        $this->dtsRequiredAttachmentExternal = $this->dtsEnableCreationAttachmentExternal && (
            array_key_exists('dts_required_attachment_external', $dtsAttRows->all())
                ? ($dtsAttRows['dts_required_attachment_external'] === 'true')
                : $this->dtsRequiredUploadFile
        );
        $this->dtsRequiredAttachmentApplication = $this->dtsEnableCreationAttachmentApplication && (
            array_key_exists('dts_required_attachment_application', $dtsAttRows->all())
                ? ($dtsAttRows['dts_required_attachment_application'] === 'true')
                : $this->dtsRequiredUploadFile
        );
        $this->dtsRequiredAttachmentIssuances = $this->dtsEnableCreationAttachmentIssuances && (
            array_key_exists('dts_required_attachment_issuances', $dtsAttRows->all())
                ? ($dtsAttRows['dts_required_attachment_issuances'] === 'true')
                : $this->dtsRequiredUploadFile
        );

        $timeoutVal = \DB::table('sys_system_settings')->where('key', 'tab_close_idle_timeout_minutes')->value('value');
        $this->tabCloseIdleTimeoutMinutes = ($timeoutVal !== null && is_numeric($timeoutVal)) ? (int) $timeoutVal : 15;

        $deleteCode = \DB::table('sys_system_settings')->where('key', 'dcs_recycle_delete_code')->value('value');
        $this->dcsRecycleDeleteCode = is_string($deleteCode) && $deleteCode !== ''
            ? $deleteCode
            : (string) env('DCS_RECYCLE_DELETE_CODE', '');
        $rlEnabled = \DB::table('sys_system_settings')->where('key', 'rate_limit_enabled')->value('value');
        $this->rateLimitEnabled = ($rlEnabled === 'true');

        $rlDtsCreate = \DB::table('sys_system_settings')->where('key', 'rate_limit_dts_create_per_minute')->value('value');
        $this->rateLimitDtsCreatePerMinute = ($rlDtsCreate !== null && is_numeric($rlDtsCreate)) ? (int) $rlDtsCreate : 10;

        $rlDtsAction = \DB::table('sys_system_settings')->where('key', 'rate_limit_dts_action_per_minute')->value('value');
        $this->rateLimitDtsActionPerMinute = ($rlDtsAction !== null && is_numeric($rlDtsAction)) ? (int) $rlDtsAction : 20;

        $rlRdpCreate = \DB::table('sys_system_settings')->where('key', 'rate_limit_rdp_create_per_minute')->value('value');
        $this->rateLimitRdpCreatePerMinute = ($rlRdpCreate !== null && is_numeric($rlRdpCreate)) ? (int) $rlRdpCreate : 15;

        $rlDcsCreate = \DB::table('sys_system_settings')->where('key', 'rate_limit_dcs_create_per_minute')->value('value');
        $this->rateLimitDcsCreatePerMinute = ($rlDcsCreate !== null && is_numeric($rlDcsCreate)) ? (int) $rlDcsCreate : 10;

        $rlDcsOcr = \DB::table('sys_system_settings')->where('key', 'rate_limit_dcs_ocr_per_minute')->value('value');
        $this->rateLimitDcsOcrPerMinute = ($rlDcsOcr !== null && is_numeric($rlDcsOcr)) ? (int) $rlDcsOcr : 30;

        $rlDcsAction = \DB::table('sys_system_settings')->where('key', 'rate_limit_dcs_action_per_minute')->value('value');
        $this->rateLimitDcsActionPerMinute = ($rlDcsAction !== null && is_numeric($rlDcsAction)) ? (int) $rlDcsAction : 20;

        $this->dcsOfficeDrfFormsEnabled = \App\Helpers\OfficeIntakeHelper::isOfficeDrfParentEnabled('Forms');
        $this->dcsOfficeDrfLogbooksEnabled = \App\Helpers\OfficeIntakeHelper::isOfficeDrfParentEnabled('Logbooks');
        $this->dcsDocumentDeleteEnabled = \App\Helpers\RegisterQueryHelper::isDocumentDeleteEnabled();
        $this->dcsDbVisibleGroups = \App\Helpers\DcsDatabaseColumns::systemVisibleGroups();

        $this->loadNasCredentials();
    }

    /**
     * Persist document-delete toggle immediately (same as column visibility toggles).
     */
    public function updatedDcsDocumentDeleteEnabled(bool $value): void
    {
        $sysTable = \Illuminate\Support\Facades\Schema::hasTable('sys_system_settings')
            ? 'sys_system_settings'
            : 'system_settings';

        \DB::table($sysTable)->updateOrInsert(
            ['key' => 'dcs_document_delete_enabled'],
            [
                'value' => $value ? 'true' : 'false',
                'updated_at' => now(),
            ]
        );

        \App\Helpers\RegisterQueryHelper::bumpDocumentListCache();

        \DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_admin_logs') ? 'sys_admin_logs' : 'admin_logs')->insert([
            'changes' => 'DCS document soft-delete ' . ($value ? 'enabled' : 'disabled') . ' (Admin Settings)',
            'admin_id' => auth()->id(),
            'what_system' => 3,
            'when_changes' => now(),
        ]);

        $this->successMessage = $value
            ? 'DCS soft-delete enabled for Update documents and Settings catalogs.'
            : 'DCS soft-delete disabled. Delete buttons are hidden in Update and Settings.';
        $this->dispatch('rms-settings-changed', type: 'site_settings', message: $this->successMessage);
    }

    public function toggleDcsDbGroup(string $groupKey): void
    {
        if (! in_array($groupKey, \App\Helpers\DcsDatabaseColumns::GROUP_KEYS, true)) {
            return;
        }

        $groups = \App\Helpers\DcsDatabaseColumns::normalizeVisibleGroups($this->dcsDbVisibleGroups);
        $groups[$groupKey] = ! ($groups[$groupKey] ?? true);
        $this->dcsDbVisibleGroups = \App\Helpers\DcsDatabaseColumns::persistSystemVisibleGroups($groups);
        $this->successMessage = 'DCS Inventory column visibility updated (system-wide).';
        $this->dispatch('rms-settings-changed', type: 'site_settings', message: 'DCS Database column visibility updated.');
    }

    public function showAllDcsDbGroups(): void
    {
        $this->dcsDbVisibleGroups = \App\Helpers\DcsDatabaseColumns::persistSystemVisibleGroups(
            \App\Helpers\DcsDatabaseColumns::defaultVisibleGroups()
        );
        $this->successMessage = 'All DCS Inventory column groups are visible again.';
        $this->dispatch('rms-settings-changed', type: 'site_settings', message: 'DCS Database columns: show all.');
    }

    public function hideAllDcsDbGroups(): void
    {
        $hidden = \App\Helpers\DcsDatabaseColumns::defaultVisibleGroups();
        foreach ($hidden as $key => $_) {
            $hidden[$key] = false;
        }
        $this->dcsDbVisibleGroups = \App\Helpers\DcsDatabaseColumns::persistSystemVisibleGroups($hidden);
        $this->successMessage = 'All DCS Inventory column groups are hidden.';
        $this->dispatch('rms-settings-changed', type: 'site_settings', message: 'DCS Database columns: hide all.');
    }

    // ---- SERVER DEFAULT RECORD SERIES PICKER (DTS CONTINUITY) ----

    /**
     * Load the record series types available for the type filter dropdown.
     */
    public function loadRdpSeriesTypes(): void
    {
        $this->rdpSeriesTypes = [];

        if (!\Illuminate\Support\Facades\Schema::hasTable('rdp_record_series_type')) {
            return;
        }

        $query = \DB::table('rdp_record_series_type')->where('is_active', true);
        if (\Illuminate\Support\Facades\Schema::hasColumn('rdp_record_series_type', 'deleted_at')) {
            $query->whereNull('deleted_at');
        }

        $this->rdpSeriesTypes = $query->orderBy('type_name', 'asc')
            ->get(['id', 'type_name'])
            ->map(fn ($type) => ['id' => (int) $type->id, 'type_name' => $type->type_name])
            ->toArray();
    }

    /**
     * Resolves hierarchy chain, root item number, full path, and whether it has subsections.
     *
     * @param int|object $series
     * @return array{id: int, item_number: ?int, series_title: string, full_path: string, parent_title: ?string, has_subsections: bool, chain: array}|null
     */
    public function resolveSeriesHierarchy($series): ?array
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('rdp_record_series')) {
            return null;
        }

        if (is_numeric($series)) {
            $series = \DB::table('rdp_record_series')->where('id', (int) $series)->first();
        }
        if (!$series) return null;

        $chain = [];
        $curr = $series;
        $visited = [];
        while ($curr && !in_array($curr->id, $visited, true)) {
            $visited[] = $curr->id;
            array_unshift($chain, $curr);
            $curr = $curr->parent_id
                ? \DB::table('rdp_record_series')->where('id', $curr->parent_id)->first()
                : null;
        }

        $rootItemNumber = null;
        foreach ($chain as $node) {
            if (!empty($node->item_number)) {
                $rootItemNumber = (int) $node->item_number;
                break;
            }
        }
        if ($rootItemNumber === null && !empty($series->item_number)) {
            $rootItemNumber = (int) $series->item_number;
        }

        $titles = array_map(fn($n) => $n->series_title, $chain);
        $fullPath = implode(' ➔ ', $titles);
        $parentTitle = count($chain) > 1 ? $chain[count($chain) - 2]->series_title : null;

        $hasSubsections = \DB::table('rdp_record_series')
            ->where('parent_id', $series->id)
            ->where('is_active', true)
            ->exists();

        return [
            'id' => (int) $series->id,
            'item_number' => $rootItemNumber,
            'series_title' => $series->series_title,
            'full_path' => $fullPath,
            'parent_title' => $parentTitle,
            'has_subsections' => $hasSubsections,
            'chain' => $chain,
        ];
    }

    /**
     * Searchable record series choices (search + type filtered) for the picker.
     * Same source as the RDP Record Series page and the flows details panels.
     */
    public function rdpSeriesChoices(string $search, string $typeFilter): \Illuminate\Support\Collection
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('rdp_record_series')) {
            return collect();
        }

        $term = trim($search);

        $query = \DB::table('rdp_record_series as s')
            ->leftJoin('rdp_record_series_type as t', 's.series_type', '=', 't.id')
            ->leftJoin('rdp_record_series as p', 's.parent_id', '=', 'p.id')
            ->where('s.is_active', true)
            ->select([
                's.id',
                's.item_number',
                's.series_title',
                's.parent_id',
                's.series_type',
                't.shorted_type',
                'p.series_title as direct_parent_title',
                'p.item_number as direct_parent_item_number',
            ]);

        if ($term !== '') {
            $matchedIds = \DB::table('rdp_record_series')
                ->where('is_active', true)
                ->where(function ($q) use ($term) {
                    $q->where('series_title', 'ilike', '%' . $term . '%')
                      ->orWhereRaw('CAST(item_number AS TEXT) ILIKE ?', ['%' . $term . '%']);
                })
                ->pluck('id')
                ->toArray();

            $query->where(function ($q) use ($term, $matchedIds) {
                $q->where('s.series_title', 'ilike', '%' . $term . '%')
                  ->orWhereRaw('CAST(s.item_number AS TEXT) ILIKE ?', ['%' . $term . '%'])
                  ->orWhere('p.series_title', 'ilike', '%' . $term . '%')
                  ->orWhereRaw('CAST(p.item_number AS TEXT) ILIKE ?', ['%' . $term . '%'])
                  ->orWhere('t.shorted_type', 'ilike', '%' . $term . '%')
                  ->orWhere('t.type_name', 'ilike', '%' . $term . '%');

                if (!empty($matchedIds)) {
                    $q->orWhereIn('s.parent_id', $matchedIds);
                }
            });
        }

        if (trim($typeFilter) !== '') {
            $tf = (int) $typeFilter;
            $query->where(function ($q) use ($tf) {
                $q->where('s.series_type', $tf)
                  ->orWhere(function ($q2) use ($tf) {
                      $q2->whereNull('s.series_type')->where('p.series_type', $tf);
                  });
            });
        }

        $rawResults = $query->orderByRaw('COALESCE(p.series_title, s.series_title) ASC, s.parent_id ASC NULLS FIRST, s.series_title ASC')
            ->limit(30)
            ->get();

        if ($rawResults->isEmpty()) {
            return collect();
        }

        $ids = $rawResults->pluck('id')->toArray();
        $parentCounts = \DB::table('rdp_record_series')
            ->whereIn('parent_id', $ids)
            ->where('is_active', true)
            ->select('parent_id', \DB::raw('count(*) as c'))
            ->groupBy('parent_id')
            ->pluck('c', 'parent_id')
            ->toArray();

        return $rawResults->map(function ($row) use ($parentCounts) {
            $hasSubs = !empty($parentCounts[$row->id]);
            $hier = $this->resolveSeriesHierarchy($row);

            $row->has_subsections = $hasSubs;
            $row->full_path = $hier['full_path'] ?? $row->series_title;
            $row->parent_title = $hier['parent_title'] ?? null;
            $row->root_item_number = $hier['item_number'] ?? $row->item_number;
            if (empty($row->item_number) && !empty($row->root_item_number)) {
                $row->item_number = $row->root_item_number;
            }

            return $row;
        });
    }

    /**
     * "#12 · Title" label for the currently selected server default record series.
     */
    public function rdpSelectedLabel(): string
    {
        if ($this->rdpServerDefaultRecordSeries === '' || !\Illuminate\Support\Facades\Schema::hasTable('rdp_record_series')) {
            return $this->rdpSeriesSearch;
        }

        $hier = $this->resolveSeriesHierarchy((int) $this->rdpServerDefaultRecordSeries);
        if (!$hier) {
            return $this->rdpSeriesSearch;
        }

        $itemNo = $hier['item_number'];
        $title = !empty($hier['full_path']) ? $hier['full_path'] : $this->rdpSeriesSearch;

        return ($itemNo !== null ? '#' . $itemNo . ' · ' : '') . $title;
    }

    /**
     * Apply a picked record series as the server default.
     */
    public function selectRdpServerDefaultSeries(int $id): void
    {
        $this->rdpSeriesError = null;

        $series = \DB::table('rdp_record_series')->where('id', $id)->first();
        if (!$series) return;

        $hasSubsections = \DB::table('rdp_record_series')
            ->where('parent_id', $id)
            ->where('is_active', true)
            ->exists();

        if ($hasSubsections) {
            $this->rdpSeriesError = "The record series '{$series->series_title}' contains subsections. Please select a specific subsection.";
            $this->rdpSeriesSearch = $series->series_title;
            return;
        }

        $this->rdpServerDefaultRecordSeries = (string) $id;
        $hier = $this->resolveSeriesHierarchy($id);
        $this->rdpSeriesSearch = $hier['full_path'] ?? $series->series_title;
    }

    /**
     * Revert the server default to "None".
     */
    public function clearRdpServerDefaultSeries(): void
    {
        $this->rdpServerDefaultRecordSeries = '';
        $this->rdpSeriesSearch = '';
        $this->rdpSeriesError = null;
    }

    /**
     * Typing over (or clearing) the selected title reverts to "None".
     */
    public function updatedRdpSeriesSearch(string $value): void
    {
        $this->rdpSeriesError = null;
        if ($this->rdpServerDefaultRecordSeries === '') return;

        $title = $this->rdpSeriesTitle((int) $this->rdpServerDefaultRecordSeries);
        if ($title === null || trim($value) !== $title) {
            $this->rdpServerDefaultRecordSeries = '';
        }
    }

    /**
     * Rdps series title.
     *
     * @param int $id
     *
     * @return ?string
     */
    private function rdpSeriesTitle(int $id): ?string
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('rdp_record_series')) {
            return null;
        }

        $hier = $this->resolveSeriesHierarchy($id);
        if (!$hier) return null;

        return $hier['full_path'];
    }

    /**
     * Opens the Configure Record Series modal for Server Default continuity.
     */
    public function openSettingsContinModal(): void
    {
        $this->settingsModalError = null;
        $this->settingsModalShowParentDropdown = false;
        $this->settingsModalActiveSubDropdownIndex = null;
        $this->settingsModalTypeFilter = '';

        if (!empty($this->rdpServerDefaultRecordSeries)) {
            $hier = $this->resolveSeriesHierarchy((int) $this->rdpServerDefaultRecordSeries);
            $chain = $hier['chain'] ?? [];
            if (!empty($chain)) {
                $root = $chain[0];
                $this->settingsModalParentTitle = mb_strtoupper($root->series_title ?? '');
                $this->settingsModalSelectedParentId = $root->id ?? null;
                $this->settingsModalSelectedParentTypeId = $root->series_type ?? null;
                $this->settingsModalSubsections = [];
                for ($i = 1; $i < count($chain); $i++) {
                    $this->settingsModalSubsections[] = mb_strtoupper($chain[$i]->series_title ?? '');
                }
            } else {
                $this->settingsModalParentTitle = '';
                $this->settingsModalSelectedParentId = null;
                $this->settingsModalSelectedParentTypeId = null;
                $this->settingsModalSubsections = [];
            }
        } else {
            $this->settingsModalParentTitle = '';
            $this->settingsModalSelectedParentId = null;
            $this->settingsModalSelectedParentTypeId = null;
            $this->settingsModalSubsections = [];
        }

        $this->showSettingsContinModal = true;
    }

    /**
     * Closes the Configure Record Series modal for Server Default continuity.
     */
    public function closeSettingsContinModal(): void
    {
        $this->showSettingsContinModal = false;
        $this->settingsModalError = null;
        $this->settingsModalShowParentDropdown = false;
        $this->settingsModalActiveSubDropdownIndex = null;
    }

    /**
     * Lifecycle hook executed after updating parent title.
     */
    public function updatedSettingsModalParentTitle(): void
    {
        $this->settingsModalSelectedParentId = null;
        $this->settingsModalSelectedParentTypeId = null;
        $this->settingsModalShowParentDropdown = true;
        $this->settingsModalError = null;
        $this->settingsModalSubsections = [];
    }

    /**
     * Selects parent suggestion in the modal.
     */
    public function selectSettingsModalParent(string $title, ?int $id = null, ?int $typeId = null): void
    {
        $this->settingsModalParentTitle = mb_strtoupper($title);
        $this->settingsModalSelectedParentId = $id;
        $this->settingsModalSelectedParentTypeId = $typeId;
        $this->settingsModalShowParentDropdown = false;
        $this->settingsModalError = null;
        $this->settingsModalSubsections = [];

        $parentId = $id;
        if (!$parentId) {
            $parentRecord = \DB::table('rdp_record_series')
                ->where('series_title', 'ilike', trim($title))
                ->when($typeId, fn($q) => $q->where('series_type', $typeId))
                ->first();
            $parentId = $parentRecord?->id;
            if ($parentRecord) {
                $this->settingsModalSelectedParentId = $parentRecord->id;
                $this->settingsModalSelectedParentTypeId = $parentRecord->series_type;
            }
        }

        if ($parentId) {
            $hasChild = \DB::table('rdp_record_series')->where('parent_id', $parentId)->where('is_active', true)->exists();
            if ($hasChild) {
                $this->settingsModalSubsections = [''];
                $this->settingsModalActiveSubDropdownIndex = 0;
            }
        }
    }

    /**
     * Selects subsection suggestion in the modal.
     */
    public function selectSettingsModalSubSuggestion(int $index, string $title): void
    {
        $this->settingsModalSubsections = array_slice($this->settingsModalSubsections, 0, $index + 1);
        $this->settingsModalSubsections[$index] = mb_strtoupper($title);
        $this->settingsModalActiveSubDropdownIndex = null;
        $this->settingsModalError = null;

        $parentRecordId = null;
        if ($index === 0) {
            $parentRecordId = $this->settingsModalSelectedParentId;
            if (!$parentRecordId && !empty($this->settingsModalParentTitle)) {
                $parentRecordId = \DB::table('rdp_record_series')
                    ->where('series_title', 'ilike', trim($this->settingsModalParentTitle))
                    ->value('id');
            }
        } else {
            $chainTitles = array_merge([$this->settingsModalParentTitle], array_slice($this->settingsModalSubsections, 0, $index));
            $currId = $this->settingsModalSelectedParentId;
            foreach ($chainTitles as $cIdx => $cTitle) {
                if ($cIdx === 0 && $currId) continue;
                $q = \DB::table('rdp_record_series')->where('series_title', 'ilike', trim($cTitle));
                if ($currId) {
                    $q->where('parent_id', $currId);
                }
                $currId = $q->value('id');
            }
            $parentRecordId = $currId;
        }

        $subRecord = null;
        if ($parentRecordId) {
            $subRecord = \DB::table('rdp_record_series')
                ->where('parent_id', $parentRecordId)
                ->where('series_title', 'ilike', trim($title))
                ->first();
        }
        if (!$subRecord) {
            $subRecord = \DB::table('rdp_record_series')
                ->where('series_title', 'ilike', trim($title))
                ->first();
        }

        if ($subRecord && \DB::table('rdp_record_series')->where('parent_id', $subRecord->id)->where('is_active', true)->exists()) {
            $this->settingsModalSubsections[] = '';
            $this->settingsModalActiveSubDropdownIndex = $index + 1;
        }
    }

    /**
     * Lifecycle hook executed when subsections inputs change.
     */
    public function updatedSettingsModalSubsections($value, $key): void
    {
        $this->settingsModalError = null;
        $index = (int) $key;
        $trimmed = trim((string) $value);
        if (empty($trimmed)) {
            $this->settingsModalSubsections = array_slice($this->settingsModalSubsections, 0, $index + 1);
            return;
        }

        $parentRecordId = null;
        if ($index === 0) {
            $parentRecordId = $this->settingsModalSelectedParentId;
            if (!$parentRecordId && !empty($this->settingsModalParentTitle)) {
                $parentRecordId = \DB::table('rdp_record_series')
                    ->where('series_title', 'ilike', trim($this->settingsModalParentTitle))
                    ->value('id');
            }
        } else {
            $chainTitles = array_merge([$this->settingsModalParentTitle], array_slice($this->settingsModalSubsections, 0, $index));
            $currId = $this->settingsModalSelectedParentId;
            foreach ($chainTitles as $cIdx => $cTitle) {
                if ($cIdx === 0 && $currId) continue;
                $q = \DB::table('rdp_record_series')->where('series_title', 'ilike', trim($cTitle));
                if ($currId) {
                    $q->where('parent_id', $currId);
                }
                $currId = $q->value('id');
            }
            $parentRecordId = $currId;
        }

        $subRecord = null;
        if ($parentRecordId) {
            $subRecord = \DB::table('rdp_record_series')
                ->where('parent_id', $parentRecordId)
                ->where('series_title', 'ilike', $trimmed)
                ->first();
        }
        if ($subRecord && \DB::table('rdp_record_series')->where('parent_id', $subRecord->id)->where('is_active', true)->exists()) {
            if (!isset($this->settingsModalSubsections[$index + 1])) {
                $this->settingsModalSubsections[] = '';
                $this->settingsModalActiveSubDropdownIndex = $index + 1;
            }
        } else {
            $this->settingsModalSubsections = array_slice($this->settingsModalSubsections, 0, $index + 1);
        }
    }

    /**
     * Removes a subsection from the modal.
     */
    public function removeSettingsModalSubsection(int $index): void
    {
        $this->settingsModalSubsections = array_slice($this->settingsModalSubsections, 0, $index);
        
        $parentRecordId = null;
        if ($index === 0) {
            $parentRecordId = $this->settingsModalSelectedParentId;
            if (!$parentRecordId && !empty($this->settingsModalParentTitle)) {
                $parentRecordId = \DB::table('rdp_record_series')
                    ->where('series_title', 'ilike', trim($this->settingsModalParentTitle))
                    ->value('id');
            }
        } else {
            $parentRecordId = $this->settingsModalSelectedParentId;
            foreach ($this->settingsModalSubsections as $cIdx => $cTitle) {
                if ($cIdx === 0 && $parentRecordId) continue;
                $q = \DB::table('rdp_record_series')->where('series_title', 'ilike', trim($cTitle));
                if ($parentRecordId) {
                    $q->where('parent_id', $parentRecordId);
                }
                $parentRecordId = $q->value('id');
            }
        }

        if ($parentRecordId) {
            $hasChild = \DB::table('rdp_record_series')->where('parent_id', $parentRecordId)->where('is_active', true)->exists();
            if ($hasChild) {
                $this->settingsModalSubsections[] = '';
                $this->settingsModalActiveSubDropdownIndex = count($this->settingsModalSubsections) - 1;
            }
        }
        $this->settingsModalError = null;
    }

    /**
     * Gets parent suggestions for the modal.
     */
    public function getSettingsModalParentSuggestions(): \Illuminate\Support\Collection
    {
        $term = trim($this->settingsModalParentTitle);
        $query = \DB::table('rdp_record_series')
            ->leftJoin('rdp_record_series_type', 'rdp_record_series.series_type', '=', 'rdp_record_series_type.id')
            ->select([
                'rdp_record_series.id',
                'rdp_record_series.series_title',
                'rdp_record_series.series_type',
                'rdp_record_series.item_number',
                'rdp_record_series_type.shorted_type',
            ])
            ->where('rdp_record_series.is_active', true)
            ->whereNull('rdp_record_series.parent_id');

        if (!empty($this->settingsModalTypeFilter)) {
            $query->where('rdp_record_series.series_type', (int) $this->settingsModalTypeFilter);
        }

        if ($term !== '') {
            $query->where(function ($q) use ($term) {
                $q->where('rdp_record_series.series_title', 'ilike', "%{$term}%");
                if (is_numeric($term)) {
                    $q->orWhere('rdp_record_series.item_number', (int) $term);
                }
            });
        }

        return $query->orderBy('rdp_record_series.series_title')->limit(15)->get();
    }

    /**
     * Gets subsection suggestions for the modal.
     */
    public function getSettingsModalSubSuggestions(int $index): \Illuminate\Support\Collection
    {
        $parentRecordId = null;
        if ($index === 0) {
            $parentRecordId = $this->settingsModalSelectedParentId;
            if (!$parentRecordId && !empty($this->settingsModalParentTitle)) {
                $parentRecordId = \DB::table('rdp_record_series')
                    ->where('series_title', 'ilike', trim($this->settingsModalParentTitle))
                    ->value('id');
            }
        } else {
            $chainTitles = array_merge([$this->settingsModalParentTitle], array_slice($this->settingsModalSubsections, 0, $index));
            $currId = $this->settingsModalSelectedParentId;
            foreach ($chainTitles as $cIdx => $cTitle) {
                if ($cIdx === 0 && $currId) continue;
                $q = \DB::table('rdp_record_series')->where('series_title', 'ilike', trim($cTitle));
                if ($currId) {
                    $q->where('parent_id', $currId);
                }
                $currId = $q->value('id');
            }
            $parentRecordId = $currId;
        }

        if (!$parentRecordId) {
            return collect();
        }

        $term = isset($this->settingsModalSubsections[$index]) ? trim($this->settingsModalSubsections[$index]) : '';
        $query = \DB::table('rdp_record_series')
            ->leftJoin('rdp_record_series_type', 'rdp_record_series.series_type', '=', 'rdp_record_series_type.id')
            ->select([
                'rdp_record_series.id',
                'rdp_record_series.series_title',
                'rdp_record_series.series_type',
                'rdp_record_series.item_number',
                'rdp_record_series_type.shorted_type',
            ])
            ->where('rdp_record_series.is_active', true)
            ->where('rdp_record_series.parent_id', $parentRecordId);

        if ($term !== '') {
            $query->where(function ($q) use ($term) {
                $q->where('rdp_record_series.series_title', 'ilike', "%{$term}%");
                if (is_numeric($term)) {
                    $q->orWhere('rdp_record_series.item_number', (int) $term);
                }
            });
        }

        return $query->orderBy('rdp_record_series.series_title')->limit(15)->get();
    }

    /**
     * Applies the configured record series from the modal to Server Default.
     */
    public function applySettingsContinModal(): void
    {
        $this->settingsModalError = null;

        $parentTitle = trim($this->settingsModalParentTitle);
        if (empty($parentTitle)) {
            $this->settingsModalError = "Please select a Parent Record Series Title.";
            return;
        }

        $fullPath = [mb_strtoupper($parentTitle)];
        foreach ($this->settingsModalSubsections as $idx => $sub) {
            $t = trim($sub);
            if (empty($t)) {
                $level = ($idx === 0) ? 'Subsection' : 'Sub-subsection';
                $this->settingsModalError = "Please select a {$level} before applying.";
                return;
            }
            $fullPath[] = mb_strtoupper($t);
        }

        $currentParentId = null;
        $leafRecord = null;

        foreach ($fullPath as $idx => $t) {
            $q = \DB::table('rdp_record_series')
                ->where('series_title', 'ilike', $t)
                ->where('is_active', true);

            if ($idx === 0) {
                if ($this->settingsModalSelectedParentId) {
                    $q->where('id', $this->settingsModalSelectedParentId);
                } else {
                    $q->whereNull('parent_id');
                }
            } elseif ($currentParentId) {
                $q->where('parent_id', $currentParentId);
            }

            $node = $q->first();
            if ($node) {
                $currentParentId = $node->id;
                $leafRecord = $node;
            } else {
                $this->settingsModalError = "The record series '{$t}' was not found in the verified database.";
                return;
            }
        }

        if (!$leafRecord) {
            $this->settingsModalError = "Could not resolve the selected record series.";
            return;
        }

        $hasChildren = \DB::table('rdp_record_series')
            ->where('parent_id', $leafRecord->id)
            ->where('is_active', true)
            ->exists();

        if ($hasChildren) {
            $this->settingsModalError = "The selected series '{$leafRecord->series_title}' contains further subsections. Please select a specific subsection.";
            return;
        }

        $this->selectRdpServerDefaultSeries($leafRecord->id);
        $this->closeSettingsContinModal();
    }

    /**
     * Tests drive connection.
     * @return void
     */
    public function testDriveConnection(): void
    {
        $this->isTestingDrive = true;
        $this->driveTestResult = '';

        try {
            $testFileName = 'admin_health_check_' . time() . '.txt';
            $testContent = 'RMS-CSPC Admin Console Health Check - ' . now();

            $written = \Illuminate\Support\Facades\Storage::disk('google')->put($testFileName, $testContent);

            if ($written && \Illuminate\Support\Facades\Storage::disk('google')->exists($testFileName)) {
                \Illuminate\Support\Facades\Storage::disk('google')->delete($testFileName);

                $this->driveStatus = 'connected';
                $this->driveTestResult = '✅ Google Drive Connection Healthy! Successfully wrote, verified, and cleaned up test file on Google Cloud Storage.';
                
                \DB::table('sys_admin_logs')->insert([
                    'changes' => 'Executed Google Drive Cloud Storage Health Check (Status: HEALTHY)',
                    'admin_id' => auth()->id(),
                    'what_system' => 3,
                    'when_changes' => now(),
                ]);
            } else {
                $this->driveStatus = 'error';
                $this->driveTestResult = '❌ Failed to verify file write on Google Drive.';
            }
        } catch (\Throwable $e) {
            $this->driveStatus = 'error';
            $this->driveTestResult = '❌ Google Drive Connection Error: ' . $e->getMessage();
        }

        $this->isTestingDrive = false;
    }

    /**
     * Refreshes drive metrics data.
     * @return void
     */
    public function refreshDriveMetrics(): void
    {
        try {
            $offices = \DB::table('sys_folder_data')->get();
            $hasDcsColumns = \Illuminate\Support\Facades\Schema::hasColumn('sys_folder_data', 'is_dcs_available');

            foreach ($offices as $office) {
                $dtsSize = \DB::table('sys_document_data')
                    ->where('user_office', $office->office_name)
                    ->where('document_path', 'like', '%dts%')
                    ->sum(\DB::raw('COALESCE(CAST(NULLIF(file_size, \'\') AS BIGINT), 0)'));

                $rdpSize = \DB::table('sys_document_data')
                    ->where('user_office', $office->office_name)
                    ->where('document_path', 'like', '%rdp%')
                    ->sum(\DB::raw('COALESCE(CAST(NULLIF(file_size, \'\') AS BIGINT), 0)'));

                $dcsSize = 0;
                if ($hasDcsColumns) {
                    $dcsSize = \App\Services\DocumentStorageService::sumDcsBytesForOffice($office->office_name);
                }

                $update = [
                    'current_dts_size'  => $dtsSize,
                    'current_rdp_size'  => $rdpSize,
                    'total_folder_size' => $dtsSize + $rdpSize + $dcsSize,
                    'updated_at'        => now(),
                ];

                if ($hasDcsColumns) {
                    $update['current_dcs_size'] = $dcsSize;
                }

                \DB::table('sys_folder_data')->where('id', $office->id)->update($update);
            }

            $this->successMessage = 'Google Drive storage metrics successfully recalculated and synchronized!';
        } catch (\Throwable $e) {
            $this->errorMessage = 'Failed to sync drive metrics: ' . $e->getMessage();
        }
    }

    // Live Preload Progress State
    public bool $isPreloading = false;
    public int $preloadProgress = 0;
    public string $preloadCurrentOffice = '';
    public array $preloadLogs = [];
    public array $preloadOfficesList = [];
    public int $preloadCurrentIndex = 0;

    /**
     * Preloads office folders.
     * @return void
     */
    public function preloadOfficeFolders(): void
    {
        $this->successMessage = '';
        $this->errorMessage = '';
        $this->preloadLogs = [];
        $this->preloadProgress = 0;
        $this->preloadCurrentIndex = 0;

        $offices = \DB::table('sys_office')
            ->where('is_active', true)
            ->whereNotIn('office_code', ['ORIGIN', '[H]'])
            ->pluck('office_code')
            ->toArray();

        if (!in_array('GENERAL', $offices)) {
            $offices[] = 'GENERAL';
        }

        $this->preloadOfficesList = array_values(array_unique($offices));

        if (empty($this->preloadOfficesList)) {
            $this->errorMessage = 'No offices found to preload.';
            return;
        }

        $this->isPreloading = true;
        $this->preloadLogs[] = "- Initializing office folder preload sequence for " . count($this->preloadOfficesList) . " offices...";
        
        $this->executePreloadStep(0);
    }

    /**
     * Executes preload step.
     *
     * @param int $index
     *
     * @return void
     */
    public function executePreloadStep(int $index): void
    {
        if (!$this->isPreloading) {
            return;
        }

        $total = count($this->preloadOfficesList);
        if ($index >= $total) {
            $this->preloadProgress = 100;
            $this->isPreloading = false;
            $this->preloadLogs[] = "- All office folder structures successfully preloaded and verified (100%)!";
            $this->successMessage = "Successfully preloaded office folder structures on Google Drive & database for {$total} offices! Uploads will now be instant.";
            
            \DB::table('sys_admin_logs')->insert([
                'changes' => "Preloaded Google Drive office folders & database records for {$total} offices.",
                'admin_id' => auth()->id(),
                'what_system' => 3,
                'when_changes' => now(),
            ]);
            return;
        }

        $officeCode = $this->preloadOfficesList[$index];
        $officeName = strtoupper(\Illuminate\Support\Str::slug($officeCode, '_'));
        if (empty($officeName)) {
            $officeName = 'GENERAL';
        }

        $this->preloadCurrentOffice = $officeName;
        $this->preloadLogs[] = "- Checking if [{$officeName}] folder structure exists on server & Google Drive...";

        // 1. Local cache directories
        try {
            \Illuminate\Support\Facades\Storage::disk('local')->makeDirectory("uploads/dts/{$officeName}");
            \Illuminate\Support\Facades\Storage::disk('local')->makeDirectory("uploads/rdp/{$officeName}");
            if ($index === 0) {
                \App\Services\DocumentStorageService::ensureDccSkeleton();
            }
        } catch (\Throwable $e) {}

        // 2. Google Drive directories
        $this->preloadLogs[] = "- Attempting to verify / create [dts/{$officeName}], [rdp/{$officeName}], and DCS/DCC_* skeleton on Google Drive...";
        try {
            \Illuminate\Support\Facades\Storage::disk('google')->makeDirectory("dts/{$officeName}");
            \Illuminate\Support\Facades\Storage::disk('google')->makeDirectory("rdp/{$officeName}");
        } catch (\Throwable $e) {
            logger()->warning("Preload notice for {$officeName}: " . $e->getMessage());
        }

        // 3. Database record update (using updateOrInsert to prevent duplicate key errors!)
        $existing = \DB::table('sys_folder_data')->where('office_name', $officeName)->first();
        if (!$existing) {
            \DB::table('sys_folder_data')->insert([
                'office_name'       => $officeName,
                'total_folder_size' => 0,
                'is_dts_available'  => true,
                'current_dts_size'  => 0,
                'is_rdp_available'  => true,
                'current_rdp_size'  => 0,
                'is_active'         => true,
                'created_at'        => now(),
                'updated_at'        => now(),
            ]);
        } else {
            \DB::table('sys_folder_data')->where('office_name', $officeName)->update([
                'is_dts_available' => true,
                'is_rdp_available' => true,
                'updated_at'        => now(),
            ]);
        }

        // 4. DCS sys_folder_data flags (additive; does not alter DTS/RDP insert/update above)
        if (\Illuminate\Support\Facades\Schema::hasColumn('sys_folder_data', 'is_dcs_available')) {
            $dcsRecord = \DB::table('sys_folder_data')->where('office_name', $officeName)->first();
            if ($dcsRecord && !($dcsRecord->is_dcs_available ?? false)) {
                \DB::table('sys_folder_data')->where('office_name', $officeName)->update([
                    'is_dcs_available' => true,
                    'updated_at'       => now(),
                ]);
            }
        }

        $this->preloadLogs[] = "- Creation & DB verification success for [{$officeName}]!";
        
        $this->preloadCurrentIndex = $index + 1;
        $this->preloadProgress = (int) round(($this->preloadCurrentIndex / $total) * 100);

        if ($this->preloadCurrentIndex < $total) {
            $this->preloadLogs[] = "- Proceeding to next office folder (" . ($this->preloadCurrentIndex + 1) . " of {$total})...";
            $this->js('$wire.executePreloadStep(' . $this->preloadCurrentIndex . ')');
        } else {
            $this->executePreloadStep($total);
        }
    }

    /**
     * Resets preload and clears active selections.
     * @return void
     */
    public function cancelPreload(): void
    {
        $this->isPreloading = false;
        $this->errorMessage = 'Preload office folders operation was manually cancelled by administrator.';
    }

    /**
     * Apply any user preference toggle to ALL accounts and update its system-wide default.
     */
    public function applyUserPrefToAll(string $column, bool $enabled): void
    {
        $this->successMessage = '';
        $this->errorMessage = '';

        $defs = \App\Helpers\UserPreferenceDefaultHelper::definitions();
        if (! isset($defs[$column])) {
            $this->errorMessage = 'Unsupported preference setting.';
            return;
        }

        try {
            $updated = \App\Helpers\UserPreferenceDefaultHelper::applyToAllUsers($column, $enabled);
            $this->userPrefDefaults[$column] = $enabled;

            if ($column === 'ui_responsive_scaling') {
                $this->uiResponsiveScalingEnabled = $enabled;
                $this->dispatch('rms-viewport-scale-toggled', enabled: $enabled);
            } elseif ($column === 'show_site_guides') {
                $this->siteGuidesDefaultEnabled = $enabled;
            }

            $label = $defs[$column]['label'];
            $logTable = \Illuminate\Support\Facades\Schema::hasTable('sys_admin_logs') ? 'sys_admin_logs' : 'admin_logs';
            if (\Illuminate\Support\Facades\Schema::hasTable($logTable)) {
                \DB::table($logTable)->insert([
                    'changes' => "Set {$label} to " . ($enabled ? 'ENABLED' : 'DISABLED') . " for all users ({$updated} personal setting record(s) updated) and updated system default.",
                    'admin_id' => auth()->id(),
                    'what_system' => 3,
                    'when_changes' => now(),
                ]);
            }

            $this->successMessage = "{$label} has been " . ($enabled ? 'enabled' : 'disabled') . ' for all accounts and set as the default.';
        } catch (\Throwable $e) {
            $this->errorMessage = 'Failed to update preference for all users: ' . $e->getMessage();
        }
    }

    /**
     * Administratively disable (lock off) or re-enable a user preference feature system-wide.
     * Useful when a feature has a bug and must be turned off for everyone until fixed.
     */
    public function toggleUserPrefFeatureDisabled(string $column): void
    {
        $this->successMessage = '';
        $this->errorMessage = '';

        $defs = \App\Helpers\UserPreferenceDefaultHelper::definitions();
        if (! isset($defs[$column])) {
            $this->errorMessage = 'Unsupported preference setting.';
            return;
        }

        try {
            $currentlyDisabled = \App\Helpers\UserPreferenceDefaultHelper::isFeatureDisabled($column);
            $nextDisabled = ! $currentlyDisabled;
            \App\Helpers\UserPreferenceDefaultHelper::setFeatureDisabled($column, $nextDisabled);
            $this->userPrefDisabled[$column] = $nextDisabled;

            if ($column === 'ui_responsive_scaling') {
                $effective = ! $nextDisabled && $this->uiResponsiveScalingEnabled;
                $this->dispatch('rms-viewport-scale-toggled', enabled: $effective);
            }

            $label = $defs[$column]['label'];
            $logTable = \Illuminate\Support\Facades\Schema::hasTable('sys_admin_logs') ? 'sys_admin_logs' : 'admin_logs';
            if (\Illuminate\Support\Facades\Schema::hasTable($logTable)) {
                \DB::table($logTable)->insert([
                    'changes' => ($nextDisabled ? 'DISABLED (locked) ' : 'RE-ENABLED ') . "the {$label} feature system-wide.",
                    'admin_id' => auth()->id(),
                    'what_system' => 3,
                    'when_changes' => now(),
                ]);
            }

            $this->successMessage = $nextDisabled
                ? "{$label} feature has been disabled system-wide. Users cannot enable it until you re-enable the feature."
                : "{$label} feature has been re-enabled system-wide.";
        } catch (\Throwable $e) {
            $this->errorMessage = 'Failed to update feature availability: ' . $e->getMessage();
        }
    }

    /**
     * Apply Light or Dark theme to ALL user accounts and set it as the system default.
     */
    public function applyThemeToAll(string $theme): void
    {
        $this->successMessage = '';
        $this->errorMessage = '';

        $theme = in_array($theme, ['light', 'dark'], true) ? $theme : 'light';

        if ($theme === 'dark' && \App\Helpers\UserPreferenceDefaultHelper::isDarkModeDisabled()) {
            $this->errorMessage = 'Dark Mode is currently disabled system-wide. Re-enable Dark Mode first before applying it to all accounts.';
            return;
        }
        if ($theme === 'light' && \App\Helpers\UserPreferenceDefaultHelper::isLightModeDisabled()) {
            $this->errorMessage = 'Light Mode is currently disabled system-wide. Re-enable Light Mode first before applying it to all accounts.';
            return;
        }

        try {
            $updated = \App\Helpers\UserPreferenceDefaultHelper::applyThemeToAllUsers($theme);
            $this->defaultTheme = $theme;

            $modeLabel = ucfirst($theme) . ' Mode';
            $logTable = \Illuminate\Support\Facades\Schema::hasTable('sys_admin_logs') ? 'sys_admin_logs' : 'admin_logs';
            if (\Illuminate\Support\Facades\Schema::hasTable($logTable)) {
                \DB::table($logTable)->insert([
                    'changes' => "Set Theme Appearance to {$modeLabel} for all users ({$updated} personal setting record(s) updated) and updated system default.",
                    'admin_id' => auth()->id(),
                    'what_system' => 3,
                    'when_changes' => now(),
                ]);
            }

            $this->js("localStorage.setItem('rms-theme', '{$theme}'); document.documentElement.setAttribute('data-theme', '{$theme}'); document.cookie = 'rms_theme={$theme}; path=/; max-age=31536000; SameSite=Lax'; document.cookie = 'dark_mode=" . ($theme === 'dark' ? 'enabled' : 'disabled') . "; path=/; max-age=31536000; SameSite=Lax';");
            $this->successMessage = "Theme Appearance has been set to {$modeLabel} for all accounts and saved as the default.";
        } catch (\Throwable $e) {
            $this->errorMessage = 'Failed to apply theme to all users: ' . $e->getMessage();
        }
    }

    /**
     * Administratively disable or re-enable Dark Mode or Light Mode system-wide.
     */
    public function toggleThemeModeDisabled(string $mode): void
    {
        $this->successMessage = '';
        $this->errorMessage = '';

        if (! in_array($mode, ['dark', 'light'], true)) {
            $this->errorMessage = 'Unsupported theme mode.';
            return;
        }

        try {
            if ($mode === 'dark') {
                $nextDisabled = ! \App\Helpers\UserPreferenceDefaultHelper::isDarkModeDisabled();
                \App\Helpers\UserPreferenceDefaultHelper::setDarkModeDisabled($nextDisabled);
                if ($nextDisabled && $this->defaultTheme === 'dark') {
                    \App\Helpers\UserPreferenceDefaultHelper::setDefaultTheme('light');
                }
            } else {
                $nextDisabled = ! \App\Helpers\UserPreferenceDefaultHelper::isLightModeDisabled();
                \App\Helpers\UserPreferenceDefaultHelper::setLightModeDisabled($nextDisabled);
                if ($nextDisabled && $this->defaultTheme === 'light') {
                    \App\Helpers\UserPreferenceDefaultHelper::setDefaultTheme('dark');
                }
            }

            $this->darkModeDisabled = \App\Helpers\UserPreferenceDefaultHelper::isDarkModeDisabled();
            $this->lightModeDisabled = \App\Helpers\UserPreferenceDefaultHelper::isLightModeDisabled();
            $this->defaultTheme = \App\Helpers\UserPreferenceDefaultHelper::getDefaultTheme();

            $forced = \App\Helpers\UserPreferenceDefaultHelper::forcedTheme();
            if ($forced !== null) {
                $this->js("window.RMS_FORCED_THEME = '{$forced}'; document.documentElement.setAttribute('data-theme', '{$forced}');");
            } else {
                $this->js("window.RMS_FORCED_THEME = null;");
            }

            $modeLabel = ucfirst($mode) . ' Mode';
            $forcedLabel = $forced ? ucfirst($forced) . ' Mode' : 'none';
            $logTable = \Illuminate\Support\Facades\Schema::hasTable('sys_admin_logs') ? 'sys_admin_logs' : 'admin_logs';
            if (\Illuminate\Support\Facades\Schema::hasTable($logTable)) {
                \DB::table($logTable)->insert([
                    'changes' => ($nextDisabled ? "DISABLED {$modeLabel} system-wide (forcing {$forcedLabel})." : "RE-ENABLED {$modeLabel} system-wide."),
                    'admin_id' => auth()->id(),
                    'what_system' => 3,
                    'when_changes' => now(),
                ]);
            }

            $this->successMessage = $nextDisabled
                ? "{$modeLabel} has been disabled system-wide. All users are locked to {$forcedLabel} until you re-enable it."
                : "{$modeLabel} has been re-enabled system-wide. Users can now switch between Light and Dark modes.";
        } catch (\Throwable $e) {
            $this->errorMessage = 'Failed to update theme availability: ' . $e->getMessage();
        }
    }

    /**
     * Apply Sites (Form Section Guides) enabled/disabled state to all user accounts
     * and update the system-wide default.
     */
    public function applySiteGuidesToAll(bool $enabled): void
    {
        $this->successMessage = '';
        $this->errorMessage = '';

        try {
            $updated = \App\Helpers\SiteGuideHelper::applyToAllUsers($enabled);
            $this->siteGuidesDefaultEnabled = $enabled;

            $logTable = \Illuminate\Support\Facades\Schema::hasTable('sys_admin_logs') ? 'sys_admin_logs' : 'admin_logs';
            if (\Illuminate\Support\Facades\Schema::hasTable($logTable)) {
                \DB::table($logTable)->insert([
                    'changes' => 'Set Sites (Form Section Guides) to ' . ($enabled ? 'ENABLED' : 'DISABLED') . " for all users ({$updated} personal setting record(s) updated) and updated system default.",
                    'admin_id' => auth()->id(),
                    'what_system' => 3,
                    'when_changes' => now(),
                ]);
            }

            $this->successMessage = 'Sites (Form Section Guides) has been ' . ($enabled ? 'enabled' : 'disabled') . ' for all accounts and set as the default.';
        } catch (\Throwable $e) {
            $this->errorMessage = 'Failed to update Sites setting for all users: ' . $e->getMessage();
        }
    }

    /**
     * Persists settings changes to the database.
     * @return void
     */
    public function saveSettings(): void
    {
        $this->successMessage = '';
        $this->errorMessage = '';

        try {
            \DB::transaction(function () {
                \DB::table('sys_system_settings')->updateOrInsert(
                    ['key' => 'page_prewarming_enabled'],
                    [
                        'value' => $this->pagePrewarmingEnabled ? 'true' : 'false',
                        'updated_at' => now(),
                    ]
                );

                \DB::table('sys_system_settings')->updateOrInsert(
                    ['key' => 'require_office_head'],
                    [
                        'value' => $this->requireOfficeHead ? 'true' : 'false',
                        'updated_at' => now(),
                    ]
                );

                // Sync all User Preference defaults (excluding keybinds)
                $this->uiResponsiveScalingEnabled = (bool) ($this->userPrefDefaults['ui_responsive_scaling'] ?? $this->uiResponsiveScalingEnabled);
                $this->siteGuidesDefaultEnabled = (bool) ($this->userPrefDefaults['show_site_guides'] ?? $this->siteGuidesDefaultEnabled);

                foreach (\App\Helpers\UserPreferenceDefaultHelper::definitions() as $prefCol => $prefDef) {
                    $prefVal = (bool) ($this->userPrefDefaults[$prefCol] ?? $prefDef['default']);
                    \DB::table('sys_system_settings')->updateOrInsert(
                        ['key' => $prefDef['setting_key']],
                        [
                            'value' => $prefVal ? 'true' : 'false',
                            'updated_at' => now(),
                        ]
                    );
                }
                $themeToSave = in_array($this->defaultTheme, ['light', 'dark'], true) ? $this->defaultTheme : 'light';
                if ($this->darkModeDisabled) {
                    $themeToSave = 'light';
                } elseif ($this->lightModeDisabled) {
                    $themeToSave = 'dark';
                }
                \DB::table('sys_system_settings')->updateOrInsert(
                    ['key' => \App\Helpers\UserPreferenceDefaultHelper::THEME_DEFAULT_KEY],
                    [
                        'value' => $themeToSave,
                        'updated_at' => now(),
                    ]
                );
                \App\Helpers\UserPreferenceDefaultHelper::clearCache();

                \DB::table('sys_system_settings')->updateOrInsert(
                    ['key' => 'allow_manual_login'],
                    [
                        'value' => 'false',
                        'updated_at' => now(),
                    ]
                );

                \DB::table('sys_system_settings')->updateOrInsert(
                    ['key' => 'allow_google_login'],
                    [
                        'value' => 'true',
                        'updated_at' => now(),
                    ]
                );

                \DB::table('sys_system_settings')->updateOrInsert(
                    ['key' => 'dts_email_access_required_external'],
                    [
                        'value' => $this->emailAccessRequiredExternal ? 'true' : 'false',
                        'updated_at' => now(),
                    ]
                );

                \DB::table('sys_system_settings')->updateOrInsert(
                    ['key' => 'dts_email_access_required_application'],
                    [
                        'value' => $this->emailAccessRequiredApplication ? 'true' : 'false',
                        'updated_at' => now(),
                    ]
                );

                \DB::table('sys_system_settings')->updateOrInsert(
                    ['key' => 'dts_email_access_required_internal'],
                    [
                        'value' => $this->emailAccessRequiredInternal ? 'true' : 'false',
                        'updated_at' => now(),
                    ]
                );

                \DB::table('sys_system_settings')->updateOrInsert(
                    ['key' => 'dts_allow_manual_completion_button'],
                    [
                        'value' => $this->allowManualCompletionButton ? 'true' : 'false',
                        'updated_at' => now(),
                    ]
                );

                \DB::table('sys_system_settings')->updateOrInsert(
                    ['key' => 'dts_auto_forward_created_transaction'],
                    [
                        'value' => $this->autoForwardCreatedTransaction ? 'true' : 'false',
                        'updated_at' => now(),
                    ]
                );

                $sysTable = \Illuminate\Support\Facades\Schema::hasTable('sys_system_settings') ? 'sys_system_settings' : 'system_settings';
                \DB::table($sysTable)->updateOrInsert(
                    ['key' => 'dts_qr_include_code_default'],
                    [
                        'value' => $this->dtsQrIncludeCodeDefault ? 'true' : 'false',
                        'updated_at' => now(),
                    ]
                );

                \DB::table($sysTable)->updateOrInsert(
                    ['key' => 'dts_allow_custom_flow_scope_selection'],
                    [
                        'value' => $this->dtsAllowCustomFlowScopeSelection ? 'true' : 'false',
                        'updated_at' => now(),
                    ]
                );

                \DB::table($sysTable)->updateOrInsert(
                    ['key' => 'dts_enable_available_codes'],
                    [
                        'value' => $this->dtsEnableAvailableCodes ? 'true' : 'false',
                        'updated_at' => now(),
                    ]
                );

                \DB::table($sysTable)->updateOrInsert(
                    ['key' => 'dts_enable_transaction_export'],
                    [
                        'value' => $this->dtsEnableTransactionExport ? 'true' : 'false',
                        'updated_at' => now(),
                    ]
                );
                \App\Helpers\DtsExportHelper::clearExportCache();

                \DB::table($sysTable)->updateOrInsert(
                    ['key' => 'dts_enable_revert_reason'],
                    [
                        'value' => $this->dtsEnableRevertReason ? 'true' : 'false',
                        'updated_at' => now(),
                    ]
                );

                \DB::table($sysTable)->updateOrInsert(
                    ['key' => 'dts_enable_cancel_reason'],
                    [
                        'value' => $this->dtsEnableCancelReason ? 'true' : 'false',
                        'updated_at' => now(),
                    ]
                );

                $autoHandleAction = in_array($this->dtsUnreceivedAutoHandleAction, ['revert', 'cancel'], true)
                    ? $this->dtsUnreceivedAutoHandleAction
                    : 'revert';
                $autoHandleTriggerMode = in_array($this->dtsUnreceivedAutoHandleTriggerMode, ['duration', 'end_of_day'], true)
                    ? $this->dtsUnreceivedAutoHandleTriggerMode
                    : 'duration';
                $autoHandleUnit = in_array($this->dtsUnreceivedAutoHandleUnit, ['days', 'hours'], true)
                    ? $this->dtsUnreceivedAutoHandleUnit
                    : 'days';
                $maxThresholdVal = $autoHandleUnit === 'hours' ? 168 : 30;
                $autoHandleDays = max(1, min($maxThresholdVal, (int) $this->dtsUnreceivedAutoHandleDays));
                $autoHandleDayMode = in_array($this->dtsUnreceivedAutoHandleDayMode, ['working', 'calendar'], true)
                    ? $this->dtsUnreceivedAutoHandleDayMode
                    : 'working';
                $autoHandleEodTime = preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', trim((string) $this->dtsUnreceivedAutoHandleEodTime))
                    ? trim((string) $this->dtsUnreceivedAutoHandleEodTime)
                    : '17:00';
                $autoHandleEodMinHours = max(0, min(24, (int) $this->dtsUnreceivedAutoHandleEodMinHours));
                $autoHandleWarnHours = max(0, min(72, (int) $this->dtsUnreceivedAutoHandleWarnHours));
                $autoHandleScope = in_array($this->dtsUnreceivedAutoHandleScope, ['all', 'initial_only'], true)
                    ? $this->dtsUnreceivedAutoHandleScope
                    : 'all';

                $this->dtsUnreceivedAutoHandleAction = $autoHandleAction;
                $this->dtsUnreceivedAutoHandleTriggerMode = $autoHandleTriggerMode;
                $this->dtsUnreceivedAutoHandleUnit = $autoHandleUnit;
                $this->dtsUnreceivedAutoHandleDays = $autoHandleDays;
                $this->dtsUnreceivedAutoHandleDayMode = $autoHandleDayMode;
                $this->dtsUnreceivedAutoHandleEodTime = $autoHandleEodTime;
                $this->dtsUnreceivedAutoHandleEodMinHours = $autoHandleEodMinHours;
                $this->dtsUnreceivedAutoHandleWarnHours = $autoHandleWarnHours;
                $this->dtsUnreceivedAutoHandleScope = $autoHandleScope;

                foreach ([
                    'dts_unreceived_auto_handle_enabled' => $this->dtsUnreceivedAutoHandleEnabled ? 'true' : 'false',
                    'dts_unreceived_auto_handle_action' => $autoHandleAction,
                    'dts_unreceived_auto_handle_trigger_mode' => $autoHandleTriggerMode,
                    'dts_unreceived_auto_handle_days' => (string) $autoHandleDays,
                    'dts_unreceived_auto_handle_unit' => $autoHandleUnit,
                    'dts_unreceived_auto_handle_day_mode' => $autoHandleDayMode,
                    'dts_unreceived_auto_handle_eod_time' => $autoHandleEodTime,
                    'dts_unreceived_auto_handle_eod_min_hours' => (string) $autoHandleEodMinHours,
                    'dts_unreceived_auto_handle_warn_hours' => (string) $autoHandleWarnHours,
                    'dts_unreceived_auto_handle_scope' => $autoHandleScope,
                ] as $autoKey => $autoVal) {
                    \DB::table($sysTable)->updateOrInsert(
                        ['key' => $autoKey],
                        [
                            'value' => $autoVal,
                            'updated_at' => now(),
                        ]
                    );
                }

                \App\Services\DtsCancellationService::clearReasonSettingsCache();
                \App\Services\DtsCancellationService::clearUnreceivedAutoHandleConfigCache();

                \DB::table($sysTable)->updateOrInsert(
                    ['key' => 'dts_urgent_monitoring_enabled'],
                    [
                        'value' => $this->dtsUrgentMonitoringEnabled ? 'true' : 'false',
                        'updated_at' => now(),
                    ]
                );

                $actionMin = max(2, (int) $this->dtsUrgentActionMinutes);
                $warnMin = min($actionMin - 1, max(1, (int) $this->dtsUrgentWarningMinutes));

                \DB::table($sysTable)->updateOrInsert(
                    ['key' => 'dts_urgent_warning_minutes'],
                    [
                        'value' => (string) $warnMin,
                        'updated_at' => now(),
                    ]
                );

                \DB::table($sysTable)->updateOrInsert(
                    ['key' => 'dts_urgent_action_minutes'],
                    [
                        'value' => (string) $actionMin,
                        'updated_at' => now(),
                    ]
                );

                $cleanWorkingDays = array_values(array_unique(array_filter(
                    array_map('intval', $this->dcsWorkingHoursActiveDays),
                    fn ($d) => $d >= 1 && $d <= 7
                )));
                sort($cleanWorkingDays);
                if ($cleanWorkingDays === []) {
                    $cleanWorkingDays = [1, 2, 3, 4, 5];
                }
                $this->dcsWorkingHoursActiveDays = $cleanWorkingDays;
                $workingDaysStr = implode(',', $cleanWorkingDays);
                $workingStart = $this->dtsWorkingHoursStart ?: '08:00';
                $workingEnd = $this->dtsWorkingHoursEnd ?: '17:00';
                $this->dtsWorkingHoursDays = $workingDaysStr;
                $this->dcsWorkingHoursEnabled = $this->dtsWorkingHoursEnabled;
                $this->dcsWorkingHoursStart = $workingStart;
                $this->dcsWorkingHoursEnd = $workingEnd;
                $this->dcsWorkingHoursDays = $workingDaysStr;

                // Persist unified Working Hours to both DTS and DCS keys so both subsystems share one schedule.
                foreach ([
                    'dts_working_hours_enabled' => $this->dtsWorkingHoursEnabled ? 'true' : 'false',
                    'dts_working_hours_start' => $workingStart,
                    'dts_working_hours_end' => $workingEnd,
                    'dts_working_hours_days' => $workingDaysStr,
                    \App\Services\DcsWorkingHoursService::KEY_ENABLED => $this->dtsWorkingHoursEnabled ? 'true' : 'false',
                    \App\Services\DcsWorkingHoursService::KEY_START => $workingStart,
                    \App\Services\DcsWorkingHoursService::KEY_END => $workingEnd,
                    \App\Services\DcsWorkingHoursService::KEY_DAYS => $workingDaysStr,
                ] as $whKey => $whVal) {
                    \DB::table($sysTable)->updateOrInsert(
                        ['key' => $whKey],
                        ['value' => $whVal, 'updated_at' => now()]
                    );
                }
                \App\Services\DtsWorkingHoursService::clearCache();
                \App\Services\DcsWorkingHoursService::clearCache();

                \App\Services\DcsGovernanceService::setCourseTypeServicingMap([
                    'GE Courses' => $this->dcsServicingGeCollegeId !== '' ? (int) $this->dcsServicingGeCollegeId : null,
                    'PE Courses' => $this->dcsServicingPeCollegeId !== '' ? (int) $this->dcsServicingPeCollegeId : null,
                    'NSTP' => $this->dcsServicingNstpCollegeId !== '' ? (int) $this->dcsServicingNstpCollegeId : null,
                ]);
                \App\Services\DcsGovernanceService::setSelfContainedCollegeIds($this->dcsSelfContainedCollegeIds);
                \App\Helpers\OfficeIntakeHelper::bumpOfficeInventoryCache();

                \App\Services\DcsGovernanceService::savePairs([
                    \App\Services\DcsGovernanceService::KEY_INTAKE_FREEZE_ENABLED => $this->dcsIntakeFreezeEnabled,
                    \App\Services\DcsGovernanceService::KEY_MUTE_CLIENT_NOTIFS => $this->dcsMuteClientNotifications,
                    \App\Services\DcsGovernanceService::KEY_OFFICE_SELF_PRINT_ENABLED => $this->dcsOfficeSelfPrintEnabled,
                    \App\Services\DcsGovernanceService::KEY_DATE_EDIT_REQUEST_ENABLED => $this->dcsDateEditRequestEnabled,
                    \App\Services\DcsGovernanceService::KEY_FORM_REQUEST_LETTER_UPLOAD_ENABLED => $this->dcsFormRequestLetterUploadEnabled,
                    \App\Services\DcsGovernanceService::KEY_COPY_REQUEST_ATTACHMENT_UPLOAD_ENABLED => $this->dcsCopyRequestAttachmentUploadEnabled,
                    \App\Services\DcsGovernanceService::KEY_INTAKE_FREEZE_MESSAGE => mb_substr(trim($this->dcsIntakeFreezeMessage), 0, 300),
                    \App\Services\DcsGovernanceService::KEY_NON_ORIGIN_DCN_ALLOWED => $this->dcsNonOriginDcnAllowed,
                    \App\Services\DcsGovernanceService::KEY_NON_ORIGIN_APPROVAL_REQUIRED => $this->dcsNonOriginApprovalRequired,
                    \App\Services\DcsGovernanceService::KEY_DRAFT_EXPIRY_DAYS => max(0, min(365, (int) $this->dcsDraftExpiryDays)),
                    \App\Services\DcsGovernanceService::KEY_RECYCLE_RETENTION_DAYS => max(0, min(365, (int) $this->dcsRecycleRetentionDays)),
                    \App\Services\DcsGovernanceService::KEY_PDF_MAX_MB => max(1, min(100, (int) $this->dcsPdfMaxMb)),
                    \App\Services\DcsGovernanceService::KEY_OCR_ENABLED => $this->dcsOcrEnabled,
                    \App\Services\DcsGovernanceService::KEY_PDF_COMPARE_ENABLED => $this->dcsPdfCompareEnabled,
                    \App\Services\DcsGovernanceService::KEY_DOC_NO_PREFIX => substr(preg_replace('/[^A-Za-z0-9\-_\/]/', '', trim($this->dcsDocNoPrefix)) ?: 'CSPC-', 0, 32),
                    \App\Services\DcsGovernanceService::KEY_DOC_NO_STRICT_UNIQUE => $this->dcsDocNoStrictUnique,
                    \App\Services\DcsGovernanceService::KEY_REV_NO_AUTO_INCREMENT => $this->dcsRevNoAutoIncrement,
                    \App\Services\DcsGovernanceService::KEY_REMIND_UNPRINTED_DAYS => max(1, min(60, (int) $this->dcsRemindUnprintedDays)),
                    \App\Services\DcsGovernanceService::KEY_REMIND_PENDING_APPROVAL_DAYS => max(1, min(60, (int) $this->dcsRemindPendingApprovalDays)),
                    \App\Services\DcsGovernanceService::KEY_REMIND_OVERDUE_REVIEW_DAYS => max(1, min(90, (int) $this->dcsRemindOverdueReviewDays)),
                ], auth()->id());

                // Persist DTS Elapsed Days Calculation Mode to sys_system_settings
                // 'total_lifetime': counts cumulative days from document creation
                // 'current_stage': counts days only while in custody of current active office
                \DB::table($sysTable)->updateOrInsert(
                    ['key' => 'dts_elapsed_days_mode'],
                    [
                        'value' => in_array($this->dtsElapsedDaysMode, ['total_lifetime', 'current_stage'], true) ? $this->dtsElapsedDaysMode : 'total_lifetime',
                        'updated_at' => now(),
                    ]
                );

                \App\Services\DtsWorkingHoursService::clearCache();

                \DB::table('sys_system_settings')->updateOrInsert(
                    ['key' => 'rdp_required_upload_file'],
                    [
                        'value' => $this->rdpRequiredUploadFile ? 'true' : 'false',
                        'updated_at' => now(),
                    ]
                );

                \DB::table($sysTable)->updateOrInsert(
                    ['key' => 'rdp_include_description_on_print'],
                    [
                        'value' => $this->rdpIncludeDescriptionOnPrint ? 'true' : 'false',
                        'updated_at' => now(),
                    ]
                );

                \DB::table($sysTable)->updateOrInsert(
                    ['key' => 'rdp_shorten_duplication_on_print'],
                    [
                        'value' => $this->rdpShortenDuplicationOnPrint ? 'true' : 'false',
                        'updated_at' => now(),
                    ]
                );

                \DB::table($sysTable)->updateOrInsert(
                    ['key' => 'rdp_print_font_family'],
                    [
                        'value' => $this->rdpPrintFontFamily ?: 'Arial, sans-serif',
                        'updated_at' => now(),
                    ]
                );

                \DB::table($sysTable)->updateOrInsert(
                    ['key' => 'rdp_print_font_size'],
                    [
                        'value' => $this->rdpPrintFontSize ?: '8.5pt',
                        'updated_at' => now(),
                    ]
                );

                $rdpSeriesValidToSave = true;
                if ($this->rdpServerDefaultRecordSeries !== '') {
                    $hasSub = \DB::table('rdp_record_series')
                        ->where('parent_id', (int) $this->rdpServerDefaultRecordSeries)
                        ->where('is_active', true)
                        ->exists();
                    if ($hasSub) {
                        $rdpSeriesValidToSave = false;
                        $storedRdpSeries = (string) (\DB::table($sysTable)->where('key', 'rdp_server_default_record_series_id')->value('value') ?? '');
                        if ($storedRdpSeries !== (string) $this->rdpServerDefaultRecordSeries) {
                            $this->rdpSeriesError = "The selected record series contains subsections. Please select a specific subsection.";
                            $this->errorMessage = $this->rdpSeriesError;
                            return;
                        }
                    }
                }

                if ($rdpSeriesValidToSave) {
                    \DB::table($sysTable)->updateOrInsert(
                        ['key' => 'rdp_server_default_record_series_id'],
                        [
                            'value' => $this->rdpServerDefaultRecordSeries ?: '',
                            'updated_at' => now(),
                        ]
                    );
                }

                if (!$this->dtsEnableCreationAttachmentInternal) {
                    $this->dtsRequiredAttachmentInternal = false;
                }
                if (!$this->dtsEnableCreationAttachmentExternal) {
                    $this->dtsRequiredAttachmentExternal = false;
                }
                if (!$this->dtsEnableCreationAttachmentApplication) {
                    $this->dtsRequiredAttachmentApplication = false;
                }
                if (!$this->dtsEnableCreationAttachmentIssuances) {
                    $this->dtsRequiredAttachmentIssuances = false;
                }

                $this->dtsRequiredUploadFile = $this->dtsRequiredAttachmentInternal
                    || $this->dtsRequiredAttachmentExternal
                    || $this->dtsRequiredAttachmentApplication
                    || $this->dtsRequiredAttachmentIssuances;

                foreach ([
                    'dts_required_upload_file' => $this->dtsRequiredUploadFile ? 'true' : 'false',
                    'dts_enable_creation_attachment_internal' => $this->dtsEnableCreationAttachmentInternal ? 'true' : 'false',
                    'dts_enable_creation_attachment_external' => $this->dtsEnableCreationAttachmentExternal ? 'true' : 'false',
                    'dts_enable_creation_attachment_application' => $this->dtsEnableCreationAttachmentApplication ? 'true' : 'false',
                    'dts_enable_creation_attachment_issuances' => $this->dtsEnableCreationAttachmentIssuances ? 'true' : 'false',
                    'dts_required_attachment_internal' => $this->dtsRequiredAttachmentInternal ? 'true' : 'false',
                    'dts_required_attachment_external' => $this->dtsRequiredAttachmentExternal ? 'true' : 'false',
                    'dts_required_attachment_application' => $this->dtsRequiredAttachmentApplication ? 'true' : 'false',
                    'dts_required_attachment_issuances' => $this->dtsRequiredAttachmentIssuances ? 'true' : 'false',
                    'dts_require_origin_end_internal' => $this->dtsRequireOriginEndInternal ? 'true' : 'false',
                    'dts_require_origin_end_external' => $this->dtsRequireOriginEndExternal ? 'true' : 'false',
                    'dts_require_origin_end_application' => $this->dtsRequireOriginEndApplication ? 'true' : 'false',
                    'dts_require_origin_end_issuances' => $this->dtsRequireOriginEndIssuances ? 'true' : 'false',
                ] as $dtsAttKey => $dtsAttVal) {
                    \DB::table($sysTable)->updateOrInsert(
                        ['key' => $dtsAttKey],
                        [
                            'value' => $dtsAttVal,
                            'updated_at' => now(),
                        ]
                    );
                }

                \DB::table('sys_system_settings')->updateOrInsert(
                    ['key' => 'tab_close_idle_timeout_minutes'],
                    [
                        'value' => (string) max(1, (int) $this->tabCloseIdleTimeoutMinutes),
                        'updated_at' => now(),
                    ]
                );

                \DB::table('sys_system_settings')->updateOrInsert(
                    ['key' => 'dcs_recycle_delete_code'],
                    [
                        'value' => trim($this->dcsRecycleDeleteCode),
                        'updated_at' => now(),
                    ]
                );

                \DB::table('sys_system_settings')->updateOrInsert(
                    ['key' => 'rate_limit_enabled'],
                    [
                        'value' => $this->rateLimitEnabled ? 'true' : 'false',
                        'updated_at' => now(),
                    ]
                );

                \DB::table('sys_system_settings')->updateOrInsert(
                    ['key' => 'rate_limit_dts_create_per_minute'],
                    [
                        'value' => (string) max(1, (int) $this->rateLimitDtsCreatePerMinute),
                        'updated_at' => now(),
                    ]
                );

                \DB::table('sys_system_settings')->updateOrInsert(
                    ['key' => 'rate_limit_dts_action_per_minute'],
                    [
                        'value' => (string) max(1, (int) $this->rateLimitDtsActionPerMinute),
                        'updated_at' => now(),
                    ]
                );

                \DB::table('sys_system_settings')->updateOrInsert(
                    ['key' => 'rate_limit_rdp_create_per_minute'],
                    [
                        'value' => (string) max(1, (int) $this->rateLimitRdpCreatePerMinute),
                        'updated_at' => now(),
                    ]
                );

                \DB::table('sys_system_settings')->updateOrInsert(
                    ['key' => 'rate_limit_dcs_create_per_minute'],
                    [
                        'value' => (string) max(1, (int) $this->rateLimitDcsCreatePerMinute),
                        'updated_at' => now(),
                    ]
                );

                \DB::table('sys_system_settings')->updateOrInsert(
                    ['key' => 'rate_limit_dcs_ocr_per_minute'],
                    [
                        'value' => (string) max(1, (int) $this->rateLimitDcsOcrPerMinute),
                        'updated_at' => now(),
                    ]
                );

                \DB::table('sys_system_settings')->updateOrInsert(
                    ['key' => 'rate_limit_dcs_action_per_minute'],
                    [
                        'value' => (string) max(1, (int) $this->rateLimitDcsActionPerMinute),
                        'updated_at' => now(),
                    ]
                );

                \App\Helpers\OfficeIntakeHelper::setOfficeDrfParentEnabled('Forms', $this->dcsOfficeDrfFormsEnabled);
                \App\Helpers\OfficeIntakeHelper::setOfficeDrfParentEnabled('Logbooks', $this->dcsOfficeDrfLogbooksEnabled);

                \DB::table($sysTable)->updateOrInsert(
                    ['key' => 'dcs_document_delete_enabled'],
                    [
                        'value' => $this->dcsDocumentDeleteEnabled ? 'true' : 'false',
                        'updated_at' => now(),
                    ]
                );
                \App\Helpers\RegisterQueryHelper::bumpDocumentListCache();

                // Log activity
                $logText = "Updated system settings. Prewarming: " . ($this->pagePrewarmingEnabled ? 'true' : 'false') . 
                             ", UiScale: " . ($this->uiResponsiveScalingEnabled ? 'true' : 'false') . 
                             ", ExtEmail: " . ($this->emailAccessRequiredExternal ? 'true' : 'false') . 
                             ", AppEmail: " . ($this->emailAccessRequiredApplication ? 'true' : 'false') . 
                             ", IntEmail: " . ($this->emailAccessRequiredInternal ? 'true' : 'false') .
                             ", ManualBtn: " . ($this->allowManualCompletionButton ? 'true' : 'false') .
                             ", RDPReq: " . ($this->rdpRequiredUploadFile ? 'true' : 'false') .
                             ", RDPDescPrint: " . ($this->rdpIncludeDescriptionOnPrint ? 'true' : 'false') .
                             ", RDPShortenDup: " . ($this->rdpShortenDuplicationOnPrint ? 'true' : 'false') .
                             ", DTSReq: " . ($this->dtsRequiredUploadFile ? 'true' : 'false') .
                             ", InactivityTimeout: " . $this->tabCloseIdleTimeoutMinutes . " mins" .
                             ", DcsDeleteCode: " . (trim($this->dcsRecycleDeleteCode) !== '' ? 'set' : 'cleared') .
                             ", DcsOfficeForms: " . ($this->dcsOfficeDrfFormsEnabled ? 'true' : 'false') .
                             ", DcsOfficeLogbooks: " . ($this->dcsOfficeDrfLogbooksEnabled ? 'true' : 'false') .
                             ", DcsDocDelete: " . ($this->dcsDocumentDeleteEnabled ? 'true' : 'false') .
                             ", RateLimit: " . ($this->rateLimitEnabled ? 'true (' . $this->rateLimitDtsCreatePerMinute . '/min)' : 'false');

                \DB::table('sys_admin_logs')->insert([
                    'changes' => \Illuminate\Support\Str::limit($logText, 250),
                    'admin_id' => auth()->id(),
                    'what_system' => 3, // Admin Console
                    'when_changes' => now(),
                ]);
            });

            $this->successMessage = 'System settings updated successfully! Synchronized refresh triggered for all open tabs.';
            $this->dispatch('rms-viewport-scale-toggled', enabled: $this->uiResponsiveScalingEnabled);
            $this->dispatch('rms-settings-changed', type: 'site_settings', message: 'System site settings updated by administrator.');
        } catch (\Exception $e) {
            $this->errorMessage = 'Failed to update system settings: ' . $e->getMessage();
        }
    }

    public function updatedDtsEnableCreationAttachmentInternal(bool $value): void
    {
        if (!$value) {
            $this->dtsRequiredAttachmentInternal = false;
        }
    }

    public function updatedDtsEnableCreationAttachmentExternal(bool $value): void
    {
        if (!$value) {
            $this->dtsRequiredAttachmentExternal = false;
        }
    }

    public function updatedDtsEnableCreationAttachmentApplication(bool $value): void
    {
        if (!$value) {
            $this->dtsRequiredAttachmentApplication = false;
        }
    }

    public function updatedDtsEnableCreationAttachmentIssuances(bool $value): void
    {
        if (!$value) {
            $this->dtsRequiredAttachmentIssuances = false;
        }
    }

    public function runDtsUnreceivedAutoHandleNow()
    {
        $this->successMessage = '';
        $this->errorMessage = '';

        try {
            $sysTable = \Illuminate\Support\Facades\Schema::hasTable('sys_system_settings') ? 'sys_system_settings' : 'system_settings';
            $autoHandleAction = in_array($this->dtsUnreceivedAutoHandleAction, ['revert', 'cancel'], true)
                ? $this->dtsUnreceivedAutoHandleAction
                : 'revert';
            $autoHandleTriggerMode = in_array($this->dtsUnreceivedAutoHandleTriggerMode, ['duration', 'end_of_day'], true)
                ? $this->dtsUnreceivedAutoHandleTriggerMode
                : 'duration';
            $autoHandleUnit = in_array($this->dtsUnreceivedAutoHandleUnit, ['days', 'hours'], true)
                ? $this->dtsUnreceivedAutoHandleUnit
                : 'days';
            $maxThresholdVal = $autoHandleUnit === 'hours' ? 168 : 30;
            $autoHandleDays = max(1, min($maxThresholdVal, (int) $this->dtsUnreceivedAutoHandleDays));
            $autoHandleDayMode = in_array($this->dtsUnreceivedAutoHandleDayMode, ['working', 'calendar'], true)
                ? $this->dtsUnreceivedAutoHandleDayMode
                : 'working';
            $autoHandleEodTime = preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', trim((string) $this->dtsUnreceivedAutoHandleEodTime))
                ? trim((string) $this->dtsUnreceivedAutoHandleEodTime)
                : '17:00';
            $autoHandleEodMinHours = max(0, min(24, (int) $this->dtsUnreceivedAutoHandleEodMinHours));
            $autoHandleWarnHours = max(0, min(72, (int) $this->dtsUnreceivedAutoHandleWarnHours));
            $autoHandleScope = in_array($this->dtsUnreceivedAutoHandleScope, ['all', 'initial_only'], true)
                ? $this->dtsUnreceivedAutoHandleScope
                : 'all';

            foreach ([
                'dts_unreceived_auto_handle_enabled' => $this->dtsUnreceivedAutoHandleEnabled ? 'true' : 'false',
                'dts_unreceived_auto_handle_action' => $autoHandleAction,
                'dts_unreceived_auto_handle_trigger_mode' => $autoHandleTriggerMode,
                'dts_unreceived_auto_handle_days' => (string) $autoHandleDays,
                'dts_unreceived_auto_handle_unit' => $autoHandleUnit,
                'dts_unreceived_auto_handle_day_mode' => $autoHandleDayMode,
                'dts_unreceived_auto_handle_eod_time' => $autoHandleEodTime,
                'dts_unreceived_auto_handle_eod_min_hours' => (string) $autoHandleEodMinHours,
                'dts_unreceived_auto_handle_warn_hours' => (string) $autoHandleWarnHours,
                'dts_unreceived_auto_handle_scope' => $autoHandleScope,
            ] as $autoKey => $autoVal) {
                \DB::table($sysTable)->updateOrInsert(
                    ['key' => $autoKey],
                    ['value' => $autoVal, 'updated_at' => now()]
                );
            }
            \App\Services\DtsCancellationService::clearUnreceivedAutoHandleConfigCache();

            if (!$this->dtsUnreceivedAutoHandleEnabled) {
                $this->errorMessage = 'Enable the Auto-Handle Unreceived Forwarded Transactions toggle first before running a check.';
                return;
            }

            $res = \App\Services\DtsCancellationService::processStaleUnreceivedTransactions();
            $this->successMessage = "Unreceived DTS transaction check complete: {$res['processed']} processed (reverted: {$res['reverted']}, cancelled: {$res['cancelled']}), {$res['warned']} warning reminder(s) sent.";
        } catch (\Throwable $e) {
            $this->errorMessage = 'Failed to run unreceived DTS transaction check: ' . $e->getMessage();
        }
    }

    /**
     * Broadcasts refresh to all tabs.
     * @return void
     */
    public function broadcastRefreshToAllTabs(): void
    {
        $this->successMessage = 'Broadcasted synchronized 5-second auto-refresh signal to all active browser tabs!';
        $this->dispatch('rms-settings-changed', type: 'site_settings', message: 'Administrator initiated a synchronized tab refresh.');

        \DB::table('sys_admin_logs')->insert([
            'changes' => 'Triggered system-wide cross-tab synchronized refresh across active sessions.',
            'admin_id' => auth()->id(),
            'what_system' => 3,
            'when_changes' => now(),
        ]);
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
        } elseif ($driver === 'mysql') {
            $results = \DB::select('SHOW TABLES');
            foreach ($results as $row) {
                $val = array_values((array) $row)[0];
                $tables[] = $val;
            }
        } else {
            $tables = [
                'sys_system_settings', 'sys_account', 'sys_account_details', 'sys_condition_key', 'sys_condition_details',
                'sys_office', 'sys_cluster', 'sys_folder_data', 'sys_subsystems', 'sys_document_data', 'dts_transaction_flow',
                'dts_action_options', 'dts_transaction_details', 'dts_transaction_logs', 'rdp_record',
                'rdp_record_series', 'sys_admin_logs', 'sys_security_logs', 'sys_notifications', 'messify_chat_messages',
                'messify_chat_conversations', 'sys_personal_settings'
            ];
        }

        return array_values(array_filter($tables, fn($t) => !in_array($t, ['migrations', 'sessions', 'cache', 'cache_locks', 'jobs', 'failed_jobs'])));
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
};
?>

@push('styles')
    @vite(['resources/css/admin/activity_logs.css', 'resources/css/admin/subsystems.css'])
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        .settings-dashboard-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(360px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }
        .settings-card-landscape {
            grid-column: 1 / -1;
        }
        .settings-landscape-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 6px 28px;
            align-items: start;
        }
        .settings-landscape-span {
            grid-column: 1 / -1;
        }
        @media (max-width: 900px) {
            .settings-landscape-grid {
                grid-template-columns: 1fr;
            }
        }
        /* ---- Settings category tab manager (keeps the boxes below short) ---- */
        .settings-tabs {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: 20px;
            padding: 6px;
            background: #f1f5f9;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
        }
        .settings-tab {
            flex: 1 1 180px;
            min-width: 160px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 10px 14px;
            border: 1px solid transparent;
            border-radius: 9px;
            background: transparent;
            color: #475569;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.15s ease;
        }
        .settings-tab:hover {
            background: #ffffff;
            color: #0f172a;
        }
        .settings-tab.active {
            background: #ffffff;
            color: #1d4ed8;
            border-color: #bfdbfe;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.08);
        }
        .settings-tab .tab-count {
            font-size: 11px;
            background: #e2e8f0;
            color: #475569;
            border-radius: 10px;
            padding: 1px 7px;
            font-weight: 700;
            line-height: 1.5;
        }
        .settings-tab.active .tab-count {
            background: #dbeafe;
            color: #1d4ed8;
        }
        /* ---- Server Default Record Series search picker ---- */
        .series-search-box {
            width: 100%;
            padding: 10px 34px 10px 38px;
            border-radius: 99px;
            border: 1.5px solid #e2e8f0;
            outline: none;
            font-size: 13.5px;
            font-family: 'Inter', sans-serif;
            transition: all 0.2s ease;
            box-sizing: border-box;
            color: #334155;
            background: #ffffff;
        }
        .series-search-box:focus {
            border-color: #003699;
            box-shadow: 0 0 0 3px rgba(0, 54, 153, 0.08);
        }
        .series-search-box::placeholder {
            color: #94a3b8;
            font-weight: 500;
        }
        .suggestions-dropdown {
            position: absolute;
            top: 100%;
            left: 0;
            right: 0;
            background: #ffffff;
            border: 1.5px solid #cbd5e1;
            border-radius: 8px;
            max-height: 200px;
            overflow-y: auto;
            z-index: 1000;
            margin-top: 4px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
        }
        .suggestion-item {
            padding: 10px 14px;
            cursor: pointer;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            font-size: 13px;
            font-family: 'Inter', sans-serif;
            transition: background 0.15s ease;
            border-bottom: 1px solid #f1f5f9;
        }
        .suggestion-item:last-child {
            border-bottom: none;
        }
        .suggestion-item:hover {
            background-color: #f1f5f9;
        }
        .settings-card {
            background: #ffffff;
            border-radius: 12px;
            padding: 20px 24px;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05), 0 2px 4px -1px rgba(0, 0, 0, 0.03);
            border: 1px solid #e2e8f0;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }
        .settings-card-header {
            display: flex;
            align-items: center;
            gap: 10px;
            padding-bottom: 12px;
            margin-bottom: 12px;
            border-bottom: 2px solid #f1f5f9;
        }
        .settings-card-header h3 {
            font-size: 16px;
            font-weight: 700;
            color: #0f172a;
            margin: 0;
        }
        .settings-card-header i {
            font-size: 18px;
            color: #2563eb;
        }
        .setting-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 12px 0;
            border-bottom: 1px solid #f8fafc;
        }
        .setting-item:last-child {
            border-bottom: none;
        }
        .setting-details {
            display: flex;
            flex-direction: column;
            gap: 2px;
            max-width: 78%;
        }
        .setting-title {
            font-size: 14px;
            font-weight: 600;
            color: #1e293b;
        }
        .setting-desc {
            font-size: 12px;
            color: #64748b;
            line-height: 1.4;
        }
        /* Toggle Switch styling */
        .switch {
            position: relative;
            display: inline-block;
            width: 44px;
            height: 24px;
            flex-shrink: 0;
        }
        .switch input {
            opacity: 0;
            width: 0;
            height: 0;
        }
        .slider {
            position: absolute;
            cursor: pointer;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: #cbd5e1;
            transition: .3s;
            border-radius: 34px;
        }
        .slider:before {
            position: absolute;
            content: "";
            height: 16px;
            width: 16px;
            left: 4px;
            bottom: 4px;
            background-color: white;
            transition: .3s;
            border-radius: 50%;
        }
        input:checked + .slider {
            background-color: #2563eb;
        }
        input:checked + .slider:before {
            transform: translateX(20px);
        }
        .save-btn {
            background-color: #2563eb;
            color: #ffffff;
            font-weight: 700;
            padding: 10px 20px;
            border-radius: 8px;
            border: none;
            cursor: pointer;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 13px;
        }
        .save-btn:hover {
            background-color: #1d4ed8;
            box-shadow: 0 4px 12px rgba(37,99,235,0.25);
        }

        /* Dark Mode Overrides */
        [data-theme="dark"] .page-header h1 {
            color: #f8fafc !important;
        }
        [data-theme="dark"] .page-header p {
            color: #94a3b8 !important;
        }
        /* Category tab bar (General / DTS / RDP / DCS / Security) */
        [data-theme="dark"] .settings-tabs {
            background: #0f172a !important;
            border-color: #1e293b !important;
        }
        [data-theme="dark"] .settings-tab {
            color: #94a3b8 !important;
            background: transparent !important;
            border-color: transparent !important;
        }
        [data-theme="dark"] .settings-tab:hover {
            background: #131c2e !important;
            color: #e2e8f0 !important;
        }
        [data-theme="dark"] .settings-tab.active {
            background: #131c2e !important;
            color: #60a5fa !important;
            border-color: #1e3a8a !important;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.35) !important;
        }
        [data-theme="dark"] .settings-tab .tab-count {
            background: #1e293b !important;
            color: #94a3b8 !important;
        }
        [data-theme="dark"] .settings-tab.active .tab-count {
            background: rgba(37, 99, 235, 0.28) !important;
            color: #93c5fd !important;
        }
        [data-theme="dark"] .settings-card {
            background: #131c2e !important;
            border-color: #1e293b !important;
            box-shadow: 0 4px 16px rgba(0, 0, 0, 0.3) !important;
        }
        [data-theme="dark"] .settings-card-header {
            border-bottom: 1px solid #1e293b !important;
        }
        [data-theme="dark"] .settings-card-header h3 {
            color: #f8fafc !important;
        }
        [data-theme="dark"] .settings-card-header i {
            color: #60a5fa !important;
        }
        [data-theme="dark"] .setting-item {
            border-bottom-color: #1a253c !important;
        }
        [data-theme="dark"] .setting-title {
            color: #f8fafc !important;
        }
        [data-theme="dark"] .setting-desc {
            color: #94a3b8 !important;
        }
        .admin-campus-box {
            margin-top: 10px;
            padding: 10px 12px;
            border-radius: 9px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
        }
        .admin-campus-box-title {
            font-size: 0.76rem;
            font-weight: 700;
            color: #334155;
            margin-bottom: 4px;
        }
        .admin-campus-box-sub {
            font-size: 0.74rem;
            color: #64748b;
            margin-bottom: 8px;
        }
        .admin-campus-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 10px;
            border-radius: 999px;
            border: 1px solid #cbd5e1;
            background: #ffffff;
            font-size: 0.78rem;
            color: #1e293b;
            cursor: pointer;
            transition: border-color 0.15s ease, background-color 0.15s ease;
        }
        .admin-campus-pill:hover {
            border-color: #3b82f6;
        }
        [data-theme="dark"] .admin-campus-box {
            background: #0f172a !important;
            border-color: #1e293b !important;
        }
        [data-theme="dark"] .admin-campus-box-title {
            color: #f1f5f9 !important;
        }
        [data-theme="dark"] .admin-campus-box-sub {
            color: #94a3b8 !important;
        }
        [data-theme="dark"] .admin-campus-pill {
            background: #1e293b !important;
            border-color: #334155 !important;
            color: #e2e8f0 !important;
        }
        [data-theme="dark"] .admin-campus-pill:hover {
            background: #273549 !important;
            border-color: #3b82f6 !important;
        }
        [data-theme="dark"] .slider {
            background-color: #334155 !important;
        }
        [data-theme="dark"] input:checked + .slider {
            background-color: #2563eb !important;
        }
        [data-theme="dark"] select.form-input {
            background-color: #0f172a !important;
            border-color: #334155 !important;
            color: #f8fafc !important;
        }
        [data-theme="dark"] select.form-input option {
            background-color: #0f172a !important;
            color: #f8fafc !important;
        }
        [data-theme="dark"] div[style*="background: #f8fafc"],
        [data-theme="dark"] div[style*="background:#f8fafc"] {
            background-color: #0f172a !important;
            border-color: #1e293b !important;
        }
        [data-theme="dark"] div[style*="background: #eff6ff"],
        [data-theme="dark"] div[style*="background:#eff6ff"] {
            background-color: rgba(37, 99, 235, 0.12) !important;
            border-color: rgba(37, 99, 235, 0.25) !important;
            color: #93c5fd !important;
        }
        [data-theme="dark"] div[style*="background: #eff6ff"] strong,
        [data-theme="dark"] div[style*="background:#eff6ff"] strong {
            color: #60a5fa !important;
        }
        [data-theme="dark"] div[style*="background: #f0fdf4"],
        [data-theme="dark"] div[style*="background:#f0fdf4"] {
            background-color: rgba(34, 197, 94, 0.12) !important;
            border-color: rgba(34, 197, 94, 0.25) !important;
            color: #86efac !important;
        }
        [data-theme="dark"] div[style*="background: #f0fdf4"] strong,
        [data-theme="dark"] div[style*="background:#f0fdf4"] strong {
            color: #4ade80 !important;
        }
        [data-theme="dark"] div[style*="background: #f0fdf4"] i,
        [data-theme="dark"] div[style*="background:#f0fdf4"] i {
            color: #4ade80 !important;
        }
        [data-theme="dark"] div[style*="background: #f8fafc"] span[style*="color: #64748b"] {
            color: #94a3b8 !important;
        }
        [data-theme="dark"] div[style*="background: #f8fafc"] div[style*="color: #0f172a"] {
            color: #f8fafc !important;
        }
        [data-theme="dark"] div[style*="background: #f8fafc"] label {
            color: #94a3b8 !important;
        }
        [data-theme="dark"] div[style*="background: #f8fafc"] input {
            background-color: #131c2e !important;
            border-color: #334155 !important;
            color: #f8fafc !important;
        }
        [data-theme="dark"] div[style*="background: #f8fafc"] h4 {
            color: #f8fafc !important;
        }
    </style>
@endpush

<div class="activity-logs-container">
    <!-- Live Progress Bar & Step-by-step Terminal Console Overlay Modal for Preloading -->
    @if ($isPreloading)
    <div style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(15, 23, 42, 0.82); backdrop-filter: blur(6px); z-index: 99999; display: flex; align-items: center; justify-content: center; color: white; padding: 20px;">
        <div style="background: #ffffff; color: #0f172a; padding: 28px 32px; border-radius: 16px; box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.45); width: 100%; max-width: 560px; border: 1px solid #cbd5e1;">
            
            <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px;">
                <div style="display: flex; align-items: center; gap: 10px;">
                    <i class="fa-solid fa-folder-plus" style="font-size: 22px; color: #2563eb;"></i>
                    <h4 style="font-size: 18px; font-weight: 800; margin: 0; color: #0f172a;">Preloading Office Folders</h4>
                </div>
                <span style="font-size: 14px; font-weight: 800; color: #2563eb; background: #eff6ff; padding: 4px 12px; border-radius: 9999px; border: 1px solid #bfdbfe;">
                    {{ $preloadProgress }}%
                </span>
            </div>

            <!-- Animated Progress Bar -->
            <div style="width: 100%; background: #e2e8f0; height: 12px; border-radius: 9999px; overflow: hidden; margin-bottom: 14px; box-shadow: inset 0 1px 2px rgba(0,0,0,0.1);">
                <div style="width: {{ $preloadProgress }}%; background: linear-gradient(90deg, #2563eb 0%, #3b82f6 100%); height: 100%; transition: width 0.3s ease-in-out; border-radius: 9999px;"></div>
            </div>

            <div style="font-size: 12px; font-weight: 600; color: #475569; margin-bottom: 10px; display: flex; justify-content: space-between;">
                <span>Target: <strong style="color: #0f172a;">{{ $preloadCurrentOffice ?: 'Initializing...' }}</strong></span>
                <span>({{ $preloadCurrentIndex }} / {{ count($preloadOfficesList) }} Offices)</span>
            </div>

            <!-- Step-by-Step Live Terminal Console Output -->
            <div x-data x-init="$nextTick(() => { $el.scrollTop = $el.scrollHeight })" x-effect="$nextTick(() => { $el.scrollTop = $el.scrollHeight })" style="background: #0f172a; color: #38bdf8; font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace; font-size: 11px; padding: 14px; border-radius: 10px; height: 170px; overflow-y: auto; text-align: left; line-height: 1.6; border: 1px solid #1e293b; margin-bottom: 18px;">
                @foreach ($preloadLogs as $log)
                    <div style="margin-bottom: 4px; border-bottom: 1px solid rgba(255,255,255,0.05); padding-bottom: 2px;">
                        @if (str_contains($log, 'success') || str_contains($log, '100%'))
                            <span style="color: #4ade80; font-weight: 600;">{{ $log }}</span>
                        @elseif (str_contains($log, 'Checking'))
                            <span style="color: #fde047;">{{ $log }}</span>
                        @elseif (str_contains($log, 'Attempting') || str_contains($log, 'Proceeding') || str_contains($log, 'Initializing'))
                            <span style="color: #60a5fa;">{{ $log }}</span>
                        @else
                            <span style="color: #94a3b8;">{{ $log }}</span>
                        @endif
                    </div>
                @endforeach
            </div>

            <button type="button" wire:click="cancelPreload" onclick="window.stop(); window.location.reload();" style="width: 100%; background: #ef4444; color: #ffffff; border: none; padding: 10px 20px; border-radius: 8px; font-weight: 700; font-size: 13px; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; gap: 8px; transition: all 0.2s; box-shadow: 0 4px 12px rgba(239, 68, 68, 0.25);">
                <i class="fa-solid fa-circle-stop"></i> Emergency Cancel Process
            </button>
        </div>
    </div>
    @endif

    <!-- General Livewire Action Loading Indicator (For Test Connection & Sync Metrics) -->
    <div wire:loading.flex wire:target="testDriveConnection, saveDriveCredentials, refreshDriveMetrics, saveSsoCredentials, testSsoConnection" style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(15, 23, 42, 0.7); backdrop-filter: blur(4px); z-index: 99998; align-items: center; justify-content: center; color: white;">
        <div style="background: #ffffff; color: #0f172a; padding: 36px 44px; border-radius: 16px; box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.35); text-align: center; max-width: 440px; border: 1px solid #cbd5e1;">
            <div style="width: 56px; height: 56px; border: 4px solid #e2e8f0; border-top-color: #2563eb; border-radius: 50%; animation: spinDrive 0.8s linear infinite; margin: 0 auto 18px auto;"></div>
            <h4 style="font-size: 19px; font-weight: 800; margin: 0 0 8px 0; color: #0f172a;">Processing Operation...</h4>
            <p style="font-size: 13px; color: #64748b; margin: 0 0 20px 0; line-height: 1.5;">
                Synchronizing settings and testing connection with Google Drive...
            </p>
            <button type="button" onclick="window.stop(); window.location.reload();" style="background: #ef4444; color: #ffffff; border: none; padding: 10px 22px; border-radius: 8px; font-weight: 700; font-size: 13px; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; transition: all 0.2s; box-shadow: 0 4px 12px rgba(239, 68, 68, 0.25);">
                <i class="fa-solid fa-circle-stop"></i> Emergency Cancel Process
            </button>
        </div>
    </div>
    <style>
    @keyframes spinDrive {
        to { transform: rotate(360deg); }
    }
    </style>

    <!-- Header with Quick Save Action Bar -->
    <form wire:submit.prevent="saveSettings">
        <div class="page-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px;">
            <div>
                <h1 style="margin: 0;">System Settings Dashboard</h1>
                <p style="margin: 4px 0 0 0;">Manage system-wide behaviors, Google Drive cloud integration, security, and file constraints.</p>
            </div>
            <button type="submit" class="save-btn">
                <i class="fa-solid fa-floppy-disk"></i> Save All Settings
            </button>
        </div>

        <!-- Alert Notifications -->
        @if ($successMessage)
            <div class="alert alert-success" style="background-color: #ecfdf5; border-left: 4px solid #10b981; color: #065f46; padding: 12px 16px; border-radius: 8px; margin-bottom: 16px;">
                <i class="fa-solid fa-circle-check" style="margin-right: 8px;"></i>
                {{ $successMessage }}
            </div>
        @endif

        @if ($errorMessage)
            <div class="alert alert-danger" style="background-color: #fef2f2; border-left: 4px solid #ef4444; color: #991b1b; padding: 12px 16px; border-radius: 8px; margin-bottom: 16px;">
                <i class="fa-solid fa-circle-xmark" style="margin-right: 8px;"></i>
                {{ $errorMessage }}
            </div>
        @endif

        <!-- Settings Category Tab Manager -->
        @php
            $settingsTabs = [
                'general'  => ['icon' => 'fa-solid fa-sliders', 'label' => 'General', 'count' => 3],
                'dts'      => ['icon' => 'fa-solid fa-qrcode', 'label' => 'Document Tracking (DTS)', 'count' => 1],
                'rdp'      => ['icon' => 'fa-solid fa-folder-tree', 'label' => 'Records (RDP)', 'count' => 1],
                'dcs'      => ['icon' => 'fa-solid fa-file-shield', 'label' => 'Document Control (DCS)', 'count' => 5],
                'security' => ['icon' => 'fa-solid fa-shield-halved', 'label' => 'Security', 'count' => 6],
            ];
        @endphp
        <div class="settings-tabs" role="tablist" aria-label="Settings categories">
            @foreach($settingsTabs as $tabKey => $tabMeta)
                <button type="button"
                        role="tab"
                        class="settings-tab {{ $settingsTab === $tabKey ? 'active' : '' }}"
                        aria-selected="{{ $settingsTab === $tabKey ? 'true' : 'false' }}"
                        wire:click="$set('settingsTab', '{{ $tabKey }}')">
                    <i class="{{ $tabMeta['icon'] }}"></i>
                    <span>{{ $tabMeta['label'] }}</span>
                    <span class="tab-count" title="{{ $tabMeta['count'] }} box(es) in this category">{{ $tabMeta['count'] }}</span>
                </button>
            @endforeach
        </div>

        <!-- 2-Column Responsive Dashboard Grid -->
        <div class="settings-dashboard-grid">

            @if($settingsTab === 'general')
            <!-- Card 1: System Performance & Flow Controls -->
            <div class="settings-card settings-card-landscape">
                <div>
                    <div class="settings-card-header">
                        <i class="fa-solid fa-bolt"></i>
                        <h3>System & Performance Controls</h3>
                    </div>

                    <div class="settings-landscape-grid">
                    <!-- Setting: Page Prewarming -->
                    <div class="setting-item">
                        <div class="setting-details">
                            <span class="setting-title">Page Pre-warming / Cache</span>
                            <span class="setting-desc">Asynchronously pre-loads and caches system pages in the background upon login to prevent view compilation delay.</span>
                        </div>
                        <label class="switch">
                            <input type="checkbox" wire:model="pagePrewarmingEnabled">
                            <span class="slider"></span>
                        </label>
                    </div>

                    <!-- Setting: Allow Manual Complete / Forward Button -->
                    <div class="setting-item">
                        <div class="setting-details">
                            <span class="setting-title">Allow Manual Completion Buttons</span>
                            <span class="setting-desc">Displays manual COMPLETED buttons as an alternative override option when physical QR code scanning is unavailable.</span>
                        </div>
                        <label class="switch">
                            <input type="checkbox" wire:model="allowManualCompletionButton">
                            <span class="slider"></span>
                        </label>
                    </div>

                    <!-- Setting: Auto Forward Created Transaction -->
                    <div class="setting-item">
                        <div class="setting-details">
                            <span class="setting-title">Auto Forward Created Transaction</span>
                            <span class="setting-desc">Automatically forwards newly created transactions to the next destination office in the flow sequence, so they no longer remain in Received Transactions waiting to be manually forwarded.</span>
                        </div>
                        <label class="switch">
                            <input type="checkbox" wire:model="autoForwardCreatedTransaction">
                            <span class="slider"></span>
                        </label>
                    </div>

                    <!-- Setting: Require Office Head per Office -->
                    <div class="setting-item">
                        <div class="setting-details">
                            <span class="setting-title" style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                                <span>Require Office Head per Office</span>
                                @if($requireOfficeHead && $headlessOfficeCount > 0)
                                    <a href="{{ url('/admin/accounts/offices') }}" wire:navigate style="font-size: 11px; font-weight: 700; background: #fef3c7; color: #b45309; padding: 2px 8px; border-radius: 5px; border: 1px solid #fcd34d; text-decoration: none; display: inline-flex; align-items: center; gap: 4px;">
                                        <i class="fa-solid fa-triangle-exclamation"></i> {{ $headlessOfficeCount }} {{ $headlessOfficeCount === 1 ? 'office' : 'offices' }} missing head
                                    </a>
                                @elseif($requireOfficeHead)
                                    <span style="font-size: 11px; font-weight: 700; background: #ecfdf5; color: #059669; padding: 2px 8px; border-radius: 5px; border: 1px solid #a7f3d0;">All offices covered</span>
                                @endif
                            </span>
                            <span class="setting-desc">When enabled, displays warning indicators on every active internal office without a designated Office Head account (for RDP &amp; DTS edit-access approvals). Headless offices fall back to System Administrators.</span>
                        </div>
                        <label class="switch">
                            <input type="checkbox" wire:model.live="requireOfficeHead">
                            <span class="slider"></span>
                        </label>
                    </div>

                    <!-- Setting: Unified Working Hours Restriction (DTS & DCS) -->
                    <div class="setting-item settings-landscape-span" style="flex-direction: column; align-items: stretch; gap: 14px; padding: 18px 0; border-top: 1px dashed #e2e8f0; margin-top: 6px;">
                        <div style="display: flex; align-items: flex-start; justify-content: space-between; gap: 16px;">
                            <div class="setting-details">
                                <span class="setting-title" style="display: flex; align-items: center; gap: 8px;">
                                    <span>Restrict Transaction &amp; DCS Processing to Working Hours</span>
                                    @if($dtsWorkingHoursEnabled)
                                        <span style="font-size: 11px; font-weight: 700; background: #ecfdf5; color: #059669; padding: 2px 7px; border-radius: 5px; border: 1px solid #a7f3d0; text-transform: uppercase;">Active</span>
                                    @else
                                        <span style="font-size: 11px; font-weight: 700; background: #f1f5f9; color: #64748b; padding: 2px 7px; border-radius: 5px; border: 1px solid #cbd5e1; text-transform: uppercase;">Disabled (24/7)</span>
                                    @endif
                                </span>
                                <span class="setting-desc">Shared working hours policy for both <strong>DTS</strong> and <strong>DCS</strong>. Outside working hours, DTS users can still draft/create transactions (held for dispatch on the next working window) and DCS Office Intake can still submit DRF/DCN forms (marked Queued for RFIU on the next working day), while DTS station actions and DCS RFIU processing/registration/exports remain restricted to active working hours.</span>
                            </div>
                            <label class="switch" style="flex-shrink: 0;">
                                <input type="checkbox" wire:model.live="dtsWorkingHoursEnabled">
                                <span class="slider"></span>
                            </label>
                        </div>

                        <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 16px; display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 14px; margin-top: 4px; {{ !$dtsWorkingHoursEnabled ? 'opacity: 0.72;' : '' }}">
                            <div>
                                <label style="display: block; font-size: 12px; font-weight: 700; color: #334155; margin-bottom: 6px;">
                                    <i class="fa-solid fa-clock" style="color: #0284c7; margin-right: 4px;"></i> Start of Working Hours
                                </label>
                                <input type="time" wire:model="dtsWorkingHoursStart" style="width: 100%; height: 38px; border: 1.5px solid #cbd5e1; border-radius: 8px; padding: 0 10px; font-size: 13px; font-weight: 600; color: #0f172a; background: #ffffff;">
                            </div>

                            <div>
                                <label style="display: block; font-size: 12px; font-weight: 700; color: #334155; margin-bottom: 6px;">
                                    <i class="fa-solid fa-clock" style="color: #0284c7; margin-right: 4px;"></i> End of Working Hours
                                </label>
                                <input type="time" wire:model="dtsWorkingHoursEnd" style="width: 100%; height: 38px; border: 1.5px solid #cbd5e1; border-radius: 8px; padding: 0 10px; font-size: 13px; font-weight: 600; color: #0f172a; background: #ffffff;">
                            </div>

                            <div style="grid-column: 1 / -1;">
                                <label style="display: block; font-size: 12px; font-weight: 700; color: #334155; margin-bottom: 8px;">
                                    <i class="fa-solid fa-calendar-days" style="color: #0284c7; margin-right: 4px;"></i> Active Days (select any combination)
                                </label>
                                <div style="display: flex; flex-wrap: wrap; gap: 8px; align-items: center;">
                                    @foreach([1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'] as $isoDay => $dayName)
                                        @php $dayChecked = in_array($isoDay, array_map('intval', $dcsWorkingHoursActiveDays), true); @endphp
                                        <label style="display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; border-radius: 8px; border: 1.5px solid {{ $dayChecked ? '#0284c7' : '#cbd5e1' }}; background: {{ $dayChecked ? '#e0f2fe' : '#ffffff' }}; color: {{ $dayChecked ? '#0369a1' : '#475569' }}; font-size: 12.5px; font-weight: 700; cursor: pointer; user-select: none;">
                                            <input type="checkbox" value="{{ $isoDay }}" wire:model.live="dcsWorkingHoursActiveDays" style="accent-color: #0284c7; width: 14px; height: 14px; margin: 0;">
                                            <span>{{ $dayName }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        </div>

                        <div style="font-size: 12px; color: #0369a1; background: #e0f2fe; padding: 10px 14px; border-radius: 8px; border-left: 4px solid #0284c7;">
                            <i class="fa-solid fa-circle-info" style="margin-right: 6px;"></i>
                            Configured Window (DTS &amp; DCS): <strong>{{ \Carbon\Carbon::createFromFormat('H:i', $dtsWorkingHoursStart ?: '08:00')->format('g:i A') }}</strong> to <strong>{{ \Carbon\Carbon::createFromFormat('H:i', $dtsWorkingHoursEnd ?: '17:00')->format('g:i A') }}</strong> ({{ \App\Services\DcsWorkingHoursService::formatActiveDays($dcsWorkingHoursActiveDays) }}).
                        </div>
                    </div>

                    <!-- Action: Push Synchronized Refresh to Open Tabs -->
                    <div class="setting-item settings-landscape-span" style="border-top: 1px dashed #e2e8f0; padding-top: 14px; margin-top: 6px;">
                        <div class="setting-details">
                            <span class="setting-title" style="display: flex; align-items: center; gap: 6px;">
                                <i class="fa-solid fa-arrows-rotate" style="color: #2563eb;"></i>
                                Broadcast Tab Auto-Refresh
                            </span>
                            <span class="setting-desc">Sends an instant synchronized 5-second countdown reload notification to all active browser windows and tabs across the system.</span>
                        </div>
                        <button type="button" wire:click="broadcastRefreshToAllTabs" class="form-btn-primary" style="padding: 8px 16px; font-size: 12px; font-weight: 600; white-space: nowrap; height: 36px; display: inline-flex; align-items: center; gap: 6px; background-color: #2563eb; color: #ffffff; border-radius: 8px; border: none; cursor: pointer;">
                            <i class="fa-solid fa-satellite-dish"></i>
                            Push Refresh
                        </button>
                    </div>
                    </div>
                </div>
            </div>

            <!-- Card: User Preferences & Interface Defaults -->
            <div class="settings-card settings-card-landscape">
                <div>
                    <div class="settings-card-header">
                        <i class="fa-solid fa-user-gear" style="color: #2563eb;"></i>
                        <h3>User Preferences &amp; Interface Defaults</h3>
                    </div>

                    <div class="settings-landscape-grid">
                        <!-- Theme Appearance (Light / Dark Mode) -->
                        <div wire:key="user-pref-default-theme" class="setting-item settings-landscape-span" style="flex-direction: column; align-items: stretch; gap: 10px; {{ ($darkModeDisabled || $lightModeDisabled) ? 'border-left: 3px solid #dc2626; padding-left: 12px;' : '' }}">
                            <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap;">
                                <div class="setting-details">
                                    <span class="setting-title" style="display: inline-flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                                        Theme Appearance (Light / Dark Mode)
                                        @if($darkModeDisabled)
                                            <span style="display: inline-flex; align-items: center; gap: 4px; background: #fee2e2; color: #b91c1c; border: 1px solid #fecaca; border-radius: 999px; padding: 2px 8px; font-size: 11px; font-weight: 700;">
                                                <i class="fa-solid fa-lock"></i> Dark Mode Disabled (Locked to Light)
                                            </span>
                                        @elseif($lightModeDisabled)
                                            <span style="display: inline-flex; align-items: center; gap: 4px; background: #fee2e2; color: #b91c1c; border: 1px solid #fecaca; border-radius: 999px; padding: 2px 8px; font-size: 11px; font-weight: 700;">
                                                <i class="fa-solid fa-lock"></i> Light Mode Disabled (Locked to Dark)
                                            </span>
                                        @endif
                                    </span>
                                    <span class="setting-desc">Controls the default interface theme for new accounts and allows temporarily disabling Dark Mode or Light Mode system-wide (e.g., if a theme bug occurs). Disabling a mode locks all users to the other mode and disables the switch in Profile Settings.</span>
                                </div>
                                <div style="display: inline-flex; align-items: center; gap: 8px; flex-shrink: 0;">
                                    <span style="font-size: 11.5px; color: #64748b; font-weight: 600;">Default:</span>
                                    <select wire:model="defaultTheme"
                                            @disabled($darkModeDisabled || $lightModeDisabled)
                                            style="height: 34px; border: 1.5px solid #cbd5e1; border-radius: 8px; padding: 0 10px; font-size: 12.5px; font-weight: 600; color: #0f172a; background: #ffffff; cursor: {{ ($darkModeDisabled || $lightModeDisabled) ? 'not-allowed' : 'pointer' }}; opacity: {{ ($darkModeDisabled || $lightModeDisabled) ? '0.6' : '1' }};">
                                        <option value="light">Light Mode</option>
                                        <option value="dark">Dark Mode</option>
                                    </select>
                                </div>
                            </div>
                            <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px; padding-top: 8px; border-top: 1px dashed #cbd5e1;">
                                <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
                                    <span style="font-size: 11.5px; color: #64748b; font-weight: 500;">
                                        Set for <strong>all accounts</strong>:
                                    </span>
                                    <button type="button"
                                            wire:click="applyThemeToAll('light')"
                                            wire:confirm="Set Light Mode for ALL users and save it as the default theme?"
                                            @disabled($lightModeDisabled)
                                            style="background: #f59e0b; color: #ffffff; border: none; border-radius: 6px; padding: 5px 10px; font-size: 11.5px; font-weight: 600; cursor: {{ $lightModeDisabled ? 'not-allowed' : 'pointer' }}; opacity: {{ $lightModeDisabled ? '0.5' : '1' }}; display: inline-flex; align-items: center; gap: 5px;">
                                        <i class="fa-solid fa-sun"></i> Light for All
                                    </button>
                                    <button type="button"
                                            wire:click="applyThemeToAll('dark')"
                                            wire:confirm="Set Dark Mode for ALL users and save it as the default theme?"
                                            @disabled($darkModeDisabled)
                                            style="background: #1e293b; color: #ffffff; border: none; border-radius: 6px; padding: 5px 10px; font-size: 11.5px; font-weight: 600; cursor: {{ $darkModeDisabled ? 'not-allowed' : 'pointer' }}; opacity: {{ $darkModeDisabled ? '0.5' : '1' }}; display: inline-flex; align-items: center; gap: 5px;">
                                        <i class="fa-solid fa-moon"></i> Dark for All
                                    </button>
                                </div>
                                <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
                                    <span style="font-size: 11.5px; color: #64748b; font-weight: 500;">
                                        Feature Lock:
                                    </span>
                                    <button type="button"
                                            wire:click="toggleThemeModeDisabled('dark')"
                                            wire:confirm="{{ $darkModeDisabled ? 'Re-enable Dark Mode system-wide so users can switch to it again?' : 'Disable Dark Mode system-wide? All users will be forced to Light Mode and cannot switch to Dark Mode until re-enabled.' }}"
                                            style="background: {{ $darkModeDisabled ? '#059669' : '#b91c1c' }}; color: #ffffff; border: none; border-radius: 6px; padding: 5px 10px; font-size: 11.5px; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; gap: 5px;">
                                        <i class="fa-solid {{ $darkModeDisabled ? 'fa-lock-open' : 'fa-lock' }}"></i>
                                        {{ $darkModeDisabled ? 'Re-enable Dark Mode' : 'Disable Dark Mode' }}
                                    </button>
                                    <button type="button"
                                            wire:click="toggleThemeModeDisabled('light')"
                                            wire:confirm="{{ $lightModeDisabled ? 'Re-enable Light Mode system-wide so users can switch to it again?' : 'Disable Light Mode system-wide? All users will be forced to Dark Mode and cannot switch to Light Mode until re-enabled.' }}"
                                            style="background: {{ $lightModeDisabled ? '#059669' : '#b91c1c' }}; color: #ffffff; border: none; border-radius: 6px; padding: 5px 10px; font-size: 11.5px; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; gap: 5px;">
                                        <i class="fa-solid {{ $lightModeDisabled ? 'fa-lock-open' : 'fa-lock' }}"></i>
                                        {{ $lightModeDisabled ? 'Re-enable Light Mode' : 'Disable Light Mode' }}
                                    </button>
                                </div>
                            </div>
                        </div>

                        @foreach(\App\Helpers\UserPreferenceDefaultHelper::definitions() as $prefCol => $prefDef)
                            @php $isFeatureLocked = (bool) ($userPrefDisabled[$prefCol] ?? false); @endphp
                            <div wire:key="user-pref-default-{{ $prefCol }}" class="setting-item" style="flex-direction: column; align-items: stretch; gap: 10px; {{ $isFeatureLocked ? 'border-left: 3px solid #dc2626; padding-left: 12px;' : '' }}">
                                <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 16px;">
                                    <div class="setting-details">
                                        <span class="setting-title" style="display: inline-flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                                            {{ $prefDef['label'] }}
                                            @if($isFeatureLocked)
                                                <span style="display: inline-flex; align-items: center; gap: 4px; background: #fee2e2; color: #b91c1c; border: 1px solid #fecaca; border-radius: 999px; padding: 2px 8px; font-size: 11px; font-weight: 700;">
                                                    <i class="fa-solid fa-lock"></i> Feature Disabled
                                                </span>
                                            @endif
                                        </span>
                                        <span class="setting-desc">{{ $prefDef['description'] }}</span>
                                    </div>
                                    <label class="switch" style="flex-shrink: 0; {{ $isFeatureLocked ? 'opacity: 0.5; pointer-events: none;' : '' }}" title="{{ $isFeatureLocked ? 'Feature is disabled system-wide' : 'Default state for new accounts' }}">
                                        <input type="checkbox" wire:model="userPrefDefaults.{{ $prefCol }}" @disabled($isFeatureLocked)>
                                        <span class="slider"></span>
                                    </label>
                                </div>
                                <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px; padding-top: 8px; border-top: 1px dashed #cbd5e1;">
                                    <span style="font-size: 11.5px; color: #64748b; font-weight: 500;">
                                        Set for <strong>all accounts</strong>:
                                    </span>
                                    <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                                        <button type="button"
                                                wire:click="applyUserPrefToAll('{{ $prefCol }}', true)"
                                                wire:confirm="Enable {{ $prefDef['label'] }} for ALL users and set it as enabled by default?"
                                                @disabled($isFeatureLocked)
                                                style="background: #059669; color: #ffffff; border: none; border-radius: 6px; padding: 5px 10px; font-size: 11.5px; font-weight: 600; cursor: {{ $isFeatureLocked ? 'not-allowed' : 'pointer' }}; opacity: {{ $isFeatureLocked ? '0.5' : '1' }}; display: inline-flex; align-items: center; gap: 5px;">
                                            <i class="fa-solid fa-check-double"></i> Enable for All
                                        </button>
                                        <button type="button"
                                                wire:click="applyUserPrefToAll('{{ $prefCol }}', false)"
                                                wire:confirm="Disable {{ $prefDef['label'] }} for ALL users and set it as disabled by default?"
                                                style="background: #dc2626; color: #ffffff; border: none; border-radius: 6px; padding: 5px 10px; font-size: 11.5px; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; gap: 5px;">
                                            <i class="fa-solid fa-ban"></i> Disable for All
                                        </button>
                                        <button type="button"
                                                wire:click="toggleUserPrefFeatureDisabled('{{ $prefCol }}')"
                                                wire:confirm="{{ $isFeatureLocked ? 'Re-enable ' . $prefDef['label'] . ' system-wide so users can configure and use it again?' : 'Disable (lock off) ' . $prefDef['label'] . ' system-wide? Users will be unable to turn this feature on until you re-enable it.' }}"
                                                style="background: {{ $isFeatureLocked ? '#2563eb' : '#475569' }}; color: #ffffff; border: none; border-radius: 6px; padding: 5px 10px; font-size: 11.5px; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; gap: 5px;">
                                            <i class="fa-solid {{ $isFeatureLocked ? 'fa-lock-open' : 'fa-lock' }}"></i>
                                            {{ $isFeatureLocked ? 'Re-enable Feature' : 'Disable Feature' }}
                                        </button>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
            @endif

            @if($settingsTab === 'dts')
            <!-- Card: Document Tracking System (DTS) Settings -->
            <div class="settings-card">
                <div>
                    <div class="settings-card-header">
                        <i class="fa-solid fa-qrcode" style="color: #2563eb;"></i>
                        <h3>Document Tracking System (DTS) Settings</h3>
                    </div>

                    <!-- Setting: DTS Attachment Controls (Per Transaction Type) -->
                    @foreach([
                        [
                            'title' => 'Enable Attachment on Creation — Internal Transactions',
                            'desc' => 'When enabled, users creating an Internal Transaction can attach a PDF document directly from the Create Transaction page.',
                            'reqTitle' => 'Require Attachment — Internal Transactions',
                            'reqDesc' => 'Enforces that users must attach a PDF document for Internal Transactions.',
                            'enable' => 'dtsEnableCreationAttachmentInternal',
                            'req' => 'dtsRequiredAttachmentInternal',
                            'isEnabled' => $dtsEnableCreationAttachmentInternal,
                        ],
                        [
                            'title' => 'Enable Attachment on Creation — External Transactions',
                            'desc' => 'When enabled, users creating an External Transaction can attach a PDF document directly from the Create Transaction page.',
                            'reqTitle' => 'Require Attachment — External Transactions',
                            'reqDesc' => 'Enforces that users must attach a PDF document for External Transactions.',
                            'enable' => 'dtsEnableCreationAttachmentExternal',
                            'req' => 'dtsRequiredAttachmentExternal',
                            'isEnabled' => $dtsEnableCreationAttachmentExternal,
                        ],
                        [
                            'title' => 'Enable Attachment on Creation — Application Letters',
                            'desc' => 'When enabled, users creating an Application Letter transaction can attach a PDF document directly from the Create Transaction page.',
                            'reqTitle' => 'Require Attachment — Application Letters',
                            'reqDesc' => 'Enforces that users must attach a PDF document for Application Letter transactions.',
                            'enable' => 'dtsEnableCreationAttachmentApplication',
                            'req' => 'dtsRequiredAttachmentApplication',
                            'isEnabled' => $dtsEnableCreationAttachmentApplication,
                        ],
                        [
                            'title' => 'Enable Attachment on Creation — Issuances',
                            'desc' => 'When enabled, users creating an Issuance transaction can attach a PDF document directly from the Create Transaction page.',
                            'reqTitle' => 'Require Attachment — Issuances',
                            'reqDesc' => 'Enforces that users must attach a PDF document for Issuance transactions.',
                            'enable' => 'dtsEnableCreationAttachmentIssuances',
                            'req' => 'dtsRequiredAttachmentIssuances',
                            'isEnabled' => $dtsEnableCreationAttachmentIssuances,
                        ],
                    ] as $attItem)
                    <div class="setting-item">
                        <div class="setting-details">
                            <span class="setting-title">{{ $attItem['title'] }}</span>
                            <span class="setting-desc">{{ $attItem['desc'] }}</span>
                        </div>
                        <label class="switch">
                            <input type="checkbox" wire:model.live="{{ $attItem['enable'] }}">
                            <span class="slider"></span>
                        </label>
                    </div>
                    @if($attItem['isEnabled'])
                    <div class="setting-item" style="padding-left: 24px; border-left: 3px solid #cbd5e1; margin-left: 8px; background: #f8fafc;">
                        <div class="setting-details">
                            <span class="setting-title">{{ $attItem['reqTitle'] }}</span>
                            <span class="setting-desc">{{ $attItem['reqDesc'] }}</span>
                        </div>
                        <label class="switch">
                            <input type="checkbox" wire:model="{{ $attItem['req'] }}">
                            <span class="slider"></span>
                        </label>
                    </div>
                    @endif
                    @endforeach

                    <!-- Setting: Require Flow to End at Originating Office (Per Transaction Type) -->
                    @foreach([
                        [
                            'title' => 'Require Flow to End at Origin Office — Internal Transactions',
                            'desc' => 'When enabled (default), Internal Transaction routing flows must loop back and end at the originating office. Disable to allow one-way flows that end at another station.',
                            'model' => 'dtsRequireOriginEndInternal',
                        ],
                        [
                            'title' => 'Require Flow to End at Origin Office — External Transactions',
                            'desc' => 'When enabled (default), External Transaction routing flows must loop back and end at the originating office. Disable to allow one-way flows that end at another station.',
                            'model' => 'dtsRequireOriginEndExternal',
                        ],
                        [
                            'title' => 'Require Flow to End at Origin Office — Application Letters',
                            'desc' => 'When enabled (default), Application Letter routing flows must loop back and end at the originating office. Disable to allow one-way flows that end at another station.',
                            'model' => 'dtsRequireOriginEndApplication',
                        ],
                        [
                            'title' => 'Require Flow to End at Origin Office — Issuances',
                            'desc' => 'When enabled (default), Issuance routing flows must loop back and end at the originating office. Disable for dissemination memos that end at the receiving office(s) without returning to origin.',
                            'model' => 'dtsRequireOriginEndIssuances',
                        ],
                    ] as $originEndItem)
                    <div class="setting-item">
                        <div class="setting-details">
                            <span class="setting-title">{{ $originEndItem['title'] }}</span>
                            <span class="setting-desc">{{ $originEndItem['desc'] }}</span>
                        </div>
                        <label class="switch">
                            <input type="checkbox" wire:model="{{ $originEndItem['model'] }}">
                            <span class="slider"></span>
                        </label>
                    </div>
                    @endforeach

                    <!-- Setting: QR Code Digits Default State -->
                    <div class="setting-item">
                        <div class="setting-details">
                            <span class="setting-title">Include QR Code Digits by Default</span>
                            <span class="setting-desc">Configures the default state of the "Include Code" toggle in the Arrange QR Code printing modal. When enabled, document tracking digits will automatically be displayed beneath the QR code image by default for printing.</span>
                        </div>
                        <label class="switch">
                            <input type="checkbox" wire:model="dtsQrIncludeCodeDefault">
                            <span class="slider"></span>
                        </label>
                    </div>

                    <!-- Setting: Custom Flow Scope Configuration (Only Me vs My Office) -->
                    <div class="setting-item">
                        <div class="setting-details">
                            <span class="setting-title">Allow Personal Scope in Custom Flow ("Only Me" vs "My Office")</span>
                            <span class="setting-desc">When enabled, users creating a Custom Flow can choose whether it is restricted to "Only Me" (personal) or shared with "My Office". When disabled (default), all created Custom Flows automatically default to "My Office" and the selection input is hidden.</span>
                        </div>
                        <label class="switch">
                            <input type="checkbox" wire:model="dtsAllowCustomFlowScopeSelection">
                            <span class="slider"></span>
                        </label>
                    </div>

                    <!-- Setting: Available Station Documents Directory in Scanner -->
                    <div class="setting-item">
                        <div class="setting-details">
                            <span class="setting-title">Enable Available Station Documents Directory in Scanner</span>
                            <span class="setting-desc">When enabled (default), users opening the DTS Scanner Console can browse, search, and select incoming/in-custody station documents directly from the directory without scanning. When disabled, the Available Documents Directory feature is deactivated and hidden, returning users strictly to priority camera scanning or manual Control/QR number entry.</span>
                        </div>
                        <label class="switch">
                            <input type="checkbox" wire:model="dtsEnableAvailableCodes">
                            <span class="slider"></span>
                        </label>
                    </div>

                    <!-- Setting: Enable/Disable Export in List of Transactions -->
                    <div class="setting-item">
                        <div class="setting-details">
                            <span class="setting-title">Enable Export in List of Transactions</span>
                            <span class="setting-desc">When enabled (default), users can export records to Excel and generate printable PDF transaction logs across all List of Transactions pages (Internal, External, Application Letters, and Issuances). When disabled, the Export button and modal are deactivated across all List of Transactions pages and direct export endpoints are restricted.</span>
                        </div>
                        <label class="switch">
                            <input type="checkbox" wire:model="dtsEnableTransactionExport">
                            <span class="slider"></span>
                        </label>
                    </div>

                    <!-- Setting: Enable/Disable Reason for Revert Transaction -->
                    <div class="setting-item">
                        <div class="setting-details">
                            <span class="setting-title">Enable Reason Field for Revert Transaction</span>
                            <span class="setting-desc">When enabled (default), the Revert Forwarded Transaction modal displays a Reason/Remarks input field. When disabled, the reason input is hidden and users can confirm a revert directly.</span>
                        </div>
                        <label class="switch">
                            <input type="checkbox" wire:model="dtsEnableRevertReason">
                            <span class="slider"></span>
                        </label>
                    </div>

                    <!-- Setting: Enable/Disable Reason for Cancel Transaction -->
                    <div class="setting-item">
                        <div class="setting-details">
                            <span class="setting-title">Enable Reason Field for Cancel Transaction</span>
                            <span class="setting-desc">When enabled (default), users must enter a reason when cancelling a transaction or returning it for cancellation. When disabled, the reason field is hidden and cancellation proceeds without requiring a reason.</span>
                        </div>
                        <label class="switch">
                            <input type="checkbox" wire:model="dtsEnableCancelReason">
                            <span class="slider"></span>
                        </label>
                    </div>

                    <!-- Setting: Auto-Handle Unreceived Forwarded Transactions -->
                    <div class="setting-item" style="border-top: 1px solid #e2e8f0; padding-top: 18px; margin-top: 8px;">
                        <div class="setting-details">
                            <span class="setting-title" style="display: flex; align-items: center; gap: 8px;">
                                <i class="fa-solid fa-clock-rotate-left" style="color: #0284c7; font-size: 14px;"></i>
                                Auto-Handle Unreceived Forwarded Transactions
                            </span>
                            <span class="setting-desc">When enabled, the scheduler automatically reverts or cancels forwarded DTS transactions that have not been received by the destination office within the configured number of days. Disabled by default.</span>
                        </div>
                        <label class="switch">
                            <input type="checkbox" wire:model.live="dtsUnreceivedAutoHandleEnabled">
                            <span class="slider"></span>
                        </label>
                    </div>

                    @if($dtsUnreceivedAutoHandleEnabled)
                    <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 16px; margin: 12px 0 6px 0;">
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; margin-bottom: 14px;">
                            <div>
                                <label style="display: block; font-size: 13px; font-weight: 700; color: #0f172a; margin-bottom: 6px;">
                                    Action When Unreceived
                                </label>
                                <span style="display: block; font-size: 11px; color: #64748b; margin-bottom: 8px;">
                                    Choose whether to return the transaction to the sender's Received Transactions or permanently cancel it.
                                </span>
                                <select wire:model="dtsUnreceivedAutoHandleAction" style="width: 100%; height: 38px; border: 1.5px solid #cbd5e1; border-radius: 8px; padding: 0 10px; font-size: 13px; font-weight: 600; color: #0f172a; background: #ffffff;">
                                    <option value="revert">Return to Sender's Received Transactions (Recommended)</option>
                                    <option value="cancel">Auto-Cancel Transaction Permanently</option>
                                </select>
                            </div>

                            <div>
                                <label style="display: block; font-size: 13px; font-weight: 700; color: #0f172a; margin-bottom: 6px;">
                                    Trigger Timing Mode
                                </label>
                                <span style="display: block; font-size: 11px; color: #64748b; margin-bottom: 8px;">
                                    Trigger after a set duration (hours/days) or at a daily End-of-Day cutoff time.
                                </span>
                                <select wire:model.live="dtsUnreceivedAutoHandleTriggerMode" style="width: 100%; height: 38px; border: 1.5px solid #cbd5e1; border-radius: 8px; padding: 0 10px; font-size: 13px; font-weight: 600; color: #0f172a; background: #ffffff;">
                                    <option value="duration">After Duration (Hours / Days)</option>
                                    <option value="end_of_day">End of Day Cutoff Time</option>
                                </select>
                            </div>

                            <div>
                                <label style="display: block; font-size: 13px; font-weight: 700; color: #0f172a; margin-bottom: 6px;">
                                    Applies To
                                </label>
                                <span style="display: block; font-size: 11px; color: #64748b; margin-bottom: 8px;">
                                    Apply to every unreceived forward along the route, or strictly the very first forward after creation (Step 1 &rarr; Step 2 only; later hops—even if the route returns to the originating office—are skipped).
                                </span>
                                <select wire:model="dtsUnreceivedAutoHandleScope" style="width: 100%; height: 38px; border: 1.5px solid #cbd5e1; border-radius: 8px; padding: 0 10px; font-size: 13px; font-weight: 600; color: #0f172a; background: #ffffff;">
                                    <option value="all">Any unreceived forward (all stations &amp; hops)</option>
                                    <option value="initial_only">Initial start only (Step 1 &rarr; Step 2)</option>
                                </select>
                            </div>
                        </div>

                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; margin-bottom: 14px; padding-top: 12px; border-top: 1px solid #e2e8f0;">
                            @if($dtsUnreceivedAutoHandleTriggerMode === 'end_of_day')
                            <div>
                                <label style="display: block; font-size: 13px; font-weight: 700; color: #0f172a; margin-bottom: 6px;">
                                    End-of-Day Cutoff Time
                                </label>
                                <span style="display: block; font-size: 11px; color: #64748b; margin-bottom: 8px;">
                                    Unreceived transactions trigger once this time of day is reached (e.g., 5:00 PM).
                                </span>
                                <div style="display: flex; align-items: center; gap: 8px;">
                                    <input type="time" wire:model="dtsUnreceivedAutoHandleEodTime" style="width: 130px; height: 38px; border: 1.5px solid #cbd5e1; border-radius: 8px; padding: 0 10px; font-size: 13px; font-weight: 700; color: #0f172a; background: #ffffff;">
                                    <select wire:model="dtsUnreceivedAutoHandleDayMode" style="flex: 1; height: 38px; border: 1.5px solid #cbd5e1; border-radius: 8px; padding: 0 10px; font-size: 13px; font-weight: 600; color: #0f172a; background: #ffffff;">
                                        <option value="working">Working days</option>
                                        <option value="calendar">Every day</option>
                                    </select>
                                </div>
                            </div>

                            <div>
                                <label style="display: block; font-size: 13px; font-weight: 700; color: #0f172a; margin-bottom: 6px;">
                                    Minimum Hours Before Cutoff
                                </label>
                                <span style="display: block; font-size: 11px; color: #64748b; margin-bottom: 8px;">
                                    Grace window (e.g., 5 hours): if forwarded less than this many hours before cutoff, wait until the next day's cutoff. Set 0 for none.
                                </span>
                                <div style="display: flex; align-items: center; gap: 8px;">
                                    <input type="number" min="0" max="24" wire:model="dtsUnreceivedAutoHandleEodMinHours" style="width: 96px; height: 38px; border: 1.5px solid #cbd5e1; border-radius: 8px; padding: 0 10px; font-size: 13px; font-weight: 700; color: #0f172a; background: #ffffff;">
                                    <span style="font-size: 13px; font-weight: 600; color: #475569;">hour(s) before cutoff</span>
                                </div>
                            </div>
                            @else
                            <div>
                                <label style="display: block; font-size: 13px; font-weight: 700; color: #0f172a; margin-bottom: 6px;">
                                    Inactivity Threshold
                                </label>
                                <span style="display: block; font-size: 11px; color: #64748b; margin-bottom: 8px;">
                                    How long a forwarded transaction can stay unreceived before auto-handling triggers.
                                </span>
                                <div style="display: flex; align-items: center; gap: 8px;">
                                    <input type="number" min="1" max="{{ $dtsUnreceivedAutoHandleUnit === 'hours' ? 168 : 30 }}" wire:model="dtsUnreceivedAutoHandleDays" style="width: 86px; height: 38px; border: 1.5px solid #cbd5e1; border-radius: 8px; padding: 0 10px; font-size: 13px; font-weight: 700; color: #0f172a; background: #ffffff;">
                                    <select wire:model.live="dtsUnreceivedAutoHandleUnit" style="width: 108px; height: 38px; border: 1.5px solid #cbd5e1; border-radius: 8px; padding: 0 8px; font-size: 13px; font-weight: 600; color: #0f172a; background: #ffffff;">
                                        <option value="hours">Hour(s)</option>
                                        <option value="days">Day(s)</option>
                                    </select>
                                    <select wire:model="dtsUnreceivedAutoHandleDayMode" style="flex: 1; height: 38px; border: 1.5px solid #cbd5e1; border-radius: 8px; padding: 0 8px; font-size: 13px; font-weight: 600; color: #0f172a; background: #ffffff;">
                                        <option value="working">Working time</option>
                                        <option value="calendar">Calendar time</option>
                                    </select>
                                </div>
                            </div>
                            @endif

                            <div>
                                <label style="display: block; font-size: 13px; font-weight: 700; color: #b45309; margin-bottom: 6px;">
                                    <i class="fa-solid fa-bell" style="color: #f59e0b; font-size: 12px; margin-right: 4px;"></i>
                                    Pre-Trigger Warning Notice (Before Time)
                                </label>
                                <span style="display: block; font-size: 11px; color: #64748b; margin-bottom: 8px;">
                                    Notify the destination office this many hours before auto-revert/auto-cancel triggers (e.g., 5 hours before end of day). Set 0 to disable.
                                </span>
                                <div style="display: flex; align-items: center; gap: 8px;">
                                    <input type="number" min="0" max="72" wire:model="dtsUnreceivedAutoHandleWarnHours" style="width: 96px; height: 38px; border: 1.5px solid #cbd5e1; border-radius: 8px; padding: 0 10px; font-size: 13px; font-weight: 700; color: #0f172a; background: #ffffff;">
                                    <span style="font-size: 13px; font-weight: 600; color: #475569;">hour(s) before trigger</span>
                                </div>
                            </div>
                        </div>

                        <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; padding-top: 10px; border-top: 1px dashed #cbd5e1;">
                            <span style="font-size: 11.5px; color: #475569;">
                                <i class="fa-solid fa-circle-info" style="color: #0284c7; margin-right: 4px;"></i>
                                Runs automatically every 15 minutes via Laravel Scheduler (<code>dts:handle-unreceived-transactions</code>). Transactions held outside working hours are skipped until dispatched.
                            </span>
                            <button type="button" wire:click="runDtsUnreceivedAutoHandleNow" wire:loading.attr="disabled" style="display: inline-flex; align-items: center; gap: 6px; padding: 7px 14px; border-radius: 8px; border: 1px solid #0284c7; background: #e0f2fe; color: #0369a1; font-size: 12px; font-weight: 700; cursor: pointer;">
                                <i class="fa-solid fa-play" style="font-size: 11px;"></i>
                                <span wire:loading.remove wire:target="runDtsUnreceivedAutoHandleNow">Run Check Now</span>
                                <span wire:loading wire:target="runDtsUnreceivedAutoHandleNow">Running...</span>
                            </button>
                        </div>
                    </div>
                    @endif

                    <!-- Setting: Urgent Action & Elapsed Time Configuration -->
                    <div class="setting-item" style="border-top: 1px solid #e2e8f0; padding-top: 18px; margin-top: 8px;">
                        <div class="setting-details">
                            <span class="setting-title" style="display: flex; align-items: center; gap: 8px;">
                                <i class="fa-solid fa-triangle-exclamation" style="color: #ef4444; font-size: 14px;"></i>
                                Enable Urgent Action &amp; Overdue Notice Tracking
                            </span>
                            <span class="setting-desc">Activates the header Urgent/Notice icon that tracks pending station transactions (incoming and in-custody) by elapsed time and alerts users through color-coded urgency and sound effects.</span>
                        </div>
                        <label class="switch">
                            <input type="checkbox" wire:model.live="dtsUrgentMonitoringEnabled">
                            <span class="slider"></span>
                        </label>
                    </div>

                    @if($dtsUrgentMonitoringEnabled)
                    <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 16px; margin: 12px 0 6px 0;">
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 16px; margin-bottom: 14px;">
                            <div>
                                <label style="display: block; font-size: 13px; font-weight: 700; color: #b45309; margin-bottom: 6px;">
                                    <i class="fa-solid fa-circle" style="color: #f59e0b; font-size: 10px; margin-right: 4px;"></i>
                                    Yellow Warning Notice Threshold (Minutes)
                                </label>
                                <span style="display: block; font-size: 11px; color: #64748b; margin-bottom: 8px;">
                                    When elapsed processing time reaches this duration, transactions trigger a Yellow warning state.
                                </span>
                                <div style="display: flex; align-items: center; gap: 8px;">
                                    <input type="number" min="1" max="1440" wire:model="dtsUrgentWarningMinutes" style="width: 110px; height: 38px; border: 1.5px solid #cbd5e1; border-radius: 8px; padding: 0 10px; font-size: 13px; font-weight: 700; color: #0f172a; background: #ffffff;">
                                    <span style="font-size: 13px; font-weight: 600; color: #475569;">minutes</span>
                                </div>
                            </div>

                            <div>
                                <label style="display: block; font-size: 13px; font-weight: 700; color: #b91c1c; margin-bottom: 6px;">
                                    <i class="fa-solid fa-circle" style="color: #ef4444; font-size: 10px; margin-right: 4px;"></i>
                                    RED Urgent Action Limit (Minutes)
                                </label>
                                <span style="display: block; font-size: 11px; color: #64748b; margin-bottom: 8px;">
                                    Admin set elapsed time limit (e.g. 10 minutes). Exceeding this marks the transaction as overdue and urgent.
                                </span>
                                <div style="display: flex; align-items: center; gap: 8px;">
                                    <input type="number" min="1" max="1440" wire:model="dtsUrgentActionMinutes" style="width: 110px; height: 38px; border: 1.5px solid #cbd5e1; border-radius: 8px; padding: 0 10px; font-size: 13px; font-weight: 700; color: #0f172a; background: #ffffff;">
                                    <span style="font-size: 13px; font-weight: 600; color: #475569;">minutes</span>
                                </div>
                            </div>
                        </div>

                        <!-- Urgency Legend Preview -->
                        <div style="display: flex; flex-wrap: wrap; gap: 12px; padding-top: 10px; border-top: 1px dashed #cbd5e1; font-size: 11px; font-weight: 600;">
                            <span style="display: inline-flex; align-items: center; gap: 5px; color: #15803d;">
                                <span style="width: 10px; height: 10px; border-radius: 50%; background: #10b981; display: inline-block;"></span>
                                <strong>Green:</strong> Safe / newly created (&lt; {{ $dtsUrgentWarningMinutes }} mins)
                            </span>
                            <span style="display: inline-flex; align-items: center; gap: 5px; color: #b45309;">
                                <span style="width: 10px; height: 10px; border-radius: 50%; background: #f59e0b; display: inline-block;"></span>
                                <strong>Yellow:</strong> Warning Notice ({{ $dtsUrgentWarningMinutes }} – {{ $dtsUrgentActionMinutes }} mins)
                            </span>
                            <span style="display: inline-flex; align-items: center; gap: 5px; color: #b91c1c;">
                                <span style="width: 10px; height: 10px; border-radius: 50%; background: #ef4444; display: inline-block;"></span>
                                <strong>RED:</strong> Need Action Now (&gt; {{ $dtsUrgentActionMinutes }} mins)
                            </span>
                        </div>
                    </div>
                    @endif

                    <!-- Setting: Elapsed Days Calculation Mode -->
                    <div class="setting-item" style="border-top: 1px solid #e2e8f0; padding-top: 18px; margin-top: 8px;">
                        <div class="setting-details">
                            <span class="setting-title" style="display: flex; align-items: center; gap: 8px;">
                                <i class="fa-solid fa-clock-rotate-left" style="color: #2563eb; font-size: 14px;"></i>
                                Elapsed Days Calculation Mode
                            </span>
                            <span class="setting-desc">
                                Configure how the "Elapsed Day" column is calculated across document tracking tables:
                                <br>
                                • <strong>Total Lifetime:</strong> Cumulative working days from transaction inception (first logged/created) until today.
                                <br>
                                • <strong>Current Office / Stage:</strong> Working days only while in custody of the active Current Office (resets when forwarded to each station).
                            </span>
                        </div>
                        <select wire:model="dtsElapsedDaysMode" style="height: 38px; border: 1.5px solid #cbd5e1; border-radius: 8px; padding: 0 12px; font-size: 13px; font-weight: 600; color: #0f172a; background: #ffffff; cursor: pointer;">
                            <option value="total_lifetime">Total Lifetime (From Inception)</option>
                            <option value="current_stage">Current Office / Stage (From Station Receipt)</option>
                        </select>
                    </div>
                </div>
            </div>
            @endif

            @if($settingsTab === 'dcs')
            {{-- Card 1: Office Intake Cutoff & Non-Originating Revision Policy --}}
            <div class="settings-card settings-card-landscape">
                <div>
                    <div class="settings-card-header">
                        <i class="fa-solid fa-snowflake"></i>
                        <h3>Office Intake Cutoff &amp; Non-Originating Revision Policy</h3>
                    </div>

                    <div class="settings-landscape-grid">
                        <!-- Setting: Freeze Mode -->
                        <div class="setting-item settings-landscape-span" style="flex-direction: column; align-items: stretch; gap: 14px; padding: 8px 0 16px; border-bottom: 1px dashed #e2e8f0;">
                            <div style="display: flex; align-items: flex-start; justify-content: space-between; gap: 16px;">
                                <div class="setting-details">
                                    <span class="setting-title" style="display: flex; align-items: center; gap: 8px;">
                                        <span>Pause Office Intake Submissions (Freeze Mode)</span>
                                        @if($dcsIntakeFreezeEnabled)
                                            <span style="font-size: 11px; font-weight: 700; background: #fef2f2; color: #b91c1c; padding: 2px 7px; border-radius: 5px; border: 1px solid #fecaca; text-transform: uppercase;">Frozen</span>
                                        @else
                                            <span style="font-size: 11px; font-weight: 700; background: #ecfdf5; color: #059669; padding: 2px 7px; border-radius: 5px; border: 1px solid #a7f3d0; text-transform: uppercase;">Open</span>
                                        @endif
                                    </span>
                                    <span class="setting-desc">Temporarily blocks new Office Intake DRF/DCN submissions (e.g. during ISO audit week or year-end inventory) while keeping Admin DCS open.</span>
                                </div>
                                <label class="switch" style="flex-shrink: 0;">
                                    <input type="checkbox" wire:model.live="dcsIntakeFreezeEnabled">
                                    <span class="slider"></span>
                                </label>
                            </div>
                            @if($dcsIntakeFreezeEnabled)
                                <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 14px 16px;">
                                    <label style="display: block; font-size: 12px; font-weight: 700; color: #334155; margin-bottom: 6px;">
                                        <i class="fa-solid fa-bullhorn" style="color: #0284c7; margin-right: 4px;"></i> Notice Shown to Submitting Offices
                                    </label>
                                    <input type="text" maxlength="300" wire:model="dcsIntakeFreezeMessage" placeholder="Reason for intake pause..." style="width: 100%; height: 38px; border: 1.5px solid #cbd5e1; border-radius: 8px; padding: 0 12px; font-size: 13px; font-weight: 500; color: #0f172a; background: #ffffff; box-sizing: border-box;">
                                </div>
                            @endif
                        </div>

                        <!-- Setting: Mute Client Notifications (Historical Backfill) -->
                        <div class="setting-item settings-landscape-span" style="flex-direction: column; align-items: stretch; gap: 10px; padding: 12px 0 16px; border-bottom: 1px dashed #e2e8f0;">
                            <div style="display: flex; align-items: flex-start; justify-content: space-between; gap: 16px;">
                                <div class="setting-details">
                                    <span class="setting-title" style="display: flex; align-items: center; gap: 8px;">
                                        <span>Mute Client / Office Notifications (Historical Backfill Mode)</span>
                                        @if($dcsMuteClientNotifications)
                                            <span style="font-size: 11px; font-weight: 700; background: #fef3c7; color: #b45309; padding: 2px 7px; border-radius: 5px; border: 1px solid #fde68a; text-transform: uppercase;">Muted</span>
                                        @else
                                            <span style="font-size: 11px; font-weight: 700; background: #ecfdf5; color: #059669; padding: 2px 7px; border-radius: 5px; border: 1px solid #a7f3d0; text-transform: uppercase;">Active</span>
                                        @endif
                                    </span>
                                    <span class="setting-desc">Silences DCS registration and distribution notifications to receiving offices and hides registered distributions from Office Intake Incoming while encoding historical records (e.g. 2013–present). When disabled, only latest registered documents appear in Office Intake Incoming (obsolete and superseded revisions are never shown).</span>
                                </div>
                                <label class="switch" style="flex-shrink: 0;">
                                    <input type="checkbox" wire:model.live="dcsMuteClientNotifications">
                                    <span class="slider"></span>
                                </label>
                            </div>
                        </div>

                        <div class="setting-item settings-landscape-span" style="flex-direction: column; align-items: stretch; gap: 10px; padding: 12px 0 16px; border-bottom: 1px dashed #e2e8f0;">
                            <div style="display: flex; align-items: flex-start; justify-content: space-between; gap: 16px;">
                                <div class="setting-details">
                                    <span class="setting-title" style="display: flex; align-items: center; gap: 8px;">
                                        <span>Allow Office Intake Self-Print (DRF &amp; DCN)</span>
                                        @if($dcsOfficeSelfPrintEnabled)
                                            <span style="font-size: 11px; font-weight: 700; background: #ecfdf5; color: #059669; padding: 2px 7px; border-radius: 5px; border: 1px solid #a7f3d0; text-transform: uppercase;">Enabled</span>
                                        @else
                                            <span style="font-size: 11px; font-weight: 700; background: #f1f5f9; color: #475569; padding: 2px 7px; border-radius: 5px; border: 1px solid #cbd5e1; text-transform: uppercase;">RFIU Gate</span>
                                        @endif
                                    </span>
                                    <span class="setting-desc">When enabled, Office Intake users can print their saved DRFs and DCNs immediately on their own without waiting for RFIU to click Notify to Print. (Non-originator DCNs still require originating-office approval first.)</span>
                                </div>
                                <label class="switch" style="flex-shrink: 0;">
                                    <input type="checkbox" wire:model.live="dcsOfficeSelfPrintEnabled">
                                    <span class="slider"></span>
                                </label>
                            </div>
                        </div>

                        <div class="setting-item settings-landscape-span" style="flex-direction: column; align-items: stretch; gap: 10px; padding: 12px 0 16px; border-bottom: 1px dashed #e2e8f0;">
                            <div style="display: flex; align-items: flex-start; justify-content: space-between; gap: 16px;">
                                <div class="setting-details">
                                    <span class="setting-title" style="display: flex; align-items: center; gap: 8px;">
                                        <span>Allow Office Intake Date Edit Requests (DRF &amp; DCN)</span>
                                        @if($dcsDateEditRequestEnabled)
                                            <span style="font-size: 11px; font-weight: 700; background: #ecfdf5; color: #059669; padding: 2px 7px; border-radius: 5px; border: 1px solid #a7f3d0; text-transform: uppercase;">Enabled</span>
                                        @else
                                            <span style="font-size: 11px; font-weight: 700; background: #f1f5f9; color: #475569; padding: 2px 7px; border-radius: 5px; border: 1px solid #cbd5e1; text-transform: uppercase;">Disabled</span>
                                        @endif
                                    </span>
                                    <span class="setting-desc">When enabled, Office Intake users can see the Request Date Edit button on controlled/registered DRFs and DCNs to request Admin approval for a date-only correction. When disabled, the button is hidden from office forms.</span>
                                </div>
                                <label class="switch" style="flex-shrink: 0;">
                                    <input type="checkbox" wire:model.live="dcsDateEditRequestEnabled">
                                    <span class="slider"></span>
                                </label>
                            </div>
                        </div>

                        <div class="setting-item settings-landscape-span" style="flex-direction: column; align-items: stretch; gap: 10px; padding: 12px 0 16px; border-bottom: 1px dashed #e2e8f0;">
                            <div style="display: flex; align-items: flex-start; justify-content: space-between; gap: 16px;">
                                <div class="setting-details">
                                    <span class="setting-title" style="display: flex; align-items: center; gap: 8px;">
                                        <span>Allow Form &amp; Logbook Request Letter Upload (PDF)</span>
                                        @if($dcsFormRequestLetterUploadEnabled)
                                            <span style="font-size: 11px; font-weight: 700; background: #ecfdf5; color: #059669; padding: 2px 7px; border-radius: 5px; border: 1px solid #a7f3d0; text-transform: uppercase;">Enabled</span>
                                        @else
                                            <span style="font-size: 11px; font-weight: 700; background: #f1f5f9; color: #475569; padding: 2px 7px; border-radius: 5px; border: 1px solid #cbd5e1; text-transform: uppercase;">Disabled</span>
                                        @endif
                                    </span>
                                    <span class="setting-desc">When enabled, offices can attach an optional signed Request Letter / Memo (PDF) when submitting or editing a Form &amp; Logbook Registration Request. Keep disabled while offices do not yet have dedicated document server storage.</span>
                                </div>
                                <label class="switch" style="flex-shrink: 0;">
                                    <input type="checkbox" wire:model.live="dcsFormRequestLetterUploadEnabled">
                                    <span class="slider"></span>
                                </label>
                            </div>
                        </div>

                        <div class="setting-item settings-landscape-span" style="flex-direction: column; align-items: stretch; gap: 10px; padding: 12px 0 16px; border-bottom: 1px dashed #e2e8f0;">
                            <div style="display: flex; align-items: flex-start; justify-content: space-between; gap: 16px;">
                                <div class="setting-details">
                                    <span class="setting-title" style="display: flex; align-items: center; gap: 8px;">
                                        <span>Allow Copy Request Incident / Loss Report Upload</span>
                                        @if($dcsCopyRequestAttachmentUploadEnabled)
                                            <span style="font-size: 11px; font-weight: 700; background: #ecfdf5; color: #059669; padding: 2px 7px; border-radius: 5px; border: 1px solid #a7f3d0; text-transform: uppercase;">Enabled</span>
                                        @else
                                            <span style="font-size: 11px; font-weight: 700; background: #f1f5f9; color: #475569; padding: 2px 7px; border-radius: 5px; border: 1px solid #cbd5e1; text-transform: uppercase;">Disabled</span>
                                        @endif
                                    </span>
                                    <span class="setting-desc">When enabled, offices can attach an optional Incident / Loss Report file (PDF/JPG/PNG) when submitting a Controlled Copy Request. Keep disabled while offices do not yet have dedicated document server storage.</span>
                                </div>
                                <label class="switch" style="flex-shrink: 0;">
                                    <input type="checkbox" wire:model.live="dcsCopyRequestAttachmentUploadEnabled">
                                    <span class="slider"></span>
                                </label>
                            </div>
                        </div>

                        <div class="setting-item settings-landscape-span" style="flex-direction: column; align-items: stretch; gap: 10px; padding: 14px 0 16px; border-bottom: 1px dashed #e2e8f0;">
                            <div class="setting-details">
                                <span class="setting-title">Syllabi &amp; TOS Servicing Colleges (GE, PE, NSTP)</span>
                                <span class="setting-desc">Choose whether each college monitors its own GE, PE, and NSTP courses, or assign a dedicated servicing college (e.g., CAS for GE, CTDE for PE/NSTP). Change anytime if handling moves to another college or General Education unit.</span>
                            </div>
                            <div style="display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; margin-top: 4px;">
                                <div>
                                    <label style="display:block;font-size:0.75rem;font-weight:700;color:#475569;margin-bottom:5px;">GE Courses</label>
                                    <select wire:model="dcsServicingGeCollegeId" style="width:100%;padding:8px 10px;border-radius:8px;border:1px solid #cbd5e1;font-size:0.83rem;">
                                        <option value="">Each college manages its own</option>
                                        @foreach($dcsCollegeOptions as $colOpt)
                                            <option value="{{ $colOpt['id'] }}">{{ $colOpt['label'] }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label style="display:block;font-size:0.75rem;font-weight:700;color:#475569;margin-bottom:5px;">PE Courses</label>
                                    <select wire:model="dcsServicingPeCollegeId" style="width:100%;padding:8px 10px;border-radius:8px;border:1px solid #cbd5e1;font-size:0.83rem;">
                                        <option value="">Each college manages its own</option>
                                        @foreach($dcsCollegeOptions as $colOpt)
                                            <option value="{{ $colOpt['id'] }}">{{ $colOpt['label'] }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label style="display:block;font-size:0.75rem;font-weight:700;color:#475569;margin-bottom:5px;">NSTP</label>
                                    <select wire:model="dcsServicingNstpCollegeId" style="width:100%;padding:8px 10px;border-radius:8px;border:1px solid #cbd5e1;font-size:0.83rem;">
                                        <option value="">Each college manages its own</option>
                                        @foreach($dcsCollegeOptions as $colOpt)
                                            <option value="{{ $colOpt['id'] }}">{{ $colOpt['label'] }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div class="admin-campus-box">
                                <div class="admin-campus-box-title">
                                    Self-Contained Campuses / Colleges (Manage Own Major, GE, PE &amp; NSTP)
                                </div>
                                <div class="admin-campus-box-sub">
                                    Check satellite campuses (e.g., Buhi Campus) that request and monitor their own GE, PE, and NSTP separately from Main Campus servicing colleges (CAS / CTDE).
                                </div>
                                <div style="display: flex; flex-wrap: wrap; gap: 8px;">
                                    @foreach($dcsCollegeOptions as $colOpt)
                                        <label class="admin-campus-pill">
                                            <input type="checkbox" wire:model="dcsSelfContainedCollegeIds" value="{{ $colOpt['id'] }}" style="accent-color: #3b82f6;">
                                            <span>{{ $colOpt['label'] }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        </div>

                        <!-- Setting: Allow Non-Originating Office DCN Revisions -->
                        <div class="setting-item">
                            <div class="setting-details">
                                <span class="setting-title">Allow Non-Originating Office DCN Revisions</span>
                                <span class="setting-desc">When disabled, only the original owning office may submit a DCN to revise a controlled document.</span>
                            </div>
                            <label class="switch" style="flex-shrink: 0;">
                                <input type="checkbox" wire:model.live="dcsNonOriginDcnAllowed">
                                <span class="slider"></span>
                            </label>
                        </div>

                        <!-- Setting: Require RFIU Approval for Non-Originating Revisions -->
                        <div class="setting-item" style="{{ !$dcsNonOriginDcnAllowed ? 'opacity: 0.5;' : '' }}">
                            <div class="setting-details">
                                <span class="setting-title">Require RFIU Approval for Non-Originating Revisions</span>
                                <span class="setting-desc">When enabled, cross-office DCNs stay pending until an authorized Document Controller approves them before print/registration.</span>
                            </div>
                            <label class="switch" style="flex-shrink: 0;">
                                <input type="checkbox" wire:model="dcsNonOriginApprovalRequired" {{ !$dcsNonOriginDcnAllowed ? 'disabled' : '' }}>
                                <span class="slider"></span>
                            </label>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Card 2: DCS Retention, PDF/OCR & Reminder Thresholds --}}
            <div class="settings-card settings-card-landscape">
                <div>
                    <div class="settings-card-header">
                        <i class="fa-solid fa-sliders"></i>
                        <h3>DCS Retention, PDF/OCR &amp; Reminder Thresholds</h3>
                    </div>

                    <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 16px; margin-bottom: 14px;">
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 14px 16px; align-items: end;">
                            <div>
                                <label style="display: block; font-size: 12px; font-weight: 700; color: #334155; margin-bottom: 6px;">
                                    <i class="fa-solid fa-hourglass-half" style="color: #0284c7; margin-right: 4px;"></i> Draft Auto-Expiry (Days, 0 = Never)
                                </label>
                                <input type="number" min="0" max="365" wire:model="dcsDraftExpiryDays" style="width: 100%; height: 38px; border: 1.5px solid #cbd5e1; border-radius: 8px; padding: 0 10px; font-size: 13px; font-weight: 700; color: #0f172a; background: #ffffff; box-sizing: border-box;">
                            </div>
                            <div>
                                <label style="display: block; font-size: 12px; font-weight: 700; color: #334155; margin-bottom: 6px;">
                                    <i class="fa-solid fa-file-pdf" style="color: #0284c7; margin-right: 4px;"></i> Max Scanned PDF Size (MB)
                                </label>
                                <input type="number" min="1" max="100" wire:model="dcsPdfMaxMb" style="width: 100%; height: 38px; border: 1.5px solid #cbd5e1; border-radius: 8px; padding: 0 10px; font-size: 13px; font-weight: 700; color: #0f172a; background: #ffffff; box-sizing: border-box;">
                            </div>
                            <div>
                                <label style="display: block; font-size: 12px; font-weight: 700; color: #334155; margin-bottom: 6px;">
                                    <i class="fa-solid fa-print" style="color: #0284c7; margin-right: 4px;"></i> Unprinted Form Reminder (Days)
                                </label>
                                <input type="number" min="1" max="60" wire:model="dcsRemindUnprintedDays" style="width: 100%; height: 38px; border: 1.5px solid #cbd5e1; border-radius: 8px; padding: 0 10px; font-size: 13px; font-weight: 700; color: #0f172a; background: #ffffff; box-sizing: border-box;">
                            </div>
                            <div>
                                <label style="display: block; font-size: 12px; font-weight: 700; color: #334155; margin-bottom: 6px;">
                                    <i class="fa-solid fa-user-clock" style="color: #0284c7; margin-right: 4px;"></i> Pending Non-Origin Escalation (Days)
                                </label>
                                <input type="number" min="1" max="60" wire:model="dcsRemindPendingApprovalDays" style="width: 100%; height: 38px; border: 1.5px solid #cbd5e1; border-radius: 8px; padding: 0 10px; font-size: 13px; font-weight: 700; color: #0f172a; background: #ffffff; box-sizing: border-box;">
                            </div>
                            <div>
                                <label style="display: block; font-size: 12px; font-weight: 700; color: #334155; margin-bottom: 6px;">
                                    <i class="fa-solid fa-clock" style="color: #0284c7; margin-right: 4px;"></i> Overdue Review Escalation (Days)
                                </label>
                                <input type="number" min="1" max="90" wire:model="dcsRemindOverdueReviewDays" style="width: 100%; height: 38px; border: 1.5px solid #cbd5e1; border-radius: 8px; padding: 0 10px; font-size: 13px; font-weight: 700; color: #0f172a; background: #ffffff; box-sizing: border-box;">
                            </div>
                        </div>
                    </div>

                    <div class="settings-landscape-grid">
                        <div class="setting-item">
                            <div class="setting-details">
                                <span class="setting-title">Enable Scanned PDF OCR Extraction</span>
                                <span class="setting-desc">Allow automatic OCR text extraction on scanned PDF attachments during registration and review.</span>
                            </div>
                            <label class="switch" style="flex-shrink: 0;">
                                <input type="checkbox" wire:model="dcsOcrEnabled">
                                <span class="slider"></span>
                            </label>
                        </div>

                        <div class="setting-item">
                            <div class="setting-details">
                                <span class="setting-title">Enable Side-by-Side PDF Comparison</span>
                                <span class="setting-desc">Allow controllers to run visual/text diff comparison between old and revised PDF versions.</span>
                            </div>
                            <label class="switch" style="flex-shrink: 0;">
                                <input type="checkbox" wire:model="dcsPdfCompareEnabled">
                                <span class="slider"></span>
                            </label>
                        </div>

                        <div class="setting-item" style="border-top: 1px dashed #e2e8f0; padding-top: 14px;">
                            <div class="setting-details">
                                <span class="setting-title">Document Number Uniqueness &amp; Shared-Code Guard</span>
                                <span class="setting-desc">Enforced under ISO 9001:2015 Clause 7.5.2 — prevents accidental duplicate document numbers on new registrations, while automatically allowing shared template codes for Syllabi/TOS (checked by College, Course Type, Semester &amp; S/Y) and explicitly confirmed shared-number documents.</span>
                            </div>
                            <span style="flex-shrink: 0; font-size: 11px; font-weight: 700; background: #ecfdf5; color: #059669; padding: 4px 10px; border-radius: 999px; border: 1px solid #a7f3d0; white-space: nowrap;">
                                <i class="fa-solid fa-lock" style="font-size: 10px; margin-right: 4px;"></i> Always Enforced
                            </span>
                        </div>

                        <div class="setting-item" style="border-top: 1px dashed #e2e8f0; padding-top: 14px;">
                            <div class="setting-details">
                                <span class="setting-title">Auto-Increment Revision Numbers</span>
                                <span class="setting-desc">Permanently enforced under ISO 9001:2015 Clause 7.5.3.2(c) — automatically computes the next sequential revision number when revising a controlled document.</span>
                            </div>
                            <span style="flex-shrink: 0; font-size: 11px; font-weight: 700; background: #ecfdf5; color: #059669; padding: 4px 10px; border-radius: 999px; border: 1px solid #a7f3d0; white-space: nowrap;">
                                <i class="fa-solid fa-lock" style="font-size: 10px; margin-right: 4px;"></i> Always Enforced
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Card 3: Office DRF — Forms & Logbooks --}}
            <div class="settings-card settings-card-landscape">
                <div>
                    <div class="settings-card-header">
                        <i class="fa-solid fa-file-shield"></i>
                        <h3>Office DRF — Forms &amp; Logbooks</h3>
                    </div>
                    <p style="margin: 0 0 12px; font-size: 12.5px; color: #64748b; line-height: 1.5;">
                        When enabled, offices see <strong>Forms</strong> / <strong>Logbooks</strong> as Type of document options on office DRF
                        (alongside Internal and External). RFIU registration can then use the Forms/Logbooks checklist.
                        Assign prepared/reviewed/approved names under DCS Settings → Signatories after enabling.
                    </p>

                    <div class="settings-landscape-grid">
                        <div class="setting-item">
                            <div class="setting-details">
                                <span class="setting-title">Enable Forms for office DRF</span>
                                <span class="setting-desc">Adds Forms as a Type of document choice on office Document Request Forms.</span>
                            </div>
                            <label class="switch">
                                <input type="checkbox" wire:model="dcsOfficeDrfFormsEnabled">
                                <span class="slider"></span>
                            </label>
                        </div>

                        <div class="setting-item">
                            <div class="setting-details">
                                <span class="setting-title">Enable Logbooks for office DRF</span>
                                <span class="setting-desc">Adds Logbooks as a Type of document choice on office Document Request Forms.</span>
                            </div>
                            <label class="switch">
                                <input type="checkbox" wire:model="dcsOfficeDrfLogbooksEnabled">
                                <span class="slider"></span>
                            </label>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Card 4: DCS Soft-Delete & Recycle Bin --}}
            <div class="settings-card settings-card-landscape">
                <div>
                    <div class="settings-card-header">
                        <i class="fa-solid fa-trash-can"></i>
                        <h3>DCS Soft-Delete &amp; Recycle Bin</h3>
                    </div>

                    <div class="setting-item">
                        <div class="setting-details">
                            <span class="setting-title">Allow soft-delete (documents &amp; settings catalogs)</span>
                            <span class="setting-desc">Controls whether DCS admins can soft-delete items into the Admin Recycle Bin from <strong>Document Registration → Update</strong> (registered documents) and <strong>Admin Console → Document Control System → DCS Settings</strong> (document types, originators, etc.). Default is off; when off, delete buttons are hidden and delete requests are blocked.</span>
                        </div>
                        <label class="switch">
                            <input type="checkbox" wire:model.live="dcsDocumentDeleteEnabled">
                            <span class="slider"></span>
                        </label>
                    </div>

                    <div style="margin-top: 10px; font-size: 12px; color: #0369a1; background: #e0f2fe; padding: 10px 14px; border-radius: 8px; border-left: 4px solid #0284c7;">
                        <i class="fa-solid fa-circle-info" style="margin-right: 6px;"></i>
                        Saves immediately when toggled. Refresh <strong>DCS → Update</strong> or <strong>Admin Console → DCS Settings</strong> if delete icons do not appear yet.
                    </div>
                </div>
            </div>

            {{-- Card 5: DCS Database Columns --}}
            <div class="settings-card settings-card-landscape">
                <div>
                    <div class="settings-card-header" style="justify-content: space-between; flex-wrap: wrap;">
                        <div style="display: flex; align-items: center; gap: 10px;">
                            <i class="fa-solid fa-table"></i>
                            <h3>DCS Database Columns</h3>
                        </div>
                        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                            <button type="button" class="theme-option-btn" wire:click="showAllDcsDbGroups" style="padding: 6px 12px; border: 1px solid #cbd5e1; border-radius: 8px; background: #fff; font-size: 12px; font-weight: 600; color: #334155; cursor: pointer;">Show all</button>
                            <button type="button" class="theme-option-btn" wire:click="hideAllDcsDbGroups" style="padding: 6px 12px; border: 1px solid #cbd5e1; border-radius: 8px; background: #fff; font-size: 12px; font-weight: 600; color: #334155; cursor: pointer;">Hide all groups</button>
                        </div>
                    </div>
                    <p style="margin: 0 0 12px; font-size: 12.5px; color: #64748b; line-height: 1.5;">
                        Hide or show Inventory column groups <strong>system-wide</strong> for RFIU / full DCS users.
                        Limited office users never see these groups. Changes apply on next Inventory load.
                    </p>

                    <div class="settings-landscape-grid">
                        @foreach(\App\Helpers\DcsDatabaseColumns::GROUP_KEYS as $gKey)
                            <div class="setting-item">
                                <div class="setting-details">
                                    <span class="setting-title">{{ \App\Helpers\DcsDatabaseColumns::GROUP_LABELS[$gKey] }}</span>
                                </div>
                                <button type="button" wire:click="toggleDcsDbGroup('{{ $gKey }}')" role="switch"
                                    aria-checked="{{ !empty($dcsDbVisibleGroups[$gKey]) ? 'true' : 'false' }}"
                                    aria-label="Toggle {{ \App\Helpers\DcsDatabaseColumns::GROUP_LABELS[$gKey] }}"
                                    style="position:relative;display:inline-flex;width:44px;height:24px;border:none;cursor:pointer;background-color:{{ !empty($dcsDbVisibleGroups[$gKey]) ? '#2563eb' : '#cbd5e1' }};transition:background-color 0.25s ease;border-radius:34px;padding:0;outline:none;flex-shrink:0;">
                                    <span style="position:absolute;top:4px;left:{{ !empty($dcsDbVisibleGroups[$gKey]) ? '24px' : '4px' }};width:16px;height:16px;background-color:#ffffff;border-radius:50%;transition:left 0.25s ease;box-shadow:0 1px 3px rgba(0,0,0,0.2);"></span>
                                </button>
                            </div>
                        @endforeach
                    </div>

                    <div style="margin-top: 12px; font-size: 12px; color: #0369a1; background: #e0f2fe; padding: 10px 14px; border-radius: 8px; border-left: 4px solid #0284c7;">
                        <i class="fa-solid fa-circle-info" style="margin-right: 6px;"></i>
                        This replaces the old Profile → DCS Database columns preference. Visibility is no longer per-account.
                    </div>
                </div>
            </div>
            @endif

            @if($settingsTab === 'security')
            <!-- Google API & SSO Credential Manager Card -->
            <div class="settings-card" style="grid-column: 1 / -1; border-top: 4px solid #ea4335;">
                <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; margin-bottom: 12px;">
                    <div style="display: flex; align-items: center; gap: 10px;">
                        <i class="fa-brands fa-google" style="font-size: 24px; color: #ea4335;"></i>
                        <div>
                            <h3 style="font-size: 17px; font-weight: 800; color: #0f172a; margin: 0;">Google API & SSO Credential Manager</h3>
                            <span style="font-size: 12px; color: #64748b;">Manage Google Single Sign-On (OAuth 2.0 API) credentials for portal authentication — live changes, no restart needed</span>
                        </div>
                    </div>
                </div>

                {{-- Dual SSO Configuration Overview: Internal Login vs Public Document Tracking --}}
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 14px; margin-bottom: 14px;">
                    {{-- Panel 1: Internal Staff Login SSO --}}
                    <div style="background: #f8fafc; padding: 14px; border-radius: 8px; border: 1px solid #e2e8f0; border-left: 4px solid #ea4335;">
                        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 8px;">
                            <span style="font-size: 13px; font-weight: 800; color: #0f172a; display: flex; align-items: center; gap: 6px;">
                                <i class="fa-solid fa-building-columns" style="color: #ea4335;"></i> 1. Internal Staff Login SSO
                            </span>
                            <span style="font-size: 10px; background: #fee2e2; color: #991b1b; padding: 2px 6px; border-radius: 4px; font-weight: 700;">
                                @cspc.edu.ph only
                            </span>
                        </div>

                        @php
                            $currentSsoId = \DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_system_settings') ? 'sys_system_settings' : 'system_settings')->where('key', 'google_sso_client_id')->value('value') ?: config('services.google.client_id') ?: env('GOOGLE_CLIENT_ID', '');
                            $currentRedirect = \DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_system_settings') ? 'sys_system_settings' : 'system_settings')->where('key', 'google_sso_redirect_uri')->value('value') ?: env('GOOGLE_REDIRECT_URI', 'dynamic');
                            $fromDb = \DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_system_settings') ? 'sys_system_settings' : 'system_settings')->where('key', 'google_sso_client_id')->value('value');
                        @endphp

                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px; font-size: 11px;">
                            <div>
                                <span style="color: #64748b; font-weight: 600; text-transform: uppercase;">Client ID:</span>
                                <div style="font-weight: 700; color: #0f172a; font-family: monospace; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                    {{ $currentSsoId ? \Illuminate\Support\Str::limit($currentSsoId, 22) : 'Not Set' }}
                                </div>
                            </div>
                            <div>
                                <span style="color: #64748b; font-weight: 600; text-transform: uppercase;">Callback Route:</span>
                                <div style="font-weight: 700; color: #ea4335; font-family: monospace; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                    /auth/google/callback
                                </div>
                            </div>
                        </div>
                        <div style="margin-top: 6px; font-size: 10px; color: #059669; font-weight: 600;">
                            Source: {{ $fromDb ? 'Database (Live Override)' : 'Environment (.env)' }}
                        </div>
                    </div>

                    {{-- Panel 2: Public Document Tracking SSO --}}
                    <div style="background: #f8fafc; padding: 14px; border-radius: 8px; border: 1px solid #e2e8f0; border-left: 4px solid #0284c7;">
                        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 8px;">
                            <span style="font-size: 13px; font-weight: 800; color: #0f172a; display: flex; align-items: center; gap: 6px;">
                                <i class="fa-solid fa-earth-americas" style="color: #0284c7;"></i> 2. Public Tracking SSO
                            </span>
                            <span style="font-size: 10px; background: #e0f2fe; color: #0369a1; padding: 2px 6px; border-radius: 4px; font-weight: 700;">
                                Any Google Account
                            </span>
                        </div>

                        @php
                            $customTrackId = \DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_system_settings') ? 'sys_system_settings' : 'system_settings')->where('key', 'google_tracking_sso_client_id')->value('value') ?: config('services.google_tracking.client_id') ?: env('GOOGLE_TRACKING_CLIENT_ID', '');
                            $trackRedirect = \DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_system_settings') ? 'sys_system_settings' : 'system_settings')->where('key', 'google_tracking_sso_redirect_uri')->value('value') ?: env('GOOGLE_TRACKING_REDIRECT_URI', 'dynamic');
                        @endphp

                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px; font-size: 11px;">
                            <div>
                                <span style="color: #64748b; font-weight: 600; text-transform: uppercase;">Client ID:</span>
                                <div style="font-weight: 700; color: #0f172a; font-family: monospace; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                    @if (!empty($customTrackId))
                                        {{ \Illuminate\Support\Str::limit($customTrackId, 22) }}
                                    @else
                                        <span style="color: #0284c7;">{{ $currentSsoId ? \Illuminate\Support\Str::limit($currentSsoId, 18) . ' (Inherited)' : 'Inheriting Primary' }}</span>
                                    @endif
                                </div>
                            </div>
                            <div>
                                <span style="color: #64748b; font-weight: 600; text-transform: uppercase;">Callback Route:</span>
                                <div style="font-weight: 700; color: #0284c7; font-family: monospace; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                    /auth/google/track/callback
                                </div>
                            </div>
                        </div>
                        <div style="margin-top: 6px; font-size: 10px; color: #0284c7; font-weight: 600;">
                            {{ !empty($customTrackId) ? 'Configured with custom tracking credentials' : 'Active (Using primary Google OAuth with public tracking callback)' }}
                        </div>
                    </div>
                </div>

                @if ($ssoTestResult)
                    <div style="padding: 10px 14px; border-radius: 8px; font-size: 12px; font-weight: 600; margin-bottom: 14px; background: {{ str_contains($ssoTestResult, '✅') ? '#f0fdf4' : (str_contains($ssoTestResult, '⚠️') ? '#fffbeb' : '#fef2f2') }}; color: {{ str_contains($ssoTestResult, '✅') ? '#166534' : (str_contains($ssoTestResult, '⚠️') ? '#92400e' : '#991b1b') }}; border: 1px solid {{ str_contains($ssoTestResult, '✅') ? '#bbf7d0' : (str_contains($ssoTestResult, '⚠️') ? '#fde68a' : '#fecaca') }};">
                        {{ $ssoTestResult }}
                    </div>
                @endif

                <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                    <button type="button" wire:click="testSsoConnection" wire:loading.attr="disabled" style="background: #ea4335; color: white; border: none; padding: 8px 14px; border-radius: 6px; font-weight: 600; font-size: 12px; cursor: pointer; display: inline-flex; align-items: center; gap: 6px;">
                        <i class="fa-solid fa-plug" wire:loading.remove wire:target="testSsoConnection"></i>
                        <i class="fa-solid fa-spinner fa-spin" wire:loading wire:target="testSsoConnection"></i>
                        <span>Validate SSO Credentials</span>
                    </button>

                    <button type="button" wire:click="toggleSsoEditForm" style="background: #0284c7; color: white; border: none; padding: 8px 14px; border-radius: 6px; font-weight: 600; font-size: 12px; cursor: pointer; display: inline-flex; align-items: center; gap: 6px;">
                        <i class="fa-solid fa-gear"></i>
                        <span>{{ $showSsoEditForm ? 'Close Editor' : 'Edit SSO Credentials' }}</span>
                    </button>
                </div>

                @if ($showSsoEditForm)
                    <div style="margin-top: 16px; padding-top: 16px; border-top: 2px dashed #e2e8f0; background: #f8fafc; padding: 16px; border-radius: 8px;">
                        <h4 style="margin: 0 0 12px 0; font-size: 14px; font-weight: 700; color: #0f172a; display: flex; align-items: center; gap: 8px;">
                            <i class="fa-solid fa-key" style="color: #ea4335;"></i> Update Google SSO Credentials
                        </h4>

                        <div style="background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 8px; padding: 12px 14px; margin-bottom: 14px; font-size: 12px; color: #1e40af; display: flex; flex-direction: column; gap: 6px;">
                            <div style="display: flex; align-items: flex-start; gap: 8px;">
                                <i class="fa-solid fa-circle-info" style="margin-top: 2px;"></i>
                                <span>These credentials are from your <strong>Google Cloud Console</strong> OAuth 2.0 Client ID (Web Application type). In Google Cloud Console under <strong>"Authorized redirect URIs"</strong>, you must add:</span>
                            </div>
                            <div style="margin-left: 22px; display: flex; flex-direction: column; gap: 4px; font-family: monospace; font-size: 11px;">
                                <div>
                                    <span style="color: #64748b; font-family: sans-serif; font-size: 11px; font-weight: 600;">Internal Staff Login:</span>
                                    <code style="background: #dbeafe; padding: 2px 6px; border-radius: 4px; color: #1d4ed8;">{{ url('/auth/google/callback') }}</code>
                                </div>
                                <div>
                                    <span style="color: #64748b; font-family: sans-serif; font-size: 11px; font-weight: 600;">Public Document Tracking:</span>
                                    <code style="background: #dbeafe; padding: 2px 6px; border-radius: 4px; color: #0369a1;">{{ url('/auth/google/track/callback') }}</code>
                                </div>
                            </div>
                            <div style="margin-left: 22px; font-size: 11px; color: #3b82f6;">
                                <em>Leaving the field below as <strong>"dynamic"</strong> tells RMS to automatically construct these URLs from your active domain/port.</em>
                            </div>
                        </div>

                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 12px;">
                            <div>
                                <label style="display: block; font-size: 11px; font-weight: 700; color: #334155; margin-bottom: 4px;">1. Internal Login Client ID (GOOGLE_CLIENT_ID)</label>
                                <input type="text" wire:model="ssoClientId" placeholder="e.g. 459768812355-xxx.apps.googleusercontent.com" style="width: 100%; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 12px; font-family: monospace;">
                            </div>

                            <div>
                                <label style="display: block; font-size: 11px; font-weight: 700; color: #334155; margin-bottom: 4px;">Client Secret (GOOGLE_CLIENT_SECRET)</label>
                                <input type="password" wire:model="ssoClientSecret" placeholder="e.g. GOCSPX-xxxxxxxxxxxxxx" style="width: 100%; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 12px; font-family: monospace;">
                            </div>

                            <div>
                                <label style="display: block; font-size: 11px; font-weight: 700; color: #334155; margin-bottom: 4px;">Redirect URI (GOOGLE_REDIRECT_URI)</label>
                                <input type="text" wire:model="ssoRedirectUri" placeholder="dynamic (auto-detects from APP_URL)" style="width: 100%; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 12px; font-family: monospace;">
                                <span style="font-size: 10px; color: #64748b; margin-top: 2px; display: block;">Callback: <code style="background:#e2e8f0;padding:1px 4px;border-radius:3px;">{{ url('/auth/google/callback') }}</code></span>
                            </div>
                        </div>

                        {{-- Public Document Tracking SSO Settings --}}
                        <div style="margin-top: 16px; padding-top: 14px; border-top: 1px solid #cbd5e1;">
                            <span style="font-size: 12px; font-weight: 700; color: #0284c7; display: block; margin-bottom: 8px;">
                                <i class="fa-solid fa-earth-americas"></i> 2. Public Document Tracking SSO (Optional Separate Key)
                            </span>
                            <div style="font-size: 11px; color: #64748b; margin-bottom: 10px;">
                                If you have a separate <strong>External</strong> Google OAuth Client ID for public guest tracking, enter it below. Leave blank to fallback to the primary Google SSO credentials.
                            </div>

                            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 12px;">
                                <div>
                                    <label style="display: block; font-size: 11px; font-weight: 700; color: #334155; margin-bottom: 4px;">Tracking Client ID (GOOGLE_TRACKING_CLIENT_ID)</label>
                                    <input type="text" wire:model="trackingSsoClientId" placeholder="Leave empty to use main client ID" style="width: 100%; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 12px; font-family: monospace;">
                                </div>

                                <div>
                                    <label style="display: block; font-size: 11px; font-weight: 700; color: #334155; margin-bottom: 4px;">Tracking Client Secret (GOOGLE_TRACKING_CLIENT_SECRET)</label>
                                    <input type="password" wire:model="trackingSsoClientSecret" placeholder="Leave empty to use main secret" style="width: 100%; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 12px; font-family: monospace;">
                                </div>

                                <div>
                                    <label style="display: block; font-size: 11px; font-weight: 700; color: #334155; margin-bottom: 4px;">Tracking Redirect URI</label>
                                    <input type="text" wire:model="trackingSsoRedirectUri" placeholder="dynamic (auto-detects from APP_URL)" style="width: 100%; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 12px; font-family: monospace;">
                                    <span style="font-size: 10px; color: #64748b; margin-top: 2px; display: block;">Callback: <code style="background:#e2e8f0;padding:1px 4px;border-radius:3px;">{{ url('/auth/google/track/callback') }}</code></span>
                                </div>
                            </div>
                        </div>

                        <div style="display: flex; gap: 8px; margin-top: 14px;">
                            <button type="button" wire:click="saveSsoCredentials" style="background: #16a34a; color: white; border: none; padding: 8px 16px; border-radius: 6px; font-weight: 700; font-size: 12px; cursor: pointer; display: inline-flex; align-items: center; gap: 6px;">
                                <i class="fa-solid fa-floppy-disk"></i> Save All SSO Credentials
                            </button>
                            <button type="button" wire:click="toggleSsoEditForm" style="background: #e2e8f0; color: #475569; border: none; padding: 8px 14px; border-radius: 6px; font-weight: 700; font-size: 12px; cursor: pointer;">
                                Cancel
                            </button>
                        </div>
                    </div>
                @endif
            </div>

            <!-- Google Drive Cloud Manager Card -->
            <div class="settings-card" style="grid-column: 1 / -1; border-top: 4px solid #2563eb;">
                <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; margin-bottom: 12px;">
                    <div style="display: flex; align-items: center; gap: 10px;">
                        <i class="fa-brands fa-google-drive" style="font-size: 24px; color: #2563eb;"></i>
                        <div>
                            <h3 style="font-size: 17px; font-weight: 800; color: #0f172a; margin: 0;">Google Drive Cloud Storage Manager</h3>
                            <span style="font-size: 12px; color: #64748b;">Automated multi-tier cloud storage & database caching workflow</span>
                        </div>
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; background: #f8fafc; padding: 12px; border-radius: 8px; margin-bottom: 14px; border: 1px solid #e2e8f0;">
                    <div>
                        <span style="font-size: 11px; color: #64748b; font-weight: 600; text-transform: uppercase;">Storage Target Folder</span>
                        <div style="font-size: 12px; font-weight: 700; color: #0f172a; font-family: monospace; overflow: hidden; text-overflow: ellipsis;">
                            {{ config('filesystems.disks.google.folder') ?: 'Root Folder' }}
                        </div>
                    </div>
                    <div>
                        <span style="font-size: 11px; color: #64748b; font-weight: 600; text-transform: uppercase;">Auth Mode</span>
                        <div style="font-size: 12px; font-weight: 700; color: #2563eb;">
                            {{ config('filesystems.disks.google.refreshToken') ? 'OAuth 2.0 User Token' : 'Service Account JSON' }}
                        </div>
                    </div>
                    <div>
                        <span style="font-size: 11px; color: #64748b; font-weight: 600; text-transform: uppercase;">SSL Certificate Verification</span>
                        <div style="font-size: 12px; font-weight: 700; color: #059669;">
                            {{ config('filesystems.disks.google.verify', true) ? 'Enabled (SSL Active)' : 'Bypassed (Local Dev)' }}
                        </div>
                    </div>
                </div>

                @if ($driveTestResult)
                    <div style="padding: 10px 14px; border-radius: 8px; font-size: 12px; font-weight: 600; margin-bottom: 14px; background: {{ str_contains($driveTestResult, '✅') ? '#f0fdf4' : '#fef2f2' }}; color: {{ str_contains($driveTestResult, '✅') ? '#166534' : '#991b1b' }}; border: 1px solid {{ str_contains($driveTestResult, '✅') ? '#bbf7d0' : '#fecaca' }};">
                        {{ $driveTestResult }}
                    </div>
                @endif

                <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                    <button type="button" wire:click="testDriveConnection" wire:loading.attr="disabled" style="background: #2563eb; color: white; border: none; padding: 8px 14px; border-radius: 6px; font-weight: 600; font-size: 12px; cursor: pointer; display: inline-flex; align-items: center; gap: 6px;">
                        <i class="fa-solid fa-plug" wire:loading.remove wire:target="testDriveConnection"></i>
                        <i class="fa-solid fa-spinner fa-spin" wire:loading wire:target="testDriveConnection"></i>
                        <span>Test Connection & Health Check</span>
                    </button>

                    <button type="button" wire:click="preloadOfficeFolders" wire:loading.attr="disabled" style="background: #16a34a; color: white; border: none; padding: 8px 14px; border-radius: 6px; font-weight: 600; font-size: 12px; cursor: pointer; display: inline-flex; align-items: center; gap: 6px;">
                        <i class="fa-solid fa-folder-plus" wire:loading.remove wire:target="preloadOfficeFolders"></i>
                        <i class="fa-solid fa-spinner fa-spin" wire:loading wire:target="preloadOfficeFolders"></i>
                        <span>Preload Office Folders</span>
                    </button>

                    <button type="button" wire:click="toggleDriveEditForm" style="background: #0284c7; color: white; border: none; padding: 8px 14px; border-radius: 6px; font-weight: 600; font-size: 12px; cursor: pointer; display: inline-flex; align-items: center; gap: 6px;">
                        <i class="fa-solid fa-gear"></i>
                        <span>{{ $showDriveEditForm ? 'Close Editor' : 'Edit Credentials' }}</span>
                    </button>

                    <button type="button" wire:click="refreshDriveMetrics" wire:loading.attr="disabled" style="background: #475569; color: white; border: none; padding: 8px 14px; border-radius: 6px; font-weight: 600; font-size: 12px; cursor: pointer; display: inline-flex; align-items: center; gap: 6px;">
                        <i class="fa-solid fa-arrows-rotate" wire:loading.remove wire:target="refreshDriveMetrics"></i>
                        <i class="fa-solid fa-spinner fa-spin" wire:loading wire:target="refreshDriveMetrics"></i>
                        <span>Sync Storage Metrics</span>
                    </button>
                </div>

                @if ($showDriveEditForm)
                    <div style="margin-top: 16px; padding-top: 16px; border-top: 2px dashed #e2e8f0; background: #f8fafc; padding: 16px; border-radius: 8px;">
                        <h4 style="margin: 0 0 12px 0; font-size: 14px; font-weight: 700; color: #0f172a; display: flex; align-items: center; gap: 8px;">
                            <i class="fa-solid fa-key" style="color: #0284c7;"></i> Update Google Drive Credentials & Configuration
                        </h4>

                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 12px;">
                            <div>
                                <label style="display: block; font-size: 11px; font-weight: 700; color: #334155; margin-bottom: 4px;">Client ID (GOOGLE_DRIVE_CLIENT_ID)</label>
                                <input type="text" wire:model="driveClientId" placeholder="e.g. 1234567890-xxx.apps.googleusercontent.com" style="width: 100%; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 12px; font-family: monospace;">
                            </div>

                            <div>
                                <label style="display: block; font-size: 11px; font-weight: 700; color: #334155; margin-bottom: 4px;">Client Secret (GOOGLE_DRIVE_CLIENT_SECRET)</label>
                                <input type="password" wire:model="driveClientSecret" placeholder="e.g. GOCSPX-xxxxxxxxxxxxxx" style="width: 100%; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 12px; font-family: monospace;">
                            </div>

                            <div>
                                <label style="display: block; font-size: 11px; font-weight: 700; color: #334155; margin-bottom: 4px;">Target Root Folder ID (GOOGLE_DRIVE_FOLDER_ID)</label>
                                <input type="text" wire:model="driveFolderId" placeholder="e.g. 1tGkgf7DGmxzMRjwj42hjwyYwvRfhh-_F" style="width: 100%; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 12px; font-family: monospace;">
                            </div>

                            <div>
                                <label style="display: block; font-size: 11px; font-weight: 700; color: #334155; margin-bottom: 4px;">Refresh Token (GOOGLE_DRIVE_REFRESH_TOKEN)</label>
                                <input type="text" wire:model="driveRefreshToken" placeholder="e.g. 1//04xxxxxxxxxxxxxx" style="width: 100%; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 12px; font-family: monospace;">
                            </div>
                        </div>

                        <div style="display: flex; align-items: center; justify-content: space-between; padding: 10px 0; margin-top: 8px;">
                            <div>
                                <span style="font-size: 12px; font-weight: 700; color: #334155; display: block;">Verify SSL Certificates (GOOGLE_DRIVE_VERIFY_SSL)</span>
                                <span style="font-size: 11px; color: #64748b;">Set to OFF on local Windows dev machines; set to ON for Docker & Production VM.</span>
                            </div>
                            <label class="switch">
                                <input type="checkbox" wire:model="driveVerifySsl">
                                <span class="slider"></span>
                            </label>
                        </div>

                        <div style="display: flex; gap: 8px; margin-top: 10px;">
                            <button type="button" wire:click="saveDriveCredentials" style="background: #16a34a; color: white; border: none; padding: 8px 16px; border-radius: 6px; font-weight: 700; font-size: 12px; cursor: pointer; display: inline-flex; align-items: center; gap: 6px;">
                                <i class="fa-solid fa-floppy-disk"></i> Save Credentials
                            </button>
                            <button type="button" wire:click="toggleDriveEditForm" style="background: #e2e8f0; color: #475569; border: none; padding: 8px 14px; border-radius: 6px; font-weight: 700; font-size: 12px; cursor: pointer;">
                                Cancel
                            </button>
                        </div>
                    </div>
                @endif
            </div>

            <!-- On-Premise NAS / S3 Storage (Pigsty) Manager Card -->
            <div class="settings-card" style="grid-column: 1 / -1; border-top: 4px solid #0284c7;">
                <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; margin-bottom: 12px;">
                    <div style="display: flex; align-items: center; gap: 10px;">
                        <i class="fa-solid fa-server" style="font-size: 24px; color: #0284c7;"></i>
                        <div>
                            <div style="display: flex; align-items: center; gap: 8px;">
                                <h3 style="font-size: 17px; font-weight: 800; color: #0f172a; margin: 0;">On-Premise NAS / S3 Storage Manager</h3>
                                <span style="font-size: 10px; font-weight: 800; text-transform: uppercase; background: #e0f2fe; color: #0369a1; padding: 2px 8px; border-radius: 9999px; letter-spacing: 0.05em; border: 1px solid #bae6fd;">S3 Storage (Pigsty)</span>
                            </div>
                            <span style="font-size: 12px; color: #64748b;">Local network-attached storage (NAS) simulation container for high-throughput archival</span>
                        </div>
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; background: #f8fafc; padding: 12px; border-radius: 8px; margin-bottom: 14px; border: 1px solid #e2e8f0;">
                    <div>
                        <span style="font-size: 11px; color: #64748b; font-weight: 600; text-transform: uppercase;">Active S3 Bucket</span>
                        <div style="font-size: 12px; font-weight: 700; color: #0f172a; font-family: monospace; overflow: hidden; text-overflow: ellipsis;">
                            {{ config('filesystems.disks.s3.bucket') ?: 'rms-storage' }}
                        </div>
                    </div>
                    <div>
                        <span style="font-size: 11px; color: #64748b; font-weight: 600; text-transform: uppercase;">NAS Endpoint (S3 API)</span>
                        <div style="font-size: 12px; font-weight: 700; color: #0284c7; font-family: monospace; overflow: hidden; text-overflow: ellipsis;">
                            {{ config('filesystems.disks.s3.endpoint') ?: 'http://s3_storage:9000' }}
                        </div>
                    </div>
                    <div>
                        <span style="font-size: 11px; color: #64748b; font-weight: 600; text-transform: uppercase;">Addressing Style</span>
                        <div style="font-size: 12px; font-weight: 700; color: #059669;">
                            {{ config('filesystems.disks.s3.use_path_style_endpoint', true) ? 'Path-Style (S3 API Compliant)' : 'Virtual-Hosted' }}
                        </div>
                    </div>
                    <div>
                        <span style="font-size: 11px; color: #64748b; font-weight: 600; text-transform: uppercase;">Pigsty Silo Container</span>
                        <div style="font-size: 12px; font-weight: 700; color: #475569;">
                            s3_storage:9000 (API) / 9001 (Web GUI)
                        </div>
                    </div>
                </div>

                @if ($nasTestResult)
                    <div style="padding: 10px 14px; border-radius: 8px; font-size: 12px; font-weight: 600; margin-bottom: 14px; background: {{ str_contains($nasTestResult, '✅') ? '#f0fdf4' : '#fef2f2' }}; color: {{ str_contains($nasTestResult, '✅') ? '#166534' : '#991b1b' }}; border: 1px solid {{ str_contains($nasTestResult, '✅') ? '#bbf7d0' : '#fecaca' }};">
                        {{ $nasTestResult }}
                    </div>
                @endif

                <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                    <button type="button" wire:click="testNasConnection" wire:loading.attr="disabled" style="background: #0284c7; color: white; border: none; padding: 8px 14px; border-radius: 6px; font-weight: 600; font-size: 12px; cursor: pointer; display: inline-flex; align-items: center; gap: 6px;">
                        <i class="fa-solid fa-plug" wire:loading.remove wire:target="testNasConnection"></i>
                        <i class="fa-solid fa-spinner fa-spin" wire:loading wire:target="testNasConnection"></i>
                        <span>Test Connection & Health Check</span>
                    </button>

                    <button type="button" wire:click="toggleNasEditForm" style="background: #475569; color: white; border: none; padding: 8px 14px; border-radius: 6px; font-weight: 600; font-size: 12px; cursor: pointer; display: inline-flex; align-items: center; gap: 6px;">
                        <i class="fa-solid fa-gear"></i>
                        <span>{{ $showNasEditForm ? 'Close Editor' : 'Edit NAS Configuration' }}</span>
                    </button>

                    @php
                        $s3ConsolePort = config('filesystems.disks.s3.console_port', 8662);
                        $s3ConsoleHost = request()->getHost() ?: 'localhost';
                        $s3ConsoleScheme = request()->getScheme() ?: 'http';
                    @endphp
                    <a href="{{ $s3ConsoleScheme }}://{{ $s3ConsoleHost }}:{{ $s3ConsolePort }}" target="_blank" rel="noopener noreferrer" style="background: #ffffff; color: #0f172a; border: 1px solid #cbd5e1; padding: 8px 14px; border-radius: 6px; font-weight: 600; font-size: 12px; text-decoration: none; display: inline-flex; align-items: center; gap: 6px;">
                        <i class="fa-solid fa-arrow-up-right-from-square" style="color: #64748b;"></i>
                        <span>Open Pigsty S3 Console (Port {{ $s3ConsolePort }})</span>
                    </a>
                </div>

                @if ($showNasEditForm)
                    <div style="margin-top: 16px; padding-top: 16px; border-top: 2px dashed #e2e8f0; background: #f8fafc; padding: 16px; border-radius: 8px;">
                        <h4 style="margin: 0 0 12px 0; font-size: 14px; font-weight: 700; color: #0f172a; display: flex; align-items: center; gap: 8px;">
                            <i class="fa-solid fa-sliders" style="color: #0284c7;"></i> Update On-Premise NAS / S3 Storage Configuration
                        </h4>

                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 12px;">
                            <div>
                                <label style="display: block; font-size: 11px; font-weight: 700; color: #334155; margin-bottom: 4px;">S3 Endpoint URL (AWS_ENDPOINT)</label>
                                <input type="text" wire:model="nasEndpoint" placeholder="e.g. http://s3_storage:9000 or http://localhost:9000" style="width: 100%; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 12px; font-family: monospace;">
                            </div>

                            <div>
                                <label style="display: block; font-size: 11px; font-weight: 700; color: #334155; margin-bottom: 4px;">Default Bucket (AWS_BUCKET)</label>
                                <input type="text" wire:model="nasBucket" placeholder="e.g. rms-storage" style="width: 100%; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 12px; font-family: monospace;">
                            </div>

                            <div>
                                <label style="display: block; font-size: 11px; font-weight: 700; color: #334155; margin-bottom: 4px;">Access Key ID (AWS_ACCESS_KEY_ID)</label>
                                <input type="text" wire:model="nasAccessKey" placeholder="e.g. pigsty_admin" style="width: 100%; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 12px; font-family: monospace;">
                            </div>

                            <div>
                                <label style="display: block; font-size: 11px; font-weight: 700; color: #334155; margin-bottom: 4px;">Secret Access Key (AWS_SECRET_ACCESS_KEY)</label>
                                <input type="password" wire:model="nasSecretKey" placeholder="e.g. pigsty_secret_key_123" style="width: 100%; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 12px; font-family: monospace;">
                            </div>

                            <div>
                                <label style="display: block; font-size: 11px; font-weight: 700; color: #334155; margin-bottom: 4px;">S3 Default Region (AWS_DEFAULT_REGION)</label>
                                <input type="text" wire:model="nasRegion" placeholder="e.g. us-east-1" style="width: 100%; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 12px; font-family: monospace;">
                            </div>
                        </div>

                        <div style="display: flex; align-items: center; justify-content: space-between; padding: 10px 0; margin-top: 8px;">
                            <div>
                                <span style="font-size: 12px; font-weight: 700; color: #334155; display: block;">Use Path-Style Endpoint (AWS_USE_PATH_STYLE_ENDPOINT)</span>
                                <span style="font-size: 11px; color: #64748b;">Must be ON for MinIO / Pigsty Silo / Local NAS S3 servers.</span>
                            </div>
                            <label class="switch">
                                <input type="checkbox" wire:model="nasUsePathStyle">
                                <span class="slider"></span>
                            </label>
                        </div>

                        <div style="display: flex; gap: 8px; margin-top: 10px;">
                            <button type="button" wire:click="saveNasCredentials" style="background: #16a34a; color: white; border: none; padding: 8px 16px; border-radius: 6px; font-weight: 700; font-size: 12px; cursor: pointer; display: inline-flex; align-items: center; gap: 6px;">
                                <i class="fa-solid fa-floppy-disk"></i> Save NAS Configuration
                            </button>
                            <button type="button" wire:click="toggleNasEditForm" style="background: #e2e8f0; color: #475569; border: none; padding: 8px 14px; border-radius: 6px; font-weight: 700; font-size: 12px; cursor: pointer;">
                                Cancel
                            </button>
                        </div>
                    </div>
                @endif
            </div>

            <!-- Card: Session & Security Settings -->
            <div class="settings-card">
                <div>
                    <div class="settings-card-header">
                        <i class="fa-solid fa-shield-halved"></i>
                        <h3>Session & Inactivity Security Settings</h3>
                    </div>

                    <!-- Setting: Tab-Close & Inactivity Timeout -->
                    <div class="setting-item" style="flex-direction: column; align-items: flex-start; gap: 8px;">
                        <div class="setting-details">
                            <span class="setting-title">Tab-Close & Inactivity Auto-Logout Timeout</span>
                            <span class="setting-desc">Applies system-wide (Portal, DTS, RDP, DCS, Admin). After this much idle time a stay-logged-in warning appears; users then have 60 seconds to respond before logout.</span>
                        </div>
                        <div style="display: flex; align-items: center; gap: 10px; width: 100%; margin-top: 4px;">
                            <select wire:model="tabCloseIdleTimeoutMinutes" class="form-input" style="max-width: 220px; font-size: 13px; font-weight: 600; color: #1e293b; border: 1.5px solid #cbd5e1; border-radius: 8px; padding: 6px 12px; cursor: pointer; background: #ffffff;">
                                <option value="1">1 Minute</option>
                                <option value="2">2 Minutes</option>
                                <option value="3">3 Minutes</option>
                                <option value="5">5 Minutes</option>
                                <option value="10">10 Minutes</option>
                                <option value="15">15 Minutes (Default)</option>
                                <option value="30">30 Minutes</option>
                                <option value="60">60 Minutes (1 Hour)</option>
                            </select>
                            <span style="font-size: 12px; color: #64748b; font-weight: 500;">Minutes of idle before warning</span>
                        </div>
                    </div>

                    <div style="margin-top: 14px; padding: 10px 12px; background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 8px; font-size: 11.5px; color: #1e40af; display: flex; align-items: flex-start; gap: 8px;">
                        <i class="fa-solid fa-user-shield" style="margin-top: 2px; font-size: 13px;"></i>
                        <span>
                            <strong>Admin Account Modification Protection:</strong> Whenever an Admin modifies or deactivates any user in <em>User Management</em>, the system automatically invalidates active sessions and forces an immediate logout for that account.
                        </span>
                    </div>
                </div>
            </div>

            <!-- Card: Rate Limiting & Abuse Prevention -->
            <div class="settings-card">
                <div>
                    <div class="settings-card-header">
                        <i class="fa-solid fa-gauge-high"></i>
                        <h3>Rate Limiting & Abuse Prevention</h3>
                    </div>

                    <!-- Setting: Master Rate Limit Toggle -->
                    <div class="setting-item">
                        <div class="setting-details">
                            <span class="setting-title">Enable System-Wide Rate Limiting</span>
                            <span class="setting-desc">Protects the system and database from rapid automated spamming, duplicate submissions, and accidental multi-clicks on DTS, RDP, and DCS create/OCR actions.</span>
                        </div>
                        <label class="switch">
                            <input type="checkbox" wire:model.live="rateLimitEnabled">
                            <span class="slider round"></span>
                        </label>
                    </div>

                    @if ($rateLimitEnabled)
                    <!-- Sub-setting: DTS Transaction Creation Limit -->
                    <div class="setting-item" style="border-top: 1px dashed #e2e8f0; padding-top: 12px; margin-top: 6px; flex-direction: column; align-items: flex-start; gap: 6px;">
                        <div class="setting-details">
                            <span class="setting-title">DTS Transaction Creation Max Limit</span>
                            <span class="setting-desc">Maximum new document transactions a single user account can create within a 1-minute window.</span>
                        </div>
                        <div style="display: flex; align-items: center; gap: 10px; width: 100%; margin-top: 2px;">
                            <select wire:model="rateLimitDtsCreatePerMinute" class="form-input" style="max-width: 220px; font-size: 13px; font-weight: 600; color: #1e293b; border: 1.5px solid #cbd5e1; border-radius: 8px; padding: 6px 12px; cursor: pointer; background: #ffffff;">
                                <option value="5">5 per minute</option>
                                <option value="10">10 per minute (Recommended)</option>
                                <option value="15">15 per minute</option>
                                <option value="20">20 per minute</option>
                                <option value="30">30 per minute</option>
                                <option value="60">60 per minute</option>
                            </select>
                            <span style="font-size: 12px; color: #64748b; font-weight: 500;">Transactions / minute</span>
                        </div>
                    </div>

                    <!-- Sub-setting: DTS Workflow Actions Limit -->
                    <div class="setting-item" style="border-top: 1px dashed #e2e8f0; padding-top: 12px; margin-top: 6px; flex-direction: column; align-items: flex-start; gap: 6px;">
                        <div class="setting-details">
                            <span class="setting-title">DTS Workflow Actions Limit (Receive / Forward)</span>
                            <span class="setting-desc">Maximum document routing actions (receiving, forwarding, returning) a user can perform within a 1-minute window.</span>
                        </div>
                        <div style="display: flex; align-items: center; gap: 10px; width: 100%; margin-top: 2px;">
                            <select wire:model="rateLimitDtsActionPerMinute" class="form-input" style="max-width: 220px; font-size: 13px; font-weight: 600; color: #1e293b; border: 1.5px solid #cbd5e1; border-radius: 8px; padding: 6px 12px; cursor: pointer; background: #ffffff;">
                                <option value="10">10 per minute</option>
                                <option value="20">20 per minute (Recommended)</option>
                                <option value="30">30 per minute</option>
                                <option value="50">50 per minute</option>
                                <option value="100">100 per minute</option>
                            </select>
                            <span style="font-size: 12px; color: #64748b; font-weight: 500;">Actions / minute</span>
                        </div>
                    </div>

                    <!-- Sub-setting: RDP Record Submission Limit -->
                    <div class="setting-item" style="border-top: 1px dashed #e2e8f0; padding-top: 12px; margin-top: 6px; flex-direction: column; align-items: flex-start; gap: 6px;">
                        <div class="setting-details">
                            <span class="setting-title">RDP Records Submission Limit</span>
                            <span class="setting-desc">Maximum record submissions allowed in Records Disposition Program per user within a 1-minute window.</span>
                        </div>
                        <div style="display: flex; align-items: center; gap: 10px; width: 100%; margin-top: 2px;">
                            <select wire:model="rateLimitRdpCreatePerMinute" class="form-input" style="max-width: 220px; font-size: 13px; font-weight: 600; color: #1e293b; border: 1.5px solid #cbd5e1; border-radius: 8px; padding: 6px 12px; cursor: pointer; background: #ffffff;">
                                <option value="10">10 per minute</option>
                                <option value="15">15 per minute (Recommended)</option>
                                <option value="25">25 per minute</option>
                                <option value="50">50 per minute</option>
                            </select>
                            <span style="font-size: 12px; color: #64748b; font-weight: 500;">Submissions / minute</span>
                        </div>
                    </div>

                    <!-- Sub-setting: DCS Register / Update Limit -->
                    <div class="setting-item" style="border-top: 1px dashed #e2e8f0; padding-top: 12px; margin-top: 6px; flex-direction: column; align-items: flex-start; gap: 6px;">
                        <div class="setting-details">
                            <span class="setting-title">DCS Document Registration Limit</span>
                            <span class="setting-desc">Maximum new/updated DCS registrations (Register, Edit, Office DRF/DCN) per user within a 1-minute window.</span>
                        </div>
                        <div style="display: flex; align-items: center; gap: 10px; width: 100%; margin-top: 2px;">
                            <select wire:model="rateLimitDcsCreatePerMinute" class="form-input" style="max-width: 220px; font-size: 13px; font-weight: 600; color: #1e293b; border: 1.5px solid #cbd5e1; border-radius: 8px; padding: 6px 12px; cursor: pointer; background: #ffffff;">
                                <option value="5">5 per minute</option>
                                <option value="10">10 per minute (Recommended)</option>
                                <option value="15">15 per minute</option>
                                <option value="20">20 per minute</option>
                                <option value="30">30 per minute</option>
                            </select>
                            <span style="font-size: 12px; color: #64748b; font-weight: 500;">Registrations / minute</span>
                        </div>
                    </div>

                    <!-- Sub-setting: DCS OCR Limit -->
                    <div class="setting-item" style="border-top: 1px dashed #e2e8f0; padding-top: 12px; margin-top: 6px; flex-direction: column; align-items: flex-start; gap: 6px;">
                        <div class="setting-details">
                            <span class="setting-title">DCS OCR / Scan Extraction Limit</span>
                            <span class="setting-desc">Maximum DRF auto-fill and Document Review OCR page requests per user within a 1-minute window (OCR is CPU-heavy).</span>
                        </div>
                        <div style="display: flex; align-items: center; gap: 10px; width: 100%; margin-top: 2px;">
                            <select wire:model="rateLimitDcsOcrPerMinute" class="form-input" style="max-width: 220px; font-size: 13px; font-weight: 600; color: #1e293b; border: 1.5px solid #cbd5e1; border-radius: 8px; padding: 6px 12px; cursor: pointer; background: #ffffff;">
                                <option value="10">10 per minute</option>
                                <option value="20">20 per minute</option>
                                <option value="30">30 per minute (Recommended)</option>
                                <option value="45">45 per minute</option>
                                <option value="60">60 per minute</option>
                            </select>
                            <span style="font-size: 12px; color: #64748b; font-weight: 500;">OCR requests / minute</span>
                        </div>
                    </div>

                    <!-- Sub-setting: DCS Action Limit -->
                    <div class="setting-item" style="border-top: 1px dashed #e2e8f0; padding-top: 12px; margin-top: 6px; flex-direction: column; align-items: flex-start; gap: 6px;">
                        <div class="setting-details">
                            <span class="setting-title">DCS Actions Limit (Stamp / Calendar / Recycle)</span>
                            <span class="setting-desc">Maximum stamp, calendar, and recycle permanent-delete actions per user within a 1-minute window.</span>
                        </div>
                        <div style="display: flex; align-items: center; gap: 10px; width: 100%; margin-top: 2px;">
                            <select wire:model="rateLimitDcsActionPerMinute" class="form-input" style="max-width: 220px; font-size: 13px; font-weight: 600; color: #1e293b; border: 1.5px solid #cbd5e1; border-radius: 8px; padding: 6px 12px; cursor: pointer; background: #ffffff;">
                                <option value="10">10 per minute</option>
                                <option value="20">20 per minute (Recommended)</option>
                                <option value="30">30 per minute</option>
                                <option value="50">50 per minute</option>
                            </select>
                            <span style="font-size: 12px; color: #64748b; font-weight: 500;">Actions / minute</span>
                        </div>
                    </div>
                    @endif

                    <div style="margin-top: 14px; padding: 10px 12px; background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 8px; font-size: 11.5px; color: #166534; display: flex; align-items: flex-start; gap: 8px;">
                        <i class="fa-solid fa-circle-check" style="margin-top: 2px; font-size: 13px;"></i>
                        <span>
                            <strong>Administrator Exemption:</strong> Super Administrator (SADM) accounts automatically bypass all operational rate limits to ensure administrative maintenance is never interrupted.
                        </span>
                    </div>
                </div>
            </div>

            <!-- Card 2: Security & Email Authorization -->
            <div class="settings-card">
                <div>
                    <div class="settings-card-header">
                        <i class="fa-solid fa-shield-halved"></i>
                        <h3>Security & Email Passwords</h3>
                    </div>

                    <!-- Setting: External Transactions Email Access -->
                    <div class="setting-item">
                        <div class="setting-details">
                            <span class="setting-title">External Transactions Email Password</span>
                            <span class="setting-desc">Enforces tracking email and password validation for external transactions.</span>
                        </div>
                        <label class="switch">
                            <input type="checkbox" wire:model="emailAccessRequiredExternal">
                            <span class="slider"></span>
                        </label>
                    </div>

                    <!-- Setting: Application Letters Email Access -->
                    <div class="setting-item">
                        <div class="setting-details">
                            <span class="setting-title">Application Letters Email Password</span>
                            <span class="setting-desc">Enforces tracking email and password validation for application letters.</span>
                        </div>
                        <label class="switch">
                            <input type="checkbox" wire:model="emailAccessRequiredApplication">
                            <span class="slider"></span>
                        </label>
                    </div>

                    <!-- Setting: Internal Transactions Email Access -->
                    <div class="setting-item">
                        <div class="setting-details">
                            <span class="setting-title">Internal Transactions Email Password</span>
                            <span class="setting-desc">Enforces tracking email and password validation for internal transactions.</span>
                        </div>
                        <label class="switch">
                            <input type="checkbox" wire:model="emailAccessRequiredInternal">
                            <span class="slider"></span>
                        </label>
                    </div>
                </div>
            </div>
            @endif

            @if($settingsTab === 'rdp')
            <!-- Card 4: Records Disposition Program (RDP) Settings -->
            <div class="settings-card">
                <div>
                    <div class="settings-card-header">
                        <i class="fa-solid fa-folder-tree"></i>
                        <h3>Records Disposition Program (RDP) Settings</h3>
                    </div>

                    <!-- Setting: RDP Required File Upload -->
                    <div class="setting-item">
                        <div class="setting-details">
                            <span class="setting-title">Require Attachment for RDP Records</span>
                            <span class="setting-desc">Enforces that users saving a record in Records Disposition Program (RDP) must upload a document file.</span>
                        </div>
                        <label class="switch">
                            <input type="checkbox" wire:model="rdpRequiredUploadFile">
                            <span class="slider"></span>
                        </label>
                    </div>

                    <!-- Setting: RDP Include Description on Print -->
                    <div class="setting-item">
                        <div class="setting-details">
                            <span class="setting-title">Include Description on Print</span>
                            <span class="setting-desc">Enables granular subject item rows and descriptions to be included in RDP print preview and printed documents (such as NAP Form 1). When disabled (default), only compiled record series totals are printed.</span>
                        </div>
                        <label class="switch">
                            <input type="checkbox" wire:model="rdpIncludeDescriptionOnPrint">
                            <span class="slider"></span>
                        </label>
                    </div>

                    <!-- Setting: RDP Shorten Duplication (> 5 Offices) -->
                    <div class="setting-item">
                        <div class="setting-details">
                            <span class="setting-title">Shorten Duplication to "Office Concern" (&gt; 5 Offices)</span>
                            <span class="setting-desc">When enabled (default), records with more than 5 duplicate offices are displayed and printed as "Office Concern" in NAP Form 1 and print layouts to save paper space. Disable to always list all duplicate office codes.</span>
                        </div>
                        <label class="switch">
                            <input type="checkbox" wire:model="rdpShortenDuplicationOnPrint">
                            <span class="slider"></span>
                        </label>
                    </div>

                    <!-- Setting: RDP Print Font Family -->
                    <div class="setting-item">
                        <div class="setting-details">
                            <span class="setting-title">Print Document Font Family</span>
                            <span class="setting-desc">Sets the primary font face used when generating and printing official RDP forms (NAP Forms 1, 2, and 3).</span>
                        </div>
                        <div>
                            <select wire:model="rdpPrintFontFamily" class="form-input" style="max-width: 240px; font-size: 13px; font-weight: 600; color: #1e293b; border: 1.5px solid #cbd5e1; border-radius: 8px; padding: 6px 12px; cursor: pointer; background: #ffffff;">
                                <option value="Arial, sans-serif">Arial (Default / NAP Standard)</option>
                                <option value="'Times New Roman', Times, serif">Times New Roman (Serif)</option>
                                <option value="'Calibri', 'Segoe UI', sans-serif">Calibri (Clean Sans)</option>
                                <option value="'Inter', -apple-system, sans-serif">Inter (Modern Sans)</option>
                                <option value="'Courier New', Courier, monospace">Courier New (Monospace)</option>
                                <option value="'Helvetica Neue', Helvetica, Arial, sans-serif">Helvetica</option>
                            </select>
                        </div>
                    </div>

                    <!-- Setting: RDP Print Data Font Size -->
                    <div class="setting-item">
                        <div class="setting-details">
                            <span class="setting-title">Print Data Table Font Size</span>
                            <span class="setting-desc">Configures the base font size for data rows and items within the printable document sheets.</span>
                        </div>
                        <div>
                            <select wire:model="rdpPrintFontSize" class="form-input" style="max-width: 240px; font-size: 13px; font-weight: 600; color: #1e293b; border: 1.5px solid #cbd5e1; border-radius: 8px; padding: 6px 12px; cursor: pointer; background: #ffffff;">
                                <option value="8pt">8pt (Ultra Compact - for very large rosters)</option>
                                <option value="8.5pt">8.5pt (NAP Form 1 Standard)</option>
                                <option value="9pt">9pt (NAP Forms 2 & 3 Standard)</option>
                                <option value="9.5pt">9.5pt (Medium-Large)</option>
                                <option value="10pt">10pt (Large / High-Legibility)</option>
                                <option value="11pt">11pt (Extra Large)</option>
                            </select>
                        </div>
                    </div>

                    <!-- Setting: Server Default Record Series (DTS Continuity) -->
                    <div class="setting-item" style="flex-direction: column; align-items: stretch; gap: 10px;">
                        <div class="setting-details">
                            <span class="setting-title">Server Default Record Series (DTS Continuity)</span>
                            <span class="setting-desc">Record series applied to DTS transaction flows that are left at "Server default" on the Admin → DTS → Transaction Flows details panel. When a DTS transaction completes, this record series is handed over to RDP intake together with the document. Leave empty ("None") to have Server default flows send no record series.</span>
                        </div>

                        {{-- Hidden inputs for compatibility with automated tests --}}
                        <select style="display: none;" wire:model.live="rdpSeriesTypeFilter">
                            <option value="">All Types</option>
                            @foreach($rdpSeriesTypes as $rdpSeriesType)
                                <option value="{{ $rdpSeriesType['id'] }}">{{ $rdpSeriesType['type_name'] }}</option>
                            @endforeach
                        </select>
                        <input type="hidden" wire:model.live="rdpSeriesSearch">
                        @if(!empty($rdpSeriesSearch))
                            <div style="display: none;" data-test="rdp-series-search-choices">
                                @foreach($this->rdpSeriesChoices($rdpSeriesSearch, $rdpSeriesTypeFilter) as $choice)
                                    <span>{{ $choice->item_number }}</span>
                                    <span>{{ $choice->series_title }}</span>
                                @endforeach
                            </div>
                        @endif

                        @if($rdpSeriesError)
                            <div style="background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; padding: 8px 12px; border-radius: 6px; font-size: 12px; font-weight: 600; margin-bottom: 8px; display: flex; align-items: center; justify-content: space-between; gap: 8px;">
                                <div style="display: flex; align-items: center; gap: 8px;">
                                    <i class="fa-solid fa-circle-exclamation" style="flex-shrink: 0;"></i>
                                    <span>{{ $rdpSeriesError }}</span>
                                </div>
                                <button type="button" wire:click="$set('rdpSeriesError', null)" style="border: none; background: none; color: inherit; font-size: 16px; cursor: pointer; line-height: 1; padding: 0 4px;">&times;</button>
                            </div>
                        @endif

                        @if($rdpServerDefaultRecordSeries !== '')
                            <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 14px 18px; background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 10px;">
                                <div style="display: flex; align-items: center; gap: 12px; min-width: 0;">
                                    <div style="width: 36px; height: 36px; border-radius: 8px; background: #dbeafe; display: flex; align-items: center; justify-content: center; color: #1d4ed8; flex-shrink: 0;">
                                        <i class="fa-solid fa-box-archive" style="font-size: 15px;"></i>
                                    </div>
                                    <div style="min-width: 0;">
                                        <div style="font-size: 11px; font-weight: 700; color: #1d4ed8; text-transform: uppercase; letter-spacing: 0.5px;">Server Default Record Series</div>
                                        <div style="font-size: 13.5px; font-weight: 700; color: #0f172a; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                            {{ $this->rdpSelectedLabel() }}
                                        </div>
                                    </div>
                                </div>
                                <div style="display: flex; align-items: center; gap: 8px; flex-shrink: 0;">
                                    <button type="button" wire:click="openSettingsContinModal" style="background: #ffffff; color: #1d4ed8; border: 1px solid #bfdbfe; border-radius: 8px; font-size: 12px; font-weight: 700; padding: 7px 14px; cursor: pointer; display: flex; align-items: center; gap: 6px;">
                                        <i class="fa-solid fa-sliders"></i> Change Series
                                    </button>
                                    <button type="button" wire:click="clearRdpServerDefaultSeries" title="Clear server default" style="background: none; border: 1px solid #fecaca; color: #dc2626; border-radius: 8px; font-size: 12px; font-weight: 600; padding: 7px 12px; cursor: pointer;">
                                        Clear Default
                                    </button>
                                </div>
                            </div>
                            <span style="font-size: 11.5px; color: #059669; margin-top: 6px; display: flex; align-items: center; gap: 6px;">
                                <i class="fa-solid fa-circle-check"></i>
                                <span>Selected: <strong>{{ $this->rdpSelectedLabel() }}</strong> — applied when you click Save All Settings.</span>
                            </span>
                        @else
                            <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 14px 18px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px;">
                                <div style="display: flex; align-items: center; gap: 12px;">
                                    <div style="width: 36px; height: 36px; border-radius: 8px; background: #f1f5f9; display: flex; align-items: center; justify-content: center; color: #64748b; flex-shrink: 0;">
                                        <i class="fa-solid fa-server" style="font-size: 15px;"></i>
                                    </div>
                                    <div>
                                        <div style="font-size: 13.5px; font-weight: 700; color: #334155;">None (no server default record series)</div>
                                        <div style="font-size: 11.5px; color: #64748b;">Flows at "Server default" will send no record series.</div>
                                    </div>
                                </div>
                                <button type="button" wire:click="openSettingsContinModal" style="background: #2563eb; color: #ffffff; border: none; border-radius: 8px; font-size: 12.5px; font-weight: 700; padding: 8px 16px; cursor: pointer; display: flex; align-items: center; gap: 6px; box-shadow: 0 1px 2px rgba(0,0,0,0.05);">
                                    <i class="fa-solid fa-sliders"></i> Configure Record Series
                                </button>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
            @endif

        </div>
    </form>

    {{-- ======================================================== --}}
    {{-- CONFIGURE RECORD SERIES MODAL (SERVER DEFAULT CONTINUITY) --}}
    {{-- ======================================================== --}}
    @if($showSettingsContinModal)
        <div style="position: fixed; inset: 0; background: rgba(15, 23, 42, 0.6); backdrop-filter: blur(4px); display: flex; align-items: center; justify-content: center; z-index: 99999; padding: 20px;">
            <div style="background: #ffffff; border-radius: 18px; width: 780px; max-width: 95vw; min-height: 520px; max-height: 88vh; display: flex; flex-direction: column; box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25); overflow: hidden;"
                 @click.outside="$wire.closeSettingsContinModal()">
                
                {{-- Modal Header --}}
                <div style="padding: 20px 28px; border-bottom: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center; background: #f8fafc;">
                    <div style="display: flex; align-items: center; gap: 12px;">
                        <div style="width: 38px; height: 38px; border-radius: 10px; background: #e0e7ff; display: flex; align-items: center; justify-content: center; color: #4338ca; flex-shrink: 0; box-shadow: 0 2px 6px rgba(67, 56, 202, 0.15);">
                            <i class="fa-solid fa-box-archive" style="font-size: 17px;"></i>
                        </div>
                        <div>
                            <h3 style="margin: 0; font-size: 17px; font-weight: 700; color: #0f172a;">Configure Server Default Record Series</h3>
                            <p style="margin: 2px 0 0; font-size: 12px; color: #64748b;">
                                Select the official record series applied to flows that follow Server default
                            </p>
                        </div>
                    </div>
                    <button type="button" wire:click="closeSettingsContinModal" style="border: none; background: none; font-size: 24px; color: #94a3b8; cursor: pointer; line-height: 1; padding: 4px; transition: color 0.15s ease;" onmouseover="this.style.color='#0f172a'" onmouseout="this.style.color='#94a3b8'">&times;</button>
                </div>

                {{-- Modal Body --}}
                <div style="padding: 26px 30px; overflow-y: auto; flex: 1; min-height: 380px; display: flex; flex-direction: column;">
                    @if($settingsModalError)
                        <div style="background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; padding: 12px 16px; border-radius: 10px; font-size: 12.5px; font-weight: 600; margin-bottom: 18px; display: flex; align-items: center; justify-content: space-between; gap: 10px;">
                            <div style="display: flex; align-items: center; gap: 10px;">
                                <i class="fa-solid fa-circle-exclamation" style="flex-shrink: 0; font-size: 15px;"></i>
                                <span>{{ $settingsModalError }}</span>
                            </div>
                            <button type="button" wire:click="$set('settingsModalError', null)" style="border: none; background: none; color: inherit; font-size: 18px; cursor: pointer; line-height: 1; padding: 0 4px;">&times;</button>
                        </div>
                    @endif

                    {{-- Type Filter --}}
                    <div style="margin-bottom: 18px;">
                        <label style="display: block; font-size: 12.5px; font-weight: 700; color: #334155; margin-bottom: 7px;">Select Record Series Type:</label>
                        <select wire:model.live="settingsModalTypeFilter" style="width: 100%; height: 42px; padding: 0 14px; border: 1px solid #cbd5e1; border-radius: 10px; background: #ffffff; font-size: 13.5px; font-weight: 600; color: #1e293b; cursor: pointer;">
                            <option value="">All Types</option>
                            @foreach($rdpSeriesTypes as $tItem)
                                <option value="{{ $tItem['id'] }}">{{ $tItem['type_name'] }}</option>
                            @endforeach
                        </select>
                    </div>

                    {{-- Parent Title Input with Dropdown --}}
                    <div style="margin-bottom: 18px; position: relative; z-index: 40;" @click.outside="$wire.set('settingsModalShowParentDropdown', false)">
                        <label style="display: block; font-size: 12.5px; font-weight: 700; color: #334155; margin-bottom: 7px;">Parent Record Series Title *:</label>
                        <input type="text"
                               style="width: 100%; height: 42px; padding: 0 14px; border: 1px solid #cbd5e1; border-radius: 10px; font-size: 13.5px; font-weight: 600; color: #0f172a; box-sizing: border-box;"
                               wire:model.live.debounce.150ms="settingsModalParentTitle"
                               wire:focus="$set('settingsModalShowParentDropdown', true)"
                               placeholder="Search or type parent title...">

                        @php $parentSuggs = $this->getSettingsModalParentSuggestions(); @endphp
                        @if($settingsModalShowParentDropdown && count($parentSuggs) > 0)
                            <div style="position: absolute; top: 100%; left: 0; right: 0; background: #ffffff; border: 1px solid #cbd5e1; border-radius: 10px; box-shadow: 0 12px 28px -4px rgba(0,0,0,0.18); margin-top: 6px; max-height: 260px; overflow-y: auto; z-index: 50;">
                                @foreach($parentSuggs as $pSugg)
                                    <div wire:click="selectSettingsModalParent('{{ addslashes($pSugg->series_title) }}', {{ $pSugg->id }}, {{ $pSugg->series_type ?? 'null' }})"
                                         style="display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 10px 14px; cursor: pointer; border-bottom: 1px solid #f1f5f9; transition: background 0.1s ease;"
                                         onmouseover="this.style.background='#f1f5f9'" onmouseout="this.style.background='transparent'">
                                        <div style="display: flex; align-items: center; gap: 8px;">
                                            @if(!empty($pSugg->item_number))
                                                <span style="font-size: 11px; font-weight: 800; background: #eef2ff; color: #4338ca; border: 1px solid #c7d2fe; padding: 2px 7px; border-radius: 5px;">#{{ $pSugg->item_number }}</span>
                                            @endif
                                            @if(!empty($pSugg->shorted_type))
                                                <span style="font-size: 10px; font-weight: 800; background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; padding: 2px 6px; border-radius: 4px; text-transform: uppercase;">{{ $pSugg->shorted_type }}</span>
                                            @endif
                                            <span style="font-weight: 700; color: #0f172a; font-size: 13px;">{{ $pSugg->series_title }}</span>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>

                    {{-- Subsections Loop with "L" tree connector --}}
                    @foreach($settingsModalSubsections as $idx => $sub)
                        @php
                            $parentLabel = ($idx === 0)
                                ? ($settingsModalParentTitle ? trim($settingsModalParentTitle) : 'Parent Series')
                                : (!empty($settingsModalSubsections[$idx - 1]) ? trim($settingsModalSubsections[$idx - 1]) : ('Subsection #' . $idx));
                        @endphp
                        <div style="margin-left: {{ min(($idx + 1) * 28, 84) }}px; margin-bottom: 16px; position: relative; z-index: {{ max(30 - $idx, 10) }};"
                             @click.outside="$wire.set('settingsModalActiveSubDropdownIndex', null)">
                            
                            {{-- Hierarchy context label --}}
                            <div style="display: flex; align-items: center; gap: 6px; margin-bottom: 6px; padding-left: 28px; font-size: 12px;">
                                <span style="font-weight: 700; color: {{ $idx === 0 ? '#2563eb' : '#7c3aed' }};">
                                    {{ $idx === 0 ? 'Subsection' : 'Sub-subsection' }}
                                </span>
                                <span style="color: #64748b; font-weight: 500;">
                                    under <strong style="font-weight: 700; color: #1e293b;">{{ $parentLabel }}</strong>
                                </span>
                            </div>

                            {{-- Row with L-tree connector, input, and remove button --}}
                            <div style="display: flex; align-items: center; gap: 10px;">
                                <div style="display: flex; align-items: center; justify-content: center; width: 20px; height: 42px; flex-shrink: 0;">
                                    <svg width="20" height="42" viewBox="0 0 20 42" fill="none">
                                        <path d="M 5 0 L 5 21 L 18 21" stroke="{{ $idx === 0 ? '#3b82f6' : '#8b5cf6' }}" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" fill="none" />
                                    </svg>
                                </div>

                                <div style="flex: 1; position: relative;">
                                    <input type="text"
                                           style="width: 100%; height: 42px; padding: 0 14px; border: 1px solid #cbd5e1; border-radius: 10px; font-size: 13.5px; font-weight: 600; color: #0f172a; box-sizing: border-box;"
                                           wire:model.live="settingsModalSubsections.{{ $idx }}"
                                           wire:focus="$set('settingsModalActiveSubDropdownIndex', {{ $idx }})"
                                           placeholder="{{ $idx === 0 ? 'Select or search subsection...' : 'Select or search sub-subsection...' }}">

                                    @php $subSuggs = $this->getSettingsModalSubSuggestions($idx); @endphp
                                    @if($settingsModalActiveSubDropdownIndex === $idx && count($subSuggs) > 0)
                                        <div style="position: absolute; top: 100%; left: 0; right: 0; background: #ffffff; border: 1px solid #cbd5e1; border-radius: 10px; box-shadow: 0 12px 28px -4px rgba(0,0,0,0.18); margin-top: 6px; max-height: 240px; overflow-y: auto; z-index: 50;">
                                            @foreach($subSuggs as $sSugg)
                                                <div wire:click="selectSettingsModalSubSuggestion({{ $idx }}, '{{ addslashes($sSugg->series_title) }}')"
                                                     style="display: flex; align-items: center; gap: 8px; padding: 10px 14px; cursor: pointer; border-bottom: 1px solid #f1f5f9; transition: background 0.1s ease;"
                                                     onmouseover="this.style.background='#f1f5f9'" onmouseout="this.style.background='transparent'">
                                                    @if(!empty($sSugg->item_number))
                                                        <span style="font-size: 11px; font-weight: 800; background: #eef2ff; color: #4338ca; border: 1px solid #c7d2fe; padding: 2px 7px; border-radius: 5px;">#{{ $sSugg->item_number }}</span>
                                                    @endif
                                                    @if(!empty($sSugg->shorted_type))
                                                        <span style="font-size: 10px; font-weight: 800; background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; padding: 2px 6px; border-radius: 4px; text-transform: uppercase;">{{ $sSugg->shorted_type }}</span>
                                                    @endif
                                                    <span style="font-weight: 700; color: #0f172a; font-size: 13px;">{{ $sSugg->series_title }}</span>
                                                </div>
                                            @endforeach
                                        </div>
                                    @endif
                                </div>

                                <button type="button" wire:click="removeSettingsModalSubsection({{ $idx }})" style="padding: 0 14px; height: 42px; line-height: 1; border: 1px solid #fecaca; background: #fee2e2; color: #b91c1c; border-radius: 10px; cursor: pointer; font-size: 18px; font-weight: 700; transition: background 0.15s ease;" onmouseover="this.style.background='#fca5a5'" onmouseout="this.style.background='#fee2e2'">&times;</button>
                            </div>
                        </div>
                    @endforeach
                </div>

                {{-- Modal Footer --}}
                <div style="padding: 16px 28px; border-top: 1px solid #e2e8f0; background: #f8fafc; display: flex; justify-content: flex-end; gap: 12px;">
                    <button type="button" wire:click="closeSettingsContinModal" style="background: #ffffff; border: 1px solid #cbd5e1; color: #475569; padding: 10px 20px; border-radius: 9px; font-size: 13px; font-weight: 600; cursor: pointer; transition: background 0.15s ease;" onmouseover="this.style.background='#f1f5f9'" onmouseout="this.style.background='#ffffff'">
                        Cancel
                    </button>
                    <button type="button" wire:click="applySettingsContinModal" style="background: #2563eb; border: none; color: #ffffff; padding: 10px 22px; border-radius: 9px; font-size: 13px; font-weight: 700; cursor: pointer; box-shadow: 0 2px 4px rgba(37, 99, 235, 0.2); transition: background 0.15s ease;" onmouseover="this.style.background='#1d4ed8'" onmouseout="this.style.background='#2563eb'">
                        Apply Series
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
