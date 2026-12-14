<?php

namespace App\Services;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Shared RDP intake insert used by POST /rdp/api/intake.
 * DCS documents are unique per distributed office. DTS stays unique per document code.
 */
class RdpIntakeService
{
    /**
     * Handles POST /rdp/api/intake and legacy /rdp/intake/send without closure lookups.
     */
    public static function handleIntakeRequest(Request $request): \Illuminate\Http\JsonResponse
    {
        $perms = auth()->user()?->permissions;
        $allowed = $perms && (
            $perms->is_sadm
            || $perms->can_access_rdp
            || $perms->can_access_dts
            || $perms->can_access_dcs
        );
        abort_unless($allowed, 403, 'Insufficient subsystem clearance for RDP API.');

        $validated = $request->validate([
            'source_subsystem'    => 'required|string|in:DTS,DCS,OTHER',
            'document_code'       => 'required|string|max:100',
            'document_title'      => 'required|string|max:255',
            'description'         => 'nullable|string',
            'origin_office'       => 'nullable|string|max:100',
            'target_office'       => 'nullable|string|max:100',
            'date_received'       => 'nullable|date',
            'file_path'           => 'nullable|string',
            'file_name'           => 'nullable|string',
            'document_id_handler' => 'nullable|string',
            'metadata'            => 'nullable|array',
        ]);

        // Only fully-completed DTS transactions may be imported into RDP.
        if ($validated['source_subsystem'] === 'DTS'
            && ! DtsRdpIntakeService::isCompletedDts($validated['document_code'])) {
            return response()->json([
                'success' => false,
                'error'   => "Only completed DTS transactions can be imported to RDP. Transaction '{$validated['document_code']}' has not been completed yet.",
            ], 422);
        }

        return response()->json(self::accept($validated));
    }

