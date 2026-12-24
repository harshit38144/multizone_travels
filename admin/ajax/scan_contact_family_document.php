<?php
/**
 * Contact & Family → Add Family Member: read an ID document with the same OCR
 * backend used by Confirm Tour → Add Guest. Does not create a booking or traveller.
 */
require_once __DIR__ . '/../connection.php';
require_once __DIR__ . '/../includes/lead_contacts_db.php';
require_once __DIR__ . '/../crm/includes/traveller_documents.php';
require_once __DIR__ . '/../crm/includes/traveller_ocr.php';

lcRequireAdmin();
lcEnsureContactTables($conn);

header('Content-Type: application/json; charset=utf-8');

function lcFamilyScanJson($ok, $msg, $extra = [])
{
    echo json_encode(array_merge(['success' => (bool) $ok, 'message' => (string) $msg], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    lcFamilyScanJson(false, 'Invalid request method.');
}

$ref = lcContactRefFromRequest();
$source = $ref['source'];
$refId = $ref['ref_id'];
$hint = strtolower(trim((string) ($_POST['hint'] ?? 'auto')));
if (!in_array($hint, ['auto', 'passport', 'aadhaar', 'pan', 'visa', 'driving_licence', 'voter_id', 'other'], true)) {
    $hint = 'auto';
}
$isNewContact = ($source === 'manual' && $refId === 0);
if ($refId <= 0 && !$isNewContact) {
    lcFamilyScanJson(false, 'Invalid contact.');
}
if (!$isNewContact && $source === 'manual' && !lcGetManualContact($conn, $refId)) {
    lcFamilyScanJson(false, 'Contact not found.');
}
if ($source === 'lead' && !lcGetLead($conn, $refId)) {
    lcFamilyScanJson(false, 'Lead not found.');
}

@ini_set('memory_limit', '256M');
@set_time_limit(120);

$file = $_FILES['file'] ?? null;
if (!is_array($file)) {
    lcFamilyScanJson(false, 'Please choose a file to upload.');
}
$ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
if (!in_array($ext, ['jpg', 'jpeg', 'png', 'pdf'], true)) {
    lcFamilyScanJson(false, 'Only JPG, PNG or PDF files are allowed.');
}
$check = tdValidateUpload($file, 'other');
if (!$check['ok']) {
    lcFamilyScanJson(false, $check['message']);
}

$ocr = tocrExtract($file['tmp_name'], $check['mime'], $hint);
$result = !empty($ocr['ok']) ? $ocr['result'] : null;

$slot = 'other';
if ($result && !empty($result['is_document'])) {
    $slot = (string) ($result['document_kind']['slot'] ?? 'other');
} elseif (in_array($hint, ['passport', 'aadhaar', 'pan', 'visa'], true)) {
    $slot = $hint;
}

$filename = 'fs_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
$target = lcUploadDir() . $filename;
if (!move_uploaded_file($file['tmp_name'], $target)) {
    lcFamilyScanJson(false, 'Could not store the document.');
}

$previous = trim((string) ($_POST['scan_token'] ?? ''));
if ($previous !== '') {
    lcDiscardFamilyScan($previous);
}

$token = bin2hex(random_bytes(16));
if (!isset($_SESSION['lc_family_scans']) || !is_array($_SESSION['lc_family_scans'])) {
    $_SESSION['lc_family_scans'] = [];
}
$publicPath = 'uploads/contact_documents/' . $filename;
$_SESSION['lc_family_scans'][$token] = [
    'path' => $publicPath,
    'abs' => $target,
    'source' => $source,
    'ref_id' => $refId,
    'slot' => $slot,
    'saved' => false,
];

$label = $result ? (string) ($result['document_kind']['label'] ?? 'Document') : 'Document';
$extra = [
    'scan_token' => $token,
    'document_type' => $slot,
    'document' => [
        'label' => $label,
        'url' => $publicPath,
    ],
    'ocr' => [
        'ok' => (bool) $result,
        'error' => $result ? '' : (string) ($ocr['error'] ?? 'Could not read the document.'),
        'is_document' => $result ? (bool) $result['is_document'] : null,
        'document_label' => $result ? (string) ($result['document_kind']['label'] ?? '') : '',
        'confidence' => $result ? (string) ($result['confidence'] ?? '') : '',
        'fields' => $result ? $result['fields'] : new stdClass(),
        'filled' => $result ? $result['filled'] : [],
    ],
    'match' => null,
];

if (!$result) {
    lcFamilyScanJson(true, 'Document saved, but the details could not be read automatically. Please fill them manually.', $extra);
}
if (empty($result['is_document'])) {
    lcFamilyScanJson(true, 'Document saved, but it does not look like an identity document. Please check and fill the details manually.', $extra);
}
if (empty($result['filled'])) {
    lcFamilyScanJson(true, 'Document saved, but no details could be read. Try a clearer scan or fill them manually.', $extra);
}
lcFamilyScanJson(true, $label . ' read successfully. Please verify the details before saving.', $extra);
