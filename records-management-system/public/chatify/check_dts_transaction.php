<?php
// =============================================================================
// check_dts_transaction.php — Fast Batched DTS Transaction Card Resolver
// =============================================================================
// Resolves transaction number, status, and office availability for one or more
// shared `/dts?open=...` links in a single batched roundtrip, releasing the PHP
// session lock immediately so parallel Chatify requests never stall.
// =============================================================================

require_once __DIR__ . '/bootstrap.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

Auth::require();

$myAccountId = (int) (Auth::accountId() ?? 0);
if ($myAccountId <= 0) {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Unauthorized']);
    exit;
}

// Read cached schema/viewer hints from session, then immediately release the
// session lock so concurrent load_dm.php / fetch_users_dm.php calls never block.
$cachedLogsTable     = $_SESSION['_dts_card_logs_table'] ?? null;
$cachedHasCopyFilled = isset($_SESSION['_dts_card_has_cf']) ? (bool) $_SESSION['_dts_card_has_cf'] : null;
$cachedOfficeCode    = isset($_SESSION['_dts_card_office_code']) ? (string) $_SESSION['_dts_card_office_code'] : null;
$cachedOfficeAt      = (int) ($_SESSION['_dts_card_office_at'] ?? 0);
$isSuperAdmin        = Auth::isAdmin($myAccountId);

$rawIds = [];
if (isset($_GET['ids']) && is_string($_GET['ids'])) {
    $rawIds = explode(',', $_GET['ids']);
} elseif (isset($_GET['id']) && is_string($_GET['id'])) {
    $rawIds = [$_GET['id']];
}

$requestedIds = [];
foreach ($rawIds as $raw) {
    $clean = trim(urldecode((string) $raw));
    if ($clean !== '' && !in_array($clean, $requestedIds, true)) {
        $requestedIds[] = $clean;
        if (count($requestedIds) >= 30) {
            break;
        }
    }
}

if (empty($requestedIds)) {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    echo json_encode(['ok' => true, 'transactions' => new stdClass()]);
    exit;
}

function formatDtsStatusLabel(?string $rawStatus): array
{
    $key = strtolower(trim((string) ($rawStatus ?? '')));
    static $map = [
        'pending'      => ['Pending', 'pending', '#2563EB'],
        'in_progress'  => ['In Progress', 'in_progress', '#2563EB'],
        'in progress'  => ['In Progress', 'in_progress', '#2563EB'],
        'ongoing'      => ['Ongoing', 'in_progress', '#2563EB'],
        'forwarded'    => ['Forwarded', 'forwarded', '#2563EB'],
        'received'     => ['Received', 'received', '#2563EB'],
        'completed'    => ['Completed', 'completed', '#33A04B'],
        'approved'     => ['Approved', 'completed', '#33A04B'],
        'revision'     => ['For Revision', 'revision', '#D97706'],
        'for_revision' => ['For Revision', 'revision', '#D97706'],
        'returned'     => ['Returned', 'revision', '#D97706'],
        'cancelled'    => ['Cancelled', 'cancelled', '#DC2626'],
        'canceled'     => ['Cancelled', 'cancelled', '#DC2626'],
        'rejected'     => ['Rejected', 'cancelled', '#DC2626'],
        'drafted'      => ['Drafted', 'drafted', '#6B7280'],
    ];

    if (isset($map[$key])) {
        return ['label' => $map[$key][0], 'key' => $map[$key][1], 'color' => $map[$key][2]];
    }
    if ($key === '') {
        return ['label' => 'Unknown', 'key' => 'unknown', 'color' => '#6B7280'];
    }
    return [
        'label' => ucwords(str_replace(['_', '-'], ' ', $key)),
        'key'   => preg_replace('/[^a-z0-9_]/', '_', $key),
        'color' => '#2563EB',
    ];
}

function formatDtsDocType(?string $rawType): string
{
    $key = strtolower(trim((string) ($rawType ?? '')));
    static $types = [
        'internal'   => 'Internal',
        'external'   => 'External',
        'memorandom' => 'Memorandum',
        'memorandum' => 'Memorandum',
        'others'     => 'Others',
    ];
    if (isset($types[$key])) {
        return $types[$key];
    }
    return $key !== '' ? ucwords(str_replace(['_', '-'], ' ', $key)) : 'N/A';
}

