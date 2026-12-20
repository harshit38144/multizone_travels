<?php
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../includes/quote_cover_db.php';

header('Content-Type: application/json; charset=utf-8');

function quoteCoverJson($success, $message, $extra = [])
{
    echo json_encode(array_merge([
        'success' => (bool) $success,
        'message' => (string) $message,
    ], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    quoteCoverJson(false, 'Invalid request method.');
}

if (!crmEnsureQuoteCoverPagesTable($conn)) {
    quoteCoverJson(false, 'Could not prepare cover pages.');
}

$action = trim((string) ($_POST['action'] ?? 'save'));
$id = (int) ($_POST['id'] ?? 0);

if ($action === 'delete') {
    $row = crmQuoteCoverFind($conn, $id);
    if (!$row) {
        quoteCoverJson(false, 'Cover page not found.');
    }
    $stmt = $conn->prepare('DELETE FROM crm_quote_cover_pages WHERE id = ? LIMIT 1');
    if (!$stmt) {
        quoteCoverJson(false, 'Could not delete the cover page.');
    }
    $stmt->bind_param('i', $id);
    if (!$stmt->execute() || $stmt->affected_rows < 1) {
        $stmt->close();
        quoteCoverJson(false, 'Could not delete the cover page.');
    }
    $stmt->close();
    crmQuoteCoverDeleteManagedImage($conn, (string) $row['image_path'], $id);

    $defaultId = 0;
    if (!empty($row['is_default'])) {
        $nextRes = $conn->query('SELECT id FROM crm_quote_cover_pages ORDER BY id ASC LIMIT 1');
        $next = $nextRes ? $nextRes->fetch_assoc() : null;
        if ($next) {
            $defaultId = (int) $next['id'];
            $defaultStmt = $conn->prepare('UPDATE crm_quote_cover_pages SET is_default = 1 WHERE id = ? LIMIT 1');
            if ($defaultStmt) {
                $defaultStmt->bind_param('i', $defaultId);
                $defaultStmt->execute();
                $defaultStmt->close();
            }
        }
    }

    $countRes = $conn->query('SELECT COUNT(*) AS c FROM crm_quote_cover_pages');
    $remaining = $countRes ? (int) ($countRes->fetch_assoc()['c'] ?? 0) : 0;
    quoteCoverJson(true, 'Cover page deleted.', [
        'remaining' => $remaining,
        'default_id' => $defaultId,
    ]);
}

if ($action === 'default') {
    $row = crmQuoteCoverFind($conn, $id);
    if (!$row) {
        quoteCoverJson(false, 'Cover page not found.');
    }
    $conn->query('UPDATE crm_quote_cover_pages SET is_default = 0');
    $stmt = $conn->prepare('UPDATE crm_quote_cover_pages SET is_default = 1 WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $stmt->close();
    quoteCoverJson(true, 'Default cover page updated.');
}

if ($action === 'duplicate') {
    $row = crmQuoteCoverFind($conn, $id);
    if (!$row) {
        quoteCoverJson(false, 'Cover page not found.');
    }
    $name = trim((string) $row['name']) . ' Copy';
    $destinationId = (int) $row['destination_id'];
    $image = crmQuoteCoverCopyImage((string) $row['image_path']);
    $isDefault = 0;
    $designJson = crmQuoteCoverEncodeDesign(crmQuoteCoverDecodeDesign($row['design_json'] ?? ''));
    $stmt = $conn->prepare('INSERT INTO crm_quote_cover_pages (name, destination_id, image_path, is_default, design_json) VALUES (?, ?, ?, ?, ?)');
    $stmt->bind_param('sisis', $name, $destinationId, $image, $isDefault, $designJson);
    if (!$stmt->execute()) {
        quoteCoverJson(false, 'Could not duplicate the cover page.');
    }
    $stmt->close();
    quoteCoverJson(true, 'Cover page duplicated.');
}

if ($action !== 'save') {
    quoteCoverJson(false, 'Unknown action.');
}

$name = trim((string) ($_POST['name'] ?? ''));
$destinationId = (int) ($_POST['destination_id'] ?? 0);
$removeImage = !empty($_POST['remove_image']) && (string) $_POST['remove_image'] === '1';

if ($name === '') {
    quoteCoverJson(false, 'Please enter a cover page name.');
}
if (strlen($name) > 120) {
    quoteCoverJson(false, 'Cover page name is too long.');
}
$destination = crmQuoteCoverDestinationExists($conn, $destinationId);
if (!$destination) {
    quoteCoverJson(false, 'Please select a destination from the list.');
}

$existing = $id > 0 ? crmQuoteCoverFind($conn, $id) : null;
if ($id > 0 && !$existing) {
    quoteCoverJson(false, 'Cover page not found.');
}

$imagePath = $existing ? (string) $existing['image_path'] : '';
$uploaded = !empty($_FILES['image']['name']);
if ($uploaded) {
    $stored = crmQuoteCoverStoreUpload($_FILES['image']);
    if (empty($stored['ok'])) {
        quoteCoverJson(false, $stored['message'] ?? 'Could not upload the cover image.');
    }
    $imagePath = $stored['path'];
} elseif ($removeImage || $imagePath === '') {
    quoteCoverJson(false, 'Please upload a cover image.');
}

if ($existing) {
    $stmt = $conn->prepare('UPDATE crm_quote_cover_pages SET name = ?, destination_id = ?, image_path = ? WHERE id = ? LIMIT 1');
    $stmt->bind_param('sisi', $name, $destinationId, $imagePath, $id);
    if (!$stmt->execute()) {
        quoteCoverJson(false, 'Could not update the cover page.');
    }
    $stmt->close();
    if ($uploaded && (string) $existing['image_path'] !== $imagePath) {
        crmQuoteCoverDeleteManagedImage($conn, (string) $existing['image_path'], $id);
    }
    quoteCoverJson(true, 'Cover page updated.', ['id' => $id]);
}

$isDefault = 0;
$countRes = $conn->query('SELECT COUNT(*) AS c FROM crm_quote_cover_pages');
if ($countRes && (int) ($countRes->fetch_assoc()['c'] ?? 0) === 0) {
    $isDefault = 1;
}
$stmt = $conn->prepare('INSERT INTO crm_quote_cover_pages (name, destination_id, image_path, is_default) VALUES (?, ?, ?, ?)');
$stmt->bind_param('sisi', $name, $destinationId, $imagePath, $isDefault);
if (!$stmt->execute()) {
    quoteCoverJson(false, 'Could not save the cover page.');
}
$newId = (int) $stmt->insert_id;
$stmt->close();
quoteCoverJson(true, 'Cover page added.', ['id' => $newId]);
