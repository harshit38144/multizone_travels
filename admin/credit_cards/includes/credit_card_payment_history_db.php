<?php

require_once __DIR__ . '/credit_card_bill_history_db.php';

function ccCanManagePaymentRecords(): bool
{
    return isset($_SESSION['role']) && (string) $_SESSION['role'] === '1';
}

function ccPaymentStatusMeta($status): array
{
    if ((string) $status === 'void') {
        return ['label' => 'Reversed', 'cls' => 'is-reversed'];
    }
    return ['label' => 'Confirmed', 'cls' => 'is-confirmed'];
}

function ccAdminDisplayName($conn, $userId): string
{
    $userId = (int) $userId;
    if ($userId <= 0) {
        return '—';
    }
    if (ccTableExists($conn, 'admin')) {
        $stmt = $conn->prepare('SELECT name FROM admin WHERE id = ? LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $res = $stmt->get_result();
            $row = $res ? $res->fetch_assoc() : null;
            $stmt->close();
            if ($row && trim((string) $row['name']) !== '') {
                return (string) $row['name'];
            }
        }
    }
    return 'User #' . $userId;
}

function ccPaymentHistorySelectSql(): string
{
    return 'SELECT p.*, a.bill_id, a.amount AS allocated_amount,
                   c.card_name, c.last4, bk.name AS bank_name,
                   b.cycle_year, b.cycle_month, b.bill_date, b.due_date
            FROM credit_card_payments p
            LEFT JOIN credit_card_payment_allocations a ON a.payment_id = p.id
            INNER JOIN credit_cards c ON c.id = p.card_id
            INNER JOIN credit_card_banks bk ON bk.id = c.bank_id
            LEFT JOIN credit_card_bills b ON b.id = a.bill_id';
}

function ccPaymentHistoryPayload($conn, array $row): array
{
    $payload = ccPaymentPayload($row);
    $meta = ccPaymentStatusMeta($payload['status']);
    $year = (int) ($row['cycle_year'] ?? 0);
    $month = (int) ($row['cycle_month'] ?? 0);
    $last4 = str_pad(substr((string) ($row['last4'] ?? ''), -4), 4, '0', STR_PAD_LEFT);
    $bankName = (string) ($row['bank_name'] ?? '');
    $payload['card_name'] = (string) ($row['card_name'] ?? '');
    $payload['bank_name'] = $bankName;
    $payload['last4'] = $last4;
    $payload['bill_month'] = $year > 0 ? sprintf('%04d-%02d', $year, $month) : '';
    $payload['bill_month_label'] = ccMonthLabel($year, $month);
    $payload['status_label'] = $meta['label'];
    $payload['status_cls'] = $meta['cls'];
    $payload['recorded_by'] = ccAdminDisplayName($conn, $row['created_by'] ?? 0);
    $payload['recorded_by_id'] = (int) ($row['created_by'] ?? 0);
    $payload['created_at'] = (string) ($row['created_at'] ?? '');
    $payload['reversed_at'] = (string) ($row['reversed_at'] ?? '');
    $payload['reversed_at_label'] = !empty($row['reversed_at']) ? date('d/m/Y h:i A', strtotime($row['reversed_at'])) : '';
    $payload['reversal_reason'] = (string) ($row['reversal_reason'] ?? '');
    $payload['corrected_at'] = (string) ($row['corrected_at'] ?? '');
    $payload['corrected_at_label'] = !empty($row['corrected_at']) ? date('d/m/Y h:i A', strtotime($row['corrected_at'])) : '';
    $payload['correction_reason'] = (string) ($row['correction_reason'] ?? '');
    $payload['can_correct'] = $payload['status'] === 'posted' && ccCanManagePaymentRecords();
    $payload['can_reverse'] = $payload['status'] === 'posted' && ccCanManagePaymentRecords();
    $payload['card_tone'] = ccCardTone($bankName);
    $payload['bank_tone'] = ccBankTone($bankName);
    $payload['bank_mark'] = ccBankMark($bankName);
    return $payload;
}

function ccFetchPaymentHistory($conn): array
{
    $orgId = ccCurrentOrgId();
    $rows = [];
    $stmt = $conn->prepare(ccPaymentHistorySelectSql() . ' WHERE p.org_id = ? ORDER BY p.payment_date DESC, p.id DESC');
    if (!$stmt) {
        return $rows;
    }
    $stmt->bind_param('i', $orgId);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = ccPaymentHistoryPayload($conn, $row);
        }
    }
    $stmt->close();
    return $rows;
}

