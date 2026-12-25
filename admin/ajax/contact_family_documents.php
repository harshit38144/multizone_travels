<?php
/**
 * Contact & Family → family member attachments.
 * Same six slots, compression, and viewer as Confirm Tour traveller documents.
 * Does not require a quotation or booking.
 */
require_once __DIR__ . '/../connection.php';
require_once __DIR__ . '/../includes/lead_contacts_db.php';
require_once __DIR__ . '/../includes/contact_family_documents.php';

lcRequireAdmin();
lcEnsureContactTables($conn);
tdEnsureTable($conn);
cfdEnsureSourceTable($conn);

header('Content-Type: application/json; charset=utf-8');

function cfdJson($ok, $msg, $extra = [])
{
    echo json_encode(array_merge(['success' => (bool) $ok, 'message' => (string) $msg], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

$ref = lcContactRefFromRequest();
$source = $ref['source'];
$refId = $ref['ref_id'];
$memberId = (int) ($_REQUEST['member_id'] ?? 0);
$member = cfdFindMember($conn, $memberId, $source, $refId);
if (!$member) {
    cfdJson(false, 'Family member not found.');
}

$action = (string) ($_REQUEST['action'] ?? 'list');
$key = cfdTravellerKey($memberId);
$leadId = (int) ($member['lead_id'] ?? 0);

if ($action === 'list') {
    cfdSyncFamilyDocuments($conn, $member);
    cfdJson(true, 'OK', [
        'member_id' => $memberId,
        'types' => tdDocumentTypes(),
        'documents' => cfdPublicDocuments($conn, $memberId),
        'summary' => tdDocumentsSummary($conn, $key),
        'document_count' => count(tdListDocuments($conn, $key)),
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    cfdJson(false, 'Invalid request method.');
}

$type = (string) ($_POST['document_type'] ?? '');
$types = tdDocumentTypes();
if (!isset($types[$type])) {
    cfdJson(false, 'Invalid document type.');
}

if ($action === 'delete') {
    $existing = tdGetDocument($conn, $key, $type);
    if ($existing) {
        tdDeleteDocumentRow($conn, $existing);
    }
    cfdClearImportedColumn($conn, $member, $type);
    cfdJson(true, $types[$type]['label'] . ' deleted.', [
        'documents' => cfdPublicDocuments($conn, $memberId),
        'summary' => tdDocumentsSummary($conn, $key),
        'document_count' => count(tdListDocuments($conn, $key)),
    ]);
}

if ($action !== 'upload') {
    cfdJson(false, 'Unknown action.');
}

@ini_set('memory_limit', '256M');

$file = $_FILES['file'] ?? null;
if (!is_array($file)) {
    cfdJson(false, 'Please choose a file to upload.');
}
$check = tdValidateUpload($file, $type);
if (!$check['ok']) {
    cfdJson(false, $check['message']);
}

$stored = tdStoreUpload($conn, $key, 0, $leadId, $type, $file, $check);
if (!$stored['ok']) {
    cfdJson(false, $stored['message'] ?? 'Could not save document.');
}

cfdJson(true, $types[$type]['label'] . ' uploaded.', [
    'document' => $stored['document'],
    'pdf_compressed' => $stored['pdf_compressed'],
    'documents' => cfdPublicDocuments($conn, $memberId),
    'summary' => tdDocumentsSummary($conn, $key),
    'document_count' => count(tdListDocuments($conn, $key)),
]);
