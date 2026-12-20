<?php

require_once __DIR__ . '/credit_card_payment_history_db.php';

function ccLedgerCurrentFinancialYear(): string
{
    return ccFinancialYearLabel((int) date('Y'), (int) date('n'));
}

function ccLedgerFyBounds($fy): array
{
    $fy = trim((string) $fy);
    if (!preg_match('/^(\d{4})-(\d{2})$/', $fy, $m)) {
        return ['', ''];
    }
    $startYear = (int) $m[1];
    return [$startYear . '-04-01', ($startYear + 1) . '-03-31'];
}

function ccLedgerCardOptions($conn): array
{
    $cards = [];
    foreach (ccFetchCards($conn) as $card) {
        $billing = ccResolveBillingCard($conn, (int) $card['id']);
        $cards[] = [
            'id' => (int) $card['id'],
            'billing_card_id' => $billing ? (int) $billing['id'] : (int) $card['id'],
            'card_name' => (string) $card['card_name'],
            'bank_name' => (string) $card['bank_name'],
            'last4' => (string) $card['last4'],
            'card_type' => (string) ($card['card_type'] ?? 'credit'),
            'label' => trim($card['card_name'] . ' · ' . $card['bank_name'] . ' · •••• ' . $card['last4']),
        ];
    }
    return $cards;
}

function ccLedgerFiltersFromRequest(array $source): array
{
    $fy = trim((string) ($source['fy'] ?? ''));
    $from = ccHistoryParseDate($source['date_from'] ?? '');
    $to = ccHistoryParseDate($source['date_to'] ?? '');
    if ($fy !== '') {
        $bounds = ccLedgerFyBounds($fy);
        if ($bounds[0] !== '') {
            if ($from === '' || $from < $bounds[0]) {
                $from = $bounds[0];
            }
            if ($to === '' || $to > $bounds[1]) {
                $to = $bounds[1];
            }
        }
    }
    return [
        'card_id' => (int) ($source['card_id'] ?? 0),
        'fy' => $fy,
        'date_from' => $from,
        'date_to' => $to,
    ];
}

function ccLedgerNewChargeAmount($statementAmount, $previousOutstanding): array
{
    $statement = ccMoney($statementAmount);
    $previous = max(0, ccMoney($previousOutstanding));
    if ($previous > 0 && $statement >= $previous) {
        return [
            'debit' => ccMoney($statement - $previous),
            'carried_forward' => $previous,
            'statement_amount' => $statement,
        ];
    }
    return [
        'debit' => $statement,
        'carried_forward' => 0.00,
        'statement_amount' => $statement,
    ];
}

function ccLedgerYearOptions(array $entries): array
{
    $seen = [ccLedgerCurrentFinancialYear() => true];
    foreach ($entries as $entry) {
        $date = (string) ($entry['txn_date'] ?? '');
        if (preg_match('/^(\d{4})-(\d{2})/', $date, $m)) {
            $fy = ccFinancialYearLabel((int) $m[1], (int) $m[2]);
            if ($fy !== '') {
                $seen[$fy] = true;
            }
        }
    }
    $years = array_keys($seen);
    rsort($years);
    return $years;
}

function ccLedgerEmptySummary(): array
{
    return [
        'opening_balance' => 0.00,
        'opening_balance_label' => ccFormatInr(0),
        'total_debits' => 0.00,
        'total_debits_label' => ccFormatInr(0),
        'total_payments' => 0.00,
        'total_payments_label' => ccFormatInr(0),
        'total_refunds' => 0.00,
        'total_refunds_label' => ccFormatInr(0),
        'closing_balance' => 0.00,
        'closing_balance_label' => ccFormatInr(0),
        'entry_count' => 0,
    ];
}

function ccLedgerSortEvents(array $events): array
{
    usort($events, static function ($a, $b) {
        $dateCmp = strcmp((string) $a['txn_date'], (string) $b['txn_date']);
        if ($dateCmp !== 0) {
            return $dateCmp;
        }
        $orderCmp = ((int) $a['sort_order']) <=> ((int) $b['sort_order']);
        if ($orderCmp !== 0) {
            return $orderCmp;
        }
        return ((int) $a['source_id']) <=> ((int) $b['source_id']);
    });
    return $events;
}

