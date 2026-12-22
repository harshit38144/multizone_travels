<?php

require_once __DIR__ . '/credit_cards_db.php';

function ccFormatDateDmy($date): string
{
    $date = trim((string) $date);
    if ($date === '' || $date === '0000-00-00') {
        return '';
    }
    $ts = strtotime($date);
    return $ts ? date('d/m/Y', $ts) : '';
}

function ccMonthLabel($year, $month): string
{
    $year = (int) $year;
    $month = (int) $month;
    if ($year < 2000 || $month < 1 || $month > 12) {
        return '';
    }
    return date('M Y', strtotime(sprintf('%04d-%02d-01', $year, $month)));
}

function ccParseBillMonth($value): array
{
    $raw = trim((string) $value);
    if (preg_match('/^(\d{4})-(\d{2})$/', $raw, $m)) {
        $year = (int) $m[1];
        $month = (int) $m[2];
        if ($month >= 1 && $month <= 12) {
            return ['year' => $year, 'month' => $month];
        }
    }
    $ts = strtotime('01 ' . $raw);
    if ($ts) {
        return ['year' => (int) date('Y', $ts), 'month' => (int) date('n', $ts)];
    }
    return ['year' => 0, 'month' => 0];
}

function ccParseBillDate($value): string
{
    $raw = trim((string) $value);
    if ($raw === '') {
        return '';
    }
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
        return $raw;
    }
    if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $raw, $m) && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
        return $m[3] . '-' . $m[2] . '-' . $m[1];
    }
    return '';
}

function ccClampDay($year, $month, $day): int
{
    $year = (int) $year;
    $month = (int) $month;
    $day = max(1, (int) $day);
    $last = (int) date('t', strtotime(sprintf('%04d-%02d-01', $year, $month)));
    return min($day, $last);
}

function ccSuggestBillDates($year, $month, $statementDay, $dueDay): array
{
    $year = (int) $year;
    $month = (int) $month;
    $statementDay = $statementDay !== null && $statementDay !== '' ? (int) $statementDay : (int) date('j');
    $dueDay = $dueDay !== null && $dueDay !== '' ? (int) $dueDay : min(28, $statementDay + 18);
    $billDay = ccClampDay($year, $month, $statementDay);
    $billDate = sprintf('%04d-%02d-%02d', $year, $month, $billDay);

    $dueYear = $year;
    $dueMonth = $month;
    if ($dueDay <= $statementDay) {
        $dueMonth++;
        if ($dueMonth > 12) {
            $dueMonth = 1;
            $dueYear++;
        }
    }
    $dueDate = sprintf('%04d-%02d-%02d', $dueYear, $dueMonth, ccClampDay($dueYear, $dueMonth, $dueDay));
    return ['bill_date' => $billDate, 'due_date' => $dueDate];
}

function ccBillMonthOptions($count = 24): array
{
    $options = [];
    $start = strtotime(date('Y-m-01'));
    for ($i = 0; $i < $count; $i++) {
        $ts = strtotime('-' . $i . ' months', $start);
        $options[] = [
            'value' => date('Y-m', $ts),
            'label' => date('M Y', $ts),
            'year' => (int) date('Y', $ts),
            'month' => (int) date('n', $ts),
        ];
    }
    return $options;
}

function ccStatementStorageDir(): string
{
    $dir = dirname(__DIR__, 2) . '/uploads/private_credit_card_statements';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $ht = $dir . '/.htaccess';
    if (!is_file($ht)) {
        @file_put_contents(
            $ht,
            "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n"
            . "<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n"
            . "Options -Indexes\n"
        );
    }
    if (!is_file($dir . '/index.html')) {
        @file_put_contents($dir . '/index.html', '');
    }
    return $dir;
}

function ccStatementAbsolutePath($relative): string
{
    $base = basename(str_replace(['\\', "\0"], ['/', ''], (string) $relative));
    return ccStatementStorageDir() . '/' . $base;
}

