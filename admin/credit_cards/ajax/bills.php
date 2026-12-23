<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$actionPreview = trim((string) ($_POST['action'] ?? $_GET['action'] ?? ''));
if (!in_array($actionPreview, ['export', 'download'], true)) {
    header('Content-Type: application/json; charset=utf-8');
}

function ccBillJson($success, $message, $extra = [])
{
    echo json_encode(array_merge([
        'success' => (bool) $success,
        'message' => (string) $message,
    ], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isset($_SESSION['role']) || (string) $_SESSION['role'] !== '1') {
    http_response_code(401);
    if (in_array($actionPreview, ['export', 'download'], true)) {
        exit('Session expired. Please sign in again.');
    }
    ccBillJson(false, 'Session expired. Please sign in again.');
}

require_once __DIR__ . '/../../connection.php';
require_once __DIR__ . '/../includes/credit_card_bills_db.php';
require_once __DIR__ . '/../includes/credit_card_notifications_db.php';
require_once __DIR__ . '/../includes/credit_card_bill_ocr.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    ccBillJson(false, 'Database connection is unavailable.');
}

if (!ccEnsureCreditCardTables($conn)) {
    ccBillJson(false, 'Could not prepare credit card tables.');
}

$action = trim((string) ($_POST['action'] ?? $_GET['action'] ?? ''));
$writeActions = ['save', 'delete'];

if (in_array($action, $writeActions, true)) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        ccBillJson(false, 'Invalid request method.');
    }
    if (!ccCsrfValid($_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        ccBillJson(false, 'Invalid security token. Please refresh the page and try again.');
    }
}

function ccBillResponse($conn, $message, $billId = 0)
{
    ccBillJson(true, $message, [
        'bill' => $billId > 0 ? ccFindBill($conn, $billId) : null,
        'bills' => ccFetchBills($conn),
        'summary' => ccBillSummary($conn),
        'cards' => ccBillCardOptions($conn),
    ]);
}

if ($action === 'list') {
    ccBillJson(true, 'Bills loaded.', [
        'bills' => ccFetchBills($conn),
        'summary' => ccBillSummary($conn),
        'cards' => ccBillCardOptions($conn),
        'banks' => ccFetchBanks($conn),
    ]);
}

if ($action === 'get') {
    $bill = ccFindBill($conn, (int) ($_POST['id'] ?? $_GET['id'] ?? 0));
    if (!$bill) {
        ccBillJson(false, 'Bill not found.');
    }
    ccBillJson(true, 'Bill loaded.', ['bill' => $bill, 'cards' => ccBillCardOptions($conn)]);
}

if ($action === 'suggest_dates') {
    $cardId = (int) ($_POST['card_id'] ?? $_GET['card_id'] ?? 0);
    $month = ccParseBillMonth($_POST['bill_month'] ?? $_GET['bill_month'] ?? date('Y-m'));
    $billing = ccResolveBillingCard($conn, $cardId);
    if (!$billing || $month['year'] < 2000) {
        ccBillJson(false, 'Select a card and bill month to suggest dates.');
    }
    $dates = ccSuggestBillDates($month['year'], $month['month'], $billing['statement_day'] ?? null, $billing['due_day'] ?? null);
    ccBillJson(true, 'Dates suggested.', [
        'billing_card_id' => (int) $billing['id'],
        'bill_date' => $dates['bill_date'],
        'due_date' => $dates['due_date'],
        'statement_day' => $billing['statement_day'],
        'due_day' => $billing['due_day'],
    ]);
}

if ($action === 'download') {
    $row = ccFindBillRow($conn, (int) ($_GET['id'] ?? 0));
    if (!$row || empty($row['statement_file'])) {
        http_response_code(404);
        exit('Statement not found.');
    }
    $path = ccStatementAbsolutePath($row['statement_file']);
    if (!is_file($path)) {
        http_response_code(404);
        exit('Statement not found.');
    }
    $downloadName = $row['statement_original_name'] ?: ('statement-' . (int) $row['id'] . '.pdf');
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . str_replace('"', '', $downloadName) . '"');
    header('Content-Length: ' . filesize($path));
    header('X-Content-Type-Options: nosniff');
    readfile($path);
    exit;
}

