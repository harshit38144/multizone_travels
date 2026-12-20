<?php

require_once __DIR__ . '/credit_card_bills_db.php';

function ccPaymentModes(): array
{
    return [
        'bank_transfer' => 'Bank Transfer',
        'upi' => 'UPI',
        'neft' => 'NEFT',
        'rtgs' => 'RTGS',
        'imps' => 'IMPS',
        'cheque' => 'Cheque',
        'cash' => 'Cash',
        'debit_card' => 'Debit Card',
        'other' => 'Other',
    ];
}

function ccPaymentModeLabel($mode): string
{
    $modes = ccPaymentModes();
    $mode = (string) $mode;
    return $modes[$mode] ?? $mode;
}

function ccParsePaymentDate($value): string
{
    $raw = trim((string) $value);
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
        return $raw;
    }
    if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $raw, $m) && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
        return $m[3] . '-' . $m[2] . '-' . $m[1];
    }
    return '';
}

function ccReceiptStorageDir(): string
{
    $dir = dirname(__DIR__, 2) . '/uploads/private_credit_card_receipts';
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

function ccReceiptAbsolutePath($relative): string
{
    $base = basename(str_replace(['\\', "\0"], ['/', ''], (string) $relative));
    return ccReceiptStorageDir() . '/' . $base;
}

function ccValidateReceiptUpload(array $file): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'skipped' => true];
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'message' => 'The payment receipt could not be uploaded.'];
    }
    if (($file['size'] ?? 0) <= 0 || ($file['size'] ?? 0) > 8 * 1024 * 1024) {
        return ['ok' => false, 'message' => 'Upload a receipt smaller than 8 MB.'];
    }
    $name = (string) ($file['name'] ?? '');
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $allowedExt = ['pdf', 'jpg', 'jpeg', 'png'];
    if (!in_array($ext, $allowedExt, true)) {
        return ['ok' => false, 'message' => 'Upload a PDF, JPG or PNG receipt.'];
    }
    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['ok' => false, 'message' => 'The payment receipt could not be uploaded.'];
    }
    $mime = '';
    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo) {
            $mime = (string) finfo_file($finfo, $tmp);
            finfo_close($finfo);
        }
    }
    $allowedMime = [
        'pdf' => ['application/pdf', 'application/x-pdf'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
    ];
    if ($mime !== '' && !in_array($mime, $allowedMime[$ext], true)) {
        return ['ok' => false, 'message' => 'Upload a PDF, JPG or PNG receipt.'];
    }
    $handle = fopen($tmp, 'rb');
    $header = $handle ? (string) fread($handle, 8) : '';
    if ($handle) {
        fclose($handle);
    }
    $validHeader = ($ext === 'pdf' && strpos($header, '%PDF') === 0)
        || (in_array($ext, ['jpg', 'jpeg'], true) && strncmp($header, "\xFF\xD8\xFF", 3) === 0)
        || ($ext === 'png' && strncmp($header, "\x89PNG\r\n\x1A\n", 8) === 0);
    if (!$validHeader) {
        return ['ok' => false, 'message' => 'Upload a PDF, JPG or PNG receipt.'];
    }
    return [
        'ok' => true,
        'skipped' => false,
        'tmp' => $tmp,
        'ext' => $ext === 'jpeg' ? 'jpg' : $ext,
        'original_name' => substr($name, 0, 180),
    ];
}

function ccStoreReceiptFile($paymentId, array $upload): array
{
    $paymentId = (int) $paymentId;
    $ext = preg_replace('/[^a-z0-9]/', '', (string) ($upload['ext'] ?? 'pdf'));
    $filename = 'pay_' . $paymentId . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
    $dest = ccReceiptStorageDir() . '/' . $filename;
    if (!move_uploaded_file($upload['tmp'], $dest)) {
        return ['ok' => false, 'message' => 'The payment receipt could not be saved.'];
    }
    return [
        'ok' => true,
        'file' => $filename,
        'original_name' => (string) ($upload['original_name'] ?? $filename),
    ];
}

