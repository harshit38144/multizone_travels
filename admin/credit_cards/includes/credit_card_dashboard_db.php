<?php

require_once __DIR__ . '/credit_card_ledger_db.php';

function ccDashboardFiltersFromRequest(array $source): array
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
        'fy' => $fy,
        'date_from' => $from,
        'date_to' => $to,
    ];
}

function ccDashboardDateInRange($date, $from, $to): bool
{
    $date = (string) $date;
    if ($date === '') {
        return false;
    }
    if ($from !== '' && $date < $from) {
        return false;
    }
    if ($to !== '' && $date > $to) {
        return false;
    }
    return true;
}

function ccDashboardIsBillingCard(array $card): bool
{
    if (($card['card_type'] ?? '') !== 'addon') {
        return true;
    }
    return empty($card['parent_card_id']);
}

function ccDashboardMonthKey($date): string
{
    $date = (string) $date;
    return preg_match('/^(\d{4}-\d{2})/', $date, $m) ? $m[1] : '';
}

function ccDashboardMonthLabel($ym): string
{
    if (!preg_match('/^(\d{4})-(\d{2})$/', (string) $ym, $m)) {
        return (string) $ym;
    }
    return ccMonthLabel((int) $m[1], (int) $m[2]);
}

function ccDashboardChartColors(): array
{
    return ['#3b82f6', '#22c55e', '#f59e0b', '#ef4444', '#8b5cf6', '#0ea5e9', '#14b8a6', '#f97316', '#64748b'];
}

function ccDashboardRewardTotal($conn): int
{
    $orgId = ccCurrentOrgId();
    $stmt = $conn->prepare(
        'SELECT entry_type, points FROM credit_card_rewards WHERE org_id = ?'
    );
    if (!$stmt) {
        return 0;
    }
    $stmt->bind_param('i', $orgId);
    $stmt->execute();
    $res = $stmt->get_result();
    $balance = 0;
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $balance += ccRewardPointsDelta($row['entry_type'] ?? 'earned', $row['points'] ?? 0);
        }
    }
    $stmt->close();
    return $balance;
}

function ccDashboardYearOptions($conn): array
{
    $currentFy = ccLedgerCurrentFinancialYear();
    $seen = [$currentFy => true];
    if (preg_match('/^(\d{4})-(\d{2})$/', $currentFy, $fyMatch)) {
        $prevStart = (int) $fyMatch[1] - 1;
        $seen[$prevStart . '-' . substr((string) ($prevStart + 1), -2)] = true;
    }
    $orgId = ccCurrentOrgId();
    $queries = [
        'SELECT DISTINCT cycle_year, cycle_month FROM credit_card_bills WHERE org_id = ?',
        'SELECT DISTINCT YEAR(payment_date) AS cycle_year, MONTH(payment_date) AS cycle_month FROM credit_card_payments WHERE org_id = ?',
    ];
    foreach ($queries as $sql) {
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            continue;
        }
        $stmt->bind_param('i', $orgId);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $fy = ccFinancialYearLabel((int) ($row['cycle_year'] ?? 0), (int) ($row['cycle_month'] ?? 0));
                if ($fy !== '') {
                    $seen[$fy] = true;
                }
            }
        }
        $stmt->close();
    }
    $years = array_keys($seen);
    rsort($years);
    return $years;
}

function ccDashboardLedgerForCard($conn, $billingCardId, $asOf = ''): array
{
    $events = ccFetchLedgerSourceEvents($conn, (int) $billingCardId);
    $running = 0.00;
    $billCharges = [];
    $posted = [];
    foreach ($events as $event) {
        $txnDate = (string) ($event['txn_date'] ?? '');
        if ($asOf !== '' && $txnDate > $asOf) {
            continue;
        }
        if (($event['source_type'] ?? '') === 'bill') {
            $charge = ccLedgerNewChargeAmount($event['statement_amount'] ?? 0, max(0, $running));
            $event['debit'] = $charge['debit'];
            $event['carried_forward'] = $charge['carried_forward'];
            $billCharges[(int) $event['bill_id']] = $charge;
        }
        $running = ccMoney($running + (float) ($event['debit'] ?? 0) - (float) ($event['credit'] ?? 0));
        $event['running_balance'] = $running;
        $posted[] = $event;
    }
    return [
        'closing' => ccMoney($running),
        'bill_charges' => $billCharges,
        'entries' => $posted,
    ];
}

