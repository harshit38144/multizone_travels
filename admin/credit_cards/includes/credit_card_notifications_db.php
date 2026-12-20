<?php

require_once __DIR__ . '/credit_card_bill_history_db.php';

function ccCanManageCreditCardNotifications(): bool
{
    return isset($_SESSION['role']) && (string) $_SESSION['role'] === '1';
}

function ccReminderOffsetCatalog(): array
{
    return [
        7 => ['key' => 'reminder_7_days', 'label' => '7 days before due date', 'type' => 'due'],
        3 => ['key' => 'reminder_3_days', 'label' => '3 days before due date', 'type' => 'due'],
        1 => ['key' => 'reminder_1_day', 'label' => '1 day before due date', 'type' => 'due'],
        0 => ['key' => 'reminder_due_date', 'label' => 'On the due date', 'type' => 'due'],
        -1 => ['key' => 'reminder_after_due', 'label' => 'After the due date', 'type' => 'overdue'],
    ];
}

function ccReminderSettings($conn): array
{
    $settings = [];
    foreach (ccReminderOffsetCatalog() as $offset => $meta) {
        $settings[$meta['key']] = ccGetSetting($conn, $meta['key'], '1') === '1';
    }
    return $settings;
}

function ccReminderCronToken($conn): string
{
    $token = trim((string) ccGetSetting($conn, 'reminder_cron_token', ''));
    if ($token !== '' && preg_match('/^[a-f0-9]{32,64}$/', $token)) {
        return $token;
    }
    $token = bin2hex(random_bytes(24));
    ccSetSetting($conn, 'reminder_cron_token', $token);
    return $token;
}

function ccReminderRemainingDays($dueDate, $today = null): int
{
    $today = $today ?: date('Y-m-d');
    $dueDate = trim((string) $dueDate);
    if ($dueDate === '') {
        return 0;
    }
    $dueTs = strtotime($dueDate . ' 00:00:00');
    $todayTs = strtotime($today . ' 00:00:00');
    if ($dueTs === false || $todayTs === false) {
        return 0;
    }
    return (int) round(($dueTs - $todayTs) / 86400);
}

function ccReminderRemainingLabel($remainingDays): string
{
    $remainingDays = (int) $remainingDays;
    if ($remainingDays > 1) {
        return $remainingDays . ' days remaining';
    }
    if ($remainingDays === 1) {
        return '1 day remaining';
    }
    if ($remainingDays === 0) {
        return 'Due today';
    }
    $overdue = abs($remainingDays);
    return $overdue === 1 ? '1 day overdue' : ($overdue . ' days overdue');
}

function ccReminderMessage(array $bill, $remainingDays): string
{
    return trim(
        ($bill['card_name'] ?? 'Card') . ' •••• ' . ($bill['last4'] ?? '') .
        ' · ' . ($bill['bill_month_label'] ?? '') .
        ' · Outstanding ' . ccFormatInr($bill['pending_amount'] ?? 0) .
        ' · Due ' . ccFormatDateDmy($bill['due_date'] ?? '') .
        ' · ' . ccReminderRemainingLabel($remainingDays)
    );
}

function ccAcquireReminderLock($conn): bool
{
    $res = $conn->query("SELECT GET_LOCK('cc_bill_reminders', 0) AS locked");
    $row = $res ? $res->fetch_assoc() : null;
    return $row && (int) $row['locked'] === 1;
}

function ccReleaseReminderLock($conn): void
{
    $conn->query("SELECT RELEASE_LOCK('cc_bill_reminders')");
}

function ccFindReminderByBillOffset($conn, $billId, $offset)
{
    $orgId = ccCurrentOrgId();
    $billId = (int) $billId;
    $offset = (int) $offset;
    $stmt = $conn->prepare(
        'SELECT * FROM credit_card_reminders WHERE org_id = ? AND bill_id = ? AND reminder_offset = ? LIMIT 1'
    );
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('iii', $orgId, $billId, $offset);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return $row ?: null;
}

function ccClearReminderReads($conn, $reminderId): void
{
    $orgId = ccCurrentOrgId();
    $reminderId = (int) $reminderId;
    $stmt = $conn->prepare('DELETE FROM credit_card_reminder_reads WHERE org_id = ? AND reminder_id = ?');
    if (!$stmt) {
        return;
    }
    $stmt->bind_param('ii', $orgId, $reminderId);
    $stmt->execute();
    $stmt->close();
}