function ccDeleteReceiptFile($relative): void
{
    $path = ccReceiptAbsolutePath($relative);
    if ($relative !== '' && is_file($path)) {
        @unlink($path);
    }
}

function ccPaymentCardOptions($conn): array
{
    $cards = [];
    foreach (ccBillCardOptions($conn) as $card) {
        $cards[] = $card;
    }
    return $cards;
}

function ccBillBelongsToCard($conn, array $bill, $cardId): bool
{
    $billing = ccResolveBillingCard($conn, $cardId);
    if (!$billing) {
        return false;
    }
    return (int) ($bill['card_id'] ?? 0) === (int) $billing['id'];
}

function ccRefreshCardBills($conn, $cardId): void
{
    $billing = ccResolveBillingCard($conn, $cardId);
    if (!$billing) {
        return;
    }
    $orgId = ccCurrentOrgId();
    $billingId = (int) $billing['id'];
    $stmt = $conn->prepare('SELECT id FROM credit_card_bills WHERE org_id = ? AND card_id = ?');
    if (!$stmt) {
        return;
    }
    $stmt->bind_param('ii', $orgId, $billingId);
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
        ccRefreshBillTotals($conn, $billId);
    }
}

function ccOutstandingBillOption(array $bill): array
{
    return [
        'id' => (int) $bill['id'],
        'card_id' => (int) $bill['card_id'],
        'bill_month' => (string) $bill['bill_month'],
        'bill_month_label' => (string) $bill['bill_month_label'],
        'due_date' => (string) $bill['due_date'],
        'due_date_label' => (string) $bill['due_date_label'],
        'statement_amount' => (float) $bill['statement_amount'],
        'paid_amount' => (float) $bill['paid_amount'],
        'pending_amount' => (float) $bill['pending_amount'],
        'statement_amount_label' => (string) $bill['statement_amount_label'],
        'paid_amount_label' => (string) $bill['paid_amount_label'],
        'pending_amount_label' => (string) $bill['pending_amount_label'],
        'status' => (string) $bill['status'],
        'status_label' => (string) $bill['status_label'],
        'due_status' => (string) $bill['due_status'],
        'due_status_label' => (string) $bill['due_status_label'],
        'is_overdue' => !empty($bill['is_overdue']),
        'label' => trim($bill['bill_month_label'] . ' · Due ' . $bill['due_date_label'] . ' · ' . $bill['pending_amount_label'] . ' remaining'),
    ];
}

function ccFetchOutstandingBills($conn, $cardId, $includeBillId = 0): array
{
    ccRefreshCardBills($conn, $cardId);
    $billing = ccResolveBillingCard($conn, $cardId);
    if (!$billing) {
        return [];
    }
    $includeBillId = (int) $includeBillId;
    $rows = [];
    foreach (ccFetchBills($conn) as $bill) {
        if ((int) $bill['card_id'] !== (int) $billing['id']) {
            continue;
        }
        if ((float) $bill['pending_amount'] > 0 || (int) $bill['id'] === $includeBillId) {
            $rows[] = ccOutstandingBillOption($bill);
        }
    }
    return $rows;
}

function ccPaymentBillSnapshot($conn, $billId)
{
    $billId = (int) $billId;
    if ($billId <= 0) {
        return null;
    }
    ccRefreshBillTotals($conn, $billId);
    $bill = ccFindBill($conn, $billId);
    return $bill ? ccOutstandingBillOption($bill) : null;
}

function ccPaymentPayload(array $row): array
{
    $mode = (string) ($row['payment_method'] ?? '');
    return [
        'id' => (int) ($row['id'] ?? 0),
        'card_id' => (int) ($row['card_id'] ?? 0),
        'bill_id' => (int) ($row['bill_id'] ?? 0),
        'payment_date' => (string) ($row['payment_date'] ?? ''),
        'payment_date_label' => ccFormatDateDmy($row['payment_date'] ?? ''),
        'amount' => (float) ($row['amount'] ?? 0),
        'amount_label' => ccFormatInr($row['amount'] ?? 0),
        'allocated_amount' => (float) ($row['allocated_amount'] ?? $row['amount'] ?? 0),
        'payment_method' => $mode,
        'payment_method_label' => ccPaymentModeLabel($mode),
        'paid_from_account' => (string) ($row['paid_from_account'] ?? ''),
        'reference_no' => (string) ($row['reference_no'] ?? ''),
        'notes' => (string) ($row['notes'] ?? ''),
        'status' => (string) ($row['status'] ?? 'posted'),
        'has_receipt' => !empty($row['receipt_file']),
        'receipt_original_name' => (string) ($row['receipt_original_name'] ?? ''),
        'idempotency_key' => (string) ($row['idempotency_key'] ?? ''),
    ];
}

