<?php
/**
 * Extract credit card bill fields from uploaded screenshots / PDFs.
 */

@ini_set('display_errors', '0');
@ini_set('html_errors', '0');
error_reporting(E_ALL);
ob_start();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function ccBillExtractJson($success, $message, $extra = [])
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode(array_merge([
        'success' => (bool) $success,
        'message' => (string) $message,
    ], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isset($_SESSION['role']) || (string) $_SESSION['role'] !== '1') {
    http_response_code(401);
    ccBillExtractJson(false, 'Session expired. Please sign in again.');
}

require_once __DIR__ . '/../../connection.php';
require_once __DIR__ . '/../includes/credit_card_bill_ocr.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    ccBillExtractJson(false, 'Database connection is unavailable.');
}
if (!ccEnsureCreditCardTables($conn)) {
    ccBillExtractJson(false, 'Could not prepare credit card tables.');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    ccBillExtractJson(false, 'Invalid request method.');
}
if (!ccCsrfValid($_POST['csrf_token'] ?? '')) {
    http_response_code(403);
    ccBillExtractJson(false, 'Invalid security token. Please refresh the page and try again.');
}

$action = trim((string) ($_POST['action'] ?? 'extract'));
ccBillOcrCleanupExpired();

if ($action === 'discard') {
    ccBillOcrDiscardToken($_POST['extract_token'] ?? '');
    ccBillExtractJson(true, 'Temporary bill files were removed.');
}

if ($action !== 'extract') {
    ccBillExtractJson(false, 'Unknown action.');
}

if (!ccBillOcrAvailable()) {
    ccBillExtractJson(false, 'AI document reading is not enabled. Configure the Gemini key in crm/includes/ai_config.local.php.');
}

$files = [];
if (!empty($_FILES['bills']) && is_array($_FILES['bills']['name'] ?? null)) {
    $count = count($_FILES['bills']['name']);
    for ($i = 0; $i < $count; $i++) {
        $files[] = [
            'name' => $_FILES['bills']['name'][$i] ?? '',
            'type' => $_FILES['bills']['type'][$i] ?? '',
            'tmp_name' => $_FILES['bills']['tmp_name'][$i] ?? '',
            'error' => $_FILES['bills']['error'][$i] ?? UPLOAD_ERR_NO_FILE,
            'size' => $_FILES['bills']['size'][$i] ?? 0,
        ];
    }
} elseif (!empty($_FILES['bill'])) {
    $files[] = $_FILES['bill'];
} elseif (!empty($_FILES['document'])) {
    $files[] = $_FILES['document'];
}

if (!$files) {
    $postMax = ini_get('post_max_size');
    ccBillExtractJson(false, empty($_FILES)
        ? ('No file was received. The file may exceed the server limit (post_max_size=' . $postMax . ').')
        : 'Choose a bill screenshot or PDF to upload.');
}
if (count($files) > ccBillOcrMaxFiles()) {
    ccBillExtractJson(false, 'Upload up to ' . ccBillOcrMaxFiles() . ' files of the same statement.');
}

$pdfPassword = (string) ($_POST['pdf_password'] ?? '');
if (strlen($pdfPassword) > 128) {
    ccBillExtractJson(false, 'The PDF password is too long.');
}

$validated = [];
$pdfCount = 0;
$totalBytes = 0;
$unlockTemps = [];
foreach ($files as $file) {
    $check = ccBillOcrValidateUpload($file);
    if (empty($check['ok'])) {
        ccBillExtractJson(false, $check['message'] ?? 'The uploaded file is invalid.');
    }
    if (($check['ext'] ?? '') === 'pdf' || ($check['mime'] ?? '') === 'application/pdf') {
        $pdfCount++;
        if (!empty($check['encrypted'])) {
            $unlocked = ccBillOcrTempDir() . '/unlock_' . bin2hex(random_bytes(8)) . '.pdf';
            $unlock = ccBillOcrUnlockPdf((string) $check['tmp'], $pdfPassword, $unlocked);
            if (empty($unlock['ok'])) {
                if (is_file($unlocked)) {
                    @unlink($unlocked);
                }
                foreach ($unlockTemps as $tempPath) {
                    @unlink($tempPath);
                }
                ccBillExtractJson(false, (string) ($unlock['message'] ?? 'The password-protected PDF could not be unlocked.'), [
                    'needs_password' => !empty($unlock['needs_password']),
                ]);
            }
            $check['tmp'] = $unlocked;
            $check['unlocked'] = true;
            $unlockTemps[] = $unlocked;
        }
    }
    $totalBytes += (int) ($check['size'] ?? 0);
    $validated[] = $check;
}
if ($pdfCount > 1) {
    foreach ($unlockTemps as $tempPath) {
        @unlink($tempPath);
    }
    ccBillExtractJson(false, 'Upload one PDF statement at a time. Additional pages can be screenshots.');
}
if ($totalBytes > 20 * 1024 * 1024) {
    foreach ($unlockTemps as $tempPath) {
        @unlink($tempPath);
    }
    ccBillExtractJson(false, 'The combined upload is too large. Use smaller screenshots or a single PDF.');
}

@ini_set('memory_limit', '512M');
@set_time_limit(180);

$ocr = ccBillOcrExtractFiles($validated);
if (empty($ocr['ok'])) {
    foreach ($unlockTemps as $tempPath) {
        @unlink($tempPath);
    }
    ccBillExtractJson(false, (string) ($ocr['error'] ?? 'The bill could not be read. Please try a clearer screenshot or PDF.'));
}

$data = is_array($ocr['data'] ?? null) ? $ocr['data'] : ccBillOcrEmptyResult();
$filled = ccBillOcrFilledCount($data);
if ($filled <= 0) {
    foreach ($unlockTemps as $tempPath) {
        @unlink($tempPath);
    }
    ccBillExtractJson(false, 'No billing details could be read from this file. Try a clearer screenshot or enter the bill manually.');
}

$match = ccBillOcrMatchCards($conn, $data);
$pdfToken = null;
$pdfName = null;
foreach ($validated as $file) {
    if (($file['mime'] ?? '') === 'application/pdf') {
        $stored = ccBillOcrStorePdf((string) $file['tmp'], (string) $file['name']);
        if (!empty($stored['ok'])) {
            $pdfToken = $stored['token'];
            $pdfName = $stored['original_name'];
        }
        break;
    }
}
foreach ($unlockTemps as $tempPath) {
    @unlink($tempPath);
}

$completeKeys = ['bill_month', 'bill_date', 'due_date', 'total_bill_amount'];
$missingRequired = [];
foreach ($completeKeys as $key) {
    if ($data[$key] === null || $data[$key] === '') {
        $missingRequired[] = $key;
    }
}
if (($match['status'] ?? '') !== 'exact') {
    $missingRequired[] = 'card';
}

$message = empty($missingRequired)
    ? 'Bill details extracted successfully. Please verify the information before saving.'
    : 'Some details could not be extracted. Please complete the remaining fields manually.';

ccBillExtractJson(true, $message, [
    'data' => $data,
    'partial' => !empty($missingRequired),
    'match' => [
        'status' => $match['status'],
        'selected' => $match['selected'],
        'matches' => $match['matches'],
    ],
    'extract_token' => $pdfToken,
    'pdf_name' => $pdfName,
    'cards' => ccBillCardOptions($conn),
]);