try {
    $pdo = Database::getConnection();

    // Resolve viewer's office_code (cached in session for 5 minutes)
    $now = time();
    $userOfficeCode = '';
    $needSessionUpdate = false;

    if ($cachedOfficeCode !== null && ($now - $cachedOfficeAt) < 300) {
        $userOfficeCode = $cachedOfficeCode;
    } else {
        try {
            $detailsTbl = Database::t('account_details');
            $officeTbl  = Database::t('office');
            $offStmt = $pdo->prepare(
                "SELECT o.office_code
                 FROM {$detailsTbl} ad
                 LEFT JOIN {$officeTbl} o ON o.id = ad.office_id
                 WHERE ad.account_id = :acc_id
                 LIMIT 1"
            );
            $offStmt->execute([':acc_id' => $myAccountId]);
            $offRow = $offStmt->fetch(PDO::FETCH_ASSOC);
            if ($offRow && !empty($offRow['office_code'])) {
                $userOfficeCode = trim((string) $offRow['office_code']);
            }
        } catch (Throwable $e) {
            $userOfficeCode = '';
        }
        $_SESSION['_dts_card_office_code'] = $userOfficeCode;
        $_SESSION['_dts_card_office_at']   = $now;
        $needSessionUpdate = true;
    }

    // Resolve optional DTS table names once per session via O(1) to_regclass()
    if ($cachedLogsTable === null || $cachedHasCopyFilled === null) {
        $logsTable = '';
        $hasCopyFilled = false;
        try {
            $regStmt = $pdo->query(
                "SELECT
                    to_regclass('public.dts_transaction_logs') AS t_logs,
                    to_regclass('public.sub_document_tracking_system_logs') AS t_sub_logs,
                    to_regclass('public.dts_copy_filled_transaction') AS t_cft,
                    to_regclass('public.dts_copy_filled_to_office') AS t_cfo"
            );
            $reg = $regStmt ? $regStmt->fetch(PDO::FETCH_ASSOC) : null;
            if ($reg) {
                if (!empty($reg['t_logs'])) {
                    $logsTable = 'dts_transaction_logs';
                } elseif (!empty($reg['t_sub_logs'])) {
                    $logsTable = 'sub_document_tracking_system_logs';
                }
                $hasCopyFilled = !empty($reg['t_cft']) && !empty($reg['t_cfo']);
            }
        } catch (Throwable $e) {
            $logsTable = '';
            $hasCopyFilled = false;
        }
        $_SESSION['_dts_card_logs_table'] = $logsTable;
        $_SESSION['_dts_card_has_cf']     = $hasCopyFilled;
        $needSessionUpdate = true;
    } else {
        $logsTable     = (string) $cachedLogsTable;
        $hasCopyFilled = (bool) $cachedHasCopyFilled;
    }

    // Release PHP session lock immediately before running the batched DB queries
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    // 1. Single batched lookup for ALL requested transaction IDs / control numbers
    $placeholders = implode(',', array_fill(0, count($requestedIds), '?'));
    $batchSql = "SELECT dt.transaction_id, dt.status, dt.current_office, dt.trans_type,
                        dtd.control_number, dtd.originated_from, dtd.created_by, dtd.is_active,
                        dtd.type AS doc_type, dtd.date_created
                 FROM dts_transactions dt
                 INNER JOIN dts_transaction_details dtd ON dtd.id = dt.transaction_id
                 WHERE dt.transaction_id IN ({$placeholders})
                    OR dtd.control_number IN ({$placeholders})";
    $txStmt = $pdo->prepare($batchSql);
    $txStmt->execute(array_merge($requestedIds, $requestedIds));
    $rows = $txStmt->fetchAll(PDO::FETCH_ASSOC);

    $rowByTxId = [];
    $rowByCtrl = [];
    foreach ($rows as $r) {
        $tid = trim((string) ($r['transaction_id'] ?? ''));
        $ctl = trim((string) ($r['control_number'] ?? ''));
        if ($tid !== '') $rowByTxId[$tid] = $r;
        if ($ctl !== '') $rowByCtrl[$ctl] = $r;
    }

    // Collect only the transactions that actually need a log / copy-filled check
    $txIdsNeedLogCheck = [];
    $ctrlNumsNeedCfCheck = [];
    $matchedRows = [];

    foreach ($requestedIds as $reqId) {
        $row = $rowByTxId[$reqId] ?? ($rowByCtrl[$reqId] ?? null);
        $matchedRows[$reqId] = $row;
        if (!$row) continue;

        $isActive = !in_array($row['is_active'] ?? 1, [false, 0, '0', 'f', 'false'], true);
        if (!$isActive || $isSuperAdmin || $userOfficeCode === '') continue;

        $createdBy     = (int) ($row['created_by'] ?? 0);
        $currentOffice = trim((string) ($row['current_office'] ?? ''));
        $originOffice  = trim((string) ($row['originated_from'] ?? ''));
        $effCurrent    = (strcasecmp($currentOffice, 'ORIGIN') === 0) ? $originOffice : $currentOffice;

        $directMatch = ($createdBy > 0 && $createdBy === $myAccountId)
            || ($effCurrent !== '' && strcasecmp($effCurrent, $userOfficeCode) === 0)
            || ($originOffice !== '' && strcasecmp($originOffice, $userOfficeCode) === 0);

        if (!$directMatch) {
            $tid = trim((string) ($row['transaction_id'] ?? ''));
            $ctl = trim((string) ($row['control_number'] ?? ''));
            if ($tid !== '') $txIdsNeedLogCheck[$tid] = true;
            if ($ctl !== '') $ctrlNumsNeedCfCheck[$ctl] = true;
        }
    }

    // 2. Single batched log check (only if needed)
    $officeInLogs = [];
    if ($logsTable !== '' && !empty($txIdsNeedLogCheck)) {
        try {
            $txList = array_keys($txIdsNeedLogCheck);
            $ph = implode(',', array_fill(0, count($txList), '?'));
            $logStmt = $pdo->prepare(
                "SELECT DISTINCT transaction_id
                 FROM {$logsTable}
                 WHERE transaction_id IN ({$ph})
                   AND UPPER(TRIM(COALESCE(office_code, ''))) = UPPER(?)"
            );
            $logStmt->execute(array_merge($txList, [$userOfficeCode]));
            foreach ($logStmt->fetchAll(PDO::FETCH_COLUMN) as $matchedTxId) {
                $officeInLogs[trim((string) $matchedTxId)] = true;
            }
        } catch (Throwable $e) {
            // ignore optional log table failure
        }
    }

    // 3. Single batched copy-filled check (only if needed)
    $officeInCf = [];
    if ($hasCopyFilled && !empty($ctrlNumsNeedCfCheck)) {
        try {
            $ctlList = array_keys($ctrlNumsNeedCfCheck);
            $ph = implode(',', array_fill(0, count($ctlList), '?'));
            $cfStmt = $pdo->prepare(
                "SELECT DISTINCT cft.control_num
                 FROM dts_copy_filled_transaction cft
                 INNER JOIN dts_copy_filled_to_office cfo ON cfo.control_id = cft.assign_offices_id
                 WHERE cft.control_num IN ({$ph})
                   AND UPPER(TRIM(COALESCE(cfo.office_code, ''))) = UPPER(?)"
            );
            $cfStmt->execute(array_merge($ctlList, [$userOfficeCode]));
            foreach ($cfStmt->fetchAll(PDO::FETCH_COLUMN) as $matchedCtrl) {
                $officeInCf[trim((string) $matchedCtrl)] = true;
            }
        } catch (Throwable $e) {
            // ignore optional copy-filled failure
        }
    }

    // Build response map
    $results = [];
    foreach ($requestedIds as $reqId) {
        $row = $matchedRows[$reqId] ?? null;
        if (!$row) {
            $results[$reqId] = [
                'exists'             => false,
                'available'          => false,
                'transaction_id'     => $reqId,
                'transaction_number' => $reqId,
                'status'             => 'Not Found',
                'status_key'         => 'not_found',
                'status_color'       => '#6B7280',
                'doc_type'           => 'N/A',
                'date_received'      => 'N/A',
                'sender_office'      => 'N/A',
                'current_location'   => 'N/A',
                'url'                => '/dts?open=' . urlencode($reqId),
            ];
            continue;
        }

        $txId          = trim((string) ($row['transaction_id'] ?? $reqId));
        $controlNumber = trim((string) ($row['control_number'] ?? ''));
        $displayNumber = $controlNumber !== '' ? $controlNumber : $txId;
        $currentOffice = trim((string) ($row['current_office'] ?? ''));
        $originOffice  = trim((string) ($row['originated_from'] ?? ''));
        $effCurrent    = (strcasecmp($currentOffice, 'ORIGIN') === 0) ? $originOffice : $currentOffice;
        $createdBy     = (int) ($row['created_by'] ?? 0);
        $isActive      = !in_array($row['is_active'] ?? 1, [false, 0, '0', 'f', 'false'], true);
        $statusInfo    = formatDtsStatusLabel($row['status'] ?? '');
        $docTypeLabel  = formatDtsDocType($row['doc_type'] ?? ($row['trans_type'] ?? ''));
        $dateReceived  = 'N/A';
        if (!empty($row['date_created'])) {
            $ts = strtotime((string) $row['date_created']);
            if ($ts !== false) {
                $dateReceived = date('F j, Y', $ts);
            }
        }

        $available = false;
        if ($isActive) {
            if ($isSuperAdmin || ($createdBy > 0 && $createdBy === $myAccountId)) {
                $available = true;
            } elseif ($userOfficeCode !== '') {
                if (
                    ($effCurrent !== '' && strcasecmp($effCurrent, $userOfficeCode) === 0) ||
                    ($originOffice !== '' && strcasecmp($originOffice, $userOfficeCode) === 0) ||
                    isset($officeInLogs[$txId]) ||
                    ($controlNumber !== '' && isset($officeInCf[$controlNumber]))
                ) {
                    $available = true;
                }
            }
        }

        $results[$reqId] = [
            'exists'             => true,
            'available'          => $available,
            'transaction_id'     => $txId,
            'transaction_number' => $displayNumber,
            'status'             => $statusInfo['label'],
            'status_key'         => $statusInfo['key'],
            'status_color'       => $statusInfo['color'],
            'doc_type'           => $docTypeLabel,
            'date_received'      => $dateReceived,
            'sender_office'      => $originOffice !== '' ? $originOffice : 'N/A',
            'current_location'   => $effCurrent !== '' ? $effCurrent : 'N/A',
            'url'                => '/dts?open=' . urlencode($txId),
        ];
    }

    echo json_encode(['ok' => true, 'transactions' => $results]);
} catch (Throwable $e) {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Failed to check transaction status']);
}
