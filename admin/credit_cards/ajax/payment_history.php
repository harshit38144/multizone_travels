<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$actionPreview = trim((string) ($_POST['action'] ?? $_GET['action'] ?? ''));
$downloadActions = ['export_excel', 'export_pdf', 'print'];
if (!in_array($actionPreview, $downloadActions, true)) {
    header('Content-Type: application/json; charset=utf-8');
}

function ccPayHistJson($success, $message, $extra = [])
{
    echo json_encode(array_merge([
        'success' => (bool) $success,
        'message' => (string) $message,
    ], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isset($_SESSION['role']) || (string) $_SESSION['role'] !== '1') {
    http_response_code(401);
    if (in_array($actionPreview, $downloadActions, true)) {
        exit('Session expired. Please sign in again.');
    }
    ccPayHistJson(false, 'Session expired. Please sign in again.');
}

require_once __DIR__ . '/../../connection.php';
require_once __DIR__ . '/../includes/credit_card_payment_history_db.php';
require_once __DIR__ . '/../includes/credit_card_notifications_db.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    ccPayHistJson(false, 'Database connection is unavailable.');
}

if (!ccEnsureCreditCardTables($conn)) {
    ccPayHistJson(false, 'Could not prepare credit card tables.');
}

$action = trim((string) ($_POST['action'] ?? $_GET['action'] ?? ''));
$writeActions = ['correct', 'reverse'];
if (in_array($action, $writeActions, true)) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        ccPayHistJson(false, 'Invalid request method.');
    }
    if (!ccCsrfValid($_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        ccPayHistJson(false, 'Invalid security token. Please refresh the page and try again.');
    }
    if (!ccCanManagePaymentRecords()) {
        http_response_code(403);
        ccPayHistJson(false, 'You are not authorized to change payment records.');
    }
}

$source = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET;
$filters = ccPaymentHistoryFiltersFromRequest($source);
$allPayments = ccFetchPaymentHistory($conn);
$payments = ccFilterPaymentHistory($allPayments, $filters);
$summary = ccPaymentHistorySummary($payments);

function ccPayHistResponse($conn, $message, $extra = [])
{
    $payments = ccFetchPaymentHistory($conn);
    ccPayHistJson(true, $message, array_merge([
        'payments' => $payments,
        'summary' => ccPaymentHistorySummary($payments),
    ], $extra));
}

if ($action === 'list') {
    ccPayHistJson(true, 'Payment history loaded.', [
        'payments' => $payments,
        'summary' => $summary,
        'cards' => ccHistoryCardOptions($conn),
        'banks' => ccFetchBanks($conn),
        'modes' => ccPaymentModes(),
        'can_manage' => ccCanManagePaymentRecords(),
    ]);
}

if ($action === 'get') {
    $detail = ccPaymentHistoryDetail($conn, (int) ($source['id'] ?? 0));
    if (!$detail) {
        ccPayHistJson(false, 'Payment not found.');
    }
    ccPayHistJson(true, 'Payment loaded.', $detail);
}

if ($action === 'correct') {
    $paymentId = (int) ($_POST['id'] ?? 0);
    $current = ccFindPaymentHistory($conn, $paymentId);
    if (!$current) {
        ccPayHistJson(false, 'Payment not found.');
    }
    $validated = ccValidatePaymentCorrection($_POST, $conn, $current);
    if (empty($validated['ok'])) {
        ccPayHistJson(false, $validated['message'] ?? 'Please check the correction details.');
    }
    $saved = ccCorrectPayment($conn, $paymentId, $validated['data']);
    if (empty($saved['ok'])) {
        ccPayHistJson(false, $saved['message'] ?? 'Could not correct the payment.');
    }
    ccSyncBillReminders($conn, (int) ($saved['bill']['id'] ?? $current['bill_id'] ?? 0));
    ccPayHistResponse($conn, $saved['message'], [
        'payment' => $saved['payment'],
        'bill' => $saved['bill'],
    ]);
}

if ($action === 'reverse') {
    $saved = ccReversePayment($conn, (int) ($_POST['id'] ?? 0), $_POST['reason'] ?? $_POST['reversal_reason'] ?? '');
    if (empty($saved['ok'])) {
        ccPayHistJson(false, $saved['message'] ?? 'Could not reverse the payment.');
    }
    ccSyncBillReminders($conn, (int) ($saved['bill']['id'] ?? $saved['payment']['bill_id'] ?? 0));
    ccPayHistResponse($conn, $saved['message'], [
        'payment' => $saved['payment'],
        'bill' => $saved['bill'],
    ]);
}

if ($action === 'export_excel') {
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="credit-card-payment-history.xls"');
    echo "\xEF\xBB\xBF";
    echo '<table><tr>';
    foreach (ccPaymentHistoryExportHeaders() as $header) {
        echo '<th>' . htmlspecialchars($header, ENT_QUOTES, 'UTF-8') . '</th>';
    }
    echo '</tr>';
    foreach (ccPaymentHistoryExportRows($payments) as $row) {
        echo '<tr>';
        foreach ($row as $index => $cell) {
            $value = (string) $cell;
            if ($index === 3) {
                $value = '="' . $value . '"';
            }
            echo '<td>' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '</td>';
        }
        echo '</tr>';
    }
    echo '</table>';
    exit;
}

if ($action === 'export_pdf') {
    $pdf = ccBuildPaymentHistoryPdf($payments, $summary);
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="credit-card-payment-history.pdf"');
    header('Content-Length: ' . strlen($pdf));
    header('X-Content-Type-Options: nosniff');
    echo $pdf;
    exit;
}

if ($action === 'print') {
    header('Content-Type: text/html; charset=utf-8');
    echo ccPaymentHistoryPrintHtml($payments, $summary);
    exit;
}

ccPayHistJson(false, 'Unknown action.');