function ccFetchLedgerSourceEvents($conn, $billingCardId): array
{
    $orgId = ccCurrentOrgId();
    $billingCardId = (int) $billingCardId;
    $familyIds = ccBillingFamilyCardIds($conn, $billingCardId);
    $familyList = implode(',', array_map('intval', $familyIds));
    if ($familyList === '') {
        $familyList = (string) $billingCardId;
    }
    $events = [];
    $seen = [];

    $billStmt = $conn->prepare(
        'SELECT b.id, b.card_id, b.cycle_year, b.cycle_month, b.bill_date, b.statement_amount, b.notes
         FROM credit_card_bills b
         WHERE b.org_id = ? AND b.card_id = ?
         ORDER BY b.bill_date ASC, b.id ASC'
    );
    if ($billStmt) {
        $billStmt->bind_param('ii', $orgId, $billingCardId);
        $billStmt->execute();
        $res = $billStmt->get_result();
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $key = 'bill:' . (int) $row['id'];
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $year = (int) $row['cycle_year'];
                $month = (int) $row['cycle_month'];
                $events[] = [
                    'key' => $key,
                    'source_type' => 'bill',
                    'source_id' => (int) $row['id'],
                    'bill_id' => (int) $row['id'],
                    'payment_id' => 0,
                    'txn_date' => (string) $row['bill_date'],
                    'txn_type' => 'Monthly Charge',
                    'txn_type_key' => 'charge',
                    'particulars' => 'Monthly statement ' . ccMonthLabel($year, $month),
                    'reference_no' => 'BILL-' . (int) $row['id'],
                    'statement_amount' => ccMoney($row['statement_amount'] ?? 0),
                    'debit' => 0.00,
                    'credit' => 0.00,
                    'sort_order' => 10,
                    'notes' => (string) ($row['notes'] ?? ''),
                ];
            }
        }
        $billStmt->close();
    }

    $paySql = 'SELECT p.id, p.card_id, p.payment_date, p.amount, p.payment_method, p.reference_no, p.notes, p.status,
                      p.reversed_at, p.reversal_reason, a.bill_id
               FROM credit_card_payments p
               LEFT JOIN credit_card_payment_allocations a ON a.payment_id = p.id
               WHERE p.org_id = ? AND (p.card_id IN (' . $familyList . ') OR a.bill_id IN (
                    SELECT id FROM credit_card_bills WHERE org_id = ? AND card_id = ?
               ))
               ORDER BY p.payment_date ASC, p.id ASC';
    $payStmt = $conn->prepare($paySql);
    if ($payStmt) {
        $payStmt->bind_param('iii', $orgId, $orgId, $billingCardId);
        $payStmt->execute();
        $res = $payStmt->get_result();
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $paymentId = (int) $row['id'];
                $payKey = 'payment:' . $paymentId;
                if (!isset($seen[$payKey])) {
                    $seen[$payKey] = true;
                    $mode = ccPaymentModeLabel($row['payment_method'] ?? '');
                    $events[] = [
                        'key' => $payKey,
                        'source_type' => 'payment',
                        'source_id' => $paymentId,
                        'bill_id' => (int) ($row['bill_id'] ?? 0),
                        'payment_id' => $paymentId,
                        'txn_date' => (string) $row['payment_date'],
                        'txn_type' => 'Payment',
                        'txn_type_key' => 'payment',
                        'particulars' => 'Payment · ' . $mode . ((($row['status'] ?? '') === 'void') ? ' · later reversed' : ''),
                        'reference_no' => (string) ($row['reference_no'] ?? ''),
                        'statement_amount' => 0.00,
                        'debit' => 0.00,
                        'credit' => ccMoney($row['amount'] ?? 0),
                        'sort_order' => 30,
                        'notes' => (string) ($row['notes'] ?? ''),
                        'payment_status' => (string) ($row['status'] ?? 'posted'),
                    ];
                }
                if (($row['status'] ?? '') === 'void') {
                    $revKey = 'reversal:' . $paymentId;
                    if (!isset($seen[$revKey])) {
                        $seen[$revKey] = true;
                        $revDate = !empty($row['reversed_at']) ? substr((string) $row['reversed_at'], 0, 10) : (string) $row['payment_date'];
                        $reason = trim((string) ($row['reversal_reason'] ?? ''));
                        $events[] = [
                            'key' => $revKey,
                            'source_type' => 'reversal',
                            'source_id' => $paymentId,
                            'bill_id' => (int) ($row['bill_id'] ?? 0),
                            'payment_id' => $paymentId,
                            'txn_date' => $revDate,
                            'txn_type' => 'Payment Reversal',
                            'txn_type_key' => 'reversal',
                            'particulars' => $reason !== '' ? ('Payment reversal · ' . $reason) : 'Payment reversal',
                            'reference_no' => (string) ($row['reference_no'] ?? ''),
                            'statement_amount' => 0.00,
                            'debit' => ccMoney($row['amount'] ?? 0),
                            'credit' => 0.00,
                            'sort_order' => 50,
                            'notes' => $reason,
                        ];
                    }
                }
            }
        }
        $payStmt->close();
    }

    $adjSql = 'SELECT id, card_id, bill_id, adjustment_type, effect, amount, adjustment_date, notes
               FROM credit_card_adjustments
               WHERE org_id = ? AND (card_id IN (' . $familyList . ') OR bill_id IN (
                    SELECT id FROM credit_card_bills WHERE org_id = ? AND card_id = ?
               ))
               ORDER BY adjustment_date ASC, id ASC';
    $adjStmt = $conn->prepare($adjSql);
    if ($adjStmt) {
        $adjStmt->bind_param('iii', $orgId, $orgId, $billingCardId);
        $adjStmt->execute();
        $res = $adjStmt->get_result();
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $adjId = (int) $row['id'];
                $key = 'adjustment:' . $adjId;
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $type = (string) ($row['adjustment_type'] ?? 'other');
                $signed = ccAdjustmentSignedAmount($row['effect'] ?? 'increase', $row['amount'] ?? 0);
                $isRefund = in_array($type, ['refund', 'credit', 'waiver'], true) || $signed < 0;
                $labels = [
                    'fee' => 'Fee',
                    'interest' => 'Interest',
                    'refund' => 'Refund',
                    'credit' => 'Credit Adjustment',
                    'waiver' => 'Waiver',
                    'other' => 'Adjustment',
                ];
                $typeLabel = $labels[$type] ?? 'Adjustment';
                $notes = trim((string) ($row['notes'] ?? ''));
                $events[] = [
                    'key' => $key,
                    'source_type' => 'adjustment',
                    'source_id' => $adjId,
                    'bill_id' => (int) ($row['bill_id'] ?? 0),
                    'payment_id' => 0,
                    'txn_date' => (string) $row['adjustment_date'],
                    'txn_type' => $isRefund && $signed <= 0 ? ($type === 'refund' ? 'Refund' : $typeLabel) : $typeLabel,
                    'txn_type_key' => ($type === 'refund' || ($isRefund && $signed < 0)) ? 'refund' : 'adjustment',
                    'particulars' => $notes !== '' ? ($typeLabel . ' · ' . $notes) : $typeLabel,
                    'reference_no' => 'ADJ-' . $adjId,
                    'statement_amount' => 0.00,
                    'debit' => $signed > 0 ? $signed : 0.00,
                    'credit' => $signed < 0 ? abs($signed) : 0.00,
                    'sort_order' => $signed > 0 ? 20 : 40,
                    'notes' => $notes,
                    'adjustment_type' => $type,
                ];
            }
        }
        $adjStmt->close();
    }

    return ccLedgerSortEvents($events);
}

