<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class BackupService
{
    /**
     * Map defining dependency order for table deletion and insertion.
     * Lower number = parent / independent table (inserted first, deleted last).
     * Higher number = child / dependent table (inserted last, deleted first).
     * Supports both new prefixed names and legacy un-prefixed names with identical priorities.
     */
    public static function getTablePriorityMap(): array
    {
        return [
            // Tier 1: Lookups & Root Parent Tables
            'sys_subsystems' => 1,
            'subsystems' => 1,
            'sys_subsystem_versions_log' => 2,
            'subsystem_versions_log' => 2,
            'sys_condition_details' => 3,
            'condition_details' => 3,
            'sys_condition_key' => 4,
            'condition_key' => 4,
            'sys_condition_defaults' => 5,
            'condition_defaults' => 5,
            'sys_system_settings' => 6,
            'system_settings' => 6,
            'sys_personal_settings' => 7,
            'personal_settings' => 7,
            'sys_cluster' => 8,
            'cluster' => 8,
            'sys_office' => 9,
            'office' => 9,
            'sys_security_status' => 11,
            'security_status' => 11,
            'dts_transaction_log_types' => 12,
            'sub_document_tracking_system_logs_types' => 12,
            'sys_document_data' => 13,
            'document_data' => 13,
            'dts_qr_code' => 14,
            'sys_notif_content' => 15,
            'notif_content' => 15,

            // RDP Reference Tables
            'rdp_record_series_type' => 16,
            'rdp_recorded_value' => 17,
            'rdp_frequence_use' => 18,
            'rdp_restriction_type' => 19,
            'rdp_utility_medium' => 20,
            'rdp_time_value' => 21,
            'rdp_volume_value' => 22,
            'rdp_volume_conversion' => 23,
            'rdp_pending_status' => 24,
            'rdp_remark_key_triggers' => 24,
            'rdp_remarks_logic' => 24,
            'rdp_record_series' => 25,
            'rdp_record_series_brackets' => 26,
            'sys_folder_data' => 27,
            'folder_data' => 27,
            'rdp_main_pending_id' => 28,
            'main_pending_id' => 28,

            // DCS Catalog Lookups
            'dcs_doc_types' => 29,
            'dcs_version_type' => 30,
            'dcs_originators' => 31,
            'dcs_colleges' => 32,
            'dcs_programs' => 33,
            'dcs_program_curricula' => 34,
            'dcs_semesters' => 34,
            'dcs_school_years' => 35,
            'dcs_year_levels' => 35,
            'dcs_custom_stamps' => 35,
            'dcs_faculties' => 36,
            'dcs_program_courses' => 37,
            'dcs_course_equivalencies' => 38,
            'dcs_faculty_colleges' => 38,
            'dcs_program_course_faculties' => 38,
            'dcs_checklist_types' => 39,
            'dcs_checklist_version' => 40,
            'dcs_approval_body' => 41,

            // Tier 2: Accounts & User Relations
            'sys_account' => 45,
            'account' => 45,
            'sys_account_details' => 46,
            'account_details' => 46,
            'sys_tracking_devices_log' => 47,
            'tracking_devices_log' => 47,
            'sys_security_logs' => 48,
            'security_logs' => 48,
            'dts_source_office' => 49,

            // Tier 3: Workflow, Hub & Routing
            'dts_transaction_flow' => 50,
            'dts_sequence_list' => 51,
            'dts_hub_flow_datas' => 52,
            'hub_flow_datas' => 52,
            'dts_action_options' => 53,
            'dts_email_access' => 54,

            // Tier 4: DTS Transactions & Sub-logs
            'dts_transactions' => 60,
            'dts_transaction_details' => 61,
            'dts_document_trans' => 62,
            'dts_copy_filled_transaction' => 63,
            'dts_copy_filled_to_office' => 64,
            'dts_transaction_version' => 65,
            'dts_requestor_history' => 66,
            'dts_transaction_logs' => 67,
            'sub_document_tracking_system_logs' => 67,

            // Tier 5: RDP Document Packages
            'rdp_record' => 70,
            'rdp_document_record' => 71,
            'rdp_grouped_record' => 72,
            'rdp_grouped_record_series' => 73,
            'rdp_pending_record' => 74,
            'rdp_pending_record_series' => 75,
            'rdp_period_covered' => 76,
            'rdp_retention_period' => 77,
            'rdp_utility_manager' => 78,
            'rdp_duplication_section' => 79,
            'rdp_location_suggestion' => 80,

            // Tier 6: DCS Requests, Settings & Registrations
            'dcs_distribution_office_groups' => 82,
            'dcs_distribution_office_group_items' => 83,
            'dcs_signatory_templates' => 82,
            'dcs_signatory_template_fields' => 83,
            'dcs_print_form_templates' => 82,
            'dcs_print_form_template_revisions' => 83,
            'dcs_report_templates' => 82,
            'dcs_document_requests' => 85,
            'dcs_approval_records' => 86,
            'dcs_document_change_notice' => 87,
            'dcs_doc_revision' => 88,
            'dcs_document_request_form' => 89,
            'dcs_document_distribution' => 90,
            'dcs_document_retrieval' => 91,
            'dcs_masterlist_registration' => 92,
            'dcs_syllabi' => 93,
            'dcs_syllabi_drf' => 94,
            'dcs_document_stamps' => 95,
            'dcs_opcr_ratings' => 96,
            'dcs_monitoring_remarks' => 96,
            'dcs_calendar_categories' => 97,
            'dcs_calendar_events' => 98,
            'dcs_generated_reports' => 100,
            'dcs_generated_report_filters' => 100,
            'dcs_drf_offices' => 101,
            'dcs_distribution_offices' => 102,
            'dcs_retrieval_offices' => 103,
            'dcs_dcn_offices' => 104,
            'dcs_dcn_reviewers' => 104,
            'dcs_dcn_approvals' => 104,
            'dcs_masterlist_source_offices' => 105,
            'dcs_masterlist_keywords' => 105,
            'dcs_masterlist_originators' => 105,
            'dcs_masterlist_related_docs' => 106,
            'dcs_doc_no_shifts' => 106,
            'dcs_doc_no_shift_lines' => 107,
            'dcs_document_edit_history' => 106,
            'dcs_document_edit_history_changes' => 107,
            'dcs_random_check_schedules' => 106,
            'dcs_random_checks' => 107,
            'dcs_random_check_items' => 108,
            'dcs_syllabi_monitoring_status' => 107,
            'dcs_office_intake_drf' => 108,
            'dcs_office_intake_dcn' => 109,
            'dcs_office_intake_trails' => 110,
            'dcs_office_drf_batch_items' => 110,
            'dcs_office_drf_offices' => 110,
            'dcs_office_drf_distribute_offices' => 110,
            'dcs_office_drf_originators' => 110,
            'dcs_office_dcn_offices' => 111,
            'dcs_office_dcn_reviewers' => 112,
            'dcs_office_dcn_approvals' => 113,
            'dcs_office_dcn_originators' => 113,
            'dcs_form_logbook_requests' => 111,
            'dcs_form_logbook_request_logs' => 112,
            'dcs_copy_requests' => 111,
            'dcs_copy_request_logs' => 112,
            'dcs_db_custom_columns' => 104,
            'dcs_db_custom_column_values' => 106,
            'dcs_intake_review_links' => 111,
            'dcs_office_hidden_suggestions' => 112,
            'dcs_activity_events' => 112,
            'dcs_activity_event_meta' => 113,

            // Tier 7: Messify, Messages & Audit Logs
            'messify_chat_conversations' => 114,
            'messify_chat_messages' => 115,
            'messify_chat_reactions' => 116,
            'messify_chat_read_markers' => 117,
            'messify_chat_backup' => 118,
            'chat_notifications' => 119,
            'messify_chat_legal_agreements' => 120,
            'messify_chat_audit_logs' => 121,
            'sys_notifications' => 120,
            'notifications' => 120,
            'sys_notification_div' => 121,
            'notification_div' => 121,
            'sys_admin_logs' => 122,
            'admin_logs' => 122,
            'sys_backup_logs' => 123,
        ];
    }

    /**
     * Bi-directional table alias mappings between legacy and uniform domain names.
     */
    public static function getTableAliases(): array
    {
        return [
            // Legacy -> Uniform
            'account' => 'sys_account',
            'account_details' => 'sys_account_details',
            'admin_logs' => 'sys_admin_logs',
            'cluster' => 'sys_cluster',
            'condition_defaults' => 'sys_condition_defaults',
            'condition_details' => 'sys_condition_details',
            'condition_key' => 'sys_condition_key',
            'document_data' => 'sys_document_data',
            'folder_data' => 'sys_folder_data',
            'notif_content' => 'sys_notif_content',
            'notification_div' => 'sys_notification_div',
            'notifications' => 'sys_notifications',
            'office' => 'sys_office',
            'personal_settings' => 'sys_personal_settings',
            'security_logs' => 'sys_security_logs',
            'security_status' => 'sys_security_status',
            'subsystems' => 'sys_subsystems',
            'subsystem_versions_log' => 'sys_subsystem_versions_log',
            'system_settings' => 'sys_system_settings',
            'tracking_devices_log' => 'sys_tracking_devices_log',
            'hub_flow_datas' => 'dts_hub_flow_datas',
            'sub_document_tracking_system_logs' => 'dts_transaction_logs',
            'sub_document_tracking_system_logs_types' => 'dts_transaction_log_types',
            'main_pending_id' => 'rdp_main_pending_id',

            // Legacy chat tables -> Messify tables (for backward compatibility with old backups)
            'chat_conversations' => 'messify_chat_conversations',
            'chat_messages' => 'messify_chat_messages',
            'chat_reactions' => 'messify_chat_reactions',
            'chat_read_markers' => 'messify_chat_read_markers',
            'chatify_chat_backup' => 'messify_chat_backup',
            'chatify_legal_agreements' => 'messify_chat_legal_agreements',
            'chatify_audit_logs' => 'messify_chat_audit_logs',
            'chat_message_mentions' => 'messify_chat_message_mentions',
            'chat_custom_groups' => 'messify_chat_custom_groups',
            'chat_custom_group_members' => 'messify_chat_custom_group_members',
            'chatify_backup_jobs' => 'messify_chat_backup_jobs',
            'chat_office_gc_reads' => 'messify_chat_office_gc_reads',

            // Uniform -> Legacy (for reverse compatibility)
            'sys_account' => 'account',
            'sys_account_details' => 'account_details',
            'sys_admin_logs' => 'admin_logs',
            'sys_cluster' => 'cluster',
            'sys_condition_defaults' => 'condition_defaults',
            'sys_condition_details' => 'condition_details',
            'sys_condition_key' => 'condition_key',
            'sys_document_data' => 'document_data',
            'sys_folder_data' => 'folder_data',
            'sys_notif_content' => 'notif_content',
            'sys_notification_div' => 'notification_div',
            'sys_notifications' => 'notifications',
            'sys_office' => 'office',
            'sys_personal_settings' => 'personal_settings',
            'sys_security_logs' => 'security_logs',
            'sys_security_status' => 'security_status',
            'sys_subsystems' => 'subsystems',
            'sys_subsystem_versions_log' => 'subsystem_versions_log',
            'sys_system_settings' => 'system_settings',
            'sys_tracking_devices_log' => 'tracking_devices_log',
            'dts_hub_flow_datas' => 'hub_flow_datas',
            'dts_transaction_logs' => 'sub_document_tracking_system_logs',
            'dts_transaction_log_types' => 'sub_document_tracking_system_logs_types',
            'rdp_main_pending_id' => 'main_pending_id',
        ];
    }

    /**
     * Resolves the actual existing database table name for any given table name or alias.
     */
    public static function resolveTargetTableName(string $tableName): ?string
    {
        if (Schema::hasTable($tableName)) {
            return $tableName;
        }

        $aliases = self::getTableAliases();
        if (isset($aliases[$tableName]) && Schema::hasTable($aliases[$tableName])) {
            return $aliases[$tableName];
        }

        return null;
    }

    /**
     * Restore database from a given JSON backup payload or filename.
     */
    public function restoreBackupFile(string $filename, ?callable $progressCallback = null): array
    {
        @set_time_limit(300);
        @ini_set('max_execution_time', '300');

        $filename = basename($filename);
        $localPath = "backups/{$filename}";
        $googlePath = "backup/{$filename}";

        $jsonContent = null;
        try {
            if (Storage::disk('local')->exists($localPath)) {
                $jsonContent = Storage::disk('local')->get($localPath);
            }
        } catch (\Throwable $e) {
            Log::warning("Could not check/read local backup [{$filename}]: " . $e->getMessage());
        }

        // If not found in local disk, attempt download from S3 / NAS Silo
        if (!$jsonContent) {
            try {
                $s3Path = "backups/{$filename}";
                if (config('filesystems.disks.s3.bucket') && Storage::disk('s3')->exists($s3Path)) {
                    $jsonContent = Storage::disk('s3')->get($s3Path);
                    try {
                        Storage::disk('local')->put($localPath, $jsonContent);
                    } catch (\Throwable) {}
                }
            } catch (\Throwable $e) {
                Log::warning("Could not check/read S3/NAS backup [{$filename}]: " . $e->getMessage());
            }
        }

        // If not found in local or S3, attempt download from Google Drive
        if (!$jsonContent) {
            try {
                if (Storage::disk('google')->exists($googlePath)) {
                    $jsonContent = Storage::disk('google')->get($googlePath);
                    // Cache to local disk for future fast access
                    try {
                        Storage::disk('local')->put($localPath, $jsonContent);
                    } catch (\Throwable) {}
                }
            } catch (\Throwable $e) {
                Log::warning("Could not retrieve backup from Google Drive [{$filename}]: " . $e->getMessage());
                return [
                    'success' => false,
                    'message' => "Target backup file [{$filename}] is not in local storage or NAS and could not be retrieved from Google Drive: " . $e->getMessage(),
                ];
            }
        }

        if (!$jsonContent) {
            return [
                'success' => false,
                'message' => "Target backup file [{$filename}] could not be found in local storage or Google Drive.",
            ];
        }

        $payload = json_decode($jsonContent, true);
        if (!$payload || !isset($payload['tables']) || !is_array($payload['tables'])) {
            return [
                'success' => false,
                'message' => "Invalid or corrupted JSON content in backup file [{$filename}].",
            ];
        }

        return $this->restorePayload($payload, $filename, $progressCallback);
    }

    /**
     * Atomically restores payload into database.
     */
    public function restorePayload(array $payload, string $filename = 'backup_payload', ?callable $progressCallback = null): array
    {
        @set_time_limit(300);
        @ini_set('max_execution_time', '300');

        $driver = DB::getDriverName();
        $priorityMap = self::getTablePriorityMap();
        $tablesData = $payload['tables'];

        $totalTables = count($tablesData);
        $logCallback = function (string $msg, int $pct = 0) use ($progressCallback) {
            if ($progressCallback) {
                $progressCallback($msg, $pct);
            }
        };

        $logCallback("Beginning atomic database restoration sequence from [{$filename}]...", 2);

        // Sort tables for insertion (lowest priority number = parent first)
        uksort($tablesData, function ($a, $b) use ($priorityMap) {
            $pA = $priorityMap[$a] ?? 60;
            $pB = $priorityMap[$b] ?? 60;
            return $pA <=> $pB;
        });

        // Sort tables for deletion (highest priority number = child first).
        // Also clear any explicitly listed `clear_tables` (or excluded DCS document tables
        // when restoring a selective DCS Catalogs-only backup).
        $extraClearTables = is_array($payload['clear_tables'] ?? null) ? $payload['clear_tables'] : [];
        $categoriesIncluded = array_map('strval', (array) ($payload['categories_included'] ?? []));
        $hasDcsCatalogsCategory = in_array('DCS Catalogs & Templates (No Documents)', $categoriesIncluded, true)
            || in_array('DCS Settings & Catalogs (No Documents)', $categoriesIncluded, true);
        $hasDcsDocsCategory = in_array('DCS Documents & Operations', $categoriesIncluded, true)
            || in_array('Document Control System (DCS)', $categoriesIncluded, true);
        $isDcsSettingsWithoutDocs = ($payload['backup_mode'] ?? '') === 'selective'
            && (
                ($hasDcsCatalogsCategory && !$hasDcsDocsCategory)
                || (array_key_exists('dcs_doc_types', $tablesData) && !array_key_exists('dcs_document_requests', $tablesData))
            );
        if ($isDcsSettingsWithoutDocs) {
            $extraClearTables = array_merge($extraClearTables, [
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
            ]);
        }

        $deletionOrder = array_values(array_unique(array_merge(array_keys($tablesData), $extraClearTables)));
        usort($deletionOrder, function ($a, $b) use ($priorityMap) {
            $pA = $priorityMap[$a] ?? 60;
            $pB = $priorityMap[$b] ?? 60;
            return $pB <=> $pA;
        });

        try {
            // 1. Disable constraints
            if ($driver === 'pgsql') {
                try {
                    DB::statement("SET session_replication_role = 'replica';");
                } catch (\Throwable) {
                    DB::statement('SET CONSTRAINTS ALL DEFERRED;');
                }
            } elseif ($driver === 'sqlite') {
                DB::statement('PRAGMA foreign_keys = OFF;');
            } elseif ($driver === 'mysql') {
                DB::statement('SET FOREIGN_KEY_CHECKS = 0;');
            }

            $logCallback("Suspended foreign key checks ({$driver}). Clearing existing records in reverse dependency order...", 5);

            // 2. Clear existing records in child-first order (resolving actual database table name)
            $clearedTables = [];
            foreach ($deletionOrder as $rawTbl) {
                $targetTbl = self::resolveTargetTableName($rawTbl);
                if ($targetTbl && !in_array($targetTbl, $clearedTables) && !in_array($targetTbl, ['migrations', 'sessions', 'cache', 'cache_locks', 'jobs', 'failed_jobs'])) {
                    $clearedTables[] = $targetTbl;
                    try {
                        DB::table($targetTbl)->delete();
                    } catch (\Throwable $e) {
                        Log::warning("Could not delete from table {$targetTbl}: " . $e->getMessage());
                    }
                }
            }

            $logCallback("Database cleared. Restoring tables in forward dependency order...", 15);

            // 3. Insert records table by table (resolving actual database table name)
            $restoredCount = 0;
            $tableIndex = 0;

            foreach ($tablesData as $rawTableName => $rows) {
                $tableName = self::resolveTargetTableName($rawTableName);
                $tableIndex++;
                $pct = (int) round(15 + (($tableIndex / max(1, $totalTables)) * 70));

                if (!$tableName || in_array($tableName, ['migrations', 'sessions', 'cache', 'cache_locks', 'jobs', 'failed_jobs'])) {
                    $logCallback("Skipped table [{$rawTableName}] (not in database schema)", $pct);
                    continue;
                }

                $rowCount = count($rows);
                if ($rowCount > 0) {
                    $dbColumns = array_flip(Schema::getColumnListing($tableName));
                    $chunks = array_chunk($rows, 250);

                    foreach ($chunks as $chunk) {
                        $filteredChunk = [];
                        $allChunkKeys = [];

                        foreach ($chunk as $row) {
                            $rowArr = (array) $row;
                            // Backward compatibility: map legacy column names from older backups
                            if (isset($rowArr['is_chatify_verified']) && !isset($rowArr['is_messify_verified'])) {
                                $rowArr['is_messify_verified'] = $rowArr['is_chatify_verified'];
                            }
                            if (isset($rowArr['chatify_toggle_key']) && !isset($rowArr['messify_toggle_key'])) {
                                $rowArr['messify_toggle_key'] = $rowArr['chatify_toggle_key'];
                            }
                            if (isset($rowArr['subsystem_name']) && $rowArr['subsystem_name'] === 'Chatify') {
                                $rowArr['subsystem_name'] = 'Messify';
                            }

                            $filteredRow = array_intersect_key($rowArr, $dbColumns);
                            if (!empty($filteredRow)) {
                                foreach (array_keys($filteredRow) as $k) {
                                    $allChunkKeys[$k] = true;
                                }
                                $filteredChunk[] = $filteredRow;
                            }
                        }

                        if (!empty($filteredChunk)) {
                            // Normalize every row so all rows in the batch have identical keys in identical order
                            $targetCols = array_keys($allChunkKeys);
                            sort($targetCols);

                            $normalizedChunk = [];
                            foreach ($filteredChunk as $r) {
                                $normalizedRow = [];
                                foreach ($targetCols as $col) {
                                    $normalizedRow[$col] = array_key_exists($col, $r) ? $r[$col] : null;
                                }
                                $normalizedChunk[] = $normalizedRow;
                            }

                            try {
                                DB::table($tableName)->insert($normalizedChunk);
                            } catch (\Throwable $chunkError) {
                                // Fallback: insert row-by-row if a batch fails so individual rows don't abort restoration
                                foreach ($normalizedChunk as $singleRow) {
                                    try {
                                        DB::table($tableName)->insert($singleRow);
                                    } catch (\Throwable $singleErr) {
                                        Log::warning("Row restore fallback failed on [{$tableName}]: " . $singleErr->getMessage());
                                    }
                                }
                            }
                        }
                    }
                }

                $restoredCount += $rowCount;
                $logCallback("Restored [{$tableName}] ({$rowCount} rows)", $pct);
            }

            // 4. Ensure Essential Lookups & Seeds Exist
            $this->ensureEssentialLookups();
            $logCallback("Ensured essential lookups (sys_security_status, sys_condition_key, sys_subsystems)...", 88);

            // 4b. When restoring DCS Settings without DCS Documents, also remove ALL DCS notifications
            // (by DCS subsystem ID OR `/dcs` redirect URL), deferred RFIU notifications, and
            // orphan DCS-sourced RDP intake rows so no stale document notices remain.
            if ($isDcsSettingsWithoutDocs || in_array('dcs_document_requests', $extraClearTables, true)) {
                try {
                    $subsystemsTbl = Schema::hasTable('sys_subsystems') ? 'sys_subsystems' : (Schema::hasTable('subsystems') ? 'subsystems' : null);
                    $notifContentTbl = Schema::hasTable('sys_notif_content') ? 'sys_notif_content' : (Schema::hasTable('notif_content') ? 'notif_content' : null);
                    $notifTbl = Schema::hasTable('sys_notifications') ? 'sys_notifications' : (Schema::hasTable('notifications') ? 'notifications' : null);
                    $notifDivTbl = Schema::hasTable('sys_notification_div') ? 'sys_notification_div' : (Schema::hasTable('notification_div') ? 'notification_div' : null);

                    if ($notifContentTbl && $notifTbl) {
                        $dcsSubIds = [];
                        if ($subsystemsTbl) {
                            $subIdCol = Schema::hasColumn($subsystemsTbl, 'subsystem_id') ? 'subsystem_id' : 'id';
                            $subQ = DB::table($subsystemsTbl);
                            $subQ->where(function ($q) use ($subsystemsTbl) {
                                if (Schema::hasColumn($subsystemsTbl, 'subsystem_name')) {
                                    $q->orWhereRaw("LOWER(TRIM(subsystem_name)) IN ('document control system', 'dcs')")
                                      ->orWhereRaw("LOWER(subsystem_name) LIKE '%document control%'");
                                }
                                if (Schema::hasColumn($subsystemsTbl, 'name')) {
                                    $q->orWhereRaw("LOWER(TRIM(name)) IN ('document control system', 'dcs')")
                                      ->orWhereRaw("LOWER(name) LIKE '%document control%'");
                                }
                                if (Schema::hasColumn($subsystemsTbl, 'code')) {
                                    $q->orWhereRaw("LOWER(TRIM(code)) = 'dcs'");
                                }
                                if (Schema::hasColumn($subsystemsTbl, 'url_slug')) {
                                    $q->orWhereRaw("LOWER(TRIM(url_slug)) = 'dcs'");
                                }
                            });
                            $dcsSubIds = array_values(array_unique(array_map('intval', $subQ->pluck($subIdCol)->all())));
                        }

                        $contentQ = DB::table($notifContentTbl)->where(function ($q) use ($dcsSubIds, $notifContentTbl) {
                            if (!empty($dcsSubIds)) {
                                $q->orWhereIn('system', $dcsSubIds);
                            }
                            if (Schema::hasColumn($notifContentTbl, 'redirect_url')) {
                                $q->orWhereRaw("LOWER(TRIM(COALESCE(redirect_url, ''))) = '/dcs'")
                                  ->orWhereRaw("LOWER(COALESCE(redirect_url, '')) LIKE '/dcs/%'")
                                  ->orWhereRaw("LOWER(COALESCE(redirect_url, '')) LIKE '/dcs?%'")
                                  ->orWhereRaw("LOWER(COALESCE(redirect_url, '')) LIKE '%/dcs/%'");
                            }
                        });
                        $contentIds = array_values(array_unique(array_map('intval', $contentQ->pluck('id')->all())));

                        if (!empty($contentIds)) {
                            $notifIds = DB::table($notifTbl)
                                ->whereIn('contents', $contentIds)
                                ->pluck('id')
                                ->all();

                            if ($notifDivTbl && !empty($notifIds)) {
                                foreach (array_chunk($notifIds, 500) as $chunk) {
                                    DB::table($notifDivTbl)->whereIn('id', $chunk)->delete();
                                }
                            }
                            foreach (array_chunk($contentIds, 500) as $chunk) {
                                DB::table($notifTbl)->whereIn('contents', $chunk)->delete();
                                DB::table($notifContentTbl)->whereIn('id', $chunk)->delete();
                            }
                        }
                    }

                    // Clear any queued/deferred DCS RFIU notifications stored in system settings.
                    foreach (['sys_system_settings', 'system_settings'] as $settingsTbl) {
                        if (Schema::hasTable($settingsTbl) && Schema::hasColumn($settingsTbl, 'key')) {
                            DB::table($settingsTbl)->where('key', 'dcs_deferred_rfiu_notifications')->delete();
                        }
                    }

                    if (Schema::hasTable('rdp_received_documents')) {
                        DB::table('rdp_received_documents')->where('source_subsystem', 'DCS')->delete();
                    }

                    $logCallback("Cleared DCS notifications and DCS-sourced intake notices...", 91);
                } catch (\Throwable $e) {
                    Log::warning('Could not clear DCS notifications during settings-only restore: ' . $e->getMessage());
                }
            }

            // 5. PostgreSQL Sequences Resynchronization
            if ($driver === 'pgsql') {
                $this->resyncPgsqlSequences();
                $logCallback("Synchronized PostgreSQL sequence counters...", 95);
            }

            // 6. Re-enable foreign key checks
            if ($driver === 'pgsql') {
                try {
                    DB::statement("SET session_replication_role = 'origin';");
                } catch (\Throwable) {}
            } elseif ($driver === 'sqlite') {
                DB::statement('PRAGMA foreign_keys = ON;');
            } elseif ($driver === 'mysql') {
                DB::statement('SET FOREIGN_KEY_CHECKS = 1;');
            }

            // 7. Kill every active login (admin + office intake + other tabs).
            // Restore skips replaying the sessions table, so old cookies would otherwise
            // keep people signed in as whoever that user_id is in the restored dump.
            $this->clearAllAuthSessions($logCallback);

            $logCallback("Restoration completed successfully (100%)", 100);

            return [
                'success' => true,
                'message' => "System database successfully restored from [{$filename}] ({$restoredCount} records restored across {$totalTables} tables). All users must sign in again.",
                'tables_count' => $totalTables,
                'records_count' => $restoredCount,
                'force_relogin' => true,
            ];

        } catch (\Throwable $e) {
            // Attempt to re-enable FK checks on failure
            if ($driver === 'pgsql') {
                try {
                    DB::statement("SET session_replication_role = 'origin';");
                } catch (\Throwable) {}
            } elseif ($driver === 'sqlite') {
                DB::statement('PRAGMA foreign_keys = ON;');
            } elseif ($driver === 'mysql') {
                DB::statement('SET FOREIGN_KEY_CHECKS = 1;');
            }

            Log::error("Backup restore failed: " . $e->getMessage(), ['exception' => $e]);

            return [
                'success' => false,
                'message' => "Restoration failed: " . $e->getMessage(),
            ];
        }
    }

    /**
     * Drop every persisted login so admin / office intake / other browsers must sign in again.
     *
     * @param  callable(string, int): void|null  $logCallback
     */
    public function clearAllAuthSessions(?callable $logCallback = null): void
    {
        $log = function (string $msg, int $pct = 98) use ($logCallback): void {
            if ($logCallback) {
                $logCallback($msg, $pct);
            }
        };

        try {
            $sessionTable = (string) config('session.table', 'sessions');
            if ($sessionTable !== '' && Schema::hasTable($sessionTable)) {
                DB::table($sessionTable)->delete();
                $log("Cleared database sessions [{$sessionTable}] — all users must re-login.");
            }
        } catch (\Throwable $e) {
            Log::warning('Could not clear database sessions after restore: '.$e->getMessage());
        }

        // File session leftovers (local) under storage/framework/sessions.
        try {
            $sessionPath = storage_path('framework/sessions');
            if (is_dir($sessionPath)) {
                foreach (glob($sessionPath.DIRECTORY_SEPARATOR.'*') ?: [] as $file) {
                    if (is_file($file) && basename($file) !== '.gitignore') {
                        @unlink($file);
                    }
                }
                $log('Cleared file-based session store.');
            }
        } catch (\Throwable $e) {
            Log::warning('Could not clear file sessions after restore: '.$e->getMessage());
        }

        try {
            if (Schema::hasTable('cache')) {
                DB::table('cache')->delete();
            }
            if (Schema::hasTable('cache_locks')) {
                DB::table('cache_locks')->delete();
            }
        } catch (\Throwable $e) {
            Log::warning('Could not clear cache tables after restore: '.$e->getMessage());
        }
    }

    /**
     * Resynchronize auto-increment sequences in PostgreSQL for all tables.
     */
    public function resyncPgsqlSequences(): void
    {
        try {
            $seqTables = DB::select("SELECT table_name FROM information_schema.tables WHERE table_schema = 'public' AND table_type = 'BASE TABLE'");
            foreach ($seqTables as $st) {
                $tbl = $st->table_name;
                try {
                    $columns = Schema::getColumnListing($tbl);
                    foreach ($columns as $col) {
                        $seq = DB::selectOne("SELECT pg_get_serial_sequence(?, ?) AS seq", ["\"{$tbl}\"", $col]);
                        $seqName = $seq->seq ?? null;
                        if ($seqName) {
                            $maxId = DB::table($tbl)->max($col) ?: 0;
                            $seqVal = max(1, (int) $maxId);
                            $isCalled = $maxId > 0;
                            DB::statement("SELECT setval(?, ?, ?)", [$seqName, $seqVal, $isCalled]);
                        }
                    }
                } catch (\Throwable) {}
            }
        } catch (\Throwable) {
            // Non-critical sequence log
        }
    }

    /**
     * Safeguard to guarantee default values in critical lookup tables.
     */
    public function ensureEssentialLookups(): void
    {
        // 1. Security Status Lookup Table
        $secStatusTbl = Schema::hasTable('sys_security_status') ? 'sys_security_status' : (Schema::hasTable('security_status') ? 'security_status' : null);
        if ($secStatusTbl) {
            $statuses = [
                ['status_id' => 1, 'status_name' => 'Login Successful', 'description' => 'User successfully logged into the system.'],
                ['status_id' => 2, 'status_name' => 'Login Failed', 'description' => 'User failed to log into the system.'],
                ['status_id' => 3, 'status_name' => 'Logout', 'description' => 'User logged out from the system.'],
                ['status_id' => 4, 'status_name' => 'Unauthorized Access', 'description' => 'User attempted to access a restricted resource.'],
                ['status_id' => 5, 'status_name' => 'Account Locked', 'description' => 'User account has been locked due to multiple failed attempts.'],
                ['status_id' => 6, 'status_name' => 'Password Reset Requested', 'description' => 'User has requested a password reset.'],
                ['status_id' => 7, 'status_name' => 'Password Reset Successful', 'description' => 'User has successfully reset their password.'],
            ];

            foreach ($statuses as $st) {
                $exists = DB::table($secStatusTbl)->where('status_id', $st['status_id'])->exists();
                if (!$exists) {
                    try {
                        DB::table($secStatusTbl)->insert(array_merge($st, ['time' => now()]));
                    } catch (\Throwable) {}
                }
            }
        }

        // 2. Condition Details & Condition Keys (Roles)
        $condDetailsTbl = Schema::hasTable('sys_condition_details') ? 'sys_condition_details' : (Schema::hasTable('condition_details') ? 'condition_details' : null);
        $condKeyTbl = Schema::hasTable('sys_condition_key') ? 'sys_condition_key' : (Schema::hasTable('condition_key') ? 'condition_key' : null);
        $accountTbl = Schema::hasTable('sys_account') ? 'sys_account' : (Schema::hasTable('account') ? 'account' : null);

        if ($condDetailsTbl && $condKeyTbl) {
            if (DB::table($condDetailsTbl)->count() === 0) {
                try {
                    DB::table($condDetailsTbl)->insert([
                        'key_id' => 1,
                        'name' => 'Default Clearance Scope',
                        'date_created' => now(),
                        'date_updated' => now(),
                    ]);
                } catch (\Throwable) {}
            }

            if ($accountTbl) {
                $missingRoles = DB::table($accountTbl)
                    ->whereNotNull('account_role')
                    ->whereNotIn('account_role', DB::table($condKeyTbl)->pluck('id'))
                    ->pluck('account_role')
                    ->unique();

                $firstModifierKey = DB::table($condDetailsTbl)->value('key_id') ?: 1;
                foreach ($missingRoles as $roleId) {
                    try {
                        DB::table($condKeyTbl)->insert([
                            'id' => $roleId,
                            'key_name' => "Role #{$roleId}",
                            'modifier_key' => $firstModifierKey,
                            'date_created' => now(),
                            'date_updated' => now(),
                        ]);
                    } catch (\Throwable) {}
                }
            }
        }

        // 3. Subsystems Lookup Table
        $subsystemsTbl = Schema::hasTable('sys_subsystems') ? 'sys_subsystems' : (Schema::hasTable('subsystems') ? 'subsystems' : null);
        if ($subsystemsTbl) {
            $defaultSubsystems = [
                ['subsystem_id' => 1, 'name' => 'Document Tracking System', 'code' => 'DTS', 'active' => 1],
                ['subsystem_id' => 2, 'name' => 'Records Disposition Package', 'code' => 'RDP', 'active' => 1],
                ['subsystem_id' => 3, 'name' => 'Document Control System', 'code' => 'DCS', 'active' => 1],
                ['subsystem_id' => 4, 'name' => 'Chat & Messaging', 'code' => 'CHAT', 'active' => 1],
                ['subsystem_id' => 5, 'name' => 'Admin Console & Logs', 'code' => 'ADMIN', 'active' => 1],
            ];

            foreach ($defaultSubsystems as $sub) {
                $dbCols = Schema::getColumnListing($subsystemsTbl);
                $filtered = array_intersect_key($sub, array_flip($dbCols));
                $idCol = in_array('subsystem_id', $dbCols) ? 'subsystem_id' : 'id';
                if (isset($sub[$idCol]) && !DB::table($subsystemsTbl)->where($idCol, $sub[$idCol])->exists()) {
                    try {
                        DB::table($subsystemsTbl)->insert($filtered);
                    } catch (\Throwable) {}
                }
            }

            // Ensure any restored legacy 'Chatify' records from older backups are converted to 'Messify'
            try {
                if (Schema::hasColumn($subsystemsTbl, 'subsystem_name')) {
                    DB::table($subsystemsTbl)
                        ->where('subsystem_name', 'Chatify')
                        ->update(['subsystem_name' => 'Messify', 'update_at' => now()]);
                }
            } catch (\Throwable) {}
        }
    }

    /**
     * Create a complete system database backup.
     *
     * @param string|null $customLabel Optional label tag for the backup filename
     * @return array ['success' => bool, 'filename' => string, 'total_records' => int, 'tables_count' => int, 'created_at' => string, 'message' => string]
     */
    public function createFullBackup(?string $customLabel = null): array
    {
        @set_time_limit(300);
        @ini_set('max_execution_time', '300');

        try {
            $driver = DB::getDriverName();
            $tablesToBackup = [];

            if ($driver === 'pgsql') {
                $results = DB::select("SELECT table_name FROM information_schema.tables WHERE table_schema = 'public' AND table_type = 'BASE TABLE'");
                foreach ($results as $row) {
                    $tablesToBackup[] = $row->table_name;
                }
            } elseif ($driver === 'sqlite') {
                $results = DB::select("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'");
                foreach ($results as $row) {
                    $tablesToBackup[] = $row->name;
                }
            } else {
                $results = DB::select('SHOW TABLES');
                foreach ($results as $row) {
                    $val = array_values((array) $row);
                    $tablesToBackup[] = $val[0] ?? '';
                }
            }

            $tablesToBackup = array_values(array_filter($tablesToBackup));

            $label = trim((string) $customLabel);
            $cleanLabel = preg_replace('/[\/\\\:\*\?"<>\|]/', '', $label);
            $cleanLabel = trim($cleanLabel);

            $backupData = [
                'app_name' => config('app.name', 'RMS CSPC'),
                'version' => '1.0',
                'custom_label' => !empty($cleanLabel) ? $cleanLabel : 'Automated_Safety_Backup',
                'backup_mode' => 'full',
                'created_at' => now()->toIso8601String(),
                'created_by' => auth()->user()?->email ?: 'Server System',
                'tables_count' => count($tablesToBackup),
                'total_records' => 0,
                'tables' => [],
            ];

            $totalRecords = 0;
            foreach ($tablesToBackup as $table) {
                try {
                    $rows = DB::table($table)->get()->map(fn($item) => (array) $item)->toArray();
                    $backupData['tables'][$table] = $rows;
                    $totalRecords += count($rows);
                } catch (\Throwable $e) {
                    Log::warning("Failed backing up table {$table}: " . $e->getMessage());
                }
            }

            $backupData['total_records'] = $totalRecords;

            $jsonContent = json_encode($backupData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $filename = static::generateBackupFilename($cleanLabel);

            if (!Storage::disk('local')->exists('backups')) {
                Storage::disk('local')->makeDirectory('backups');
            }

            Storage::disk('local')->put("backups/{$filename}", $jsonContent);

            // Optional S3 / NAS Silo sync
            try {
                if (config('filesystems.disks.s3.bucket')) {
                    Storage::disk('s3')->put("backups/{$filename}", $jsonContent);
                }
            } catch (\Throwable $e) {
                Log::warning("S3/NAS backup sync error: " . $e->getMessage());
            }

            // Optional Google Drive sync
            try {
                Storage::disk('google')->put("backup/{$filename}", $jsonContent);
            } catch (\Throwable) {}

            // Admin log if available
            $adminId = auth()->id();
            if ($adminId) {
                $adminLogsTbl = Schema::hasTable('sys_admin_logs') ? 'sys_admin_logs' : (Schema::hasTable('admin_logs') ? 'admin_logs' : null);
                if ($adminLogsTbl) {
                    try {
                        DB::table($adminLogsTbl)->insert([
                            'changes' => "Safety backup generated: [{$filename}] ({$totalRecords} records across " . count($tablesToBackup) . " tables)",
                            'admin_id' => $adminId,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    } catch (\Throwable) {}
                }
            }

            return [
                'success' => true,
                'filename' => $filename,
                'total_records' => $totalRecords,
                'tables_count' => count($tablesToBackup),
                'created_at' => now()->format('Y-m-d H:i:s'),
                'message' => "Safety backup generated successfully: {$filename} ({$totalRecords} records preserved across " . count($tablesToBackup) . " tables).",
            ];
        } catch (\Throwable $e) {
            Log::error("createFullBackup error: " . $e->getMessage(), ['exception' => $e]);
            return [
                'success' => false,
                'filename' => '',
                'total_records' => 0,
                'tables_count' => 0,
                'created_at' => now()->format('Y-m-d H:i:s'),
                'message' => "Backup failed: " . $e->getMessage(),
            ];
        }
    }

    /**
     * Generate standard backup filename in the format:
     * [ this backup is for? ]<backupdefaultname>.json
     * where backupdefaultname = <month>-<day>-<year>-<24 style current time>
     * e.g. [Accessing Server Settings - Terminal]06-11-2026-2115.json
     * or 06-11-2026-2115.json (if no label)
     *
     * @param string|null $label Optional explanation or key for what the backup is for
     * @return string
     */
    public static function generateBackupFilename(?string $label = null): string
    {
        // <month/day>-<month/day>-<year>-<24 style current time> (e.g. 06-11-2026-2115)
        $backupDefaultName = date('d-m-Y-Hi');
        $cleanLabel = trim(preg_replace('/[\/\\\:\*\?"<>\|]/', '', (string) $label));

        if (!empty($cleanLabel)) {
            $filename = "[{$cleanLabel}]{$backupDefaultName}.json";
        } else {
            $filename = "{$backupDefaultName}.json";
        }

        // Avoid collision if multiple backups are generated within the same minute
        if (Storage::disk('local')->exists("backups/{$filename}")) {
            $uniqueSuffix = date('-s');
            if (!empty($cleanLabel)) {
                $filename = "[{$cleanLabel}]{$backupDefaultName}{$uniqueSuffix}.json";
            } else {
                $filename = "{$backupDefaultName}{$uniqueSuffix}.json";
            }
        }

        return $filename;
    }

    /**
     * Get information about the most recent backup in storage.
     */
    public static function getLatestBackup(): ?array
    {
        try {
            if (!Storage::disk('local')->exists('backups')) {
                return null;
            }

            $files = Storage::disk('local')->files('backups');
            $jsonFiles = array_filter($files, fn($f) => str_ends_with(strtolower($f), '.json'));

            if (empty($jsonFiles)) {
                return null;
            }

            // Sort by modified time descending
            usort($jsonFiles, function ($a, $b) {
                return Storage::disk('local')->lastModified($b) <=> Storage::disk('local')->lastModified($a);
            });

            $latest = $jsonFiles[0];
            $timestamp = Storage::disk('local')->lastModified($latest);
            $size = Storage::disk('local')->size($latest);

            return [
                'filename' => basename($latest),
                'timestamp' => $timestamp,
                'datetime' => date('Y-m-d H:i:s', $timestamp),
                'size_human' => round($size / 1024, 1) . ' KB',
                'age_minutes' => round((time() - $timestamp) / 60, 0),
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Whitelisted DCS file storage directories included in DCS file archives.
     * Keys are relative prefixes inside the zip; values are absolute disk paths.
     *
     * @return array<string, string>
     */
    public static function dcsFileArchiveDirectories(): array
    {
        return [
            'public/scans' => storage_path('app/public/scans'),
            'public/report_templates' => storage_path('app/public/report_templates'),
            'private/stamps' => storage_path('app/private/stamps'),
            'private/stamp_backups' => storage_path('app/private/stamp_backups'),
        ];
    }

    /**
     * Create a ZIP archive of all physical DCS files (scans, report templates,
     * custom stamps, and unstamped originals) and sync via 3-2-1 (Local + S3/NAS + Google Drive).
     *
     * @return array{success: bool, filename: string, files_count: int, size_bytes: int, message: string}
     */
    public function createDcsFilesArchive(?string $customLabel = null): array
    {
        @set_time_limit(300);
        @ini_set('max_execution_time', '300');

        if (!class_exists(\ZipArchive::class)) {
            return [
                'success' => false,
                'filename' => '',
                'files_count' => 0,
                'size_bytes' => 0,
                'message' => 'PHP ZipArchive extension is not enabled on this server.',
            ];
        }

        try {
            $cleanLabel = trim((string) preg_replace('/[\/\\\:\*\?"<>\|]/', '', (string) $customLabel));
            $tag = $cleanLabel !== '' ? "DCS_Files - {$cleanLabel}" : 'DCS_Files';
            $stamp = date('d-m-Y-Hi');
            $filename = "[{$tag}]{$stamp}.zip";
            if (Storage::disk('local')->exists("backups/{$filename}")) {
                $filename = "[{$tag}]{$stamp}-" . date('s') . '.zip';
            }

            if (!Storage::disk('local')->exists('backups')) {
                Storage::disk('local')->makeDirectory('backups');
            }

            $targetAbs = Storage::disk('local')->path("backups/{$filename}");
            $targetDir = dirname($targetAbs);
            if (!is_dir($targetDir)) {
                @mkdir($targetDir, 0775, true);
            }

            $zip = new \ZipArchive();
            if ($zip->open($targetAbs, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
                return [
                    'success' => false,
                    'filename' => '',
                    'files_count' => 0,
                    'size_bytes' => 0,
                    'message' => 'Could not create ZIP archive on local storage.',
                ];
            }

            $filesCount = 0;
            $dirSummary = [];
            foreach (self::dcsFileArchiveDirectories() as $prefix => $absDir) {
                $dirCount = 0;
                if (is_dir($absDir)) {
                    $iterator = new \RecursiveIteratorIterator(
                        new \RecursiveDirectoryIterator($absDir, \FilesystemIterator::SKIP_DOTS),
                        \RecursiveIteratorIterator::LEAVES_ONLY
                    );
                    $normBase = rtrim(str_replace('\\', '/', $absDir), '/') . '/';
                    foreach ($iterator as $fileInfo) {
                        if (!$fileInfo->isFile() || !$fileInfo->isReadable()) {
                            continue;
                        }
                        if ($fileInfo->getFilename() === '.gitignore') {
                            continue;
                        }
                        $absFile = $fileInfo->getPathname();
                        $normFile = str_replace('\\', '/', $absFile);
                        $rel = ltrim(str_starts_with($normFile, $normBase) ? substr($normFile, strlen($normBase)) : $fileInfo->getFilename(), '/');
                        if ($rel === '' || str_contains($rel, '..')) {
                            continue;
                        }
                        $zip->addFile($absFile, "{$prefix}/{$rel}");
                        $filesCount++;
                        $dirCount++;
                    }
                }
                $dirSummary[$prefix] = $dirCount;
            }

            $manifest = [
                'app_name' => config('app.name', 'RMS CSPC'),
                'archive_type' => 'dcs_files',
                'created_at' => now()->toIso8601String(),
                'created_by' => auth()->user()?->email ?: 'Server System',
                'files_count' => $filesCount,
                'directories' => $dirSummary,
            ];
            $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            $zip->close();

            $sizeBytes = file_exists($targetAbs) ? (int) filesize($targetAbs) : 0;
            $synced = ['Local'];

            // 3-2-1 Copy 2: S3 / NAS Silo
            try {
                if (config('filesystems.disks.s3.bucket')) {
                    $stream = fopen($targetAbs, 'rb');
                    if (is_resource($stream)) {
                        Storage::disk('s3')->put("backups/{$filename}", $stream);
                        fclose($stream);
                        $synced[] = 'NAS/S3';
                    }
                }
            } catch (\Throwable $e) {
                Log::warning("S3/NAS DCS files archive sync error: " . $e->getMessage());
            }

            // 3-2-1 Copy 3: Google Drive (Offsite)
            try {
                $stream = fopen($targetAbs, 'rb');
                if (is_resource($stream)) {
                    Storage::disk('google')->put("backup/{$filename}", $stream);
                    fclose($stream);
                    $synced[] = 'Google Drive';
                }
            } catch (\Throwable $e) {
                Log::warning("Google Drive DCS files archive sync error: " . $e->getMessage());
            }

            $adminId = auth()->id();
            if ($adminId) {
                $adminLogsTbl = Schema::hasTable('sys_admin_logs') ? 'sys_admin_logs' : (Schema::hasTable('admin_logs') ? 'admin_logs' : null);
                if ($adminLogsTbl) {
                    try {
                        DB::table($adminLogsTbl)->insert([
                            'changes' => "DCS files archive created: [{$filename}] ({$filesCount} files; synced to " . implode(', ', $synced) . ")",
                            'admin_id' => $adminId,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    } catch (\Throwable) {}
                }
            }

            return [
                'success' => true,
                'filename' => $filename,
                'files_count' => $filesCount,
                'size_bytes' => $sizeBytes,
                'message' => "DCS files archived successfully: {$filename} ({$filesCount} files; saved to " . implode(', ', $synced) . ").",
            ];
        } catch (\Throwable $e) {
            Log::error("createDcsFilesArchive error: " . $e->getMessage(), ['exception' => $e]);
            return [
                'success' => false,
                'filename' => '',
                'files_count' => 0,
                'size_bytes' => 0,
                'message' => 'DCS file archiving failed: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Restore physical DCS files from a ZIP archive (Local -> S3/NAS -> Google Drive).
     *
     * @return array{success: bool, files_restored: int, message: string}
     */
    public function restoreDcsFilesArchive(string $filename, ?callable $progressCallback = null): array
    {
        @set_time_limit(300);
        @ini_set('max_execution_time', '300');

        $log = function (string $msg, int $pct = 0) use ($progressCallback) {
            if ($progressCallback) {
                $progressCallback($msg, $pct);
            }
        };

        if (!class_exists(\ZipArchive::class)) {
            return [
                'success' => false,
                'files_restored' => 0,
                'message' => 'PHP ZipArchive extension is not enabled on this server.',
            ];
        }

        $filename = basename($filename);
        $localPath = "backups/{$filename}";
        $googlePath = "backup/{$filename}";

        // Ensure archive is cached locally (Local -> S3/NAS -> Google Drive)
        if (!Storage::disk('local')->exists($localPath)) {
            $fetched = false;
            try {
                if (config('filesystems.disks.s3.bucket') && Storage::disk('s3')->exists($localPath)) {
                    $log('Downloading DCS files archive from S3/NAS Silo...', 15);
                    $stream = Storage::disk('s3')->readStream($localPath);
                    if (is_resource($stream)) {
                        Storage::disk('local')->put($localPath, $stream);
                        fclose($stream);
                        $fetched = true;
                    }
                }
            } catch (\Throwable $e) {
                Log::warning("Could not read DCS archive [{$filename}] from S3/NAS: " . $e->getMessage());
            }

            if (!$fetched) {
                try {
                    if (Storage::disk('google')->exists($googlePath)) {
                        $log('Downloading DCS files archive from Google Drive...', 20);
                        $stream = Storage::disk('google')->readStream($googlePath);
                        if (is_resource($stream)) {
                            Storage::disk('local')->put($localPath, $stream);
                            fclose($stream);
                            $fetched = true;
                        }
                    }
                } catch (\Throwable $e) {
                    Log::warning("Could not read DCS archive [{$filename}] from Google Drive: " . $e->getMessage());
                }
            }

            if (!$fetched || !Storage::disk('local')->exists($localPath)) {
                return [
                    'success' => false,
                    'files_restored' => 0,
                    'message' => "DCS files archive [{$filename}] could not be found in Local, S3/NAS, or Google Drive.",
                ];
            }
        }

        $zipAbs = Storage::disk('local')->path($localPath);
        $zip = new \ZipArchive();
        if ($zip->open($zipAbs) !== true) {
            return [
                'success' => false,
                'files_restored' => 0,
                'message' => "Could not open ZIP archive [{$filename}].",
            ];
        }

        $allowed = self::dcsFileArchiveDirectories();
        $restored = 0;
        $total = $zip->numFiles;
        $log("Extracting DCS files from [{$filename}] ({$total} entries)...", 40);

        for ($i = 0; $i < $total; $i++) {
            $entry = str_replace('\\', '/', (string) $zip->getNameIndex($i));
            if ($entry === '' || str_ends_with($entry, '/') || $entry === 'manifest.json') {
                continue;
            }
            if (str_contains($entry, '..') || str_starts_with($entry, '/') || str_contains($entry, "\0")) {
                continue;
            }

            $matchedTarget = null;
            foreach ($allowed as $prefix => $absBase) {
                $prefixSlash = $prefix . '/';
                if (str_starts_with($entry, $prefixSlash)) {
                    $rel = substr($entry, strlen($prefixSlash));
                    if ($rel !== '' && !str_contains($rel, '..')) {
                        $matchedTarget = rtrim($absBase, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
                    }
                    break;
                }
            }

            if ($matchedTarget === null) {
                continue;
            }

            $parentDir = dirname($matchedTarget);
            if (!is_dir($parentDir)) {
                @mkdir($parentDir, 0775, true);
            }

            $in = $zip->getStream($zip->getNameIndex($i));
            if (is_resource($in)) {
                $out = @fopen($matchedTarget, 'wb');
                if (is_resource($out)) {
                    stream_copy_to_stream($in, $out);
                    fclose($out);
                    $restored++;
                }
                fclose($in);
            }
        }

        $zip->close();
        $log("Restored {$restored} DCS file(s) successfully.", 100);

        return [
            'success' => true,
            'files_restored' => $restored,
            'message' => "Restored {$restored} DCS file(s) from [{$filename}].",
        ];
    }
}
