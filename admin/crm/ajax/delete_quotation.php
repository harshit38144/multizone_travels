<?php
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../includes/quotation_db.php';
require_once __DIR__ . '/../includes/lead_db.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request.']);
    exit;
}

crmEnsureQuotationTables($conn);

$id = (int) ($_POST['id'] ?? 0);
if ($id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid quotation.']);
    exit;
}

$leadId = 0;
$tourConfirmed = 0;
$lookup = $conn->prepare('SELECT `lead_id`, `tour_confirmed` FROM `crm_quotations` WHERE `id` = ? LIMIT 1');
if ($lookup) {
    $lookup->bind_param('i', $id);
    if ($lookup->execute()) {
        $res = $lookup->get_result();
        $row = $res ? $res->fetch_assoc() : null;
        if ($row) {
            $leadId = (int) ($row['lead_id'] ?? 0);
            $tourConfirmed = (int) ($row['tour_confirmed'] ?? 0);
        }
    }
    $lookup->close();
}

if ($tourConfirmed === 1) {
    echo json_encode(['success' => false, 'message' => 'Confirmed tour quotations cannot be deleted.']);
    exit;
}

$verDel = $conn->prepare('DELETE FROM `crm_quotation_versions` WHERE `quotation_id` = ?');
if ($verDel) {
    $verDel->bind_param('i', $id);
    $verDel->execute();
    $verDel->close();
}

$stmt = $conn->prepare('DELETE FROM `crm_quotations` WHERE `id` = ? AND IFNULL(`tour_confirmed`, 0) = 0');
if (!$stmt) {
    echo json_encode(['success' => false, 'message' => 'Could not delete. ' . $conn->error]);
    exit;
}
$stmt->bind_param('i', $id);
$ok = $stmt->execute();
$affected = $stmt->affected_rows;
$stmt->close();

if ($ok && $affected > 0 && $leadId > 0) {
    // Recompute stage (Quoted → New Lead when no saved quotations remain).
    crmLeadSyncFeatureStageForLead($conn, $leadId);
}

echo json_encode([
    'success' => (bool) ($ok && $affected > 0),
    'message' => ($ok && $affected > 0) ? 'Quotation deleted.' : 'Could not delete quotation.',
    'lead_id' => $leadId,
]);
