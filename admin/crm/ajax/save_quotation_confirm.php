<?php
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../includes/quotation_db.php';
require_once __DIR__ . '/../includes/lead_db.php';
require_once __DIR__ . '/../../includes/lead_contacts_db.php';
require_once __DIR__ . '/../includes/traveller_documents.php';
require_once __DIR__ . '/../includes/service_vouchers.php';
require_once __DIR__ . '/../includes/service_payments.php';
require_once __DIR__ . '/../includes/tour_portfolio.php';

header('Content-Type: application/json; charset=utf-8');

function qConfirmSaveJson($ok, $msg, $extra = [])
{
    echo json_encode(array_merge(['success' => (bool) $ok, 'message' => (string) $msg], $extra));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    qConfirmSaveJson(false, 'Invalid request method.');
}

crmEnsureQuotationTables($conn);

$id = (int) ($_POST['id'] ?? 0);
if ($id <= 0) {
    qConfirmSaveJson(false, 'Invalid quotation.');
}

$postedGuestName = trim($_POST['guest_name'] ?? '');
$postedMobileNo = trim($_POST['mobile_no'] ?? '');
$postedEmail = trim($_POST['email'] ?? '');

$travellers = crmQuotationNormalizeConfirmTravellers(
    json_decode((string) ($_POST['travellers_json'] ?? '[]'), true)
);

// "travellers" mode persists PAX edits immediately without touching services or confirmed status.
$travellersOnly = (($_POST['mode'] ?? '') === 'travellers');

$current = null;
$curStmt = $conn->prepare(
    'SELECT `lead_id`, `guest_name`, `mobile_no`, `email`, `tour_confirmed`, `tour_confirm_json` FROM `crm_quotations` WHERE `id` = ? LIMIT 1'
);
if ($curStmt) {
    $curStmt->bind_param('i', $id);
    if ($curStmt->execute()) {
        $curRes = $curStmt->get_result();
        $current = $curRes ? $curRes->fetch_assoc() : null;
    }
    $curStmt->close();
}
if (!$current) {
    qConfirmSaveJson(false, 'Quotation not found.');
}
$stored = json_decode((string) ($current['tour_confirm_json'] ?? ''), true);
$stored = is_array($stored) ? $stored : [];

$leadId = (int) ($current['lead_id'] ?? 0);
if ($leadId <= 0) {
    $leadId = crmQuotationResolveLeadId($conn, [
        'lead_id' => 0,
        'mobile_no' => (string) ($current['mobile_no'] ?? ''),
        'email' => (string) ($current['email'] ?? ''),
    ]);
}

// Primary contact stays on the lead / quotation. Traveller edits belong only to this booking.
$leadCustomer = ['name' => '', 'phone' => '', 'email' => ''];
if ($leadId > 0) {
    $leadStmt = $conn->prepare('SELECT `customer_name`, `customer_phone`, `customer_email` FROM `crm_leads` WHERE `id` = ? LIMIT 1');
    if ($leadStmt) {
        $leadStmt->bind_param('i', $leadId);
        $leadStmt->execute();
        $leadRes = $leadStmt->get_result();
        $leadRow = $leadRes ? $leadRes->fetch_assoc() : null;
        $leadStmt->close();
        if ($leadRow) {
            $leadCustomer = [
                'name' => trim((string) ($leadRow['customer_name'] ?? '')),
                'phone' => trim((string) ($leadRow['customer_phone'] ?? '')),
                'email' => trim((string) ($leadRow['customer_email'] ?? '')),
            ];
        }
    }
}

$guestName = $leadCustomer['name'] !== '' ? $leadCustomer['name'] : trim((string) ($current['guest_name'] ?? ''));
$mobileNo = $leadCustomer['phone'] !== '' ? $leadCustomer['phone'] : trim((string) ($current['mobile_no'] ?? ''));
$email = $leadCustomer['email'] !== '' ? $leadCustomer['email'] : trim((string) ($current['email'] ?? ''));
if ($guestName === '') {
    $guestName = $postedGuestName;
}
if ($mobileNo === '') {
    $mobileNo = $postedMobileNo;
}
if ($email === '') {
    $email = $postedEmail;
}
if ($guestName === '') {
    qConfirmSaveJson(false, 'Guest name is required.');
}

