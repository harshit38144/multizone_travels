<?php
/**
 * Administrator-only quotation PDF environment check.
 * Returns capability flags and recent private log lines. No public access.
 */
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../includes/quotation_pdf.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

$probeChrome = isset($_GET['probe']) && (string) $_GET['probe'] === '1';
$report = crmQuotationPdfDiagnostics($probeChrome);

echo json_encode([
    'success' => true,
    'diagnostics' => $report,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