function ccBuildCardLedger($conn, array $filters): array
{
    $cardId = (int) ($filters['card_id'] ?? 0);
    $from = (string) ($filters['date_from'] ?? '');
    $to = (string) ($filters['date_to'] ?? '');
    $card = $cardId > 0 ? ccFindCard($conn, $cardId) : null;
    $billing = $card ? ccResolveBillingCard($conn, $cardId) : null;
    if (!$billing) {
        return [
            'card' => null,
            'billing_card_id' => 0,
            'entries' => [],
            'all_entries' => [],
            'summary' => ccLedgerEmptySummary(),
            'years' => [ccLedgerCurrentFinancialYear()],
        ];
    }

    ccRefreshOrgBillTotals($conn);
    $events = ccFetchLedgerSourceEvents($conn, (int) $billing['id']);
    $running = 0.00;
    $opening = 0.00;
    $openingSet = false;
    $rows = [];
    $allPosted = [];

    foreach ($events as $event) {
        $txnDate = (string) $event['txn_date'];
        if ($from !== '' && !$openingSet && $txnDate >= $from) {
            $opening = $running;
            $openingSet = true;
        }

        if (($event['source_type'] ?? '') === 'bill') {
            $charge = ccLedgerNewChargeAmount($event['statement_amount'] ?? 0, max(0, $running));
            $event['debit'] = $charge['debit'];
            $event['carried_forward'] = $charge['carried_forward'];
            if ($charge['carried_forward'] > 0) {
                $event['particulars'] .= ' · new charges after excluding carried-forward ' . ccFormatInr($charge['carried_forward']);
            }
        }

        $running = ccMoney($running + (float) $event['debit'] - (float) $event['credit']);
        $event['running_balance'] = $running;
        $event['txn_date_label'] = ccFormatDateDmy($txnDate);
        $event['debit_label'] = ((float) $event['debit'] > 0) ? ccFormatInr($event['debit']) : '—';
        $event['credit_label'] = ((float) $event['credit'] > 0) ? ccFormatInr($event['credit']) : '—';
        $event['running_balance_label'] = ccFormatInr($running);
        $event['open_url'] = ccLedgerOpenUrl($event, (int) $billing['id']);
        $event['open_label'] = (($event['source_type'] ?? '') === 'bill' || (($event['source_type'] ?? '') === 'adjustment' && (int) ($event['bill_id'] ?? 0) > 0))
            ? 'Open Bill'
            : 'Open Payment';
        $allPosted[] = $event;

        if ($from !== '' && $txnDate < $from) {
            continue;
        }
        if ($to !== '' && $txnDate > $to) {
            continue;
        }
        $rows[] = $event;
    }

    if (!$openingSet) {
        $opening = ($from !== '') ? $running : 0.00;
        if ($from === '') {
            $opening = 0.00;
        }
    }

    $closing = $opening;
    if ($rows) {
        $closing = (float) $rows[count($rows) - 1]['running_balance'];
    } elseif ($to !== '') {
        $closing = $running;
        foreach ($allPosted as $posted) {
            if ((string) $posted['txn_date'] <= $to) {
                $closing = (float) $posted['running_balance'];
            }
        }
        if ($from !== '' && !$rows) {
            $closing = $opening;
            foreach ($allPosted as $posted) {
                if ((string) $posted['txn_date'] < $from) {
                    $closing = (float) $posted['running_balance'];
                }
            }
        }
    } else {
        $closing = $opening;
    }

    $totalDebits = 0.00;
    $totalPayments = 0.00;
    $totalRefunds = 0.00;
    foreach ($rows as $row) {
        $totalDebits += (float) $row['debit'];
        if (($row['txn_type_key'] ?? '') === 'payment') {
            $totalPayments += (float) $row['credit'];
        } elseif ((float) $row['credit'] > 0) {
            $totalRefunds += (float) $row['credit'];
        }
    }

    $summary = [
        'opening_balance' => ccMoney($opening),
        'opening_balance_label' => ccFormatInr($opening),
        'total_debits' => ccMoney($totalDebits),
        'total_debits_label' => ccFormatInr($totalDebits),
        'total_payments' => ccMoney($totalPayments),
        'total_payments_label' => ccFormatInr($totalPayments),
        'total_refunds' => ccMoney($totalRefunds),
        'total_refunds_label' => ccFormatInr($totalRefunds),
        'closing_balance' => ccMoney($closing),
        'closing_balance_label' => ccFormatInr($closing),
        'entry_count' => count($rows),
    ];

    return [
        'card' => $card,
        'billing_card' => $billing,
        'billing_card_id' => (int) $billing['id'],
        'entries' => $rows,
        'all_entries' => $allPosted,
        'summary' => $summary,
        'years' => ccLedgerYearOptions($allPosted),
    ];
}

