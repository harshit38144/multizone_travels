<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$actionPreview = trim((string) ($_POST['action'] ?? $_GET['action'] ?? ''));
if ($actionPreview !== 'export') {
    header('Content-Type: application/json; charset=utf-8');
}

function ccJson($success, $message, $extra = [])
{
    echo json_encode(array_merge([
        'success' => (bool) $success,
        'message' => (string) $message,
    ], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isset($_SESSION['role']) || (string) $_SESSION['role'] !== '1') {
    http_response_code(401);
    ccJson(false, 'Session expired. Please sign in again.');
}

require_once __DIR__ . '/../../connection.php';
require_once __DIR__ . '/../includes/credit_cards_db.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    ccJson(false, 'Database connection is unavailable.');
}

if (!ccEnsureCreditCardTables($conn)) {
    ccJson(false, 'Could not prepare credit card tables.');
}

$action = trim((string) ($_POST['action'] ?? $_GET['action'] ?? ''));
$writeActions = ['create_bank', 'save', 'delete', 'deactivate'];

if (in_array($action, $writeActions, true)) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        ccJson(false, 'Invalid request method.');
    }
    if (!ccCsrfValid($_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        ccJson(false, 'Invalid security token. Please refresh the page and try again.');
    }
}

if ($action === 'banks') {
    ccJson(true, 'Banks loaded.', ['banks' => ccFetchBanks($conn)]);
}

if ($action === 'list') {
    ccJson(true, 'Cards loaded.', [
        'cards' => ccFetchCards($conn),
        'banks' => ccFetchBanks($conn),
        'primary_cards' => ccFetchPrimaryCards($conn),
        'shared_credit_limit' => ccSharedCreditLimitTotal($conn),
    ]);
}

if ($action === 'primary_cards') {
    $excludeId = (int) ($_POST['id'] ?? $_GET['id'] ?? 0);
    ccJson(true, 'Primary cards loaded.', ['primary_cards' => ccFetchPrimaryCards($conn, $excludeId)]);
}

if ($action === 'get') {
    $card = ccFindCard($conn, (int) ($_POST['id'] ?? $_GET['id'] ?? 0));
    if (!$card) {
        ccJson(false, 'Credit card not found.');
    }
    ccJson(true, 'Card loaded.', [
        'card' => $card,
        'primary_cards' => ccFetchPrimaryCards($conn, (int) $card['id']),
    ]);
}

if ($action === 'export') {
    $cards = ccFetchCards($conn);
    $query = strtolower(trim((string) ($_GET['q'] ?? $_POST['q'] ?? '')));
    $status = trim((string) ($_GET['status'] ?? $_POST['status'] ?? 'all'));
    $bankId = trim((string) ($_GET['bank_id'] ?? $_POST['bank_id'] ?? 'all'));
    $cardType = trim((string) ($_GET['card_type'] ?? $_POST['card_type'] ?? 'all'));
    $sort = trim((string) ($_GET['sort'] ?? $_POST['sort'] ?? ''));

    $cards = array_values(array_filter($cards, static function ($card) use ($query, $status, $bankId, $cardType) {
        $hay = strtolower(($card['card_name'] ?? '') . ' ' . ($card['holder_name'] ?? '') . ' ' . ($card['bank_name'] ?? '') . ' ' . ($card['last4'] ?? '') . ' ' . ($card['card_type_label'] ?? ''));
        if ($query !== '' && strpos($hay, $query) === false) {
            return false;
        }
        if ($status !== '' && $status !== 'all' && ($card['status'] ?? '') !== $status) {
            return false;
        }
        if ($bankId !== '' && $bankId !== 'all' && (string) ($card['bank_id'] ?? '') !== (string) $bankId) {
            return false;
        }
        if ($cardType !== '' && $cardType !== 'all' && ($card['card_type'] ?? '') !== $cardType) {
            return false;
        }
        return true;
    }));

    usort($cards, static function ($a, $b) use ($sort) {
        if ($sort === 'limit') {
            return ($b['credit_limit'] <=> $a['credit_limit']);
        }
        if ($sort === 'available') {
            return ($b['available_limit'] <=> $a['available_limit']);
        }
        if ($sort === 'bank') {
            return strcasecmp((string) $a['bank_name'], (string) $b['bank_name']);
        }
        if ($sort === 'name') {
            return strcasecmp((string) $a['card_name'], (string) $b['card_name']);
        }
        return ((int) $b['id']) <=> ((int) $a['id']);
    });

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="credit-cards.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Card Name', 'Card Holder', 'Bank', 'Last 4 Digits', 'Card Type', 'Primary Card', 'Credit Limit', 'Available Limit', 'Statement Day', 'Due Day', 'Status', 'Remarks']);
    foreach ($cards as $card) {
        fputcsv($out, [
            $card['card_name'],
            $card['holder_name'],
            $card['bank_name'],
            '="' . $card['last4'] . '"',
            $card['card_type_label'],
            $card['parent_card_name'],
            number_format((float) $card['credit_limit'], 2, '.', ''),
            number_format((float) $card['available_limit'], 2, '.', ''),
            $card['statement_day'] !== null ? (string) $card['statement_day'] : '',
            $card['due_day'] !== null ? (string) $card['due_day'] : '',
            $card['status'] === 'active' ? 'Active' : 'Inactive',
            $card['remarks'],
        ]);
    }
    fclose($out);
    exit;
}

