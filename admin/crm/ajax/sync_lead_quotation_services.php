<?php
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../includes/lead_db.php';
require_once __DIR__ . '/../includes/lead_quotation_prefill.php';

header('Content-Type: application/json; charset=utf-8');

function syncLeadQuotationServicesJson($success, $message, $extra = [])
{
    echo json_encode(array_merge([
        'success' => (bool) $success,
        'message' => (string) $message,
    ], $extra));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    syncLeadQuotationServicesJson(false, 'Invalid request method.');
}

$leadId = (int) ($_POST['lead_id'] ?? 0);
if ($leadId <= 0) {
    syncLeadQuotationServicesJson(false, 'Invalid lead.');
}

$services = crmLeadSyncQuotationSectionServices($conn, $leadId, [
    'flight' => (int) ($_POST['flight'] ?? 0) === 1,
    'hotel' => (int) ($_POST['hotel'] ?? 0) === 1,
    'sightseeing' => (int) ($_POST['sightseeing'] ?? 0) === 1,
]);

if ($services === null) {
    syncLeadQuotationServicesJson(false, 'Could not update lead services.');
}

syncLeadQuotationServicesJson(true, 'Lead services updated.', [
    'lead_id' => $leadId,
    'services' => $services,
]);