function ccFindPaymentHistory($conn, $id)
{
    $id = (int) $id;
    $orgId = ccCurrentOrgId();
    $stmt = $conn->prepare(ccPaymentHistorySelectSql() . ' WHERE p.id = ? AND p.org_id = ? LIMIT 1');
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('ii', $id, $orgId);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return $row ? ccPaymentHistoryPayload($conn, $row) : null;
}

function ccPaymentHistoryFiltersFromRequest(array $source): array
{
    return [
        'q' => trim((string) ($source['q'] ?? '')),
        'card_id' => (int) ($source['card_id'] ?? 0),
        'bank' => trim((string) ($source['bank'] ?? '')),
        'mode' => trim((string) ($source['mode'] ?? '')),
        'status' => trim((string) ($source['status'] ?? '')),
        'bill_id' => (int) ($source['bill_id'] ?? 0),
        'date_from' => ccHistoryParseDate($source['date_from'] ?? ''),
        'date_to' => ccHistoryParseDate($source['date_to'] ?? ''),
    ];
}

function ccFilterPaymentHistory(array $payments, array $filters): array
{
    $query = strtolower(trim((string) ($filters['q'] ?? '')));
    $cardId = (int) ($filters['card_id'] ?? 0);
    $bank = trim((string) ($filters['bank'] ?? ''));
    $mode = trim((string) ($filters['mode'] ?? ''));
    $status = trim((string) ($filters['status'] ?? ''));
    $billId = (int) ($filters['bill_id'] ?? 0);
    $from = (string) ($filters['date_from'] ?? '');
    $to = (string) ($filters['date_to'] ?? '');

    return array_values(array_filter($payments, static function ($payment) use ($query, $cardId, $bank, $mode, $status, $billId, $from, $to) {
        $hay = strtolower(
            ($payment['card_name'] ?? '') . ' ' .
            ($payment['last4'] ?? '') . ' ' .
            ($payment['bank_name'] ?? '') . ' ' .
            ($payment['bill_month_label'] ?? '') . ' ' .
            ($payment['reference_no'] ?? '') . ' ' .
            ($payment['paid_from_account'] ?? '') . ' ' .
            ($payment['payment_method_label'] ?? '') . ' ' .
            ($payment['status_label'] ?? '') . ' ' .
            ($payment['recorded_by'] ?? '')
        );
        if ($query !== '' && strpos($hay, $query) === false) {
            return false;
        }
        if ($cardId > 0 && (int) ($payment['card_id'] ?? 0) !== $cardId) {
            return false;
        }
        if ($bank !== '' && (string) ($payment['bank_name'] ?? '') !== $bank) {
            return false;
        }
        if ($mode !== '' && (string) ($payment['payment_method'] ?? '') !== $mode) {
            return false;
        }
        if ($status !== '' && (string) ($payment['status'] ?? '') !== $status) {
            return false;
        }
        if ($billId > 0 && (int) ($payment['bill_id'] ?? 0) !== $billId) {
            return false;
        }
        $paymentDate = (string) ($payment['payment_date'] ?? '');
        if ($from !== '' && ($paymentDate === '' || $paymentDate < $from)) {
            return false;
        }
        if ($to !== '' && ($paymentDate === '' || $paymentDate > $to)) {
            return false;
        }
        return true;
    }));
}

function ccPaymentHistorySummary(array $payments): array
{
    $confirmedCount = 0;
    $confirmedAmount = 0.0;
    $monthCount = 0;
    $monthAmount = 0.0;
    $reversedCount = 0;
    $monthStart = date('Y-m-01');
    $monthEnd = date('Y-m-t');
    foreach ($payments as $payment) {
        if (($payment['status'] ?? '') === 'void') {
            $reversedCount++;
            continue;
        }
        $confirmedCount++;
        $confirmedAmount += (float) ($payment['amount'] ?? 0);
        $paymentDate = (string) ($payment['payment_date'] ?? '');
        if ($paymentDate >= $monthStart && $paymentDate <= $monthEnd) {
            $monthCount++;
            $monthAmount += (float) ($payment['amount'] ?? 0);
        }
    }
    return [
        'total_records' => count($payments),
        'confirmed_count' => $confirmedCount,
        'confirmed_amount' => ccMoney($confirmedAmount),
        'confirmed_amount_label' => ccFormatInr($confirmedAmount),
        'month_count' => $monthCount,
        'month_amount' => ccMoney($monthAmount),
        'month_amount_label' => ccFormatInr($monthAmount),
        'reversed_count' => $reversedCount,
    ];
}

