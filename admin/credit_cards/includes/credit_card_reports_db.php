<?php

require_once __DIR__ . '/credit_card_dashboard_db.php';
require_once __DIR__ . '/credit_card_rewards_db.php';

function ccCanViewCreditCardReports(): bool
{
    return isset($_SESSION['role']) && (string) $_SESSION['role'] === '1';
}

function ccReportCatalog(): array
{
    return [
        'card_wise' => 'Card-wise Report',
        'bank_wise' => 'Bank-wise Report',
        'monthly_bills' => 'Monthly Bill Report',
        'payments' => 'Payment Report',
        'outstanding' => 'Outstanding Report',
        'overdue' => 'Overdue Report',
        'utilization' => 'Credit Utilization Report',
        'rewards' => 'Rewards and Cashback Report',
        'financial_year' => 'Financial Year Report',
        'ledger' => 'Card Ledger Report',
    ];
}

function ccReportPaymentStatusOptions(): array
{
    return [
        'unpaid' => 'Unpaid',
        'partial' => 'Partially Paid',
        'paid' => 'Paid',
        'overdue' => 'Overdue',
        'posted' => 'Confirmed Payment',
        'void' => 'Reversed Payment',
    ];
}

function ccReportFiltersFromRequest(array $source): array
{
    $report = trim((string) ($source['report'] ?? 'card_wise'));
    if (!isset(ccReportCatalog()[$report])) {
        $report = 'card_wise';
    }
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
    $sort = trim((string) ($source['sort'] ?? ''));
    $dir = strtolower(trim((string) ($source['dir'] ?? 'asc'))) === 'desc' ? 'desc' : 'asc';
    return [
        'report' => $report,
        'card_id' => (int) ($source['card_id'] ?? 0),
        'bank' => trim((string) ($source['bank'] ?? '')),
        'month' => trim((string) ($source['month'] ?? '')),
        'fy' => $fy,
        'date_from' => $from,
        'date_to' => $to,
        'payment_status' => trim((string) ($source['payment_status'] ?? '')),
        'q' => trim((string) ($source['q'] ?? '')),
        'sort' => $sort,
        'dir' => $dir,
    ];
}

function ccReportDateInRange($date, $from, $to): bool
{
    return ccDashboardDateInRange($date, $from, $to);
}

function ccReportMonthMatches($dateOrMonth, $month): bool
{
    $month = trim((string) $month);
    if ($month === '') {
        return true;
    }
    $value = (string) $dateOrMonth;
    if (preg_match('/^\d{4}-\d{2}$/', $value)) {
        return $value === $month;
    }
    return ccDashboardMonthKey($value) === $month;
}

function ccReportCardMatches($conn, $rowCardId, $filterCardId): bool
{
    $filterCardId = (int) $filterCardId;
    $rowCardId = (int) $rowCardId;
    if ($filterCardId <= 0) {
        return true;
    }
    if ($rowCardId === $filterCardId) {
        return true;
    }
    $filterBilling = ccResolveBillingCard($conn, $filterCardId);
    $rowBilling = ccResolveBillingCard($conn, $rowCardId);
    $filterBillingId = $filterBilling ? (int) $filterBilling['id'] : $filterCardId;
    $rowBillingId = $rowBilling ? (int) $rowBilling['id'] : $rowCardId;
    return $filterBillingId > 0 && $filterBillingId === $rowBillingId;
}

function ccReportBillStatusMatches(array $bill, $status): bool
{
    $status = trim((string) $status);
    if ($status === '') {
        return true;
    }
    if ($status === 'overdue') {
        return ($bill['due_status'] ?? '') === 'overdue';
    }
    if (in_array($status, ['unpaid', 'partial', 'paid'], true)) {
        return ($bill['status'] ?? '') === $status;
    }
    return true;
}

function ccReportSearchRows(array $rows, $query): array
{
    $query = strtolower(trim((string) $query));
    if ($query === '') {
        return $rows;
    }
    return array_values(array_filter($rows, static function ($row) use ($query) {
        $hay = strtolower(implode(' ', array_map(static function ($value) {
            return is_scalar($value) ? (string) $value : '';
        }, $row)));
        return strpos($hay, $query) !== false;
    }));
}

function ccReportSortRows(array $rows, $sort, $dir, array $columns): array
{
    $keys = [];
    foreach ($columns as $column) {
        $keys[] = (string) ($column['key'] ?? '');
    }
    if ($sort === '' || !in_array($sort, $keys, true)) {
        return $rows;
    }
    $desc = $dir === 'desc';
    usort($rows, static function ($a, $b) use ($sort, $desc) {
        $left = $a[$sort] ?? '';
        $right = $b[$sort] ?? '';
        if (is_numeric($left) && is_numeric($right)) {
            $cmp = $left <=> $right;
        } else {
            $cmp = strcasecmp((string) $left, (string) $right);
        }
        return $desc ? -$cmp : $cmp;
    });
    return $rows;
}

function ccReportContext($conn, array $filters): array
{
    $cards = ccFetchCards($conn);
    $bills = ccFetchHistoryBills($conn);
    $payments = ccFetchPaymentHistory($conn);
    $rewards = ccFetchRewards($conn);
    $asOf = ($filters['date_to'] ?? '') !== '' ? $filters['date_to'] : '';
    $cardMap = [];
    $billingCards = [];
    foreach ($cards as $card) {
        $cardMap[(int) $card['id']] = $card;
        if (ccDashboardIsBillingCard($card)) {
            $billingCards[(int) $card['id']] = $card;
        }
    }
    $ledgers = [];
    $billCharges = [];
    foreach ($billingCards as $billingId => $billingCard) {
        $ledgers[$billingId] = ccDashboardLedgerForCard($conn, $billingId, $asOf);
        foreach ($ledgers[$billingId]['bill_charges'] as $billId => $charge) {
            $billCharges[$billId] = $charge;
        }
    }
    foreach ($bills as $index => $bill) {
        $billId = (int) $bill['id'];
        $charge = $billCharges[$billId]['debit'] ?? (float) ($bill['statement_amount'] ?? 0);
        $bills[$index]['new_charge'] = ccMoney($charge);
        $bills[$index]['new_charge_label'] = ccFormatInr($charge);
        $bills[$index]['carried_forward'] = ccMoney($billCharges[$billId]['carried_forward'] ?? 0);
        $bills[$index]['carried_forward_label'] = ccFormatInr($billCharges[$billId]['carried_forward'] ?? 0);
    }
    return [
        'cards' => $cards,
        'card_map' => $cardMap,
        'billing_cards' => $billingCards,
        'bills' => $bills,
        'payments' => $payments,
        'rewards' => $rewards,
        'ledgers' => $ledgers,
        'as_of' => $asOf,
    ];
}

