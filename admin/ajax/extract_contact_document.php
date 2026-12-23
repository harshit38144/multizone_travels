<?php
/**
 * Add/Edit Contact: extract printed contact details from an uploaded card, PDF, or image.
 */

@ini_set('display_errors', '0');
@ini_set('html_errors', '0');
error_reporting(E_ALL);
ob_start();

require_once __DIR__ . '/../connection.php';
require_once __DIR__ . '/../includes/lead_contacts_db.php';
require_once __DIR__ . '/../includes/contact_doc_ocr.php';

function lcContactExtractJson(bool $ok, string $msg, array $extra = []): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode(array_merge(['success' => $ok, 'message' => $msg], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    lcRequireAdmin();

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        lcContactExtractJson(false, 'Invalid request method.');
    }

    if (empty($_POST['consent']) || (string) $_POST['consent'] !== '1') {
        lcContactExtractJson(false, 'Confirm before sending this document to the external AI service.');
    }

    if (!lcContactOcrAvailable()) {
        lcContactExtractJson(false, 'AI document reading is not enabled. Configure the Gemini key in crm/includes/ai_config.local.php.');
    }

    $file = $_FILES['document'] ?? ($_FILES['file'] ?? null);
    if (empty($_FILES) || !is_array($file) || !isset($file['tmp_name'])) {
        if (empty($_FILES)) {
            $postMax = ini_get('post_max_size');
            lcContactExtractJson(false, 'No file was received. The file may exceed the server limit (post_max_size=' . $postMax . '). Try a smaller PDF or image.');
        }
        lcContactExtractJson(false, 'Choose a business card, screenshot, PDF, or image.');
    }

    $uploadErrors = [
        UPLOAD_ERR_INI_SIZE => 'The file is larger than the server upload limit.',
        UPLOAD_ERR_FORM_SIZE => 'The file is too large.',
        UPLOAD_ERR_PARTIAL => 'The upload was interrupted. Please try again.',
        UPLOAD_ERR_NO_FILE => 'Choose a business card, screenshot, PDF, or image.',
        UPLOAD_ERR_NO_TMP_DIR => 'Server upload folder is missing.',
        UPLOAD_ERR_CANT_WRITE => 'Server could not write the uploaded file.',
    ];
    $errCode = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($errCode !== UPLOAD_ERR_OK) {
        lcContactExtractJson(false, $uploadErrors[$errCode] ?? 'Upload failed. Please try again.');
    }
    if (!is_uploaded_file((string) $file['tmp_name'])) {
        lcContactExtractJson(false, 'Upload failed. Please try again.');
    }

    $origName = (string) ($file['name'] ?? 'document');
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    $mime = '';
    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo) {
            $mime = (string) finfo_file($finfo, (string) $file['tmp_name']);
            finfo_close($finfo);
        }
    }
    if ($mime === 'image/jpg') {
        $mime = 'image/jpeg';
    }
    $mimeExt = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
        'application/pdf' => 'pdf',
    ];
    if (($ext === '' || $ext === 'blob') && isset($mimeExt[$mime])) {
        $ext = $mimeExt[$mime];
    }
    if (!in_array($ext, lcContactOcrAllowedExtensions(), true)) {
        lcContactExtractJson(false, 'Supported files: JPG, PNG, WEBP, GIF, PDF.');
    }

    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0) {
        lcContactExtractJson(false, 'The uploaded file is empty.');
    }
    if ($size > qdocMaxBytes()) {
        lcContactExtractJson(false, 'File size exceeds ' . qdocMaxMbLabel() . ' MB. Please use a smaller file.');
    }

    if ($mime === '' || $mime === 'application/octet-stream') {
        $map = [
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            'pdf' => 'application/pdf',
        ];
        $mime = $map[$ext] ?? 'application/octet-stream';
    }
    $allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'application/pdf', 'application/octet-stream'];
    if (!in_array($mime, $allowedMimes, true)) {
        lcContactExtractJson(false, 'That file type is not supported. Use JPG, PNG, WEBP, GIF, or PDF.');
    }

    @ini_set('memory_limit', '512M');
    @ini_set('max_execution_time', '300');
    @set_time_limit(300);

    $ocr = lcContactOcrExtract((string) $file['tmp_name'], $mime, $ext);
    if (empty($ocr['ok'])) {
        $err = trim((string) ($ocr['error'] ?? ''));
        if ($err === '') {
            $err = 'The document could not be read. Please try a clearer PDF or image.';
        }
        lcContactExtractJson(false, $err, [
            'http_code' => (int) ($ocr['http_code'] ?? 0),
            'elapsed_ms' => (int) ($ocr['elapsed_ms'] ?? 0),
        ]);
    }

    $result = is_array($ocr['result'] ?? null) ? $ocr['result'] : lcContactOcrNormalize([]);
    if (!lcContactOcrHasAny($result)) {
        lcContactExtractJson(true, 'No contact details were printed clearly enough to fill. Enter them manually.', [
            'data' => $result,
            'file_name' => $origName,
            'model' => (string) ($ocr['model'] ?? ''),
            'elapsed_ms' => (int) ($ocr['elapsed_ms'] ?? 0),
        ]);
    }

    lcContactExtractJson(true, 'Contact details were read from the document. Review and edit them before saving.', [
        'data' => $result,
        'file_name' => $origName,
        'model' => (string) ($ocr['model'] ?? ''),
        'elapsed_ms' => (int) ($ocr['elapsed_ms'] ?? 0),
    ]);
} catch (Throwable $e) {
    if (function_exists('crmAiLog')) {
        crmAiLog('contact_doc_endpoint_exception', ['error' => $e->getMessage()]);
    }
    lcContactExtractJson(false, 'Document reading failed. Please try again with a clearer PDF or image.');
}