function ccPaymentAuditHistory($conn, $paymentId): array
{
    $paymentId = (int) $paymentId;
    $orgId = ccCurrentOrgId();
    $rows = [];
    $stmt = $conn->prepare(
        'SELECT id, action, before_json, after_json, created_by, created_at
         FROM credit_card_audit_logs
         WHERE org_id = ? AND entity_type = \'payment\' AND entity_id = ?
         ORDER BY id ASC'
    );
    if (!$stmt) {
        return $rows;
    }
    $stmt->bind_param('ii', $orgId, $paymentId);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = [
                'id' => (int) $row['id'],
                'action' => (string) $row['action'],
                'before' => json_decode((string) ($row['before_json'] ?? ''), true),
                'after' => json_decode((string) ($row['after_json'] ?? ''), true),
                'created_by' => ccAdminDisplayName($conn, $row['created_by'] ?? 0),
                'created_at' => (string) $row['created_at'],
                'created_at_label' => date('d/m/Y h:i A', strtotime($row['created_at'])),
            ];
        }
    }
    $stmt->close();
    return $rows;
}

function ccPaymentHistoryDetail($conn, $paymentId)
{
    $payment = ccFindPaymentHistory($conn, $paymentId);
    if (!$payment) {
        return null;
    }
    $bill = !empty($payment['bill_id']) ? ccFindBill($conn, (int) $payment['bill_id']) : null;
    return [
        'payment' => $payment,
        'bill' => $bill,
        'audit' => ccPaymentAuditHistory($conn, $paymentId),
        'modes' => ccPaymentModes(),
    ];
}

function ccValidatePaymentCorrection(array $input, $conn, array $payment): array
{
    if (($payment['status'] ?? '') !== 'posted') {
        return ['ok' => false, 'message' => 'Only confirmed payments can be corrected.'];
    }
    $amount = ccParseMoney($input['payment_amount'] ?? $input['amount'] ?? '');
    $paymentDate = ccParsePaymentDate($input['payment_date'] ?? '');
    $mode = trim((string) ($input['payment_mode'] ?? $input['payment_method'] ?? ''));
    $account = trim((string) ($input['paid_from_account'] ?? ''));
    $reference = trim((string) ($input['reference_no'] ?? ''));
    $notes = trim((string) ($input['remarks'] ?? $input['notes'] ?? ''));
    $reason = trim((string) ($input['correction_reason'] ?? $input['reason'] ?? ''));

    if ($amount === null || $amount <= 0) {
        return ['ok' => false, 'message' => 'Enter a payment amount greater than zero.'];
    }
    if ($paymentDate === '') {
        return ['ok' => false, 'message' => 'Enter a valid payment date.'];
    }
    if (!isset(ccPaymentModes()[$mode])) {
        return ['ok' => false, 'message' => 'Please select a valid payment mode.'];
    }
    if ($account === '' || strlen($account) > 120) {
        return ['ok' => false, 'message' => 'Enter the account used for this payment.'];
    }
    if ($reference === '' || strlen($reference) > 80) {
        return ['ok' => false, 'message' => 'Enter the transaction reference.'];
    }
    if (strlen($notes) > 500) {
        return ['ok' => false, 'message' => 'Remarks must be 500 characters or fewer.'];
    }
    if ($reason === '') {
        return ['ok' => false, 'message' => 'Enter a reason for this correction.'];
    }
    if (strlen($reason) > 500) {
        return ['ok' => false, 'message' => 'Correction reason must be 500 characters or fewer.'];
    }

    return [
        'ok' => true,
        'data' => [
            'amount' => $amount,
            'payment_date' => $paymentDate,
            'payment_method' => $mode,
            'paid_from_account' => $account,
            'reference_no' => $reference,
            'notes' => $notes !== '' ? $notes : null,
            'correction_reason' => $reason,
        ],
    ];
}

