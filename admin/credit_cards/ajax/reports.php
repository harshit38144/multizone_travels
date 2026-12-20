<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$actionPreview = trim((string) ($_POST['action'] ?? $_GET['action'] ?? ''));
$downloadActions = ['export_excel', 'export_pdf', 'print'];
if (!in_array($actionPreview, $downloadActions, true)) {
    header('Content-Type: application/json; charset=utf-8');
}

function ccReportJson($success, $message, $extra = [])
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
    ccReportJson(false, 'Session expired. Please sign in again.');
}

require_once __DIR__ . '/../../connection.php';
require_once __DIR__ . '/../includes/credit_card_reports_db.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    ccReportJson(false, 'Database connection is unavailable.');
}
if (!ccEnsureCreditCardTables($conn)) {
    ccReportJson(false, 'Could not prepare credit card tables.');
}
if (!ccCanViewCreditCardReports()) {
    http_response_code(403);
    if (in_array($actionPreview, $downloadActions, true)) {
        exit('You are not authorized to view credit card reports.');
    }
    ccReportJson(false, 'You are not authorized to view credit card reports.');
}

$action = trim((string) ($_POST['action'] ?? $_GET['action'] ?? 'list'));
$source = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET;
$filters = ccReportFiltersFromRequest($source);
$report = ccBuildCreditCardReport($conn, $filters);

if ($action === 'list' || $action === '') {
    ccReportJson(true, 'Report loaded.', [
        'report' => $report,
        'reports' => ccReportCatalog(),
        'cards' => ccLedgerCardOptions($conn),
        'banks' => ccFetchBanks($conn),
        'months' => ccBillMonthOptions(),
        'years' => ccDashboardYearOptions($conn),
        'statuses' => ccReportPaymentStatusOptions(),
    ]);
}

if ($action === 'export_excel') {
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="credit-card-' . preg_replace('/[^a-z0-9_]+/', '-', $filters['report']) . '.xls"');
    echo "\xEF\xBB\xBF";
    echo '<table><tr>';
    foreach (ccReportExportHeaders($report) as $header) {
        echo '<th>' . htmlspecialchars($header, ENT_QUOTES, 'UTF-8') . '</th>';
    }
    echo '</tr>';
    foreach (ccReportExportRows($report) as $row) {
        echo '<tr>';
        foreach ($row as $index => $cell) {
            $value = (string) $cell;
            if ($index === 2 && preg_match('/^\d{4}$/', $value)) {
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
    $pdf = ccBuildCreditCardReportPdf($report);
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="credit-card-' . preg_replace('/[^a-z0-9_]+/', '-', $filters['report']) . '.pdf"');
    header('Content-Length: ' . strlen($pdf));
    header('X-Content-Type-Options: nosniff');
    echo $pdf;
    exit;
}

if ($action === 'print') {
    header('Content-Type: text/html; charset=utf-8');
    echo ccCreditCardReportPrintHtml($report);
    exit;
}

ccReportJson(false, 'Unknown action.');