function ccBuildDashboardData($conn, array $filters): array
{
    $from = (string) ($filters['date_from'] ?? '');
    $to = (string) ($filters['date_to'] ?? '');
    $asOf = $to !== '' ? $to : '';
    $today = date('Y-m-d');
    $soonLimit = date('Y-m-d', strtotime($today . ' +7 days'));

    $cards = ccFetchCards($conn);
    $bills = ccFetchHistoryBills($conn);
    $payments = ccFetchPaymentHistory($conn);

    $billingCards = [];
    $cardMap = [];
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

    $totalCards = count($cards);
    $activeCards = 0;
    $totalLimit = 0.00;
    $totalAvailable = 0.00;
    foreach ($cards as $card) {
        if (($card['status'] ?? '') === 'active') {
            $activeCards++;
        }
    }
    foreach ($billingCards as $card) {
        if (($card['status'] ?? '') !== 'active') {
            continue;
        }
        $totalLimit += (float) ($card['credit_limit'] ?? 0);
        $totalAvailable += (float) ($card['available_limit'] ?? 0);
    }
    $totalLimit = ccMoney($totalLimit);
    $totalAvailable = ccMoney($totalAvailable);
    $totalUtilized = ccMoney(max(0, $totalLimit - $totalAvailable));
    $utilizationPct = ccUtilizationPercent($totalLimit, $totalAvailable);

    $periodBills = [];
    $totalBillAmount = 0.00;
    $outstanding = 0.00;
    $upcomingCount = 0;
    $upcomingAmount = 0.00;
    $overdueCount = 0;
    $overdueAmount = 0.00;
    $upcomingItems = [];
    $overdueItems = [];
    $recentStatements = [];

    foreach ($bills as $bill) {
        $billId = (int) $bill['id'];
        $charge = $billCharges[$billId]['debit'] ?? (float) ($bill['statement_amount'] ?? 0);
        $bill['new_charge'] = ccMoney($charge);
        $bill['new_charge_label'] = ccFormatInr($charge);
        if (ccDashboardDateInRange($bill['bill_date'] ?? '', $from, $to)) {
            $periodBills[] = $bill;
            $totalBillAmount += $charge;
            $recentStatements[] = $bill;
        }
        $pending = (float) ($bill['pending_amount'] ?? 0);
        $dueDate = (string) ($bill['due_date'] ?? '');
        if ($pending > 0 && $dueDate !== '' && $dueDate < $today) {
            $overdueCount++;
            $overdueAmount += $pending;
            $overdueItems[] = $bill;
        } elseif ($pending > 0 && $dueDate !== '' && $dueDate >= $today && $dueDate <= $soonLimit) {
            $upcomingCount++;
            $upcomingAmount += $pending;
            $upcomingItems[] = $bill;
        } elseif ($pending > 0 && $dueDate !== '' && $dueDate >= $today) {
            $upcomingItems[] = $bill;
        }
    }

    usort($upcomingItems, static function ($a, $b) {
        return strcmp((string) $a['due_date'], (string) $b['due_date']);
    });
    usort($overdueItems, static function ($a, $b) {
        return strcmp((string) $a['due_date'], (string) $b['due_date']);
    });
    usort($recentStatements, static function ($a, $b) {
        $cmp = strcmp((string) $b['bill_date'], (string) $a['bill_date']);
        return $cmp !== 0 ? $cmp : ((int) $b['id'] <=> (int) $a['id']);
    });

    $confirmedPayments = [];
    $totalConfirmed = 0.00;
    foreach ($payments as $payment) {
        if (($payment['status'] ?? '') !== 'posted') {
            continue;
        }
        if (!ccDashboardDateInRange($payment['payment_date'] ?? '', $from, $to)) {
            continue;
        }
        $confirmedPayments[] = $payment;
        $totalConfirmed += (float) ($payment['amount'] ?? 0);
    }
    $recentPayments = $confirmedPayments;

    foreach ($billingCards as $billingId => $card) {
        $outstanding += (float) ($ledgers[$billingId]['closing'] ?? 0);
    }
    $outstanding = ccMoney(max(0, $outstanding));
    $totalBillAmount = ccMoney($totalBillAmount);
    $totalConfirmed = ccMoney($totalConfirmed);
    $rewardPoints = ccDashboardRewardTotal($conn);

    $monthKeys = [];
    if ($from !== '' && $to !== '') {
        $cursor = strtotime(substr($from, 0, 7) . '-01');
        $end = strtotime(substr($to, 0, 7) . '-01');
        while ($cursor !== false && $end !== false && $cursor <= $end) {
            $monthKeys[] = date('Y-m', $cursor);
            $cursor = strtotime('+1 month', $cursor);
        }
    } else {
        foreach ($periodBills as $bill) {
            $key = ccDashboardMonthKey($bill['bill_date'] ?? '');
            if ($key !== '') {
                $monthKeys[$key] = $key;
            }
        }
        foreach ($confirmedPayments as $payment) {
            $key = ccDashboardMonthKey($payment['payment_date'] ?? '');
            if ($key !== '') {
                $monthKeys[$key] = $key;
            }
        }
        $monthKeys = array_values($monthKeys);
        sort($monthKeys);
        if (count($monthKeys) > 12) {
            $monthKeys = array_slice($monthKeys, -12);
        }
    }
    if (!$monthKeys) {
        $monthKeys = [date('Y-m')];
    }

    $billTrend = array_fill_keys($monthKeys, 0.00);
    $paymentTrend = array_fill_keys($monthKeys, 0.00);
    foreach ($periodBills as $bill) {
        $key = ccDashboardMonthKey($bill['bill_date'] ?? '');
        if (isset($billTrend[$key])) {
            $billTrend[$key] += (float) $bill['new_charge'];
        }
    }
    foreach ($confirmedPayments as $payment) {
        $key = ccDashboardMonthKey($payment['payment_date'] ?? '');
        if (isset($paymentTrend[$key])) {
            $paymentTrend[$key] += (float) $payment['amount'];
        }
    }

    $colors = ccDashboardChartColors();
    $bankOutstanding = [];
    $cardOutstanding = [];
    $cardUtilization = [];
    $limitDistribution = [];
    $colorIndex = 0;
    foreach ($billingCards as $billingId => $card) {
        $amount = ccMoney(max(0, $ledgers[$billingId]['closing'] ?? 0));
        $bankName = (string) ($card['bank_name'] ?? 'Other');
        if (!isset($bankOutstanding[$bankName])) {
            $bankOutstanding[$bankName] = 0.00;
        }
        $bankOutstanding[$bankName] += $amount;
        $cardOutstanding[] = [
            'id' => $billingId,
            'name' => (string) $card['card_name'],
            'bank' => $bankName,
            'last4' => (string) $card['last4'],
            'amount' => $amount,
            'amount_label' => ccFormatInr($amount),
            'color' => $colors[$colorIndex % count($colors)],
            'limit' => (float) $card['credit_limit'],
            'available' => (float) $card['available_limit'],
            'utilized' => ccMoney(max(0, (float) $card['credit_limit'] - (float) $card['available_limit'])),
            'utilization' => ccUtilizationPercent($card['credit_limit'], $card['available_limit']),
        ];
        $cardUtilization[] = [
            'name' => (string) $card['card_name'],
            'value' => ccUtilizationPercent($card['credit_limit'], $card['available_limit']),
        ];
        $limitDistribution[] = [
            'name' => (string) $card['card_name'],
            'value' => (float) $card['credit_limit'],
            'color' => $colors[$colorIndex % count($colors)],
        ];
        $colorIndex++;
    }

    $bankChart = [];
    $colorIndex = 0;
    foreach ($bankOutstanding as $bankName => $amount) {
        if (ccMoney($amount) <= 0) {
            continue;
        }
        $bankChart[] = [
            'name' => $bankName,
            'amount' => ccMoney($amount),
            'amount_label' => ccFormatInr($amount),
            'color' => $colors[$colorIndex % count($colors)],
        ];
        $colorIndex++;
    }

    $query = [];
    if (($filters['fy'] ?? '') !== '') {
        $query['fy'] = $filters['fy'];
    }
    if ($from !== '') {
        $query['date_from'] = ccFormatDateDmy($from);
    }
    if ($to !== '') {
        $query['date_to'] = ccFormatDateDmy($to);
    }
    $queryString = $query ? ('?' . http_build_query($query)) : '';

    return [
        'filters' => $filters,
        'years' => ccDashboardYearOptions($conn),
        'kpis' => [
            ['key' => 'total_cards', 'label' => 'Total Credit Cards', 'value' => (string) $totalCards, 'sub' => '', 'icon' => 'fa-credit-card', 'tone' => 'blue', 'href' => 'credit_cards/cards.php'],
            ['key' => 'active_cards', 'label' => 'Active Credit Cards', 'value' => (string) $activeCards, 'sub' => '', 'icon' => 'fa-check-circle', 'tone' => 'green', 'href' => 'credit_cards/cards.php?status=active'],
            ['key' => 'total_limit', 'label' => 'Total Credit Limit', 'value' => ccFormatInr($totalLimit), 'sub' => '', 'icon' => 'fa-wallet', 'tone' => 'purple', 'href' => 'credit_cards/cards.php'],
            ['key' => 'available_limit', 'label' => 'Total Available Limit', 'value' => ccFormatInr($totalAvailable), 'sub' => '', 'icon' => 'fa-star', 'tone' => 'sky', 'href' => 'credit_cards/cards.php'],
            ['key' => 'utilized_limit', 'label' => 'Total Utilized Limit', 'value' => ccFormatInr($totalUtilized), 'sub' => number_format($utilizationPct, 1) . '% utilized', 'icon' => 'fa-chart-pie', 'tone' => 'orange', 'href' => 'credit_cards/cards.php'],
            ['key' => 'monthly_bills', 'label' => 'Total Monthly Bills', 'value' => (string) count($periodBills), 'sub' => '', 'icon' => 'fa-file-invoice', 'tone' => 'blue', 'href' => 'credit_cards/bill_history.php' . $queryString],
            ['key' => 'bill_amount', 'label' => 'Total Bill Amount', 'value' => ccFormatInr($totalBillAmount), 'sub' => '', 'icon' => 'fa-file-invoice-dollar', 'tone' => 'red', 'href' => 'credit_cards/bill_history.php' . $queryString],
            ['key' => 'confirmed_payments', 'label' => 'Total Confirmed Payments', 'value' => ccFormatInr($totalConfirmed), 'sub' => '', 'icon' => 'fa-rupee-sign', 'tone' => 'green', 'href' => 'credit_cards/payment_history.php' . ($queryString !== '' ? $queryString . '&status=posted' : '?status=posted')],
            ['key' => 'outstanding', 'label' => 'Outstanding Amount', 'value' => ccFormatInr($outstanding), 'sub' => '', 'icon' => 'fa-balance-scale', 'tone' => 'orange', 'href' => 'credit_cards/card_ledger.php'],
            ['key' => 'upcoming_dues', 'label' => 'Upcoming Dues', 'value' => ccFormatInr($upcomingAmount), 'sub' => $upcomingCount . ' due within 7 days', 'icon' => 'fa-calendar-check', 'tone' => 'green', 'href' => 'credit_cards/bill_history.php?status=unpaid'],
            ['key' => 'overdue_bills', 'label' => 'Overdue Bills', 'value' => (string) $overdueCount, 'sub' => ccFormatInr($overdueAmount), 'icon' => 'fa-exclamation-triangle', 'tone' => 'rose', 'href' => 'credit_cards/bill_history.php?status=overdue'],
            ['key' => 'reward_points', 'label' => 'Reward Points', 'value' => number_format($rewardPoints), 'sub' => '', 'icon' => 'fa-gift', 'tone' => 'teal', 'href' => 'credit_cards/rewards.php'],
        ],
        'totals' => [
            'cards' => $totalCards,
            'active_cards' => $activeCards,
            'limit' => $totalLimit,
            'available' => $totalAvailable,
            'utilized' => $totalUtilized,
            'utilization_pct' => $utilizationPct,
            'bills' => count($periodBills),
            'bill_amount' => $totalBillAmount,
            'confirmed_payments' => $totalConfirmed,
            'outstanding' => $outstanding,
            'upcoming_amount' => ccMoney($upcomingAmount),
            'upcoming_count' => $upcomingCount,
            'overdue_count' => $overdueCount,
            'overdue_amount' => ccMoney($overdueAmount),
            'reward_points' => $rewardPoints,
        ],
        'charts' => [
            'months' => array_map('ccDashboardMonthLabel', $monthKeys),
            'month_keys' => $monthKeys,
            'bill_trend' => array_map('ccMoney', array_values($billTrend)),
            'payment_trend' => array_map('ccMoney', array_values($paymentTrend)),
            'bank_outstanding' => $bankChart,
            'card_utilization' => $cardUtilization,
            'limit_distribution' => $limitDistribution,
        ],
        'widgets' => [
            'upcoming' => array_slice($upcomingItems, 0, 6),
            'overdue' => array_slice($overdueItems, 0, 6),
            'recent_payments' => array_slice($recentPayments, 0, 6),
            'recent_statements' => array_slice($recentStatements, 0, 6),
            'card_outstanding' => $cardOutstanding,
        ],
        'has_chart_data' => (count($periodBills) + count($confirmedPayments) + (int) ($outstanding > 0) + (int) ($totalLimit > 0)) > 0,
    ];
}