function ccValidateStatementUpload(array $file): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'skipped' => true];
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'message' => 'The statement file could not be uploaded.'];
    }
    if (($file['size'] ?? 0) <= 0 || ($file['size'] ?? 0) > 8 * 1024 * 1024) {
        return ['ok' => false, 'message' => 'Upload a PDF statement smaller than 8 MB.'];
    }
    $name = (string) ($file['name'] ?? '');
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if ($ext !== 'pdf') {
        return ['ok' => false, 'message' => 'Only PDF statements can be uploaded.'];
    }
    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['ok' => false, 'message' => 'The statement file could not be uploaded.'];
    }
    $mime = '';
    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo) {
            $mime = (string) finfo_file($finfo, $tmp);
            finfo_close($finfo);
        }
    }
    if ($mime !== '' && !in_array($mime, ['application/pdf', 'application/x-pdf'], true)) {
        return ['ok' => false, 'message' => 'Only PDF statements can be uploaded.'];
    }
    $handle = fopen($tmp, 'rb');
    $header = $handle ? (string) fread($handle, 5) : '';
    if ($handle) {
        fclose($handle);
    }
    if (strpos($header, '%PDF') !== 0) {
        return ['ok' => false, 'message' => 'Only PDF statements can be uploaded.'];
    }
    return [
        'ok' => true,
        'skipped' => false,
        'tmp' => $tmp,
        'original_name' => substr($name, 0, 180),
    ];
}

function ccStoreStatementFile($billId, array $upload): array
{
    $billId = (int) $billId;
    $filename = 'bill_' . $billId . '_' . bin2hex(random_bytes(8)) . '.pdf';
    $dest = ccStatementStorageDir() . '/' . $filename;
    if (!move_uploaded_file($upload['tmp'], $dest)) {
        return ['ok' => false, 'message' => 'The statement file could not be saved.'];
    }
    return [
        'ok' => true,
        'file' => $filename,
        'original_name' => (string) ($upload['original_name'] ?? $filename),
    ];
}

function ccDeleteStatementFile($relative): void
{
    $path = ccStatementAbsolutePath($relative);
    if ($relative !== '' && is_file($path)) {
        @unlink($path);
    }
}

function ccResolveBillingCard($conn, $cardId)
{
    $card = ccFindCard($conn, $cardId);
    if (!$card) {
        return null;
    }
    if (($card['card_type'] ?? '') === 'addon' && !empty($card['parent_card_id'])) {
        $parent = ccFindCard($conn, (int) $card['parent_card_id']);
        if ($parent) {
            return $parent;
        }
    }
    return $card;
}

function ccBillingFamilyCardIds($conn, $billingCardId): array
{
    $ids = [(int) $billingCardId];
    foreach (ccFetchAddonCards($conn, $billingCardId) as $addon) {
        $ids[] = (int) $addon['id'];
    }
    return array_values(array_unique(array_filter($ids)));
}

function ccBillCycleExistsForAccount($conn, $billingCardId, $cycleYear, $cycleMonth, $excludeBillId = 0): bool
{
    foreach (ccBillingFamilyCardIds($conn, $billingCardId) as $cardId) {
        if (ccBillCycleExists($conn, $cardId, $cycleYear, $cycleMonth, $excludeBillId)) {
            return true;
        }
    }
    return false;
}

function ccBillHasLinkedTransactions($conn, $billId): bool
{
    $orgId = ccCurrentOrgId();
    $billId = (int) $billId;
    $checks = [
        'SELECT a.id FROM credit_card_payment_allocations a WHERE a.org_id = ? AND a.bill_id = ? LIMIT 1',
        'SELECT id FROM credit_card_adjustments WHERE org_id = ? AND bill_id = ? LIMIT 1',
    ];
    foreach ($checks as $sql) {
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            continue;
        }
        $stmt->bind_param('ii', $orgId, $billId);
        $stmt->execute();
        $res = $stmt->get_result();
        $found = $res && $res->num_rows > 0;
        $stmt->close();
        if ($found) {
            return true;
        }
    }
    return false;
}