function ccUpsertBillReminder($conn, array $bill, $offset, $today): void
{
    $catalog = ccReminderOffsetCatalog();
    if (!isset($catalog[$offset])) {
        return;
    }
    $dueDate = (string) ($bill['due_date'] ?? '');
    if ($dueDate === '') {
        return;
    }
    $remindOn = date('Y-m-d', strtotime($dueDate . ' ' . ($offset >= 0 ? '-' . $offset . ' days' : '+1 day')));
    if ($remindOn > $today) {
        return;
    }

    $remaining = ccReminderRemainingDays($dueDate, $today);
    $message = ccReminderMessage($bill, $remaining);
    $amount = ccMoney($bill['pending_amount'] ?? 0);
    $existing = ccFindReminderByBillOffset($conn, (int) $bill['id'], $offset);
    $orgId = ccCurrentOrgId();
    $userId = ccCurrentUserId();
    $cardId = (int) $bill['card_id'];
    $billId = (int) $bill['id'];
    $type = $catalog[$offset]['type'];
    $channel = 'in_app';
    $status = 'sent';

    if ($existing) {
        $wasCancelled = ($existing['status'] ?? '') === 'cancelled';
        $stmt = $conn->prepare(
            'UPDATE credit_card_reminders
             SET card_id = ?, reminder_type = ?, remind_on = ?, channel = ?, status = ?, message = ?,
                 outstanding_amount = ?, sent_at = COALESCE(sent_at, NOW()), updated_by = ?,
                 is_read = IF(? = 1, 0, is_read), read_at = IF(? = 1, NULL, read_at), read_by = IF(? = 1, NULL, read_by)
             WHERE id = ? AND org_id = ? LIMIT 1'
        );
        if (!$stmt) {
            return;
        }
        $restore = $wasCancelled ? 1 : 0;
        $reminderId = (int) $existing['id'];
        $stmt->bind_param(
            'isssssdiiiiii',
            $cardId,
            $type,
            $remindOn,
            $channel,
            $status,
            $message,
            $amount,
            $userId,
            $restore,
            $restore,
            $restore,
            $reminderId,
            $orgId
        );
        $stmt->execute();
        $stmt->close();
        if ($wasCancelled) {
            ccClearReminderReads($conn, $reminderId);
        }
        return;
    }

    $stmt = $conn->prepare(
        'INSERT INTO credit_card_reminders
            (org_id, card_id, bill_id, reminder_type, reminder_offset, remind_on, channel, status, message,
             outstanding_amount, is_read, sent_at, created_by, updated_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, NOW(), ?, ?)'
    );
    if (!$stmt) {
        return;
    }
    $stmt->bind_param(
        'iiisissssdii',
        $orgId,
        $cardId,
        $billId,
        $type,
        $offset,
        $remindOn,
        $channel,
        $status,
        $message,
        $amount,
        $userId,
        $userId
    );
    $stmt->execute();
    $stmt->close();
}

function ccCancelBillReminderOffset($conn, $billId, $offset): void
{
    $orgId = ccCurrentOrgId();
    $userId = ccCurrentUserId();
    $billId = (int) $billId;
    $offset = (int) $offset;
    $stmt = $conn->prepare(
        "UPDATE credit_card_reminders
         SET status = 'cancelled', updated_by = ?
         WHERE org_id = ? AND bill_id = ? AND reminder_offset = ? AND status <> 'cancelled'"
    );
    if (!$stmt) {
        return;
    }
    $stmt->bind_param('iiii', $userId, $orgId, $billId, $offset);
    $stmt->execute();
    $stmt->close();
}

function ccCancelBillReminders($conn, $billId): void
{
    $orgId = ccCurrentOrgId();
    $userId = ccCurrentUserId();
    $billId = (int) $billId;
    $stmt = $conn->prepare(
        "UPDATE credit_card_reminders
         SET status = 'cancelled', updated_by = ?
         WHERE org_id = ? AND bill_id = ? AND status <> 'cancelled'"
    );
    if (!$stmt) {
        return;
    }
    $stmt->bind_param('iii', $userId, $orgId, $billId);
    $stmt->execute();
    $stmt->close();
}