$leadSynced = false;

tdEnsureTable($conn);
foreach ($travellers as $i => $t) {
    $travellers[$i]['documents'] = tdDocumentsSummary($conn, tdTravellerKey($id, (string) $t['id']));
}

if ($travellersOnly) {
    $decoded = isset($stored['services']) && is_array($stored['services']) ? $stored['services'] : [];
} else {
    $servicesRaw = $_POST['services_json'] ?? '[]';
    $decoded = json_decode(is_string($servicesRaw) ? $servicesRaw : '[]', true);
    if (!is_array($decoded)) {
        $decoded = [];
    }
}

$payload = crmQuotationNormalizeConfirmPayload([
    'guest_name' => $guestName,
    'mobile_no' => $mobileNo,
    'email' => $email,
    'guest_attachment_name' => trim($_POST['guest_attachment_name'] ?? ($stored['guest_attachment_name'] ?? '')),
    'guest_attachment_path' => trim($_POST['guest_attachment_path'] ?? ($stored['guest_attachment_path'] ?? '')),
    'travellers' => $travellers,
    'services' => $decoded,
]);
$payload = tpAttachSupplierIdsToPayload($conn, $payload);

$json = json_encode($payload, JSON_UNESCAPED_UNICODE);
if ($json === false) {
    $json = '{}';
}

$wasConfirmed = (int) ($current['tour_confirmed'] ?? 0) === 1;
$tourConfirmed = $travellersOnly
    ? (int) ($current['tour_confirmed'] ?? 0)
    : (!empty($payload['services']) ? 1 : 0);
$stampConfirmAt = !$travellersOnly && $tourConfirmed === 1 && !$wasConfirmed;
$confirmAtSql = $stampConfirmAt
    ? ', `tour_confirmed_at` = NOW()'
    : ($tourConfirmed === 1 ? ', `tour_confirmed_at` = COALESCE(`tour_confirmed_at`, NOW())' : '');

$stmt = $conn->prepare(
    'UPDATE `crm_quotations`
     SET `guest_name` = ?, `mobile_no` = ?, `email` = ?, `tour_confirmed` = ?, `tour_confirm_json` = ?' . $confirmAtSql . '
     WHERE `id` = ? LIMIT 1'
);
if (!$stmt) {
    qConfirmSaveJson(false, 'Could not prepare save. ' . $conn->error);
}

$stmt->bind_param('sssisi', $guestName, $mobileNo, $email, $tourConfirmed, $json, $id);
if (!$stmt->execute()) {
    $err = $stmt->error;
    $stmt->close();
    qConfirmSaveJson(false, 'Could not save. ' . $err);
}
$stmt->close();

if ($leadId > 0) {
    crmLeadSyncFeatureStageForLead($conn, $leadId);
}

svEnsureTable($conn);
spEnsureTable($conn);
if (!$travellersOnly) {
    svDeleteOrphans($conn, $id, array_column($payload['services'], 'uid'));
    spDeleteOrphans($conn, $id, array_column($payload['services'], 'uid'));
}
$payload['services'] = svAttachCounts($conn, $id, $payload['services']);
$payload['services'] = spAttachCounts($conn, $id, $payload['services']);

qConfirmSaveJson(true, 'Tour confirmation saved.', [
    'id' => $id,
    'lead_id' => $leadId,
    'lead_synced' => $leadSynced ? 1 : 0,
    'tour_confirmed' => $tourConfirmed,
    'status_html' => crmQuotationRenderStatusBadges($json),
    'booking_status_html' => crmQuotationBookingStatusIconsHtml($json),
    'confirm' => $payload,
    'saved_guests' => crmQuotationSavedGuestsForLead($conn, $leadId),
    'lead' => [
        'id' => $leadId,
        'customer_name' => $guestName,
        'customer_phone' => $mobileNo,
        'customer_email' => $email,
    ],
]);