function ccLedgerOpenUrl(array $event, $billingCardId): string
{
    $billingCardId = (int) $billingCardId;
    $billId = (int) ($event['bill_id'] ?? 0);
    $source = (string) ($event['source_type'] ?? '');
    if ($source === 'bill' || ($source === 'adjustment' && $billId > 0 && (int) ($event['payment_id'] ?? 0) <= 0)) {
        return 'credit_cards/bill_history.php';
    }
    $url = 'credit_cards/payment_history.php?card_id=' . $billingCardId;
    if ($billId > 0) {
        $url .= '&bill_id=' . $billId;
    }
    return $url;
}

function ccLedgerExportHeaders(): array
{
    return [
        'Date',
        'Transaction Type',
        'Particulars',
        'Reference Number',
        'Debit Amount',
        'Credit Amount',
        'Running Balance',
    ];
}

function ccLedgerExportRows(array $entries): array
{
    $rows = [];
    foreach ($entries as $entry) {
        $rows[] = [
            (string) ($entry['txn_date_label'] ?? ''),
            (string) ($entry['txn_type'] ?? ''),
            (string) ($entry['particulars'] ?? ''),
            (string) ($entry['reference_no'] ?? ''),
            number_format((float) ($entry['debit'] ?? 0), 2, '.', ''),
            number_format((float) ($entry['credit'] ?? 0), 2, '.', ''),
            number_format((float) ($entry['running_balance'] ?? 0), 2, '.', ''),
        ];
    }
    return $rows;
}