function ccBillStatusMeta($status): array
{
    $map = [
        'paid' => ['label' => 'Paid', 'cls' => 'is-paid', 'icon' => 'fa-check-circle'],
        'partial' => ['label' => 'Partially Paid', 'cls' => 'is-partial', 'icon' => 'fa-clock'],
        'unpaid' => ['label' => 'Unpaid', 'cls' => 'is-unpaid', 'icon' => 'fa-exclamation-circle'],
        'overdue' => ['label' => 'Overdue', 'cls' => 'is-overdue', 'icon' => 'fa-exclamation-triangle'],
    ];
    return $map[$status] ?? $map['unpaid'];
}

function ccBillDueStatusMeta($dueStatus): array
{
    $map = [
        'overdue' => ['label' => 'Overdue', 'cls' => 'is-overdue'],
        'current' => ['label' => 'Current', 'cls' => 'is-current'],
        'settled' => ['label' => 'Settled', 'cls' => 'is-settled'],
    ];
    return $map[$dueStatus] ?? $map['current'];
}

function ccBillPayload(array $row): array
{
    $bankName = (string) ($row['bank_name'] ?? '');
    $paidAmount = (float) ($row['paid_amount'] ?? 0);
    $pendingAmount = (float) ($row['pending_amount'] ?? 0);
    $status = ccBillStatus($row['statement_amount'] ?? 0, $paidAmount, $row['due_date'] ?? '', 0);
    if ($pendingAmount <= 0) {
        $status = 'paid';
    } elseif ($paidAmount > 0 && $status !== 'paid') {
        $status = 'partial';
    }
    $dueStatus = ccBillDueStatus($pendingAmount, $row['due_date'] ?? '');
    $meta = ccBillStatusMeta($status);
    $dueMeta = ccBillDueStatusMeta($dueStatus);
    $year = (int) ($row['cycle_year'] ?? 0);
    $month = (int) ($row['cycle_month'] ?? 0);
    $last4 = str_pad(substr((string) ($row['last4'] ?? ''), -4), 4, '0', STR_PAD_LEFT);
    return [
        'id' => (int) ($row['id'] ?? 0),
        'card_id' => (int) ($row['card_id'] ?? 0),
        'card_name' => (string) ($row['card_name'] ?? ''),
        'card_label' => trim(($row['card_name'] ?? '') . ' •••• ' . $last4),
        'last4' => $last4,
        'bank_id' => (int) ($row['bank_id'] ?? 0),
        'bank_name' => $bankName,
        'cycle_year' => $year,
        'cycle_month' => $month,
        'bill_month' => sprintf('%04d-%02d', $year, $month),
        'bill_month_label' => ccMonthLabel($year, $month),
        'bill_date' => (string) ($row['bill_date'] ?? ''),
        'due_date' => (string) ($row['due_date'] ?? ''),
        'bill_date_label' => ccFormatDateDmy($row['bill_date'] ?? ''),
        'due_date_label' => ccFormatDateDmy($row['due_date'] ?? ''),
        'statement_amount' => (float) ($row['statement_amount'] ?? 0),
        'minimum_due' => (float) ($row['minimum_due'] ?? 0),
        'paid_amount' => (float) ($row['paid_amount'] ?? 0),
        'pending_amount' => (float) ($row['pending_amount'] ?? 0),
        'statement_amount_label' => ccFormatInr($row['statement_amount'] ?? 0),
        'minimum_due_label' => ccFormatInr($row['minimum_due'] ?? 0),
        'paid_amount_label' => ccFormatInr($row['paid_amount'] ?? 0),
        'pending_amount_label' => ccFormatInr($row['pending_amount'] ?? 0),
        'status' => $status,
        'status_label' => $meta['label'],
        'status_cls' => $meta['cls'],
        'status_icon' => $meta['icon'],
        'due_status' => $dueStatus,
        'due_status_label' => $dueMeta['label'],
        'due_status_cls' => $dueMeta['cls'],
        'is_overdue' => $dueStatus === 'overdue',
        'notes' => (string) ($row['notes'] ?? ''),
        'reward_points' => (int) ($row['reward_points'] ?? 0),
        'has_statement' => !empty($row['statement_file']),
        'statement_original_name' => (string) ($row['statement_original_name'] ?? ''),
        'has_transactions' => !empty($row['has_transactions']),
        'card_tone' => ccCardTone($bankName),
        'bank_tone' => ccBankTone($bankName),
        'bank_mark' => ccBankMark($bankName),
    ];
}

