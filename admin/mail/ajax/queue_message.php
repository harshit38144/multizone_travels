<?php
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../includes/mail_queue.php';

header('Content-Type: application/json; charset=utf-8');

function mailQueueJson($ok, $msg, $extra = [])
{
    echo json_encode(array_merge(['success' => (bool) $ok, 'message' => (string) $msg], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    mailQueueJson(false, 'Invalid request.');
}

$adminId = mailGetAdminId();
if ($adminId <= 0) {
    mailQueueJson(false, 'Session expired. Please sign in again.');
}

$requestKey = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($_POST['request_key'] ?? ''));
$senderId = (int) ($_POST['sender_id'] ?? 0);
$subject = trim((string) ($_POST['subject'] ?? ''));
$body = (string) ($_POST['body'] ?? '');
$recipients = $_POST['to'] ?? [];
if (!is_array($recipients)) {
    $recipients = [$recipients];
}
$emails = [];
foreach ($recipients as $recipient) {
    $email = strtolower(trim((string) $recipient));
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        mailQueueJson(false, 'Please enter a valid recipient email address.');
    }
    $emails[$email] = $email;
}
$emails = array_values($emails);

if ($requestKey === '' || strlen($requestKey) < 8) {
    mailQueueJson(false, 'Missing send request.');
}
if (!$emails || $subject === '') {
    mailQueueJson(false, 'To and Subject are required.');
}

mailSeedSmtpMasterFromLegacy($conn);
$resolved = mailResolveSendSmtp($conn, $senderId, $adminId);
if (!$resolved || empty($resolved['config']['host'])) {
    mailQueueJson(false, 'No SMTP configuration found. Select a sender or configure Email Master.');
}

$existingBatch = mailQueueFindBatchByRequest($conn, $adminId, $requestKey);
if ($existingBatch) {
    $jobs = mailQueueJobsForBatch($conn, $adminId, $existingBatch);
    mailQueueFinishResponse([
        'success' => true,
        'message' => 'Email queued.',
        'batch_id' => $existingBatch,
        'status' => mailQueueBatchStatus($jobs),
    ]);
    mailQueueProcessBatch($conn, $adminId, $existingBatch);
    exit;
}

$batchId = bin2hex(random_bytes(12));
try {
    $attachment = ['path' => null, 'name' => null];
    if (!empty($_FILES['attachment']) && is_array($_FILES['attachment'])) {
        $uploadError = (int) ($_FILES['attachment']['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($uploadError !== UPLOAD_ERR_NO_FILE && $uploadError !== UPLOAD_ERR_OK) {
            mailQueueJson(false, 'The quotation attachment could not be uploaded.');
        }
        if ($uploadError === UPLOAD_ERR_OK) {
            $attachment = mailQueueStoreAttachment($batchId, $_FILES['attachment']);
        }
    }
} catch (Throwable $e) {
    mailQueueJson(false, 'The quotation attachment could not be stored.');
}

$stmt = $conn->prepare(
    'INSERT INTO mail_send_queue
    (batch_id, request_key, admin_id, status, sender_id, to_email, subject, body, attachment_path, attachment_name)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
);
if (!$stmt) {
    mailQueueJson(false, 'Could not queue the email.');
}

$status = 'queued';
foreach ($emails as $email) {
    $path = $attachment['path'] !== null ? (string) $attachment['path'] : '';
    $name = $attachment['name'] !== null ? (string) $attachment['name'] : '';
    $stmt->bind_param(
        'ssisisssss',
        $batchId,
        $requestKey,
        $adminId,
        $status,
        $senderId,
        $email,
        $subject,
        $body,
        $path,
        $name
    );
    if (!$stmt->execute()) {
        $stmt->close();
        mailQueueJson(false, 'Could not queue the email.');
    }
}
$stmt->close();

mailQueueFinishResponse([
    'success' => true,
    'message' => 'Email queued.',
    'batch_id' => $batchId,
    'status' => 'queued',
]);
mailQueueProcessBatch($conn, $adminId, $batchId);
exit;