function ccSyncBillReminders($conn, $billId, $today = null): void
{
    $billId = (int) $billId;
    if ($billId <= 0) {
        return;
    }
    ccRefreshBillTotals($conn, $billId);
    $bill = ccFindBill($conn, $billId);
    if (!$bill) {
        ccCancelBillReminders($conn, $billId);
        return;
    }
    $bill = ccHistoryBillPayload($bill);
    $today = $today ?: date('Y-m-d');
    if ((float) ($bill['pending_amount'] ?? 0) <= 0) {
        ccCancelBillReminders($conn, $billId);
        return;
    }
    $settings = ccReminderSettings($conn);
    foreach (ccReminderOffsetCatalog() as $offset => $meta) {
        if (empty($settings[$meta['key']])) {
            ccCancelBillReminderOffset($conn, $billId, (int) $offset);
            continue;
        }
        ccUpsertBillReminder($conn, $bill, (int) $offset, $today);
    }
}

function ccProcessCreditCardReminders($conn, $today = null): array
{
    $today = $today ?: date('Y-m-d');
    if (!ccAcquireReminderLock($conn)) {
        return ['ok' => false, 'locked' => true, 'processed' => 0, 'message' => 'Reminder processing is already running.'];
    }
    $processed = 0;
    try {
        ccRefreshOrgBillTotals($conn);
        $orgId = ccCurrentOrgId();
        $stmt = $conn->prepare('SELECT id FROM credit_card_bills WHERE org_id = ?');
        if ($stmt) {
            $stmt->bind_param('i', $orgId);
            $stmt->execute();
            $res = $stmt->get_result();
            $ids = [];
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    $ids[] = (int) $row['id'];
                }
            }
            $stmt->close();
            foreach ($ids as $billId) {
                ccSyncBillReminders($conn, $billId, $today);
                $processed++;
            }
        }
        ccSetSetting($conn, 'reminder_last_run_at', date('Y-m-d H:i:s'));
    } finally {
        ccReleaseReminderLock($conn);
    }
    return ['ok' => true, 'locked' => false, 'processed' => $processed, 'message' => 'Reminders processed.'];
}

function ccReminderIsReadForUser($conn, $reminderId, $userId): bool
{
    $orgId = ccCurrentOrgId();
    $reminderId = (int) $reminderId;
    $userId = (int) $userId;
    $stmt = $conn->prepare(
        'SELECT id FROM credit_card_reminder_reads WHERE org_id = ? AND reminder_id = ? AND user_id = ? LIMIT 1'
    );
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('iii', $orgId, $reminderId, $userId);
    $stmt->execute();
    $res = $stmt->get_result();
    $found = $res && $res->num_rows > 0;
    $stmt->close();
    return $found;
}

function ccFetchCreditCardNotifications($conn, $includeHistory = true): array
{
    $orgId = ccCurrentOrgId();
    $userId = ccCurrentUserId();
    $today = date('Y-m-d');
    $rows = [];
    $sql = 'SELECT r.*, b.cycle_year, b.cycle_month, b.due_date, b.pending_amount, b.paid_amount, b.statement_amount,
                   c.card_name, c.last4, bk.name AS bank_name,
                   EXISTS(SELECT 1 FROM credit_card_reminder_reads rd WHERE rd.reminder_id = r.id AND rd.user_id = ?) AS is_read_user
            FROM credit_card_reminders r
            LEFT JOIN credit_card_bills b ON b.id = r.bill_id
            LEFT JOIN credit_cards c ON c.id = r.card_id
            LEFT JOIN credit_card_banks bk ON bk.id = c.bank_id
            WHERE r.org_id = ? AND r.channel = \'in_app\'';
    if (!$includeHistory) {
        $sql .= " AND r.status = 'sent'";
    }
    $sql .= ' ORDER BY r.remind_on DESC, r.id DESC';
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return $rows;
    }
    $stmt->bind_param('ii', $userId, $orgId);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $dueDate = (string) ($row['due_date'] ?? $row['remind_on'] ?? '');
            $remaining = ccReminderRemainingDays($dueDate, $today);
            $pending = ccMoney($row['pending_amount'] ?? $row['outstanding_amount'] ?? 0);
            $year = (int) ($row['cycle_year'] ?? 0);
            $month = (int) ($row['cycle_month'] ?? 0);
            $status = (string) ($row['status'] ?? 'sent');
            $rows[] = [
                'id' => (int) $row['id'],
                'bill_id' => (int) ($row['bill_id'] ?? 0),
                'card_id' => (int) ($row['card_id'] ?? 0),
                'card_name' => (string) ($row['card_name'] ?? ''),
                'bank_name' => (string) ($row['bank_name'] ?? ''),
                'last4' => str_pad(substr((string) ($row['last4'] ?? ''), -4), 4, '0', STR_PAD_LEFT),
                'bill_month_label' => ccMonthLabel($year, $month),
                'outstanding_amount' => $pending,
                'outstanding_amount_label' => ccFormatInr($pending),
                'due_date' => $dueDate,
                'due_date_label' => ccFormatDateDmy($dueDate),
                'remaining_days' => $remaining,
                'remaining_label' => ccReminderRemainingLabel($remaining),
                'reminder_offset' => (int) ($row['reminder_offset'] ?? 0),
                'reminder_type' => (string) ($row['reminder_type'] ?? 'due'),
                'status' => $status,
                'status_label' => $status === 'cancelled' ? 'Settled' : ($status === 'sent' ? 'Active' : ucfirst($status)),
                'message' => (string) ($row['message'] ?? ''),
                'is_read' => !empty($row['is_read_user']),
                'remind_on' => (string) ($row['remind_on'] ?? ''),
                'remind_on_label' => ccFormatDateDmy($row['remind_on'] ?? ''),
                'sent_at_label' => !empty($row['sent_at']) ? date('d/m/Y h:i A', strtotime((string) $row['sent_at'])) : '',
                'view_bill_url' => ((int) ($row['bill_id'] ?? 0) > 0)
                    ? ('credit_cards/bill_history.php?id=' . (int) $row['bill_id'] . '&card_id=' . (int) $row['card_id'])
                    : '',
                'is_active' => $status === 'sent' && $pending > 0,
            ];
        }
    }
    $stmt->close();
    return $rows;
}