if ($action === 'export') {
    $bills = ccFetchBills($conn);
    $query = strtolower(trim((string) ($_GET['q'] ?? '')));
    $month = trim((string) ($_GET['month'] ?? ''));
    $bank = trim((string) ($_GET['bank'] ?? ''));
    $status = trim((string) ($_GET['status'] ?? ''));
    $bills = array_values(array_filter($bills, static function ($bill) use ($query, $month, $bank, $status) {
        $hay = strtolower(($bill['card_name'] ?? '') . ' ' . ($bill['last4'] ?? '') . ' ' . ($bill['bank_name'] ?? '') . ' ' . ($bill['bill_month_label'] ?? '') . ' ' . ($bill['status'] ?? '') . ' ' . ($bill['due_status'] ?? ''));
        if ($query !== '' && strpos($hay, $query) === false) {
            return false;
        }
        if ($month !== '' && ($bill['bill_month'] ?? '') !== $month && ($bill['bill_month_label'] ?? '') !== $month) {
            return false;
        }
        if ($bank !== '' && (string) ($bill['bank_name'] ?? '') !== $bank) {
            return false;
        }
        if ($status === 'overdue' && ($bill['due_status'] ?? '') !== 'overdue') {
            return false;
        }
        if ($status !== '' && $status !== 'overdue' && ($bill['status'] ?? '') !== $status) {
            return false;
        }
        return true;
    }));

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="credit-card-bills.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Card Name', 'Last 4 Digits', 'Bank', 'Bill Month', 'Bill Date', 'Due Date', 'Total Bill Amount', 'Minimum Amount Due', 'Paid Amount', 'Pending Amount', 'Payment Status', 'Due Status', 'Reward Points', 'Notes']);
    foreach ($bills as $bill) {
        fputcsv($out, [
            $bill['card_name'],
            '="' . $bill['last4'] . '"',
            $bill['bank_name'],
            $bill['bill_month_label'],
            $bill['bill_date_label'],
            $bill['due_date_label'],
            number_format((float) $bill['statement_amount'], 2, '.', ''),
            number_format((float) $bill['minimum_due'], 2, '.', ''),
            number_format((float) $bill['paid_amount'], 2, '.', ''),
            number_format((float) $bill['pending_amount'], 2, '.', ''),
            $bill['status_label'],
            $bill['due_status_label'],
            $bill['reward_points'],
            $bill['notes'],
        ]);
    }
    fclose($out);
    exit;
}