function ccFindPaymentByIdempotency($conn, $key)
{
    $key = trim((string) $key);
    if ($key === '') {
        return null;
    }
    $orgId = ccCurrentOrgId();
    $stmt = $conn->prepare(
        'SELECT p.*, a.bill_id, a.amount AS allocated_amount
         FROM credit_card_payments p
         LEFT JOIN credit_card_payment_allocations a ON a.payment_id = p.id
         WHERE p.org_id = ? AND p.idempotency_key = ?
         LIMIT 1'
    );
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('is', $orgId, $key);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return $row ? ccPaymentPayload($row) : null;
}

function ccFindPayment($conn, $id)
{
    $id = (int) $id;
    $orgId = ccCurrentOrgId();
    $stmt = $conn->prepare(
        'SELECT p.*, a.bill_id, a.amount AS allocated_amount
         FROM credit_card_payments p
         LEFT JOIN credit_card_payment_allocations a ON a.payment_id = p.id
         WHERE p.id = ? AND p.org_id = ?
         LIMIT 1'
    );
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('ii', $id, $orgId);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return $row ? ccPaymentPayload($row) : null;
}

function ccFetchBillPayments($conn, $billId): array
{
    $billId = (int) $billId;
    $orgId = ccCurrentOrgId();
    $rows = [];
    $stmt = $conn->prepare(
        'SELECT p.*, a.bill_id, a.amount AS allocated_amount
         FROM credit_card_payment_allocations a
         INNER JOIN credit_card_payments p ON p.id = a.payment_id
         WHERE a.org_id = ? AND a.bill_id = ? AND p.org_id = ? AND p.status = \'posted\'
         ORDER BY p.payment_date DESC, p.id DESC'
    );
    if (!$stmt) {
        return $rows;
    }
    $stmt->bind_param('iii', $orgId, $billId, $orgId);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = ccPaymentPayload($row);
        }
    }
    $stmt->close();
    return $rows;
}

function ccPaidFromAccountSuggestions($conn): array
{
    $orgId = ccCurrentOrgId();
    $accounts = [];
    $stmt = $conn->prepare(
        'SELECT DISTINCT paid_from_account
         FROM credit_card_payments
         WHERE org_id = ? AND paid_from_account IS NOT NULL AND paid_from_account <> \'\'
         ORDER BY paid_from_account ASC
         LIMIT 30'
    );
    if (!$stmt) {
        return $accounts;
    }
    $stmt->bind_param('i', $orgId);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $accounts[] = (string) $row['paid_from_account'];
        }
    }
    $stmt->close();
    return $accounts;
}