if ($action === 'create_bank') {
    $name = ccNormalizeBankName($_POST['name'] ?? '');
    if ($name === '') {
        ccJson(false, 'Bank name is required.');
    }
    if (strlen($name) > 120) {
        ccJson(false, 'Bank name must be 120 characters or fewer.');
    }
    $existing = ccFindBankByName($conn, $name);
    if ($existing) {
        ccJson(false, 'This bank already exists.', [
            'bank' => [
                'id' => (int) $existing['id'],
                'name' => (string) $existing['name'],
            ],
        ]);
    }

    $key = ccBankNameKey($name);
    $createdBy = ccCurrentUserId();
    $orgId = ccCurrentOrgId();
    $stmt = $conn->prepare('INSERT INTO credit_card_banks (org_id, name, name_key, created_by, updated_by) VALUES (?, ?, ?, ?, ?)');
    if (!$stmt) {
        ccJson(false, 'Could not create the bank.');
    }
    $stmt->bind_param('issii', $orgId, $name, $key, $createdBy, $createdBy);
    if (!$stmt->execute()) {
        $stmt->close();
        $duplicate = ccFindBankByName($conn, $name);
        if ($duplicate) {
            ccJson(false, 'This bank already exists.', [
                'bank' => [
                    'id' => (int) $duplicate['id'],
                    'name' => (string) $duplicate['name'],
                ],
            ]);
        }
        ccJson(false, 'Could not create the bank.');
    }
    $bankId = (int) $stmt->insert_id;
    $stmt->close();
    ccWriteAuditLog($conn, 'bank', $bankId, 'create', null, ['id' => $bankId, 'name' => $name]);

    ccJson(true, 'Bank created.', [
        'bank' => ['id' => $bankId, 'name' => $name],
        'banks' => ccFetchBanks($conn),
    ]);
}