function ccReportFilteredCards(array $context, array $filters, $billingOnly = false): array
{
    $rows = [];
    $source = $billingOnly ? $context['billing_cards'] : [];
    if (!$billingOnly) {
        foreach ($context['cards'] as $card) {
            $source[(int) $card['id']] = $card;
        }
    }
    $filterCardId = (int) ($filters['card_id'] ?? 0);
    $filterBillingId = $filterCardId;
    if ($billingOnly && $filterCardId > 0) {
        $filterCard = $context['card_map'][$filterCardId] ?? null;
        if ($filterCard && ($filterCard['card_type'] ?? '') === 'addon' && !empty($filterCard['parent_card_id'])) {
            $filterBillingId = (int) $filterCard['parent_card_id'];
        }
    }
    foreach ($source as $card) {
        if ($filterCardId > 0) {
            $cardId = (int) $card['id'];
            if ($billingOnly ? $cardId !== $filterBillingId : $cardId !== $filterCardId) {
                continue;
            }
        }
        if (($filters['bank'] ?? '') !== '' && (string) $card['bank_name'] !== (string) $filters['bank']) {
            continue;
        }
        $rows[] = $card;
    }
    return $rows;
}

function ccReportCardPeriodTotals($conn, array $context, array $filters, $cardId): array
{
    $cardId = (int) $cardId;
    $billAmount = 0.00;
    $pending = 0.00;
    $paid = 0.00;
    $confirmed = 0.00;
    foreach ($context['bills'] as $bill) {
        if ((int) $bill['card_id'] !== $cardId) {
            continue;
        }
        if (!ccReportMonthMatches($bill['bill_month'] ?? '', $filters['month'] ?? '')) {
            continue;
        }
        if (!ccReportDateInRange($bill['bill_date'] ?? '', $filters['date_from'] ?? '', $filters['date_to'] ?? '')) {
            continue;
        }
        if (!ccReportBillStatusMatches($bill, $filters['payment_status'] ?? '')) {
            continue;
        }
        $billAmount += (float) ($bill['new_charge'] ?? 0);
        $pending += (float) ($bill['pending_amount'] ?? 0);
        $paid += (float) ($bill['paid_amount'] ?? 0);
    }
    foreach ($context['payments'] as $payment) {
        if ((int) ($payment['card_id'] ?? 0) !== $cardId) {
            continue;
        }
        if (($payment['status'] ?? '') !== 'posted') {
            continue;
        }
        if (!ccReportMonthMatches($payment['payment_date'] ?? '', $filters['month'] ?? '')) {
            continue;
        }
        if (!ccReportDateInRange($payment['payment_date'] ?? '', $filters['date_from'] ?? '', $filters['date_to'] ?? '')) {
            continue;
        }
        $confirmed += (float) ($payment['amount'] ?? 0);
    }
    $cardRewards = [];
    foreach ($context['rewards'] as $reward) {
        if ((int) ($reward['card_id'] ?? 0) !== $cardId) {
            continue;
        }
        if (!ccReportMonthMatches($reward['entry_date'] ?? '', $filters['month'] ?? '')) {
            continue;
        }
        if (!ccReportDateInRange($reward['entry_date'] ?? '', $filters['date_from'] ?? '', $filters['date_to'] ?? '')) {
            continue;
        }
        $cardRewards[] = $reward;
    }
    $rewardSummary = ccRewardSummary($cardRewards);
    return [
        'bill_amount' => ccMoney($billAmount),
        'paid_amount' => ccMoney($paid),
        'pending_amount' => ccMoney($pending),
        'confirmed_payments' => ccMoney($confirmed),
        'reward_points' => (int) ($rewardSummary['available_points'] ?? 0),
        'cashback' => (float) ($rewardSummary['total_cashback'] ?? 0),
        'earned_points' => (int) ($rewardSummary['total_earned'] ?? 0),
        'redeemed_points' => (int) ($rewardSummary['total_redeemed'] ?? 0),
        'expiring_points' => (int) ($rewardSummary['expiring_points'] ?? 0),
    ];
}

function ccBuildCardWiseReport($conn, array $context, array $filters): array
{
    $rows = [];
    $limit = 0.00;
    $available = 0.00;
    $outstanding = 0.00;
    $billAmount = 0.00;
    $payments = 0.00;
    foreach (ccReportFilteredCards($context, $filters, false) as $card) {
        $cardId = (int) $card['id'];
        $isBilling = ccDashboardIsBillingCard($card);
        $billingId = $isBilling ? $cardId : (int) ($card['parent_card_id'] ?? 0);
        $period = ccReportCardPeriodTotals($conn, $context, $filters, $cardId);
        $cardOutstanding = $isBilling ? ccMoney(max(0, $context['ledgers'][$cardId]['closing'] ?? 0)) : 0.00;
        $cardLimit = $isBilling ? (float) $card['credit_limit'] : 0.00;
        $cardAvailable = $isBilling ? (float) $card['available_limit'] : 0.00;
        $rows[] = [
            'card_name' => (string) $card['card_name'],
            'bank_name' => (string) $card['bank_name'],
            'last4' => (string) $card['last4'],
            'card_type' => (($card['card_type'] ?? '') === 'addon') ? 'Add-on' : 'Credit',
            'limit_label' => $isBilling ? ccFormatInr($cardLimit) : 'Shared',
            'available_label' => $isBilling ? ccFormatInr($cardAvailable) : 'Shared',
            'utilized_label' => $isBilling ? ccFormatInr(max(0, $cardLimit - $cardAvailable)) : 'Shared',
            'utilization' => $isBilling ? ccUtilizationPercent($cardLimit, $cardAvailable) : 0,
            'utilization_label' => $isBilling ? (number_format(ccUtilizationPercent($cardLimit, $cardAvailable), 2) . '%') : 'Shared',
            'bill_amount' => $period['bill_amount'],
            'bill_amount_label' => ccFormatInr($period['bill_amount']),
            'confirmed_payments' => $period['confirmed_payments'],
            'confirmed_payments_label' => ccFormatInr($period['confirmed_payments']),
            'outstanding' => $cardOutstanding,
            'outstanding_label' => $isBilling ? ccFormatInr($cardOutstanding) : 'Shared',
            'reward_points' => $period['reward_points'],
            'reward_points_label' => number_format($period['reward_points']),
            'cashback_label' => ccFormatInr($period['cashback']),
            'status' => (string) ($card['status'] ?? ''),
            'billing_card_id' => $billingId,
        ];
        if ($isBilling) {
            if (($card['status'] ?? '') === 'active') {
                $limit += $cardLimit;
                $available += $cardAvailable;
            }
            $outstanding += $cardOutstanding;
        }
        $billAmount += $period['bill_amount'];
        $payments += $period['confirmed_payments'];
    }
    return [
        'columns' => [
            ['key' => 'card_name', 'label' => 'Card Name'],
            ['key' => 'bank_name', 'label' => 'Bank'],
            ['key' => 'last4', 'label' => 'Last 4 Digits'],
            ['key' => 'card_type', 'label' => 'Card Type'],
            ['key' => 'limit_label', 'label' => 'Credit Limit'],
            ['key' => 'available_label', 'label' => 'Available Limit'],
            ['key' => 'utilization_label', 'label' => 'Utilization'],
            ['key' => 'bill_amount', 'label' => 'Bill Charges'],
            ['key' => 'confirmed_payments', 'label' => 'Confirmed Payments'],
            ['key' => 'outstanding', 'label' => 'Outstanding'],
            ['key' => 'reward_points', 'label' => 'Available Points'],
            ['key' => 'cashback_label', 'label' => 'Cashback'],
        ],
        'rows' => $rows,
        'summary' => [
            ['label' => 'Cards', 'value' => (string) count($rows)],
            ['label' => 'Credit Limit', 'value' => ccFormatInr($limit)],
            ['label' => 'Available Limit', 'value' => ccFormatInr($available)],
            ['label' => 'Bill Charges', 'value' => ccFormatInr($billAmount)],
            ['label' => 'Confirmed Payments', 'value' => ccFormatInr($payments)],
            ['label' => 'Outstanding', 'value' => ccFormatInr($outstanding)],
        ],
        'totals' => [
            'limit' => ccMoney($limit),
            'available' => ccMoney($available),
            'bill_amount' => ccMoney($billAmount),
            'confirmed_payments' => ccMoney($payments),
            'outstanding' => ccMoney($outstanding),
        ],
    ];
}

