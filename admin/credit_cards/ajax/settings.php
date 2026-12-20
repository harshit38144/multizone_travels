<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: application/json; charset=utf-8');

function ccSettingsJson($success, $message, $extra = [])
{
    echo json_encode(array_merge([
        'success' => (bool) $success,
        'message' => (string) $message,
    ], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isset($_SESSION['role']) || (string) $_SESSION['role'] !== '1') {
    http_response_code(401);
    ccSettingsJson(false, 'Session expired. Please sign in again.');
}

require_once __DIR__ . '/../../connection.php';
require_once __DIR__ . '/../includes/credit_card_notifications_db.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    ccSettingsJson(false, 'Database connection is unavailable.');
}
if (!ccEnsureCreditCardTables($conn)) {
    ccSettingsJson(false, 'Could not prepare credit card tables.');
}
if (!ccCanManageCreditCardNotifications()) {
    http_response_code(403);
    ccSettingsJson(false, 'You are not authorized to manage credit card settings.');
}

$action = trim((string) ($_POST['action'] ?? $_GET['action'] ?? 'load'));
if ($action === 'save') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        ccSettingsJson(false, 'Invalid request method.');
    }
    if (!ccCsrfValid($_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        ccSettingsJson(false, 'Invalid security token. Please refresh the page and try again.');
    }

    $organization = trim((string) ($_POST['organization_name'] ?? ''));
    if ($organization === '' || strlen($organization) > 120) {
        ccSettingsJson(false, 'Enter an organization name of 120 characters or fewer.');
    }
    ccSetSetting($conn, 'organization_name', $organization);
    ccSetSetting($conn, 'currency', 'INR');
    $saved = ccSaveReminderSettings($conn, $_POST);
    if (empty($saved['ok'])) {
        ccSettingsJson(false, $saved['message'] ?? 'Could not save reminder settings.');
    }
    ccWriteAuditLog($conn, 'settings', 0, 'update', null, [
        'organization_name' => $organization,
        'currency' => 'INR',
        'reminders' => $saved['settings'],
    ]);
    ccSettingsJson(true, 'Credit card settings saved.', [
        'organization_name' => $organization,
        'currency' => 'INR',
        'settings' => $saved['settings'],
    ]);
}

ccSettingsJson(true, 'Credit card settings loaded.', [
    'organization_name' => ccGetSetting($conn, 'organization_name', 'Multizone Travels'),
    'currency' => ccGetSetting($conn, 'currency', 'INR'),
    'settings' => ccReminderSettings($conn),
    'cron_token_set' => ccReminderCronToken($conn) !== '',
    'last_run' => ccGetSetting($conn, 'reminder_last_run_at', ''),
]);
