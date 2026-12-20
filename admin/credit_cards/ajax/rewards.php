<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$actionPreview = trim((string) ($_POST['action'] ?? $_GET['action'] ?? ''));
$downloadActions = ['export_excel', 'export_pdf', 'print'];
if (!in_array($actionPreview, $downloadActions, true)) {
    header('Content-Type: application/json; charset=utf-8');
}

function ccRewardJson($success, $message, $extra = [])
{
    echo json_encode(array_merge([
        'success' => (bool) $success,
        'message' => (string) $message,
    ], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isset($_SESSION['role']) || (string) $_SESSION['role'] !== '1') {
    http_response_code(401);
    if (in_array($actionPreview, $downloadActions, true)) {
        exit('Session expired. Please sign in again.');
    }
    ccRewardJson(false, 'Session expired. Please sign in again.');
}

require_once __DIR__ . '/../../connection.php';
require_once __DIR__ . '/../includes/credit_card_rewards_db.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    ccRewardJson(false, 'Database connection is unavailable.');
}
if (!ccEnsureCreditCardTables($conn)) {
    ccRewardJson(false, 'Could not prepare credit card tables.');
}
if (!ccCanManageCreditCardRewards()) {
    http_response_code(403);
    if (in_array($actionPreview, $downloadActions, true)) {
        exit('You are not authorized to manage credit card rewards.');
    }
    ccRewardJson(false, 'You are not authorized to manage credit card rewards.');
}

$action = trim((string) ($_POST['action'] ?? $_GET['action'] ?? ''));
$writeActions = ['save', 'correct'];
if (in_array($action, $writeActions, true)) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        ccRewardJson(false, 'Invalid request method.');
    }
    if (!ccCsrfValid($_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        ccRewardJson(false, 'Invalid security token. Please refresh the page and try again.');
    }
}

$source = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET;
$filters = ccRewardFiltersFromRequest($source);
$allRewards = ccFetchRewards($conn);
$rewards = ccFilterRewards($allRewards, $filters);
$summary = ccRewardSummary($rewards);

function ccRewardResponse($conn, $message, $extra = [])
{
    $rewards = ccFetchRewards($conn);
    ccRewardJson(true, $message, array_merge([
        'rewards' => $rewards,
        'summary' => ccRewardSummary($rewards),
        'cards' => ccRewardCardOptions($conn),
    ], $extra));
}

if ($action === 'list') {
    ccRewardJson(true, 'Rewards loaded.', [
        'rewards' => $rewards,
        'summary' => $summary,
        'cards' => ccRewardCardOptions($conn),
        'types' => ccRewardTypeCatalog(),
        'can_manage' => ccCanManageCreditCardRewards(),
    ]);
}

if ($action === 'get') {
    $detail = ccRewardDetail($conn, (int) ($source['id'] ?? 0));
    if (!$detail) {
        ccRewardJson(false, 'Reward entry not found.');
    }
    ccRewardJson(true, 'Reward entry loaded.', $detail);
}

if ($action === 'save') {
    $validated = ccValidateRewardInput($_POST, $conn);
    if (empty($validated['ok'])) {
        ccRewardJson(false, $validated['message'] ?? 'Please check the reward details.');
    }
    $saved = ccSaveReward($conn, $validated['data']);
    if (empty($saved['ok'])) {
        ccRewardJson(false, $saved['message'] ?? 'Could not save the reward entry.');
    }
    ccRewardResponse($conn, $saved['message'], ['reward' => $saved['reward']]);
}

if ($action === 'correct') {
    $rewardId = (int) ($_POST['id'] ?? 0);
    $current = ccFindReward($conn, $rewardId);
    if (!$current) {
        ccRewardJson(false, 'Reward entry not found.');
    }
    $validated = ccValidateRewardInput($_POST, $conn, $rewardId, $current);
    if (empty($validated['ok'])) {
        ccRewardJson(false, $validated['message'] ?? 'Please check the correction details.');
    }
    $saved = ccCorrectReward($conn, $rewardId, $validated['data']);
    if (empty($saved['ok'])) {
        ccRewardJson(false, $saved['message'] ?? 'Could not correct the reward entry.');
    }
    ccRewardResponse($conn, $saved['message'], ['reward' => $saved['reward']]);
}

if ($action === 'export_excel') {
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="credit-card-rewards.xls"');
    echo "\xEF\xBB\xBF";
    echo '<table><tr>';
    foreach (ccRewardExportHeaders() as $header) {
        echo '<th>' . htmlspecialchars($header, ENT_QUOTES, 'UTF-8') . '</th>';
    }
    echo '</tr>';
    foreach (ccRewardExportRows($rewards) as $row) {
        echo '<tr>';
        foreach ($row as $index => $cell) {
            $value = (string) $cell;
            if ($index === 3) {
                $value = '="' . $value . '"';
            }
            echo '<td>' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '</td>';
        }
        echo '</tr>';
    }
    echo '</table>';
    exit;
}

if ($action === 'export_pdf') {
    $pdf = ccBuildRewardsPdf($rewards, $summary);
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="credit-card-rewards.pdf"');
    header('Content-Length: ' . strlen($pdf));
    header('X-Content-Type-Options: nosniff');
    echo $pdf;
    exit;
}

if ($action === 'print') {
    header('Content-Type: text/html; charset=utf-8');
    echo ccRewardsPrintHtml($rewards, $summary);
    exit;
}

ccRewardJson(false, 'Unknown action.');
