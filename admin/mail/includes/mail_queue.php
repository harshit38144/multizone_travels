<?php

require_once dirname(__DIR__, 3) . '/vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as MailException;

function mailQueueDir(): string
{
    $dir = dirname(__DIR__) . '/queue_files';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    return $dir;
}

function mailQueueFinishResponse(array $payload): void
{
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        header('Connection: close');
        header('Content-Length: ' . strlen((string) $json));
    }
    echo $json;
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
        return;
    }
    flush();
}

function mailQueueSafeName(string $name): string
{
    $name = basename(str_replace('\\', '/', $name));
    $name = preg_replace('/[^A-Za-z0-9._-]+/', '_', $name) ?: 'attachment';
    return substr($name, 0, 180);
}

function mailQueueStoreAttachment(string $batchId, array $file): array
{
    if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
        return ['path' => null, 'name' => null];
    }
    $original = mailQueueSafeName((string) ($file['name'] ?? 'attachment'));
    $stored = $batchId . '_' . $original;
    $dest = mailQueueDir() . '/' . $stored;
    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        throw new RuntimeException('Could not store the email attachment.');
    }
    return ['path' => $dest, 'name' => (string) ($file['name'] ?? $original)];
}

function mailQueueJobsForBatch(mysqli $conn, int $adminId, string $batchId): array
{
    $stmt = $conn->prepare(
        'SELECT id, batch_id, status, to_email, error_message, updated_at
         FROM mail_send_queue
         WHERE admin_id = ? AND batch_id = ?
         ORDER BY id ASC'
    );
    if (!$stmt) {
        return [];
    }
    $stmt->bind_param('is', $adminId, $batchId);
    $stmt->execute();
    $res = $stmt->get_result();
    $rows = [];
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = $row;
        }
    }
    $stmt->close();
    return $rows;
}

function mailQueueBatchStatus(array $jobs): string
{
    if (!$jobs) {
        return 'missing';
    }
    $failed = false;
    foreach ($jobs as $job) {
        $status = (string) ($job['status'] ?? '');
        if ($status === 'queued' || $status === 'sending') {
            return 'sending';
        }
        if ($status === 'failed') {
            $failed = true;
        }
    }
    return $failed ? 'failed' : 'sent';
}

function mailQueueFindBatchByRequest(mysqli $conn, int $adminId, string $requestKey): ?string
{
    $stmt = $conn->prepare('SELECT batch_id FROM mail_send_queue WHERE admin_id = ? AND request_key = ? LIMIT 1');
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('is', $adminId, $requestKey);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return $row ? (string) $row['batch_id'] : null;
}

function mailQueueRecordSentCopy(mysqli $conn, int $adminId, array $smtpCfg, string $toAddr, string $subject, string $body): void
{
    $account = mailGetAccount($conn, $adminId);
    if (!$account) {
        return;
    }
    $stmt = $conn->prepare(
        'INSERT INTO mail_messages
        (account_id, folder, message_uid, subject, from_email, from_name, to_json, body_html, is_read, sent_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, NOW())'
    );
    if (!$stmt) {
        return;
    }
    $folder = 'Sent';
    $uid = 'local_' . time() . '_' . mt_rand(1000, 9999);
    $fromEmail = (string) ($smtpCfg['from_email'] ?? '');
    $fromName = (string) ($smtpCfg['from_name'] ?? '');
    $toJson = json_encode([['email' => $toAddr]]);
    $accId = (int) $account['id'];
    $stmt->bind_param('isssssss', $accId, $folder, $uid, $subject, $fromEmail, $fromName, $toJson, $body);
    $stmt->execute();
    $stmt->close();
}