function ccBuildBankWiseReport($conn, array $context, array $filters): array
{
    $groups = [];
    foreach ($context['cards'] as $card) {
        if (($filters['card_id'] ?? 0) > 0 && (int) $card['id'] !== (int) $filters['card_id']) {
            continue;
        }
        $bank = (string) $card['bank_name'];
        if (($filters['bank'] ?? '') !== '' && $bank !== (string) $filters['bank']) {
            continue;
        }
        if (!isset($groups[$bank])) {
            $groups[$bank] = [
                'bank_name' => $bank,
                'card_count' => 0,
                'billing_count' => 0,
                'limit' => 0.00,
                'available' => 0.00,
                'bill_amount' => 0.00,
                'confirmed_payments' => 0.00,
                'outstanding' => 0.00,
                'reward_points' => 0,
                'cashback' => 0.00,
            ];
        }
        $groups[$bank]['card_count']++;
        $period = ccReportCardPeriodTotals($conn, $context, $filters, (int) $card['id']);
        $groups[$bank]['bill_amount'] += $period['bill_amount'];
        $groups[$bank]['confirmed_payments'] += $period['confirmed_payments'];
        $groups[$bank]['reward_points'] += $period['reward_points'];
        $groups[$bank]['cashback'] += $period['cashback'];
        if (ccDashboardIsBillingCard($card)) {
            $groups[$bank]['billing_count']++;
            if (($card['status'] ?? '') === 'active') {
                $groups[$bank]['limit'] += (float) $card['credit_limit'];
                $groups[$bank]['available'] += (float) $card['available_limit'];
            }
            $groups[$bank]['outstanding'] += ccMoney(max(0, $context['ledgers'][(int) $card['id']]['closing'] ?? 0));
        }
    }
    $rows = [];
    $limit = 0.00;
    $outstanding = 0.00;
    $payments = 0.00;
    $billAmount = 0.00;
    foreach ($groups as $group) {
        $utilized = max(0, $group['limit'] - $group['available']);
        $rows[] = [
            'bank_name' => $group['bank_name'],
            'card_count' => $group['card_count'],
            'billing_count' => $group['billing_count'],
            'limit' => ccMoney($group['limit']),
            'limit_label' => ccFormatInr($group['limit']),
            'available_label' => ccFormatInr($group['available']),
            'utilized_label' => ccFormatInr($utilized),
            'utilization_label' => number_format(ccUtilizationPercent($group['limit'], $group['available']), 2) . '%',
            'bill_amount' => ccMoney($group['bill_amount']),
            'bill_amount_label' => ccFormatInr($group['bill_amount']),
            'confirmed_payments' => ccMoney($group['confirmed_payments']),
            'confirmed_payments_label' => ccFormatInr($group['confirmed_payments']),
            'outstanding' => ccMoney($group['outstanding']),
            'outstanding_label' => ccFormatInr($group['outstanding']),
            'reward_points' => (int) $group['reward_points'],
            'reward_points_label' => number_format($group['reward_points']),
            'cashback_label' => ccFormatInr($group['cashback']),
        ];
        $limit += $group['limit'];
        $outstanding += $group['outstanding'];
        $payments += $group['confirmed_payments'];
        $billAmount += $group['bill_amount'];
    }
    return [
        'columns' => [
            ['key' => 'bank_name', 'label' => 'Bank'],
            ['key' => 'card_count', 'label' => 'Cards'],
            ['key' => 'billing_count', 'label' => 'Billing Accounts'],
            ['key' => 'limit', 'label' => 'Credit Limit'],
            ['key' => 'available_label', 'label' => 'Available Limit'],
            ['key' => 'utilization_label', 'label' => 'Utilization'],
            ['key' => 'bill_amount', 'label' => 'Bill Charges'],
            ['key' => 'confirmed_payments', 'label' => 'Confirmed Payments'],
            ['key' => 'outstanding', 'label' => 'Outstanding'],
            ['key' => 'reward_points', 'label' => 'Available Points'],
            ['key' => 'cashback_label', 'label' => 'Cashback'],
        ],
        'rows' => $rows,
        'summary' => [
            ['label' => 'Banks', 'value' => (string) count($rows)],
            ['label' => 'Credit Limit', 'value' => ccFormatInr($limit)],
            ['label' => 'Bill Charges', 'value' => ccFormatInr($billAmount)],
            ['label' => 'Confirmed Payments', 'value' => ccFormatInr($payments)],
            ['label' => 'Outstanding', 'value' => ccFormatInr($outstanding)],
        ],
        'totals' => [
            'limit' => ccMoney($limit),
            'bill_amount' => ccMoney($billAmount),
            'confirmed_payments' => ccMoney($payments),
            'outstanding' => ccMoney($outstanding),
        ],
    ];
}

