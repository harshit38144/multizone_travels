<?php

require_once __DIR__ . '/credit_card_payments_db.php';

function ccRefreshOrgBillTotals($conn): void
{
    $orgId = ccCurrentOrgId();
    $stmt = $conn->prepare('SELECT id FROM credit_card_bills WHERE org_id = ?');
    if (!$stmt) {
        return;
    }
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
        ccRefreshBillTotals($conn, $billId);
    }
}

function ccFinancialYearLabel($year, $month): string
{
    $year = (int) $year;
    $month = (int) $month;
    if ($year < 2000 || $month < 1 || $month > 12) {
        return '';
    }
    $start = $month >= 4 ? $year : $year - 1;
    return $start . '-' . substr((string) ($start + 1), -2);
}

function ccHistoryParseDate($value): string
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

function ccHistoryFiltersFromRequest(array $source): array
{
    return [
        'q' => trim((string) ($source['q'] ?? '')),
        'card_id' => (int) ($source['card_id'] ?? 0),
        'bank' => trim((string) ($source['bank'] ?? '')),
        'month' => trim((string) ($source['month'] ?? '')),
        'fy' => trim((string) ($source['fy'] ?? '')),
        'status' => trim((string) ($source['status'] ?? '')),
        'date_from' => ccHistoryParseDate($source['date_from'] ?? ''),
        'date_to' => ccHistoryParseDate($source['date_to'] ?? ''),
    ];
}

function ccHistoryBillPayload(array $bill): array
{
    $bill['financial_year'] = ccFinancialYearLabel($bill['cycle_year'] ?? 0, $bill['cycle_month'] ?? 0);
    $bill['outstanding_amount'] = (float) ($bill['pending_amount'] ?? 0);
    $bill['outstanding_amount_label'] = (string) ($bill['pending_amount_label'] ?? ccFormatInr($bill['outstanding_amount']));
    $bill['statement_date'] = (string) ($bill['bill_date'] ?? '');
    $bill['statement_date_label'] = (string) ($bill['bill_date_label'] ?? '');
    $bill['can_record_payment'] = (float) ($bill['pending_amount'] ?? 0) > 0;
    return $bill;
}

function ccFetchHistoryBills($conn): array
{
    ccRefreshOrgBillTotals($conn);
    $rows = [];
    foreach (ccFetchBills($conn) as $bill) {
        $rows[] = ccHistoryBillPayload($bill);
    }
    return $rows;
}

function ccFilterHistoryBills(array $bills, array $filters): array
{
    $query = strtolower(trim((string) ($filters['q'] ?? '')));
    $cardId = (int) ($filters['card_id'] ?? 0);
    $bank = trim((string) ($filters['bank'] ?? ''));
    $month = trim((string) ($filters['month'] ?? ''));
    $fy = trim((string) ($filters['fy'] ?? ''));
    $status = trim((string) ($filters['status'] ?? ''));
    $from = (string) ($filters['date_from'] ?? '');
    $to = (string) ($filters['date_to'] ?? '');

    return array_values(array_filter($bills, static function ($bill) use ($query, $cardId, $bank, $month, $fy, $status, $from, $to) {
        $hay = strtolower(
            ($bill['card_name'] ?? '') . ' ' .
            ($bill['last4'] ?? '') . ' ' .
            ($bill['bank_name'] ?? '') . ' ' .
            ($bill['bill_month_label'] ?? '') . ' ' .
            ($bill['status'] ?? '') . ' ' .
            ($bill['status_label'] ?? '') . ' ' .
            ($bill['due_status'] ?? '')
        );
        if ($query !== '' && strpos($hay, $query) === false) {
            return false;
        }
        if ($cardId > 0 && (int) ($bill['card_id'] ?? 0) !== $cardId) {
            return false;
        }
        if ($bank !== '' && (string) ($bill['bank_name'] ?? '') !== $bank) {
            return false;
        }
        if ($month !== '' && (string) ($bill['bill_month'] ?? '') !== $month) {
            return false;
        }
        if ($fy !== '' && (string) ($bill['financial_year'] ?? '') !== $fy) {
            return false;
        }
        if ($status === 'overdue' && ($bill['due_status'] ?? '') !== 'overdue') {
            return false;
        }
        if ($status !== '' && $status !== 'overdue' && (string) ($bill['status'] ?? '') !== $status) {
            return false;
        }
        $statementDate = (string) ($bill['bill_date'] ?? '');
        if ($from !== '' && ($statementDate === '' || $statementDate < $from)) {
            return false;
        }
        if ($to !== '' && ($statementDate === '' || $statementDate > $to)) {
            return false;
        }
        return true;
    }));
}

