<?php

/**
 * Organization dashboard metrics from live CRM tables.
 */

function dashTableExists(mysqli $conn, $table)
{
    $table = $conn->real_escape_string($table);
    $res = $conn->query("SHOW TABLES LIKE '$table'");
    return $res && $res->num_rows > 0;
}

function dashPeriodRange($period)
{
    $period = (string) $period;
    $today = new DateTime('today');

    if ($period === 'last_month') {
        $start = (clone $today)->modify('first day of last month')->setTime(0, 0, 0);
        $end = (clone $today)->modify('last day of last month')->setTime(23, 59, 59);
        return [$start, $end];
    }

    if ($period === 'all_time') {
        return [null, null];
    }

    // Default: this month
    $start = (clone $today)->modify('first day of this month')->setTime(0, 0, 0);
    $end = (clone $today)->modify('last day of this month')->setTime(23, 59, 59);
    return [$start, $end];
}

function dashPeriodLabel($period, ?DateTime $start = null, ?DateTime $end = null)
{
    if ($period === 'all_time') {
        return 'All time';
    }
    if ($start && $end) {
        return $start->format('d M Y') . ' - ' . $end->format('d M Y');
    }
    return 'Selected period';
}

function dashDateWhere($column, ?DateTime $start = null, ?DateTime $end = null)
{
    if (!$start || !$end) {
        return ['', []];
    }
    return [
        " AND `$column` >= ? AND `$column` <= ? ",
        [$start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s')],
    ];
}

function dashServiceLabels()
{
    return [
        'tour_package' => 'Tour Package',
        'flight' => 'Flight',
        'hotel' => 'Hotel',
        'vehicle' => 'Vehicle',
        'sightseeing' => 'Sightseeing',
        'cruise' => 'Cruise',
        'visa' => 'Visa',
        'passport' => 'Passport',
        'forex' => 'Forex',
    ];
}

function dashLoadDestinationLookup(mysqli $conn)
{
    $lookup = [];
    if (!dashTableExists($conn, 'destinations')) {
        return $lookup;
    }
    $res = $conn->query('SELECT id, name FROM destinations WHERE is_active = 1');
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $lookup[(int) $row['id']] = (string) ($row['name'] ?? '');
        }
    }
    return $lookup;
}

function dashLeadDestinationName(array $payload, array $destLookup)
{
    $destIds = $payload['tp_destination'] ?? [];
    if (!is_array($destIds)) {
        $destIds = $destIds !== '' ? [$destIds] : [];
    }
    foreach ($destIds as $destId) {
        $label = trim((string) $destId);
        if ($label === '') {
            continue;
        }
        if (ctype_digit($label)) {
            $id = (int) $label;
            if ($id > 0 && isset($destLookup[$id]) && $destLookup[$id] !== '') {
                return $destLookup[$id];
            }
            continue;
        }
        return $label;
    }
    if (!empty($payload['tp_arrival'])) {
        return trim((string) $payload['tp_arrival']);
    }
    return 'Not available';
}

function dashFormatInr($amount)
{
    return 'INR ' . number_format((float) $amount, 0, '.', ',');
}

function dashBuildQuotationIndex(mysqli $conn)
{
    $byPhone = [];
    $byEmail = [];
    $confirmedPhones = [];
    $confirmedEmails = [];

    if (!dashTableExists($conn, 'crm_quotations')) {
        return compact('byPhone', 'byEmail', 'confirmedPhones', 'confirmedEmails');
    }

    require_once __DIR__ . '/../crm/includes/quotation_db.php';
    crmEnsureQuotationTables($conn);

    $res = $conn->query('SELECT mobile_no, email, tour_confirmed FROM crm_quotations');
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $phone = preg_replace('/\D+/', '', (string) ($row['mobile_no'] ?? ''));
            $email = strtolower(trim((string) ($row['email'] ?? '')));
            $confirmed = (int) ($row['tour_confirmed'] ?? 0) === 1;

            if ($phone !== '') {
                $byPhone[$phone] = true;
                if ($confirmed) {
                    $confirmedPhones[$phone] = true;
                }
            }
            if ($email !== '') {
                $byEmail[$email] = true;
                if ($confirmed) {
                    $confirmedEmails[$email] = true;
                }
            }
        }
    }

    return compact('byPhone', 'byEmail', 'confirmedPhones', 'confirmedEmails');
}

function dashLeadHasQuotation(array $lead, array $qIndex)
{
    $phone = preg_replace('/\D+/', '', (string) ($lead['customer_phone'] ?? ''));
    $email = strtolower(trim((string) ($lead['customer_email'] ?? '')));

    if ($phone !== '' && !empty($qIndex['byPhone'][$phone])) {
        return true;
    }
    if ($email !== '' && !empty($qIndex['byEmail'][$email])) {
        return true;
    }
    return false;
}

function dashLeadIsConfirmed(array $lead, array $qIndex)
{
    $phone = preg_replace('/\D+/', '', (string) ($lead['customer_phone'] ?? ''));
    $email = strtolower(trim((string) ($lead['customer_email'] ?? '')));

    if ($phone !== '' && !empty($qIndex['confirmedPhones'][$phone])) {
        return true;
    }
    if ($email !== '' && !empty($qIndex['confirmedEmails'][$email])) {
        return true;
    }
    return false;
}