function ccBillSelectSql(): string
{
    return 'SELECT b.id, b.card_id, b.cycle_year, b.cycle_month, b.bill_date, b.due_date,
                   b.statement_amount, b.minimum_due, b.paid_amount, b.pending_amount, b.status,
                   b.notes, b.reward_points, b.statement_file, b.statement_original_name,
                   c.card_name, c.last4, c.bank_id, bk.name AS bank_name,
                   EXISTS(SELECT 1 FROM credit_card_payment_allocations a WHERE a.bill_id = b.id)
                     OR EXISTS(SELECT 1 FROM credit_card_adjustments x WHERE x.bill_id = b.id) AS has_transactions
            FROM credit_card_bills b
            INNER JOIN credit_cards c ON c.id = b.card_id
            INNER JOIN credit_card_banks bk ON bk.id = c.bank_id';
}

function ccFetchBills($conn): array
{
    $rows = [];
    $orgId = ccCurrentOrgId();
    $stmt = $conn->prepare(ccBillSelectSql() . ' WHERE b.org_id = ? ORDER BY b.cycle_year DESC, b.cycle_month DESC, b.id DESC');
    if (!$stmt) {
        return $rows;
    }
    $stmt->bind_param('i', $orgId);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = ccBillPayload($row);
        }
    }
    $stmt->close();
    return $rows;
}

function ccFindBill($conn, $id)
{
    $id = (int) $id;
    if ($id <= 0) {
        return null;
    }
    $orgId = ccCurrentOrgId();
    $stmt = $conn->prepare(ccBillSelectSql() . ' WHERE b.id = ? AND b.org_id = ? LIMIT 1');
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('ii', $id, $orgId);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return $row ? ccBillPayload($row) : null;
}

function ccFindBillRow($conn, $id)
{
    $id = (int) $id;
    $orgId = ccCurrentOrgId();
    $stmt = $conn->prepare('SELECT * FROM credit_card_bills WHERE id = ? AND org_id = ? LIMIT 1');
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('ii', $id, $orgId);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return $row ?: null;
}

function ccBillSummary($conn): array
{
    $orgId = ccCurrentOrgId();
    $monthStart = date('Y-m-01');
    $monthEnd = date('Y-m-t');
    $stmt = $conn->prepare(
        'SELECT COUNT(*) AS total_bills,
                COALESCE(SUM(statement_amount), 0) AS total_amount,
                COALESCE(SUM(paid_amount), 0) AS paid_amount,
                COALESCE(SUM(pending_amount), 0) AS pending_amount,
                COALESCE(SUM(CASE WHEN due_date BETWEEN ? AND ? THEN pending_amount ELSE 0 END), 0) AS due_this_month,
                COALESCE(SUM(CASE WHEN due_date BETWEEN ? AND ? AND pending_amount > 0 THEN 1 ELSE 0 END), 0) AS due_this_month_count
         FROM credit_card_bills
         WHERE org_id = ?'
    );
    $empty = [
        'total_bills' => 0,
        'total_amount' => 0,
        'paid_amount' => 0,
        'pending_amount' => 0,
        'due_this_month' => 0,
        'due_this_month_count' => 0,
        'total_amount_label' => ccFormatInr(0),
        'paid_amount_label' => ccFormatInr(0),
        'pending_amount_label' => ccFormatInr(0),
        'due_this_month_label' => ccFormatInr(0),
    ];
    if (!$stmt) {
        return $empty;
    }
    $stmt->bind_param('ssssi', $monthStart, $monthEnd, $monthStart, $monthEnd, $orgId);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    if (!$row) {
        return $empty;
    }
    return [
        'total_bills' => (int) $row['total_bills'],
        'total_amount' => (float) $row['total_amount'],
        'paid_amount' => (float) $row['paid_amount'],
        'pending_amount' => (float) $row['pending_amount'],
        'due_this_month' => (float) $row['due_this_month'],
        'due_this_month_count' => (int) $row['due_this_month_count'],
        'total_amount_label' => ccFormatInr($row['total_amount']),
        'paid_amount_label' => ccFormatInr($row['paid_amount']),
        'pending_amount_label' => ccFormatInr($row['pending_amount']),
        'due_this_month_label' => ccFormatInr($row['due_this_month']),
    ];
}