function ccBuildLedgerPdf(array $entries, array $summary, $cardLabel = ''): string
{
    $pageWidth = 842;
    $pageHeight = 595;
    $rowHeight = 16;
    $rowsPerPage = 24;
    $chunks = array_chunk($entries, $rowsPerPage);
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
        $lines[] = 'BT /F1 14 Tf 28 545 Td (' . ccPdfEscape('Credit Card Ledger') . ') Tj ET';
        $lines[] = 'BT /F1 9 Tf 28 528 Td (' . ccPdfEscape(($cardLabel !== '' ? $cardLabel . '   ' : '') . 'Opening: Rs. ' . number_format((float) $summary['opening_balance'], 2) . '   Debits: Rs. ' . number_format((float) $summary['total_debits'], 2) . '   Payments: Rs. ' . number_format((float) $summary['total_payments'], 2) . '   Refunds: Rs. ' . number_format((float) $summary['total_refunds'], 2) . '   Closing: Rs. ' . number_format((float) $summary['closing_balance'], 2)) . ') Tj ET';
        $lines[] = 'BT /F1 8 Tf 28 510 Td (' . ccPdfEscape('Date  Type  Particulars  Reference  Debit  Credit  Balance') . ') Tj ET';
        $y = 494;
        if (!$chunk) {
            $lines[] = 'BT /F1 9 Tf 28 ' . $y . ' Td (' . ccPdfEscape('No ledger entries match the selected filters.') . ') Tj ET';
        }
        foreach ($chunk as $entry) {
            $line = sprintf(
                '%s  %s  %s  %s  %s  %s  %s',
                (string) $entry['txn_date_label'],
                substr((string) $entry['txn_type'], 0, 16),
                substr((string) $entry['particulars'], 0, 34),
                substr((string) $entry['reference_no'], 0, 14),
                number_format((float) $entry['debit'], 2, '.', ''),
                number_format((float) $entry['credit'], 2, '.', ''),
                number_format((float) $entry['running_balance'], 2, '.', '')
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

function ccLedgerPrintHtml(array $entries, array $summary, $cardLabel = ''): string
{
    $rows = '';
    if (!$entries) {
        $rows = '<tr><td colspan="7">No ledger entries match the selected filters.</td></tr>';
    }
    foreach ($entries as $entry) {
        $rows .= '<tr>'
            . '<td>' . htmlspecialchars((string) $entry['txn_date_label'], ENT_QUOTES, 'UTF-8') . '</td>'
            . '<td>' . htmlspecialchars((string) $entry['txn_type'], ENT_QUOTES, 'UTF-8') . '</td>'
            . '<td>' . htmlspecialchars((string) $entry['particulars'], ENT_QUOTES, 'UTF-8') . '</td>'
            . '<td>' . htmlspecialchars((string) $entry['reference_no'], ENT_QUOTES, 'UTF-8') . '</td>'
            . '<td>' . htmlspecialchars((string) $entry['debit_label'], ENT_QUOTES, 'UTF-8') . '</td>'
            . '<td>' . htmlspecialchars((string) $entry['credit_label'], ENT_QUOTES, 'UTF-8') . '</td>'
            . '<td>' . htmlspecialchars((string) $entry['running_balance_label'], ENT_QUOTES, 'UTF-8') . '</td>'
            . '</tr>';
    }

    return '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Card Ledger</title>'
        . '<style>body{font-family:Arial,sans-serif;color:#0f172a;padding:24px}h1{margin:0 0 8px;font-size:22px}p{margin:0 0 16px;color:#475569}table{width:100%;border-collapse:collapse}th,td{border:1px solid #e2e8f0;padding:8px;font-size:12px;text-align:left}th{background:#fff1f2}</style>'
        . '</head><body onload="window.print()">'
        . '<h1>Credit Card Ledger</h1>'
        . '<p>' . htmlspecialchars($cardLabel, ENT_QUOTES, 'UTF-8')
        . ' · Opening: ' . htmlspecialchars($summary['opening_balance_label'], ENT_QUOTES, 'UTF-8')
        . ' · Debits: ' . htmlspecialchars($summary['total_debits_label'], ENT_QUOTES, 'UTF-8')
        . ' · Payments: ' . htmlspecialchars($summary['total_payments_label'], ENT_QUOTES, 'UTF-8')
        . ' · Refunds: ' . htmlspecialchars($summary['total_refunds_label'], ENT_QUOTES, 'UTF-8')
        . ' · Closing: ' . htmlspecialchars($summary['closing_balance_label'], ENT_QUOTES, 'UTF-8') . '</p>'
        . '<table><thead><tr><th>Date</th><th>Transaction Type</th><th>Particulars</th><th>Reference Number</th><th>Debit Amount</th><th>Credit Amount</th><th>Running Balance</th></tr></thead><tbody>'
        . $rows . '</tbody></table></body></html>';
}
