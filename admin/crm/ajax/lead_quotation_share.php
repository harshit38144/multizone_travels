<?php
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../includes/quotation_db.php';
require_once __DIR__ . '/../includes/lead_db.php';

header('Content-Type: application/json; charset=utf-8');

function leadQuoteShareJson(bool $ok, string $message, array $extra = []): void
{
    echo json_encode(array_merge(['success' => $ok, 'message' => $message], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isset($conn) || !($conn instanceof mysqli) || $conn->connect_errno) {
    leadQuoteShareJson(false, 'Database connection failed.');
}

$leadId = (int) ($_GET['lead_id'] ?? $_POST['lead_id'] ?? 0);
if ($leadId <= 0) {
    leadQuoteShareJson(false, 'Lead is required.');
}

crmEnsureQuotationTables($conn);
crmEnsureLeadDeleteColumns($conn);

$lead = null;
$leadSql = 'SELECT * FROM `crm_leads` WHERE `id` = ? AND ' . crmLeadActiveWhereSql() . ' LIMIT 1';
$leadStmt = $conn->prepare($leadSql);
if ($leadStmt) {
    $leadStmt->bind_param('i', $leadId);
    $leadStmt->execute();
    $leadRes = $leadStmt->get_result();
    $lead = $leadRes ? $leadRes->fetch_assoc() : null;
    $leadStmt->close();
}
if (!$lead) {
    leadQuoteShareJson(false, 'Lead not found.');
}

$leadUid = trim((string) ($lead['lead_uid'] ?? ''));
$rows = [];
$stmt = $conn->prepare(
    'SELECT * FROM `crm_quotations`
     WHERE `lead_id` = ?
        OR ((`lead_id` IS NULL OR `lead_id` = 0) AND `quotation_uid` = ? AND ? <> \'\')'
);
if ($stmt) {
    $stmt->bind_param('iss', $leadId, $leadUid, $leadUid);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = $row;
        }
    }
    $stmt->close();
}

$savedRows = [];
foreach ($rows as $row) {
    if (crmQuotationIsSuccessfullySaved($row)) {
        $savedRows[] = $row;
    }
}
usort($savedRows, static function ($a, $b) {
    $aUpdated = strtotime((string) ($a['updated_at'] ?? '')) ?: 0;
    $bUpdated = strtotime((string) ($b['updated_at'] ?? '')) ?: 0;
    if ($aUpdated !== $bUpdated) {
        return $bUpdated <=> $aUpdated;
    }
    $aVersion = max(1, (int) ($a['version'] ?? 1));
    $bVersion = max(1, (int) ($b['version'] ?? 1));
    if ($aVersion !== $bVersion) {
        return $bVersion <=> $aVersion;
    }

    return ((int) ($b['id'] ?? 0)) <=> ((int) ($a['id'] ?? 0));
});
$quotation = $savedRows[0] ?? null;
if (!$quotation) {
    leadQuoteShareJson(false, 'This lead does not have a saved quotation.');
}

$quotationId = (int) ($quotation['id'] ?? 0);
$version = max(1, (int) ($quotation['version'] ?? 1));
$uid = trim((string) ($quotation['quotation_uid'] ?? ''));
if ($uid === '') {
    $uid = trim((string) ($lead['lead_uid'] ?? ''));
}

$guestName = trim((string) ($quotation['guest_name'] ?? ''));
if ($guestName === '') {
    $guestName = trim((string) ($lead['customer_name'] ?? $lead['guest_name'] ?? ''));
}
$mobile = trim((string) ($quotation['mobile_no'] ?? ''));
if ($mobile === '') {
    $mobile = trim((string) ($lead['customer_phone'] ?? $lead['mobile'] ?? ''));
}
$email = trim((string) ($quotation['email'] ?? ''));
if ($email === '') {
    $email = trim((string) ($lead['customer_email'] ?? $lead['email'] ?? ''));
}

$companyName = 'Multi Zone Travels';
$footerPhone = '';
$whatsappPhone = '';
$settings = @$conn->query('SELECT `site_title`, `footer_phone`, `whatsapp_phone` FROM `site_settings` WHERE `id` = 1 LIMIT 1');
if ($settings && ($settingsRow = $settings->fetch_assoc())) {
    $siteTitle = trim((string) ($settingsRow['site_title'] ?? ''));
    if ($siteTitle !== '') {
        $companyName = $siteTitle;
    }
    $footerPhone = trim((string) ($settingsRow['footer_phone'] ?? ''));
    $whatsappPhone = trim((string) ($settingsRow['whatsapp_phone'] ?? ''));
}

$adults = max(0, (int) ($quotation['no_of_adults'] ?? 0));
$children = max(0, (int) ($quotation['no_of_children'] ?? 0));
$infants = max(0, (int) ($quotation['no_of_infants'] ?? 0));
$additional = max(0, ($adults + $children + $infants) - 1);
$ref = $uid !== '' ? $uid : ('QT-' . $quotationId);
if (preg_match('/^LD-?(\d+)$/i', $ref, $refMatch)) {
    $ref = 'QTN' . $refMatch[1];
}
$guestFile = $guestName !== '' ? $guestName : 'Guest';
$destFile = trim((string) ($quotation['destination'] ?? '')) ?: 'Destination';
$fileName = $ref . ' ' . $guestFile . ' x ' . str_pad((string) $additional, 2, '0', STR_PAD_LEFT) . ' ' . $destFile;
$travel = trim((string) ($quotation['tentative_date'] ?? ''));
if ($travel !== '' && strtotime($travel)) {
    $fileName .= ' ' . date('j M', strtotime($travel));
}
$fileName = trim(preg_replace('/[\\\\\\/:*?"<>|]+/', '', preg_replace('/\\s+/', ' ', $fileName)));
$fileName = trim(preg_replace('/\.+$/', '', $fileName));
if ($fileName === '') {
    $fileName = 'Quotation';
}
$fileName .= '.pdf';

leadQuoteShareJson(true, 'Quotation ready to share.', [
    'lead_id' => $leadId,
    'quotation_id' => $quotationId,
    'version' => $version,
    'quotation_uid' => $uid,
    'guest_name' => $guestName !== '' ? $guestName : 'Guest',
    'mobile_no' => $mobile,
    'email' => $email,
    'destination' => trim((string) ($quotation['destination'] ?? '')),
    'no_of_nights' => max(0, (int) ($quotation['no_of_nights'] ?? 0)),
    'file_name' => $fileName,
    'company_name' => $companyName,
    'footer_phone' => $footerPhone,
    'whatsapp_phone' => $whatsappPhone,
    'phone' => '+91 9709400140',
    'phone_alt' => '+91 9709100140',
]);