function ccHistorySummary(array $bills): array
{
    $total = 0.0;
    $paid = 0.0;
    $outstanding = 0.0;
    foreach ($bills as $bill) {
        $total += (float) ($bill['statement_amount'] ?? 0);
        $paid += (float) ($bill['paid_amount'] ?? 0);
        $outstanding += (float) ($bill['pending_amount'] ?? 0);
    }
    return [
        'total_bills' => count($bills),
        'total_amount' => ccMoney($total),
        'paid_amount' => ccMoney($paid),
        'outstanding_amount' => ccMoney($outstanding),
        'total_amount_label' => ccFormatInr($total),
        'paid_amount_label' => ccFormatInr($paid),
        'outstanding_amount_label' => ccFormatInr($outstanding),
    ];
}

function ccHistoryMonthOptions(array $bills): array
{
    $seen = [];
    $options = [];
    foreach ($bills as $bill) {
        $value = (string) ($bill['bill_month'] ?? '');
        if ($value === '' || isset($seen[$value])) {
            continue;
        }
        $seen[$value] = true;
        $options[] = [
            'value' => $value,
            'label' => (string) ($bill['bill_month_label'] ?? $value),
        ];
    }
    usort($options, static function ($a, $b) {
        return strcmp($b['value'], $a['value']);
    });
    return $options;
}

function ccHistoryYearOptions(array $bills): array
{
    $seen = [];
    foreach ($bills as $bill) {
        $fy = (string) ($bill['financial_year'] ?? '');
        if ($fy !== '') {
            $seen[$fy] = true;
        }
    }
    $years = array_keys($seen);
    rsort($years);
    return $years;
}

function ccHistoryCardOptions($conn): array
{
    $cards = [];
    foreach (ccFetchCards($conn) as $card) {
        $cards[] = [
            'id' => (int) $card['id'],
            'card_name' => (string) $card['card_name'],
            'bank_name' => (string) $card['bank_name'],
            'last4' => (string) $card['last4'],
            'label' => trim($card['card_name'] . ' · ' . $card['bank_name'] . ' · •••• ' . $card['last4']),
        ];
    }
    return $cards;
}

function ccHistoryDetail($conn, $billId)
{
    $billId = (int) $billId;
    if ($billId <= 0) {
        return null;
    }
    ccRefreshBillTotals($conn, $billId);
    $bill = ccFindBill($conn, $billId);
    if (!$bill) {
        return null;
    }
    $bill = ccHistoryBillPayload($bill);
    $card = ccFindCard($conn, (int) $bill['card_id']);
    return [
        'bill' => $bill,
        'card' => $card,
        'payments' => ccFetchBillPayments($conn, $billId),
    ];
}

function ccHistoryExportRows(array $bills): array
{
    $rows = [];
    foreach ($bills as $bill) {
        $status = (string) ($bill['status_label'] ?? '');
        if (!empty($bill['is_overdue'])) {
            $status .= ' / Overdue';
        }
        $rows[] = [
            (string) ($bill['card_name'] ?? ''),
            (string) ($bill['bank_name'] ?? ''),
            (string) ($bill['last4'] ?? ''),
            (string) ($bill['bill_month_label'] ?? ''),
            (string) ($bill['financial_year'] ?? ''),
            (string) ($bill['statement_date_label'] ?? ''),
            (string) ($bill['due_date_label'] ?? ''),
            number_format((float) ($bill['statement_amount'] ?? 0), 2, '.', ''),
            number_format((float) ($bill['minimum_due'] ?? 0), 2, '.', ''),
            number_format((float) ($bill['paid_amount'] ?? 0), 2, '.', ''),
            number_format((float) ($bill['pending_amount'] ?? 0), 2, '.', ''),
            $status,
            (string) ($bill['notes'] ?? ''),
        ];
    }
    return $rows;
}

function ccHistoryExportHeaders(): array
{
    return [
        'Card Name',
        'Bank',
        'Last 4 Digits',
        'Billing Month',
        'Financial Year',
        'Statement Date',
        'Due Date',
        'Total Bill Amount',
        'Minimum Amount Due',
        'Paid Amount',
        'Outstanding Amount',
        'Payment Status',
        'Notes',
    ];
}

function ccPdfEscape($text): string
{
    $text = (string) $text;
    $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
    if ($converted !== false) {
        $text = $converted;
    }
    $text = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
    return preg_replace('/[^\x20-\x7E]/', '?', $text);
}