function ccFilterReportBills($conn, array $context, array $filters, $mode = 'all'): array
{
    $rows = [];
    foreach ($context['bills'] as $bill) {
        if (!ccReportCardMatches($conn, (int) $bill['card_id'], (int) ($filters['card_id'] ?? 0))) {
            continue;
        }
        if (($filters['bank'] ?? '') !== '' && (string) $bill['bank_name'] !== (string) $filters['bank']) {
            continue;
        }
        if (!ccReportMonthMatches($bill['bill_month'] ?? '', $filters['month'] ?? '')) {
            continue;
        }
        if (!ccReportDateInRange($bill['bill_date'] ?? '', $filters['date_from'] ?? '', $filters['date_to'] ?? '')) {
            continue;
        }
        if (!ccReportBillStatusMatches($bill, $filters['payment_status'] ?? '')) {
            continue;
        }
        if ($mode === 'outstanding' && (float) ($bill['pending_amount'] ?? 0) <= 0) {
            continue;
        }
        if ($mode === 'overdue' && ($bill['due_status'] ?? '') !== 'overdue') {
            continue;
        }
        $rows[] = $bill;
    }
    return $rows;
}

function ccBillReportRows(array $bills): array
{
    $rows = [];
    foreach ($bills as $bill) {
        $rows[] = [
            'card_name' => (string) $bill['card_name'],
            'bank_name' => (string) $bill['bank_name'],
            'last4' => (string) $bill['last4'],
            'bill_month_label' => (string) $bill['bill_month_label'],
            'bill_date' => (string) $bill['bill_date'],
            'bill_date_label' => (string) $bill['bill_date_label'],
            'due_date' => (string) $bill['due_date'],
            'due_date_label' => (string) $bill['due_date_label'],
            'statement_amount' => (float) $bill['statement_amount'],
            'statement_amount_label' => (string) $bill['statement_amount_label'],
            'new_charge' => (float) ($bill['new_charge'] ?? $bill['statement_amount']),
            'new_charge_label' => (string) ($bill['new_charge_label'] ?? $bill['statement_amount_label']),
            'carried_forward_label' => (string) ($bill['carried_forward_label'] ?? ccFormatInr(0)),
            'paid_amount' => (float) $bill['paid_amount'],
            'paid_amount_label' => (string) $bill['paid_amount_label'],
            'pending_amount' => (float) $bill['pending_amount'],
            'pending_amount_label' => (string) $bill['pending_amount_label'],
            'status_label' => (string) $bill['status_label'],
            'due_status_label' => (string) $bill['due_status_label'],
        ];
    }
    return $rows;
}

function ccBuildMonthlyBillReport($conn, array $context, array $filters): array
{
    $bills = ccFilterReportBills($conn, $context, $filters, 'all');
    $rows = ccBillReportRows($bills);
    $charges = 0.00;
    $statement = 0.00;
    $paid = 0.00;
    $pending = 0.00;
    foreach ($bills as $bill) {
        $charges += (float) ($bill['new_charge'] ?? 0);
        $statement += (float) ($bill['statement_amount'] ?? 0);
        $paid += (float) ($bill['paid_amount'] ?? 0);
        $pending += (float) ($bill['pending_amount'] ?? 0);
    }
    return [
        'columns' => [
            ['key' => 'card_name', 'label' => 'Card Name'],
            ['key' => 'bank_name', 'label' => 'Bank'],
            ['key' => 'last4', 'label' => 'Last 4 Digits'],
            ['key' => 'bill_month_label', 'label' => 'Billing Month'],
            ['key' => 'bill_date', 'label' => 'Bill Date'],
            ['key' => 'due_date', 'label' => 'Due Date'],
            ['key' => 'statement_amount', 'label' => 'Statement Amount'],
            ['key' => 'new_charge', 'label' => 'New Charges'],
            ['key' => 'paid_amount', 'label' => 'Paid Amount'],
            ['key' => 'pending_amount', 'label' => 'Pending Amount'],
            ['key' => 'status_label', 'label' => 'Payment Status'],
            ['key' => 'due_status_label', 'label' => 'Due Status'],
        ],
        'rows' => $rows,
        'summary' => [
            ['label' => 'Bills', 'value' => (string) count($rows)],
            ['label' => 'New Charges', 'value' => ccFormatInr($charges)],
            ['label' => 'Statement Total', 'value' => ccFormatInr($statement)],
            ['label' => 'Paid Amount', 'value' => ccFormatInr($paid)],
            ['label' => 'Pending Amount', 'value' => ccFormatInr($pending)],
        ],
        'totals' => [
            'bill_amount' => ccMoney($charges),
            'statement_amount' => ccMoney($statement),
            'paid_amount' => ccMoney($paid),
            'pending_amount' => ccMoney($pending),
        ],
    ];
}

function ccBuildPaymentReport($conn, array $context, array $filters): array
{
    $rows = [];
    $confirmed = 0.00;
    $reversed = 0;
    foreach ($context['payments'] as $payment) {
        if (!ccReportCardMatches($conn, (int) $payment['card_id'], (int) ($filters['card_id'] ?? 0))) {
            continue;
        }
        if (($filters['bank'] ?? '') !== '' && (string) $payment['bank_name'] !== (string) $filters['bank']) {
            continue;
        }
        if (!ccReportMonthMatches($payment['payment_date'] ?? '', $filters['month'] ?? '')) {
            continue;
        }
        if (!ccReportDateInRange($payment['payment_date'] ?? '', $filters['date_from'] ?? '', $filters['date_to'] ?? '')) {
            continue;
        }
        $statusFilter = (string) ($filters['payment_status'] ?? '');
        if (in_array($statusFilter, ['posted', 'void'], true) && (string) ($payment['status'] ?? '') !== $statusFilter) {
            continue;
        }
        $rows[] = [
            'payment_date' => (string) $payment['payment_date'],
            'payment_date_label' => (string) $payment['payment_date_label'],
            'card_name' => (string) $payment['card_name'],
            'bank_name' => (string) $payment['bank_name'],
            'last4' => (string) $payment['last4'],
            'bill_month_label' => (string) ($payment['bill_month_label'] ?? ''),
            'amount' => (float) $payment['amount'],
            'amount_label' => (string) $payment['amount_label'],
            'payment_method_label' => (string) $payment['payment_method_label'],
            'reference_no' => (string) ($payment['reference_no'] ?? ''),
            'status' => (string) $payment['status'],
            'status_label' => (string) $payment['status_label'],
        ];
        if (($payment['status'] ?? '') === 'void') {
            $reversed++;
        } else {
            $confirmed += (float) $payment['amount'];
        }
    }
    return [
        'columns' => [
            ['key' => 'payment_date', 'label' => 'Payment Date'],
            ['key' => 'card_name', 'label' => 'Card Name'],
            ['key' => 'bank_name', 'label' => 'Bank'],
            ['key' => 'last4', 'label' => 'Last 4 Digits'],
            ['key' => 'bill_month_label', 'label' => 'Billing Month'],
            ['key' => 'amount', 'label' => 'Payment Amount'],
            ['key' => 'payment_method_label', 'label' => 'Payment Mode'],
            ['key' => 'reference_no', 'label' => 'Reference'],
            ['key' => 'status_label', 'label' => 'Payment Status'],
        ],
        'rows' => $rows,
        'summary' => [
            ['label' => 'Payment Records', 'value' => (string) count($rows)],
            ['label' => 'Confirmed Payments', 'value' => ccFormatInr($confirmed)],
            ['label' => 'Reversed Payments', 'value' => (string) $reversed],
        ],
        'totals' => [
            'confirmed_payments' => ccMoney($confirmed),
            'reversed_count' => $reversed,
        ],
    ];
}