function ccCorrectPayment($conn, $paymentId, array $data): array
{
    if (!ccCanManagePaymentRecords()) {
        return ['ok' => false, 'message' => 'You are not authorized to correct payment records.'];
    }
    $paymentId = (int) $paymentId;
    $orgId = ccCurrentOrgId();
    $userId = ccCurrentUserId();
    $conn->begin_transaction();
    try {
        $lock = $conn->prepare('SELECT * FROM credit_card_payments WHERE id = ? AND org_id = ? LIMIT 1 FOR UPDATE');
        if (!$lock) {
            throw new RuntimeException('Could not lock the payment record.');
        }
        $lock->bind_param('ii', $paymentId, $orgId);
        $lock->execute();
        $row = $lock->get_result()->fetch_assoc();
        $lock->close();
        if (!$row) {
            throw new RuntimeException('Payment not found.');
        }
        if (($row['status'] ?? '') !== 'posted') {
            throw new RuntimeException('This payment has already been reversed and cannot be corrected.');
        }

        $allocStmt = $conn->prepare('SELECT id, bill_id, amount FROM credit_card_payment_allocations WHERE payment_id = ? AND org_id = ? LIMIT 1 FOR UPDATE');
        if (!$allocStmt) {
            throw new RuntimeException('Could not lock the payment allocation.');
        }
        $allocStmt->bind_param('ii', $paymentId, $orgId);
        $allocStmt->execute();
        $alloc = $allocStmt->get_result()->fetch_assoc();
        $allocStmt->close();
        if (!$alloc) {
            throw new RuntimeException('This payment is not allocated to a bill.');
        }
        $billId = (int) $alloc['bill_id'];

        $billLock = $conn->prepare('SELECT id FROM credit_card_bills WHERE id = ? AND org_id = ? LIMIT 1 FOR UPDATE');
        if (!$billLock) {
            throw new RuntimeException('Could not lock the monthly bill.');
        }
        $billLock->bind_param('ii', $billId, $orgId);
        $billLock->execute();
        $billLock->close();

        ccRefreshBillTotals($conn, $billId);
        $bill = ccFindBillRow($conn, $billId);
        if (!$bill) {
            throw new RuntimeException('Bill not found.');
        }
        $available = ccMoney(($bill['pending_amount'] ?? 0) + ($alloc['amount'] ?? 0));
        if (ccMoney($data['amount']) > $available) {
            throw new RuntimeException('Corrected amount cannot exceed the available bill balance of ' . ccFormatInr($available) . '.');
        }

        $before = ccFindPaymentHistory($conn, $paymentId);
        $notes = $data['notes'] !== null ? (string) $data['notes'] : '';
        $update = $conn->prepare(
            'UPDATE credit_card_payments
             SET payment_date = ?, amount = ?, payment_method = ?, paid_from_account = ?, reference_no = ?,
                 notes = NULLIF(?, \'\'), corrected_at = NOW(), corrected_by = ?, correction_reason = ?, updated_by = ?
             WHERE id = ? AND org_id = ? AND status = \'posted\'
             LIMIT 1'
        );
        if (!$update) {
            throw new RuntimeException('Could not correct the payment.');
        }
        $update->bind_param(
            'sdssssisiii',
            $data['payment_date'],
            $data['amount'],
            $data['payment_method'],
            $data['paid_from_account'],
            $data['reference_no'],
            $notes,
            $userId,
            $data['correction_reason'],
            $userId,
            $paymentId,
            $orgId
        );
        if (!$update->execute() || $update->affected_rows < 1) {
            $update->close();
            throw new RuntimeException('Could not correct the payment.');
        }
        $update->close();

        $allocUpdate = $conn->prepare('UPDATE credit_card_payment_allocations SET amount = ?, updated_by = ? WHERE id = ? AND org_id = ? LIMIT 1');
        if (!$allocUpdate) {
            throw new RuntimeException('Could not update the payment allocation.');
        }
        $allocId = (int) $alloc['id'];
        $allocUpdate->bind_param('diii', $data['amount'], $userId, $allocId, $orgId);
        if (!$allocUpdate->execute()) {
            $allocUpdate->close();
            throw new RuntimeException('Could not update the payment allocation.');
        }
        $allocUpdate->close();

        ccRefreshBillTotals($conn, $billId);
        $after = ccFindPaymentHistory($conn, $paymentId);
        ccWriteAuditLog($conn, 'payment', $paymentId, 'correct', $before, $after);
        ccWriteAuditLog($conn, 'bill', $billId, 'payment_correct', null, ccFindBill($conn, $billId));
        $conn->commit();
        return [
            'ok' => true,
            'message' => 'Payment corrected successfully.',
            'payment' => $after,
            'bill' => ccFindBill($conn, $billId),
        ];
    } catch (Throwable $e) {
        $conn->rollback();
        return ['ok' => false, 'message' => $e->getMessage() ?: 'Could not correct the payment.'];
    }
}

function ccReversePayment($conn, $paymentId, $reason): array
{
    if (!ccCanManagePaymentRecords()) {
        return ['ok' => false, 'message' => 'You are not authorized to reverse payment records.'];
    }
    $paymentId = (int) $paymentId;
    $reason = trim((string) $reason);
    if ($reason === '') {
        return ['ok' => false, 'message' => 'Enter a reason for this reversal.'];
    }
    if (strlen($reason) > 500) {
        return ['ok' => false, 'message' => 'Reversal reason must be 500 characters or fewer.'];
    }

    $orgId = ccCurrentOrgId();
    $userId = ccCurrentUserId();
    $conn->begin_transaction();
    try {
        $lock = $conn->prepare('SELECT * FROM credit_card_payments WHERE id = ? AND org_id = ? LIMIT 1 FOR UPDATE');
        if (!$lock) {
            throw new RuntimeException('Could not lock the payment record.');
        }
        $lock->bind_param('ii', $paymentId, $orgId);
        $lock->execute();
        $row = $lock->get_result()->fetch_assoc();
        $lock->close();
        if (!$row) {
            throw new RuntimeException('Payment not found.');
        }
        if (($row['status'] ?? '') === 'void') {
            throw new RuntimeException('This payment has already been reversed.');
        }

        $allocStmt = $conn->prepare('SELECT bill_id FROM credit_card_payment_allocations WHERE payment_id = ? AND org_id = ? LIMIT 1 FOR UPDATE');
        if (!$allocStmt) {
            throw new RuntimeException('Could not lock the payment allocation.');
        }
        $allocStmt->bind_param('ii', $paymentId, $orgId);
        $allocStmt->execute();
        $alloc = $allocStmt->get_result()->fetch_assoc();
        $allocStmt->close();
        $billId = (int) ($alloc['bill_id'] ?? 0);
        if ($billId > 0) {
            $billLock = $conn->prepare('SELECT id FROM credit_card_bills WHERE id = ? AND org_id = ? LIMIT 1 FOR UPDATE');
            if ($billLock) {
                $billLock->bind_param('ii', $billId, $orgId);
                $billLock->execute();
                $billLock->close();
            }
        }

        $before = ccFindPaymentHistory($conn, $paymentId);
        $update = $conn->prepare(
            'UPDATE credit_card_payments
             SET status = \'void\', reversed_at = NOW(), reversed_by = ?, reversal_reason = ?, updated_by = ?
             WHERE id = ? AND org_id = ? AND status = \'posted\'
             LIMIT 1'
        );
        if (!$update) {
            throw new RuntimeException('Could not reverse the payment.');
        }
        $update->bind_param('isiii', $userId, $reason, $userId, $paymentId, $orgId);
        if (!$update->execute() || $update->affected_rows < 1) {
            $update->close();
            throw new RuntimeException('This payment has already been reversed.');
        }
        $update->close();

        if ($billId > 0) {
            ccRefreshBillTotals($conn, $billId);
        }
        $after = ccFindPaymentHistory($conn, $paymentId);
        ccWriteAuditLog($conn, 'payment', $paymentId, 'reverse', $before, $after);
        if ($billId > 0) {
            ccWriteAuditLog($conn, 'bill', $billId, 'payment_reverse', null, ccFindBill($conn, $billId));
        }
        $conn->commit();
        return [
            'ok' => true,
            'message' => 'Payment reversed successfully.',
            'payment' => $after,
            'bill' => $billId > 0 ? ccFindBill($conn, $billId) : null,
        ];
    } catch (Throwable $e) {
        $conn->rollback();
        return ['ok' => false, 'message' => $e->getMessage() ?: 'Could not reverse the payment.'];
    }
}

function ccPaymentHistoryExportHeaders(): array
{
    return [
        'Payment Date',
        'Card Name',
        'Bank',
        'Last 4 Digits',
        'Billing Month',
        'Payment Amount',
        'Payment Mode',
        'Paid From Account',
        'Transaction Reference',
        'Receipt',
        'Payment Status',
        'Recorded By',
    ];
}

function ccPaymentHistoryExportRows(array $payments): array
{
    $rows = [];
    foreach ($payments as $payment) {
        $rows[] = [
            (string) ($payment['payment_date_label'] ?? ''),
            (string) ($payment['card_name'] ?? ''),
            (string) ($payment['bank_name'] ?? ''),
            (string) ($payment['last4'] ?? ''),
            (string) ($payment['bill_month_label'] ?? ''),
            number_format((float) ($payment['amount'] ?? 0), 2, '.', ''),
            (string) ($payment['payment_method_label'] ?? ''),
            (string) ($payment['paid_from_account'] ?? ''),
            (string) ($payment['reference_no'] ?? ''),
            !empty($payment['has_receipt']) ? 'Yes' : 'No',
            (string) ($payment['status_label'] ?? ''),
            (string) ($payment['recorded_by'] ?? ''),
        ];
    }
    return $rows;
}

function ccBuildPaymentHistoryPdf(array $payments, array $summary): string
{
    $pageWidth = 842;
    $pageHeight = 595;
    $rowHeight = 16;
    $rowsPerPage = 26;
    $chunks = array_chunk($payments, $rowsPerPage);
    if (!$chunks) {
        $chunks = [[]];
    }

    $objects = [];
    $objects[] = '<< /Type /Catalog /Pages 2 0 R >>';
    $pageIds = [];
    $contentIds = [];
    $nextId = 3;
    foreach ($chunks as $index => $chunk) {
        $pageIds[] = $nextId;
        $contentIds[] = $nextId + 1;
        $nextId += 2;
    }
    $fontId = $nextId;
    $kids = [];
    foreach ($pageIds as $pageId) {
        $kids[] = $pageId . ' 0 R';
    }
    $objects[] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($pageIds) . ' >>';

    foreach ($chunks as $index => $chunk) {
        $pageNo = $index + 1;
        $lines = [];
        $lines[] = 'BT /F1 14 Tf 28 545 Td (' . ccPdfEscape('Credit Card Payment History') . ') Tj ET';
        $lines[] = 'BT /F1 9 Tf 28 528 Td (' . ccPdfEscape('Records: ' . $summary['total_records'] . '   Confirmed: Rs. ' . number_format((float) $summary['confirmed_amount'], 2) . '   This month: Rs. ' . number_format((float) $summary['month_amount'], 2) . '   Reversed: ' . $summary['reversed_count']) . ') Tj ET';
        $lines[] = 'BT /F1 8 Tf 28 510 Td (' . ccPdfEscape('Date  Card  Bank  Last4  Month  Amount  Mode  Reference  Status  Recorded By') . ') Tj ET';
        $y = 494;
        if (!$chunk) {
            $lines[] = 'BT /F1 9 Tf 28 ' . $y . ' Td (' . ccPdfEscape('No payment records match the selected filters.') . ') Tj ET';
        }
        foreach ($chunk as $payment) {
            $line = sprintf(
                '%s  %s  %s  %s  %s  %s  %s  %s  %s  %s',
                (string) $payment['payment_date_label'],
                substr((string) $payment['card_name'], 0, 14),
                substr((string) $payment['bank_name'], 0, 10),
                (string) $payment['last4'],
                (string) $payment['bill_month_label'],
                number_format((float) $payment['amount'], 2, '.', ''),
                substr((string) $payment['payment_method_label'], 0, 12),
                substr((string) $payment['reference_no'], 0, 12),
                (string) $payment['status_label'],
                substr((string) $payment['recorded_by'], 0, 12)
            );
            $lines[] = 'BT /F1 8 Tf 28 ' . $y . ' Td (' . ccPdfEscape($line) . ') Tj ET';
            $y -= $rowHeight;
        }
        $lines[] = 'BT /F1 8 Tf 28 24 Td (' . ccPdfEscape('Page ' . $pageNo . ' of ' . count($chunks)) . ') Tj ET';
        $stream = implode("\n", $lines);
        $objects[] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . $pageWidth . ' ' . $pageHeight . '] /Contents ' . $contentIds[$index] . ' 0 R /Resources << /Font << /F1 ' . $fontId . ' 0 R >> >> >>';
        $objects[] = '<< /Length ' . strlen($stream) . " >>\nstream\n" . $stream . "\nendstream";
    }
    $objects[] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';

    $pdf = "%PDF-1.4\n";
    $offsets = [0];
    foreach ($objects as $i => $object) {
        $offsets[] = strlen($pdf);
        $pdf .= ($i + 1) . " 0 obj\n" . $object . "\nendobj\n";
    }
    $xref = strlen($pdf);
    $pdf .= 'xref
0 ' . (count($objects) + 1) . '
0000000000 65535 f 
';
    for ($i = 1; $i <= count($objects); $i++) {
        $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
    }
    $pdf .= 'trailer
<< /Size ' . (count($objects) + 1) . ' /Root 1 0 R >>
startxref
' . $xref . '
%%EOF';
    return $pdf;
}

function ccPaymentHistoryPrintHtml(array $payments, array $summary): string
{
    $rows = '';
    if (!$payments) {
        $rows = '<tr><td colspan="12">No payment records match the selected filters.</td></tr>';
    }
    foreach ($payments as $payment) {
        $rows .= '<tr>'
            . '<td>' . htmlspecialchars((string) $payment['payment_date_label'], ENT_QUOTES, 'UTF-8') . '</td>'
            . '<td>' . htmlspecialchars((string) $payment['card_name'], ENT_QUOTES, 'UTF-8') . '</td>'
            . '<td>' . htmlspecialchars((string) $payment['bank_name'], ENT_QUOTES, 'UTF-8') . '</td>'
            . '<td>' . htmlspecialchars((string) $payment['last4'], ENT_QUOTES, 'UTF-8') . '</td>'
            . '<td>' . htmlspecialchars((string) $payment['bill_month_label'], ENT_QUOTES, 'UTF-8') . '</td>'
            . '<td>' . htmlspecialchars((string) $payment['amount_label'], ENT_QUOTES, 'UTF-8') . '</td>'
            . '<td>' . htmlspecialchars((string) $payment['payment_method_label'], ENT_QUOTES, 'UTF-8') . '</td>'
            . '<td>' . htmlspecialchars((string) $payment['paid_from_account'], ENT_QUOTES, 'UTF-8') . '</td>'
            . '<td>' . htmlspecialchars((string) $payment['reference_no'], ENT_QUOTES, 'UTF-8') . '</td>'
            . '<td>' . (!empty($payment['has_receipt']) ? 'Yes' : 'No') . '</td>'
            . '<td>' . htmlspecialchars((string) $payment['status_label'], ENT_QUOTES, 'UTF-8') . '</td>'
            . '<td>' . htmlspecialchars((string) $payment['recorded_by'], ENT_QUOTES, 'UTF-8') . '</td>'
            . '</tr>';
    }

    return '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Payment History</title>'
        . '<style>body{font-family:Arial,sans-serif;color:#0f172a;padding:24px}h1{margin:0 0 8px;font-size:22px}p{margin:0 0 16px;color:#475569}table{width:100%;border-collapse:collapse}th,td{border:1px solid #e2e8f0;padding:8px;font-size:12px;text-align:left}th{background:#fff1f2}</style>'
        . '</head><body onload="window.print()">'
        . '<h1>Credit Card Payment History</h1>'
        . '<p>Records: ' . (int) $summary['total_records']
        . ' · Confirmed: ' . htmlspecialchars($summary['confirmed_amount_label'], ENT_QUOTES, 'UTF-8')
        . ' · This month: ' . htmlspecialchars($summary['month_amount_label'], ENT_QUOTES, 'UTF-8')
        . ' · Reversed: ' . (int) $summary['reversed_count'] . '</p>'
        . '<table><thead><tr><th>Payment Date</th><th>Card Name</th><th>Bank</th><th>Last 4 Digits</th><th>Billing Month</th><th>Payment Amount</th><th>Payment Mode</th><th>Paid From Account</th><th>Transaction Reference</th><th>Receipt</th><th>Payment Status</th><th>Recorded By</th></tr></thead><tbody>'
        . $rows . '</tbody></table></body></html>';
}
