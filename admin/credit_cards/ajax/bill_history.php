<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$actionPreview = trim((string) ($_POST['action'] ?? $_GET['action'] ?? ''));
$downloadActions = ['export_excel', 'export_pdf', 'print'];
if (!in_array($actionPreview, $downloadActions, true)) {
    header('Content-Type: application/json; charset=utf-8');
}

function ccHistoryJson($success, $message, $extra = [])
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
    ccHistoryJson(false, 'Session expired. Please sign in again.');
}

require_once __DIR__ . '/../../connection.php';
require_once __DIR__ . '/../includes/credit_card_bill_history_db.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    ccHistoryJson(false, 'Database connection is unavailable.');
}

if (!ccEnsureCreditCardTables($conn)) {
    ccHistoryJson(false, 'Could not prepare credit card tables.');
}

$action = trim((string) ($_POST['action'] ?? $_GET['action'] ?? ''));
$source = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET;
$filters = ccHistoryFiltersFromRequest($source);
$allBills = ccFetchHistoryBills($conn);
$bills = ccFilterHistoryBills($allBills, $filters);
$summary = ccHistorySummary($bills);

if ($action === 'list') {
    ccHistoryJson(true, 'Bill history loaded.', [
        'bills' => $bills,
        'summary' => $summary,
        'months' => ccHistoryMonthOptions($allBills),
        'years' => ccHistoryYearOptions($allBills),
        'cards' => ccHistoryCardOptions($conn),
        'banks' => ccFetchBanks($conn),
    ]);
}

if ($action === 'get') {
    $detail = ccHistoryDetail($conn, (int) ($source['id'] ?? 0));
    if (!$detail) {
        ccHistoryJson(false, 'Bill not found.');
    }
    ccHistoryJson(true, 'Bill loaded.', $detail);
}

if ($action === 'export_excel') {
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="credit-card-bill-history.xls"');
    echo "\xEF\xBB\xBF";
    echo '<table><tr>';
    foreach (ccHistoryExportHeaders() as $header) {
        echo '<th>' . htmlspecialchars($header, ENT_QUOTES, 'UTF-8') . '</th>';
    }
    echo '</tr>';
    foreach (ccHistoryExportRows($bills) as $row) {
        echo '<tr>';
        foreach ($row as $index => $cell) {
            $value = (string) $cell;
            if ($index === 2) {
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
    $pdf = ccBuildHistoryPdf($bills, $summary);
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="credit-card-bill-history.pdf"');
    header('Content-Length: ' . strlen($pdf));
    header('X-Content-Type-Options: nosniff');
    echo $pdf;
    exit;
}

if ($action === 'print') {
    header('Content-Type: text/html; charset=utf-8');
    echo ccHistoryPrintHtml($bills, $summary);
    exit;
}

ccHistoryJson(false, 'Unknown action.');