function ccValidatePaymentInput(array $input, $conn): array
{
    $cardId = (int) ($input['card_id'] ?? 0);
    $billId = (int) ($input['bill_id'] ?? 0);
    $amount = ccParseMoney($input['payment_amount'] ?? $input['amount'] ?? '');
    $paymentDate = ccParsePaymentDate($input['payment_date'] ?? '');
    $mode = trim((string) ($input['payment_mode'] ?? $input['payment_method'] ?? ''));
    $account = trim((string) ($input['paid_from_account'] ?? ''));
    $reference = trim((string) ($input['reference_no'] ?? $input['transaction_reference'] ?? ''));
    $notes = trim((string) ($input['remarks'] ?? $input['notes'] ?? ''));
    $idempotency = trim((string) ($input['idempotency_key'] ?? ''));

    $card = ccFindCard($conn, $cardId);
    if (!$card) {
        return ['ok' => false, 'message' => 'Please select a valid credit card.'];
    }
    $billing = ccResolveBillingCard($conn, $cardId);
    if (!$billing) {
        return ['ok' => false, 'message' => 'Please select a valid billing account.'];
    }
    $bill = ccFindBill($conn, $billId);
    if (!$bill) {
        return ['ok' => false, 'message' => 'Please select a valid monthly bill.'];
    }
    if (!ccBillBelongsToCard($conn, $bill, $cardId)) {
        return ['ok' => false, 'message' => 'The selected bill does not belong to this credit card.'];
    }
    if ($amount === null || $amount <= 0) {
        return ['ok' => false, 'message' => 'Enter a payment amount greater than zero.'];
    }
    if ($paymentDate === '') {
        return ['ok' => false, 'message' => 'Enter a valid payment date.'];
    }
    if (!isset(ccPaymentModes()[$mode])) {
        return ['ok' => false, 'message' => 'Please select a valid payment mode.'];
    }
    if ($account === '') {
        return ['ok' => false, 'message' => 'Enter the account used for this payment.'];
    }
    if (strlen($account) > 120) {
        return ['ok' => false, 'message' => 'Paid from account must be 120 characters or fewer.'];
    }
    if ($reference === '') {
        return ['ok' => false, 'message' => 'Enter the transaction reference.'];
    }
    if (strlen($reference) > 80) {
        return ['ok' => false, 'message' => 'Transaction reference must be 80 characters or fewer.'];
    }
    if (strlen($notes) > 500) {
        return ['ok' => false, 'message' => 'Remarks must be 500 characters or fewer.'];
    }
    if ($idempotency === '' || !preg_match('/^[a-f0-9]{32,64}$/', $idempotency)) {
        return ['ok' => false, 'message' => 'This payment request is missing a valid submission token. Refresh the page and try again.'];
    }

    return [
        'ok' => true,
        'data' => [
            'card_id' => (int) $billing['id'],
            'selected_card_id' => $cardId,
            'bill_id' => $billId,
            'amount' => $amount,
            'payment_date' => $paymentDate,
            'payment_method' => $mode,
            'paid_from_account' => $account,
            'reference_no' => $reference,
            'notes' => $notes !== '' ? $notes : null,
            'idempotency_key' => $idempotency,
        ],
    ];
}

