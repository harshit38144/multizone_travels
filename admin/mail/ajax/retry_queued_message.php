<?php
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../includes/mail_queue.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request.']);
    exit;
}

$adminId = mailGetAdminId();
$batchId = preg_replace('/[^A-Za-z0-9]/', '', (string) ($_POST['batch_id'] ?? ''));
if ($adminId <= 0 || $batchId === '') {
    echo json_encode(['success' => false, 'message' => 'Missing batch.']);
    exit;
}

$jobs = mailQueueJobsForBatch($conn, $adminId, $batchId);
if (!$jobs) {
    echo json_encode(['success' => false, 'message' => 'The failed email is no longer available to retry.']);
    exit;
}

mailQueueRequeueFailed($conn, $adminId, $batchId);
$jobs = mailQueueJobsForBatch($conn, $adminId, $batchId);

mailQueueFinishResponse([
    'success' => true,
    'message' => 'Email queued.',
    'batch_id' => $batchId,
    'status' => mailQueueBatchStatus($jobs),
]);
mailQueueProcessBatch($conn, $adminId, $batchId);
exit;