function ccBuildHistoryPdf(array $bills, array $summary): string
{
    $pageWidth = 842;
    $pageHeight = 595;
    $margin = 28;
    $rowHeight = 16;
    $headerY = 545;
    $usable = $pageHeight - 90;
    $rowsPerPage = max(1, (int) floor($usable / $rowHeight) - 2);
    $chunks = array_chunk($bills, $rowsPerPage);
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
        $lines[] = 'BT /F1 14 Tf 28 ' . $headerY . ' Td (' . ccPdfEscape('Credit Card Bill History') . ') Tj ET';
        $lines[] = 'BT /F1 9 Tf 28 528 Td (' . ccPdfEscape('Statements: ' . $summary['total_bills'] . '   Total: Rs. ' . number_format((float) $summary['total_amount'], 2) . '   Paid: Rs. ' . number_format((float) $summary['paid_amount'], 2) . '   Outstanding: Rs. ' . number_format((float) $summary['outstanding_amount'], 2)) . ') Tj ET';
        $lines[] = 'BT /F1 8 Tf 28 510 Td (' . ccPdfEscape('Card  Bank  Last4  Month  Statement  Due  Total  Min Due  Paid  Outstanding  Status') . ') Tj ET';
        $y = 494;
        if (!$chunk) {
            $lines[] = 'BT /F1 9 Tf 28 ' . $y . ' Td (' . ccPdfEscape('No bill history records match the selected filters.') . ') Tj ET';
        }
        foreach ($chunk as $bill) {
            $status = (string) ($bill['status_label'] ?? '');
            if (!empty($bill['is_overdue'])) {
                $status .= ' / Overdue';
            }
            $line = sprintf(
                '%s  %s  %s  %s  %s  %s  %s  %s  %s  %s  %s',
                substr((string) $bill['card_name'], 0, 16),
                substr((string) $bill['bank_name'], 0, 12),
                (string) $bill['last4'],
                (string) $bill['bill_month_label'],
                (string) $bill['statement_date_label'],
                (string) $bill['due_date_label'],
                number_format((float) $bill['statement_amount'], 2, '.', ''),
                number_format((float) $bill['minimum_due'], 2, '.', ''),
                number_format((float) $bill['paid_amount'], 2, '.', ''),
                number_format((float) $bill['pending_amount'], 2, '.', ''),
                $status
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

function ccHistoryPrintHtml(array $bills, array $summary): string
{
    $rows = '';
    if (!$bills) {
        $rows = '<tr><td colspan="12">No bill history records match the selected filters.</td></tr>';
    }
    foreach ($bills as $bill) {
        $status = htmlspecialchars((string) $bill['status_label'], ENT_QUOTES, 'UTF-8');
        if (!empty($bill['is_overdue'])) {
            $status .= ' / Overdue';
        }
        $rows .= '<tr>'
            . '<td>' . htmlspecialchars((string) $bill['card_name'], ENT_QUOTES, 'UTF-8') . '</td>'
            . '<td>' . htmlspecialchars((string) $bill['bank_name'], ENT_QUOTES, 'UTF-8') . '</td>'
            . '<td>' . htmlspecialchars((string) $bill['last4'], ENT_QUOTES, 'UTF-8') . '</td>'
            . '<td>' . htmlspecialchars((string) $bill['bill_month_label'], ENT_QUOTES, 'UTF-8') . '</td>'
            . '<td>' . htmlspecialchars((string) $bill['statement_date_label'], ENT_QUOTES, 'UTF-8') . '</td>'
            . '<td>' . htmlspecialchars((string) $bill['due_date_label'], ENT_QUOTES, 'UTF-8') . '</td>'
            . '<td>' . htmlspecialchars((string) $bill['statement_amount_label'], ENT_QUOTES, 'UTF-8') . '</td>'
            . '<td>' . htmlspecialchars((string) $bill['minimum_due_label'], ENT_QUOTES, 'UTF-8') . '</td>'
            . '<td>' . htmlspecialchars((string) $bill['paid_amount_label'], ENT_QUOTES, 'UTF-8') . '</td>'
            . '<td>' . htmlspecialchars((string) $bill['outstanding_amount_label'], ENT_QUOTES, 'UTF-8') . '</td>'
            . '<td>' . $status . '</td>'
            . '</tr>';
    }

    return '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Bill History</title>'
        . '<style>body{font-family:Arial,sans-serif;color:#0f172a;padding:24px}h1{margin:0 0 8px;font-size:22px}p{margin:0 0 16px;color:#475569}table{width:100%;border-collapse:collapse}th,td{border:1px solid #e2e8f0;padding:8px;font-size:12px;text-align:left}th{background:#fff1f2}</style>'
        . '</head><body onload="window.print()">'
        . '<h1>Credit Card Bill History</h1>'
        . '<p>Statements: ' . (int) $summary['total_bills']
        . ' · Total: ' . htmlspecialchars($summary['total_amount_label'], ENT_QUOTES, 'UTF-8')
        . ' · Paid: ' . htmlspecialchars($summary['paid_amount_label'], ENT_QUOTES, 'UTF-8')
        . ' · Outstanding: ' . htmlspecialchars($summary['outstanding_amount_label'], ENT_QUOTES, 'UTF-8') . '</p>'
        . '<table><thead><tr><th>Card Name</th><th>Bank</th><th>Last 4 Digits</th><th>Billing Month</th><th>Statement Date</th><th>Due Date</th><th>Total Bill Amount</th><th>Minimum Amount Due</th><th>Paid Amount</th><th>Outstanding Amount</th><th>Payment Status</th></tr></thead><tbody>'
        . $rows . '</tbody></table></body></html>';
}