function mailQueueSendJob(mysqli $conn, array $job): array
{
    $adminId = (int) $job['admin_id'];
    $senderId = (int) $job['sender_id'];
    mailSeedSmtpMasterFromLegacy($conn);
    $resolved = mailResolveSendSmtp($conn, $senderId, $adminId);
    if (!$resolved || empty($resolved['config']['host'])) {
        return ['ok' => false, 'message' => 'No SMTP configuration found.'];
    }
    $smtpCfg = $resolved['config'];
    $toAddr = (string) $job['to_email'];
    $subject = (string) $job['subject'];
    $body = (string) $job['body'];
    $attachmentPath = (string) ($job['attachment_path'] ?? '');
    $attachmentName = (string) ($job['attachment_name'] ?? 'attachment');

    if ($attachmentPath !== '' && !is_file($attachmentPath)) {
        return ['ok' => false, 'message' => 'The quotation attachment could not be found.'];
    }

    $mail = new PHPMailer(true);
    try {
        mailApplySmtp($mail, $smtpCfg);
        $mail->CharSet = 'UTF-8';
        $mail->Encoding = PHPMailer::ENCODING_BASE64;
        $mail->Timeout = 25;
        $mail->SMTPKeepAlive = false;
        $mail->addAddress($toAddr);
        $replyTo = (string) ($smtpCfg['from_email'] ?? '');
        if ($replyTo !== '') {
            $mail->addReplyTo($replyTo);
        }
        if ($attachmentPath !== '') {
            $mail->addAttachment($attachmentPath, $attachmentName !== '' ? $attachmentName : 'attachment');
        }
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $body !== '' ? $body : '<p></p>';
        $mail->AltBody = strip_tags($body);
        $mail->send();
    } catch (MailException $e) {
        return ['ok' => false, 'message' => $mail->ErrorInfo ?: $e->getMessage()];
    } catch (Throwable $e) {
        return ['ok' => false, 'message' => $e->getMessage()];
    }

    mailQueueRecordSentCopy($conn, $adminId, $smtpCfg, $toAddr, $subject, $body);
    return ['ok' => true, 'message' => 'Email sent successfully.'];
}

function mailQueueClaimJob(mysqli $conn, int $jobId): bool
{
    $stmt = $conn->prepare(
        "UPDATE mail_send_queue
         SET status = 'sending', error_message = NULL, updated_at = NOW()
         WHERE id = ?
           AND (
                status = 'queued'
                OR (status = 'sending' AND updated_at < DATE_SUB(NOW(), INTERVAL 3 MINUTE))
           )"
    );
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('i', $jobId);
    $stmt->execute();
    $claimed = $stmt->affected_rows === 1;
    $stmt->close();
    return $claimed;
}

function mailQueueMarkJob(mysqli $conn, int $jobId, string $status, string $error = ''): void
{
    if ($status === 'sent') {
        $stmt = $conn->prepare(
            "UPDATE mail_send_queue
             SET status = 'sent', error_message = NULL, sent_at = NOW(), updated_at = NOW()
             WHERE id = ?"
        );
        if ($stmt) {
            $stmt->bind_param('i', $jobId);
            $stmt->execute();
            $stmt->close();
        }
        return;
    }
    $error = substr($error, 0, 500);
    $stmt = $conn->prepare(
        "UPDATE mail_send_queue
         SET status = 'failed', error_message = ?, updated_at = NOW()
         WHERE id = ?"
    );
    if ($stmt) {
        $stmt->bind_param('si', $error, $jobId);
        $stmt->execute();
        $stmt->close();
    }
}

function mailQueueProcessBatch(mysqli $conn, int $adminId, string $batchId): void
{
    ignore_user_abort(true);
    set_time_limit(180);
    mailReleaseSession();

    $stmt = $conn->prepare(
        'SELECT * FROM mail_send_queue WHERE admin_id = ? AND batch_id = ? ORDER BY id ASC'
    );
    if (!$stmt) {
        return;
    }
    $stmt->bind_param('is', $adminId, $batchId);
    $stmt->execute();
    $res = $stmt->get_result();
    $jobs = [];
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $jobs[] = $row;
        }
    }
    $stmt->close();

    foreach ($jobs as $job) {
        $jobId = (int) $job['id'];
        if (!mailQueueClaimJob($conn, $jobId)) {
            continue;
        }
        $result = mailQueueSendJob($conn, $job);
        if (!empty($result['ok'])) {
            mailQueueMarkJob($conn, $jobId, 'sent');
        } else {
            mailQueueMarkJob($conn, $jobId, 'failed', (string) ($result['message'] ?? 'Send failed.'));
        }
    }
}

function mailQueueRequeueFailed(mysqli $conn, int $adminId, string $batchId): int
{
    $stmt = $conn->prepare(
        "UPDATE mail_send_queue
         SET status = 'queued', error_message = NULL, updated_at = NOW()
         WHERE admin_id = ? AND batch_id = ? AND status = 'failed'"
    );
    if (!$stmt) {
        return 0;
    }
    $stmt->bind_param('is', $adminId, $batchId);
    $stmt->execute();
    $changed = $stmt->affected_rows;
    $stmt->close();
    return max(0, (int) $changed);
}