if ($action === 'save') {
    $id = (int) ($_POST['id'] ?? 0);
    $validated = ccValidateCardInput($_POST, $conn, $id);
    if (empty($validated['ok'])) {
        ccJson(false, $validated['message'] ?? 'Please check the card details.');
    }
    $data = $validated['data'];

    if ($id > 0 && !ccFindCard($conn, $id)) {
        ccJson(false, 'Credit card not found.');
    }

    $orgId = ccCurrentOrgId();
    $dupSql = 'SELECT id FROM credit_cards WHERE org_id = ? AND bank_id = ? AND last4 = ? AND card_name = ?';
    if ($id > 0) {
        $dupSql .= ' AND id <> ?';
    }
    $dupSql .= ' LIMIT 1';
    $dupStmt = $conn->prepare($dupSql);
    if (!$dupStmt) {
        ccJson(false, 'Could not validate the card.');
    }
    if ($id > 0) {
        $dupStmt->bind_param('iissi', $orgId, $data['bank_id'], $data['last4'], $data['card_name'], $id);
    } else {
        $dupStmt->bind_param('iiss', $orgId, $data['bank_id'], $data['last4'], $data['card_name']);
    }
    $dupStmt->execute();
    $dupRes = $dupStmt->get_result();
    $dupRow = $dupRes ? $dupRes->fetch_assoc() : null;
    $dupStmt->close();
    if ($dupRow) {
        ccJson(false, 'A card with this name, bank, and last 4 digits already exists.');
    }

    if ($id > 0) {
        $before = ccFindCard($conn, $id);
        $updatedBy = ccCurrentUserId();
        $parentCardId = $data['parent_card_id'] ? (int) $data['parent_card_id'] : 0;
        $remarks = $data['remarks'] !== null ? (string) $data['remarks'] : '';
        $stmt = $conn->prepare(
            'UPDATE credit_cards
             SET bank_id = ?, parent_card_id = NULLIF(?, 0), card_name = ?, holder_name = ?, last4 = ?, card_type = ?,
                 credit_limit = ?, available_limit = ?, statement_day = ?, due_day = ?, status = ?, remarks = NULLIF(?, \'\'), updated_by = ?
             WHERE id = ? AND org_id = ?
             LIMIT 1'
        );
        if (!$stmt) {
            ccJson(false, 'Could not update the card.');
        }
        $stmt->bind_param(
            'iissssddiissiii',
            $data['bank_id'],
            $parentCardId,
            $data['card_name'],
            $data['holder_name'],
            $data['last4'],
            $data['card_type'],
            $data['credit_limit'],
            $data['available_limit'],
            $data['statement_day'],
            $data['due_day'],
            $data['status'],
            $remarks,
            $updatedBy,
            $id,
            $orgId
        );
        if (!$stmt->execute()) {
            $stmt->close();
            ccJson(false, 'Could not update the card.');
        }
        $stmt->close();
        if ($data['card_type'] === 'credit') {
            ccSyncAddonSharedLimits($conn, $id, $data['credit_limit'], $data['available_limit']);
        }
        $after = ccFindCard($conn, $id);
        ccWriteAuditLog($conn, 'card', $id, 'update', $before, $after);
        ccJson(true, 'Credit card updated.', [
            'card' => $after,
            'cards' => ccFetchCards($conn),
            'primary_cards' => ccFetchPrimaryCards($conn),
        ]);
    }

    $createdBy = ccCurrentUserId();
    $parentCardId = $data['parent_card_id'] ? (int) $data['parent_card_id'] : 0;
    $remarks = $data['remarks'] !== null ? (string) $data['remarks'] : '';
    $stmt = $conn->prepare(
        'INSERT INTO credit_cards
            (org_id, bank_id, parent_card_id, card_name, holder_name, last4, card_type, credit_limit, available_limit, statement_day, due_day, status, remarks, created_by, updated_by)
         VALUES (?, ?, NULLIF(?, 0), ?, ?, ?, ?, ?, ?, ?, ?, ?, NULLIF(?, \'\'), ?, ?)'
    );
    if (!$stmt) {
        ccJson(false, 'Could not save the card.');
    }
    $stmt->bind_param(
        'iiissssddiissii',
        $orgId,
        $data['bank_id'],
        $parentCardId,
        $data['card_name'],
        $data['holder_name'],
        $data['last4'],
        $data['card_type'],
        $data['credit_limit'],
        $data['available_limit'],
        $data['statement_day'],
        $data['due_day'],
        $data['status'],
        $remarks,
        $createdBy,
        $createdBy
    );
    if (!$stmt->execute()) {
        $stmt->close();
        ccJson(false, 'Could not save the card.');
    }
    $newId = (int) $stmt->insert_id;
    $stmt->close();
    $saved = ccFindCard($conn, $newId);
    ccWriteAuditLog($conn, 'card', $newId, 'create', null, $saved);

    ccJson(true, 'Credit card saved.', [
        'card' => $saved,
        'cards' => ccFetchCards($conn),
        'primary_cards' => ccFetchPrimaryCards($conn),
    ]);
}

if ($action === 'delete') {
    $id = (int) ($_POST['id'] ?? 0);
    $before = ccFindCard($conn, $id);
    if (!$before) {
        ccJson(false, 'Credit card not found.');
    }
    if (ccCardHasLedgerRows($conn, $id) || !empty($before['has_addons'])) {
        ccJson(false, 'This card has financial records or linked add-on cards and cannot be deleted. Deactivate it instead.', [
            'can_deactivate' => true,
        ]);
    }
    $orgId = ccCurrentOrgId();
    $stmt = $conn->prepare('DELETE FROM credit_cards WHERE id = ? AND org_id = ? LIMIT 1');
    if (!$stmt) {
        ccJson(false, 'Could not delete the card.');
    }
    $stmt->bind_param('ii', $id, $orgId);
    if (!$stmt->execute() || $stmt->affected_rows < 1) {
        $stmt->close();
        ccJson(false, 'Could not delete the card.');
    }
    $stmt->close();
    ccWriteAuditLog($conn, 'card', $id, 'delete', $before, null);
    ccJson(true, 'Credit card deleted.', [
        'cards' => ccFetchCards($conn),
        'primary_cards' => ccFetchPrimaryCards($conn),
    ]);
}

if ($action === 'deactivate') {
    $id = (int) ($_POST['id'] ?? 0);
    $before = ccFindCard($conn, $id);
    if (!$before) {
        ccJson(false, 'Credit card not found.');
    }
    if (($before['status'] ?? '') === 'inactive') {
        ccJson(true, 'Credit card is already inactive.', [
            'card' => $before,
            'cards' => ccFetchCards($conn),
        ]);
    }
    $orgId = ccCurrentOrgId();
    $updatedBy = ccCurrentUserId();
    $stmt = $conn->prepare('UPDATE credit_cards SET status = \'inactive\', updated_by = ? WHERE id = ? AND org_id = ? LIMIT 1');
    if (!$stmt) {
        ccJson(false, 'Could not deactivate the card.');
    }
    $stmt->bind_param('iii', $updatedBy, $id, $orgId);
    if (!$stmt->execute()) {
        $stmt->close();
        ccJson(false, 'Could not deactivate the card.');
    }
    $stmt->close();
    $after = ccFindCard($conn, $id);
    ccWriteAuditLog($conn, 'card', $id, 'deactivate', $before, $after);
    ccJson(true, 'Credit card deactivated.', [
        'card' => $after,
        'cards' => ccFetchCards($conn),
        'primary_cards' => ccFetchPrimaryCards($conn),
    ]);
}

ccJson(false, 'Unknown action.');