function ccBuildOutstandingReport($conn, array $context, array $filters): array
{
    $bills = ccFilterReportBills($conn, $context, $filters, 'outstanding');
    $rows = ccBillReportRows($bills);
    $pending = 0.00;
    foreach ($bills as $bill) {
        $pending += (float) $bill['pending_amount'];
    }
    $ledgerOutstanding = 0.00;
    foreach (ccReportFilteredCards($context, $filters, true) as $card) {
        $ledgerOutstanding += ccMoney(max(0, $context['ledgers'][(int) $card['id']]['closing'] ?? 0));
    }
    return [
        'columns' => [
            ['key' => 'card_name', 'label' => 'Card Name'],
            ['key' => 'bank_name', 'label' => 'Bank'],
            ['key' => 'last4', 'label' => 'Last 4 Digits'],
            ['key' => 'bill_month_label', 'label' => 'Billing Month'],
            ['key' => 'due_date', 'label' => 'Due Date'],
            ['key' => 'statement_amount', 'label' => 'Statement Amount'],
            ['key' => 'paid_amount', 'label' => 'Paid Amount'],
            ['key' => 'pending_amount', 'label' => 'Outstanding'],
            ['key' => 'status_label', 'label' => 'Payment Status'],
            ['key' => 'due_status_label', 'label' => 'Due Status'],
        ],
        'rows' => $rows,
        'summary' => [
            ['label' => 'Outstanding Bills', 'value' => (string) count($rows)],
            ['label' => 'Ledger Outstanding', 'value' => ccFormatInr($ledgerOutstanding)],
            ['label' => 'Bill Pending Total', 'value' => ccFormatInr($pending)],
        ],
        'totals' => [
            'pending_amount' => ccMoney($pending),
            'outstanding' => ccMoney($ledgerOutstanding),
        ],
    ];
}

function ccBuildOverdueReport($conn, array $context, array $filters): array
{
    $bills = ccFilterReportBills($conn, $context, $filters, 'overdue');
    $rows = [];
    $pending = 0.00;
    $today = date('Y-m-d');
    foreach ($bills as $bill) {
        $days = 0;
        if (!empty($bill['due_date'])) {
            $days = (int) floor((strtotime($today) - strtotime($bill['due_date'])) / 86400);
        }
        $row = ccBillReportRows([$bill])[0];
        $row['days_overdue'] = max(0, $days);
        $rows[] = $row;
        $pending += (float) $bill['pending_amount'];
    }
    return [
        'columns' => [
            ['key' => 'card_name', 'label' => 'Card Name'],
            ['key' => 'bank_name', 'label' => 'Bank'],
            ['key' => 'last4', 'label' => 'Last 4 Digits'],
            ['key' => 'bill_month_label', 'label' => 'Billing Month'],
            ['key' => 'due_date', 'label' => 'Due Date'],
            ['key' => 'days_overdue', 'label' => 'Days Overdue'],
            ['key' => 'pending_amount', 'label' => 'Outstanding'],
            ['key' => 'status_label', 'label' => 'Payment Status'],
        ],
        'rows' => $rows,
        'summary' => [
            ['label' => 'Overdue Bills', 'value' => (string) count($rows)],
            ['label' => 'Overdue Amount', 'value' => ccFormatInr($pending)],
        ],
        'totals' => [
            'overdue_count' => count($rows),
            'overdue_amount' => ccMoney($pending),
        ],
    ];
}

function ccBuildUtilizationReport($conn, array $context, array $filters): array
{
    $rows = [];
    $limit = 0.00;
    $available = 0.00;
    foreach (ccReportFilteredCards($context, $filters, true) as $card) {
        if (($card['status'] ?? '') !== 'active') {
            continue;
        }
        $cardLimit = (float) $card['credit_limit'];
        $cardAvailable = (float) $card['available_limit'];
        $utilized = ccMoney(max(0, $cardLimit - $cardAvailable));
        $pct = ccUtilizationPercent($cardLimit, $cardAvailable);
        $rows[] = [
            'card_name' => (string) $card['card_name'],
            'bank_name' => (string) $card['bank_name'],
            'last4' => (string) $card['last4'],
            'limit' => $cardLimit,
            'limit_label' => ccFormatInr($cardLimit),
            'available' => $cardAvailable,
            'available_label' => ccFormatInr($cardAvailable),
            'utilized' => $utilized,
            'utilized_label' => ccFormatInr($utilized),
            'utilization' => $pct,
            'utilization_label' => number_format($pct, 2) . '%',
            'status' => (string) ($card['status'] ?? ''),
        ];
        $limit += $cardLimit;
        $available += $cardAvailable;
    }
    $utilizedTotal = ccMoney(max(0, $limit - $available));
    return [
        'columns' => [
            ['key' => 'card_name', 'label' => 'Card Name'],
            ['key' => 'bank_name', 'label' => 'Bank'],
            ['key' => 'last4', 'label' => 'Last 4 Digits'],
            ['key' => 'limit', 'label' => 'Credit Limit'],
            ['key' => 'available', 'label' => 'Available Limit'],
            ['key' => 'utilized', 'label' => 'Utilized Limit'],
            ['key' => 'utilization', 'label' => 'Utilization'],
            ['key' => 'status', 'label' => 'Status'],
        ],
        'rows' => $rows,
        'summary' => [
            ['label' => 'Billing Accounts', 'value' => (string) count($rows)],
            ['label' => 'Credit Limit', 'value' => ccFormatInr($limit)],
            ['label' => 'Available Limit', 'value' => ccFormatInr($available)],
            ['label' => 'Utilized Limit', 'value' => ccFormatInr($utilizedTotal)],
            ['label' => 'Utilization', 'value' => number_format(ccUtilizationPercent($limit, $available), 2) . '%'],
        ],
        'totals' => [
            'limit' => ccMoney($limit),
            'available' => ccMoney($available),
            'utilized' => $utilizedTotal,
            'utilization_pct' => ccUtilizationPercent($limit, $available),
        ],
    ];
}

