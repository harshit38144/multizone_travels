<?php

require_once __DIR__ . '/credit_card_bill_history_db.php';

function ccCalendarIsBillingCard(array $card): bool
{
    if (($card['card_type'] ?? '') !== 'addon') {
        return true;
    }
    return empty($card['parent_card_id']);
}

function ccCalendarParseMonth($value): string
{
    $raw = trim((string) $value);
    if (preg_match('/^(\d{4})-(\d{2})$/', $raw, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 12) {
        return $m[1] . '-' . $m[2];
    }
    return date('Y-m');
}

function ccCalendarShiftMonth($month, $delta): string
{
    $month = ccCalendarParseMonth($month);
    $ts = strtotime($month . '-01 ' . ((int) $delta >= 0 ? '+' : '') . (int) $delta . ' month');
    return $ts ? date('Y-m', $ts) : date('Y-m');
}

function ccCalendarFiltersFromRequest(array $source): array
{
    return [
        'month' => ccCalendarParseMonth($source['month'] ?? ''),
        'card_id' => (int) ($source['card_id'] ?? 0),
        'bank' => trim((string) ($source['bank'] ?? '')),
    ];
}

function ccCalendarQuery(array $filters, array $extra = []): string
{
    $query = array_merge([
        'month' => $filters['month'] ?? date('Y-m'),
        'card_id' => (int) ($filters['card_id'] ?? 0) ?: '',
        'bank' => (string) ($filters['bank'] ?? ''),
    ], $extra);
    $query = array_filter($query, static function ($value) {
        return $value !== '' && $value !== null;
    });
    if (!empty($_GET['mz_embed']) && (string) $_GET['mz_embed'] === '1') {
        $query['mz_embed'] = '1';
    }
    return $query ? ('?' . http_build_query($query)) : '';
}

function ccCalendarGridBounds($month): array
{
    $month = ccCalendarParseMonth($month);
    $first = strtotime($month . '-01');
    $startDow = (int) date('N', $first);
    $gridStart = strtotime('-' . ($startDow - 1) . ' days', $first);
    $gridEnd = strtotime('+41 days', $gridStart);
    return [
        'month' => $month,
        'label' => date('F Y', $first),
        'grid_start' => date('Y-m-d', $gridStart),
        'grid_end' => date('Y-m-d', $gridEnd),
        'prev' => ccCalendarShiftMonth($month, -1),
        'next' => ccCalendarShiftMonth($month, 1),
    ];
}

function ccCalendarDateInRange($date, $from, $to): bool
{
    $date = (string) $date;
    return $date !== '' && $date >= $from && $date <= $to;
}

function ccCalendarExpectedCycleDates($year, $month, $statementDay, $dueDay): array
{
    $year = (int) $year;
    $month = (int) $month;
    $statementDate = '';
    $dueDate = '';
    if ($statementDay !== null && $statementDay !== '') {
        $statementDate = sprintf('%04d-%02d-%02d', $year, $month, ccClampDay($year, $month, (int) $statementDay));
    }
    if ($dueDay !== null && $dueDay !== '') {
        $dueYear = $year;
        $dueMonth = $month;
        $anchorDay = $statementDay !== null && $statementDay !== '' ? (int) $statementDay : 1;
        if ((int) $dueDay <= $anchorDay && $statementDay !== null && $statementDay !== '') {
            $dueMonth++;
            if ($dueMonth > 12) {
                $dueMonth = 1;
                $dueYear++;
            }
        }
        $dueDate = sprintf('%04d-%02d-%02d', $dueYear, $dueMonth, ccClampDay($dueYear, $dueMonth, (int) $dueDay));
    }
    return [
        'statement_date' => $statementDate,
        'due_date' => $dueDate,
    ];
}

function ccCalendarDueMeta(array $bill, $today): array
{
    $pending = (float) ($bill['pending_amount'] ?? 0);
    $paid = (float) ($bill['paid_amount'] ?? 0);
    $dueDate = (string) ($bill['due_date'] ?? '');
    if ($pending <= 0) {
        return ['kind' => 'paid', 'color' => 'green', 'label' => 'Fully Settled', 'tone' => 'paid'];
    }
    if ($dueDate !== '' && $dueDate < $today) {
        return ['kind' => 'overdue', 'color' => 'red', 'label' => 'Overdue', 'tone' => 'overdue'];
    }
    if ($dueDate === $today) {
        return ['kind' => 'due_today', 'color' => 'purple', 'label' => 'Due Today', 'tone' => 'today'];
    }
    if ($paid > 0) {
        return ['kind' => 'partial', 'color' => 'yellow', 'label' => 'Partially Paid', 'tone' => 'partial'];
    }
    return ['kind' => 'upcoming', 'color' => 'orange', 'label' => 'Upcoming Due', 'tone' => 'upcoming'];
}

function ccCalendarCardMatches(array $card, array $filters, $billingCardId = 0): bool
{
    $cardId = (int) ($filters['card_id'] ?? 0);
    $bank = trim((string) ($filters['bank'] ?? ''));
    if ($bank !== '' && (string) ($card['bank_name'] ?? '') !== $bank) {
        return false;
    }
    if ($cardId <= 0) {
        return true;
    }
    $id = (int) ($card['id'] ?? 0);
    return $id === $cardId || (int) $billingCardId === $cardId || (int) ($card['parent_card_id'] ?? 0) === $cardId;
}

function ccCalendarBillMatches(array $bill, array $filters, array $cardMap): bool
{
    $cardId = (int) ($filters['card_id'] ?? 0);
    $bank = trim((string) ($filters['bank'] ?? ''));
    if ($bank !== '' && (string) ($bill['bank_name'] ?? '') !== $bank) {
        return false;
    }
    if ($cardId <= 0) {
        return true;
    }
    if ((int) ($bill['card_id'] ?? 0) === $cardId) {
        return true;
    }
    $card = $cardMap[(int) ($bill['card_id'] ?? 0)] ?? null;
    if ($card && (int) ($card['parent_card_id'] ?? 0) === $cardId) {
        return true;
    }
    $selected = $cardMap[$cardId] ?? null;
    if ($selected && !empty($selected['parent_card_id']) && (int) $bill['card_id'] === (int) $selected['parent_card_id']) {
        return true;
    }
    return false;
}

function ccCalendarEventPayload(array $base): array
{
    $billId = (int) ($base['bill_id'] ?? 0);
    $pending = (float) ($base['outstanding_amount'] ?? 0);
    return array_merge($base, [
        'statement_date_label' => ccFormatDateDmy($base['statement_date'] ?? ''),
        'due_date_label' => ccFormatDateDmy($base['due_date'] ?? ''),
        'statement_amount_label' => isset($base['statement_amount']) && $base['statement_amount'] !== null
            ? ccFormatInr($base['statement_amount'])
            : '—',
        'minimum_due_label' => isset($base['minimum_due']) && $base['minimum_due'] !== null
            ? ccFormatInr($base['minimum_due'])
            : '—',
        'paid_amount_label' => isset($base['paid_amount']) && $base['paid_amount'] !== null
            ? ccFormatInr($base['paid_amount'])
            : '—',
        'outstanding_amount_label' => isset($base['outstanding_amount']) && $base['outstanding_amount'] !== null
            ? ccFormatInr($base['outstanding_amount'])
            : '—',
        'can_view_bill' => $billId > 0,
        'can_record_payment' => $billId > 0 && $pending > 0,
        'view_bill_url' => $billId > 0
            ? ('credit_cards/bill_history.php?id=' . $billId . '&card_id=' . (int) ($base['card_id'] ?? 0))
            : '',
        'record_payment_url' => ($billId > 0 && $pending > 0)
            ? ('credit_cards/payment_entry.php?bill_id=' . $billId . '&card_id=' . (int) ($base['card_id'] ?? 0))
            : '',
    ]);
}

function ccBuildDueCalendar($conn, array $filters): array
{
    $bounds = ccCalendarGridBounds($filters['month'] ?? '');
    $today = date('Y-m-d');
    $cards = ccFetchCards($conn);
    $bills = ccFetchHistoryBills($conn);
    $cardMap = [];
    $billingCards = [];
    foreach ($cards as $card) {
        $cardMap[(int) $card['id']] = $card;
        if (ccCalendarIsBillingCard($card)) {
            $billingCards[(int) $card['id']] = $card;
        }
    }

    $billingByCard = [];
    foreach ($cards as $card) {
        $billing = ccResolveBillingCard($conn, (int) $card['id']);
        $billingByCard[(int) $card['id']] = $billing ? (int) $billing['id'] : (int) $card['id'];
    }

    $confirmedCycles = [];
    $events = [];
    $seen = [];

    foreach ($bills as $bill) {
        if (!ccCalendarBillMatches($bill, $filters, $cardMap)) {
            continue;
        }
        $billingId = $billingByCard[(int) $bill['card_id']] ?? (int) $bill['card_id'];
        $cycleKey = $billingId . ':' . (string) ($bill['bill_month'] ?? '');
        $confirmedCycles[$cycleKey] = true;

        $statementDate = (string) ($bill['bill_date'] ?? '');
        $dueDate = (string) ($bill['due_date'] ?? '');
        $common = [
            'bill_id' => (int) $bill['id'],
            'card_id' => (int) $bill['card_id'],
            'billing_card_id' => $billingId,
            'card_name' => (string) $bill['card_name'],
            'bank_name' => (string) $bill['bank_name'],
            'last4' => (string) $bill['last4'],
            'bill_month' => (string) $bill['bill_month'],
            'bill_month_label' => (string) $bill['bill_month_label'],
            'statement_date' => $statementDate,
            'due_date' => $dueDate,
            'statement_amount' => (float) $bill['statement_amount'],
            'minimum_due' => (float) $bill['minimum_due'],
            'paid_amount' => (float) $bill['paid_amount'],
            'outstanding_amount' => (float) $bill['pending_amount'],
            'payment_status' => (string) $bill['status_label'],
            'is_expected' => false,
            'source' => 'bill',
        ];

        if (ccCalendarDateInRange($statementDate, $bounds['grid_start'], $bounds['grid_end'])) {
            $key = 'statement:' . (int) $bill['id'];
            if (!isset($seen[$key])) {
                $seen[$key] = true;
                $events[] = ccCalendarEventPayload(array_merge($common, [
                    'key' => $key,
                    'date' => $statementDate,
                    'kind' => 'statement',
                    'color' => 'blue',
                    'tone' => 'statement',
                    'label' => 'Statement Generated',
                    'title' => $bill['card_name'] . ' · Statement',
                ]));
            }
        }

        if (ccCalendarDateInRange($dueDate, $bounds['grid_start'], $bounds['grid_end'])) {
            $dueMeta = ccCalendarDueMeta($bill, $today);
            $key = 'due:' . (int) $bill['id'];
            if (!isset($seen[$key])) {
                $seen[$key] = true;
                $events[] = ccCalendarEventPayload(array_merge($common, [
                    'key' => $key,
                    'date' => $dueDate,
                    'kind' => $dueMeta['kind'],
                    'color' => $dueMeta['color'],
                    'tone' => $dueMeta['tone'],
                    'label' => $dueMeta['label'],
                    'title' => $bill['card_name'] . ' · ' . $dueMeta['label'],
                ]));
            }
        }
    }

    $cycleMonths = [];
    $cursor = strtotime(substr($bounds['grid_start'], 0, 7) . '-01');
    $endMonth = strtotime(substr($bounds['grid_end'], 0, 7) . '-01');
    $cursor = strtotime('-1 month', $cursor);
    while ($cursor !== false && $endMonth !== false && $cursor <= $endMonth) {
        $cycleMonths[] = [
            'year' => (int) date('Y', $cursor),
            'month' => (int) date('n', $cursor),
            'value' => date('Y-m', $cursor),
        ];
        $cursor = strtotime('+1 month', $cursor);
    }

    foreach ($billingCards as $billingId => $card) {
        if (($card['status'] ?? '') !== 'active') {
            continue;
        }
        if (!ccCalendarCardMatches($card, $filters, $billingId)) {
            continue;
        }
        $statementDay = $card['statement_day'] ?? null;
        $dueDay = $card['due_day'] ?? null;
        if (($statementDay === null || $statementDay === '') && ($dueDay === null || $dueDay === '')) {
            continue;
        }
        foreach ($cycleMonths as $cycle) {
            $cycleKey = $billingId . ':' . $cycle['value'];
            if (!empty($confirmedCycles[$cycleKey])) {
                continue;
            }
            $dates = ccCalendarExpectedCycleDates($cycle['year'], $cycle['month'], $statementDay, $dueDay);
            $common = [
                'bill_id' => 0,
                'card_id' => $billingId,
                'billing_card_id' => $billingId,
                'card_name' => (string) $card['card_name'],
                'bank_name' => (string) $card['bank_name'],
                'last4' => (string) $card['last4'],
                'bill_month' => $cycle['value'],
                'bill_month_label' => ccMonthLabel($cycle['year'], $cycle['month']),
                'statement_date' => $dates['statement_date'],
                'due_date' => $dates['due_date'],
                'statement_amount' => null,
                'minimum_due' => null,
                'paid_amount' => null,
                'outstanding_amount' => null,
                'payment_status' => 'Expected — statement not recorded',
                'is_expected' => true,
                'source' => 'expected',
            ];
            if ($dates['statement_date'] !== '' && ccCalendarDateInRange($dates['statement_date'], $bounds['grid_start'], $bounds['grid_end'])) {
                $key = 'expected-statement:' . $billingId . ':' . $cycle['value'];
                if (!isset($seen[$key])) {
                    $seen[$key] = true;
                    $events[] = ccCalendarEventPayload(array_merge($common, [
                        'key' => $key,
                        'date' => $dates['statement_date'],
                        'kind' => 'expected_statement',
                        'color' => 'blue',
                        'tone' => 'expected',
                        'label' => 'Expected Statement',
                        'title' => $card['card_name'] . ' · Expected statement',
                    ]));
                }
            }
            if ($dates['due_date'] !== '' && ccCalendarDateInRange($dates['due_date'], $bounds['grid_start'], $bounds['grid_end'])) {
                $dueToday = $dates['due_date'] === $today;
                $key = 'expected-due:' . $billingId . ':' . $cycle['value'];
                if (!isset($seen[$key])) {
                    $seen[$key] = true;
                    $events[] = ccCalendarEventPayload(array_merge($common, [
                        'key' => $key,
                        'date' => $dates['due_date'],
                        'kind' => $dueToday ? 'expected_due_today' : 'expected_due',
                        'color' => $dueToday ? 'purple' : 'orange',
                        'tone' => 'expected',
                        'label' => $dueToday ? 'Expected Due Today' : 'Expected Due',
                        'title' => $card['card_name'] . ' · Expected due',
                    ]));
                }
            }
        }
    }

    usort($events, static function ($a, $b) {
        $cmp = strcmp((string) $a['date'], (string) $b['date']);
        if ($cmp !== 0) {
            return $cmp;
        }
        return strcmp((string) $a['key'], (string) $b['key']);
    });

    $byDate = [];
    foreach ($events as $event) {
        $byDate[$event['date']][] = $event;
    }

    $days = [];
    $start = strtotime($bounds['grid_start']);
    for ($i = 0; $i < 42; $i++) {
        $date = date('Y-m-d', strtotime('+' . $i . ' days', $start));
        $days[] = [
            'date' => $date,
            'day' => (int) date('j', strtotime($date)),
            'in_month' => strpos($date, $bounds['month']) === 0,
            'is_today' => $date === $today,
            'events' => $byDate[$date] ?? [],
        ];
    }

    $monthEvents = array_values(array_filter($events, static function ($event) use ($bounds) {
        return strpos((string) $event['date'], $bounds['month']) === 0;
    }));

    return [
        'filters' => $filters,
        'bounds' => $bounds,
        'today' => $today,
        'days' => $days,
        'events' => $events,
        'month_events' => $monthEvents,
        'cards' => ccHistoryCardOptions($conn),
        'banks' => ccFetchBanks($conn),
    ];
}
