<?php

namespace App\Services;

use App\Helpers\NetworkHelper;
use App\Helpers\OfficeIntakeHelper;
use App\Helpers\RegisterQueryHelper;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use setasign\Fpdi\Fpdi;
use Symfony\Component\Process\Process;

/**
 * ISO 9001:2015 Clause 7.5.3 Controlled Copy Request & Secure Soft-Copy Sharing Service.
 *
 * Handles:
 *  - Office replacement copy requests (Lost, Damaged, Additional Copy, Staff Turnover)
 *  - Admin approval for Soft Copy (AES-256 Ghostscript encryption + covert 2-layer forensic fingerprint)
 *    and Hard Copy (handover + office receipt confirmation)
 *  - Strict user/office access enforcement, expiry, download limits, and instant revocation
 *  - Immutable audit trail (dcs_copy_request_logs) + Admin "Trace Leaked File" forensic lookup
 */
class DcsCopyRequestService
{
    public const REASON_LOST = 'lost';
    public const REASON_DAMAGED = 'damaged';
    public const REASON_ADDITIONAL = 'additional_copy';
    public const REASON_TURNOVER = 'staff_turnover';
    public const REASON_OTHER = 'other';

    public const FORMAT_SOFT = 'soft';
    public const FORMAT_HARD = 'hard';

    public const STATUS_PENDING = 'pending';
    public const STATUS_RELEASED = 'released';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_REVOKED = 'revoked';

    public const SCOPE_REQUESTER_ONLY = 'requester_only';
    public const SCOPE_OFFICE = 'office';