function dashCollectOrganizationStats(mysqli $conn, $period = 'this_month')
{
    [$start, $end] = dashPeriodRange($period);
    $periodLabel = dashPeriodLabel($period, $start, $end);
    $destLookup = dashLoadDestinationLookup($conn);
    $qIndex = dashBuildQuotationIndex($conn);
    $serviceLabels = dashServiceLabels();

    $stats = [
        'period' => $period,
        'period_label' => $periodLabel,
        'total_queries' => 0,
        'confirmed_count' => 0,
        'confirmed_value' => 0.0,
        'confirmed_travel' => 0,
        'collection_revenue' => 0.0,
        'supplier_payable' => 0.0,
        'pipeline' => [],
        'service_mix' => [],
        'pending_supplier_payments' => [],
        'monthly_trend' => [],
        'ongoing_tours' => [],
        'invoice_status' => ['paid' => 0, 'unpaid' => 0, 'partial' => 0, 'total' => 0],
        'top_destinations' => [],
        'lead_sources' => [],
        'team_performance' => [],
        'pending_intake' => 0,
        'tables' => [
            'leads' => dashTableExists($conn, 'crm_leads'),
            'quotations' => dashTableExists($conn, 'crm_quotations'),
            'payment_links' => dashTableExists($conn, 'payment_links'),
            'intake' => dashTableExists($conn, 'crm_lead_intake_submissions'),
        ],
    ];

    // --- Leads in period ---
    $leadsInPeriod = [];
    if ($stats['tables']['leads']) {
        [$dateSql, $dateParams] = dashDateWhere('created_at', $start, $end);
        $sql = 'SELECT * FROM crm_leads WHERE 1=1' . $dateSql . ' ORDER BY created_at DESC';
        if ($dateParams) {
            $stmt = $conn->prepare($sql);
            if ($stmt) {
                $stmt->bind_param('ss', ...$dateParams);
                $stmt->execute();
                $res = $stmt->get_result();
                while ($row = $res->fetch_assoc()) {
                    $leadsInPeriod[] = $row;
                }
                $stmt->close();
            }
        } else {
            $res = $conn->query($sql);
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    $leadsInPeriod[] = $row;
                }
            }
        }
    }

    $stats['total_queries'] = count($leadsInPeriod);

    $pipeline = [
        'New' => 0,
        'Proposal Sent' => 0,
        'Confirmed' => 0,
        'Pending Intake' => 0,
        'Unassigned' => 0,
    ];
    $serviceCounts = [];
    $destCounts = [];
    $destConfirmed = [];
    $sourceCounts = [];
    $sourceConfirmed = [];
    $teamCounts = [];
    $teamConfirmed = [];

    foreach ($leadsInPeriod as $lead) {
        $payload = [];
        if (!empty($lead['payload_json'])) {
            $decoded = json_decode((string) $lead['payload_json'], true);
            if (is_array($decoded)) {
                $payload = $decoded;
            }
        }

        $hasQuote = dashLeadHasQuotation($lead, $qIndex);
        $isConfirmed = dashLeadIsConfirmed($lead, $qIndex);

        if ($isConfirmed) {
            $pipeline['Confirmed']++;
        } elseif ($hasQuote) {
            $pipeline['Proposal Sent']++;
        } else {
            $pipeline['New']++;
        }

        if (trim((string) ($lead['assign_to'] ?? '')) === '') {
            $pipeline['Unassigned']++;
        }

        $services = [];
        if (!empty($lead['services'])) {
            $decodedServices = json_decode((string) $lead['services'], true);
            if (is_array($decodedServices)) {
                $services = $decodedServices;
            }
        }
        if (!$services) {
            $services = ['tour_package'];
        }
        foreach ($services as $svc) {
            $svc = trim((string) $svc);
            if ($svc === '') {
                continue;
            }
            $label = $serviceLabels[$svc] ?? ucwords(str_replace('_', ' ', $svc));
            if (!isset($serviceCounts[$label])) {
                $serviceCounts[$label] = 0;
            }
            $serviceCounts[$label]++;
        }

        $destName = dashLeadDestinationName($payload, $destLookup);
        if (!isset($destCounts[$destName])) {
            $destCounts[$destName] = 0;
            $destConfirmed[$destName] = 0;
        }
        $destCounts[$destName]++;
        if ($isConfirmed) {
            $destConfirmed[$destName]++;
        }

        $source = trim((string) ($lead['lead_source'] ?? ''));
        if ($source === '') {
            $source = 'Not specified';
        }
        if (!isset($sourceCounts[$source])) {
            $sourceCounts[$source] = 0;
            $sourceConfirmed[$source] = 0;
        }
        $sourceCounts[$source]++;
        if ($isConfirmed) {
            $sourceConfirmed[$source]++;
        }

        $member = trim((string) ($lead['assign_to'] ?? ''));
        if ($member === '') {
            $member = 'No Owner';
        }
        if (!isset($teamCounts[$member])) {
            $teamCounts[$member] = 0;
            $teamConfirmed[$member] = 0;
        }
        $teamCounts[$member]++;
        if ($isConfirmed) {
            $teamConfirmed[$member]++;
        }
    }

    if ($stats['tables']['intake']) {
        $res = $conn->query("SELECT COUNT(*) AS c FROM crm_lead_intake_submissions WHERE status = 'pending'");
        if ($res) {
            $stats['pending_intake'] = (int) ($res->fetch_assoc()['c'] ?? 0);
            $pipeline['Pending Intake'] = $stats['pending_intake'];
        }
    }

    arsort($pipeline);
    $stats['pipeline'] = $pipeline;

    arsort($serviceCounts);
    $stats['service_mix'] = $serviceCounts;

    // --- Quotations ---
    if ($stats['tables']['quotations']) {
        require_once __DIR__ . '/../crm/includes/quotation_db.php';
        crmEnsureQuotationTables($conn);

        [$qDateSql, $qDateParams] = dashDateWhere('created_at', $start, $end);

        $sqlConfirmed = 'SELECT COUNT(*) AS c FROM crm_quotations WHERE tour_confirmed = 1' . $qDateSql;
        if ($qDateParams) {
            $stmt = $conn->prepare($sqlConfirmed);
            if ($stmt) {
                $stmt->bind_param('ss', ...$qDateParams);
                $stmt->execute();
                $res = $stmt->get_result();
                $stats['confirmed_count'] = (int) ($res->fetch_assoc()['c'] ?? 0);
                $stmt->close();
            }
        } else {
            $res = $conn->query($sqlConfirmed);
            if ($res) {
                $stats['confirmed_count'] = (int) ($res->fetch_assoc()['c'] ?? 0);
            }
        }

        $sqlValue = 'SELECT COALESCE(SUM(quotation_total), 0) AS total FROM crm_quotations WHERE tour_confirmed = 1' . $qDateSql;
        if ($qDateParams) {
            $stmt = $conn->prepare($sqlValue);
            if ($stmt) {
                $stmt->bind_param('ss', ...$qDateParams);
                $stmt->execute();
                $res = $stmt->get_result();
                $stats['confirmed_value'] = (float) ($res->fetch_assoc()['total'] ?? 0);
                $stmt->close();
            }
        } else {
            $res = $conn->query($sqlValue);
            if ($res) {
                $stats['confirmed_value'] = (float) ($res->fetch_assoc()['total'] ?? 0);
            }
        }

        $today = date('Y-m-d');
        $sqlTravel = "SELECT COUNT(*) AS c FROM crm_quotations WHERE tour_confirmed = 1 AND tentative_date IS NOT NULL AND tentative_date >= '$today'" . $qDateSql;
        if ($qDateParams) {
            $stmt = $conn->prepare(str_replace("tentative_date >= '$today'", 'tentative_date >= ?', $sqlTravel));
            // Simpler direct query
            $stmt = $conn->prepare(
                'SELECT COUNT(*) AS c FROM crm_quotations WHERE tour_confirmed = 1 AND tentative_date IS NOT NULL AND tentative_date >= ?' . $qDateSql
            );
            if ($stmt) {
                $params = array_merge([$today], $qDateParams);
                $stmt->bind_param('sss', ...$params);
                $stmt->execute();
                $res = $stmt->get_result();
                $stats['confirmed_travel'] = (int) ($res->fetch_assoc()['c'] ?? 0);
                $stmt->close();
            }
        } else {
            $res = $conn->query(
                "SELECT COUNT(*) AS c FROM crm_quotations WHERE tour_confirmed = 1 AND tentative_date IS NOT NULL AND tentative_date >= '$today'"
            );
            if ($res) {
                $stats['confirmed_travel'] = (int) ($res->fetch_assoc()['c'] ?? 0);
            }
        }

        // Supplier payables from tour_confirm_json
        $res = $conn->query(
            "SELECT guest_name, tentative_date, tour_confirm_json FROM crm_quotations
             WHERE tour_confirmed = 1 AND tour_confirm_json IS NOT NULL AND tour_confirm_json != ''"
        );
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $payload = json_decode((string) ($row['tour_confirm_json'] ?? ''), true);
                if (!is_array($payload) || empty($payload['services'])) {
                    continue;
                }
                foreach ($payload['services'] as $svc) {
                    if (!is_array($svc)) {
                        continue;
                    }
                    $total = (float) ($svc['total'] ?? 0);
                    $paid = (float) ($svc['paid'] ?? 0);
                    $balance = max(0, round($total - $paid, 2));
                    if ($balance <= 0) {
                        continue;
                    }
                    $stats['supplier_payable'] += $balance;
                    $dueDate = !empty($row['tentative_date']) ? date('d M Y', strtotime((string) $row['tentative_date'])) : '—';
                    $stats['pending_supplier_payments'][] = [
                        'supplier' => trim((string) ($svc['supplier'] ?? '')) !== '' ? trim((string) $svc['supplier']) : (string) ($row['guest_name'] ?? 'Supplier'),
                        'due' => $dueDate,
                        'amount' => $balance,
                    ];
                }
            }
        }

        usort($stats['pending_supplier_payments'], static function ($a, $b) {
            return $b['amount'] <=> $a['amount'];
        });
        $stats['pending_supplier_payments'] = array_slice($stats['pending_supplier_payments'], 0, 8);

        // Ongoing & upcoming tours
        $res = $conn->query(
            "SELECT guest_name, destination, tentative_date, no_of_nights, tour_confirmed
             FROM crm_quotations
             WHERE tour_confirmed = 1 AND tentative_date IS NOT NULL
             ORDER BY tentative_date ASC
             LIMIT 12"
        );
        if ($res) {
            $todayTs = strtotime(date('Y-m-d'));
            while ($row = $res->fetch_assoc()) {
                $startTs = strtotime((string) $row['tentative_date']);
                if ($startTs === false) {
                    continue;
                }
                $nights = max(0, (int) ($row['no_of_nights'] ?? 0));
                $endTs = strtotime('+' . $nights . ' days', $startTs);
                $status = 'Upcoming';
                if ($startTs <= $todayTs && ($endTs === false || $endTs >= $todayTs)) {
                    $status = 'On Going';
                } elseif ($endTs !== false && $endTs < $todayTs) {
                    continue;
                }
                $stats['ongoing_tours'][] = [
                    'title' => trim((string) ($row['guest_name'] ?? 'Guest')) . ' - ' . trim((string) ($row['destination'] ?? 'Tour')),
                    'destination' => trim((string) ($row['destination'] ?? '—')),
                    'dates' => date('d M Y', $startTs) . ' - ' . date('d M Y', $endTs ?: $startTs),
                    'status' => $status,
                ];
            }
            $stats['ongoing_tours'] = array_slice($stats['ongoing_tours'], 0, 6);
        }
    }

    // --- Payment links (collection + invoice status) ---
    if ($stats['tables']['payment_links']) {
        if (function_exists('payment_ensure_links_table')) {
            payment_ensure_links_table($conn);
        }

        [$pDateSql, $pDateParams] = dashDateWhere('created_at', $start, $end);
        $sqlPaid = "SELECT COALESCE(SUM(amount_paisa), 0) AS total FROM payment_links WHERE status = 'paid'" . $pDateSql;
        if ($pDateParams) {
            $stmt = $conn->prepare($sqlPaid);
            if ($stmt) {
                $stmt->bind_param('ss', ...$pDateParams);
                $stmt->execute();
                $res = $stmt->get_result();
                $stats['collection_revenue'] = ((float) ($res->fetch_assoc()['total'] ?? 0)) / 100;
                $stmt->close();
            }
        } else {
            $res = $conn->query($sqlPaid);
            if ($res) {
                $stats['collection_revenue'] = ((float) ($res->fetch_assoc()['total'] ?? 0)) / 100;
            }
        }

        $invoiceSql = 'SELECT status, COUNT(*) AS c FROM payment_links WHERE 1=1' . $pDateSql . ' GROUP BY status';
        if ($pDateParams) {
            $stmt = $conn->prepare($invoiceSql);
            if ($stmt) {
                $stmt->bind_param('ss', ...$pDateParams);
                $stmt->execute();
                $res = $stmt->get_result();
                while ($row = $res->fetch_assoc()) {
                    $status = (string) ($row['status'] ?? '');
                    $count = (int) ($row['c'] ?? 0);
                    $stats['invoice_status']['total'] += $count;
                    if ($status === 'paid') {
                        $stats['invoice_status']['paid'] = $count;
                    } elseif ($status === 'active') {
                        $stats['invoice_status']['unpaid'] = $count;
                    } else {
                        $stats['invoice_status']['partial'] += $count;
                    }
                }
                $stmt->close();
            }
        } else {
            $res = $conn->query($invoiceSql);
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    $status = (string) ($row['status'] ?? '');
                    $count = (int) ($row['c'] ?? 0);
                    $stats['invoice_status']['total'] += $count;
                    if ($status === 'paid') {
                        $stats['invoice_status']['paid'] = $count;
                    } elseif ($status === 'active') {
                        $stats['invoice_status']['unpaid'] = $count;
                    } else {
                        $stats['invoice_status']['partial'] += $count;
                    }
                }
            }
        }
    }

    // --- Monthly trend (last 12 months) ---
    $months = [];
    for ($i = 11; $i >= 0; $i--) {
        $dt = new DateTime('first day of this month');
        $dt->modify("-$i months");
        $key = $dt->format('Y-m');
        $months[$key] = [
            'label' => $dt->format('M'),
            'total' => 0,
            'won' => 0,
        ];
    }

    if ($stats['tables']['leads']) {
        $res = $conn->query(
            "SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, COUNT(*) AS c
             FROM crm_leads
             WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 11 MONTH)
             GROUP BY ym"
        );
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $ym = (string) ($row['ym'] ?? '');
                if (isset($months[$ym])) {
                    $months[$ym]['total'] = (int) ($row['c'] ?? 0);
                }
            }
        }
    }

    if ($stats['tables']['quotations']) {
        $res = $conn->query(
            "SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, COUNT(*) AS c
             FROM crm_quotations
             WHERE tour_confirmed = 1 AND created_at >= DATE_SUB(CURDATE(), INTERVAL 11 MONTH)
             GROUP BY ym"
        );
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $ym = (string) ($row['ym'] ?? '');
                if (isset($months[$ym])) {
                    $months[$ym]['won'] = (int) ($row['c'] ?? 0);
                }
            }
        }
    }
    $stats['monthly_trend'] = array_values($months);

    // --- Ranked tables ---
    arsort($destCounts);
    foreach (array_slice($destCounts, 0, 8, true) as $name => $total) {
        $stats['top_destinations'][] = [
            'name' => $name,
            'total' => $total,
            'confirmed' => (int) ($destConfirmed[$name] ?? 0),
        ];
    }

    arsort($sourceCounts);
    foreach (array_slice($sourceCounts, 0, 8, true) as $name => $total) {
        $stats['lead_sources'][] = [
            'name' => $name,
            'total' => $total,
            'confirmed' => (int) ($sourceConfirmed[$name] ?? 0),
        ];
    }

    arsort($teamCounts);
    foreach (array_slice($teamCounts, 0, 8, true) as $name => $total) {
        $stats['team_performance'][] = [
            'name' => $name,
            'total' => $total,
            'confirmed' => (int) ($teamConfirmed[$name] ?? 0),
        ];
    }

    return $stats;
}

