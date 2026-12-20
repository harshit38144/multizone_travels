<?php
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../includes/quote_service_icons_db.php';

header('Content-Type: application/json; charset=utf-8');

function quoteServiceIconJson($success, $message, $extra = [])
{
    echo json_encode(array_merge([
        'success' => (bool) $success,
        'message' => (string) $message,
    ], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

if (!crmEnsureQuoteServiceIconsTable($conn)) {
    quoteServiceIconJson(false, 'Could not prepare service icons.');
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    quoteServiceIconJson(true, 'Service icons loaded.', [
        'icons' => crmQuoteServiceIconsList($conn),
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    quoteServiceIconJson(false, 'Invalid request method.');
}

$action = trim((string) ($_POST['action'] ?? ''));
$serviceKey = strtolower(trim((string) ($_POST['service_key'] ?? '')));
$catalog = crmQuoteServiceIconCatalog();
if (!isset($catalog[$serviceKey])) {
    quoteServiceIconJson(false, 'Unknown service.');
}

if ($action === 'remove') {
    $current = crmQuoteServiceIconCurrentPath($conn, $serviceKey);
    if (!crmQuoteServiceIconSave($conn, $serviceKey, '')) {
        quoteServiceIconJson(false, 'Could not remove the service icon.');
    }
    crmQuoteServiceIconDeleteManagedFile($current);
    quoteServiceIconJson(true, $catalog[$serviceKey] . ' icon removed.', [
        'icon' => [
            'key' => $serviceKey,
            'label' => $catalog[$serviceKey],
            'image' => '',
            'path' => '',
        ],
    ]);
}

if ($action !== 'upload') {
    quoteServiceIconJson(false, 'Invalid action.');
}

$stored = crmQuoteServiceIconStoreUpload($_FILES['image'] ?? [], $serviceKey);
if (empty($stored['ok'])) {
    quoteServiceIconJson(false, $stored['message'] ?? 'Could not upload the service icon.');
}

$current = crmQuoteServiceIconCurrentPath($conn, $serviceKey);
if (!crmQuoteServiceIconSave($conn, $serviceKey, $stored['path'])) {
    crmQuoteServiceIconDeleteManagedFile($stored['path']);
    quoteServiceIconJson(false, 'Could not save the service icon.');
}
if ($current !== '' && $current !== $stored['path']) {
    crmQuoteServiceIconDeleteManagedFile($current);
}

quoteServiceIconJson(true, $catalog[$serviceKey] . ' icon saved.', [
    'icon' => [
        'key' => $serviceKey,
        'label' => $catalog[$serviceKey],
        'image' => crmQuoteServiceIconPublicPath($stored['path']),
        'path' => $stored['path'],
    ],
]);