function ccSaveBillPayment($conn, array $data, array $upload): array
{
    $existing = ccFindPaymentByIdempotency($conn, $data['idempotency_key']);
    if ($existing) {
        $bill = ccPaymentBillSnapshot($conn, (int) $existing['bill_id']);
        return [
            'ok' => true,
            'duplicate' => true,
            'message' => 'This payment was already recorded.',
            'payment' => $existing,
            'bill' => $bill,
        ];
    }

    $orgId = ccCurrentOrgId();
    $userId = ccCurrentUserId();
    $billId = (int) $data['bill_id'];
    $receiptFile = null;
    $receiptName = null;

    $conn->begin_transaction();
    try {
        $lock = $conn->prepare(
            'SELECT id, card_id, statement_amount, due_date
             FROM credit_card_bills
             WHERE id = ? AND org_id = ?
             LIMIT 1
             FOR UPDATE'
        );
        if (!$lock) {
            throw new RuntimeException('Could not lock the monthly bill.');
        }
        $lock->bind_param('ii', $billId, $orgId);
        $lock->execute();
        $locked = $lock->get_result()->fetch_assoc();
        $lock->close();
        if (!$locked) {
            throw new RuntimeException('Bill not found.');
        }
        if ((int) $locked['card_id'] !== (int) $data['card_id']) {
            throw new RuntimeException('The selected bill does not belong to this credit card.');
        }

        $again = ccFindPaymentByIdempotency($conn, $data['idempotency_key']);
        if ($again) {
            $conn->commit();
            return [
                'ok' => true,
                'duplicate' => true,
                'message' => 'This payment was already recorded.',
                'payment' => $again,
                'bill' => ccPaymentBillSnapshot($conn, (int) $again['bill_id']),
            ];
        }

        ccRefreshBillTotals($conn, $billId);
        $fresh = ccFindBillRow($conn, $billId);
        if (!$fresh) {
            throw new RuntimeException('Bill not found.');
        }
        $pending = ccMoney($fresh['pending_amount'] ?? 0);
        if ($pending <= 0) {
            throw new RuntimeException('This bill has no remaining balance to pay.');
        }
        if (ccMoney($data['amount']) > $pending) {
            throw new RuntimeException('Payment amount cannot exceed the remaining bill balance of ' . ccFormatInr($pending) . '.');
        }

        $notes = $data['notes'] !== null ? (string) $data['notes'] : '';
        $insert = $conn->prepare(
            'INSERT INTO credit_card_payments
                (org_id, card_id, payment_date, amount, payment_method, paid_from_account, reference_no, notes, idempotency_key, status, created_by, updated_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, NULLIF(?, \'\'), ?, \'posted\', ?, ?)'
        );
        if (!$insert) {
            throw new RuntimeException('Could not save the payment.');
        }
        $insert->bind_param(
            'iisdsssssii',
            $orgId,
            $data['card_id'],
            $data['payment_date'],
            $data['amount'],
            $data['payment_method'],
            $data['paid_from_account'],
            $data['reference_no'],
            $notes,
            $data['idempotency_key'],
            $userId,
            $userId
        );
        if (!$insert->execute()) {
            $insert->close();
            throw new RuntimeException('Could not save the payment.');
        }
        $paymentId = (int) $insert->insert_id;
        $insert->close();

        $alloc = $conn->prepare(
            'INSERT INTO credit_card_payment_allocations
                (org_id, payment_id, bill_id, amount, created_by, updated_by)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        if (!$alloc) {
            throw new RuntimeException('Could not allocate the payment to the bill.');
        }
        $alloc->bind_param('iiidii', $orgId, $paymentId, $billId, $data['amount'], $userId, $userId);
        if (!$alloc->execute()) {
            $alloc->close();
            throw new RuntimeException('Could not allocate the payment to the bill.');
        }
        $alloc->close();

        if (empty($upload['skipped'])) {
            $stored = ccStoreReceiptFile($paymentId, $upload);
            if (empty($stored['ok'])) {
                throw new RuntimeException($stored['message'] ?? 'The payment receipt could not be saved.');
            }
            $receiptFile = $stored['file'];
            $receiptName = $stored['original_name'];
            $fileStmt = $conn->prepare(
                'UPDATE credit_card_payments
                 SET receipt_file = ?, receipt_original_name = ?
                 WHERE id = ? AND org_id = ?
                 LIMIT 1'
            );
            if ($fileStmt) {
                $fileStmt->bind_param('ssii', $receiptFile, $receiptName, $paymentId, $orgId);
                $fileStmt->execute();
                $fileStmt->close();
            }
        }

        ccRefreshBillTotals($conn, $billId);
        $payment = ccFindPayment($conn, $paymentId);
        $bill = ccFindBill($conn, $billId);
        ccWriteAuditLog($conn, 'payment', $paymentId, 'create', null, $payment);
        ccWriteAuditLog($conn, 'bill', $billId, 'payment', null, $bill);
        $conn->commit();

        return [
            'ok' => true,
            'duplicate' => false,
            'message' => 'Payment recorded successfully.',
            'payment' => $payment,
            'bill' => $bill ? ccOutstandingBillOption($bill) : null,
        ];
    } catch (Throwable $e) {
        $conn->rollback();
        if ($receiptFile) {
            ccDeleteReceiptFile($receiptFile);
        }
        $message = $e->getMessage();
        if ($e instanceof mysqli_sql_exception && (int) $e->getCode() === 1062) {
            $existing = ccFindPaymentByIdempotency($conn, $data['idempotency_key']);
            if ($existing) {
                return [
                    'ok' => true,
                    'duplicate' => true,
                    'message' => 'This payment was already recorded.',
                    'payment' => $existing,
                    'bill' => ccPaymentBillSnapshot($conn, (int) $existing['bill_id']),
                ];
            }
        }
        if ($message === '') {
            $message = 'Could not save the payment.';
        }
        return ['ok' => false, 'message' => $message];
    }
}