function dashColumnExists(mysqli $conn, string $table, string $column): bool
{
    static $cache = [];
    $key = $table . '.' . $column;
    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }
    $tableSql = $conn->real_escape_string($table);
    $columnSql = $conn->real_escape_string($column);
    $res = $conn->query("SHOW COLUMNS FROM `$tableSql` LIKE '$columnSql'");
    $cache[$key] = $res && $res->num_rows > 0;
    return $cache[$key];
}

function dashPreviousPeriodRange(string $period): array
{
    $today = new DateTime('today');
    if ($period === 'last_month') {
        $start = (clone $today)->modify('first day of -2 months')->setTime(0, 0, 0);
        $end = (clone $today)->modify('last day of -2 months')->setTime(23, 59, 59);
        return [$start, $end];
    }
    if ($period === 'all_time') {
        return [null, null];
    }
    $start = (clone $today)->modify('first day of last month')->setTime(0, 0, 0);
    $end = (clone $today)->modify('last day of last month')->setTime(23, 59, 59);
    return [$start, $end];
}

function dashTrendPercent($current, $previous): ?int
{
    if ($previous === null) {
        return null;
    }
    $current = (float) $current;
    $previous = (float) $previous;
    if ($previous <= 0.0) {
        return null;
    }
    return (int) round((($current - $previous) / $previous) * 100);
}

