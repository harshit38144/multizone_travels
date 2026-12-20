<?php
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../includes/quote_cover_db.php';

header('Content-Type: application/json; charset=utf-8');

if (!crmEnsureQuoteCoverPagesTable($conn)) {
    echo json_encode(['success' => false, 'message' => 'Could not load cover pages.', 'covers' => []]);
    exit;
}

$destination = trim((string) ($_GET['destination'] ?? $_POST['destination'] ?? ''));
$covers = crmQuoteCoverPagesForQuotation($conn, $destination);
$out = [];
foreach ($covers as $cover) {
    $image = (string) ($cover['image'] ?? '');
    if ($image === '') {
        continue;
    }
    $out[] = [
        'id' => (int) $cover['id'],
        'name' => (string) $cover['name'],
        'destination' => (string) $cover['destination'],
        'destination_id' => (int) $cover['destination_id'],
        'image' => $image,
        'overlay' => !empty($cover['overlay']),
        'is_default' => !empty($cover['is_default']),
        'design' => !empty($cover['design']) ? $cover['design'] : null,
    ];
}

echo json_encode([
    'success' => true,
    'destination' => $destination,
    'covers' => $out,
], JSON_UNESCAPED_UNICODE);