function ccBuildRewardsReport($conn, array $context, array $filters): array
{
    $rows = [];
    $earned = 0;
    $redeemed = 0;
    $available = 0;
    $expiring = 0;
    $cashback = 0.00;
    foreach (ccReportFilteredCards($context, $filters, false) as $card) {
        $period = ccReportCardPeriodTotals($conn, $context, $filters, (int) $card['id']);
        $rows[] = [
            'card_name' => (string) $card['card_name'],
            'bank_name' => (string) $card['bank_name'],
            'last4' => (string) $card['last4'],
            'earned_points' => $period['earned_points'],
            'earned_points_label' => number_format($period['earned_points']),
            'redeemed_points' => $period['redeemed_points'],
            'redeemed_points_label' => number_format($period['redeemed_points']),
            'reward_points' => $period['reward_points'],
            'reward_points_label' => number_format($period['reward_points']),
            'expiring_points' => $period['expiring_points'],
            'expiring_points_label' => number_format($period['expiring_points']),
            'cashback' => $period['cashback'],
            'cashback_label' => ccFormatInr($period['cashback']),
        ];
        $earned += $period['earned_points'];
        $redeemed += $period['redeemed_points'];
        $available += $period['reward_points'];
        $expiring += $period['expiring_points'];
        $cashback += $period['cashback'];
    }
    return [
        'columns' => [
            ['key' => 'card_name', 'label' => 'Card Name'],
            ['key' => 'bank_name', 'label' => 'Bank'],
            ['key' => 'last4', 'label' => 'Last 4 Digits'],
            ['key' => 'earned_points', 'label' => 'Earned Points'],
            ['key' => 'redeemed_points', 'label' => 'Redeemed Points'],
            ['key' => 'reward_points', 'label' => 'Available Points'],
            ['key' => 'expiring_points', 'label' => 'Expiring Points'],
            ['key' => 'cashback', 'label' => 'Cashback'],
        ],
        'rows' => $rows,
        'summary' => [
            ['label' => 'Earned Points', 'value' => number_format($earned)],
            ['label' => 'Redeemed Points', 'value' => number_format($redeemed)],
            ['label' => 'Available Points', 'value' => number_format($available)],
            ['label' => 'Expiring Points', 'value' => number_format($expiring)],
            ['label' => 'Total Cashback', 'value' => ccFormatInr($cashback)],
        ],
        'totals' => [
            'earned_points' => $earned,
            'available_points' => $available,
            'cashback' => ccMoney($cashback),
        ],
    ];
}

function ccBuildFinancialYearReport($conn, array $context, array $filters): array
{
    $groups = [];
    foreach ($context['bills'] as $bill) {
        if (!ccReportCardMatches($conn, (int) $bill['card_id'], (int) ($filters['card_id'] ?? 0))) {
            continue;
        }
        if (($filters['bank'] ?? '') !== '' && (string) $bill['bank_name'] !== (string) $filters['bank']) {
            continue;
        }
        if (!ccReportMonthMatches($bill['bill_month'] ?? '', $filters['month'] ?? '')) {
            continue;
        }
        if (!ccReportDateInRange($bill['bill_date'] ?? '', $filters['date_from'] ?? '', $filters['date_to'] ?? '')) {
            continue;
        }
        if (!ccReportBillStatusMatches($bill, $filters['payment_status'] ?? '')) {
            continue;
        }
        $fy = (string) ($bill['financial_year'] ?? ccFinancialYearLabel($bill['cycle_year'] ?? 0, $bill['cycle_month'] ?? 0));
        if ($fy === '') {
            continue;
        }
        if (!isset($groups[$fy])) {
            $groups[$fy] = ['fy' => $fy, 'bill_count' => 0, 'bill_amount' => 0.00, 'pending' => 0.00, 'payments' => 0.00, 'earned' => 0, 'cashback' => 0.00];
        }
        $groups[$fy]['bill_count']++;
        $groups[$fy]['bill_amount'] += (float) ($bill['new_charge'] ?? 0);
        $groups[$fy]['pending'] += (float) ($bill['pending_amount'] ?? 0);
    }
    foreach ($context['payments'] as $payment) {
        if (($payment['status'] ?? '') !== 'posted') {
            continue;
        }
        if (!ccReportCardMatches($conn, (int) $payment['card_id'], (int) ($filters['card_id'] ?? 0))) {
            continue;
        }
        if (($filters['bank'] ?? '') !== '' && (string) $payment['bank_name'] !== (string) $filters['bank']) {
            continue;
        }
        if (!ccReportMonthMatches($payment['payment_date'] ?? '', $filters['month'] ?? '')) {
            continue;
        }
        if (!ccReportDateInRange($payment['payment_date'] ?? '', $filters['date_from'] ?? '', $filters['date_to'] ?? '')) {
            continue;
        }
        $fy = ccFinancialYearLabel((int) date('Y', strtotime($payment['payment_date'])), (int) date('n', strtotime($payment['payment_date'])));
        if ($fy === '') {
            continue;
        }
        if (!isset($groups[$fy])) {
            $groups[$fy] = ['fy' => $fy, 'bill_count' => 0, 'bill_amount' => 0.00, 'pending' => 0.00, 'payments' => 0.00, 'earned' => 0, 'cashback' => 0.00];
        }
        $groups[$fy]['payments'] += (float) $payment['amount'];
    }
    foreach ($context['rewards'] as $reward) {
        if (!ccReportCardMatches($conn, (int) $reward['card_id'], (int) ($filters['card_id'] ?? 0))) {
            continue;
        }
        if (($filters['bank'] ?? '') !== '' && (string) $reward['bank_name'] !== (string) $filters['bank']) {
            continue;
        }
        if (!ccReportMonthMatches($reward['entry_date'] ?? '', $filters['month'] ?? '')) {
            continue;
        }
        if (!ccReportDateInRange($reward['entry_date'] ?? '', $filters['date_from'] ?? '', $filters['date_to'] ?? '')) {
            continue;
        }
        $fy = ccFinancialYearLabel((int) date('Y', strtotime($reward['entry_date'])), (int) date('n', strtotime($reward['entry_date'])));
        if ($fy === '') {
            continue;
        }
        if (!isset($groups[$fy])) {
            $groups[$fy] = ['fy' => $fy, 'bill_count' => 0, 'bill_amount' => 0.00, 'pending' => 0.00, 'payments' => 0.00, 'earned' => 0, 'cashback' => 0.00];
        }
        if (($reward['entry_type'] ?? '') === 'earned') {
            $groups[$fy]['earned'] += abs((int) $reward['points']);
        }
        $groups[$fy]['cashback'] += (float) ($reward['cashback_amount'] ?? 0);
    }
    krsort($groups);
    $rows = [];
    $billAmount = 0.00;
    $payments = 0.00;
    $pending = 0.00;
    foreach ($groups as $group) {
        $rows[] = [
            'fy' => $group['fy'],
            'bill_count' => $group['bill_count'],
            'bill_amount' => ccMoney($group['bill_amount']),
            'bill_amount_label' => ccFormatInr($group['bill_amount']),
            'confirmed_payments' => ccMoney($group['payments']),
            'confirmed_payments_label' => ccFormatInr($group['payments']),
            'pending_amount' => ccMoney($group['pending']),
            'pending_amount_label' => ccFormatInr($group['pending']),
            'earned_points' => (int) $group['earned'],
            'earned_points_label' => number_format($group['earned']),
            'cashback_label' => ccFormatInr($group['cashback']),
        ];
        $billAmount += $group['bill_amount'];
        $payments += $group['payments'];
        $pending += $group['pending'];
    }
    return [
        'columns' => [
            ['key' => 'fy', 'label' => 'Financial Year'],
            ['key' => 'bill_count', 'label' => 'Bills'],
            ['key' => 'bill_amount', 'label' => 'New Charges'],
            ['key' => 'confirmed_payments', 'label' => 'Confirmed Payments'],
            ['key' => 'pending_amount', 'label' => 'Outstanding'],
            ['key' => 'earned_points', 'label' => 'Earned Points'],
            ['key' => 'cashback_label', 'label' => 'Cashback'],
        ],
        'rows' => $rows,
        'summary' => [
            ['label' => 'Financial Years', 'value' => (string) count($rows)],
            ['label' => 'New Charges', 'value' => ccFormatInr($billAmount)],
            ['label' => 'Confirmed Payments', 'value' => ccFormatInr($payments)],
            ['label' => 'Outstanding', 'value' => ccFormatInr($pending)],
        ],
        'totals' => [
            'bill_amount' => ccMoney($billAmount),
            'confirmed_payments' => ccMoney($payments),
            'pending_amount' => ccMoney($pending),
        ],
    ];
}

