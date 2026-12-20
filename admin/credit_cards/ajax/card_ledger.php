<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$actionPreview = trim((string) ($_POST['action'] ?? $_GET['action'] ?? ''));
$downloadActions = ['export_excel', 'export_pdf', 'print'];
if (!in_array($actionPreview, $downloadActions, true)) {
    header('Content-Type: application/json; charset=utf-8');
}

function ccLedgerJson($success, $message, $extra = [])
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
    ccLedgerJson(false, 'Session expired. Please sign in again.');
}

require_once __DIR__ . '/../../connection.php';
require_once __DIR__ . '/../includes/credit_card_ledger_db.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    ccLedgerJson(false, 'Database connection is unavailable.');
}

if (!ccEnsureCreditCardTables($conn)) {
    ccLedgerJson(false, 'Could not prepare credit card tables.');
}

$action = trim((string) ($_POST['action'] ?? $_GET['action'] ?? ''));
$source = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET;
$filters = ccLedgerFiltersFromRequest($source);
$ledger = ccBuildCardLedger($conn, $filters);
$cardLabel = '';
if (!empty($ledger['card'])) {
    $cardLabel = trim(($ledger['card']['card_name'] ?? '') . ' · ' . ($ledger['card']['bank_name'] ?? '') . ' · ' . ($ledger['card']['last4'] ?? ''));
}

if ($action === 'list') {
    ccLedgerJson(true, 'Card ledger loaded.', [
        'entries' => $ledger['entries'],
        'summary' => $ledger['summary'],
        'cards' => ccLedgerCardOptions($conn),
        'years' => $ledger['years'],
        'card_id' => (int) ($filters['card_id'] ?? 0),
        'billing_card_id' => (int) ($ledger['billing_card_id'] ?? 0),
        'filters' => $filters,
    ]);
}

if ($action === 'export_excel') {
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="credit-card-ledger.xls"');
    echo "\xEF\xBB\xBF";
    echo '<table><tr><th colspan="7">' . htmlspecialchars('Card Ledger' . ($cardLabel !== '' ? ' · ' . $cardLabel : ''), ENT_QUOTES, 'UTF-8') . '</th></tr>';
    echo '<tr><td>Opening Balance</td><td>' . htmlspecialchars($ledger['summary']['opening_balance_label'], ENT_QUOTES, 'UTF-8') . '</td>';
    echo '<td>Total Debits</td><td>' . htmlspecialchars($ledger['summary']['total_debits_label'], ENT_QUOTES, 'UTF-8') . '</td>';
    echo '<td>Closing Balance</td><td>' . htmlspecialchars($ledger['summary']['closing_balance_label'], ENT_QUOTES, 'UTF-8') . '</td><td></td></tr>';
    echo '<tr>';
    foreach (ccLedgerExportHeaders() as $header) {
        echo '<th>' . htmlspecialchars($header, ENT_QUOTES, 'UTF-8') . '</th>';
    }
    echo '</tr>';
    foreach (ccLedgerExportRows($ledger['entries']) as $row) {
        echo '<tr>';
        foreach ($row as $cell) {
            echo '<td>' . htmlspecialchars((string) $cell, ENT_QUOTES, 'UTF-8') . '</td>';
        }
        echo '</tr>';
    }
    echo '</table>';
    exit;
}

if ($action === 'export_pdf') {
    $pdf = ccBuildLedgerPdf($ledger['entries'], $ledger['summary'], $cardLabel);
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="credit-card-ledger.pdf"');
    header('Content-Length: ' . strlen($pdf));
    header('X-Content-Type-Options: nosniff');
    echo $pdf;
    exit;
}

if ($action === 'print') {
    header('Content-Type: text/html; charset=utf-8');
    echo ccLedgerPrintHtml($ledger['entries'], $ledger['summary'], $cardLabel);
    exit;
}

ccLedgerJson(false, 'Unknown action.');