function dashCountBetween(mysqli $conn, string $sql, array $params): int
{
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return 0;
    }
    if ($params) {
        $stmt->bind_param(str_repeat('s', count($params)), ...$params);
    }
    $stmt->execute();
    $res = $stmt->get_result();
    $count = $res ? (int) ($res->fetch_assoc()['c'] ?? 0) : 0;
    $stmt->close();
    return $count;
}

function dashLeadActiveSql(mysqli $conn): string
{
    return dashColumnExists($conn, 'crm_leads', 'deleted_at') ? ' AND deleted_at IS NULL ' : '';
}

/**
 * Same open-lead rules as leads.php: active rows, confirmed tours excluded,
 * stage aliases normalized the way the Leads stage badges count them.
 *
 * @return array{total:int,new_lead:int,quoted:int,lost:int}
 */
function dashLeadStageCounts(mysqli $conn, ?DateTime $start = null, ?DateTime $end = null): array
{
    $counts = ['total' => 0, 'new_lead' => 0, 'quoted' => 0, 'lost' => 0];
    if (!dashTableExists($conn, 'crm_leads')) {
        return $counts;
    }

    require_once __DIR__ . '/../crm/includes/lead_db.php';
    crmEnsureLeadDeleteColumns($conn);
    crmEnsureLeadStageColumn($conn);

    $where = '1=1' . dashLeadActiveSql($conn);
    $where .= " AND `stage` <> 'confirmed'";
    if (dashTableExists($conn, 'crm_quotations') && dashColumnExists($conn, 'crm_quotations', 'tour_confirmed')) {
        $where .= ' AND NOT EXISTS (SELECT 1 FROM `crm_quotations` q WHERE q.`lead_id` = `crm_leads`.`id` AND q.`tour_confirmed` = 1)';
    }

    [$dateSql, $dateParams] = dashDateWhere('created_at', $start, $end);
    $sql = 'SELECT `stage`, COUNT(*) AS c FROM `crm_leads` WHERE ' . $where . $dateSql . ' GROUP BY `stage`';
    $rows = [];
    if ($dateParams) {
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param('ss', ...$dateParams);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($res && ($row = $res->fetch_assoc())) {
                $rows[] = $row;
            }
            $stmt->close();
        }
    } else {
        $res = $conn->query($sql);
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $rows[] = $row;
            }
        }
    }

    foreach ($rows as $row) {
        $stage = crmLeadNormalizeStage((string) ($row['stage'] ?? ''));
        $count = (int) ($row['c'] ?? 0);
        if ($stage === 'confirmed') {
            continue;
        }
        if (!isset($counts[$stage])) {
            $stage = 'new_lead';
        }
        $counts[$stage] += $count;
        $counts['total'] += $count;
    }

    return $counts;
}