function ccCreditCardNotificationSummary(array $notifications): array
{
    $unread = 0;
    $active = 0;
    foreach ($notifications as $row) {
        if (!empty($row['is_active'])) {
            $active++;
            if (empty($row['is_read'])) {
                $unread++;
            }
        }
    }
    return [
        'total' => count($notifications),
        'active' => $active,
        'unread' => $unread,
    ];
}

function ccMarkCreditCardNotificationRead($conn, $reminderId): bool
{
    if (!ccCanManageCreditCardNotifications()) {
        return false;
    }
    $orgId = ccCurrentOrgId();
    $userId = ccCurrentUserId();
    $reminderId = (int) $reminderId;
    if ($reminderId <= 0 || $userId <= 0) {
        return false;
    }
    $stmt = $conn->prepare(
        'INSERT INTO credit_card_reminder_reads (org_id, reminder_id, user_id, read_at)
         SELECT ?, id, ?, NOW() FROM credit_card_reminders WHERE id = ? AND org_id = ?
         ON DUPLICATE KEY UPDATE read_at = VALUES(read_at)'
    );
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('iiii', $orgId, $userId, $reminderId, $orgId);
    $ok = $stmt->execute();
    $stmt->close();
    return (bool) $ok;
}

function ccMarkAllCreditCardNotificationsRead($conn): bool
{
    if (!ccCanManageCreditCardNotifications()) {
        return false;
    }
    $orgId = ccCurrentOrgId();
    $userId = ccCurrentUserId();
    if ($userId <= 0) {
        return false;
    }
    $stmt = $conn->prepare(
        "INSERT INTO credit_card_reminder_reads (org_id, reminder_id, user_id, read_at)
         SELECT ?, r.id, ?, NOW()
         FROM credit_card_reminders r
         WHERE r.org_id = ? AND r.channel = 'in_app'
         ON DUPLICATE KEY UPDATE read_at = VALUES(read_at)"
    );
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('iii', $orgId, $userId, $orgId);
    $ok = $stmt->execute();
    $stmt->close();
    return (bool) $ok;
}

function ccSaveReminderSettings($conn, array $input): array
{
    if (!ccCanManageCreditCardNotifications()) {
        return ['ok' => false, 'message' => 'You are not authorized to change reminder settings.'];
    }
    foreach (ccReminderOffsetCatalog() as $meta) {
        $enabled = !empty($input[$meta['key']]) && (string) $input[$meta['key']] !== '0';
        ccSetSetting($conn, $meta['key'], $enabled ? '1' : '0');
    }
    return ['ok' => true, 'message' => 'Reminder settings saved.', 'settings' => ccReminderSettings($conn)];
}
