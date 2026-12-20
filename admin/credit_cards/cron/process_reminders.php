<?php
/**
 * Credit card bill reminder processor.
 *
 * ServerByt / cPanel cron examples:
 *   php /home/USER/public_html/admin/credit_cards/cron/process_reminders.php
 *   wget -q -O /dev/null "https://YOUR-DOMAIN/admin/credit_cards/cron/process_reminders.php?token=CRON_TOKEN"
 *
 * CLI uses the same database bootstrap as the admin panel. HTTP requests must
 * include the organization reminder_cron_token from the Notifications page.
 */

$isCli = (PHP_SAPI === 'cli' || PHP_SAPI === 'phpdbg');
if (!$isCli) {
    header('Content-Type: application/json; charset=utf-8');
}

require_once __DIR__ . '/../../connection.php';
require_once __DIR__ . '/../includes/credit_card_notifications_db.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    $message = 'Database connection is unavailable.';
    if ($isCli) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
    echo json_encode(['success' => false, 'message' => $message]);
    exit;
}

if (!ccEnsureCreditCardTables($conn)) {
    $message = 'Could not prepare credit card tables.';
    if ($isCli) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
    echo json_encode(['success' => false, 'message' => $message]);
    exit;
}

if (!$isCli) {
    $token = trim((string) ($_GET['token'] ?? $_POST['token'] ?? ''));
    $expected = ccReminderCronToken($conn);
    if ($token === '' || !hash_equals($expected, $token)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Invalid cron token.']);
        exit;
    }
}

$result = ccProcessCreditCardReminders($conn);
$payload = [
    'success' => !empty($result['ok']),
    'locked' => !empty($result['locked']),
    'processed' => (int) ($result['processed'] ?? 0),
    'message' => (string) ($result['message'] ?? ''),
];

if ($isCli) {
    echo ($payload['success'] ? 'OK' : 'LOCKED') . ' processed=' . $payload['processed'] . ' ' . $payload['message'] . PHP_EOL;
    exit(!empty($result['locked']) ? 2 : ($payload['success'] ? 0 : 1));
}

echo json_encode($payload, JSON_UNESCAPED_UNICODE);