if ($action === 'save') {
    $id = (int) ($_POST['id'] ?? 0);
    $validated = ccValidateBillInput($_POST, $conn, $id);
    if (empty($validated['ok'])) {
        ccBillJson(false, $validated['message'] ?? 'Please check the bill details.');
    }
    $data = $validated['data'];
    $txnParsed = ccParseBillTransactionsInput($_POST['transactions'] ?? '[]');
    if (empty($txnParsed['ok'])) {
        ccBillJson(false, $txnParsed['message'] ?? 'Please check the account summary transactions.');
    }
    $openingRaw = trim((string) ($_POST['opening_balance'] ?? ''));
    $openingBalance = $openingRaw === '' ? null : ccParseMoney($openingRaw);
    if ($openingRaw !== '' && $openingBalance === null) {
        ccBillJson(false, 'Opening balance must be a valid amount.');
    }
    $upload = ccValidateStatementUpload($_FILES['statement'] ?? ['error' => UPLOAD_ERR_NO_FILE]);
    if (empty($upload['ok'])) {
        ccBillJson(false, $upload['message'] ?? 'The statement file is invalid.');
    }
    $extractToken = trim((string) ($_POST['extract_token'] ?? ''));
    $attachExtracted = !empty($_POST['attach_extracted_pdf']);
    $extractedPdf = null;
    if (!empty($upload['skipped']) && $attachExtracted && $extractToken !== '') {
        $extractedPdf = ccBillOcrPeekPdf($extractToken);
        if (!$extractedPdf) {
            ccBillJson(false, 'The extracted PDF is no longer available. Upload the statement again if you want to attach it.');
        }
    }

    $orgId = ccCurrentOrgId();
    $userId = ccCurrentUserId();
    $notes = $data['notes'] !== null ? (string) $data['notes'] : '';

    if ($id > 0) {
        $before = ccFindBill($conn, $id);
        $row = ccFindBillRow($conn, $id);
        if (!$before || !$row) {
            ccBillJson(false, 'Bill not found.');
        }
        $stmt = $conn->prepare(
            'UPDATE credit_card_bills
             SET card_id = ?, cycle_year = ?, cycle_month = ?, bill_date = ?, due_date = ?,
                 statement_amount = ?, minimum_due = ?, notes = NULLIF(?, \'\'), reward_points = ?, updated_by = ?
             WHERE id = ? AND org_id = ?
             LIMIT 1'
        );
        if (!$stmt) {
            ccBillJson(false, 'Could not update the bill.');
        }
        $stmt->bind_param(
            'iiissddsiiii',
            $data['card_id'],
            $data['cycle_year'],
            $data['cycle_month'],
            $data['bill_date'],
            $data['due_date'],
            $data['statement_amount'],
            $data['minimum_due'],
            $notes,
            $data['reward_points'],
            $userId,
            $id,
            $orgId
        );
        if (!$stmt->execute()) {
            $stmt->close();
            ccBillJson(false, 'Could not update the bill.');
        }
        $stmt->close();

        if (empty($upload['skipped']) || $extractedPdf) {
            $stored = empty($upload['skipped'])
                ? ccStoreStatementFile($id, $upload)
                : ccStoreExtractedStatementFile($id, $extractedPdf);
            if (empty($stored['ok'])) {
                ccBillJson(false, $stored['message'] ?? 'The statement file could not be saved.');
            }
            $fileStmt = $conn->prepare('UPDATE credit_card_bills SET statement_file = ?, statement_original_name = ? WHERE id = ? AND org_id = ? LIMIT 1');
            if ($fileStmt) {
                $fileStmt->bind_param('ssii', $stored['file'], $stored['original_name'], $id, $orgId);
                $fileStmt->execute();
                $fileStmt->close();
            }
            if (!empty($row['statement_file']) && $row['statement_file'] !== $stored['file']) {
                ccDeleteStatementFile($row['statement_file']);
            }
            if ($extractedPdf) {
                ccBillOcrDiscardToken($extractToken);
            }
        }

        if (!ccSaveBillOpeningBalance($conn, $id, $openingBalance) || !ccReplaceBillTransactions($conn, $id, (int) $data['card_id'], $txnParsed['data'])) {
            ccBillJson(false, 'The bill was updated, but account summary transactions could not be saved.');
        }
        ccRefreshBillTotals($conn, $id);
        ccSyncBillRewardPoints($conn, $id, $data['card_id'], $data['reward_points'], $data['bill_date']);
        ccSyncBillReminders($conn, $id);
        $after = ccFindBill($conn, $id);
        ccWriteAuditLog($conn, 'bill', $id, 'update', $before, $after);
        ccBillResponse($conn, 'Monthly bill updated.', $id);
    }

    $paid = 0.00;
    $pending = ccMoney($data['statement_amount']);
    $status = ccBillStatus($data['statement_amount'], $paid, $data['due_date']);
    $stmt = $conn->prepare(
        'INSERT INTO credit_card_bills
            (org_id, card_id, cycle_year, cycle_month, bill_date, due_date, statement_amount, minimum_due,
             paid_amount, pending_amount, status, notes, reward_points, created_by, updated_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULLIF(?, \'\'), ?, ?, ?)'
    );
    if (!$stmt) {
        ccBillJson(false, 'Could not save the bill.');
    }
    $stmt->bind_param(
        'iiiissddddssiii',
        $orgId,
        $data['card_id'],
        $data['cycle_year'],
        $data['cycle_month'],
        $data['bill_date'],
        $data['due_date'],
        $data['statement_amount'],
        $data['minimum_due'],
        $paid,
        $pending,
        $status,
        $notes,
        $data['reward_points'],
        $userId,
        $userId
    );
    if (!$stmt->execute()) {
        $stmt->close();
        if (ccBillCycleExistsForAccount($conn, $data['card_id'], $data['cycle_year'], $data['cycle_month'])) {
            ccBillJson(false, 'A bill already exists for this billing account and billing cycle.');
        }
        ccBillJson(false, 'Could not save the bill.');
    }
    $newId = (int) $stmt->insert_id;
    $stmt->close();

    if (empty($upload['skipped']) || $extractedPdf) {
        $stored = empty($upload['skipped'])
            ? ccStoreStatementFile($newId, $upload)
            : ccStoreExtractedStatementFile($newId, $extractedPdf);
        if (empty($stored['ok'])) {
            $cleanup = $conn->prepare('DELETE FROM credit_card_bills WHERE id = ? AND org_id = ? LIMIT 1');
            if ($cleanup) {
                $cleanup->bind_param('ii', $newId, $orgId);
                $cleanup->execute();
                $cleanup->close();
            }
            ccBillJson(false, $stored['message'] ?? 'The statement file could not be saved.');
        }
        $fileStmt = $conn->prepare('UPDATE credit_card_bills SET statement_file = ?, statement_original_name = ? WHERE id = ? AND org_id = ? LIMIT 1');
        if ($fileStmt) {
            $fileStmt->bind_param('ssii', $stored['file'], $stored['original_name'], $newId, $orgId);
            $fileStmt->execute();
            $fileStmt->close();
        }
        if ($extractedPdf) {
            ccBillOcrDiscardToken($extractToken);
        }
    }

    if (!ccSaveBillOpeningBalance($conn, $newId, $openingBalance) || !ccReplaceBillTransactions($conn, $newId, (int) $data['card_id'], $txnParsed['data'])) {
        ccBillJson(false, 'The bill was saved, but account summary transactions could not be saved.');
    }
    ccRefreshBillTotals($conn, $newId);
    ccSyncBillRewardPoints($conn, $newId, $data['card_id'], $data['reward_points'], $data['bill_date']);
    ccSyncBillReminders($conn, $newId);
    $saved = ccFindBill($conn, $newId);
    ccWriteAuditLog($conn, 'bill', $newId, 'create', null, $saved);
    ccBillResponse($conn, 'Monthly bill saved.', $newId);
}

if ($action === 'delete') {
    $id = (int) ($_POST['id'] ?? 0);
    $before = ccFindBill($conn, $id);
    $row = ccFindBillRow($conn, $id);
    if (!$before || !$row) {
        ccBillJson(false, 'Bill not found.');
    }
    if (ccBillHasLinkedTransactions($conn, $id) || !empty($before['has_transactions'])) {
        ccBillJson(false, 'This bill has linked payments or adjustments and cannot be deleted until those transactions are reversed.');
    }
    $orgId = ccCurrentOrgId();
    $rewardDel = $conn->prepare('DELETE FROM credit_card_rewards WHERE org_id = ? AND bill_id = ?');
    if ($rewardDel) {
        $rewardDel->bind_param('ii', $orgId, $id);
        $rewardDel->execute();
        $rewardDel->close();
    }
    $stmt = $conn->prepare('DELETE FROM credit_card_bills WHERE id = ? AND org_id = ? LIMIT 1');
    if (!$stmt) {
        ccBillJson(false, 'Could not delete the bill.');
    }
    $stmt->bind_param('ii', $id, $orgId);
    if (!$stmt->execute() || $stmt->affected_rows < 1) {
        $stmt->close();
        ccBillJson(false, 'Could not delete the bill.');
    }
    $stmt->close();
    if (!empty($row['statement_file'])) {
        ccDeleteStatementFile($row['statement_file']);
    }
    ccCancelBillReminders($conn, $id);
    ccWriteAuditLog($conn, 'bill', $id, 'delete', $before, null);
    ccBillResponse($conn, 'Monthly bill deleted.');
}

ccBillJson(false, 'Unknown action.');