/**
 * Extra command-center metrics. Existing organization stats stay unchanged.
 *
 * @return array<string, mixed>
 */
function dashCollectCommandCenter(mysqli $conn, array $stats, string $period): array
{
    [$start, $end] = dashPeriodRange($period);
    [$prevStart, $prevEnd] = dashPreviousPeriodRange($period);
    $hasPrev = $prevStart instanceof DateTime && $prevEnd instanceof DateTime;
    $activeSql = dashLeadActiveSql($conn);
    $hasStage = dashTableExists($conn, 'crm_leads') && dashColumnExists($conn, 'crm_leads', 'stage');

    $board = [
        'total_leads' => (int) ($stats['total_queries'] ?? 0),
        'new_leads' => 0,
        'quoted_leads' => 0,
        'confirmed_tours' => (int) ($stats['confirmed_count'] ?? 0),
        'upcoming_tours' => (int) ($stats['confirmed_travel'] ?? 0),
        'revenue' => (float) ($stats['collection_revenue'] ?? 0),
        'customer_outstanding' => 0.0,
        'supplier_pending' => (float) ($stats['supplier_payable'] ?? 0),
        'trends' => [],
        'recent_leads' => [],
        'recent_confirmed' => [],
        'upcoming_departures' => [],
        'hotel_checkins' => [],
        'pending_tasks' => [],
        'customer_payments' => [],
        'activities' => [],
        'monthly_quotations' => [],
        'monthly_confirmed' => [],
        'conversion' => [],
        'revenue_months' => [],
        'tour_scope' => ['domestic' => 0, 'international' => 0, 'unspecified' => 0],
    ];

    if (!empty($stats['tables']['leads'])) {
        $leadCounts = dashLeadStageCounts($conn, $start, $end);
        $board['total_leads'] = $leadCounts['total'];
        $board['new_leads'] = $leadCounts['new_lead'];
        $board['quoted_leads'] = $leadCounts['quoted'];

        $prevCounts = null;
        if ($hasPrev) {
            $prevCounts = dashLeadStageCounts($conn, $prevStart, $prevEnd);
        }
        $board['trends']['total_leads'] = dashTrendPercent($board['total_leads'], $prevCounts['total'] ?? null);
        $board['trends']['new_leads'] = dashTrendPercent($board['new_leads'], $prevCounts['new_lead'] ?? null);
        $board['trends']['quoted_leads'] = dashTrendPercent($board['quoted_leads'], $prevCounts['quoted'] ?? null);

        $recentSql = 'SELECT id, lead_uid, customer_name, stage, created_at FROM crm_leads WHERE 1=1' . $activeSql . ' ORDER BY created_at DESC LIMIT 6';
        $recentRes = $conn->query($recentSql);
        if ($recentRes) {
            while ($row = $recentRes->fetch_assoc()) {
                $board['recent_leads'][] = [
                    'id' => (int) ($row['id'] ?? 0),
                    'uid' => (string) ($row['lead_uid'] ?? ''),
                    'name' => trim((string) ($row['customer_name'] ?? '')) ?: 'Guest',
                    'stage' => (string) ($row['stage'] ?? 'new_lead'),
                    'when' => (string) ($row['created_at'] ?? ''),
                ];
            }
        }
    }

    $months = [];
    for ($i = 11; $i >= 0; $i--) {
        $dt = new DateTime('first day of this month');
        $dt->modify("-$i months");
        $key = $dt->format('Y-m');
        $months[$key] = [
            'label' => $dt->format('M'),
            'leads' => 0,
            'quotations' => 0,
            'confirmed' => 0,
            'revenue' => 0.0,
            'expenses' => 0.0,
        ];
    }

    if (!empty($stats['tables']['leads'])) {
        $res = $conn->query(
            "SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, COUNT(*) AS c
             FROM crm_leads
             WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 11 MONTH)" . $activeSql . '
             GROUP BY ym'
        );
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $ym = (string) ($row['ym'] ?? '');
                if (isset($months[$ym])) {
                    $months[$ym]['leads'] = (int) ($row['c'] ?? 0);
                }
            }
        }
    }

    if (!empty($stats['tables']['quotations'])) {
        require_once __DIR__ . '/../crm/includes/quotation_db.php';
        crmEnsureQuotationTables($conn);
        $savedSql = dashColumnExists($conn, 'crm_quotations', 'status')
            ? " AND (status = 'published' OR tour_confirmed = 1) "
            : '';
        $res = $conn->query(
            "SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, COUNT(*) AS c
             FROM crm_quotations
             WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 11 MONTH)" . $savedSql . '
             GROUP BY ym'
        );
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $ym = (string) ($row['ym'] ?? '');
                if (isset($months[$ym])) {
                    $months[$ym]['quotations'] = (int) ($row['c'] ?? 0);
                }
            }
        }

        $confirmDate = dashColumnExists($conn, 'crm_quotations', 'tour_confirmed_at')
            ? 'COALESCE(tour_confirmed_at, updated_at, created_at)'
            : 'created_at';
        $res = $conn->query(
            "SELECT DATE_FORMAT($confirmDate, '%Y-%m') AS ym, COUNT(*) AS c
             FROM crm_quotations
             WHERE tour_confirmed = 1 AND $confirmDate >= DATE_SUB(CURDATE(), INTERVAL 11 MONTH)
             GROUP BY ym"
        );
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $ym = (string) ($row['ym'] ?? '');
                if (isset($months[$ym])) {
                    $months[$ym]['confirmed'] = (int) ($row['c'] ?? 0);
                }
            }
        }

        $prevConfirmed = null;
        $prevUpcoming = null;
        if ($hasPrev) {
            [$prevSql, $prevParams] = dashDateWhere('created_at', $prevStart, $prevEnd);
            $prevConfirmed = dashCountBetween(
                $conn,
                'SELECT COUNT(*) AS c FROM crm_quotations WHERE tour_confirmed = 1' . $prevSql,
                $prevParams
            );
            $today = date('Y-m-d');
            $prevUpcoming = dashCountBetween(
                $conn,
                'SELECT COUNT(*) AS c FROM crm_quotations WHERE tour_confirmed = 1 AND tentative_date IS NOT NULL AND tentative_date >= ?' . $prevSql,
                array_merge([$today], $prevParams)
            );
        }
        $board['trends']['confirmed_tours'] = dashTrendPercent($board['confirmed_tours'], $prevConfirmed);
        $board['trends']['upcoming_tours'] = dashTrendPercent($board['upcoming_tours'], $prevUpcoming);
    }

    if (dashTableExists($conn, 'crm_customer_payments')) {
        require_once __DIR__ . '/../crm/includes/customer_payments.php';
        cpEnsureTable($conn);
        $res = $conn->query(
            "SELECT DATE_FORMAT(payment_date, '%Y-%m') AS ym, COALESCE(SUM(amount), 0) AS total
             FROM crm_customer_payments
             WHERE payment_date >= DATE_SUB(CURDATE(), INTERVAL 11 MONTH)
             GROUP BY ym"
        );
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $ym = (string) ($row['ym'] ?? '');
                if (isset($months[$ym])) {
                    $months[$ym]['revenue'] = (float) ($row['total'] ?? 0);
                }
            }
        }
        [$paySql, $payParams] = ['', []];
        if ($start && $end) {
            $paySql = ' AND payment_date >= ? AND payment_date <= ? ';
            $payParams = [$start->format('Y-m-d'), $end->format('Y-m-d')];
        }
        $stmt = $conn->prepare('SELECT COALESCE(SUM(amount), 0) AS total FROM crm_customer_payments WHERE 1=1' . $paySql);
        if ($stmt) {
            if ($payParams) {
                $stmt->bind_param('ss', ...$payParams);
            }
            $stmt->execute();
            $res = $stmt->get_result();
            $customerRevenue = $res ? (float) ($res->fetch_assoc()['total'] ?? 0) : 0.0;
            $stmt->close();
            $board['revenue'] = $customerRevenue;
        }
        $prevRevenue = null;
        if ($hasPrev) {
            $stmt = $conn->prepare('SELECT COALESCE(SUM(amount), 0) AS total FROM crm_customer_payments WHERE payment_date >= ? AND payment_date <= ?');
            if ($stmt) {
                $from = $prevStart->format('Y-m-d');
                $to = $prevEnd->format('Y-m-d');
                $stmt->bind_param('ss', $from, $to);
                $stmt->execute();
                $res = $stmt->get_result();
                $prevRevenue = $res ? (float) ($res->fetch_assoc()['total'] ?? 0) : 0.0;
                $stmt->close();
            }
        }
        $board['trends']['revenue'] = dashTrendPercent($board['revenue'], $prevRevenue);
    }

    if (dashTableExists($conn, 'crm_service_payments')) {
        $res = $conn->query(
            "SELECT DATE_FORMAT(payment_date, '%Y-%m') AS ym, COALESCE(SUM(amount), 0) AS total
             FROM crm_service_payments
             WHERE payment_date >= DATE_SUB(CURDATE(), INTERVAL 11 MONTH)
             GROUP BY ym"
        );
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $ym = (string) ($row['ym'] ?? '');
                if (isset($months[$ym])) {
                    $months[$ym]['expenses'] = (float) ($row['total'] ?? 0);
                }
            }
        }
    }

    foreach ($months as $month) {
        $board['monthly_quotations'][] = [
            'label' => $month['label'],
            'leads' => $month['leads'],
            'quotations' => $month['quotations'],
        ];
        $board['monthly_confirmed'][] = [
            'label' => $month['label'],
            'confirmed' => $month['confirmed'],
        ];
        $rate = $month['leads'] > 0 ? round(($month['confirmed'] / $month['leads']) * 100, 1) : 0;
        $board['conversion'][] = [
            'label' => $month['label'],
            'rate' => $rate,
        ];
        $board['revenue_months'][] = [
            'label' => $month['label'],
            'revenue' => $month['revenue'],
            'expenses' => $month['expenses'],
        ];
    }

    if (!empty($stats['tables']['quotations'])) {
        require_once __DIR__ . '/../crm/includes/confirmed_bookings.php';
        $bookings = cbList($conn);
        $destCountries = [];
        if (dashTableExists($conn, 'destinations') && dashColumnExists($conn, 'destinations', 'country')) {
            $destRes = $conn->query('SELECT name, country FROM destinations');
            if ($destRes) {
                while ($destRow = $destRes->fetch_assoc()) {
                    $name = strtolower(trim((string) ($destRow['name'] ?? '')));
                    if ($name !== '') {
                        $destCountries[$name] = strtolower(trim((string) ($destRow['country'] ?? '')));
                    }
                }
            }
        }

        $today = date('Y-m-d');
        foreach ($bookings as $booking) {
            if (($booking['phase'] ?? '') === 'cancelled') {
                continue;
            }
            $balance = (float) ($booking['customer_balance'] ?? 0);
            if ($balance > 0.009) {
                $board['customer_outstanding'] += $balance;
                $board['customer_payments'][] = [
                    'name' => (string) ($booking['guest'] ?? 'Guest'),
                    'code' => (string) ($booking['code'] ?? ''),
                    'amount' => $balance,
                    'status' => (string) ($booking['customer_pay'] ?? 'pending'),
                ];
            }
            if (count($board['recent_confirmed']) < 6) {
                $board['recent_confirmed'][] = [
                    'id' => (int) ($booking['id'] ?? 0),
                    'name' => (string) ($booking['guest'] ?? 'Guest'),
                    'destination' => (string) ($booking['destination'] ?? ''),
                    'code' => (string) ($booking['code'] ?? ''),
                    'status' => (string) ($booking['status'] ?? 'Confirmed'),
                ];
            }
            $startDate = (string) ($booking['start'] ?? '');
            if ($startDate !== '' && $startDate >= $today) {
                $board['upcoming_departures'][] = [
                    'id' => (int) ($booking['id'] ?? 0),
                    'name' => (string) ($booking['guest'] ?? 'Guest'),
                    'destination' => (string) ($booking['destination'] ?? ''),
                    'date' => $startDate,
                    'status' => (string) ($booking['status'] ?? 'Confirmed'),
                ];
            }

            $destKey = strtolower(trim((string) ($booking['destination'] ?? '')));
            $country = $destCountries[$destKey] ?? '';
            if ($country === '' && (strpos($destKey, 'india') !== false)) {
                $country = 'india';
            }
            if ($country === 'india' || $country === 'in') {
                $board['tour_scope']['domestic']++;
            } elseif ($country !== '') {
                $board['tour_scope']['international']++;
            } else {
                $board['tour_scope']['unspecified']++;
            }
        }

        usort($board['upcoming_departures'], static function ($a, $b) {
            return strcmp((string) $a['date'], (string) $b['date']);
        });
        $board['upcoming_departures'] = array_slice($board['upcoming_departures'], 0, 6);
        usort($board['customer_payments'], static function ($a, $b) {
            return ($b['amount'] <=> $a['amount']);
        });
        $board['customer_payments'] = array_slice($board['customer_payments'], 0, 6);
    }

    if (!empty($stats['tables']['quotations'])) {
        require_once __DIR__ . '/../crm/includes/hotel_bookings.php';
        $hotels = hbList($conn);
        $today = date('Y-m-d');
        $checkins = [];
        foreach ($hotels as $hotel) {
            $checkin = (string) ($hotel['checkin'] ?? '');
            if ($checkin === '' || $checkin < $today) {
                continue;
            }
            $checkins[] = [
                'guest' => (string) ($hotel['guest'] ?? 'Guest'),
                'hotel' => (string) ($hotel['hotel'] ?? 'Hotel'),
                'city' => (string) ($hotel['city'] ?? ''),
                'checkin' => $checkin,
                'code' => (string) ($hotel['code'] ?? ''),
            ];
        }
        usort($checkins, static function ($a, $b) {
            return strcmp((string) $a['checkin'], (string) $b['checkin']);
        });
        $board['hotel_checkins'] = array_slice($checkins, 0, 6);
    }

    if (dashTableExists($conn, 'crm_work_items')) {
        require_once __DIR__ . '/../crm/includes/work_items.php';
        crmEnsureWorkItemTables($conn);
        $items = crmWorkItemList($conn);
        foreach ($items as $item) {
            $status = strtolower((string) ($item['status'] ?? ''));
            if (in_array($status, ['done', 'completed', 'cancelled', 'closed'], true)) {
                continue;
            }
            if (count($board['pending_tasks']) >= 6) {
                break;
            }
            $board['pending_tasks'][] = [
                'title' => trim((string) ($item['title'] ?? '')) ?: trim((string) ($item['purpose'] ?? 'Follow-up')),
                'kind' => (string) ($item['kind'] ?? 'followup'),
                'when' => (string) ($item['scheduled_at'] ?? ''),
                'status' => (string) ($item['status'] ?? 'pending'),
                'client' => (string) ($item['client_name'] ?? ''),
            ];
        }
    }

    $activities = [];
    foreach ($board['recent_leads'] as $lead) {
        $activities[] = [
            'title' => 'Lead ' . ($lead['uid'] !== '' ? $lead['uid'] : ('#' . $lead['id'])),
            'detail' => $lead['name'],
            'when' => $lead['when'],
            'tone' => 'blue',
        ];
    }
    foreach ($board['recent_confirmed'] as $tour) {
        $activities[] = [
            'title' => 'Confirmed ' . $tour['code'],
            'detail' => $tour['name'] . ($tour['destination'] !== '' ? ' · ' . $tour['destination'] : ''),
            'when' => '',
            'tone' => 'green',
        ];
    }
    foreach (array_slice($board['pending_tasks'], 0, 4) as $task) {
        $activities[] = [
            'title' => ucfirst((string) $task['kind']),
            'detail' => $task['title'],
            'when' => $task['when'],
            'tone' => 'orange',
        ];
    }
    usort($activities, static function ($a, $b) {
        return strcmp((string) $b['when'], (string) $a['when']);
    });
    $board['activities'] = array_slice($activities, 0, 8);

    return $board;
}