function ccBillCardOptions($conn): array
{
    $cards = [];
    foreach (ccFetchCards($conn) as $card) {
        if (($card['status'] ?? '') !== 'active') {
            continue;
        }
        $billing = ccResolveBillingCard($conn, (int) $card['id']);
        $cards[] = [
            'id' => (int) $card['id'],
            'billing_card_id' => $billing ? (int) $billing['id'] : (int) $card['id'],
            'card_name' => (string) $card['card_name'],
            'holder_name' => (string) ($card['holder_name'] ?? ''),
            'bank_name' => (string) $card['bank_name'],
            'last4' => (string) $card['last4'],
            'card_type' => (string) $card['card_type'],
            'parent_card_id' => $card['parent_card_id'],
            'statement_day' => $billing['statement_day'] ?? $card['statement_day'],
            'due_day' => $billing['due_day'] ?? $card['due_day'],
            'card_tone' => (string) $card['card_tone'],
            'label' => trim($card['card_name'] . ' · ' . $card['bank_name'] . ' · •••• ' . $card['last4']),
        ];
    }
    return $cards;
}

function ccValidateBillInput(array $input, $conn, $billId = 0): array
{
    $billId = (int) $billId;
    $cardId = (int) ($input['card_id'] ?? 0);
    $month = ccParseBillMonth($input['bill_month'] ?? '');
    $billDate = ccParseBillDate($input['bill_date'] ?? '');
    $dueDate = ccParseBillDate($input['due_date'] ?? '');
    $amount = ccParseMoney($input['total_amount'] ?? $input['statement_amount'] ?? '');
    $minimumDue = ccParseMoney(($input['minimum_due'] ?? '') === '' ? '0' : ($input['minimum_due'] ?? '0'));
    $notes = trim((string) ($input['notes'] ?? ''));
    $rewardRaw = trim((string) ($input['reward_points'] ?? ''));
    $rewardPoints = $rewardRaw === '' ? 0 : (preg_match('/^\d+$/', $rewardRaw) ? (int) $rewardRaw : null);

    $card = ccFindCard($conn, $cardId);
    if (!$card) {
        return ['ok' => false, 'message' => 'Please select a valid credit card.'];
    }
    $billing = ccResolveBillingCard($conn, $cardId);
    if (!$billing) {
        return ['ok' => false, 'message' => 'Please select a valid billing account.'];
    }
    if ($billId <= 0 && ((($card['status'] ?? '') !== 'active') || (($billing['status'] ?? '') !== 'active'))) {
        return ['ok' => false, 'message' => 'Bills can be entered only for an active credit card.'];
    }
    if ($month['year'] < 2000 || $month['month'] < 1) {
        return ['ok' => false, 'message' => 'Please select a valid bill month.'];
    }
    if ($billDate === '') {
        return ['ok' => false, 'message' => 'Enter a valid bill date.'];
    }
    if ($dueDate === '') {
        return ['ok' => false, 'message' => 'Enter a valid due date.'];
    }
    if ($dueDate < $billDate) {
        return ['ok' => false, 'message' => 'Due date cannot be earlier than the bill date.'];
    }
    if ($amount === null || $amount < 0) {
        return ['ok' => false, 'message' => 'Enter a valid total bill amount.'];
    }
    if ($minimumDue === null || $minimumDue < 0) {
        return ['ok' => false, 'message' => 'Enter a valid minimum amount due.'];
    }
    if ($minimumDue > $amount) {
        return ['ok' => false, 'message' => 'Minimum amount due cannot be greater than the total bill amount.'];
    }
    if ($rewardPoints === null) {
        return ['ok' => false, 'message' => 'Reward points must be a whole number.'];
    }
    if (strlen($notes) > 500) {
        return ['ok' => false, 'message' => 'Notes must be 500 characters or fewer.'];
    }
    if (ccBillCycleExistsForAccount($conn, (int) $billing['id'], $month['year'], $month['month'], $billId)) {
        return ['ok' => false, 'message' => 'A bill already exists for this billing account and billing cycle.'];
    }
    if ($billId > 0) {
        $existing = ccFindBill($conn, $billId);
        if ($existing && $amount < (float) $existing['paid_amount']) {
            return ['ok' => false, 'message' => 'Total bill amount cannot be less than the amount already paid.'];
        }
    }

    return [
        'ok' => true,
        'data' => [
            'card_id' => (int) $billing['id'],
            'selected_card_id' => $cardId,
            'cycle_year' => $month['year'],
            'cycle_month' => $month['month'],
            'bill_date' => $billDate,
            'due_date' => $dueDate,
            'statement_amount' => $amount,
            'minimum_due' => $minimumDue,
            'notes' => $notes !== '' ? $notes : null,
            'reward_points' => $rewardPoints,
        ],
    ];
}

