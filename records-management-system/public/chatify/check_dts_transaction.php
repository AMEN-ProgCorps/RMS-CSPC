<?php
// =============================================================================
// check_dts_transaction.php — Resolve DTS Transaction Card Details & Office Access
// =============================================================================
// Given one or more DTS transaction IDs / control numbers (from shared `/dts?open=...`
// links in Chatify), returns each transaction's display number, current status,
// and whether it is available to the currently authenticated viewer's office.
// =============================================================================

require_once __DIR__ . '/bootstrap.php';

header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

Auth::require();

$myAccountId = (int) (Auth::accountId() ?? 0);
if ($myAccountId <= 0) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Unauthorized']);
    exit;
}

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
    echo json_encode(['ok' => true, 'transactions' => new stdClass()]);
    exit;
}

function formatDtsStatusLabel(?string $rawStatus): array
{
    $key = strtolower(trim((string) ($rawStatus ?? '')));
    $map = [
        'pending'     => ['Pending', 'pending'],
        'in_progress' => ['In Progress', 'in_progress'],
        'in progress' => ['In Progress', 'in_progress'],
        'ongoing'     => ['Ongoing', 'in_progress'],
        'forwarded'   => ['Forwarded', 'forwarded'],
        'received'    => ['Received', 'received'],
        'completed'   => ['Completed', 'completed'],
        'approved'    => ['Approved', 'completed'],
        'revision'    => ['For Revision', 'revision'],
        'for_revision'=> ['For Revision', 'revision'],
        'returned'    => ['Returned', 'revision'],
        'cancelled'   => ['Cancelled', 'cancelled'],
        'canceled'    => ['Cancelled', 'cancelled'],
        'rejected'    => ['Rejected', 'cancelled'],
    ];

    if (isset($map[$key])) {
        return ['label' => $map[$key][0], 'key' => $map[$key][1]];
    }

    if ($key === '') {
        return ['label' => 'Unknown', 'key' => 'unknown'];
    }

    $pretty = ucwords(str_replace(['_', '-'], ' ', $key));
    return ['label' => $pretty, 'key' => preg_replace('/[^a-z0-9_]/', '_', $key)];
}

try {
    $pdo = Database::getConnection();

    // 1. Resolve viewer's super-admin flag and office_code
    $isSuperAdmin = Auth::isAdmin($myAccountId);
    $userOfficeCode = '';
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

    // Detect optional DTS log / copy-furnished tables once per request
    $logsTable = null;
    try {
        $tblCheck = $pdo->query(
            "SELECT table_name FROM information_schema.tables
             WHERE table_schema = 'public'
               AND table_name IN ('dts_transaction_logs', 'sub_document_tracking_system_logs', 'dts_copy_filled_transaction', 'dts_copy_filled_to_office')"
        );
        $existingTables = $tblCheck ? $tblCheck->fetchAll(PDO::FETCH_COLUMN) : [];
        if (in_array('dts_transaction_logs', $existingTables, true)) {
            $logsTable = 'dts_transaction_logs';
        } elseif (in_array('sub_document_tracking_system_logs', $existingTables, true)) {
            $logsTable = 'sub_document_tracking_system_logs';
        }
        $hasCopyFilled = in_array('dts_copy_filled_transaction', $existingTables, true)
            && in_array('dts_copy_filled_to_office', $existingTables, true);
    } catch (Throwable $e) {
        $logsTable = null;
        $hasCopyFilled = false;
    }

    $results = [];

    $txStmt = $pdo->prepare(
        "SELECT dt.transaction_id, dt.status, dt.current_office, dt.trans_type,
                dtd.control_number, dtd.originated_from, dtd.created_by, dtd.is_active
         FROM dts_transactions dt
         INNER JOIN dts_transaction_details dtd ON dtd.id = dt.transaction_id
         WHERE dt.transaction_id = :id_tx OR dtd.control_number = :id_ctrl
         LIMIT 1"
    );

    $logStmt = $logsTable ? $pdo->prepare(
        "SELECT 1 FROM {$logsTable}
         WHERE transaction_id = :tx_id AND UPPER(TRIM(COALESCE(office_code, ''))) = UPPER(:office_code)
         LIMIT 1"
    ) : null;

    $cfStmt = $hasCopyFilled ? $pdo->prepare(
        "SELECT 1
         FROM dts_copy_filled_transaction cft
         INNER JOIN dts_copy_filled_to_office cfo ON cfo.control_id = cft.assign_offices_id
         WHERE cft.control_num = :ctrl_num AND UPPER(TRIM(COALESCE(cfo.office_code, ''))) = UPPER(:office_code)
         LIMIT 1"
    ) : null;

    foreach ($requestedIds as $reqId) {
        $txStmt->execute([':id_tx' => $reqId, ':id_ctrl' => $reqId]);
        $row = $txStmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            $results[$reqId] = [
                'exists'             => false,
                'available'          => false,
                'transaction_id'     => $reqId,
                'transaction_number' => $reqId,
                'status'             => 'Not Found',
                'status_key'         => 'cancelled',
                'url'                => '/dts?open=' . urlencode($reqId),
            ];
            continue;
        }

        $txId          = trim((string) ($row['transaction_id'] ?? $reqId));
        $controlNumber = trim((string) ($row['control_number'] ?? ''));
        $displayNumber = $controlNumber !== '' ? $controlNumber : $txId;
        $currentOffice = trim((string) ($row['current_office'] ?? ''));
        $originOffice  = trim((string) ($row['originated_from'] ?? ''));
        $createdBy     = (int) ($row['created_by'] ?? 0);
        $isActive      = !in_array($row['is_active'] ?? 1, [false, 0, '0', 'f', 'false'], true);
        $statusInfo    = formatDtsStatusLabel($row['status'] ?? '');

        $available = false;
        if ($isActive) {
            if ($isSuperAdmin) {
                $available = true;
            } elseif ($createdBy > 0 && $createdBy === $myAccountId) {
                $available = true;
            } elseif ($userOfficeCode !== '') {
                $effectiveCurrent = (strcasecmp($currentOffice, 'ORIGIN') === 0) ? $originOffice : $currentOffice;
                if (
                    ($effectiveCurrent !== '' && strcasecmp($effectiveCurrent, $userOfficeCode) === 0) ||
                    ($originOffice !== '' && strcasecmp($originOffice, $userOfficeCode) === 0)
                ) {
                    $available = true;
                }

                if (!$available && $logStmt) {
                    try {
                        $logStmt->execute([':tx_id' => $txId, ':office_code' => $userOfficeCode]);
                        if ($logStmt->fetchColumn()) {
                            $available = true;
                        }
                    } catch (Throwable $e) {
                        // ignore log check failure
                    }
                }

                if (!$available && $cfStmt && $controlNumber !== '') {
                    try {
                        $cfStmt->execute([':ctrl_num' => $controlNumber, ':office_code' => $userOfficeCode]);
                        if ($cfStmt->fetchColumn()) {
                            $available = true;
                        }
                    } catch (Throwable $e) {
                        // ignore copy-filled check failure
                    }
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
            'url'                => '/dts?open=' . urlencode($txId),
        ];
    }

    echo json_encode(['ok' => true, 'transactions' => $results]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Failed to check transaction status']);
}
