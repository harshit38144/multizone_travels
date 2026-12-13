<?php
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../includes/mail_queue.php';

header('Content-Type: application/json; charset=utf-8');

$adminId = mailGetAdminId();
$batchId = preg_replace('/[^A-Za-z0-9]/', '', (string) ($_GET['batch_id'] ?? $_POST['batch_id'] ?? ''));
$requestKey = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($_GET['request_key'] ?? $_POST['request_key'] ?? ''));
if ($adminId <= 0 || ($batchId === '' && $requestKey === '')) {
    echo json_encode(['success' => false, 'message' => 'Missing batch.']);
    exit;
}
if ($batchId === '') {
    $batchId = (string) (mailQueueFindBatchByRequest($conn, $adminId, $requestKey) ?: '');
}

$jobs = mailQueueJobsForBatch($conn, $adminId, $batchId);
if (!$jobs) {
    echo json_encode(['success' => false, 'message' => 'Email job was not found.', 'status' => 'missing']);
    exit;
}

echo json_encode([
    'success' => true,
    'batch_id' => $batchId,
    'status' => mailQueueBatchStatus($jobs),
    'jobs' => array_map(static function ($job) {
        return [
            'id' => (int) $job['id'],
            'status' => (string) $job['status'],
            'to' => (string) $job['to_email'],
        ];
    }, $jobs),
], JSON_UNESCAPED_UNICODE);
