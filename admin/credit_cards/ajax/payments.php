<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$actionPreview = trim((string) ($_POST['action'] ?? $_GET['action'] ?? ''));
if ($actionPreview !== 'receipt') {
    header('Content-Type: application/json; charset=utf-8');
}

function ccPayJson($success, $message, $extra = [])
{
    echo json_encode(array_merge([
        'success' => (bool) $success,
        'message' => (string) $message,
    ], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isset($_SESSION['role']) || (string) $_SESSION['role'] !== '1') {
    http_response_code(401);
    if ($actionPreview === 'receipt') {
        exit('Session expired. Please sign in again.');
    }
    ccPayJson(false, 'Session expired. Please sign in again.');
}

require_once __DIR__ . '/../../connection.php';
require_once __DIR__ . '/../includes/credit_card_payments_db.php';
require_once __DIR__ . '/../includes/credit_card_notifications_db.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    ccPayJson(false, 'Database connection is unavailable.');
}

if (!ccEnsureCreditCardTables($conn)) {
    ccPayJson(false, 'Could not prepare credit card tables.');
}

$action = trim((string) ($_POST['action'] ?? $_GET['action'] ?? ''));

if ($action === 'save') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        ccPayJson(false, 'Invalid request method.');
    }
    if (!ccCsrfValid($_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        ccPayJson(false, 'Invalid security token. Please refresh the page and try again.');
    }
}

if ($action === 'bootstrap') {
    $cardId = (int) ($_POST['card_id'] ?? $_GET['card_id'] ?? 0);
    $billId = (int) ($_POST['bill_id'] ?? $_GET['bill_id'] ?? 0);
    $bill = $billId > 0 ? ccFindBill($conn, $billId) : null;
    if ($bill && $cardId <= 0) {
        $cardId = (int) $bill['card_id'];
    }
    if ($bill && $cardId > 0 && !ccBillBelongsToCard($conn, $bill, $cardId)) {
        ccPayJson(false, 'The selected bill does not belong to this credit card.');
    }
    ccPayJson(true, 'Payment entry loaded.', [
        'cards' => ccPaymentCardOptions($conn),
        'modes' => ccPaymentModes(),
        'accounts' => ccPaidFromAccountSuggestions($conn),
        'card_id' => $cardId,
        'bill_id' => $bill ? (int) $bill['id'] : 0,
        'bills' => $cardId > 0 ? ccFetchOutstandingBills($conn, $cardId, $billId) : [],
        'bill' => $billId > 0 ? ccPaymentBillSnapshot($conn, $billId) : null,
        'payments' => $billId > 0 ? ccFetchBillPayments($conn, $billId) : [],
        'today' => date('Y-m-d'),
        'today_label' => date('d/m/Y'),
    ]);
}

if ($action === 'bills') {
    $cardId = (int) ($_POST['card_id'] ?? $_GET['card_id'] ?? 0);
    if ($cardId <= 0 || !ccFindCard($conn, $cardId)) {
        ccPayJson(false, 'Please select a valid credit card.');
    }
    ccPayJson(true, 'Outstanding bills loaded.', [
        'bills' => ccFetchOutstandingBills($conn, $cardId),
        'billing_card_id' => (int) ((ccResolveBillingCard($conn, $cardId)['id'] ?? $cardId)),
    ]);
}

if ($action === 'bill') {
    $billId = (int) ($_POST['bill_id'] ?? $_GET['bill_id'] ?? 0);
    $cardId = (int) ($_POST['card_id'] ?? $_GET['card_id'] ?? 0);
    $bill = ccFindBill($conn, $billId);
    if (!$bill) {
        ccPayJson(false, 'Bill not found.');
    }
    if ($cardId > 0 && !ccBillBelongsToCard($conn, $bill, $cardId)) {
        ccPayJson(false, 'The selected bill does not belong to this credit card.');
    }
    $snapshot = ccPaymentBillSnapshot($conn, $billId);
    ccPayJson(true, 'Bill loaded.', [
        'bill' => $snapshot,
        'payments' => ccFetchBillPayments($conn, $billId),
    ]);
}

if ($action === 'receipt') {
    $payment = ccFindPayment($conn, (int) ($_GET['id'] ?? 0));
    $orgId = ccCurrentOrgId();
    $paymentId = (int) ($_GET['id'] ?? 0);
    $stmt = $conn->prepare('SELECT receipt_file, receipt_original_name FROM credit_card_payments WHERE id = ? AND org_id = ? LIMIT 1');
    if (!$stmt || !$payment) {
        http_response_code(404);
        exit('Receipt not found.');
    }
    $stmt->bind_param('ii', $paymentId, $orgId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row || empty($row['receipt_file'])) {
        http_response_code(404);
        exit('Receipt not found.');
    }
    $path = ccReceiptAbsolutePath($row['receipt_file']);
    if (!is_file($path)) {
        http_response_code(404);
        exit('Receipt not found.');
    }
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    $types = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'png' => 'image/png'];
    $downloadName = $row['receipt_original_name'] ?: ('receipt-' . $paymentId . '.' . $ext);
    header('Content-Type: ' . ($types[$ext] ?? 'application/octet-stream'));
    header('Content-Disposition: attachment; filename="' . str_replace('"', '', $downloadName) . '"');
    header('Content-Length: ' . filesize($path));
    header('X-Content-Type-Options: nosniff');
    readfile($path);
    exit;
}

if ($action === 'save') {
    $validated = ccValidatePaymentInput($_POST, $conn);
    if (empty($validated['ok'])) {
        ccPayJson(false, $validated['message'] ?? 'Please check the payment details.');
    }
    $upload = ccValidateReceiptUpload($_FILES['receipt'] ?? ['error' => UPLOAD_ERR_NO_FILE]);
    if (empty($upload['ok'])) {
        ccPayJson(false, $upload['message'] ?? 'The payment receipt is invalid.');
    }
    $saved = ccSaveBillPayment($conn, $validated['data'], $upload);
    if (empty($saved['ok'])) {
        ccPayJson(false, $saved['message'] ?? 'Could not save the payment.');
    }
    $billId = (int) ($saved['payment']['bill_id'] ?? $validated['data']['bill_id']);
    $cardId = (int) $validated['data']['selected_card_id'];
    ccSyncBillReminders($conn, $billId);
    ccPayJson(true, $saved['message'], [
        'duplicate' => !empty($saved['duplicate']),
        'payment' => $saved['payment'],
        'bill' => $saved['bill'],
        'bills' => ccFetchOutstandingBills($conn, $cardId, $billId),
        'payments' => ccFetchBillPayments($conn, $billId),
        'accounts' => ccPaidFromAccountSuggestions($conn),
        'cards' => ccPaymentCardOptions($conn),
    ]);
}

ccPayJson(false, 'Unknown action.');