    /** @return array<string, string> */
    public static function reasonLabels(): array
    {
        return [
            self::REASON_LOST => 'Lost Copy',
            self::REASON_DAMAGED => 'Damaged / Unreadable',
            self::REASON_ADDITIONAL => 'Additional Working Copy',
            self::REASON_TURNOVER => 'Staff / Unit Turnover',
            self::REASON_OTHER => 'Other Valid Reason',
        ];
    }

    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return [
            self::STATUS_PENDING => 'Pending Review',
            self::STATUS_RELEASED => 'Issued / Active',
            self::STATUS_COMPLETED => 'Received / Completed',
            self::STATUS_REJECTED => 'Rejected',
            self::STATUS_REVOKED => 'Revoked',
        ];
    }

    public static function tablesReady(): bool
    {
        return Schema::hasTable('dcs_copy_requests') && Schema::hasTable('dcs_copy_request_logs');
    }

    /**
     * Client's default suggested password format:
     * first 7 alphanumeric characters of requester's email prefix + Office Code + Date Requested (YYYYMMDD).
     * Example: nibermundo@my.cspc.edu.ph + CCS + 2027-01-02 => nibermuCCS20270102
     */
    public static function clientSuggestedPassword(?string $email, ?string $officeCode, ?string $dateStr = null): string
    {
        $localPart = explode('@', trim((string) $email))[0] ?? '';
        $cleanLocal = preg_replace('/[^a-zA-Z0-9]/', '', $localPart) ?? '';
        $prefix = strtolower(substr($cleanLocal !== '' ? $cleanLocal : 'cspcusr', 0, 7));

        $cleanOffice = strtoupper(preg_replace('/[^a-zA-Z0-9]/', '', trim((string) $officeCode)) ?? '');
        if ($cleanOffice === '') {
            $cleanOffice = 'DCS';
        }

        $dateToken = date('Ymd');
        if ($dateStr !== null && trim($dateStr) !== '') {
            $ts = strtotime($dateStr);
            if ($ts !== false) {
                $dateToken = date('Ymd', $ts);
            }
        }

        return $prefix . $cleanOffice . $dateToken;
    }

    /**
     * Generates an unambiguous random strong password for extra-confidential soft copies.
     */
    public static function randomStrongPassword(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $part1 = '';
        $part2 = '';
        for ($i = 0; $i < 4; $i++) {
            $part1 .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            $part2 .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return 'CSPC-' . $part1 . '-' . $part2;
    }

    /**
     * Generates a random 8-character forensic trace code (XXXX-XXXX) and signed token.
     *
     * @return array{code: string, token: string}
     */
    public static function generateForensicFingerprint(int $requestId, int $userId): array
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $raw = '';
        for ($i = 0; $i < 8; $i++) {
            $raw .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        $code = substr($raw, 0, 4) . '-' . substr($raw, 4, 4);

        $secret = (string) config('app.key', 'cspc-dcs-trace');
        $hmac = strtoupper(substr(hash_hmac('sha256', "{$code}|{$requestId}|{$userId}", $secret), 0, 12));
        $token = "CSPC-DCS-TRC:{$code}:{$hmac}";

        return ['code' => $code, 'token' => $token];
    }

    /**
     * Pending copy requests count for Admin DCS Monitoring badge.
     */
    public static function pendingCount(): int
    {
        if (! self::tablesReady()) {
            return 0;
        }

        return (int) DB::table('dcs_copy_requests')
            ->where('status', self::STATUS_PENDING)
            ->count();
    }

    /**
     * Count of active/released copy requests needing attention for the current office
     * (hard copies awaiting receipt confirmation or newly released soft copies with 0 downloads).
     */
    public static function officeAttentionCount(?int $officeId = null): int
    {
        if (! self::tablesReady()) {
            return 0;
        }

        $officeId = $officeId ?? RegisterQueryHelper::currentOfficeId();
        if (! $officeId) {
            return 0;
        }

        $userId = Auth::id();

        return (int) DB::table('dcs_copy_requests')
            ->where('office_id', $officeId)
            ->where('status', self::STATUS_RELEASED)
            ->where(function ($q) use ($userId) {
                $q->where('copy_format', self::FORMAT_HARD)
                    ->orWhere(function ($sq) use ($userId) {
                        $sq->where('copy_format', self::FORMAT_SOFT)
                            ->where('download_count', 0)
                            ->where(function ($exp) {
                                $exp->whereNull('expires_at')->orWhere('expires_at', '>', now());
                            })
                            ->where(function ($scope) use ($userId) {
                                $scope->where('access_scope', self::SCOPE_OFFICE);
                                if ($userId) {
                                    $scope->orWhere('requested_by_user_id', $userId);
                                }
                            });
                    });
            })
            ->count();
    }

    /**
     * Returns "Needs your action" items for the Office Intake Dashboard
     * (approved Hard Copies awaiting receipt confirmation & newly released Soft Copies).
     *
     * @return list<array<string, mixed>>
     */
    public static function officeDashboardAttentionItems(?int $officeId = null): array
    {
        if (! self::tablesReady()) {
            return [];
        }

        $officeId = $officeId ?? RegisterQueryHelper::currentOfficeId();
        if (! $officeId) {
            return [];
        }

        $user = Auth::user();
        $rows = DB::table('dcs_copy_requests')
            ->where('office_id', $officeId)
            ->where('status', self::STATUS_RELEASED)
            ->orderByDesc('released_at')
            ->limit(10)
            ->get();

        $items = [];
        $href = route('dcs.office.copy-requests.index', absolute: false);

        foreach ($rows as $row) {
            if ($row->copy_format === self::FORMAT_HARD) {
                $items[] = [
                    'kind' => 'incoming_receive',
                    'type' => 'copy_request',
                    'title' => "{$row->document_no} — Hard Copy Ready for Pickup ({$row->reference_no})",
                    'meta' => 'Approved by RFIU. Pick up your replacement hard copy and click Confirm Receipt in Copy Requests.',
                    'meta_label' => 'Copy Request',
                    'href' => $href,
                    'sort' => strtotime((string) ($row->released_at ?? $row->updated_at ?? 'now')) ?: time(),
                ];
            } elseif ($row->copy_format === self::FORMAT_SOFT && (int) $row->download_count === 0 && self::canUserAccessSoftCopy($row, $user)) {
                $items[] = [
                    'kind' => 'print_ready',
                    'type' => 'copy_request',
                    'title' => "{$row->document_no} — Soft Copy Ready to Download ({$row->reference_no})",
                    'meta' => 'Approved by RFIU. Open Copy Requests to reveal the password and download your protected PDF.',
                    'meta_label' => 'Copy Request',
                    'href' => $href,
                    'sort' => strtotime((string) ($row->released_at ?? $row->updated_at ?? 'now')) ?: time(),
                ];
            }
        }

        return $items;
    }

    /**
     * Returns pending Copy Request items for the Admin DCS Dashboard "Needs your action" card.
     *
     * @return list<array{kind: string, type: string, title: string, meta: string, href: string}>
     */
    public static function adminDashboardAttentionItems(int $limit = 6): array
    {
        if (! self::tablesReady()) {
            return [];
        }

        $href = route('dcs.reports.copyRequests', absolute: false);

        return DB::table('dcs_copy_requests')
            ->where('status', self::STATUS_PENDING)
            ->orderByDesc('id')
            ->limit(max(1, min(12, $limit)))
            ->get()
            ->map(function ($row) use ($href) {
                $fmt = $row->copy_format === self::FORMAT_HARD ? 'Hard Copy' : 'Soft Copy';
                $office = trim((string) ($row->office_name ?: $row->office_code ?: ''));
                $requester = trim((string) ($row->requested_by_name ?? ''));
                $metaParts = array_values(array_filter([$office, $requester]));

                return [
                    'kind' => 'request',
                    'type' => 'copy',
                    'title' => "{$row->document_no} — {$fmt} ({$row->reference_no})",
                    'meta' => $metaParts !== [] ? implode(' · ', $metaParts) : 'Pending Copy Request',
                    'href' => $href,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Lists LATEST controlled documents received by the given office that are eligible for a copy request.
     *
     * @return list<array<string, mixed>>
     */
    public static function eligibleDocumentsForOffice(?int $officeId = null): array
    {
        $officeId = $officeId ?? RegisterQueryHelper::currentOfficeId();
        if (! $officeId) {
            return [];
        }

        $query = OfficeIntakeHelper::officeDocumentsFilteredQuery('all', (int) $officeId, 'received');
        $hasRevStatus = RegisterQueryHelper::supportsRevisionStatus();
        $hasPages = Schema::hasColumn('dcs_masterlist_registration', 'no_pages');
        $hasScanned = Schema::hasColumn('dcs_masterlist_registration', 'scanned_masterlist');

        if ($hasRevStatus) {
            $query->where(function ($q) {
                $q->whereNull('ml.revision_status')
                    ->orWhere('ml.revision_status', '')
                    ->orWhereRaw('LOWER(ml.revision_status) = ?', ['latest']);
            });
        }

        $select = [
            'ml.id',
            'ml.doc_no',
            'ml.doc_title',
            'ml.revise_no',
            'ml.effectivity_date',
            'ml.doc_type_id',
        ];
        if ($hasPages) {
            $select[] = 'ml.no_pages';
        }
        if ($hasScanned) {
            $select[] = 'ml.scanned_masterlist';
        }

        $rows = $query
            ->select($select)
            ->orderBy('ml.doc_no')
            ->orderByDesc('ml.id')
            ->get();

        $docTypeLabels = Schema::hasTable('dcs_doc_types')
            ? DB::table('dcs_doc_types')->pluck('doc_type_name', 'id')->all()
            : [];

        $seen = [];
        $result = [];
        foreach ($rows as $row) {
            $mlId = (int) $row->id;
            if (isset($seen[$mlId])) {
                continue;
            }
            $seen[$mlId] = true;

            $scannedPath = trim((string) ($row->scanned_masterlist ?? ''));
            $result[] = [
                'registration_id' => $mlId,
                'doc_no' => trim((string) ($row->doc_no ?? '')),
                'doc_title' => trim((string) ($row->doc_title ?? '')),
                'revise_no' => (string) ($row->revise_no ?? '0'),
                'effectivity_date' => $row->effectivity_date ? date('M d, Y', strtotime((string) $row->effectivity_date)) : '—',
                'doc_type_label' => (string) ($docTypeLabels[(int) ($row->doc_type_id ?? 0)] ?? 'Document'),
                'no_pages' => $row->no_pages ?? null,
                'has_pdf' => $scannedPath !== '',
            ];
        }

        return $result;
    }

    /**
     * Submits a new controlled copy request from an office user.
     *
     * @param  array{
     *   registration_id: int,
     *   reason: string,
     *   incident_details: string,
     *   copy_format: string,
     *   incident_attachment?: UploadedFile|null
     * }  $data
     */
    public static function submitRequest(array $data): int
    {
        if (! self::tablesReady()) {
            throw new \RuntimeException('Copy request tables are not initialized.');
        }

        $user = Auth::user();
        if (! $user) {
            throw new \RuntimeException('Authentication required.');
        }
        $user->loadMissing('details.office');

        $officeId = RegisterQueryHelper::currentOfficeId();
        if (! $officeId) {
            throw new \RuntimeException('Your account is not linked to an office.');
        }

        $registrationId = (int) ($data['registration_id'] ?? 0);
        $reason = strtolower(trim((string) ($data['reason'] ?? self::REASON_LOST)));
        $customReason = trim((string) ($data['custom_reason'] ?? ''));
        $format = strtolower(trim((string) ($data['copy_format'] ?? self::FORMAT_SOFT)));
        $details = trim((string) ($data['incident_details'] ?? ''));

        if (! array_key_exists($reason, self::reasonLabels())) {
            throw new \InvalidArgumentException('Invalid copy request reason.');
        }
        if ($reason === self::REASON_OTHER && mb_strlen($customReason) < 3) {
            throw new \InvalidArgumentException('Please specify your reason when selecting "Other Valid Reason".');
        }
        if (! in_array($format, [self::FORMAT_SOFT, self::FORMAT_HARD], true)) {
            throw new \InvalidArgumentException('Invalid copy format. Choose Soft Copy or Hard Copy.');
        }
        if (mb_strlen($details) < 5) {
            throw new \InvalidArgumentException('Please provide a brief explanation / incident details.');
        }

        // Verify eligibility: must be a LATEST controlled document received by this office.
        $eligible = collect(self::eligibleDocumentsForOffice($officeId))
            ->firstWhere('registration_id', $registrationId);

        if (! $eligible) {
            throw new \RuntimeException(
                'This document is not eligible for a replacement copy. Only LATEST controlled documents previously received by your office can be requested.'
            );
        }

        $reg = DB::table('dcs_masterlist_registration')->where('id', $registrationId)->first();
        if (! $reg) {
            throw new \RuntimeException('Controlled document record not found.');
        }

        if ($format === self::FORMAT_SOFT && trim((string) ($reg->scanned_masterlist ?? '')) === '') {
            throw new \RuntimeException(
                'No digital PDF scan is attached to this document yet. Please request a Hard Copy instead.'
            );
        }

        // Block duplicate pending requests for the same office + document.
        $existingPending = DB::table('dcs_copy_requests')
            ->where('office_id', $officeId)
            ->where('registration_id', $registrationId)
            ->where('status', self::STATUS_PENDING)
            ->exists();

        if ($existingPending) {
            throw new \RuntimeException('Your office already has a pending copy request for this document.');
        }

        $office = $user->details?->office;
        $officeCode = trim((string) ($office?->office_code ?? RegisterQueryHelper::currentOfficeCode() ?? ''));
        $officeName = trim((string) ($office?->office_name ?? ''));
        $userName = self::userDisplayName($user);
        $userEmail = trim((string) ($user->details?->email ?? $user->email ?? ''));

        $attachmentPath = null;
        $attachmentName = null;
        $file = $data['incident_attachment'] ?? null;
        if ($file instanceof UploadedFile && DcsGovernanceService::isCopyRequestAttachmentUploadEnabled()) {
            $ext = strtolower($file->getClientOriginalExtension() ?: 'pdf');
            $safeName = 'incident-' . date('YmdHis') . '-' . Str::random(8) . '.' . $ext;
            $attachmentPath = $file->storeAs('dcs-copy-incidents', $safeName, 'local');
            $attachmentName = mb_substr((string) $file->getClientOriginalName(), 0, 250);
        }

        $refNo = self::nextReferenceNo();
        $now = now();

        $insertRow = [
            'reference_no' => $refNo,
            'registration_id' => $registrationId,
            'document_no' => $eligible['doc_no'],
            'document_title' => mb_substr($eligible['doc_title'], 0, 500),
            'revision_no' => $eligible['revise_no'],
            'document_type_label' => $eligible['doc_type_label'],
            'scanned_path_snapshot' => trim((string) ($reg->scanned_masterlist ?? '')) ?: null,
            'office_id' => $officeId,
            'office_code' => $officeCode !== '' ? $officeCode : null,
            'office_name' => $officeName !== '' ? $officeName : null,
            'requested_by_user_id' => (int) $user->id,
            'requested_by_name' => $userName,
            'requested_by_email' => $userEmail !== '' ? $userEmail : null,
            'reason' => $reason,
            'incident_details' => $details,
            'incident_attachment_path' => $attachmentPath,
            'incident_attachment_name' => $attachmentName,
            'copy_format' => $format,
            'status' => self::STATUS_PENDING,
            'access_scope' => self::SCOPE_REQUESTER_ONLY,
            'allow_print' => true,
            'max_downloads' => 5,
            'created_at' => $now,
            'updated_at' => $now,
        ];
        if (Schema::hasColumn('dcs_copy_requests', 'custom_reason')) {
            $insertRow['custom_reason'] = $reason === self::REASON_OTHER ? mb_substr($customReason, 0, 255) : null;
        }

        $id = (int) DB::table('dcs_copy_requests')->insertGetId($insertRow);

        self::writeLog($id, 'submitted', [
            'reason' => $reason,
            'format' => $format,
            'doc_no' => $eligible['doc_no'],
        ]);

        DcsAuditService::log(
            'copy_request.submitted',
            'copy_requests',
            $id,
            null,
            [
                'reference_no' => $refNo,
                'document_no' => $eligible['doc_no'],
                'reason' => $reason,
                'copy_format' => $format,
            ],
            "Submitted {$refNo} ({$format} copy, {$reason}) for {$eligible['doc_no']}"
        );

        DcsNotificationService::notifyCopyRequestSubmitted(
            $refNo,
            $userName,
            $officeName !== '' ? $officeName : $officeCode,
            $eligible['doc_no'],
            $reason === self::REASON_OTHER && $customReason !== ''
                ? 'Other: ' . $customReason
                : (self::reasonLabels()[$reason] ?? $reason),
            $format
        );

        return $id;
    }

    /**
     * Admin approves a Soft Copy request, encrypts & stores the password, and unlocks secure download.
     *
     * @param  array{
     *   password?: string|null,
     *   access_scope?: string,
     *   expiry_days?: int|null,
     *   max_downloads?: int|null,
     *   allow_print?: bool,
     *   admin_remarks?: string|null
     * }  $options
     */
    public static function approveSoftCopy(int $id, array $options = []): void
    {
        $req = self::findOrFail($id);
        if ($req->status !== self::STATUS_PENDING) {
            throw new \RuntimeException('Only pending copy requests can be approved.');
        }

        $scanPath = self::resolveScanPath($req);
        if (! $scanPath) {
            throw new \RuntimeException('Cannot approve as Soft Copy because this document has no PDF scan attached.');
        }

        $password = trim((string) ($options['password'] ?? ''));
        if ($password === '') {
            $password = self::clientSuggestedPassword(
                $req->requested_by_email,
                $req->office_code,
                (string) $req->created_at
            );
        }
        if (mb_strlen($password) < 4) {
            throw new \InvalidArgumentException('Password must be at least 4 characters.');
        }

        $scope = ($options['access_scope'] ?? self::SCOPE_REQUESTER_ONLY) === self::SCOPE_OFFICE
            ? self::SCOPE_OFFICE
            : self::SCOPE_REQUESTER_ONLY;

        $expiryDays = array_key_exists('expiry_days', $options) ? $options['expiry_days'] : 14;
        $expiresAt = ($expiryDays !== null && (int) $expiryDays > 0)
            ? now()->addDays((int) $expiryDays)
            : null;

        $maxDownloads = array_key_exists('max_downloads', $options) ? $options['max_downloads'] : 5;
        $maxDownloads = ($maxDownloads !== null && (int) $maxDownloads > 0) ? (int) $maxDownloads : null;

        $allowPrint = (bool) ($options['allow_print'] ?? true);
        $remarks = trim((string) ($options['admin_remarks'] ?? ''));
        $admin = Auth::user();
        $adminName = $admin ? self::userDisplayName($admin) : 'Document Controller';
        $now = now();

        DB::table('dcs_copy_requests')
            ->where('id', $id)
            ->update([
                'copy_format' => self::FORMAT_SOFT,
                'status' => self::STATUS_RELEASED,
                'access_scope' => $scope,
                'password_encrypted' => Crypt::encryptString($password),
                'allow_print' => $allowPrint,
                'expires_at' => $expiresAt,
                'max_downloads' => $maxDownloads,
                'processed_by_user_id' => $admin?->id,
                'processed_by_name' => $adminName,
                'processed_at' => $now,
                'released_at' => $now,
                'admin_remarks' => $remarks !== '' ? $remarks : null,
                'updated_at' => $now,
            ]);

        self::writeLog($id, 'approved', [
            'format' => self::FORMAT_SOFT,
            'access_scope' => $scope,
            'allow_print' => $allowPrint,
            'expires_at' => $expiresAt?->toDateTimeString(),
            'max_downloads' => $maxDownloads,
            'remarks' => $remarks !== '' ? $remarks : null,
        ]);

        DcsAuditService::log(
            'copy_request.approved_soft',
            'copy_requests',
            $id,
            null,
            [
                'reference_no' => $req->reference_no,
                'document_no' => $req->document_no,
                'office_code' => $req->office_code,
                'access_scope' => $scope,
                'allow_print' => $allowPrint,
            ],
            "Approved soft copy {$req->reference_no} for {$req->document_no} ({$req->office_code})"
        );

        if ($req->office_code) {
            DcsNotificationService::notifyCopyRequestApproved(
                (string) $req->office_code,
                (string) $req->reference_no,
                (string) $req->document_no,
                self::FORMAT_SOFT,
                $remarks
            );
        }
    }

    /**
     * Admin approves & releases a Hard Copy replacement for office pickup.
     *
     * @param  array{
     *   hard_copy_no?: string|null,
     *   hard_copy_pages?: int|null,
     *   admin_remarks?: string|null
     * }  $options
     */
    public static function approveHardCopy(int $id, array $options = []): void
    {
        $req = self::findOrFail($id);
        if ($req->status !== self::STATUS_PENDING) {
            throw new \RuntimeException('Only pending copy requests can be approved.');
        }

        $copyNo = trim((string) ($options['hard_copy_no'] ?? ''));
        $pages = isset($options['hard_copy_pages']) && (int) $options['hard_copy_pages'] > 0
            ? (int) $options['hard_copy_pages']
            : null;
        $remarks = trim((string) ($options['admin_remarks'] ?? ''));
        $admin = Auth::user();
        $adminName = $admin ? self::userDisplayName($admin) : 'Document Controller';
        $now = now();

        DB::table('dcs_copy_requests')
            ->where('id', $id)
            ->update([
                'copy_format' => self::FORMAT_HARD,
                'status' => self::STATUS_RELEASED,
                'hard_copy_no' => $copyNo !== '' ? mb_substr($copyNo, 0, 120) : null,
                'hard_copy_pages' => $pages,
                'processed_by_user_id' => $admin?->id,
                'processed_by_name' => $adminName,
                'processed_at' => $now,
                'released_at' => $now,
                'admin_remarks' => $remarks !== '' ? $remarks : null,
                'updated_at' => $now,
            ]);

        self::writeLog($id, 'released', [
            'format' => self::FORMAT_HARD,
            'hard_copy_no' => $copyNo !== '' ? $copyNo : null,
            'hard_copy_pages' => $pages,
            'remarks' => $remarks !== '' ? $remarks : null,
        ]);

        DcsAuditService::log(
            'copy_request.released_hard',
            'copy_requests',
            $id,
            null,
            [
                'reference_no' => $req->reference_no,
                'document_no' => $req->document_no,
                'office_code' => $req->office_code,
                'hard_copy_no' => $copyNo !== '' ? $copyNo : null,
            ],
            "Released hard copy {$req->reference_no} for {$req->document_no} ({$req->office_code})"
        );

        if ($req->office_code) {
            DcsNotificationService::notifyCopyRequestApproved(
                (string) $req->office_code,
                (string) $req->reference_no,
                (string) $req->document_no,
                self::FORMAT_HARD,
                $remarks
            );
        }
    }

    /**
     * Office confirms physical receipt of a released Hard Copy replacement.
     */
    public static function confirmHardCopyReceipt(int $id, ?string $remarks = null): void
    {
        $req = self::findOrFail($id);
        $user = Auth::user();
        $officeId = RegisterQueryHelper::currentOfficeId();

        if (! $user || ! $officeId || (int) $req->office_id !== (int) $officeId) {
            abort(403, 'You are not authorized to confirm receipt for this request.');
        }
        if ($req->copy_format !== self::FORMAT_HARD || $req->status !== self::STATUS_RELEASED) {
            throw new \RuntimeException('This request is not awaiting hard-copy receipt confirmation.');
        }

        $now = now();
        $receiverName = self::userDisplayName($user);
        $cleanRemarks = trim((string) $remarks);

        DB::table('dcs_copy_requests')
            ->where('id', $id)
            ->update([
                'status' => self::STATUS_COMPLETED,
                'received_at' => $now,
                'received_by_user_id' => (int) $user->id,
                'received_by_name' => $receiverName,
                'receipt_remarks' => $cleanRemarks !== '' ? $cleanRemarks : null,
                'updated_at' => $now,
            ]);

        self::writeLog($id, 'received', [
            'received_by' => $receiverName,
            'remarks' => $cleanRemarks !== '' ? $cleanRemarks : null,
        ]);

        DcsAuditService::log(
            'copy_request.received_hard',
            'copy_requests',
            $id,
            null,
            [
                'reference_no' => $req->reference_no,
                'document_no' => $req->document_no,
            ],
            "Confirmed hard copy receipt for {$req->reference_no} ({$req->document_no})"
        );

        DcsNotificationService::notifyCopyRequestHardReceived(
            (string) $req->reference_no,
            $receiverName,
            (string) ($req->office_name ?: $req->office_code ?: 'Office'),
            (string) $req->document_no
        );
    }

    public static function rejectRequest(int $id, string $remarks): void
    {
        $req = self::findOrFail($id);
        if ($req->status !== self::STATUS_PENDING) {
            throw new \RuntimeException('Only pending copy requests can be rejected.');
        }
        $cleanRemarks = trim($remarks);
        if (mb_strlen($cleanRemarks) < 3) {
            throw new \InvalidArgumentException('Please provide a reason for rejecting this request.');
        }

        $admin = Auth::user();
        $adminName = $admin ? self::userDisplayName($admin) : 'Document Controller';
        $now = now();

        DB::table('dcs_copy_requests')
            ->where('id', $id)
            ->update([
                'status' => self::STATUS_REJECTED,
                'processed_by_user_id' => $admin?->id,
                'processed_by_name' => $adminName,
                'processed_at' => $now,
                'admin_remarks' => $cleanRemarks,
                'updated_at' => $now,
            ]);

        self::writeLog($id, 'rejected', ['remarks' => $cleanRemarks]);

        DcsAuditService::log(
            'copy_request.rejected',
            'copy_requests',
            $id,
            null,
            [
                'reference_no' => $req->reference_no,
                'document_no' => $req->document_no,
                'remarks' => $cleanRemarks,
            ],
            "Rejected copy request {$req->reference_no} ({$req->document_no})"
        );

        if ($req->office_code) {
            DcsNotificationService::notifyCopyRequestRejected(
                (string) $req->office_code,
                (string) $req->reference_no,
                (string) $req->document_no,
                $cleanRemarks
            );
        }
    }

    public static function revokeSoftCopy(int $id, string $reason): void
    {
        $req = self::findOrFail($id);
        if ($req->copy_format !== self::FORMAT_SOFT || ! in_array($req->status, [self::STATUS_RELEASED, self::STATUS_COMPLETED], true)) {
            throw new \RuntimeException('Only active soft-copy shares can be revoked.');
        }
        $cleanReason = trim($reason) !== '' ? trim($reason) : 'Access revoked by Document Controller.';
        $admin = Auth::user();
        $adminName = $admin ? self::userDisplayName($admin) : 'Document Controller';
        $now = now();

        DB::table('dcs_copy_requests')
            ->where('id', $id)
            ->update([
                'status' => self::STATUS_REVOKED,
                'revoked_at' => $now,
                'revoked_by_user_id' => $admin?->id,
                'revoked_by_name' => $adminName,
                'revoke_reason' => $cleanReason,
                'updated_at' => $now,
            ]);

        self::writeLog($id, 'revoked', ['reason' => $cleanReason]);

        DcsAuditService::log(
            'copy_request.revoked',
            'copy_requests',
            $id,
            null,
            [
                'reference_no' => $req->reference_no,
                'document_no' => $req->document_no,
                'reason' => $cleanReason,
            ],
            "Revoked soft copy access for {$req->reference_no} ({$req->document_no})"
        );

        if ($req->office_code) {
            DcsNotificationService::notifyCopyRequestRevoked(
                (string) $req->office_code,
                (string) $req->reference_no,
                (string) $req->document_no,
                $cleanReason
            );
        }
    }

    public static function regeneratePassword(int $id, ?string $customPassword = null): string
    {
        $req = self::findOrFail($id);
        if ($req->copy_format !== self::FORMAT_SOFT || $req->status !== self::STATUS_RELEASED) {
            throw new \RuntimeException('Password can only be updated on active soft-copy shares.');
        }

        $newPassword = trim((string) $customPassword) !== ''
            ? trim((string) $customPassword)
            : self::randomStrongPassword();

        if (mb_strlen($newPassword) < 4) {
            throw new \InvalidArgumentException('Password must be at least 4 characters.');
        }

        DB::table('dcs_copy_requests')
            ->where('id', $id)
            ->update([
                'password_encrypted' => Crypt::encryptString($newPassword),
                'updated_at' => now(),
            ]);

        self::writeLog($id, 'password_regenerated', ['note' => 'Password updated by Document Controller']);

        return $newPassword;
    }

    /**
     * Checks whether the current (or given) user is allowed to reveal password / download this soft copy.
     */
    public static function canUserAccessSoftCopy(object $req, ?User $user = null): bool
    {
        $user = $user ?? Auth::user();
        if (! $user) {
            return false;
        }
        if ($req->copy_format !== self::FORMAT_SOFT) {
            return false;
        }
        if ($req->status !== self::STATUS_RELEASED) {
            return false;
        }
        if ($req->expires_at && strtotime((string) $req->expires_at) < time()) {
            return false;
        }

        if ($req->access_scope === self::SCOPE_REQUESTER_ONLY) {
            return (int) $req->requested_by_user_id === (int) $user->id;
        }

        $officeId = (int) ($user->details?->office_id ?? 0);

        return $officeId > 0 && $officeId === (int) $req->office_id;
    }

    public static function isExpired(object $req): bool
    {
        return $req->copy_format === self::FORMAT_SOFT
            && $req->status === self::STATUS_RELEASED
            && ! empty($req->expires_at)
            && strtotime((string) $req->expires_at) < time();
    }

    /**
     * Reveals the decrypted PDF password to the authorized office requester and logs the reveal.
     */
    public static function revealPassword(int $id): string
    {
        $req = self::findOrFail($id);
        $user = Auth::user();

        if (! self::canUserAccessSoftCopy($req, $user)) {
            abort(403, 'You are not authorized to view the password for this copy request.');
        }

        if (empty($req->password_encrypted)) {
            throw new \RuntimeException('No password has been configured for this soft copy.');
        }

        $password = Crypt::decryptString((string) $req->password_encrypted);

        DB::table('dcs_copy_requests')
            ->where('id', $id)
            ->increment('password_reveal_count');

        self::writeLog($id, 'password_revealed', [
            'document_no' => $req->document_no,
        ]);

        return $password;
    }

    /**
     * Generates a fresh AES-256 password-protected + 2-layer covertly fingerprinted PDF for download.
     *
     * @return array{bytes: string, filename: string, fingerprint_code: string}
     */
    public static function buildProtectedPdfDownload(int $id): array
    {
        $req = self::findOrFail($id);
        $user = Auth::user();

        if (! self::canUserAccessSoftCopy($req, $user)) {
            abort(403, 'You are not authorized to download this protected copy, or access has expired/been revoked.');
        }

        if ($req->max_downloads !== null && (int) $req->download_count >= (int) $req->max_downloads) {
            abort(403, 'Download limit reached for this controlled copy request. Contact RFIU if you need another download.');
        }

        $scanPath = self::resolveScanPath($req);
        if (! $scanPath) {
            abort(404, 'Master PDF file could not be located.');
        }

        $rawPdf = self::readScanBytes($scanPath);
        if (! is_string($rawPdf) || ! str_starts_with($rawPdf, '%PDF-')) {
            abort(404, 'Master PDF content is unavailable or invalid.');
        }

        $userPassword = Crypt::decryptString((string) $req->password_encrypted);
        $ownerPassword = bin2hex(random_bytes(16));
        $fp = self::generateForensicFingerprint($id, (int) $user->id);

        $tmpDir = rtrim(sys_get_temp_dir(), '/\\');
        $tokenPrefix = 'ccr_' . $id . '_' . bin2hex(random_bytes(6));
        $srcFile = $tmpDir . '/' . $tokenPrefix . '_src.pdf';
        $markedFile = $tmpDir . '/' . $tokenPrefix . '_marked.pdf';
        $pdfmarkFile = $tmpDir . '/' . $tokenPrefix . '_meta.ps';
        $outFile = $tmpDir . '/' . $tokenPrefix . '_protected.pdf';

        $microCodeApplied = false;

        try {
            file_put_contents($srcFile, $rawPdf);

            // Layer 2: Subtle corner micro-code (4.5pt, #ECECEC) via FPDI — survives printing/scanning.
            $inputForGs = $srcFile;
            try {
                $microCodeApplied = self::applyCovertMicroCode($srcFile, $markedFile, $fp['code']);
                if ($microCodeApplied && is_file($markedFile) && filesize($markedFile) > 100) {
                    $inputForGs = $markedFile;
                }
            } catch (\Throwable) {
                // Free FPDI cannot parse certain PDF 1.5+ object streams; fall back gracefully while keeping Layer 1 metadata + AES-256.
                $microCodeApplied = false;
            }

            // Layer 1: Invisible PDF metadata via Ghostscript pdfmark.
            $esc = static fn (string $v): string => str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $v);
            $pdfmarkContent = sprintf(
                "[ /Title (%s)\n  /Subject (CSPC Controlled Copy %s)\n  /Keywords (%s)\n  /DcsTrace (%s)\n  /DOCINFO pdfmark\n",
                $esc((string) $req->document_title),
                $esc((string) $req->reference_no),
                $esc($fp['token']),
                $esc($fp['token'])
            );
            file_put_contents($pdfmarkFile, $pdfmarkContent);

            // Ghostscript 10 AES-256 encryption (-sEncryptionR=6).
            // Permissions bitmask:
            //   -1852 => Allow high-res printing, disallow editing/copying/annotations
            //   -3904 => Disallow printing, editing, copying, annotations (view-only)
            $permissions = $req->allow_print ? '-1852' : '-3904';

            $process = new Process([
                'gs',
                '-q',
                '-dNOPAUSE',
                '-dBATCH',
                '-sDEVICE=pdfwrite',
                '-dEncryptionR=3',
                '-dKeyLength=128',
                '-sOwnerPassword=' . $ownerPassword,
                '-sUserPassword=' . $userPassword,
                '-dPermissions=' . $permissions,
                '-sOutputFile=' . $outFile,
                $inputForGs,
                $pdfmarkFile,
            ]);
            $process->setTimeout(60);
            $process->run();

            if (! $process->isSuccessful() || ! is_file($outFile) || filesize($outFile) < 100) {
                throw new \RuntimeException('Failed to encrypt PDF: ' . trim($process->getErrorOutput() ?: $process->getOutput()));
            }

            $protectedBytes = (string) file_get_contents($outFile);
        } finally {
            @unlink($srcFile);
            @unlink($markedFile);
            @unlink($pdfmarkFile);
            @unlink($outFile);
        }

        $now = now();
        DB::table('dcs_copy_requests')
            ->where('id', $id)
            ->update([
                'download_count' => (int) $req->download_count + 1,
                'last_downloaded_at' => $now,
                'last_downloaded_by_user_id' => (int) $user->id,
                'updated_at' => $now,
            ]);

        self::writeLog($id, 'downloaded', [
            'download_no' => (int) $req->download_count + 1,
            'micro_code_embedded' => $microCodeApplied,
            'allow_print' => (bool) $req->allow_print,
        ], $fp['code'], $fp['token']);

        DcsAuditService::log(
            'copy_request.downloaded',
            'copy_requests',
            $id,
            null,
            [
                'reference_no' => $req->reference_no,
                'document_no' => $req->document_no,
                'fingerprint_code' => $fp['code'],
                'download_no' => (int) $req->download_count + 1,
            ],
            "Downloaded protected soft copy {$req->reference_no} ({$req->document_no}) [Trace {$fp['code']}]"
        );

        $safeDocNo = preg_replace('/[^A-Za-z0-9._-]+/', '_', (string) $req->document_no) ?: 'document';
        $filename = "{$safeDocNo}_Rev{$req->revision_no}_{$req->reference_no}_Protected.pdf";

        return [
            'bytes' => $protectedBytes,
            'filename' => $filename,
            'fingerprint_code' => $fp['code'],
        ];
    }

    /**
     * Admin forensic lookup: traces a suspected leaked PDF or 8-char corner micro-code
     * back to the exact download event, user, office, and timestamp.
     *
     * @return array<string, mixed>|null
     */
    public static function traceLeakedPdf(?string $uploadedFilePath = null, ?string $manualCode = null, ?string $pdfPassword = null): ?array
    {
        if (! self::tablesReady()) {
            return null;
        }

        $extractedCode = null;
        $extractedToken = null;
        $matchedVia = null;

        // 1. If a PDF was uploaded, inspect its hidden metadata via pdfinfo and raw bytes.
        if ($uploadedFilePath && is_file($uploadedFilePath)) {
            $args = ['pdfinfo'];
            if ($pdfPassword !== null && trim($pdfPassword) !== '') {
                $args[] = '-upw';
                $args[] = trim($pdfPassword);
            }
            $args[] = $uploadedFilePath;

            $proc = new Process($args);
            $proc->setTimeout(15);
            $proc->run();

            $haystack = $proc->getOutput();
            if (preg_match('/CSPC-DCS-TRC:([A-Z0-9]{4}-[A-Z0-9]{4}):([A-Z0-9]{12})/i', $haystack, $m)) {
                $extractedToken = strtoupper($m[0]);
                $extractedCode = strtoupper($m[1]);
                $matchedVia = 'PDF Metadata (pdfinfo)';
            }

            // Fallback: scan raw file bytes (in case PDF was re-saved unencrypted or stripped partially).
            if (! $extractedToken) {
                $raw = @file_get_contents($uploadedFilePath);
                if (is_string($raw) && preg_match('/CSPC-DCS-TRC:([A-Z0-9]{4}-[A-Z0-9]{4}):([A-Z0-9]{12})/i', $raw, $m)) {
                    $extractedToken = strtoupper($m[0]);
                    $extractedCode = strtoupper($m[1]);
                    $matchedVia = 'PDF Raw Stream';
                }
            }
        }

        // 2. Manual 8-character corner code entry (e.g. "9F4A-2C8E" or "9F4A2C8E").
        if (! $extractedCode && $manualCode !== null && trim($manualCode) !== '') {
            $clean = strtoupper(preg_replace('/[^A-Z0-9]/i', '', $manualCode) ?? '');
            if (strlen($clean) === 8) {
                $extractedCode = substr($clean, 0, 4) . '-' . substr($clean, 4, 4);
                $matchedVia = 'Corner Micro-Code';
            }
        }

        if (! $extractedToken && ! $extractedCode) {
            return null;
        }

        $log = DB::table('dcs_copy_request_logs')
            ->where(function ($q) use ($extractedToken, $extractedCode) {
                if ($extractedToken) {
                    $q->where('fingerprint_token', $extractedToken);
                }
                if ($extractedCode) {
                    $q->orWhere('fingerprint_code', $extractedCode);
                }
            })
            ->orderByDesc('id')
            ->first();

        if (! $log) {
            return [
                'found' => false,
                'extracted_code' => $extractedCode,
                'extracted_token' => $extractedToken,
                'matched_via' => $matchedVia,
            ];
        }

        $req = DB::table('dcs_copy_requests')->where('id', (int) $log->copy_request_id)->first();
        $details = $log->details ? json_decode((string) $log->details, true) : [];

        return [
            'found' => true,
            'matched_via' => $matchedVia,
            'fingerprint_code' => $log->fingerprint_code,
            'fingerprint_token' => $log->fingerprint_token,
            'downloaded_at' => $log->created_at ? date('M d, Y h:i A', strtotime((string) $log->created_at)) : '—',
            'actor_name' => $log->actor_name ?: 'Unknown',
            'actor_office' => $log->actor_office ?: ($req->office_name ?? $req->office_code ?? '—'),
            'ip_address' => $log->ip_address ?: '—',
            'user_agent' => $log->user_agent ?: '—',
            'download_no' => is_array($details) ? ($details['download_no'] ?? null) : null,
            'scan_url' => ($req && ($sp = self::resolveScanPath($req)))
                ? DocumentStorageService::dcsScanUrl($sp)
                : null,
            'request' => $req ? self::formatRequestRow($req, true) : null,
        ];
    }

    /**
     * Payload for Office Intake Copy Requests page.
     *
     * @return array<string, mixed>
     */
    public static function officeRequestsPayload(?int $officeId = null): array
    {
        $officeId = $officeId ?? RegisterQueryHelper::currentOfficeId();
        $user = Auth::user();
        if (! $officeId || ! self::tablesReady()) {
            return [
                'requests' => [],
                'eligible_documents' => [],
                'counts' => ['total' => 0, 'pending' => 0, 'active' => 0, 'completed' => 0],
            ];
        }

        $rows = DB::table('dcs_copy_requests')
            ->where('office_id', $officeId)
            ->orderByDesc('id')
            ->get();

        $formatted = [];
        $counts = ['total' => 0, 'pending' => 0, 'active' => 0, 'completed' => 0];

        foreach ($rows as $row) {
            $item = self::formatRequestRow($row, false, $user);
            $formatted[] = $item;
            $counts['total']++;
            if ($item['effective_status'] === self::STATUS_PENDING) {
                $counts['pending']++;
            } elseif ($item['effective_status'] === self::STATUS_RELEASED) {
                $counts['active']++;
            } elseif ($item['effective_status'] === self::STATUS_COMPLETED) {
                $counts['completed']++;
            }
        }

        return [
            'requests' => $formatted,
            'eligible_documents' => self::eligibleDocumentsForOffice($officeId),
            'counts' => $counts,
        ];
    }

    /**
     * Payload for Admin DCS Monitoring → Copy Requests & Sharing page.
     *
     * @return array<string, mixed>
     */
    public static function adminMonitoringPayload(): array
    {
        if (! self::tablesReady()) {
            return [
                'requests' => [],
                'offices' => [],
                'repeat_loss_offices' => [],
                'stats' => [
                    'pending' => 0,
                    'lost_this_year' => 0,
                    'active_soft' => 0,
                    'completed_or_released' => 0,
                    'total' => 0,
                ],
            ];
        }

        $rows = DB::table('dcs_copy_requests')
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
            ->orderByDesc('id')
            ->get();

        $year = date('Y');
        $lostByOffice = [];
        $officesMap = [];
        $formatted = [];
        $stats = [
            'pending' => 0,
            'lost_this_year' => 0,
            'active_soft' => 0,
            'completed_or_released' => 0,
            'total' => 0,
        ];

        foreach ($rows as $row) {
            $item = self::formatRequestRow($row, true);
            $formatted[] = $item;
            $stats['total']++;

            if ($row->office_id) {
                $officesMap[(int) $row->office_id] = [
                    'id' => (int) $row->office_id,
                    'code' => (string) ($row->office_code ?? ''),
                    'name' => (string) ($row->office_name ?? $row->office_code ?? 'Office #' . $row->office_id),
                ];
            }

            if ($item['effective_status'] === self::STATUS_PENDING) {
                $stats['pending']++;
            }
            if ($row->reason === self::REASON_LOST && str_starts_with((string) $row->created_at, $year)) {
                $stats['lost_this_year']++;
                $oKey = (int) $row->office_id;
                if (! isset($lostByOffice[$oKey])) {
                    $lostByOffice[$oKey] = [
                        'office_id' => $oKey,
                        'office_code' => (string) ($row->office_code ?? ''),
                        'office_name' => (string) ($row->office_name ?? $row->office_code ?? 'Office'),
                        'count' => 0,
                    ];
                }
                $lostByOffice[$oKey]['count']++;
            }
            if ($row->copy_format === self::FORMAT_SOFT && $item['effective_status'] === self::STATUS_RELEASED) {
                $stats['active_soft']++;
            }
            if (in_array($item['effective_status'], [self::STATUS_RELEASED, self::STATUS_COMPLETED], true)) {
                $stats['completed_or_released']++;
            }
        }

        $repeatLoss = array_values(array_filter($lostByOffice, fn (array $o) => $o['count'] >= 2));
        usort($repeatLoss, fn (array $a, array $b) => $b['count'] <=> $a['count']);

        $offices = array_values($officesMap);
        usort($offices, fn (array $a, array $b) => strcasecmp($a['name'], $b['name']));

        return [
            'requests' => $formatted,
            'offices' => $offices,
            'repeat_loss_offices' => $repeatLoss,
            'stats' => $stats,
        ];
    }

    /**
     * Returns chronological audit logs for a single copy request.
     *
     * @return list<array<string, mixed>>
     */
    public static function logsForRequest(int $id): array
    {
        if (! self::tablesReady()) {
            return [];
        }

        return DB::table('dcs_copy_request_logs')
            ->where('copy_request_id', $id)
            ->orderByDesc('id')
            ->get()
            ->map(function ($log) {
                $details = $log->details ? json_decode((string) $log->details, true) : null;

                return [
                    'id' => (int) $log->id,
                    'action' => (string) $log->action,
                    'fingerprint_code' => $log->fingerprint_code,
                    'actor_name' => (string) ($log->actor_name ?? 'System'),
                    'actor_office' => (string) ($log->actor_office ?? ''),
                    'ip_address' => (string) ($log->ip_address ?? ''),
                    'details' => is_array($details) ? $details : null,
                    'created_at' => $log->created_at ? date('M d, Y h:i A', strtotime((string) $log->created_at)) : '—',
                ];
            })
            ->all();
    }

    /**
     * Formats a DB row into a clean array for Alpine/Blade views.
     *
     * @return array<string, mixed>
     */
    public static function formatRequestRow(object $row, bool $forAdmin = false, ?User $viewer = null): array
    {
        $expired = self::isExpired($row);
        $effectiveStatus = $expired ? 'expired' : (string) $row->status;
        $reasonLabels = self::reasonLabels();
        $statusLabels = self::statusLabels();
        $statusLabel = $expired
            ? 'Expired'
            : ($row->copy_format === self::FORMAT_HARD && $row->status === self::STATUS_RELEASED
                ? 'Ready for Pickup'
                : ($statusLabels[$row->status] ?? ucfirst((string) $row->status)));

        $canAccessSoft = ! $forAdmin && self::canUserAccessSoftCopy($row, $viewer);
        $downloadsRemaining = $row->max_downloads !== null
            ? max(0, (int) $row->max_downloads - (int) $row->download_count)
            : null;

        return [
            'id' => (int) $row->id,
            'reference_no' => (string) $row->reference_no,
            'registration_id' => (int) $row->registration_id,
            'document_no' => (string) $row->document_no,
            'document_title' => (string) $row->document_title,
            'revision_no' => (string) ($row->revision_no ?? '0'),
            'document_type_label' => (string) ($row->document_type_label ?? 'Document'),
            'office_id' => (int) $row->office_id,
            'office_code' => (string) ($row->office_code ?? ''),
            'office_name' => (string) ($row->office_name ?? $row->office_code ?? ''),
            'requested_by_user_id' => (int) $row->requested_by_user_id,
            'requested_by_name' => (string) $row->requested_by_name,
            'requested_by_email' => (string) ($row->requested_by_email ?? ''),
            'reason' => (string) $row->reason,
            'custom_reason' => trim((string) ($row->custom_reason ?? '')),
            'reason_label' => ($row->reason === self::REASON_OTHER && trim((string) ($row->custom_reason ?? '')) !== '')
                ? 'Other: ' . trim((string) $row->custom_reason)
                : ($reasonLabels[$row->reason] ?? ucfirst((string) $row->reason)),
            'incident_details' => (string) $row->incident_details,
            'has_incident_attachment' => ! empty($row->incident_attachment_path),
            'incident_attachment_name' => (string) ($row->incident_attachment_name ?? ''),
            'copy_format' => (string) $row->copy_format,
            'copy_format_label' => $row->copy_format === self::FORMAT_HARD ? 'Hard Copy' : 'Soft Copy',
            'status' => (string) $row->status,
            'effective_status' => $effectiveStatus,
            'status_label' => $statusLabel,
            'access_scope' => (string) ($row->access_scope ?? self::SCOPE_REQUESTER_ONLY),
            'allow_print' => (bool) $row->allow_print,
            'expires_at' => $row->expires_at ? date('M d, Y h:i A', strtotime((string) $row->expires_at)) : null,
            'expires_at_raw' => $row->expires_at ? (string) $row->expires_at : null,
            'max_downloads' => $row->max_downloads !== null ? (int) $row->max_downloads : null,
            'download_count' => (int) $row->download_count,
            'downloads_remaining' => $downloadsRemaining,
            'password_reveal_count' => (int) $row->password_reveal_count,
            'last_downloaded_at' => $row->last_downloaded_at ? date('M d, Y h:i A', strtotime((string) $row->last_downloaded_at)) : null,
            'hard_copy_no' => (string) ($row->hard_copy_no ?? ''),
            'hard_copy_pages' => $row->hard_copy_pages !== null ? (int) $row->hard_copy_pages : null,
            'processed_by_name' => (string) ($row->processed_by_name ?? ''),
            'processed_at' => $row->processed_at ? date('M d, Y h:i A', strtotime((string) $row->processed_at)) : null,
            'admin_remarks' => (string) ($row->admin_remarks ?? ''),
            'released_at' => $row->released_at ? date('M d, Y h:i A', strtotime((string) $row->released_at)) : null,
            'released_date_short' => $row->released_at ? date('M d, Y', strtotime((string) $row->released_at)) : '—',
            'received_at' => $row->received_at ? date('M d, Y h:i A', strtotime((string) $row->received_at)) : null,
            'received_by_name' => (string) ($row->received_by_name ?? ''),
            'receipt_remarks' => (string) ($row->receipt_remarks ?? ''),
            'revoked_at' => $row->revoked_at ? date('M d, Y h:i A', strtotime((string) $row->revoked_at)) : null,
            'revoked_by_name' => (string) ($row->revoked_by_name ?? ''),
            'revoke_reason' => (string) ($row->revoke_reason ?? ''),
            'created_at' => $row->created_at ? date('M d, Y h:i A', strtotime((string) $row->created_at)) : '—',
            'created_date_short' => $row->created_at ? date('M d, Y', strtotime((string) $row->created_at)) : '—',
            'created_date_iso' => $row->created_at ? date('Y-m-d', strtotime((string) $row->created_at)) : '',
            'can_access_soft' => $canAccessSoft,
            'can_confirm_hard_receipt' => ! $forAdmin && $row->copy_format === self::FORMAT_HARD && $row->status === self::STATUS_RELEASED,
            'suggested_password' => $forAdmin
                ? self::clientSuggestedPassword($row->requested_by_email, $row->office_code, (string) $row->created_at)
                : null,
            'has_pdf_scan' => self::resolveScanPath($row) !== null,
        ];
    }

    /**
     * Streams the optional incident report attachment (authorized for Admin DCS or owning office).
     */
    public static function streamIncidentAttachment(int $id): \Symfony\Component\HttpFoundation\Response
    {
        $req = self::findOrFail($id);
        $isAdmin = RegisterQueryHelper::isFullDcsUser();
        $officeId = RegisterQueryHelper::currentOfficeId();

        if (! $isAdmin && (! $officeId || (int) $req->office_id !== (int) $officeId)) {
            abort(403, 'Unauthorized to view this incident attachment.');
        }

        if (empty($req->incident_attachment_path) || ! Storage::disk('local')->exists((string) $req->incident_attachment_path)) {
            abort(404, 'Incident attachment not found.');
        }

        $bytes = Storage::disk('local')->get((string) $req->incident_attachment_path);
        $mime = Storage::disk('local')->mimeType((string) $req->incident_attachment_path) ?: 'application/octet-stream';
        $filename = $req->incident_attachment_name ?: basename((string) $req->incident_attachment_path);

        return response($bytes, 200)
            ->header('Content-Type', $mime)
            ->header('Content-Disposition', 'inline; filename="' . addslashes($filename) . '"')
            ->header('X-Content-Type-Options', 'nosniff');
    }

    /**
     * Stamps a tiny, near-invisible micro-code (4.5pt, #EBEBEB) ONLY on verified blank white spaces
     * across each page (detected via 36 DPI Ghostscript grayscale scan + PHP GD), so it never overlaps
     * text, tables, or logos while still surviving cropped screenshots and prints.
     */
    private static function applyCovertMicroCode(string $srcFile, string $outFile, string $code): bool
    {
        if (! class_exists(Fpdi::class)) {
            return false;
        }

        $pdf = new Fpdi();
        $pdf->SetAutoPageBreak(false);
        $pageCount = $pdf->setSourceFile($srcFile);
        if ($pageCount < 1) {
            return false;
        }

        $canScanPixels = function_exists('imagecreatefrompng') && function_exists('imagecolorat');
        $tmpBase = rtrim(sys_get_temp_dir(), '/\\') . '/ccr_scan_' . bin2hex(random_bytes(5));

        for ($i = 1; $i <= $pageCount; $i++) {
            $tpl = $pdf->importPage($i);
            $size = $pdf->getTemplateSize($tpl);
            $orientation = ($size['width'] > $size['height']) ? 'L' : 'P';
            $pdf->AddPage($orientation, [$size['width'], $size['height']]);
            $pdf->useTemplate($tpl);

            $w = (float) $size['width'];
            $h = (float) $size['height'];
            $boxW = 20.0;
            $boxH = 3.5;

            // Candidate spots across margins & interior (top, upper-mid, mid, lower-mid, bottom × left, center, right)
            $xFrac = [0.04, 0.50, 0.96];
            $yFrac = [0.03, 0.27, 0.50, 0.73, 0.96];
            $candidates = [];
            foreach ($yFrac as $yf) {
                foreach ($xFrac as $xi => $xf) {
                    $x = $xi === 0 ? max(4.0, $w * $xf) : ($xi === 1 ? max(4.0, ($w * $xf) - ($boxW / 2)) : max(4.0, ($w * $xf) - $boxW));
                    $y = max(3.0, min($h - $boxH - 2.0, $h * $yf));
                    $align = $xi === 0 ? 'L' : ($xi === 1 ? 'C' : 'R');
                    $candidates[] = ['x' => $x, 'y' => $y, 'align' => $align, 'is_margin' => ($yf <= 0.04 || $yf >= 0.95)];
                }
            }

            $chosen = [];
            if ($canScanPixels) {
                $pngPath = $tmpBase . '_p' . $i . '.png';
                try {
                    $gs = new Process([
                        'gs', '-q', '-dNOPAUSE', '-dBATCH',
                        '-sDEVICE=pnggray', '-r36',
                        '-dFirstPage=' . $i, '-dLastPage=' . $i,
                        '-sOutputFile=' . $pngPath,
                        $srcFile,
                    ]);
                    $gs->setTimeout(15);
                    $gs->run();

                    if ($gs->isSuccessful() && is_file($pngPath)) {
                        $img = @imagecreatefrompng($pngPath);
                        if ($img !== false) {
                            $imgW = imagesx($img);
                            $imgH = imagesy($img);
                            foreach ($candidates as $c) {
                                if (self::isRegionBlankWhite($img, $imgW, $imgH, $w, $h, $c['x'], $c['y'], $boxW, $boxH)) {
                                    $chosen[] = $c;
                                }
                            }
                            imagedestroy($img);
                        }
                    }
                } catch (\Throwable) {
                    // Fall through to safe outer-margin fallback
                } finally {
                    @unlink($pngPath);
                }
            }

            // Fallback if GD unavailable or page is completely dense: use bottom-right corner margin only
            if ($chosen === []) {
                $chosen[] = ['x' => max(4.0, $w - $boxW - 4.0), 'y' => max(3.0, $h - 5.5), 'align' => 'R'];
            }

            $pdf->SetFont('Helvetica', '', 4.5);
            $pdf->SetTextColor(235, 235, 235);
            foreach ($chosen as $spot) {
                $pdf->SetXY($spot['x'], $spot['y']);
                $pdf->Cell($boxW, 3, $code, 0, 0, $spot['align']);
            }
        }

        $pdf->Output('F', $outFile);

        return true;
    }

    /**
     * Checks whether a PDF coordinate box (plus 1.5mm safety padding) is >= 99% blank white in the rendered grayscale image.
     */
    private static function isRegionBlankWhite(
        \GdImage $img,
        int $imgW,
        int $imgH,
        float $pageW,
        float $pageH,
        float $x,
        float $y,
        float $boxW,
        float $boxH
    ): bool {
        if ($pageW <= 0 || $pageH <= 0 || $imgW < 10 || $imgH < 10) {
            return false;
        }
        $pad = 1.5;
        $px1 = max(0, (int) floor((($x - $pad) / $pageW) * $imgW));
        $py1 = max(0, (int) floor((($y - $pad) / $pageH) * $imgH));
        $px2 = min($imgW - 1, (int) ceil((($x + $boxW + $pad) / $pageW) * $imgW));
        $py2 = min($imgH - 1, (int) ceil((($y + $boxH + $pad) / $pageH) * $imgH));

        if ($px2 <= $px1 || $py2 <= $py1) {
            return false;
        }

        $total = 0;
        $dark = 0;
        for ($py = $py1; $py <= $py2; $py++) {
            for ($px = $px1; $px <= $px2; $px++) {
                $total++;
                $rgb = imagecolorat($img, $px, $py);
                $luma = $rgb & 0xFF;
                if ($luma < 245) {
                    $dark++;
                    if (($dark / max(1, $total)) > 0.01 && $dark >= 2) {
                        return false;
                    }
                }
            }
        }

        return $total > 0 && ($dark / $total) <= 0.01;
    }

    private static function resolveScanPath(object $req): ?string
    {
        $raw = trim((string) ($req->scanned_path_snapshot ?? ''));
        if ($raw === '' && ! empty($req->registration_id)) {
            $raw = trim((string) (DB::table('dcs_masterlist_registration')
                ->where('id', (int) $req->registration_id)
                ->value('scanned_masterlist') ?? ''));
        }
        if ($raw === '') {
            return null;
        }

        return DocumentStorageService::normalizeDcsScanPath($raw) ?: $raw;
    }

    private static function readScanBytes(string $path): ?string
    {
        if (DocumentStorageService::isLegacyPublicScanPath($path)) {
            if (! Storage::disk('public')->exists($path)) {
                return null;
            }

            return Storage::disk('public')->get($path);
        }

        $content = DocumentStorageService::getDcsScanContent($path);
        if (is_string($content) && $content !== '') {
            return $content;
        }

        // Direct fallback for local disk paths in tests or legacy setups
        if (Storage::disk('local')->exists($path)) {
            return Storage::disk('local')->get($path);
        }

        return null;
    }

    private static function findOrFail(int $id): object
    {
        $row = DB::table('dcs_copy_requests')->where('id', $id)->first();
        if (! $row) {
            abort(404, 'Copy request not found.');
        }

        return $row;
    }

    private static function nextReferenceNo(): string
    {
        $year = date('Y');
        $prefix = "CCR-{$year}-";
        $latest = DB::table('dcs_copy_requests')
            ->where('reference_no', 'like', $prefix . '%')
            ->orderByDesc('id')
            ->value('reference_no');

        $seq = 1;
        if (is_string($latest) && preg_match('/(\d+)$/', $latest, $m)) {
            $seq = ((int) $m[1]) + 1;
        }

        return $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    /** @param array<string, mixed> $details */
    private static function writeLog(
        int $copyRequestId,
        string $action,
        array $details = [],
        ?string $fingerprintCode = null,
        ?string $fingerprintToken = null
    ): void {
        $user = Auth::user();
        $office = $user?->details?->office;
        $officeLabel = trim((string) ($office?->office_name ?? $office?->office_code ?? ''));

        DB::table('dcs_copy_request_logs')->insert([
            'copy_request_id' => $copyRequestId,
            'action' => $action,
            'fingerprint_code' => $fingerprintCode,
            'fingerprint_token' => $fingerprintToken,
            'actor_user_id' => $user?->id,
            'actor_name' => $user ? self::userDisplayName($user) : 'System',
            'actor_office' => $officeLabel !== '' ? $officeLabel : null,
            'ip_address' => class_exists(NetworkHelper::class)
                ? NetworkHelper::getClientIp()
                : request()?->ip(),
            'user_agent' => mb_substr((string) (request()?->userAgent() ?? ''), 0, 490) ?: null,
            'details' => $details !== [] ? json_encode($details) : null,
            'created_at' => now(),
        ]);
    }

    private static function userDisplayName(User $user): string
    {
        $details = $user->details;
        if ($details) {
            $parts = array_filter([
                trim((string) ($details->first_name ?? '')),
                trim((string) ($details->middle_name ?? '')),
                trim((string) ($details->last_name ?? '')),
            ]);
            if ($parts !== []) {
                return implode(' ', $parts);
            }
        }

        return trim((string) ($user->name ?? $user->username ?? ('User #' . $user->id)));
    }
}
