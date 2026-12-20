<?php
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../includes/quote_cover_db.php';
require_once __DIR__ . '/../includes/quote_service_icons_db.php';
require_once __DIR__ . '/../includes/quotation_db.php';

header('Content-Type: application/json; charset=utf-8');

function quoteCoverDesignJson($success, $message, $extra = [])
{
    echo json_encode(array_merge([
        'success' => (bool) $success,
        'message' => (string) $message,
    ], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

if (!crmEnsureQuoteCoverPagesTable($conn)) {
    quoteCoverDesignJson(false, 'Could not prepare cover pages.');
}

$action = trim((string) ($_POST['action'] ?? $_GET['action'] ?? 'load'));
$id = (int) ($_POST['id'] ?? $_GET['id'] ?? 0);

if ($action === 'quotations') {
    crmEnsureQuotationTables($conn);
    $rows = [];
    $res = $conn->query("SELECT id, quotation_uid, guest_name, destination, tentative_date, no_of_nights, no_of_adults, no_of_children, no_of_infants, inclusion, exclusion, flights_json, hotels_json, itinerary_json, cost_sheet_json, lead_id
        FROM crm_quotations
        ORDER BY id DESC
        LIMIT 40");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $cs = json_decode((string) ($row['cost_sheet_json'] ?? ''), true);
            $header = is_array($cs) ? trim((string) ($cs['header_text'] ?? '')) : '';
            $initial = '';
            $leadId = (int) ($row['lead_id'] ?? 0);
            if ($leadId > 0) {
                $leadStmt = $conn->prepare('SELECT payload_json FROM crm_leads WHERE id = ? LIMIT 1');
                if ($leadStmt) {
                    $leadStmt->bind_param('i', $leadId);
                    $leadStmt->execute();
                    $leadRes = $leadStmt->get_result();
                    $leadRow = $leadRes ? $leadRes->fetch_assoc() : null;
                    $leadStmt->close();
                    $payload = $leadRow ? json_decode((string) ($leadRow['payload_json'] ?? ''), true) : null;
                    if (is_array($payload)) {
                        $initial = trim((string) ($payload['customer_initial'] ?? ''));
                    }
                }
            }
            $rows[] = [
                'id' => (int) $row['id'],
                'quotation_uid' => (string) ($row['quotation_uid'] ?? ''),
                'guest_name' => (string) ($row['guest_name'] ?? ''),
                'guest_initial' => $initial,
                'destination' => (string) ($row['destination'] ?? ''),
                'header_text' => $header,
                'tentative_date' => (string) ($row['tentative_date'] ?? ''),
                'no_of_nights' => (int) ($row['no_of_nights'] ?? 0),
                'no_of_adults' => (int) ($row['no_of_adults'] ?? 0),
                'no_of_children' => (int) ($row['no_of_children'] ?? 0),
                'no_of_infants' => (int) ($row['no_of_infants'] ?? 0),
                'inclusion' => (string) ($row['inclusion'] ?? ''),
                'exclusion' => (string) ($row['exclusion'] ?? ''),
                'flights_json' => (string) ($row['flights_json'] ?? '[]'),
                'hotels_json' => (string) ($row['hotels_json'] ?? '[]'),
                'itinerary_json' => (string) ($row['itinerary_json'] ?? '[]'),
            ];
        }
    }
    quoteCoverDesignJson(true, 'Quotations loaded.', ['quotations' => $rows]);
}

if ($action === 'upload') {
    if (empty($_FILES['image']['name'])) {
        quoteCoverDesignJson(false, 'Please choose an image.');
    }
    $stored = crmQuoteCoverStoreUpload($_FILES['image']);
    if (empty($stored['ok'])) {
        quoteCoverDesignJson(false, $stored['message'] ?? 'Could not upload the image.');
    }
    quoteCoverDesignJson(true, 'Image uploaded.', ['path' => $stored['path']]);
}

$row = crmQuoteCoverFind($conn, $id);
if (!$row) {
    quoteCoverDesignJson(false, 'Cover page not found.');
}

if ($action === 'load') {
    $design = crmQuoteCoverDecodeDesign($row['design_json'] ?? '');
    quoteCoverDesignJson(true, 'Design loaded.', [
        'id' => (int) $row['id'],
        'name' => (string) $row['name'],
        'image' => crmQuoteCoverPublicImage((string) ($row['image_path'] ?? '')),
        'design' => $design,
        'service_icons' => (crmEnsureQuoteServiceIconsTable($conn) ? crmQuoteServiceIconMap($conn) : []),
        'logo' => 'img/awer.png',
    ]);
}

if ($action === 'reset') {
    $stmt = $conn->prepare('UPDATE crm_quote_cover_pages SET design_json = NULL WHERE id = ? LIMIT 1');
    if (!$stmt) {
        quoteCoverDesignJson(false, 'Could not reset the design.');
    }
    $stmt->bind_param('i', $id);
    $ok = $stmt->execute();
    $stmt->close();
    if (!$ok) {
        quoteCoverDesignJson(false, 'Could not reset the design.');
    }
    quoteCoverDesignJson(true, 'Design reset to the default layout.');
}

if ($action === 'save') {
    $raw = (string) ($_POST['design'] ?? '');
    $decoded = json_decode($raw, true);
    $json = crmQuoteCoverEncodeDesign(is_array($decoded) ? $decoded : null);
    if ($json === '') {
        quoteCoverDesignJson(false, 'The design could not be saved.');
    }
    $stmt = $conn->prepare('UPDATE crm_quote_cover_pages SET design_json = ? WHERE id = ? LIMIT 1');
    if (!$stmt) {
        quoteCoverDesignJson(false, 'Could not save the design.');
    }
    $stmt->bind_param('si', $json, $id);
    $ok = $stmt->execute();
    $stmt->close();
    if (!$ok) {
        quoteCoverDesignJson(false, 'Could not save the design.');
    }
    quoteCoverDesignJson(true, 'Design saved.', ['design' => json_decode($json, true)]);
}

quoteCoverDesignJson(false, 'Unknown action.');
