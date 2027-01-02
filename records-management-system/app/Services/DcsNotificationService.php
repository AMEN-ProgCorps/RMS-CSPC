<?php

/**
 * DCS bell notices (office broadcast + targeted).
 *
 * Creates rows in the notifications tables for Document Control System.
 * Office Intake print-and-sign and received-copy notices are created here.
 * Received-copy deep-links open Distribution/Retrieval with ?doc=.
 *
 * DEBUG MAP:
 *   Office never got print unlock notice → notifyReadyForPrintSign (OfficeIntakeHelper) → this service
 *   Wrong office got the bell            → resolveOfficeCode() / RFIO_OFFICE_CODE vs live RFOIU
 *   Notice missing for limited user      → RegisterQueryHelper::filterBellNotifications
 *   Realtime toast missing               → RealtimePushHelper after insert
 */

namespace App\Services;

use App\Helpers\RealtimePushHelper;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class DcsNotificationService
{
    /** @deprecated Prefer RegisterQueryHelper::rfioNotificationOfficeCode() — live DB may use RFOIU. */
    public const RFIO_OFFICE_CODE = 'RFOIU';

    /**
     * Cache and retrieve Document Control System subsystem ID.
     */
    protected static function getDcsSubsystemId(): int
    {
        static $subsystemId = null;
        if ($subsystemId === null) {
            $subsystemId = DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_subsystems') ? 'sys_subsystems' : 'subsystems')
                ->where('subsystem_name', 'Document Control System')
                ->value('subsystem_id') ?? 1;
        }

        return (int) $subsystemId;
    }

    /**
     * Dispatch a notification to the notification tables for a given office code.
     *
     * DEBUG: missing/wrong bell notice → check here.
     * @param string $officeCode The target office code receiving the notification
     * @param string $message The notification text message
     * @param string|null $redirectUrl Optional URL link when user clicks notification
     * @param int|null $excludeAccountId Actor who should not see this office broadcast
     */
    public static function createNotification(
        string $officeCode,
        string $message,
        ?string $redirectUrl = null,
        ?int $excludeAccountId = null
    ): bool {
        $message = static::fitContent($message);
        $canonical = static::resolveOfficeCode($officeCode);

        if ($canonical === null || $message === '') {
            if (trim($officeCode) !== '' && $message !== '') {
                Log::warning('DcsNotificationService skipped: office_code not in office table', [
                    'office' => trim($officeCode),
                ]);
            }

            return false;
        }

        try {
            $subsystemId = static::getDcsSubsystemId();
            $notifTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_notifications') ? 'sys_notifications' : 'notifications';
            $notifDivTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_notification_div') ? 'sys_notification_div' : 'notification_div';

            $contentId = DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_notif_content') ? 'sys_notif_content' : 'notif_content')->insertGetId([
                'system'       => $subsystemId,
                'content'      => $message,
                'redirect_url' => $redirectUrl ?: '/dcs',
                'created_at'   => now(),
            ]);

            $createdAt = now();
            $notificationId = DB::table($notifTbl)->insertGetId([
                'office'     => $canonical,
                'contents'   => $contentId,
                'created_at' => $createdAt,
            ]);

            // Office broadcasts would otherwise notify the actor of their own action.
            if ($excludeAccountId && $excludeAccountId > 0 && $notificationId) {
                DB::table($notifDivTbl)->updateOrInsert(
                    [
                        'id' => $notificationId,
                        'account_rec' => $excludeAccountId,
                    ],
                    [
                        'is_dismissed' => true,
                        'status' => 'read',
                        'processed_on' => now(),
                    ]
                );
            }

            // Live popout/sound for recipients — DB insert alone only fills the bell list.
            if ($notificationId) {
                RealtimePushHelper::pushSystemNotificationToOffice(
                    $canonical,
                    [
                        'id' => (int) $notificationId,
                        'subsystem_name' => 'Document Control System',
                        'content' => $message,
                        'redirect_url' => $redirectUrl ?: '/dcs',
                        'time' => 'Just now',
                        'created_at' => $createdAt->toIso8601String(),
                    ],
                    $excludeAccountId && $excludeAccountId > 0 ? $excludeAccountId : null
                );
            }

            return true;
        } catch (\Throwable $e) {
            Log::error('DcsNotificationService error: ' . $e->getMessage());

            return false;
        }
    }

    /**
     * sys_notif_content.content is varchar(255). Long titles must not abort the insert.
     */
    protected static function fitContent(string $message): string
    {
        $message = trim(preg_replace('/\s+/u', ' ', $message) ?? '');
        if ($message === '' || mb_strlen($message) <= 255) {
            return $message;
        }

        return rtrim(mb_substr($message, 0, 252)).'…';
    }

    /**
     * Match office_code case-insensitively and return the exact DB value
     * (Postgres FK is case-sensitive — "ACCOUNTING" ≠ "Accounting").
     */
    public static function resolveOfficeCode(?string $officeCode): ?string
    {
        $officeCode = trim((string) $officeCode);
        if ($officeCode === '') {
            return null;
        }

        $officeTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office';

        $exact = DB::table($officeTbl)->where('office_code', $officeCode)->value('office_code');
        if (is_string($exact) && $exact !== '') {
            return $exact;
        }

        $ci = DB::table($officeTbl)
            ->whereRaw('LOWER(office_code) = ?', [strtolower($officeCode)])
            ->value('office_code');

        return is_string($ci) && $ci !== '' ? $ci : null;
    }

    /**
     * Notification: notify document registered.
     *
     * DEBUG: register handoff / claim / intake link issues → check here.
     */
    public static function notifyDocumentRegistered(
        string $officeCode,
        string $registrarName,
        string $docNo,
        int $requestId,
        ?int $revNo = null,
        bool $bypassMute = false
    ): void {
        if (! $bypassMute && DcsGovernanceService::isClientNotificationsMuted()) {
            return;
        }
        $name = static::displayName($registrarName);
        $revLabel = $revNo !== null && $revNo > 0 ? " (Rev {$revNo})" : '';
        $message = "Document {$docNo}{$revLabel} has been registered by {$name}.";
        $url = '/dcs/register/' . $requestId . '/edit';

        static::createNotification($officeCode, $message, $url);
    }

    /**
     * Notify an office that appears on Document Distribution — not the submitter.
     * Limited DCS users only see /dcs/office/* notification links.
     *
     * DEBUG: missing/wrong bell notice → check here.
     */
    public static function notifyDocumentDistributed(
        string $officeCode,
        string $docNo,
        ?string $docTitle = null,
        ?int $revNo = null,
        ?int $excludeAccountId = null,
        bool $bypassMute = false
    ): void {
        if (! $bypassMute && DcsGovernanceService::isClientNotificationsMuted()) {
            return;
        }
        $docNo = trim($docNo);
        $title = trim((string) $docTitle);
        // Placeholder / request codes are not real document numbers — omit them.
        if ($docNo !== '' && preg_match('/^(DCS-)?REQ-\d+$/i', $docNo)) {
            $docNo = '';
        }
        $revSuffix = $revNo !== null && $revNo > 0 ? ", Rev {$revNo}" : '';

        if ($title !== '' && $docNo !== '') {
            $message = "You have an incoming documented information: \"{$title}\" ({$docNo}{$revSuffix}).";
        } elseif ($title !== '') {
            $revLabel = $revNo !== null && $revNo > 0 ? " (Rev {$revNo})" : '';
            $message = "You have an incoming documented information: \"{$title}\"{$revLabel}.";
        } elseif ($docNo !== '') {
            $revLabel = $revNo !== null && $revNo > 0 ? " (Rev {$revNo})" : '';
            $message = "You have an incoming documented information: {$docNo}{$revLabel}.";
        } else {
            $message = 'You have an incoming documented information.';
        }

        $url = '/dcs/office/incoming';
        if ($docNo !== '') {
            $url .= '?doc=' . rawurlencode($docNo);
        }

        static::createNotification($officeCode, $message, $url, $excludeAccountId);
    }

    /**
     * Notification: notify appraisal still waiting.
     *
     * DEBUG: missing/wrong bell notice → check here.
     */
    public static function notifyAppraisalStillWaiting(string $officeCode, string $docNo, ?string $docTitle = null): void
    {
        $docNo = trim($docNo);
        $title = trim((string) $docTitle);
        $label = $title !== '' && $docNo !== ''
            ? "\"{$title}\" ({$docNo})"
            : ($title !== '' ? "\"{$title}\"" : $docNo);
        $message = "Appraisal is still waiting for {$label}. It stays on Incoming until you create the record.";
        $url = '/dcs/office/incoming' . ($docNo !== '' ? '?doc=' . rawurlencode($docNo) : '');

        static::createNotification($officeCode, $message, $url);
    }

    /**
     * Notification: notify office document received.
     *
     * DEBUG: missing/wrong bell notice → check here.
     */
    public static function notifyOfficeDocumentReceived(
        string $officeCode,
        string $receiverName,
        string $docTitle,
        ?string $docNo = null,
        ?int $receiverAccountId = null
    ): void {
        $name = static::displayName($receiverName);
        $title = trim($docTitle);
        $docNo = trim((string) $docNo);
        $label = $title !== '' ? "\"{$title}\"" : ($docNo !== '' ? $docNo : 'the document');
        $message = "{$name} marked incoming document {$label} as received.";
        $url = '/dcs/office/documents';
        if ($receiverAccountId && $receiverAccountId > 0) {
            $url .= '?ack_by=' . $receiverAccountId;
        }

        // Exclude the person who marked it received — they already know.
        static::createNotification(
            $officeCode,
            $message,
            $url,
            $receiverAccountId && $receiverAccountId > 0 ? $receiverAccountId : null
        );
    }

    /**
     * Tell Document Controllers / RFIU that a distribution office received a controlled document.
     *
     * DEBUG: missing/wrong bell notice → check here.
     */
    public static function notifyAdminOfficeReceivedDocument(
        string $receivingOfficeName,
        string $receiverName,
        string $docTitle,
        ?string $docNo = null,
        ?int $requestId = null,
        ?int $revNo = null
    ): void {
        $office = trim($receivingOfficeName) !== '' ? trim($receivingOfficeName) : 'An office';
        $name = static::displayName($receiverName);
        $title = trim($docTitle);
        $docNo = trim((string) $docNo);
        $revSuffix = $revNo !== null && $revNo > 0 ? ", Rev {$revNo}" : '';

        if ($title !== '' && $docNo !== '') {
            $label = "\"{$title}\" ({$docNo}{$revSuffix})";
        } elseif ($title !== '') {
            $label = "\"{$title}\"{$revSuffix}";
        } elseif ($docNo !== '') {
            $label = "{$docNo}{$revSuffix}";
        } else {
            $label = 'a controlled document';
        }

        $message = "{$office} received {$label}"
            . ($name !== '' && strcasecmp($name, 'User') !== 0 ? " (marked by {$name})" : '')
            . '.';

        $url = $requestId && $requestId > 0
            ? '/dcs/monitoring/distribution-retrieval?doc=' . $requestId
            : '/dcs/monitoring/distribution-retrieval';

        $adminOffice = \App\Helpers\RegisterQueryHelper::rfioNotificationOfficeCode();
        static::createNotification($adminOffice, $message, $url);
    }

    /**
     * Notification: notify office drf submitted.
     *
     * DEBUG: missing/wrong bell notice → check here.
     */
    public static function notifyOfficeDrfSubmitted(
        string $targetOfficeCode,
        string $submitterName,
        string $drfNo,
        string $title,
        int $drfId
    ): void {
        $name = static::displayName($submitterName);
        $number = trim($drfNo) !== '' ? ' ' . trim($drfNo) : '';
        $label = trim($title) !== '' ? ": {$title}" : '';
        $message = "New Document Request Form{$number}{$label} was submitted by {$name} and is ready for RFIU checking.";
        $url = '/dcs/register/requests/drf/' . $drfId;

        static::createNotification($targetOfficeCode, $message, $url);
    }

    /**
     * Notification: notify office dcn submitted.
     *
     * DEBUG: missing/wrong bell notice → check here.
     */
    public static function notifyOfficeDcnSubmitted(
        string $targetOfficeCode,
        string $submitterName,
        string $dcnNo,
        string $docNo,
        int $dcnId
    ): void {
        $name = static::displayName($submitterName);
        $number = trim($dcnNo) !== '' ? ' ' . trim($dcnNo) : '';
        $docLabel = trim($docNo) !== '' ? " for document {$docNo}" : '';
        $message = "New Document Change Notice{$number}{$docLabel} was submitted by {$name} and is ready for RFIU checking.";
        $url = '/dcs/register/requests/dcn/' . $dcnId;

        static::createNotification($targetOfficeCode, $message, $url);
    }

    /**
     * One notice for a DCN that was saved together with its DRF.
     * The link opens the DCN review, which also shows the linked DRF.
     *
     * DEBUG: missing/wrong bell notice → check here.
     */
    public static function notifyOfficeDcnWithDrfSubmitted(
        string $targetOfficeCode,
        string $submitterName,
        string $docNo,
        string $title,
        int $dcnId
    ): void {
        $name = static::displayName($submitterName);
        $docLabel = trim($docNo) !== '' ? ' for document ' . trim($docNo) : '';
        $titleLabel = trim($title) !== '' ? ': ' . trim($title) : '';
        $message = "New Document Change Notice and Document Request Form{$docLabel}{$titleLabel} was submitted by {$name} and is ready for RFIU checking.";
        $url = '/dcs/register/requests/dcn/' . $dcnId;

        static::createNotification($targetOfficeCode, $message, $url);
    }

    /**
     * Notification: notify office intake resubmitted.
     *
     * DEBUG: register handoff / claim / intake link issues → check here.
     */
    public static function notifyOfficeIntakeResubmitted(
        string $targetOfficeCode,
        string $submitterName,
        string $type,
        int $intakeId,
        string $title = ''
    ): void {
        $name = static::displayName($submitterName);
        $type = strtolower($type);
        $formLabel = $type === 'dcn' ? 'Document Change Notice' : 'Document Request Form';
        $label = trim($title) !== '' ? ": {$title}" : '';
        $message = "Updated {$formLabel}{$label} was resubmitted by {$name} after RFIU correction and is ready for review.";
        $url = '/dcs/register/requests/' . ($type === 'dcn' ? 'dcn' : 'drf') . '/' . $intakeId;

        static::createNotification($targetOfficeCode, $message, $url);
    }

    public static function notifyFormLogbookSubmitted(
        string $targetOfficeCode,
        string $submitterName,
        string $kindLabel,
        string $title,
        int $requestId
    ): void {
        $name = static::displayName($submitterName);
        $label = trim($title) !== '' ? ": {$title}" : '';
        $message = "New {$kindLabel} Registration Request{$label} was submitted by {$name} and is ready for review.";
        $url = '/dcs/register/requests/form-request/' . $requestId;

        static::createNotification($targetOfficeCode, $message, $url);
    }

    public static function notifyFormLogbookResubmitted(
        string $targetOfficeCode,
        string $submitterName,
        string $kindLabel,
        string $title,
        int $requestId
    ): void {
        $name = static::displayName($submitterName);
        $label = trim($title) !== '' ? ": {$title}" : '';
        $message = "Updated {$kindLabel} Registration Request{$label} was resubmitted by {$name} and is ready for review.";
        $url = '/dcs/register/requests/form-request/' . $requestId;

        static::createNotification($targetOfficeCode, $message, $url);
    }

    public static function notifyFormLogbookRemarks(
        string $targetOfficeCode,
        string $kindLabel,
        string $title,
        string $remarks,
        int $requestId
    ): void {
        $label = trim($title) !== '' ? " \"{$title}\"" : '';
        $note = trim($remarks) !== '' ? ' Remarks: ' . mb_substr(trim($remarks), 0, 180) : '';
        $message = "Document Controller sent remarks on your {$kindLabel} Registration Request{$label}.{$note}";
        $url = '/dcs/office/form-requests/' . $requestId;

        static::createNotification($targetOfficeCode, $message, $url);
    }

    public static function notifyFormLogbookApproved(
        string $targetOfficeCode,
        string $kindLabel,
        string $title,
        string $remarks,
        int $requestId
    ): void {
        $label = trim($title) !== '' ? " \"{$title}\"" : '';
        $note = trim($remarks) !== '' ? ' Note: ' . mb_substr(trim($remarks), 0, 180) : '';
        $message = "Your {$kindLabel} Registration Request{$label} has been approved by the Document Controller.{$note}";
        $url = '/dcs/office/form-requests/' . $requestId;

        static::createNotification($targetOfficeCode, $message, $url);
    }

    /**
     * RFIU approved the electronic submission — tell the office to print, sign, and bring the hard copy.
     *
     * DEBUG: print locked/unlocked wrongly → check rfio_print_notified_at logic here.
     */
    public static function notifyOfficeIntakeReadyForPrintSign(
        string $targetOfficeCode,
        string $type,
        int $intakeId,
        string $title = '',
        string $remarks = ''
    ): bool {
        $type = strtolower($type);
        $formLabel = $type === 'dcn' ? 'Document Change Notice' : 'Document Request Form';
        $label = trim($title) !== '' ? " \"{$title}\"" : '';
        $remarksText = trim($remarks);
        $remarksSuffix = $remarksText !== '' ? ' Remarks: ' . $remarksText : '';
        $message = "Your {$formLabel}{$label} has been reviewed and is correct. "
            . 'You can now print and sign the request, then bring the signed hard copy to the Records Office for further processing.'
            . $remarksSuffix;
        $url = '/dcs/office/' . ($type === 'dcn' ? 'dcn' : 'drf') . '/' . $intakeId;

        return static::createNotification($targetOfficeCode, $message, $url);
    }

    /**
     * Notifies the submitting office when Admin approves or rejects a non-originating DCN revision.
     */
    public static function notifyOfficeNonOriginatingRevisionDecision(
        string $targetOfficeCode,
        int $dcnId,
        bool $approved,
        string $title = '',
        string $reason = ''
    ): bool {
        $label = trim($title) !== '' ? " \"{$title}\"" : " #{$dcnId}";
        if ($approved) {
            $message = "Your non-originating Document Change Notice{$label} was approved by Admin. "
                . 'RFIU can now review it and unlock print & sign.';
        } else {
            $reasonText = trim($reason) !== '' ? ' Reason: ' . trim($reason) : '';
            $message = "Your non-originating Document Change Notice{$label} was rejected by Admin.{$reasonText}";
        }
        $url = '/dcs/office/dcn/' . $dcnId;

        return static::createNotification($targetOfficeCode, $message, $url);
    }

    /**
     * One print-and-sign notice when a paired DCN and DRF are both confirmed.
     *
     * DEBUG: print locked/unlocked wrongly → check rfio_print_notified_at logic here.
     */
    public static function notifyOfficeIntakePairReadyForPrintSign(
        string $targetOfficeCode,
        int $dcnId,
        int $drfId,
        string $title = '',
        string $remarks = ''
    ): bool {
        $label = trim($title) !== '' ? " \"{$title}\"" : '';
        $remarksText = trim($remarks);
        $remarksSuffix = $remarksText !== '' ? ' Remarks: ' . $remarksText : '';
        $message = "Your Document Change Notice and Document Request Form{$label} have been reviewed and are correct. "
            . 'You can now print and sign both, then bring the signed hard copies to the Records Office for further processing.'
            . $remarksSuffix;
        $url = $dcnId > 0
            ? '/dcs/office/dcn/' . $dcnId
            : '/dcs/office/drf/' . $drfId;

        return static::createNotification($targetOfficeCode, $message, $url);
    }

    /**
     * Remove RFIU office-intake submit notifications for a DRF/DCN once it is registered
     * or returned/resubmitted. Keeps ?registered=1 success notices.
     *
     * DEBUG: register handoff / claim / intake link issues → check here.
     */
    public static function dismissOfficeIntakeNotifications(string $type, int $id): void
    {
        $type = strtolower(trim($type));
        $id = (int) $id;
        if (! in_array($type, ['drf', 'dcn'], true) || $id < 1) {
            return;
        }

        try {
            $notifTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_notifications') ? 'sys_notifications' : 'notifications';
            $notifContentTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_notif_content') ? 'sys_notif_content' : 'notif_content';
            $notifDivTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_notification_div') ? 'sys_notification_div' : 'notification_div';

            $rows = DB::table($notifContentTbl)
                ->whereNotNull('redirect_url')
                ->where('redirect_url', '!=', '')
                ->get(['id', 'redirect_url', 'content']);

            $contentIds = [];
            foreach ($rows as $row) {
                $url = (string) ($row->redirect_url ?? '');
                if ($url === '' || str_contains($url, 'registered=1') || str_contains($url, '/edit')) {
                    continue;
                }

                $parsed = \App\Helpers\OfficeIntakeHelper::parseIntakeNotificationUrl($url);
                if ($parsed && $parsed['type'] === $type && (int) $parsed['id'] === $id) {
                    $contentIds[] = (int) $row->id;
                    continue;
                }

                // Fallback: exact office/request path match (avoid /drf/1 matching /drf/12)
                if (preg_match('#/dcs/(?:office|requests|register/requests)/' . preg_quote($type, '#') . '/' . $id . '(?:/|$|\?)#', $url)) {
                    $contentIds[] = (int) $row->id;
                    continue;
                }

                $content = (string) ($row->content ?? '');
                if (
                    str_contains($content, 'ready for RFIU checking')
                    || str_contains($content, 'ready for RFIU processing')
                    || str_contains($content, 'ready for RFIO processing')
                    && (
                        str_contains($url, '/dcs/office/' . $type . '/' . $id)
                        || str_contains($url, '/dcs/requests/' . $type . '/' . $id)
                        || str_contains($url, '/dcs/register/requests/' . $type . '/' . $id)
                        || (str_contains($url, 'intake=' . $type) && (str_contains($url, 'id=' . $id) || str_contains($url, 'intake_id=' . $id)))
                    )
                ) {
                    $contentIds[] = (int) $row->id;
                }
            }

            $contentIds = array_values(array_unique(array_filter($contentIds)));
            if ($contentIds === []) {
                return;
            }

            $notificationIds = DB::table($notifTbl)
                ->whereIn('contents', $contentIds)
                ->pluck('id')
                ->map(fn ($v) => (int) $v)
                ->all();

            if ($notificationIds !== []) {
                DB::table($notifDivTbl)->whereIn('id', $notificationIds)->delete();
                DB::table($notifTbl)->whereIn('id', $notificationIds)->delete();
            }

            DB::table($notifContentTbl)->whereIn('id', $contentIds)->delete();
        } catch (\Throwable $e) {
            Log::error('DcsNotificationService dismissOfficeIntakeNotifications: ' . $e->getMessage());
        }
    }

    public static function notifyCopyRequestSubmitted(
        string $refNo,
        string $requesterName,
        string $officeLabel,
        string $docNo,
        string $reasonLabel,
        string $format
    ): void {
        $name = static::displayName($requesterName);
        $fmt = $format === 'hard' ? 'Hard Copy' : 'Soft Copy';
        $message = "New Controlled Copy Request ({$refNo}) for {$docNo} [{$fmt} · {$reasonLabel}] submitted by {$name} ({$officeLabel}).";
        $adminOffice = \App\Helpers\RegisterQueryHelper::rfioNotificationOfficeCode();
        static::createNotification($adminOffice, $message, '/dcs/monitoring/copy-requests');
    }

    public static function notifyCopyRequestHardReceived(
        string $refNo,
        string $receiverName,
        string $officeLabel,
        string $docNo
    ): void {
        $name = static::displayName($receiverName);
        $message = "{$officeLabel} confirmed receipt of replacement Hard Copy {$refNo} for {$docNo} (marked by {$name}).";
        $adminOffice = \App\Helpers\RegisterQueryHelper::rfioNotificationOfficeCode();
        static::createNotification($adminOffice, $message, '/dcs/monitoring/copy-requests');
    }

    public static function notifyCopyRequestApproved(
        string $targetOfficeCode,
        string $refNo,
        string $docNo,
        string $format,
        string $remarks = ''
    ): void {
        $note = trim($remarks) !== '' ? ' Note: ' . mb_substr(trim($remarks), 0, 160) : '';
        $message = $format === 'hard'
            ? "Your Hard Copy request ({$refNo}) for {$docNo} has been approved and is ready for pickup.{$note}"
            : "Your password-protected Soft Copy request ({$refNo}) for {$docNo} is approved. Open Copy Requests to reveal the password and download.{$note}";
        static::createNotification($targetOfficeCode, $message, '/dcs/office/copy-requests');
    }

    public static function notifyCopyRequestRejected(
        string $targetOfficeCode,
        string $refNo,
        string $docNo,
        string $remarks
    ): void {
        $note = trim($remarks) !== '' ? ' Reason: ' . mb_substr(trim($remarks), 0, 180) : '';
        $message = "Your Controlled Copy Request ({$refNo}) for {$docNo} was rejected by the Document Controller.{$note}";
        static::createNotification($targetOfficeCode, $message, '/dcs/office/copy-requests');
    }

    public static function notifyCopyRequestRevoked(
        string $targetOfficeCode,
        string $refNo,
        string $docNo,
        string $reason
    ): void {
        $note = trim($reason) !== '' ? ' Reason: ' . mb_substr(trim($reason), 0, 180) : '';
        $message = "Soft-copy access for Controlled Copy Request ({$refNo} · {$docNo}) has been revoked by the Document Controller.{$note}";
        static::createNotification($targetOfficeCode, $message, '/dcs/office/copy-requests');
    }

    /**
     * Notification: notify document stamped.
     *
     * DEBUG: missing/wrong bell notice → check here.
     */
    public static function notifyDocumentStamped(
        string $officeCode,
        string $stamperName,
        string $docNo,
        int $requestId,
        string $stampLabel
    ): void {
        // Disabled: admin document stamping does not send notifications to client offices.
    }

    /**
     * Helper used for office codes from ids.
     * @return list<string>
     */
    public static function officeCodesFromIds(array $officeIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $officeIds))));
        if ($ids === []) {
            return [];
        }

        return DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office')
            ->whereIn('id', $ids)
            ->whereNotNull('office_code')
            ->where('office_code', '!=', '')
            ->pluck('office_code')
            ->map(fn ($code) => trim((string) $code))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Helper used for display name.
     */
    protected static function displayName(?string $name): string
    {
        $name = trim((string) $name);

        return $name !== '' ? $name : 'A team member';
    }
}