function ccBuildLedgerReport($conn, array $context, array $filters): array
{
    $cardId = (int) ($filters['card_id'] ?? 0);
    if ($cardId <= 0) {
        foreach ($context['billing_cards'] as $billingId => $card) {
            if (($filters['bank'] ?? '') !== '' && (string) $card['bank_name'] !== (string) $filters['bank']) {
                continue;
            }
            $cardId = (int) $billingId;
            break;
        }
    }
    $ledger = ccBuildCardLedger($conn, [
        'card_id' => $cardId,
        'fy' => $filters['fy'] ?? '',
        'date_from' => $filters['date_from'] ?? '',
        'date_to' => $filters['date_to'] ?? '',
    ]);
    $rows = [];
    foreach ($ledger['entries'] as $entry) {
        $statusFilter = (string) ($filters['payment_status'] ?? '');
        if (in_array($statusFilter, ['posted', 'void'], true) && ($entry['source_type'] ?? '') === 'payment') {
            if ((string) ($entry['payment_status'] ?? 'posted') !== $statusFilter) {
                continue;
            }
        }
        if (($filters['month'] ?? '') !== '' && !ccReportMonthMatches($entry['txn_date'] ?? '', $filters['month'])) {
            continue;
        }
        $rows[] = [
            'txn_date' => (string) $entry['txn_date'],
            'txn_date_label' => (string) $entry['txn_date_label'],
            'txn_type' => (string) $entry['txn_type'],
            'particulars' => (string) $entry['particulars'],
            'reference_no' => (string) ($entry['reference_no'] ?? ''),
            'debit' => (float) $entry['debit'],
            'debit_label' => (string) $entry['debit_label'],
            'credit' => (float) $entry['credit'],
            'credit_label' => (string) $entry['credit_label'],
            'running_balance' => (float) $entry['running_balance'],
            'running_balance_label' => (string) $entry['running_balance_label'],
        ];
    }
    $summary = $ledger['summary'];
    $cardLabel = '';
    if (!empty($ledger['card'])) {
        $cardLabel = trim(($ledger['card']['card_name'] ?? '') . ' · ' . ($ledger['card']['last4'] ?? ''));
    }
    return [
        'columns' => [
            ['key' => 'txn_date', 'label' => 'Date'],
            ['key' => 'txn_type', 'label' => 'Transaction Type'],
            ['key' => 'particulars', 'label' => 'Particulars'],
            ['key' => 'reference_no', 'label' => 'Reference'],
            ['key' => 'debit', 'label' => 'Debit'],
            ['key' => 'credit', 'label' => 'Credit'],
            ['key' => 'running_balance', 'label' => 'Balance'],
        ],
        'rows' => $rows,
        'summary' => [
            ['label' => 'Card', 'value' => $cardLabel !== '' ? $cardLabel : '—'],
            ['label' => 'Opening Balance', 'value' => (string) $summary['opening_balance_label']],
            ['label' => 'Total Debits', 'value' => (string) $summary['total_debits_label']],
            ['label' => 'Total Payments', 'value' => (string) $summary['total_payments_label']],
            ['label' => 'Closing Balance', 'value' => (string) $summary['closing_balance_label']],
        ],
        'totals' => [
            'opening_balance' => (float) $summary['opening_balance'],
            'closing_balance' => (float) $summary['closing_balance'],
            'total_payments' => (float) $summary['total_payments'],
        ],
        'card_id' => $cardId,
    ];
}

