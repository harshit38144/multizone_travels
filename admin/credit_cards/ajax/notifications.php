<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: application/json; charset=utf-8');

function ccNtJson($success, $message, $extra = [])
{
    echo json_encode(array_merge([
        'success' => (bool) $success,
        'message' => (string) $message,
    ], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isset($_SESSION['role']) || (string) $_SESSION['role'] !== '1') {
    http_response_code(401);
    ccNtJson(false, 'Session expired. Please sign in again.');
}

require_once __DIR__ . '/../../connection.php';
require_once __DIR__ . '/../includes/credit_card_notifications_db.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    ccNtJson(false, 'Database connection is unavailable.');
}
if (!ccEnsureCreditCardTables($conn)) {
    ccNtJson(false, 'Could not prepare credit card tables.');
}
if (!ccCanManageCreditCardNotifications()) {
    http_response_code(403);
    ccNtJson(false, 'You are not authorized to manage credit card notifications.');
}

$action = trim((string) ($_POST['action'] ?? $_GET['action'] ?? ''));
$writeActions = ['mark_read', 'mark_all_read', 'save_settings', 'process'];
if (in_array($action, $writeActions, true)) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        ccNtJson(false, 'Invalid request method.');
    }
    if (!ccCsrfValid($_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        ccNtJson(false, 'Invalid security token. Please refresh the page and try again.');
    }
}

function ccNtPayload($conn, $message)
{
    $notifications = ccFetchCreditCardNotifications($conn, true);
    ccNtJson(true, $message, [
        'notifications' => $notifications,
        'summary' => ccCreditCardNotificationSummary($notifications),
        'settings' => ccReminderSettings($conn),
    ]);
}

if ($action === 'list') {
    ccProcessCreditCardReminders($conn);
    ccNtPayload($conn, 'Notifications loaded.');
}

if ($action === 'mark_read') {
    if (!ccMarkCreditCardNotificationRead($conn, (int) ($_POST['id'] ?? 0))) {
        ccNtJson(false, 'Could not mark the notification as read.');
    }
    ccNtPayload($conn, 'Notification marked as read.');
}

if ($action === 'mark_all_read') {
    if (!ccMarkAllCreditCardNotificationsRead($conn)) {
        ccNtJson(false, 'Could not mark notifications as read.');
    }
    ccNtPayload($conn, 'All notifications marked as read.');
}

if ($action === 'save_settings') {
    $saved = ccSaveReminderSettings($conn, $_POST);
    if (empty($saved['ok'])) {
        ccNtJson(false, $saved['message'] ?? 'Could not save reminder settings.');
    }
    ccProcessCreditCardReminders($conn);
    ccNtPayload($conn, $saved['message']);
}

if ($action === 'process') {
    $result = ccProcessCreditCardReminders($conn);
    if (empty($result['ok'])) {
        ccNtJson(false, $result['message'] ?? 'Could not process reminders.');
    }
    ccNtPayload($conn, $result['message']);
}

ccNtJson(false, 'Unknown action.');