    /**
     * Stable intake code for a DCS registration.
     * Empty masterlist numbers use DCS-REQ-{id} so offices can still appraise.
     */
    public static function documentCodeForRequest(int $requestId, ?string $docNo = null): string
    {
        $docNo = trim((string) $docNo);
        if ($docNo !== '') {
            return $docNo;
        }

        return 'DCS-REQ-'.max(0, $requestId);
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    public static function accept(array $validated): array
    {
        $source = (string) $validated['source_subsystem'];
        $code = trim((string) $validated['document_code']);
        $validated['document_title'] = mb_substr(trim((string) $validated['document_title']), 0, 255);
        $target = trim((string) ($validated['target_office'] ?? ''));
        if ($source === 'DCS' && $target !== '') {
            $target = strtoupper($target);
        }

        $requestId = $source === 'DCS'
            ? (int) (is_array($validated['metadata'] ?? null)
                ? ($validated['metadata']['dcs_request_id'] ?? 0)
                : 0)
            : 0;

        $existing = null;
        if ($source === 'DCS' && $requestId > 0 && $target !== '') {
            // Match strictly by request_id first so revised versions of a previously appraised
            // document number always get their own appraisal row instead of reusing the old revision.
            $existing = self::findExistingByRequest($requestId, $target);
            if (! $existing) {
                $byCode = self::findExisting($source, $code, $target);
                if ($byCode) {
                    $meta = json_decode((string) ($byCode->metadata ?? ''), true);
                    $existingReqId = is_array($meta) ? (int) ($meta['dcs_request_id'] ?? 0) : 0;
                    if ($existingReqId === 0 || $existingReqId === $requestId) {
                        $existing = $byCode;
                    }
                }
            }
        } else {
            $existing = self::findExisting($source, $code, $target);
        }

        $landingUrl = $source === 'DCS'
            ? route('rdp.received-documents.dcs')
            : route('rdp.received-documents.dts');

        $description = $validated['description'] ?? null;
        $metadata = $validated['metadata'] ?? null;

        if ($existing) {
            if (($existing->status ?? '') === 'pending' && $source === 'DCS' && $target !== '') {
                DB::table('rdp_received_documents')->where('id', $existing->id)->update([
                    'document_code' => $code !== '' ? $code : $existing->document_code,
                    'document_title' => $validated['document_title'],
                    'description' => $description,
                    'origin_office' => $validated['origin_office'] ?? $existing->origin_office,
                    'date_received' => $validated['date_received'] ?? $existing->date_received,
                    'file_path' => $validated['file_path'] ?? $existing->file_path,
                    'file_name' => $validated['file_name'] ?? $existing->file_name,
                    'document_id_handler' => $validated['document_id_handler'] ?? $existing->document_id_handler,
                    'metadata' => $metadata !== null ? json_encode($metadata) : $existing->metadata,
                    'updated_at' => now(),
                ]);
                $existing = DB::table('rdp_received_documents')->where('id', $existing->id)->first();
            }

            return [
                'success' => true,
                'already_sent' => true,
                'message' => "Document '{$code}' is already in RDP intake"
                    .($target !== '' ? " for {$target}" : '')
                    .'.',
                'id' => $existing->id,
                'status' => $existing->status,
                'target_office' => $existing->target_office,
                'landing_url' => $landingUrl,
                'appraise_url' => self::appraiseUrl($existing),
            ];
        }

        $id = DB::table('rdp_received_documents')->insertGetId([
            'source_subsystem' => $source,
            'document_code' => $code,
            'document_title' => $validated['document_title'],
            'description' => $description,
            'origin_office' => $validated['origin_office'] ?? null,
            'target_office' => $target !== '' ? $target : null,
            'date_received' => $validated['date_received'] ?? now()->toDateString(),
            'file_path' => $validated['file_path'] ?? null,
            'file_name' => $validated['file_name'] ?? null,
            'document_id_handler' => $validated['document_id_handler'] ?? null,
            'status' => 'pending',
            'sent_by_user' => auth()->id(),
            'metadata' => $metadata !== null ? json_encode($metadata) : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $row = DB::table('rdp_received_documents')->where('id', $id)->first();

        return [
            'success' => true,
            'already_sent' => false,
            'message' => "Document '{$code}' successfully sent to RDP!",
            'id' => $id,
            'status' => 'pending',
            'target_office' => $row->target_office ?? null,
            'landing_url' => $landingUrl,
            'appraise_url' => self::appraiseUrl($row),
        ];
    }

    public static function findExisting(string $source, string $code, string $target = ''): ?object
    {
        $query = DB::table('rdp_received_documents')
            ->where('source_subsystem', $source)
            ->where('document_code', $code);

        if ($source === 'DCS' && $target !== '') {
            $query->whereRaw('LOWER(target_office) = ?', [strtolower($target)]);
        }

        return $query->first();
    }

    public static function findExistingByRequest(int $requestId, string $targetOffice): ?object
    {
        if ($requestId < 1 || trim($targetOffice) === '' || ! DB::getSchemaBuilder()->hasTable('rdp_received_documents')) {
            return null;
        }
        if (! DB::getSchemaBuilder()->hasColumn('rdp_received_documents', 'metadata')) {
            return null;
        }

        try {
            return DB::table('rdp_received_documents')
                ->where('source_subsystem', 'DCS')
                ->whereRaw('LOWER(target_office) = ?', [strtolower(trim($targetOffice))])
                ->whereRaw("COALESCE(metadata->>'dcs_request_id', '') = ?", [(string) $requestId])
                ->orderByDesc('id')
                ->first();
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function appraiseUrl(object $row): string
    {
        return route('rdp.add-records.inventory-and-appraisal', [
            'prefill_intake_id' => $row->id,
            'prefill_source' => $row->source_subsystem,
            'prefill_code' => $row->document_code,
            'prefill_title' => $row->document_title,
            'prefill_desc' => $row->description,
            'prefill_date' => $row->date_received,
            'prefill_doc_id' => $row->document_id_handler,
        ]);
    }

    /**
     * Pending DCS appraisal links for one office, keyed by document code and DCS-REQ-{id}.
     *
     * @param  list<string>  $documentCodes
     * @return array<string, string>
     */
    public static function pendingUrlsForOffice(?string $officeCode, array $documentCodes): array
    {
        $officeCode = strtoupper(trim((string) $officeCode));
        $codes = array_values(array_filter(array_map(
            fn ($code) => trim((string) $code),
            $documentCodes
        ), fn ($code) => $code !== ''));

        if ($officeCode === '' || ! DB::getSchemaBuilder()->hasTable('rdp_received_documents')) {
            return [];
        }

        $query = DB::table('rdp_received_documents')
            ->where('source_subsystem', 'DCS')
            ->where('status', 'pending')
            ->whereRaw('LOWER(target_office) = ?', [strtolower($officeCode)])
            ->orderByDesc('id');

        if ($codes !== []) {
            $query->where(function ($q) use ($codes) {
                $q->whereIn('document_code', $codes);
                foreach ($codes as $code) {
                    if (preg_match('/^DCS-REQ-(\d+)$/i', $code, $m)) {
                        $q->orWhereRaw("COALESCE(metadata->>'dcs_request_id', '') = ?", [$m[1]]);
                    }
                }
            });
        }

        $urls = [];
        foreach ($query->get() as $row) {
            $code = (string) $row->document_code;
            if (! isset($urls[$code])) {
                $urls[$code] = self::appraiseUrl($row);
            }
            $meta = is_string($row->metadata ?? null)
                ? (json_decode($row->metadata, true) ?: [])
                : (array) ($row->metadata ?? []);
            $reqId = (int) ($meta['dcs_request_id'] ?? 0);
            if ($reqId > 0) {
                $reqKey = self::documentCodeForRequest($reqId, '');
                if (! isset($urls[$reqKey])) {
                    $urls[$reqKey] = self::appraiseUrl($row);
                }
            }
        }

        return $urls;
    }

    /**
     * Appraisal links for received DCS copies. Creates a pending intake when RDP
     * was turned on after the office already marked the document received.
     *
     * @param  list<array{doc_no?: string, request_id?: int, doc_title?: string}>  $rows
     * @return array<string, string>
     */
    public static function appraisalUrlsForReceivedOfficeDocs(?string $officeCode, array $rows): array
    {
        $officeCode = strtoupper(trim((string) $officeCode));
        if ($officeCode === '' || $rows === [] || ! DB::getSchemaBuilder()->hasTable('rdp_received_documents')) {
            return [];
        }

        $codes = [];
        $byLookup = [];
        foreach ($rows as $row) {
            $requestId = (int) ($row['request_id'] ?? 0);
            $code = self::documentCodeForRequest($requestId, (string) ($row['doc_no'] ?? ''));
            if ($code === '' || $code === 'DCS-REQ-0') {
                continue;
            }
            $codes[] = $code;
            if (! isset($byLookup[$code])) {
                $byLookup[$code] = $row;
            }
            if ($requestId > 0) {
                $reqKey = self::documentCodeForRequest($requestId, '');
                $codes[] = $reqKey;
                if (! isset($byLookup[$reqKey])) {
                    $byLookup[$reqKey] = $row;
                }
            }
        }
        $codes = array_values(array_unique($codes));
        if ($codes === []) {
            return [];
        }

        $pending = self::pendingUrlsForOffice($officeCode, $codes);
        $urls = [];
        foreach ($byLookup as $code => $row) {
            $requestId = (int) ($row['request_id'] ?? 0);
            $reqKey = $requestId > 0 ? self::documentCodeForRequest($requestId, '') : '';
            $url = $pending[$code] ?? ($reqKey !== '' ? ($pending[$reqKey] ?? null) : null);
            if ($url) {
                $docNo = trim((string) ($row['doc_no'] ?? ''));
                if ($docNo !== '') {
                    $urls[$docNo] = $url;
                }
                if ($requestId > 0) {
                    $urls['request:'.$requestId] = $url;
                    $urls[$reqKey] = $url;
                }
            }
        }

        return $urls;
    }

    /**
     * Admin-prefilled appraisal payload for office intake (location-only form).
     * Prefers an already-forwarded sibling intake; otherwise rebuilds from the
     * controller's NAP Form 1 record for this DCS request.
     *
     * @return array<string, mixed>|null
     */
    public static function officeAppraisalMetadataForRequest(int $requestId): ?array
    {
        if ($requestId < 1 || ! DB::getSchemaBuilder()->hasTable('rdp_received_documents')) {
            return null;
        }
        if (! DB::getSchemaBuilder()->hasColumn('rdp_received_documents', 'metadata')) {
            return null;
        }

        try {
            $rows = DB::table('rdp_received_documents')
                ->where('source_subsystem', 'DCS')
                ->whereRaw("COALESCE(metadata->>'dcs_request_id', '') = ?", [(string) $requestId])
                ->orderByDesc('id')
                ->get();
        } catch (\Throwable $e) {
            return null;
        }

        foreach ($rows as $row) {
            $meta = is_string($row->metadata ?? null)
                ? (json_decode($row->metadata, true) ?: [])
                : (array) ($row->metadata ?? []);
            if (! is_array($meta) || empty($meta['dcs_forwarded'])) {
                continue;
            }
            if (! empty($meta['dcs_admin_record'])) {
                continue;
            }
            $hasAppraisal = ! empty($meta['record_series_id'])
                || ! empty($meta['selected_series_title'])
                || ! empty($meta['utility_values'])
                || ! empty($meta['date_covered'])
                || ! empty($meta['records_medium']);
            if (! $hasAppraisal) {
                continue;
            }
            $meta['dcs_forwarded'] = true;
            $meta['dcs_request_id'] = $requestId;
            // Receiving office must enter its own Records Location.
            $meta['records_location'] = '';

            return $meta;
        }

        $recordId = null;
        foreach ($rows as $row) {
            if (! empty($row->appraised_record_id)) {
                $recordId = (int) $row->appraised_record_id;
                break;
            }
            $meta = is_string($row->metadata ?? null)
                ? (json_decode($row->metadata, true) ?: [])
                : (array) ($row->metadata ?? []);
            if (! empty($meta['dcs_admin_record']) && ! empty($row->appraised_record_id)) {
                $recordId = (int) $row->appraised_record_id;
                break;
            }
        }

        if (! $recordId) {
            return null;
        }

        return self::metadataFromAppraisedRecord($recordId, $requestId);
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function metadataFromAppraisedRecord(int $recordId, int $requestId): ?array
    {
        if ($recordId < 1 || ! DB::getSchemaBuilder()->hasTable('rdp_record')) {
            return null;
        }

        $record = DB::table('rdp_record')->where('id', $recordId)->first();
        if (! $record) {
            return null;
        }

        $seriesTitle = '';
        $parentTitle = '';
        $seriesId = (int) ($record->record_series_id ?? 0);
        if ($seriesId > 0 && DB::getSchemaBuilder()->hasTable('rdp_record_series')) {
            $series = DB::table('rdp_record_series')->where('id', $seriesId)->first();
            if ($series) {
                $seriesTitle = (string) ($series->series_title ?? '');
                $parentId = (int) ($series->parent_id ?? 0);
                if ($parentId > 0) {
                    $parentTitle = (string) (DB::table('rdp_record_series')->where('id', $parentId)->value('series_title') ?? $seriesTitle);
                } else {
                    $parentTitle = $seriesTitle;
                }
            }
        }

        $utilityValues = [];
        if (DB::getSchemaBuilder()->hasTable('rdp_utility_manager')) {
            $utilityValues = DB::table('rdp_utility_manager')
                ->where('record_holder', $recordId)
                ->where('is_active', true)
                ->pluck('utility_medium')
                ->map(fn ($id) => (int) $id)
                ->filter(fn ($id) => $id > 0)
                ->values()
                ->all();
        }

        $duplicateOffices = [];
        if (DB::getSchemaBuilder()->hasTable('rdp_duplication_section')) {
            $duplicateOffices = DB::table('rdp_duplication_section')
                ->where('dup_id_manager', $recordId)
                ->pluck('office_code')
                ->map(fn ($c) => strtoupper(trim((string) $c)))
                ->filter(fn ($c) => $c !== '')
                ->values()
                ->all();
        }

        $dateCovered = '';
        if (DB::getSchemaBuilder()->hasTable('rdp_period_covered')) {
            $dateCovered = (string) (DB::table('rdp_period_covered')
                ->where('period_owner', $recordId)
                ->orderByDesc('id')
                ->value('date_covered') ?? '');
        }
        if ($dateCovered === '' && DB::getSchemaBuilder()->hasTable('dcs_masterlist_registration')) {
            $eff = DB::table('dcs_masterlist_registration')
                ->where('request_id', $requestId)
                ->value('effectivity_date');
            if (! empty($eff)) {
                $dateCovered = (string) $eff;
            }
        }

        $volume = trim((string) ($record->volume ?? ''));
        $volumeAmount = '';
        $volumeUnit = 'Folder';
        if ($volume !== '' && preg_match('/^(\d+)\s*(.*)$/i', $volume, $m)) {
            $volumeAmount = $m[1];
            if (trim($m[2]) !== '') {
                $volumeUnit = ucfirst(strtolower(trim($m[2])));
            }
        } elseif ($volume === ''
            && DB::getSchemaBuilder()->hasTable('dcs_masterlist_registration')
            && DB::getSchemaBuilder()->hasColumn('dcs_masterlist_registration', 'no_pages')) {
            $mlPages = (int) (DB::table('dcs_masterlist_registration')
                ->where('request_id', $requestId)
                ->value('no_pages') ?? 0);
            if ($mlPages > 0) {
                $volumeAmount = (string) $mlPages;
                $volumeUnit = $mlPages === 1 ? 'page' : 'pages';
                $volume = $mlPages . ' ' . $volumeUnit;
            }
        }

        $isPermanent = strtoupper(trim((string) ($record->time_value ?? ''))) === 'P';

        return [
            'dcs_forwarded' => true,
            'dcs_request_id' => $requestId,
            'record_series_id' => $seriesId > 0 ? $seriesId : null,
            'parent_series_title' => $parentTitle,
            'selected_series_title' => $seriesTitle !== '' ? $seriesTitle : (string) ($record->description ?? ''),
            'records_medium' => $record->records_medium ?? null,
            'restriction' => $record->restriction ?? 'Restricted',
            'volume' => $volume,
            'volume_amount' => $volumeAmount,
            'volume_unit' => $volumeUnit,
            'frequence_use' => $record->frequence_use ?? 'Annually',
            'duplicate_offices' => $duplicateOffices,
            'utility_values' => $utilityValues,
            'date_covered' => $dateCovered,
            'time_value' => (string) ($record->time_value ?? 'T'),
            'is_permanent' => $isPermanent,
            'active_period' => $isPermanent ? '' : '',
            'storage_period' => $isPermanent ? '' : '',
            'retention_period' => $isPermanent ? 'Permanent' : '',
            'disposition_provision' => '',
            'records_location' => '',
        ];
    }

    /**
     * Attach admin-prefilled metadata onto a pending office intake when missing.
     */
    public static function enrichOfficePendingWithAdminAppraisal(object $intake, int $requestId): object
    {
        if ($requestId < 1 || strtolower((string) ($intake->status ?? '')) === 'appraised') {
            return $intake;
        }

        $meta = is_string($intake->metadata ?? null)
            ? (json_decode($intake->metadata, true) ?: [])
            : (array) ($intake->metadata ?? []);
        if (! is_array($meta)) {
            $meta = [];
        }

        $alreadyForwarded = ! empty($meta['dcs_forwarded']) && (
            ! empty($meta['record_series_id'])
            || ! empty($meta['selected_series_title'])
            || ! empty($meta['utility_values'])
            || ! empty($meta['records_medium'])
        );
        if ($alreadyForwarded) {
            return $intake;
        }

        $adminMeta = self::officeAppraisalMetadataForRequest($requestId);
        if (! $adminMeta) {
            // Still lock location-only once admin appraisal exists elsewhere;
            // if not yet available, keep a minimal forwarded flag so the form
            // stays location-focused after admin values land on reopen.
            return $intake;
        }

        $merged = array_merge($meta, $adminMeta);
        $merged['dcs_forwarded'] = true;
        $merged['dcs_request_id'] = $requestId;
        $merged['records_location'] = '';

        DB::table('rdp_received_documents')->where('id', (int) $intake->id)->update([
            'document_title' => $intake->document_title ?: ($adminMeta['selected_series_title'] ?? $intake->document_title),
            'description' => $intake->description ?: ($adminMeta['selected_series_title'] ?? $intake->description),
            'metadata' => json_encode($merged),
            'updated_at' => now(),
        ]);

        $fresh = DB::table('rdp_received_documents')->where('id', (int) $intake->id)->first();

        return $fresh ?: $intake;
    }

    public static function ensurePendingForOfficeDocument(
        string $officeCode,
        int $requestId,
        string $docNo,
        string $title = ''
    ): ?string {
        $officeCode = strtoupper(trim($officeCode));
        $code = self::documentCodeForRequest($requestId, $docNo);
        if ($officeCode === '' || $requestId < 1) {
            return null;
        }

        $adminMeta = self::officeAppraisalMetadataForRequest($requestId);
        $metadata = $adminMeta
            ? array_merge($adminMeta, [
                'dcs_forwarded' => true,
                'dcs_request_id' => $requestId,
                'records_location' => '',
            ])
            : ['dcs_request_id' => $requestId];

        $masterlist = DB::getSchemaBuilder()->hasTable('dcs_masterlist_registration')
            ? DB::table('dcs_masterlist_registration')->where('request_id', $requestId)->first()
            : null;
        $filePath = trim((string) ($masterlist->scanned_masterlist ?? ''));
        if (strlen($filePath) > 255) {
            $filePath = '';
        }
        $docTitle = $title !== '' ? $title : trim((string) ($masterlist->doc_title ?? ''));
        if ($docTitle === '') {
            $docTitle = $code;
        }

        // Match this exact registration request_id first so a revised document (same doc_no,
        // new request_id) is never treated as already appraised from an earlier revision.
        $existing = self::findExistingByRequest($requestId, $officeCode);
        if (! $existing) {
            $byCode = self::findExisting('DCS', $code, $officeCode);
            if ($byCode) {
                $meta = json_decode((string) ($byCode->metadata ?? ''), true);
                $existingReqId = is_array($meta) ? (int) ($meta['dcs_request_id'] ?? 0) : 0;
                if ($existingReqId === 0 || $existingReqId === $requestId) {
                    $existing = $byCode;
                }
            }
        }
        if ($existing) {
            if (strtolower((string) ($existing->status ?? '')) === 'appraised') {
                return null;
            }

            $existing = self::enrichOfficePendingWithAdminAppraisal($existing, $requestId);

            return self::appraiseUrl($existing);
        }

        $result = self::accept([
            'source_subsystem' => 'DCS',
            'document_code' => $code,
            'document_title' => $docTitle,
            'description' => $docTitle,
            'origin_office' => null,
            'target_office' => $officeCode,
            'date_received' => now()->toDateString(),
            'file_path' => $filePath !== '' ? $filePath : null,
            'file_name' => $filePath !== '' ? basename($filePath) : null,
            'document_id_handler' => null,
            'metadata' => $metadata,
        ]);

        return is_string($result['appraise_url'] ?? null) ? $result['appraise_url'] : null;
    }

    public static function requestAlreadyForwarded(int $requestId): bool
    {
        if ($requestId < 1 || ! DB::getSchemaBuilder()->hasTable('rdp_received_documents')) {
            return false;
        }
        if (! DB::getSchemaBuilder()->hasColumn('rdp_received_documents', 'metadata')) {
            return false;
        }

        try {
            return DB::table('rdp_received_documents')
                ->where('source_subsystem', 'DCS')
                ->whereRaw("COALESCE(metadata->>'dcs_request_id', '') = ?", [(string) $requestId])
                ->whereRaw("COALESCE((metadata->>'dcs_forwarded')::text, '') IN ('true', '1')")
                ->exists();
        } catch (\Throwable $e) {
            return DB::table('rdp_received_documents')
                ->where('source_subsystem', 'DCS')
                ->whereRaw("COALESCE(metadata->>'dcs_request_id', '') = ?", [(string) $requestId])
                ->exists();
        }
    }

    public static function adminRecordExistsForRequest(int $requestId, string $officeOwn): bool
    {
        return self::adminRecordIdForRequest($requestId, $officeOwn) !== null;
    }

    public static function adminRecordIdForRequest(int $requestId, string $officeOwn): ?int
    {
        $officeOwn = strtoupper(trim($officeOwn));
        if ($requestId < 1 || $officeOwn === '' || ! DB::getSchemaBuilder()->hasTable('rdp_received_documents')) {
            return null;
        }

        try {
            $id = DB::table('rdp_received_documents')
                ->where('source_subsystem', 'DCS')
                ->whereRaw('LOWER(target_office) = ?', [strtolower($officeOwn)])
                ->whereRaw("COALESCE(metadata->>'dcs_request_id', '') = ?", [(string) $requestId])
                ->whereNotNull('appraised_record_id')
                ->orderByDesc('id')
                ->value('appraised_record_id');

            return $id ? (int) $id : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function rememberAdminRecord(int $requestId, string $officeOwn, int $recordId): void
    {
        $officeOwn = strtoupper(trim($officeOwn));
        if ($requestId < 1 || $officeOwn === '' || $recordId < 1) {
            return;
        }

        $code = self::documentCodeForRequest($requestId);
        $result = self::accept([
            'source_subsystem' => 'DCS',
            'document_code' => $code,
            'document_title' => $code,
            'description' => $code,
            'origin_office' => $officeOwn,
            'target_office' => $officeOwn,
            'date_received' => now()->toDateString(),
            'file_path' => null,
            'file_name' => null,
            'document_id_handler' => null,
            'metadata' => [
                'dcs_forwarded' => true,
                'dcs_request_id' => $requestId,
                'dcs_admin_record' => true,
            ],
        ]);

        if (! empty($result['id'])) {
            DB::table('rdp_received_documents')->where('id', (int) $result['id'])->update([
                'status' => 'appraised',
                'appraised_record_id' => $recordId,
                'updated_at' => now(),
            ]);
            if (class_exists(\App\Helpers\OfficeIntakeHelper::class)) {
                \App\Helpers\OfficeIntakeHelper::bumpOfficeInventoryCache();
                \App\Helpers\OfficeIntakeHelper::notifyPendingIntakeRegistrationAfterAppraisal($requestId);
            }
        }
    }

    /** Call after any rdp_received_documents row becomes appraised for a DCS request. */
    public static function afterDcsRequestAppraised(int $requestId): void
    {
        if ($requestId < 1) {
            return;
        }
        if (class_exists(\App\Helpers\OfficeIntakeHelper::class)) {
            \App\Helpers\OfficeIntakeHelper::bumpOfficeInventoryCache();
            \App\Helpers\OfficeIntakeHelper::notifyPendingIntakeRegistrationAfterAppraisal($requestId);
        }
    }

    public static function redirectToAdminAppraisal(Request $request, int $requestId, string $successMessage): ?RedirectResponse
    {
        if ((string) $request->input('open_appraisal') !== '1' || $requestId < 1) {
            return null;
        }

        // Already appraised — stay on edit; do not open appraisal again.
        if (! self::adminAppraisalPending($requestId)) {
            return null;
        }

        // Distribution offices are optional — without them the controller still
        // creates their own NAP Form 1 row.
        return redirect()
            ->route('rdp.add-records.inventory-and-appraisal', ['dcs_request_id' => $requestId])
            ->with('success', $successMessage);
    }

    /** True when this DCS request still needs the controller's appraisal record. */
    public static function adminAppraisalPending(int $requestId): bool
    {
        if ($requestId < 1) {
            return false;
        }

        // Documents saved with "Save" only (appraisal_opt_in = false) are appraised by
        // receiving offices in Distribution, never by Admin "Update and Appraise".
        if (DB::getSchemaBuilder()->hasTable('dcs_document_requests')
            && DB::getSchemaBuilder()->hasColumn('dcs_document_requests', 'appraisal_opt_in')) {
            $optIn = DB::table('dcs_document_requests')
                ->where('id', $requestId)
                ->value('appraisal_opt_in');
            if ($optIn === false || $optIn === 0 || $optIn === '0') {
                return false;
            }
        }

        if (self::requestAlreadyForwarded($requestId) || self::requestHasAppraisedIntake($requestId)) {
            return false;
        }

        $officeOwn = '';
        if (class_exists(\App\Helpers\RegisterQueryHelper::class)) {
            $officeOwn = (string) (\App\Helpers\RegisterQueryHelper::rdpOfficeOwnCode() ?? '');
        }
        if ($officeOwn !== '' && self::adminRecordExistsForRequest($requestId, $officeOwn)) {
            return false;
        }

        return true;
    }

    /** Any RDP intake row for this DCS request already has an appraised NAP record. */
    public static function requestHasAppraisedIntake(int $requestId): bool
    {
        if ($requestId < 1 || ! DB::getSchemaBuilder()->hasTable('rdp_received_documents')) {
            return false;
        }
        if (! DB::getSchemaBuilder()->hasColumn('rdp_received_documents', 'metadata')) {
            return false;
        }

        try {
            return DB::table('rdp_received_documents')
                ->where('source_subsystem', 'DCS')
                ->whereRaw("COALESCE(metadata->>'dcs_request_id', '') = ?", [(string) $requestId])
                ->where(function ($q) {
                    $q->whereNotNull('appraised_record_id')
                        ->orWhere('status', 'appraised')
                        ->orWhereRaw("COALESCE((metadata->>'dcs_admin_record')::text, '') IN ('true', '1')");
                })
                ->exists();
        } catch (\Throwable $e) {
            return false;
        }
    }
}