function ccSyncBillRewardPoints($conn, $billId, $cardId, $points, $billDate): void
{
    $orgId = ccCurrentOrgId();
    $billId = (int) $billId;
    $cardId = (int) $cardId;
    $points = (int) $points;
    $userId = ccCurrentUserId();
    $stmt = $conn->prepare(
        'SELECT id FROM credit_card_rewards
         WHERE org_id = ? AND bill_id = ?
         LIMIT 1'
    );
    if (!$stmt) {
        return;
    }
    $stmt->bind_param('ii', $orgId, $billId);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();

    if ($points <= 0) {
        if ($row) {
            $del = $conn->prepare('DELETE FROM credit_card_rewards WHERE id = ? AND org_id = ? LIMIT 1');
            if ($del) {
                $rewardId = (int) $row['id'];
                $del->bind_param('ii', $rewardId, $orgId);
                $del->execute();
                $del->close();
            }
        }
        return;
    }

    if ($row) {
        $upd = $conn->prepare(
            'UPDATE credit_card_rewards
             SET card_id = ?, entry_type = \'earned\', points = ?, entry_date = ?, source = \'bill\', updated_by = ?
             WHERE id = ? AND org_id = ? LIMIT 1'
        );
        if ($upd) {
            $rewardId = (int) $row['id'];
            $upd->bind_param('iisiii', $cardId, $points, $billDate, $userId, $rewardId, $orgId);
            $upd->execute();
            $upd->close();
        }
        return;
    }

    $ins = $conn->prepare(
        'INSERT INTO credit_card_rewards
            (org_id, card_id, bill_id, entry_type, points, cash_value, entry_date, source, notes, created_by, updated_by)
         VALUES (?, ?, ?, \'earned\', ?, 0, ?, \'bill\', ?, ?, ?)'
    );
    if ($ins) {
        $note = 'Statement reward points';
        $ins->bind_param('iiiissii', $orgId, $cardId, $billId, $points, $billDate, $note, $userId, $userId);
        $ins->execute();
        $ins->close();
    }
}