function ccBuildCreditCardReport($conn, array $filters): array
{
    $context = ccReportContext($conn, $filters);
    $report = $filters['report'];
    switch ($report) {
        case 'bank_wise':
            $built = ccBuildBankWiseReport($conn, $context, $filters);
            break;
        case 'monthly_bills':
            $built = ccBuildMonthlyBillReport($conn, $context, $filters);
            break;
        case 'payments':
            $built = ccBuildPaymentReport($conn, $context, $filters);
            break;
        case 'outstanding':
            $built = ccBuildOutstandingReport($conn, $context, $filters);
            break;
        case 'overdue':
            $built = ccBuildOverdueReport($conn, $context, $filters);
            break;
        case 'utilization':
            $built = ccBuildUtilizationReport($conn, $context, $filters);
            break;
        case 'rewards':
            $built = ccBuildRewardsReport($conn, $context, $filters);
            break;
        case 'financial_year':
            $built = ccBuildFinancialYearReport($conn, $context, $filters);
            break;
        case 'ledger':
            $built = ccBuildLedgerReport($conn, $context, $filters);
            break;
        case 'card_wise':
        default:
            $built = ccBuildCardWiseReport($conn, $context, $filters);
            $report = 'card_wise';
            break;
    }
    $rows = ccReportSearchRows($built['rows'], $filters['q'] ?? '');
    $rows = ccReportSortRows($rows, $filters['sort'] ?? '', $filters['dir'] ?? 'asc', $built['columns']);
    $built['rows'] = $rows;
    $built['report'] = $report;
    $built['title'] = ccReportCatalog()[$report];
    $built['record_count'] = count($rows);
    $built['filters'] = $filters;
    return $built;
}

function ccReportExportHeaders(array $report): array
{
    $headers = [];
    foreach ($report['columns'] as $column) {
        $headers[] = (string) $column['label'];
    }
    return $headers;
}

function ccReportDisplayValue(array $row, array $column): string
{
    $key = (string) ($column['key'] ?? '');
    $labelKey = $key . '_label';
    if (isset($row[$labelKey]) && $row[$labelKey] !== '') {
        return (string) $row[$labelKey];
    }
    if (substr($key, -5) === '_date' && !empty($row[$key . '_label'])) {
        return (string) $row[$key . '_label'];
    }
    if ($key === 'bill_date' && !empty($row['bill_date_label'])) {
        return (string) $row['bill_date_label'];
    }
    if ($key === 'due_date' && !empty($row['due_date_label'])) {
        return (string) $row['due_date_label'];
    }
    if ($key === 'payment_date' && !empty($row['payment_date_label'])) {
        return (string) $row['payment_date_label'];
    }
    if ($key === 'txn_date' && !empty($row['txn_date_label'])) {
        return (string) $row['txn_date_label'];
    }
    return (string) ($row[$key] ?? '');
}

function ccReportExportRows(array $report): array
{
    $rows = [];
    foreach ($report['rows'] as $row) {
        $line = [];
        foreach ($report['columns'] as $column) {
            $line[] = ccReportDisplayValue($row, $column);
        }
        $rows[] = $line;
    }
    return $rows;
}

function ccBuildCreditCardReportPdf(array $report): string
{
    $pageWidth = 842;
    $pageHeight = 595;
    $rowHeight = 16;
    $rowsPerPage = 24;
    $chunks = array_chunk($report['rows'], $rowsPerPage);
    if (!$chunks) {
        $chunks = [[]];
    }
    $objects = [];
    $objects[] = '<< /Type /Catalog /Pages 2 0 R >>';
    $pageIds = [];
    $contentIds = [];
    $nextId = 3;
    foreach ($chunks as $chunk) {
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
    $summaryBits = [];
    foreach ($report['summary'] as $item) {
        $summaryBits[] = $item['label'] . ': ' . $item['value'];
    }
    foreach ($chunks as $index => $chunk) {
        $pageNo = $index + 1;
        $lines = [];
        $lines[] = 'BT /F1 14 Tf 28 545 Td (' . ccPdfEscape($report['title']) . ') Tj ET';
        $lines[] = 'BT /F1 8 Tf 28 528 Td (' . ccPdfEscape(implode('   ', $summaryBits)) . ') Tj ET';
        $header = [];
        foreach ($report['columns'] as $column) {
            $header[] = $column['label'];
        }
        $lines[] = 'BT /F1 8 Tf 28 510 Td (' . ccPdfEscape(implode(' | ', $header)) . ') Tj ET';
        $y = 494;
        if (!$chunk) {
            $lines[] = 'BT /F1 9 Tf 28 ' . $y . ' Td (' . ccPdfEscape('No records match the selected filters.') . ') Tj ET';
        }
        foreach ($chunk as $row) {
            $vals = [];
            foreach ($report['columns'] as $column) {
                $vals[] = substr(ccReportDisplayValue($row, $column), 0, 18);
            }
            $lines[] = 'BT /F1 7 Tf 28 ' . $y . ' Td (' . ccPdfEscape(implode(' | ', $vals)) . ') Tj ET';
            $y -= $rowHeight;
        }
        $lines[] = 'BT /F1 8 Tf 28 24 Td (' . ccPdfEscape('Page ' . $pageNo . ' of ' . count($chunks) . '  Records: ' . $report['record_count']) . ') Tj ET';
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
    $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
    for ($i = 1; $i <= count($objects); $i++) {
        $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
    }
    $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF";
    return $pdf;
}

function ccCreditCardReportPrintHtml(array $report): string
{
    $summary = '';
    foreach ($report['summary'] as $item) {
        $summary .= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') . ': ' . htmlspecialchars($item['value'], ENT_QUOTES, 'UTF-8') . ' · ';
    }
    $head = '';
    foreach ($report['columns'] as $column) {
        $head .= '<th>' . htmlspecialchars($column['label'], ENT_QUOTES, 'UTF-8') . '</th>';
    }
    $body = '';
    if (!$report['rows']) {
        $body = '<tr><td colspan="' . count($report['columns']) . '">No records match the selected filters.</td></tr>';
    }
    foreach ($report['rows'] as $row) {
        $body .= '<tr>';
        foreach ($report['columns'] as $column) {
            $body .= '<td>' . htmlspecialchars(ccReportDisplayValue($row, $column), ENT_QUOTES, 'UTF-8') . '</td>';
        }
        $body .= '</tr>';
    }
    return '<!DOCTYPE html><html><head><meta charset="utf-8"><title>' . htmlspecialchars($report['title'], ENT_QUOTES, 'UTF-8') . '</title>'
        . '<style>body{font-family:Arial,sans-serif;color:#0f172a;padding:24px}h1{margin:0 0 8px;font-size:22px}p{margin:0 0 16px;color:#475569}table{width:100%;border-collapse:collapse}th,td{border:1px solid #e2e8f0;padding:8px;font-size:12px;text-align:left}th{background:#fff1f2}</style>'
        . '</head><body onload="window.print()"><h1>' . htmlspecialchars($report['title'], ENT_QUOTES, 'UTF-8') . '</h1><p>' . rtrim($summary, ' ·') . '</p>'
        . '<table><thead><tr>' . $head . '</tr></thead><tbody>' . $body . '</tbody></table></body></html>';
}
