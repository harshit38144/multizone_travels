<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/includes/whatsapp_config.php';
require_once __DIR__ . '/includes/quotation_db.php';
require_once __DIR__ . '/includes/legacy_quotation_normalize.php';
require_once __DIR__ . '/includes/lead_uid.php';
require_once __DIR__ . '/includes/lead_db.php';
require_once __DIR__ . '/includes/admin_ui_settings.php';
require_once __DIR__ . '/includes/supplier_db.php';
require_once __DIR__ . '/../mail/includes/mail_db.php';
require_once __DIR__ . '/../mail/includes/mail_service.php';

crmEnsureSequentialLeadUids($conn);
crmEnsureLeadDeleteColumns($conn);
crmEnsureLeadStageColumn($conn);
crmEnsureLeadReferralColumns($conn);
crmEnsureAdminUiSettingsTable($conn);

crmEnsureQuotationTables($conn);
crmEnsureSupplierTables($conn);
mailEnsureTables($conn);
crmSyncQuotationUidsFromLeads($conn);

$leadStageOptions = crmLeadStageOptions();

function crmLeadsFormatRow(array $row, array $destinationLookup): array
{
    $payload = [];
    if (!empty($row['payload_json'])) {
        $decoded = json_decode((string) $row['payload_json'], true);
        if (is_array($decoded)) {
            $payload = $decoded;
        }
    }

    $services = [];
    if (!empty($row['services'])) {
        $decodedServices = json_decode((string) $row['services'], true);
        if (is_array($decodedServices)) {
            $services = array_values(array_filter(array_map('trim', $decodedServices)));
        }
    }

    $destNames = [];
    $destSegments = [];
    $destIds = $payload['tp_destination'] ?? [];
    $destNightMap = $payload['itinerary_dest_nights'] ?? [];
    if (!is_array($destNightMap)) {
        $destNightMap = [];
    }
    if (!is_array($destIds)) {
        $destIds = $destIds !== '' ? [$destIds] : [];
    }

    // Keep admin destination ids and API place names, in the submitted order.
    $normalizedDestIds = [];
    foreach ($destIds as $destId) {
        $label = trim((string) $destId);
        if ($label === '') {
            continue;
        }
        if (ctype_digit($label)) {
            $destIdNum = (int) $label;
            if ($destIdNum > 0) {
                $normalizedDestIds[] = $destIdNum;
            }
            continue;
        }
        $normalizedDestIds[] = $label;
    }
    $destIds = $normalizedDestIds;

    // Some older payloads stored nights as a plain list ["7"] instead of {"11":"7"}.
    $destNightMapIsList = $destNightMap !== [] && array_keys($destNightMap) === range(0, count($destNightMap) - 1);

    foreach ($destIds as $destOrder => $destId) {
        $destName = '';
        $nightKey = $destId;
        if (is_int($destId)) {
        if (!isset($destinationLookup[$destId])) {
            continue;
        }
        $destName = $destinationLookup[$destId];
        } else {
            $destName = (string) $destId;
        }
        $destNames[] = $destName;
        $nightsVal = 0;
        if (isset($destNightMap[$nightKey])) {
            $nightsVal = max(0, (int) $destNightMap[$nightKey]);
        } elseif (isset($destNightMap[(string) $nightKey])) {
            $nightsVal = max(0, (int) $destNightMap[(string) $nightKey]);
        } elseif ($destNightMapIsList && isset($destNightMap[$destOrder])) {
            $nightsVal = max(0, (int) $destNightMap[$destOrder]);
        }
        $destSegments[] = [
            'name' => $destName,
            'nights' => $nightsVal,
        ];
    }

    $itineraryNights = max(0, (int) ($row['itinerary_total_nights'] ?? 0));
    if ($itineraryNights === 0 && isset($payload['itinerary_total_nights']) && $payload['itinerary_total_nights'] !== '' && $payload['itinerary_total_nights'] !== null) {
        $itineraryNights = max(0, (int) $payload['itinerary_total_nights']);
    }
    if ($itineraryNights === 0 && !empty($destNightMap) && is_array($destNightMap)) {
        foreach ($destNightMap as $nightVal) {
            $itineraryNights += max(0, (int) $nightVal);
        }
    }

    if (empty($destNames) && !empty($payload['tp_arrival'])) {
        $arrivalName = (string) $payload['tp_arrival'];
        $destNames[] = $arrivalName;
        $destSegments[] = [
            'name' => $arrivalName,
            'nights' => $itineraryNights,
        ];
    }

    if (empty($destNames)) {
        $destNames[] = 'N/A';
        $destSegments[] = [
            'name' => 'N/A',
            'nights' => $itineraryNights,
        ];
    }

    // If per-destination nights are missing but total nights exist, apply total to the sole destination.
    $segmentNightsSum = 0;
    foreach ($destSegments as $seg) {
        $segmentNightsSum += max(0, (int) ($seg['nights'] ?? 0));
    }
    if ($segmentNightsSum === 0 && $itineraryNights > 0) {
        foreach ($destSegments as $si => $seg) {
            $segName = trim((string) ($seg['name'] ?? ''));
            if ($segName !== '' && strtoupper($segName) !== 'N/A') {
                $destSegments[$si]['nights'] = $itineraryNights;
                $segmentNightsSum = $itineraryNights;
                break;
            }
        }
    }
    if ($itineraryNights <= 0 && $segmentNightsSum > 0) {
        $itineraryNights = $segmentNightsSum;
    }

    $travelDate = '';
    if (!empty($payload['tp_travel_date'])) {
        $ts = strtotime((string) $payload['tp_travel_date']);
        if ($ts !== false) {
            $travelDate = date('d', $ts) . '-' . date('M', $ts) . '-' . date('y', $ts);
        }
    }

    $departure = trim((string) ($payload['tp_departure'] ?? ''));
    $arrival = trim((string) ($payload['tp_arrival'] ?? ''));
    if ($arrival === '' && !empty($destNames)) {
        $firstDest = trim((string) ($destNames[0] ?? ''));
        if ($firstDest !== '' && strtoupper($firstDest) !== 'N/A') {
            $arrival = $firstDest;
        }
    }

    // Destination names only; nights shown once as trip total (never per destination).
    $destDisplayParts = [];
    foreach ($destSegments as $seg) {
        $segName = trim((string) ($seg['name'] ?? ''));
        if ($segName === '' || strtoupper($segName) === 'N/A') {
            continue;
        }
        $destDisplayParts[] = strtoupper($segName);
    }
    $destDisplay = !empty($destDisplayParts) ? implode(', ', $destDisplayParts) : '';
    if ($destDisplay !== '' && $itineraryNights > 0) {
        $destDisplay .= '-' . str_pad((string) $itineraryNights, 2, '0', STR_PAD_LEFT) . ' N';
    }
    $departureDisplay = $departure !== '' ? ('Ex-' . $departure) : '';
    $travelDestinationText = '';
    if ($destDisplay !== '' && $departureDisplay !== '') {
        $travelDestinationText = $destDisplay . ' | ' . $departureDisplay;
    } elseif ($destDisplay !== '') {
        $travelDestinationText = $destDisplay;
    } elseif ($departureDisplay !== '') {
        $travelDestinationText = $departureDisplay;
    }

    $travelRouteText = '';
    if ($departure !== '' && $arrival !== '') {
        $travelRouteText = $departure . ' to ' . $arrival;
    } elseif ($departure !== '') {
        $travelRouteText = $departure;
    } elseif ($arrival !== '') {
        $travelRouteText = $arrival;
    }

    $adults = (int) ($payload['tp_adults'] ?? 0);
    $children = (int) ($payload['tp_children'] ?? 0);
    $infants = (int) ($payload['tp_infants'] ?? 0);
    $paxParts = [];
    if ($adults > 0) {
        $paxParts[] = $adults . 'A';
    }
    if ($children > 0) {
        $paxParts[] = $children . 'C';
    }
    if ($infants > 0) {
        $paxParts[] = $infants . 'I';
    }
    $paxText = !empty($paxParts) ? implode(' + ', $paxParts) : '—';

    $customerInitial = crmCustomerInitialFromPayload($payload);
    $customerName = (string) ($row['customer_name'] ?? '');
    $customerDisplayName = crmFormatCustomerDisplayName($customerName, $customerInitial);
    $customerNameLetters = crmCustomerNameLetters($customerName !== '' ? $customerName : $customerDisplayName);
    $leadSource = trim((string) ($row['lead_source'] ?? ''));
    $referredBy = trim((string) ($row['referred_by'] ?? ''));
    $leadSourceText = ($leadSource !== '' ? $leadSource : '—') . ' | ' . ($referredBy !== '' ? $referredBy : '—');

    return [
        'id' => (int) ($row['id'] ?? 0),
        'lead_uid' => (string) ($row['lead_uid'] ?? ''),
        'customer_name' => $customerName,
        'customer_initial' => $customerInitial,
        'customer_display_name' => $customerDisplayName,
        'customer_name_letters' => $customerNameLetters,
        'customer_phone' => (string) ($row['customer_phone'] ?? ''),
        'customer_email' => (string) ($row['customer_email'] ?? ''),
        'lead_source' => $leadSource,
        'referred_by' => $referredBy,
        'referred_contact_source' => (string) ($row['referred_contact_source'] ?? ''),
        'referred_contact_id' => (int) ($row['referred_contact_id'] ?? 0),
        'lead_source_text' => $leadSourceText,
        'assign_to' => (string) ($row['assign_to'] ?? ''),
        'stage' => crmLeadNormalizeStage($row['stage'] ?? 'new_lead'),
        'stage_label' => crmLeadStageLabel($row['stage'] ?? 'new_lead'),
        'stage_class' => crmLeadStageCssClass($row['stage'] ?? 'new_lead'),
        'created_at' => (string) ($row['created_at'] ?? ''),
        'itinerary_total_nights' => $itineraryNights,
        'destination_names' => $destNames,
        'destination_segments' => $destSegments,
        'departure' => $departure,
        'arrival' => $arrival,
        'travel_route_text' => $travelRouteText,
        'travel_dest_display' => $destDisplay,
        'travel_departure_display' => $departureDisplay,
        'travel_destination_text' => $travelDestinationText,
        'travel_date_text' => $travelDate,
        'pax_text' => $paxText,
        'services' => $services,
        'payload' => $payload,
    ];
}

function crmFinancialYearKey(int $year, int $month): string
{
    $startYear = $month >= 4 ? $year : $year - 1;

    return sprintf('%d-%02d', $startYear, ($startYear + 1) % 100);
}

function crmFinancialYearRange(string $fyKey): ?array
{
    if ($fyKey === '') {
        return null;
    }
    if (!preg_match('/^(\d{4})-(\d{2})$/', $fyKey, $matches)) {
        return null;
    }

    $startYear = (int) $matches[1];
    $endShort = (int) $matches[2];
    if ($endShort !== ($startYear + 1) % 100) {
        return null;
    }

    return [
        'start' => sprintf('%d-04-01 00:00:00', $startYear),
        'end' => sprintf('%d-03-31 23:59:59', $startYear + 1),
    ];
}

function crmFinancialYearWhereSql(string $fyKey, string $column = 'created_at'): string
{
    $range = crmFinancialYearRange($fyKey);
    if (!$range) {
        return '';
    }

    return sprintf(
        ' AND `%s` >= \'%s\' AND `%s` <= \'%s\'',
        $column,
        $range['start'],
        $column,
        $range['end']
    );
}

function crmFinancialYearOptions(mysqli $conn): array
{
    $now = new DateTimeImmutable('now');
    $currentFy = crmFinancialYearKey((int) $now->format('Y'), (int) $now->format('n'));
    $startYear = (int) substr($currentFy, 0, 4) - 5;

    $minRes = $conn->query("SELECT MIN(`created_at`) AS min_created FROM `crm_leads` WHERE `created_at` IS NOT NULL AND `created_at` != ''");
    if ($minRes && ($minRow = $minRes->fetch_assoc()) && !empty($minRow['min_created'])) {
        $minTs = strtotime((string) $minRow['min_created']);
        if ($minTs !== false) {
            $minYear = (int) date('Y', $minTs);
            $minMonth = (int) date('n', $minTs);
            $minFyStart = $minMonth >= 4 ? $minYear : $minYear - 1;
            $startYear = min($startYear, $minFyStart);
        }
    }

    $endStartYear = (int) substr($currentFy, 0, 4) + 1;
    $options = [['value' => '', 'label' => 'All Financial Years']];
    for ($year = $endStartYear; $year >= $startYear; $year--) {
        $key = sprintf('%d-%02d', $year, ($year + 1) % 100);
        $options[] = [
            'value' => $key,
            'label' => 'FY ' . $year . '-' . sprintf('%02d', ($year + 1) % 100),
        ];
    }

    return $options;
}

function crmLeadsSearchWhereSql(mysqli $conn, string $search): string
{
    $search = trim($search);
    if ($search === '') {
        return '';
    }
    if (mb_strlen($search) > 120) {
        $search = mb_substr($search, 0, 120);
    }

    $like = '%' . $conn->real_escape_string($search) . '%';
    $conditions = [
        "`lead_uid` LIKE '{$like}'",
        "`customer_name` LIKE '{$like}'",
        "`customer_phone` LIKE '{$like}'",
        "`customer_email` LIKE '{$like}'",
        "`lead_source` LIKE '{$like}'",
        "`referred_by` LIKE '{$like}'",
        "`assign_to` LIKE '{$like}'",
        "`services` LIKE '{$like}'",
        "`payload_json` LIKE '{$like}'",
        "`created_by_name` LIKE '{$like}'",
        "CAST(`id` AS CHAR) LIKE '{$like}'",
    ];

    $destRes = $conn->query("SELECT `id` FROM `destinations` WHERE `name` LIKE '{$like}'");
    if ($destRes) {
        while ($destRow = $destRes->fetch_assoc()) {
            $destId = (int) ($destRow['id'] ?? 0);
            if ($destId <= 0) {
                continue;
            }
            $conditions[] = "`payload_json` LIKE '%\"{$destId}\"%'";
            $conditions[] = "`payload_json` LIKE '%:{$destId},%'";
            $conditions[] = "`payload_json` LIKE '%:{$destId}}%'";
        }
    }

    $quotationTableCheck = $conn->query("SHOW TABLES LIKE 'crm_quotations'");
    if ($quotationTableCheck && $quotationTableCheck->num_rows > 0) {
        $conditions[] = "EXISTS (
            SELECT 1 FROM `crm_quotations` q
            WHERE q.`lead_id` = `crm_leads`.`id`
              AND q.`quotation_uid` LIKE '{$like}'
        )";
    }

    return ' AND (' . implode(' OR ', $conditions) . ')';
}

function crmLeadsStageWhereSql(string $stage): string
{
    $stage = trim($stage);
    if ($stage === '') {
        return '';
    }
    $options = crmLeadStageOptions();
    if (!isset($options[$stage])) {
        return '';
    }
    $safe = addslashes($stage);

    return " AND `stage` = '{$safe}'";
}

function crmLeadsExcludeConfirmedToursSql(mysqli $conn): string
{
    $sql = " AND `stage` <> 'confirmed'";
    $check = $conn->query("SHOW COLUMNS FROM `crm_quotations` LIKE 'tour_confirmed'");
    if ($check && $check->num_rows > 0) {
        $sql .= " AND NOT EXISTS (SELECT 1 FROM `crm_quotations` q WHERE q.`lead_id` = `crm_leads`.`id` AND q.`tour_confirmed` = 1)";
    }

    return $sql;
}

function crmLeadsPageUrl(int $listPage, int $perPage = 25, string $fy = '', string $search = '', string $stage = ''): string
{
    $params = [];
    if ($listPage > 1) {
        $params['page'] = $listPage;
    }
    if ($perPage !== 25) {
        $params['per_page'] = $perPage;
    }
    if ($fy !== '') {
        $params['fy'] = $fy;
    }
    if ($search !== '') {
        $params['q'] = $search;
    }
    if ($stage !== '' && isset(crmLeadStageOptions()[$stage])) {
        $params['stage'] = $stage;
    }
    if (empty($params)) {
        return 'crm/leads.php';
    }

    return 'crm/leads.php?' . http_build_query($params);
}

$leadRows = [];
$totalLeads = 0;
$destinationLookup = [];
$perPage = (int) ($_GET['per_page'] ?? 25);
if (!in_array($perPage, [10, 25, 50], true)) {
    $perPage = 25;
}
$listPage = max(1, (int) ($_GET['page'] ?? 1));
$fyFilter = trim((string) ($_GET['fy'] ?? ''));
if (crmFinancialYearRange($fyFilter) === null) {
    $fyFilter = '';
}
$searchFilter = trim((string) ($_GET['q'] ?? ''));
if (mb_strlen($searchFilter) > 120) {
    $searchFilter = mb_substr($searchFilter, 0, 120);
}
$stageFilter = trim((string) ($_GET['stage'] ?? ''));
if ($stageFilter === 'confirmed') {
    header('Location: bookings.php');
    exit;
}
if ($stageFilter !== '' && !isset($leadStageOptions[$stageFilter])) {
    $stageFilter = '';
}
$highlightLeadId = max(0, (int) ($_GET['highlight'] ?? 0));
if ($highlightLeadId > 0) {
    $stageFilter = '';
}
$leadStageCounts = array_fill_keys(array_keys($leadStageOptions), 0);
$financialYearOptions = crmFinancialYearOptions($conn);
$totalPages = 1;
$offset = 0;

$destRes = $conn->query("SELECT id, name FROM destinations WHERE is_active = 1");
if ($destRes) {
    while ($dest = $destRes->fetch_assoc()) {
        $destinationLookup[(int) $dest['id']] = (string) ($dest['name'] ?? '');
    }
}

$assignUserLookup = [];
$usersTableCheck = $conn->query("SHOW TABLES LIKE 'users'");
if ($usersTableCheck && $usersTableCheck->num_rows > 0) {
    $usersRes = $conn->query("SELECT `id`, `username`, `full_name`, `profile_image` FROM `users` WHERE COALESCE(`is_deleted`, 0) = 0");
    if ($usersRes) {
        $tonePalette = [
            ['key' => 'red', 'color' => '#e11d2e'],
            ['key' => 'purple', 'color' => '#7c3aed'],
            ['key' => 'blue', 'color' => '#2563eb'],
            ['key' => 'orange', 'color' => '#ea580c'],
            ['key' => 'teal', 'color' => '#0d9488'],
            ['key' => 'indigo', 'color' => '#4f46e5'],
            ['key' => 'pink', 'color' => '#db2777'],
            ['key' => 'green', 'color' => '#16a34a'],
            ['key' => 'cyan', 'color' => '#0891b2'],
            ['key' => 'amber', 'color' => '#d97706'],
        ];
        while ($uRow = $usersRes->fetch_assoc()) {
            $uid = (int) ($uRow['id'] ?? 0);
            $tone = $tonePalette[max(0, $uid - 1) % count($tonePalette)];
            $entry = [
                'id' => $uid,
                'username' => (string) ($uRow['username'] ?? ''),
                'full_name' => (string) ($uRow['full_name'] ?? ''),
                'profile_image' => (string) ($uRow['profile_image'] ?? ''),
                'tone_key' => $tone['key'],
                'tone_color' => $tone['color'],
            ];
            $unameKey = strtolower(trim($entry['username']));
            $fnameKey = strtolower(trim($entry['full_name']));
            if ($unameKey !== '') {
                $assignUserLookup[$unameKey] = $entry;
            }
            if ($fnameKey !== '' && !isset($assignUserLookup[$fnameKey])) {
                $assignUserLookup[$fnameKey] = $entry;
            }
        }
    }
}

/**
 * Resolve assigned user display data for leads list.
 *
 * @param string $assignTo
 * @param array<string, array<string, mixed>> $lookup
 * @return array{label: string, image: string, initial: string, tone_key: string, tone_color: string}|null
 */
function crmLeadsResolveAssignee(string $assignTo, array $lookup): ?array
{
    $assignTo = trim($assignTo);
    if ($assignTo === '' || $assignTo === '—') {
        return null;
    }
    $key = strtolower($assignTo);
    if (isset($lookup[$key])) {
        $u = $lookup[$key];
        $label = $u['username'] !== '' ? $u['username'] : $u['full_name'];
        $seed = $u['full_name'] !== '' ? $u['full_name'] : $label;
        return [
            'label' => $label !== '' ? $label : $assignTo,
            'image' => (string) ($u['profile_image'] ?? ''),
            'initial' => strtoupper(substr($seed !== '' ? $seed : $assignTo, 0, 1)),
            'tone_key' => (string) ($u['tone_key'] ?? 'blue'),
            'tone_color' => (string) ($u['tone_color'] ?? '#2563eb'),
        ];
    }

    return [
        'label' => $assignTo,
        'image' => '',
        'initial' => strtoupper(substr($assignTo, 0, 1)),
        'tone_key' => 'blue',
        'tone_color' => '#2563eb',
    ];
}

/**
 * One leads-table row as JSON, so an already-open Leads tab can insert it without reloading.
 */
function crmLeadsEmitAjaxRow(mysqli $conn, int $leadId, array $destinationLookup, array $assignUserLookup, array $leadStageOptions): void
{
    header('Content-Type: application/json; charset=utf-8');
    $leadRows = [];
    if ($leadId > 0) {
        $res = $conn->query('SELECT * FROM crm_leads WHERE `id` = ' . $leadId . ' AND ' . crmLeadActiveWhereSql() . ' LIMIT 1');
        if ($res && ($row = $res->fetch_assoc())) {
            $leadRows[] = crmLeadsFormatRow($row, $destinationLookup);
        }
    }
    if ($leadRows !== []) {
        crmLeadsAttachQuotationLines($conn, $leadRows);
        crmLeadsEnrichDisplayFromQuotations($conn, $leadRows);
        crmLeadsResolveMissingQuotationActions($conn, $leadRows);
        crmLeadsAttachBookingStatus($conn, $leadRows);
        crmLeadsSyncFeatureStages($conn, $leadRows);
    }

    $html = '';
    if ($leadRows !== []) {
        $lead = $leadRows[0];
        ob_start();
        include __DIR__ . '/includes/lead_list_row.php';
        $html = (string) ob_get_clean();
    }

    $total = 0;
    $countRes = $conn->query('SELECT COUNT(*) AS c FROM crm_leads WHERE ' . crmLeadActiveWhereSql());
    if ($countRes) {
        $total = (int) ($countRes->fetch_assoc()['c'] ?? 0);
    }

    echo json_encode([
        'success' => $html !== '',
        'html' => $html,
        'total' => $total,
        'lead_id' => $leadId,
    ]);
    exit;
}

$hasLeadsTable = false;
$tableCheck = $conn->query("SHOW TABLES LIKE 'crm_leads'");
if ($tableCheck && $tableCheck->num_rows > 0) {
    $hasLeadsTable = true;
}

$ajaxLeadRowId = (int) ($_GET['ajax_row'] ?? 0);
if ($ajaxLeadRowId > 0 && $hasLeadsTable) {
    crmLeadsEmitAjaxRow($conn, $ajaxLeadRowId, $destinationLookup, $assignUserLookup, $leadStageOptions);
}

if ($hasLeadsTable) {
    $activeWhere = crmLeadActiveWhereSql();
    $listWhere = $activeWhere . crmFinancialYearWhereSql($fyFilter) . crmLeadsSearchWhereSql($conn, $searchFilter) . crmLeadsStageWhereSql($stageFilter) . crmLeadsExcludeConfirmedToursSql($conn);
    $countRes = $conn->query('SELECT COUNT(*) AS c FROM crm_leads WHERE ' . $listWhere);
    if ($countRes) {
        $totalLeads = (int) ($countRes->fetch_assoc()['c'] ?? 0);
    }

    if ($highlightLeadId > 0 && !isset($_GET['page'])) {
        $highlightStmt = $conn->prepare('SELECT `id` FROM `crm_leads` WHERE `id` = ? AND ' . $listWhere . ' LIMIT 1');
        if ($highlightStmt) {
            $highlightStmt->bind_param('i', $highlightLeadId);
            $highlightStmt->execute();
            $highlightRes = $highlightStmt->get_result();
            $highlightFound = $highlightRes ? $highlightRes->fetch_assoc() : null;
            $highlightStmt->close();
            if ($highlightFound) {
                $rankRes = $conn->query('SELECT COUNT(*) AS c FROM `crm_leads` WHERE ' . $listWhere . ' AND `id` > ' . (int) $highlightLeadId);
                $ahead = $rankRes ? (int) ($rankRes->fetch_assoc()['c'] ?? 0) : 0;
                $listPage = (int) floor($ahead / $perPage) + 1;
            }
        }
    }

    $totalPages = max(1, (int) ceil($totalLeads / $perPage));
    if ($listPage > $totalPages) {
        $listPage = $totalPages;
    }
    $offset = ($listPage - 1) * $perPage;

    $res = $conn->query('SELECT * FROM crm_leads WHERE ' . $listWhere . ' ORDER BY id DESC LIMIT ' . (int) $offset . ', ' . (int) $perPage);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $leadRows[] = crmLeadsFormatRow($row, $destinationLookup);
        }
    }
}

crmLeadsAttachQuotationLines($conn, $leadRows);
crmLeadsEnrichDisplayFromQuotations($conn, $leadRows);
crmLeadsResolveMissingQuotationActions($conn, $leadRows);
crmLeadsAttachBookingStatus($conn, $leadRows);
crmLeadsSyncFeatureStages($conn, $leadRows);

if ($hasLeadsTable) {
    $stageCountWhere = crmLeadActiveWhereSql() . crmFinancialYearWhereSql($fyFilter) . crmLeadsSearchWhereSql($conn, $searchFilter) . crmLeadsExcludeConfirmedToursSql($conn);
    $stageCountRes = $conn->query('SELECT `stage`, COUNT(*) AS c FROM `crm_leads` WHERE ' . $stageCountWhere . ' GROUP BY `stage`');
    if ($stageCountRes) {
        while ($stageCountRow = $stageCountRes->fetch_assoc()) {
            $stageCountKey = crmLeadNormalizeStage((string) ($stageCountRow['stage'] ?? ''));
            $leadStageCounts[$stageCountKey] = (int) ($leadStageCounts[$stageCountKey] ?? 0) + (int) ($stageCountRow['c'] ?? 0);
        }
    }
}

$deletedLeadsCount = $hasLeadsTable ? crmLeadsDeletedCount($conn) : 0;
$leadsAdminId = isset($_SESSION['id']) ? (int) $_SESSION['id'] : 0;
$leadsColumnVisibility = crmLeadsLoadColumnVisibility($conn, $leadsAdminId);


require_once __DIR__ . '/includes/lead_intake_fields.php';
require_once __DIR__ . '/includes/lead_intake_db.php';
crmEnsureLeadIntakeTables($conn);

$sendLinkDefaultFields = crmLeadIntakeSendLinkDefaultFields();

$sendLinkCompanyName = 'Multi Zone Travels';
$whatsappApiStatus = crmWhatsappPublicStatus();

$pendingIntakeCount = 0;
$pcRes = $conn->query("SELECT COUNT(*) AS c FROM `crm_lead_intake_submissions` WHERE `status` = 'pending'");
if ($pcRes) {
    $pendingIntakeCount = (int) ($pcRes->fetch_assoc()['c'] ?? 0);
}

mailSeedSmtpMasterFromLegacy($conn);
$mailSenders = mailListSmtpMaster($conn, true);
$qMailFromName = trim((string) ($mailSenders[0]['from_name'] ?? ($_SESSION['name'] ?? 'CRM Admin')));
$qMailFromEmail = trim((string) ($mailSenders[0]['from_email'] ?? ''));
$qMailSubject = '';
$qSupplierMailCatalog = crmSuppliersMailCatalog($conn);
$qDestinationNameToId = [];
foreach ($destinationLookup as $destId => $destName) {
    $key = strtolower(trim((string) $destName));
    if ($key !== '') {
        $qDestinationNameToId[$key] = (int) $destId;
    }
}
?>
<!DOCTYPE html>
<html>

<head>
    <meta charset="utf-8">
    <base href="../">
    <title>Leads</title>
    <?php include __DIR__ . '/../includes/header-links.php'; ?>
    <link rel="stylesheet" href="plugins/sweetalert2/sweetalert2.min.css">
    <link rel="stylesheet" href="crm/assets/quotation_supplier_mail.css?v=5">
    <link rel="stylesheet" href="crm/assets/quotation_share.css?v=1">
    <style>
        .swal2-popup.leads-swal-popup {
            width: 22rem !important;
            max-width: calc(100vw - 2rem) !important;
            padding: 1.25rem 1.15rem 1.05rem !important;
            border-radius: 12px !important;
            font-size: 0.92rem !important;
            display: flex !important;
            flex-direction: column !important;
            align-items: center !important;
            overflow: hidden !important;
        }

        /* Keep SA2 success/error icon geometry intact; scale the whole icon instead. */
        .swal2-popup.leads-swal-popup .swal2-icon {
            margin: 0.1rem auto 0.75rem !important;
            position: relative !important;
            flex-shrink: 0 !important;
        }

        .swal2-popup.leads-swal-popup .swal2-icon.swal2-success,
        .swal2-popup.leads-swal-popup .swal2-icon.swal2-error,
        .swal2-popup.leads-swal-popup .swal2-icon.swal2-warning,
        .swal2-popup.leads-swal-popup .swal2-icon.swal2-info,
        .swal2-popup.leads-swal-popup .swal2-icon.swal2-question {
            transform: scale(0.72);
            transform-origin: center center;
            margin-bottom: 0.15rem !important;
        }

        .swal2-popup.leads-swal-popup .swal2-icon.swal2-success [class^='swal2-success-circular-line'],
        .swal2-popup.leads-swal-popup .swal2-icon.swal2-success .swal2-success-fix-tip,
        .swal2-popup.leads-swal-popup .swal2-icon.swal2-success .swal2-success-fix-long {
            background-color: #fff !important;
        }

        .swal2-popup.leads-swal-popup .leads-swal-trash-icon,
        .swal2-popup.leads-swal-popup .leads-swal-custom-icon.leads-swal-trash-icon {
            width: 3.25rem !important;
            height: 3.25rem !important;
            margin: 0.1rem auto 0.7rem !important;
            border-width: 3px !important;
            border-color: #fecaca !important;
            color: #dc2626 !important;
            font-size: 1.35rem !important;
            display: flex !important;
            align-items: center !important;
            justify-content: center !important;
        }

        .swal2-popup.leads-swal-popup .swal2-title {
            font-size: 1.05rem !important;
            padding: 0 !important;
            margin: 0 0 0.35rem !important;
            line-height: 1.35 !important;
            text-align: center !important;
            max-width: 100%;
            position: relative;
            z-index: 2;
        }

        .swal2-popup.leads-swal-popup .swal2-html-container {
            font-size: 0.88rem !important;
            margin: 0 0 0.9rem !important;
            padding: 0 !important;
            line-height: 1.45 !important;
            text-align: center !important;
            max-width: 100%;
            overflow: visible !important;
            position: relative;
            z-index: 2;
        }

        .swal2-popup.leads-swal-popup .swal2-actions {
            margin: 0.2rem auto 0 !important;
            gap: 0.45rem;
            justify-content: center !important;
            width: 100%;
            position: relative;
            z-index: 2;
        }

        .swal2-popup.leads-swal-popup .swal2-styled {
            font-size: 0.86rem !important;
            padding: 0.45rem 0.95rem !important;
            margin: 0 !important;
            border-radius: 8px !important;
        }

        .crm-leads-ui .content-wrapper>.content {
            background: #f4f6f9;
            padding: 0.75rem 0.5rem 0.5rem;
            overflow-x: hidden;
            overflow-y: visible;
        }

        .crm-leads-ui .content-wrapper {
            min-height: calc(100vh - 3.5rem);
            overflow-x: hidden;
            overflow-y: visible;
        }

        .crm-leads-ui .content-wrapper > .content > .container-fluid {
            width: 100%;
            max-width: 100%;
            padding-left: 0.5rem;
            padding-right: 0.5rem;
            padding-bottom: 0.5rem;
            overflow-x: hidden;
        }

        .crm-leads-ui {
            --ld-border: #e5e7eb;
            --ld-border-light: #eef2f7;
            --ld-text: #374151;
            --ld-text-muted: #9ca3af;
            --ld-text-strong: #111827;
            --ld-accent: #e53935;
            --ld-accent-soft: #ffebee;
        }

        .crm-leads-ui .page-title-row {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 1rem;
            flex-wrap: wrap;
            gap: 1rem;
            flex-shrink: 0;
        }

        .crm-leads-ui .page-title-copy {
            min-width: 0;
        }

        .crm-leads-ui .page-title {
            font-size: 1.75rem;
            font-weight: 700;
            color: #111827;
            margin: 0 0 0.2rem;
            line-height: 1.2;
        }

        .crm-leads-ui .page-subtitle {
            margin: 0;
            font-size: 0.92rem;
            color: #6b7280;
            line-height: 1.45;
        }

        .crm-leads-ui .page-title-actions {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: flex-end;
            gap: 0.55rem;
            margin-left: auto;
            overflow: visible;
            padding-top: 0.35rem;
            padding-right: 0.35rem;
        }

        .crm-leads-ui .page-title-actions .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
            border-radius: 8px;
            height: 38px;
            padding: 0 0.95rem;
            font-size: 0.84rem;
            white-space: nowrap;
        }

        .crm-leads-ui .page-title-actions .btn-outline-leads {
            background: #fff;
            border: 1px solid #d1d5db;
            color: #374151;
        }

        .crm-leads-ui .page-title-actions .btn-outline-leads:hover,
        .crm-leads-ui .page-title-actions .btn-outline-leads:focus {
            background: #f9fafb;
            border-color: #9ca3af;
            color: #111827;
        }

        .crm-leads-ui .page-title-actions .btn-icon-square {
            width: 38px;
            min-width: 38px;
            max-width: 38px;
            height: 38px;
            padding: 0;
            flex: 0 0 38px;
        }

        .crm-leads-ui .page-title-actions .btn-icon-square .mr-1 {
            margin-right: 0 !important;
        }

        .crm-leads-ui table.crm-leads-table .is-col-hidden,
        .crm-leads-ui table.crm-leads-table[data-col-lead="0"] .col-ld-lead,
        .crm-leads-ui table.crm-leads-table[data-col-guest="0"] .col-ld-guest,
        .crm-leads-ui table.crm-leads-table[data-col-dest="0"] .col-ld-dest,
        .crm-leads-ui table.crm-leads-table[data-col-date="0"] .col-ld-date,
        .crm-leads-ui table.crm-leads-table[data-col-services="0"] .col-ld-services,
        .crm-leads-ui table.crm-leads-table[data-col-services="0"] .col-services,
        .crm-leads-ui table.crm-leads-table[data-col-source="0"] .col-ld-source,
        .crm-leads-ui table.crm-leads-table[data-col-assign="0"] .col-ld-assign,
        .crm-leads-ui table.crm-leads-table[data-col-stage="0"] .col-ld-stage,
        .crm-leads-ui table.crm-leads-table[data-col-stage="0"] .col-stage,
        .crm-leads-ui table.crm-leads-table[data-col-booking="0"] .col-ld-booking,
        .crm-leads-ui table.crm-leads-table[data-col-actions="0"] .col-actions {
            display: none !important;
        }

        .crm-leads-ui table.crm-leads-table[data-col-lead="1"] .col-ld-lead,
        .crm-leads-ui table.crm-leads-table[data-col-guest="1"] .col-ld-guest,
        .crm-leads-ui table.crm-leads-table[data-col-dest="1"] .col-ld-dest,
        .crm-leads-ui table.crm-leads-table[data-col-date="1"] .col-ld-date,
        .crm-leads-ui table.crm-leads-table[data-col-services="1"] .col-ld-services,
        .crm-leads-ui table.crm-leads-table[data-col-services="1"] .col-services,
        .crm-leads-ui table.crm-leads-table[data-col-source="1"] .col-ld-source,
        .crm-leads-ui table.crm-leads-table[data-col-assign="1"] .col-ld-assign,
        .crm-leads-ui table.crm-leads-table[data-col-stage="1"] .col-ld-stage,
        .crm-leads-ui table.crm-leads-table[data-col-stage="1"] .col-stage,
        .crm-leads-ui table.crm-leads-table[data-col-booking="1"] .col-ld-booking,
        .crm-leads-ui table.crm-leads-table[data-col-actions="1"] .col-actions {
            display: table-cell !important;
        }

        #leadsColumnSettingsModal .leads-col-settings-hint {
            font-size: 0.875rem;
            color: #6b7280;
            line-height: 1.45;
        }

        #leadsColumnSettingsModal .leads-col-settings-list {
            display: flex;
            flex-direction: column;
            gap: 0.35rem;
        }

        #leadsColumnSettingsModal .leads-col-settings-item {
            display: flex;
            align-items: center;
            gap: 0.65rem;
            margin: 0;
            padding: 0.65rem 0.75rem;
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            background: #fff;
            cursor: pointer;
            user-select: none;
            transition: border-color 0.15s ease, background 0.15s ease;
        }

        #leadsColumnSettingsModal .leads-col-settings-item:hover {
            border-color: #cbd5e1;
            background: #f8fafc;
        }

        #leadsColumnSettingsModal .leads-col-settings-item.is-locked {
            opacity: 0.72;
            cursor: default;
            background: #f9fafb;
        }

        #leadsColumnSettingsModal .leads-col-settings-item input[type="checkbox"] {
            width: 16px;
            height: 16px;
            margin: 0;
            flex: 0 0 auto;
            cursor: pointer;
            accent-color: #2563eb;
        }

        #leadsColumnSettingsModal .leads-col-settings-item.is-locked input[type="checkbox"] {
            cursor: not-allowed;
        }

        #leadsColumnSettingsModal .leads-col-settings-label {
            font-size: 0.9rem;
            font-weight: 600;
            color: #111827;
            line-height: 1.3;
        }

        #leadsColumnSettingsModal .leads-col-settings-lock {
            margin-left: auto;
            font-size: 0.72rem;
            font-weight: 600;
            color: #94a3b8;
            text-transform: uppercase;
            letter-spacing: 0.03em;
        }

        #leadsColumnSettingsModal .leads-col-settings-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
            margin-top: 0.85rem;
        }

        #leadsColumnSettingsModal .leads-col-settings-actions .btn {
            flex: 1 1 auto;
        }

        .crm-leads-ui .leads-create-btn.btn-danger {
            background: #e11d2e;
            border-color: #e11d2e;
            color: #fff;
        }

        .crm-leads-ui .leads-create-btn.btn-danger:hover,
        .crm-leads-ui .leads-create-btn.btn-danger:focus {
            background: #c81a28;
            border-color: #c81a28;
            color: #fff;
        }

        .crm-leads-ui .page-title-actions .leads-confirmed-tours-btn {
            background: #15803d;
            border: 1px solid #15803d;
            color: #fff;
            box-shadow: 0 1px 2px rgba(21, 128, 61, 0.18);
        }

        .crm-leads-ui .page-title-actions .leads-confirmed-tours-btn:hover,
        .crm-leads-ui .page-title-actions .leads-confirmed-tours-btn:focus {
            background: #166534;
            border-color: #166534;
            color: #fff;
        }

        .crm-leads-ui .page-title-actions .leads-confirmed-tours-btn i {
            margin-right: 0.35rem;
        }

        @media (max-width: 575.98px) {
            .crm-leads-ui .page-title-actions {
                width: 100%;
                justify-content: flex-start;
            }

            .crm-leads-ui .page-title-actions .leads-confirmed-tours-btn {
                flex: 0 1 auto;
                max-width: 100%;
                padding: 0 0.7rem;
            }
        }

        .crm-leads-ui .breadcrumbs {
            font-size: calc(0.875rem + 1px);
            color: #007bff;
        }

        .crm-leads-ui .breadcrumbs a {
            color: #007bff;
        }

        .crm-leads-ui .content-header { display: none; }

        .crm-leads-ui .leads-panel {
            background: #fff;
            border-radius: 10px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.06);
            border: 1px solid var(--ld-border);
            overflow: hidden;
            width: 100%;
            max-width: 100%;
            display: flex;
            flex-direction: column;
            min-height: 0;
        }

        .crm-leads-ui .leads-panel-head,
        .crm-leads-ui .filter-bar,
        .crm-leads-ui .pagination-bar {
            flex-shrink: 0;
        }

        .crm-leads-ui .leads-panel-head {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: flex-end;
            gap: 0.5rem;
            padding: 0.65rem 1rem;
            border-bottom: 1px solid var(--ld-border);
            background: #fafbfc;
        }

        .crm-leads-ui .leads-panel-head h2 { display: none; }

        .crm-leads-ui .leads-panel-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
        }

        .crm-leads-ui .btn-wizard,
        .crm-leads-ui .btn-logs {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            color: #475569;
            font-weight: 600;
            padding: 0.35rem 0.75rem;
            border-radius: 6px;
            font-size: calc(0.78rem + 1px);
            transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
        }

        .crm-leads-ui .btn-wizard:hover,
        .crm-leads-ui .btn-logs:hover {
            background: #eff6ff;
            border-color: #bfdbfe;
            color: #1d4ed8;
        }

        .crm-leads-ui .filter-bar {
            padding: 0.85rem 1rem;
            border-bottom: 1px solid var(--ld-border);
            display: flex;
            flex-wrap: wrap;
            gap: 0.65rem;
            align-items: center;
            background: #fff;
        }

        .crm-leads-ui .leads-stage-filters {
            display: flex;
            align-items: center;
            gap: 0.4rem;
            flex: 0 1 auto;
            min-width: 0;
        }

        .crm-leads-ui .leads-stage-btn {
            height: 38px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.4rem;
            padding: 0 0.45rem 0 0.7rem;
            border-radius: 8px;
            border: 1px solid transparent;
            background: #f8fafc;
            color: #334155;
            font-weight: 700;
            font-size: 0.78rem;
            line-height: 1;
            white-space: nowrap;
            cursor: pointer;
            flex: 0 0 auto;
            transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease, box-shadow 0.15s ease;
        }

        .crm-leads-ui .leads-stage-btn:focus {
            outline: none;
        }

        .crm-leads-ui .leads-stage-count {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 1.25rem;
            height: 1.25rem;
            padding: 0 0.35rem;
            border-radius: 999px;
            background: #64748b;
            color: #fff;
            font-size: 0.68rem;
            font-weight: 700;
            line-height: 1;
        }

        .crm-leads-ui .leads-stage-btn.stage-all {
            background: #f1f5f9;
            border-color: #cbd5e1;
            color: #334155;
        }

        .crm-leads-ui .leads-stage-btn.stage-all .leads-stage-count {
            background: #475569;
            color: #fff;
        }

        .crm-leads-ui .leads-stage-btn.stage-new_lead {
            background: #e3f2fd;
            border-color: #90caf9;
            color: #1565c0;
        }

        .crm-leads-ui .leads-stage-btn.stage-new_lead .leads-stage-count {
            background: #1e88e5;
            color: #fff;
        }

        .crm-leads-ui .leads-stage-btn.stage-quoted {
            background: #fff3e0;
            border-color: #ffcc80;
            color: #e65100;
        }

        .crm-leads-ui .leads-stage-btn.stage-quoted .leads-stage-count {
            background: #fb8c00;
            color: #fff;
        }

        .crm-leads-ui .leads-stage-btn.stage-confirmed {
            background: #e8f5e9;
            border-color: #a5d6a7;
            color: #2e7d32;
        }

        .crm-leads-ui .leads-stage-btn.stage-confirmed .leads-stage-count {
            background: #43a047;
            color: #fff;
        }

        .crm-leads-ui .leads-stage-btn.stage-lost {
            background: #f5f5f5;
            border-color: #e0e0e0;
            color: #616161;
        }

        .crm-leads-ui .leads-stage-btn.stage-lost .leads-stage-count {
            background: #757575;
            color: #fff;
        }

        .crm-leads-ui .leads-stage-btn.stage-all.is-active {
            background: #334155;
            border-color: #1e293b;
            color: #fff;
            box-shadow: 0 0 0 3px rgba(51, 65, 85, 0.22);
        }

        .crm-leads-ui .leads-stage-btn.stage-new_lead.is-active {
            background: #1e88e5;
            border-color: #1565c0;
            color: #fff;
            box-shadow: 0 0 0 3px rgba(30, 136, 229, 0.28);
        }

        .crm-leads-ui .leads-stage-btn.stage-quoted.is-active {
            background: #fb8c00;
            border-color: #e65100;
            color: #fff;
            box-shadow: 0 0 0 3px rgba(251, 140, 0, 0.28);
        }

        .crm-leads-ui .leads-stage-btn.stage-confirmed.is-active {
            background: #43a047;
            border-color: #2e7d32;
            color: #fff;
            box-shadow: 0 0 0 3px rgba(67, 160, 71, 0.28);
        }

        .crm-leads-ui .leads-stage-btn.stage-lost.is-active {
            background: #616161;
            border-color: #424242;
            color: #fff;
            box-shadow: 0 0 0 3px rgba(97, 97, 97, 0.28);
        }

        .crm-leads-ui .leads-stage-btn.is-active .leads-stage-count {
            background: #fff;
        }

        .crm-leads-ui .leads-stage-btn.stage-all.is-active .leads-stage-count {
            color: #334155;
        }

        .crm-leads-ui .leads-stage-btn.stage-new_lead.is-active .leads-stage-count {
            color: #1e88e5;
        }

        .crm-leads-ui .leads-stage-btn.stage-quoted.is-active .leads-stage-count {
            color: #e65100;
        }

        .crm-leads-ui .leads-stage-btn.stage-confirmed.is-active .leads-stage-count {
            color: #2e7d32;
        }

        .crm-leads-ui .leads-stage-btn.stage-lost.is-active .leads-stage-count {
            color: #424242;
        }

        .crm-leads-ui .filter-bar .search-wrap {
            flex: 1 1 280px;
            min-width: 220px;
            position: relative;
        }

        .crm-leads-ui .filter-bar .search-wrap i {
            position: absolute;
            left: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: #94a3b8;
            font-size: calc(0.88rem + 1px);
        }

        .crm-leads-ui .filter-bar .search-wrap input {
            padding-left: 2.35rem;
            border-radius: 6px;
            border: 1px solid var(--ld-border-light);
            height: 38px;
            font-size: calc(0.84rem + 1px);
            background: #fff;
            color: var(--ld-text);
        }

        .crm-leads-ui .filter-bar .search-wrap input:focus {
            border-color: #93c5fd;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.12);
        }

        .crm-leads-ui .filter-bar select.form-control {
            min-width: 120px;
            height: 38px;
            border-radius: 6px;
            border: 1px solid var(--ld-border-light);
            padding: 0 0.55rem;
            background: #fff;
            font-size: calc(0.82rem + 1px);
            color: var(--ld-text-muted);
        }

        .crm-leads-ui .filter-bar-actions {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.5rem;
            margin-left: auto;
        }

        .crm-leads-ui .filter-bar-actions .btn {
            height: 38px;
            display: inline-flex;
            align-items: center;
            white-space: nowrap;
            font-weight: 600;
            border-radius: 6px;
            transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease, box-shadow 0.15s ease;
        }

        .crm-leads-ui .filter-bar-actions .btn-success {
            background: #ecfdf5;
            border: 1px solid #6ee7b7;
            color: #047857;
        }

        .crm-leads-ui .filter-bar-actions .btn-success:hover,
        .crm-leads-ui .filter-bar-actions .btn-success:focus {
            background: #d1fae5;
            border-color: #34d399;
            color: #065f46;
            box-shadow: 0 1px 2px rgba(16, 185, 129, 0.12);
        }

        .crm-leads-ui .filter-bar-actions .btn-outline-primary {
            background: #eff6ff;
            border: 1px solid #93c5fd;
            color: #1d4ed8;
        }

        .crm-leads-ui .filter-bar-actions .btn-outline-primary:hover,
        .crm-leads-ui .filter-bar-actions .btn-outline-primary:focus {
            background: #dbeafe;
            border-color: #60a5fa;
            color: #1e40af;
            box-shadow: 0 1px 2px rgba(59, 130, 246, 0.12);
        }

        .crm-leads-ui .filter-bar-actions .btn-warning {
            background: #fffbeb;
            border: 1px solid #fcd34d;
            color: #b45309;
        }

        .crm-leads-ui .filter-bar-actions .btn-warning:hover,
        .crm-leads-ui .filter-bar-actions .btn-warning:focus {
            background: #fef3c7;
            border-color: #fbbf24;
            color: #92400e;
            box-shadow: 0 1px 2px rgba(245, 158, 11, 0.12);
        }

        .crm-leads-ui .filter-bar-actions .btn-outline-secondary {
            background: #f8fafc;
            border: 1px solid #cbd5e1;
            color: #64748b;
        }

        .crm-leads-ui .filter-bar-actions .btn-outline-secondary:hover,
        .crm-leads-ui .filter-bar-actions .btn-outline-secondary:focus {
            background: #f1f5f9;
            border-color: #94a3b8;
            color: #475569;
            box-shadow: 0 1px 2px rgba(100, 116, 139, 0.1);
        }

        .crm-leads-ui .leads-trash-wrap {
            position: relative;
            display: inline-flex;
            flex-shrink: 0;
            overflow: visible;
        }

        .crm-leads-ui .page-title-actions .leads-trash-btn {
            position: relative;
            overflow: visible;
        }

        .crm-leads-ui .leads-trash-wrap .trash-count-badge {
            position: absolute;
            top: -5px;
            right: -5px;
            z-index: 2;
            margin: 0;
            min-width: 1.15rem;
            height: 1.15rem;
            padding: 0 0.28rem;
            border-radius: 999px;
            font-size: 0.65rem;
            line-height: 1.15rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            pointer-events: none;
            box-shadow: 0 0 0 2px #f4f6f9;
        }

        .crm-leads-ui .btn-query-add {
            height: 38px;
            padding: 0 0.95rem;
            border-radius: 6px;
            border: 1px solid #6ee7b7;
            background: #ecfdf5;
            color: #047857;
            font-weight: 700;
            font-size: calc(0.84rem + 1px);
            white-space: nowrap;
            transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
        }

        .crm-leads-ui .btn-query-add:hover {
            background: #d1fae5;
            border-color: #34d399;
            color: #065f46;
        }

        .crm-leads-ui .filter-bar-tools {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            margin-left: auto;
        }

        .crm-leads-ui .filter-checks {
            display: flex;
            align-items: center;
            gap: 0.85rem;
        }

        .crm-leads-ui .filter-checks label {
            margin: 0;
            font-weight: 500;
            color: var(--ld-text-muted);
            display: flex;
            align-items: center;
            gap: 0.35rem;
            cursor: pointer;
            font-size: calc(0.8rem + 1px);
        }

        .crm-leads-ui .table-wrap {
            flex: 1 1 auto;
            min-height: 14rem;
            max-height: var(--ld-table-pane-max, calc(100dvh - 22rem));
            max-width: 100%;
            width: 100%;
            overflow-x: hidden;
            overflow-y: auto;
            background: #fff;
            border-top: 1px solid var(--ld-border);
            scrollbar-width: thin;
            scrollbar-color: #475569 #e5e7eb;
            -webkit-overflow-scrolling: touch;
            box-sizing: border-box;
        }

        .crm-leads-ui .table-wrap::-webkit-scrollbar {
            width: 10px;
            height: 0;
        }

        .crm-leads-ui .table-wrap::-webkit-scrollbar-thumb {
            background: #475569;
            border-radius: 999px;
            border: 2px solid #e5e7eb;
        }

        .crm-leads-ui .table-wrap::-webkit-scrollbar-thumb:hover {
            background: #334155;
        }

        .crm-leads-ui .table-wrap::-webkit-scrollbar-track {
            background: #e5e7eb;
        }

        .crm-leads-ui .table-wrap::-webkit-scrollbar-corner {
            background: #e5e7eb;
        }

        .crm-leads-ui table.crm-leads-table {
            width: 100% !important;
            min-width: 0 !important;
            max-width: 100% !important;
            table-layout: fixed;
            border-collapse: collapse;
            font-size: calc(0.8125rem + 1px);
            border: 1px solid var(--ld-border);
            background: #fff;
            box-sizing: border-box;
        }

        .crm-leads-ui table.crm-leads-table thead th {
            background: #fff;
            color: #6b7280;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            padding: 0.85rem 0.75rem;
            border: none;
            border-bottom: 1px solid var(--ld-border);
            border-right: none;
            white-space: nowrap;
            vertical-align: middle;
            font-size: calc(0.72rem + 1px);
            position: sticky;
            top: 0;
            z-index: 2;
            box-shadow: inset 0 -1px 0 var(--ld-border);
            user-select: none;
        }

        .crm-leads-ui table.crm-leads-table thead th .ld-th-label {
            display: inline-block;
            max-width: calc(100% - 6px);
            overflow: hidden;
            text-overflow: ellipsis;
            vertical-align: middle;
        }

        .crm-leads-ui table.crm-leads-table thead th .ld-col-resizer {
            position: absolute;
            top: 0;
            right: -3px;
            width: 8px;
            height: 100%;
            cursor: col-resize;
            z-index: 4;
            touch-action: none;
        }

        .crm-leads-ui table.crm-leads-table thead th .ld-col-resizer::after {
            content: '';
            position: absolute;
            top: 20%;
            bottom: 20%;
            left: 3px;
            width: 2px;
            border-radius: 2px;
            background: transparent;
            transition: background-color 0.12s ease;
        }

        .crm-leads-ui table.crm-leads-table thead th:hover .ld-col-resizer::after,
        .crm-leads-ui table.crm-leads-table thead th .ld-col-resizer:hover::after,
        .crm-leads-ui table.crm-leads-table.is-col-resizing thead th .ld-col-resizer.is-active::after {
            background: #94a3b8;
        }

        .crm-leads-ui table.crm-leads-table.is-col-resizing,
        .crm-leads-ui table.crm-leads-table.is-col-resizing * {
            cursor: col-resize !important;
            user-select: none !important;
        }

        .crm-leads-ui table.crm-leads-table thead th:last-child {
            border-right: none;
        }

        .crm-leads-ui table.crm-leads-table tbody td {
            padding: 0.35rem 0.75rem;
            vertical-align: middle;
            border-top: 1px solid #f3f4f6;
            border-right: none;
            line-height: 1.35;
            color: var(--ld-text);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            background: #fff;
            max-width: 0;
            position: relative;
            z-index: 0;
        }

        .crm-leads-ui table.crm-leads-table tbody td:last-child {
            border-right: none;
        }

        .crm-leads-ui table.crm-leads-table tbody tr:last-child td {
            border-bottom: 1px solid var(--ld-border);
        }

        .crm-leads-ui table.crm-leads-table thead th.col-ld-assign,
        .crm-leads-ui table.crm-leads-table thead th.col-ld-date,
        .crm-leads-ui table.crm-leads-table thead th.col-ld-services,
        .crm-leads-ui table.crm-leads-table thead th.col-ld-stage,
        .crm-leads-ui table.crm-leads-table thead th.col-ld-booking,
        .crm-leads-ui table.crm-leads-table tbody td.col-ld-assign,
        .crm-leads-ui table.crm-leads-table tbody td.col-ld-date,
        .crm-leads-ui table.crm-leads-table tbody td.col-ld-services,
        .crm-leads-ui table.crm-leads-table tbody td.col-ld-stage,
        .crm-leads-ui table.crm-leads-table tbody td.col-ld-booking {
            text-align: center;
            vertical-align: middle;
        }

        .crm-leads-ui table.crm-leads-table tbody td.col-ld-dest {
            text-align: left;
            vertical-align: middle;
            overflow: hidden;
        }

        .crm-leads-ui table.crm-leads-table tbody td.col-actions {
            text-align: center;
            vertical-align: middle;
            overflow: visible;
        }

        .crm-leads-ui table.crm-leads-table thead th.col-actions,
        .crm-leads-ui table.crm-leads-table tbody td.col-actions {
            white-space: nowrap;
            text-align: center;
        }

        .crm-leads-ui table.crm-leads-table tbody td.col-ld-services,
        .crm-leads-ui table.crm-leads-table tbody td.col-services {
            overflow: hidden;
            position: relative;
        }

        .crm-leads-ui table.crm-leads-table tbody td.col-ld-stage,
        .crm-leads-ui table.crm-leads-table tbody td.col-stage {
            overflow: hidden;
        }

        .crm-leads-ui table.crm-leads-table thead th.col-ld-lead,
        .crm-leads-ui table.crm-leads-table tbody td.col-ld-lead,
        .crm-leads-ui table.crm-leads-table thead th.col-ld-guest,
        .crm-leads-ui table.crm-leads-table tbody td.col-ld-guest,
        .crm-leads-ui table.crm-leads-table thead th.col-ld-dest,
        .crm-leads-ui table.crm-leads-table tbody td.col-ld-dest,
        .crm-leads-ui table.crm-leads-table thead th.col-ld-source,
        .crm-leads-ui table.crm-leads-table tbody td.col-ld-source,
        .crm-leads-ui table.crm-leads-table thead th.col-ld-services,
        .crm-leads-ui table.crm-leads-table tbody td.col-ld-services,
        .crm-leads-ui table.crm-leads-table thead th.col-ld-stage,
        .crm-leads-ui table.crm-leads-table tbody td.col-ld-stage,
        .crm-leads-ui table.crm-leads-table thead th.col-ld-date,
        .crm-leads-ui table.crm-leads-table tbody td.col-ld-date,
        .crm-leads-ui table.crm-leads-table thead th.col-ld-assign,
        .crm-leads-ui table.crm-leads-table tbody td.col-ld-assign {
            width: auto;
        }

        .crm-leads-ui table.crm-leads-table thead th.col-ld-booking,
        .crm-leads-ui table.crm-leads-table tbody td.col-ld-booking {
            width: auto;
            min-width: 7.5rem !important;
            max-width: none !important;
            padding-left: 0.35rem;
            padding-right: 0.35rem;
            white-space: normal !important;
        }

        .crm-leads-ui table.crm-leads-table thead th.col-ld-stage,
        .crm-leads-ui table.crm-leads-table tbody td.col-ld-stage,
        .crm-leads-ui table.crm-leads-table tbody td.col-stage {
            padding-left: 0.35rem;
            padding-right: 0.35rem;
        }

        .crm-leads-ui .lead-stage-select {
            width: auto;
            max-width: 100%;
            padding-left: 0.55rem;
            padding-right: 0.55rem;
        }

        .crm-leads-ui table.crm-leads-table thead th.col-ld-booking .ld-th-label {
            display: block;
            white-space: nowrap;
            line-height: 1.15;
            margin: 0 auto;
        }

        .crm-leads-ui table.crm-leads-table thead th.col-actions,
        .crm-leads-ui table.crm-leads-table tbody td.col-actions {
            /* Fit up to 5 fixed 28px action buttons + gaps + cell padding */
            width: 11.25rem !important;
            min-width: 11.25rem !important;
            max-width: none !important;
            padding-left: 0.35rem;
            padding-right: 0.45rem;
            white-space: nowrap;
            text-align: center;
            box-sizing: border-box;
        }

        .crm-leads-ui table.crm-leads-table thead th.col-ld-assign,
        .crm-leads-ui table.crm-leads-table tbody td.col-ld-assign {
            text-align: center;
        }

        @media (max-width: 1399.98px) {
            .crm-leads-ui table.crm-leads-table .col-ld-source,
            .crm-leads-ui table.crm-leads-table .col-ld-date {
                display: none;
            }
        }

        @media (max-width: 1199.98px) {
            .crm-leads-ui table.crm-leads-table .col-ld-assign,
            .crm-leads-ui table.crm-leads-table .col-ld-services {
                display: none;
            }
        }

        @media (max-width: 991.98px) {
            .crm-leads-ui table.crm-leads-table .col-ld-dest,
            .crm-leads-ui table.crm-leads-table .col-ld-stage {
                display: none;
            }

            .crm-leads-ui .lead-id-meta {
                display: none;
            }

            .crm-leads-ui table.crm-leads-table thead th.col-ld-lead,
            .crm-leads-ui table.crm-leads-table tbody td.col-ld-lead,
            .crm-leads-ui table.crm-leads-table thead th.col-ld-guest,
            .crm-leads-ui table.crm-leads-table tbody td.col-ld-guest {
                width: auto;
            }
        }

        @media (max-width: 575.98px) {
            .crm-leads-ui table.crm-leads-table thead th.col-actions,
            .crm-leads-ui table.crm-leads-table tbody td.col-actions {
                /* Width controlled by JS fit — keep content from forcing scroll */
                max-width: none;
            }
        }

        @media (max-width: 767.98px) {
            .crm-leads-ui .filter-bar {
                gap: 0.4rem;
                padding: 0.6rem 0.7rem;
            }

            .crm-leads-ui .filter-bar .search-wrap {
                flex: 1 1 100%;
                min-width: 0;
            }

            .crm-leads-ui .filter-bar .search-wrap input {
                height: 34px;
                font-size: 0.8rem;
            }

            .crm-leads-ui .leads-stage-filters {
                flex: 1 1 100%;
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 0.4rem;
                overflow: visible;
            }

            .crm-leads-ui .leads-stage-btn {
                width: 100%;
                height: 30px;
                font-size: 0.68rem;
                padding: 0 0.4rem;
                border-radius: 7px;
            }

            .crm-leads-ui .leads-stage-count {
                min-width: 1.05rem;
                height: 1.05rem;
                font-size: 0.62rem;
            }

            .crm-leads-ui .filter-bar select.form-control,
            .crm-leads-ui .filter-bar select.leads-fy-select {
                flex: 1 1 auto !important;
                width: auto !important;
                min-width: 0 !important;
                max-width: 100%;
                height: 30px;
                font-size: 0.68rem;
                font-weight: 600;
                padding: 0 0.95rem 0 0.35rem;
                border-radius: 6px;
            }

            .crm-leads-ui .filter-bar-actions {
                flex: 0 1 auto;
                margin-left: 0;
                min-width: 0;
                gap: 0;
            }

            .crm-leads-ui .filter-bar-actions .btn {
                height: 30px;
                font-size: 0.68rem;
                font-weight: 600;
                padding: 0 0.4rem;
                border-radius: 6px;
            }

            .crm-leads-ui .filter-bar-actions .btn i {
                margin-right: 0.25rem !important;
            }

            .crm-leads-ui .table-wrap {
                overflow-x: auto;
                overflow-y: auto;
                -webkit-overflow-scrolling: touch;
            }

            .crm-leads-ui .table-wrap::-webkit-scrollbar {
                height: 8px;
            }

            .crm-leads-ui table.crm-leads-table thead th .ld-col-resizer {
                width: 22px;
                right: -10px;
            }

            .crm-leads-ui table.crm-leads-table .col-ld-source,
            .crm-leads-ui table.crm-leads-table .col-ld-date,
            .crm-leads-ui table.crm-leads-table .col-ld-assign,
            .crm-leads-ui table.crm-leads-table .col-ld-services,
            .crm-leads-ui table.crm-leads-table .col-services,
            .crm-leads-ui table.crm-leads-table .col-ld-dest,
            .crm-leads-ui table.crm-leads-table .col-ld-stage,
            .crm-leads-ui table.crm-leads-table .col-stage {
                display: table-cell;
            }

            .crm-leads-ui .lead-id-meta {
                display: inline;
            }
        }

        .crm-leads-ui .cell-lead-source {
            white-space: nowrap;
            font-size: calc(0.78rem + 1px);
            color: #4b5563;
            display: block;
            max-width: 100%;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .crm-leads-ui .cell-lead-source-sep {
            color: #9ca3af;
            font-weight: 400;
        }

        .crm-leads-ui table.crm-leads-table tbody tr:nth-child(even) {
            background: transparent;
        }

        .crm-leads-ui table.crm-leads-table tbody tr:nth-child(odd) {
            background: transparent;
        }

        .crm-leads-ui table.crm-leads-table tbody tr:hover td {
            background: #fafafa;
        }

        .crm-leads-ui table.crm-leads-table tbody tr.is-tour-confirmed td {
            background: #e8f5e9;
        }

        .crm-leads-ui table.crm-leads-table tbody tr.is-tour-confirmed:hover td {
            background: #dcedc8;
        }

        .crm-leads-ui table.crm-leads-table tbody tr.is-lead-highlight td {
            background: #fff1f2;
        }

        .crm-leads-ui table.crm-leads-table tbody tr.is-lead-highlight td:first-child {
            box-shadow: inset 3px 0 0 #e11d2e;
        }

        .crm-leads-ui table.crm-leads-table tbody tr.is-lead-highlight:hover td {
            background: #ffe4e6;
        }

        .crm-leads-ui table.crm-leads-table input[type="checkbox"] {
            width: 15px;
            height: 15px;
            cursor: pointer;
        }

        .crm-leads-ui .lead-name {
            display: flex;
            align-items: center;
            flex-wrap: nowrap;
            gap: 0.35rem;
            font-weight: 600;
            color: var(--ld-text-strong);
            white-space: nowrap;
            min-width: 0;
            max-width: 100%;
        }

        .crm-leads-ui .lead-guest-initials {
            flex: 0 0 auto;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 28px;
            height: 28px;
            border-radius: 50%;
            background: #e0f2fe;
            color: #0369a1;
            font-size: 0.68rem;
            font-weight: 700;
            letter-spacing: 0.02em;
            line-height: 1;
        }

        .crm-leads-ui .lead-name-text {
            text-transform: capitalize;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            min-width: 0;
        }

        .crm-leads-ui .lead-meta {
            color: var(--ld-text-muted);
            font-size: calc(0.78rem + 1px);
            line-height: 1.45;
        }

        .crm-leads-ui .lead-meta i {
            width: 14px;
            color: #94a3b8;
        }

        .crm-leads-ui .lead-id-cell {
            white-space: nowrap;
            line-height: 1.35;
            display: block;
            max-width: 100%;
            padding: 0;
            margin: 0;
            border: 0;
            background: transparent;
            text-align: left;
            cursor: pointer;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .crm-leads-ui .lead-id-cell:hover .lead-id-uid,
        .crm-leads-ui .lead-id-cell:focus .lead-id-uid {
            color: #c62828;
            text-decoration: underline;
        }

        .crm-leads-ui .lead-id-cell:focus {
            outline: none;
        }

        .crm-leads-ui .lead-id-uid {
            font-weight: 700;
            color: var(--ld-accent);
        }

        .crm-leads-ui .lead-id-meta {
            color: #9ca3af;
            font-size: calc(0.72rem + 1px);
            font-weight: 400;
        }

        .crm-leads-ui table.crm-leads-table tbody td.col-ld-lead {
            font-weight: 600;
            color: var(--ld-accent);
        }

        .crm-leads-ui .badge-dest-top {
            background: #dbeafe;
            color: #1d4ed8;
            font-weight: 600;
            padding: 0.2rem 0.45rem;
            border-radius: 999px;
            font-size: calc(0.72rem + 1px);
            border: none;
        }

        .crm-leads-ui .badge-dest {
            background: #eff6ff;
            color: #1e40af;
            font-weight: 600;
            padding: 0.18rem 0.45rem;
            border-radius: 999px;
            font-size: calc(0.72rem + 1px);
            margin: 2px 2px 0 0;
            display: inline-block;
            border: none;
        }

        .crm-leads-ui .badge-trav {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 0.2rem 0.5rem;
            border-radius: 999px;
            font-size: calc(0.72rem + 1px);
            font-weight: 600;
            margin: 2px 2px 0 0;
            border: none;
        }

        .crm-leads-ui .badge-trav-loc {
            background: #f1f5f9;
            color: #475569;
        }

        .crm-leads-ui .cell-travelers-info {
            display: block;
            min-width: 0;
            max-width: 100%;
            overflow: hidden;
            white-space: nowrap;
            text-overflow: ellipsis;
        }

        .crm-leads-ui .travel-route-text {
            font-size: calc(0.8125rem + 1px);
            font-weight: 600;
            color: #374151;
            line-height: 1.25;
            white-space: nowrap;
            display: block;
            max-width: 100%;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .crm-leads-ui .travel-route-text .travel-dest-sep,
        .crm-leads-ui .travel-route-text .travel-ex-city {
            font-weight: 400;
            color: #6b7280;
        }

        .crm-leads-ui .travel-route-text .travel-dest-nights {
            color: #e53935;
            font-weight: 700;
        }

        .crm-leads-ui .travel-route-text .route-join {
            font-weight: 500;
            color: var(--ld-text-muted);
            text-transform: lowercase;
        }

        .crm-leads-ui .badge-trav-date {
            background: transparent;
            color: var(--ld-accent);
            font-weight: 700;
            padding: 0;
            border-radius: 0;
            display: inline-block;
            max-width: 100%;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            vertical-align: middle;
        }

        .crm-leads-ui .badge-trav-date i {
            color: var(--ld-accent);
            margin-right: 0.2rem;
        }

        .crm-leads-ui .cell-travel-date {
            white-space: nowrap;
            vertical-align: middle;
            text-align: center;
            overflow: hidden;
        }

        .crm-leads-ui .badge-trav-pax {
            background: #ecfdf5;
            color: #047857;
            flex-shrink: 0;
        }

        .crm-leads-ui .svc-pills {
            display: inline-flex;
            flex-wrap: nowrap;
            gap: 0.3rem;
            align-items: center;
            justify-content: center;
            white-space: nowrap;
            max-width: 100%;
            min-width: 0;
            overflow: hidden;
            vertical-align: middle;
        }

        .crm-leads-ui .svc-pills-collapsible {
            position: relative;
            display: inline-flex;
            flex-wrap: nowrap;
            align-items: center;
            justify-content: center;
            gap: 0.3rem;
            max-width: 100%;
            min-width: 0;
            overflow: hidden;
            cursor: default;
        }

        .crm-leads-ui .svc-pills-collapsible.is-open {
            overflow: visible;
            z-index: 5;
        }

        .crm-leads-ui table.crm-leads-table tbody tr.is-svc-popup-open {
            position: relative;
            z-index: 40;
        }

        .crm-leads-ui table.crm-leads-table tbody tr.is-svc-popup-open td.col-ld-services,
        .crm-leads-ui table.crm-leads-table tbody tr.is-svc-popup-open td.col-services {
            overflow: visible;
            z-index: 41;
        }

        .crm-leads-ui .svc-pills-popup {
            display: none;
            position: fixed;
            z-index: 2050;
            flex-direction: column;
            align-items: flex-start;
            gap: 0.35rem;
            padding: 0.45rem 0.55rem;
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            box-shadow: 0 8px 24px rgba(15, 23, 42, 0.18);
            min-width: 9rem;
            pointer-events: auto;
        }

        .crm-leads-ui .svc-pills-popup.is-open {
            display: flex;
        }

        /* When portaled to <body>, keep the same look above table rows */
        body > .svc-pills-popup {
            display: none;
            position: fixed;
            z-index: 2050;
            flex-direction: column;
            align-items: flex-start;
            gap: 0.35rem;
            padding: 0.45rem 0.55rem;
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            box-shadow: 0 12px 28px rgba(15, 23, 42, 0.2);
            min-width: 9rem;
            pointer-events: auto;
        }

        body > .svc-pills-popup.is-open {
            display: flex !important;
        }

        body > .svc-pills-popup .svc-pill {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 0.22rem 0.55rem;
            border-radius: 999px;
            font-size: calc(0.72rem + 1px);
            font-weight: 600;
            white-space: nowrap;
            line-height: 1.2;
            border: none;
        }

        body > .svc-pills-popup .svc-pill i { font-size: calc(0.72rem + 1px); }
        body > .svc-pills-popup .svc-pill-tour_package { background: #ede9fe; color: #6d28d9; }
        body > .svc-pills-popup .svc-pill-flight { background: #dbeafe; color: #1d4ed8; }
        body > .svc-pills-popup .svc-pill-hotel { background: #ffedd5; color: #c2410c; }
        body > .svc-pills-popup .svc-pill-vehicle { background: #ccfbf1; color: #0f766e; }
        body > .svc-pills-popup .svc-pill-sightseeing { background: #fce7f3; color: #be185d; }
        body > .svc-pills-popup .svc-pill-cruise { background: #e0e7ff; color: #4338ca; }
        body > .svc-pills-popup .svc-pill-visa { background: #fef3c7; color: #b45309; }
        body > .svc-pills-popup .svc-pill-passport { background: #f1f5f9; color: #475569; }
        body > .svc-pills-popup .svc-pill-forex { background: #ecfccb; color: #3f6212; }

        .crm-leads-ui .svc-pills-popup::before,
        body > .svc-pills-popup::before {
            content: '';
            position: absolute;
            left: 0;
            right: 0;
            top: -8px;
            height: 8px;
        }

        /* Hover display handled by JS (popup is portaled to body) */
        .crm-leads-ui .svc-pills-collapsible:hover .svc-pills-popup,
        .crm-leads-ui .svc-pills-collapsible:focus-within .svc-pills-popup {
            display: none;
        }

        .crm-leads-ui .svc-pill {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 0.22rem 0.55rem;
            border-radius: 999px;
            font-size: calc(0.72rem + 1px);
            font-weight: 600;
            white-space: nowrap;
            line-height: 1.2;
            border: none;
            max-width: 100%;
            min-width: 0;
            overflow: hidden;
            text-overflow: ellipsis;
            flex: 0 1 auto;
        }

        .crm-leads-ui .svc-pill i { font-size: calc(0.72rem + 1px); }

        .crm-leads-ui .svc-pill-tour_package { background: #ede9fe; color: #6d28d9; }
        .crm-leads-ui .svc-pill-flight { background: #dbeafe; color: #1d4ed8; }
        .crm-leads-ui .svc-pill-hotel { background: #ffedd5; color: #c2410c; }
        .crm-leads-ui .svc-pill-vehicle { background: #ccfbf1; color: #0f766e; }
        .crm-leads-ui .svc-pill-sightseeing { background: #fce7f3; color: #be185d; }
        .crm-leads-ui .svc-pill-cruise { background: #e0e7ff; color: #4338ca; }
        .crm-leads-ui .svc-pill-visa { background: #fef3c7; color: #b45309; }
        .crm-leads-ui .svc-pill-passport { background: #f1f5f9; color: #475569; }
        .crm-leads-ui .svc-pill-forex { background: #ecfccb; color: #3f6212; }

        .crm-leads-ui .svc-icons {
            color: #6c757d;
            font-size: calc(1.05rem + 1px);
            display: inline-flex;
            align-items: center;
            justify-content: flex-start;
            gap: 0.5rem;
            flex-wrap: wrap;
        }

        .crm-leads-ui .ld-book-status {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-wrap: wrap;
            gap: 0.2rem;
            max-width: 100%;
            white-space: normal;
        }

        .crm-leads-ui .ld-book-status-empty {
            color: #94a3b8;
            font-weight: 600;
        }

        .crm-leads-ui .ld-book-status-icon {
            width: 18px;
            height: 18px;
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            font-size: 9px;
            line-height: 1;
            flex: 0 0 18px;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.12);
            cursor: pointer;
        }

        .crm-leads-ui .ld-book-status-icon:hover {
            filter: brightness(1.08);
            transform: translateY(-1px);
        }

        .crm-leads-ui .ld-book-status-icon:focus {
            outline: 2px solid rgba(37, 99, 235, 0.45);
            outline-offset: 1px;
        }

        .crm-leads-ui .ld-book-status-icon.is-unpaid {
            background: #dc2626;
        }

        .crm-leads-ui .ld-book-status-icon.is-partial {
            background: #facc15;
            color: #713f12;
        }

        .crm-leads-ui .ld-book-status-icon.is-paid {
            background: #16a34a;
        }

        .crm-leads-ui table.crm-leads-table tbody td.col-ld-booking {
            overflow: hidden;
            white-space: normal !important;
            text-align: center;
            vertical-align: middle;
        }

        .crm-leads-ui td.col-services {
            vertical-align: middle;
            text-align: center;
            overflow: hidden;
            position: relative;
        }

        .crm-leads-ui .cell-assign {
            white-space: nowrap;
            font-weight: 700;
            color: #111827;
            font-size: calc(0.8125rem + 1px);
            text-transform: uppercase;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.4rem;
            max-width: 100%;
            overflow: hidden;
            text-overflow: ellipsis;
            vertical-align: middle;
        }

        .crm-leads-ui .cell-assign-avatar {
            width: 24px;
            height: 24px;
            border-radius: 50%;
            object-fit: cover;
            flex: 0 0 auto;
            border: 1px solid #e5e7eb;
            background: #f3f4f6;
        }

        .crm-leads-ui .cell-assign-initial {
            width: 24px;
            height: 24px;
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex: 0 0 auto;
            font-size: 0.68rem;
            font-weight: 800;
            text-transform: uppercase;
            line-height: 1;
            border: 1px solid transparent;
        }

        .crm-leads-ui .cell-assign-initial.tone-red { background: #fee2e2; color: #e11d2e; }
        .crm-leads-ui .cell-assign-initial.tone-purple { background: #ede9fe; color: #7c3aed; }
        .crm-leads-ui .cell-assign-initial.tone-blue { background: #dbeafe; color: #2563eb; }
        .crm-leads-ui .cell-assign-initial.tone-orange { background: #ffedd5; color: #ea580c; }
        .crm-leads-ui .cell-assign-initial.tone-teal { background: #ccfbf1; color: #0d9488; }
        .crm-leads-ui .cell-assign-initial.tone-indigo { background: #e0e7ff; color: #4f46e5; }
        .crm-leads-ui .cell-assign-initial.tone-pink { background: #fce7f3; color: #db2777; }
        .crm-leads-ui .cell-assign-initial.tone-green { background: #dcfce7; color: #16a34a; }
        .crm-leads-ui .cell-assign-initial.tone-cyan { background: #cffafe; color: #0891b2; }
        .crm-leads-ui .cell-assign-initial.tone-amber { background: #fef3c7; color: #d97706; }

        .crm-leads-ui .cell-assign-name {
            min-width: 0;
            overflow: hidden;
            text-overflow: ellipsis;
            font-weight: 700;
            letter-spacing: 0.01em;
        }

        .crm-leads-ui .cell-assign.is-empty {
            color: #94a3b8;
            font-weight: 600;
            text-transform: none;
        }

        .crm-leads-ui .cell-lead-source {
            white-space: nowrap;
            font-size: calc(0.78rem + 1px);
            color: #4b5563;
            display: block;
            max-width: 100%;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .crm-leads-ui .badge-stage,
        .crm-leads-ui .lead-stage-select {
            font-weight: 700;
            padding: 0.35rem 0.75rem;
            border-radius: 999px;
            font-size: calc(0.68rem + 1px);
            border: 1px solid transparent;
            white-space: nowrap;
            display: inline-block;
            text-align: center;
            line-height: 1.25;
            text-transform: uppercase;
            letter-spacing: 0.02em;
            max-width: 100%;
            cursor: pointer;
            appearance: none;
            -webkit-appearance: none;
            -moz-appearance: none;
            background-image: none;
        }

        .crm-leads-ui .lead-stage-select::-ms-expand {
            display: none;
        }

        .crm-leads-ui .lead-stage-select:focus {
            outline: none;
            box-shadow: 0 0 0 2px rgba(229, 57, 53, 0.16);
        }

        .crm-leads-ui .lead-stage-select.stage-new_lead {
            background-color: #e3f2fd;
            border-color: #bbdefb;
            color: #1e88e5;
            background-image: none;
        }

        .crm-leads-ui .lead-stage-select.stage-quoted {
            background-color: #fff3e0;
            border-color: #ffe0b2;
            color: #fb8c00;
            background-image: none;
        }

        .crm-leads-ui .lead-stage-select.stage-confirmed {
            background-color: #e8f5e9;
            border-color: #c8e6c9;
            color: #43a047;
            background-image: none;
        }

        .crm-leads-ui .lead-stage-select.stage-lost {
            background-color: #f5f5f5;
            border-color: #e0e0e0;
            color: #757575;
            background-image: none;
        }

        .crm-leads-ui .lead-stage-select[data-stage-auto="1"] {
            cursor: default;
        }

        .crm-leads-ui td.col-stage {
            overflow: hidden;
            text-align: center;
        }

        .crm-leads-ui .action-btns {
            display: inline-flex;
            gap: 4px;
            align-items: center;
            justify-content: center;
            flex-wrap: nowrap;
            white-space: nowrap;
            width: max-content;
            max-width: none;
            min-width: max-content;
            overflow: visible;
            flex-shrink: 0;
        }

        .crm-leads-ui .action-btns .btn-icon {
            width: 28px;
            height: 28px;
            min-width: 28px;
            min-height: 28px;
            max-width: 28px;
            max-height: 28px;
            flex: 0 0 28px;
            padding: 0;
            box-sizing: border-box;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 7px;
            border: 1px solid transparent;
            font-size: calc(0.72rem + 1px);
            line-height: 1;
            text-decoration: none;
            transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease, box-shadow 0.15s ease;
        }

        .crm-leads-ui .action-btns .lead-actions-more {
            flex: 0 0 auto;
            flex-shrink: 0;
            display: inline-flex;
        }

        .crm-leads-ui .action-btns .btn-view {
            background: #e8f5e9;
            border-color: #c8e6c9;
            color: #2e7d32 !important;
        }

        .crm-leads-ui .action-btns .btn-view:hover {
            background: #c8e6c9;
            color: #1b5e20 !important;
            border-color: #a5d6a7;
            box-shadow: 0 1px 3px rgba(46, 125, 50, 0.15);
        }

        #leadQuotationPreviewModal .modal-dialog {
            width: 210mm;
            max-width: min(210mm, calc(100vw - 24px));
            height: auto;
            max-height: calc(100vh - 2rem);
            margin: 1rem auto;
        }
        #leadQuotationPreviewModal .qp-modal-content {
            border: none;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 18px 48px rgba(15, 23, 42, 0.22);
            display: flex;
            flex-direction: column;
            width: 100%;
            max-height: calc(100vh - 2rem);
        }
        #leadQuotationPreviewModal .qp-modal-header {
            background: #c4121a;
            color: #fff;
            border-bottom: none;
            padding: 12px 18px;
            align-items: center;
            flex: 0 0 auto;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        #leadQuotationPreviewModal .qp-modal-header .modal-title,
        #leadQuotationPreviewModal .qp-modal-header .modal-title i,
        #leadQuotationPreviewModal .qp-modal-header .qp-modal-hint,
        #leadQuotationPreviewModal .qp-modal-header .close,
        #leadQuotationPreviewModal .qp-modal-header .close span {
            color: #fff !important;
            text-shadow: none;
        }
        #leadQuotationPreviewModal .qp-modal-header .modal-title {
            font-size: 1.05rem;
            font-weight: 700;
            letter-spacing: 0.02em;
        }
        #leadQuotationPreviewModal .qp-modal-hint {
            display: block;
            color: #fff !important;
            font-size: 11px;
            margin-top: 2px;
        }
        #leadQuotationPreviewModal .qp-modal-unsaved {
            color: #ffe08a !important;
        }
        #leadQuotationPreviewModal .qp-modal-close {
            color: #fff;
            text-shadow: none;
            opacity: 0.9;
        }
        #leadQuotationPreviewModal .modal-body {
            padding: 6px 6px 8px;
            background: #dfe3e8;
            flex: 1 1 auto;
            min-height: 0;
            overflow: hidden;
            position: relative;
            height: calc(100vh - 10rem);
            max-height: calc(100vh - 10rem);
        }
        #leadQuotationPreviewModal .lead-q-preview-frame {
            width: 100%;
            height: 100%;
            border: 0;
            display: block;
            background: #fff;
            position: absolute;
            inset: 0;
        }
        #leadQuotationPreviewModal .lead-q-preview-loading {
            display: flex;
            align-items: center;
            justify-content: center;
            position: absolute;
            inset: 0;
            color: #64748b;
            font-weight: 600;
            gap: 0.6rem;
            background: #fff;
            z-index: 2;
        }
        #leadQuotationPreviewModal .qp-modal-footer {
            background: #fff;
            border-top: 1px solid #e8e8ea;
            padding: 12px 16px;
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 8px;
            flex: 0 0 auto;
        }
        #leadQuotationPreviewModal .qp-btn-close {
            border: 1.5px solid #c4121a;
            color: #c4121a;
            background: #fff;
            font-weight: 600;
            padding: 6px 16px;
        }
        #leadQuotationPreviewModal .qp-btn-close:hover {
            background: #fff5f5;
            color: #a10e15;
            border-color: #a10e15;
        }
        /* Edit Quotation — Uiverse Btn (scoped to this modal only) */
        #leadQuotationPreviewModal a.Btn.lead-q-preview-edit-btn {
            position: relative;
            display: flex;
            align-items: center;
            justify-content: flex-start;
            width: 100px;
            height: 40px;
            border: none;
            padding: 0 20px;
            background-color: #000;
            color: #fff;
            font-weight: 700;
            font-size: 14px;
            line-height: 1;
            text-decoration: none;
            cursor: pointer;
            border-radius: 10px;
            box-shadow: none;
            transition-duration: 0.3s;
            box-sizing: border-box;
            flex: 0 0 auto;
            margin: 0;
        }
        #leadQuotationPreviewModal a.Btn.lead-q-preview-edit-btn .svg {
            width: 13px;
            height: 13px;
            position: absolute;
            right: 0;
            margin-right: 20px;
            fill: #fff;
            transition-duration: 0.3s;
            pointer-events: none;
        }
        #leadQuotationPreviewModal a.Btn.lead-q-preview-edit-btn:hover,
        #leadQuotationPreviewModal a.Btn.lead-q-preview-edit-btn:focus {
            color: transparent;
            text-decoration: none;
            background-color: #000;
            outline: none;
        }
        #leadQuotationPreviewModal a.Btn.lead-q-preview-edit-btn:hover .svg,
        #leadQuotationPreviewModal a.Btn.lead-q-preview-edit-btn:focus .svg {
            right: 43%;
            margin: 0;
            padding: 0;
            border: none;
            transition-duration: 0.3s;
        }
        #leadQuotationPreviewModal a.Btn.lead-q-preview-edit-btn:active {
            transform: translate(3px, 3px);
            transition-duration: 0.3s;
            box-shadow: none;
            color: transparent;
        }
        /* Download — Uiverse button (scoped to preview modal) */
        #leadQuotationPreviewModal .qp-dl-btn {
            --qp-dl-main-focus: #2d8cf0;
            --qp-dl-font-color: #dedede;
            --qp-dl-bg-color-sub: #222;
            --qp-dl-bg-color: #323232;
            --qp-dl-main-color: #dedede;
            position: relative;
            width: 150px;
            height: 40px;
            cursor: pointer;
            display: flex;
            align-items: center;
            border: 2px solid var(--qp-dl-main-color);
            box-shadow: none;
            background-color: var(--qp-dl-bg-color);
            border-radius: 10px;
            overflow: hidden;
            padding: 0;
            margin: 0;
            flex: 0 0 auto;
            box-sizing: border-box;
            outline: none;
        }
        #leadQuotationPreviewModal .qp-dl-btn,
        #leadQuotationPreviewModal .qp-dl-btn .qp-dl-btn__icon,
        #leadQuotationPreviewModal .qp-dl-btn .qp-dl-btn__text {
            transition: all 0.3s;
        }
        #leadQuotationPreviewModal .qp-dl-btn .qp-dl-btn__text {
            transform: translateX(21px);
            color: var(--qp-dl-font-color);
            font-weight: 600;
            font-size: 14px;
            line-height: 1;
            white-space: nowrap;
        }
        #leadQuotationPreviewModal .qp-dl-btn .qp-dl-btn__icon {
            position: absolute;
            transform: translateX(109px);
            height: 100%;
            width: 39px;
            background-color: var(--qp-dl-bg-color-sub);
            display: flex;
            align-items: center;
            justify-content: center;
        }
        #leadQuotationPreviewModal .qp-dl-btn .qp-dl-btn__svg {
            width: 20px;
            height: 20px;
            fill: var(--qp-dl-main-color);
        }
        #leadQuotationPreviewModal .qp-dl-btn:hover,
        #leadQuotationPreviewModal .qp-dl-btn:focus {
            background: var(--qp-dl-bg-color);
            color: inherit;
        }
        #leadQuotationPreviewModal .qp-dl-btn:hover .qp-dl-btn__text,
        #leadQuotationPreviewModal .qp-dl-btn:focus .qp-dl-btn__text {
            color: transparent;
        }
        #leadQuotationPreviewModal .qp-dl-btn:hover .qp-dl-btn__icon,
        #leadQuotationPreviewModal .qp-dl-btn:focus .qp-dl-btn__icon {
            width: 148px;
            transform: translateX(0);
        }
        #leadQuotationPreviewModal .qp-dl-btn:active {
            transform: translate(3px, 3px);
            box-shadow: none;
        }
        #leadQuotationPreviewModal .qp-dl-btn:disabled,
        #leadQuotationPreviewModal .qp-dl-btn.is-loading {
            opacity: 0.75;
            cursor: wait;
            pointer-events: none;
        }
        /* Print — Uiverse button (scoped to preview modal) */
        #leadQuotationPreviewModal .qp-print-btn {
            width: 100px;
            height: 45px;
            display: flex;
            align-items: center;
            justify-content: center;
            background-color: white;
            border: 1px solid rgb(213, 213, 213);
            border-radius: 10px;
            gap: 10px;
            font-size: 16px;
            cursor: pointer;
            overflow: hidden;
            font-weight: 500;
            box-shadow: 0px 10px 10px rgba(0, 0, 0, 0.065);
            transition: all 0.3s;
            flex-shrink: 0;
            color: #000;
            padding: 0;
            margin: 0;
            line-height: 1;
        }
        #leadQuotationPreviewModal .qp-printer-wrapper {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            width: 20px;
            height: 100%;
        }
        #leadQuotationPreviewModal .qp-printer-container {
            height: 50%;
            width: 100%;
            display: flex;
            align-items: flex-end;
            justify-content: center;
        }
        #leadQuotationPreviewModal .qp-printer-container svg {
            width: 100%;
            height: auto;
            transform: translateY(4px);
        }
        #leadQuotationPreviewModal .qp-printer-page-wrapper {
            width: 100%;
            height: 50%;
            display: flex;
            align-items: flex-start;
            justify-content: center;
        }
        #leadQuotationPreviewModal .qp-printer-page {
            width: 70%;
            height: 10px;
            border: 1px solid black;
            background-color: white;
            transform: translateY(0px);
            transition: all 0.3s;
            transform-origin: top;
        }
        #leadQuotationPreviewModal .qp-print-btn:hover .qp-printer-page {
            height: 16px;
            background-color: rgb(239, 239, 239);
        }
        #leadQuotationPreviewModal .qp-print-btn:hover {
            background-color: rgb(239, 239, 239);
        }

        .crm-leads-ui .action-btns .btn-whatsapp {
            background: #f3fbfa;
            border-color: #d5eeea;
            color: #1a9b93 !important;
            transition: background-color 0.2s ease, border-color 0.2s ease, color 0.2s ease, box-shadow 0.2s ease;
        }
        .crm-leads-ui .action-btns .btn-whatsapp:hover,
        .crm-leads-ui .action-btns .btn-whatsapp:focus {
            background: #e7f6f4;
            color: #0f7f78 !important;
            border-color: #bfe3de;
            box-shadow: 0 1px 4px rgba(26, 155, 147, 0.14);
        }
        .crm-leads-ui .action-btns .btn-edit {
            background: #eef2ff;
            border-color: #c7d2fe;
            color: #4338ca !important;
        }
        .crm-leads-ui .action-btns .btn-edit:hover {
            background: #e0e7ff;
            color: #3730a3 !important;
            border-color: #a5b4fc;
            box-shadow: 0 1px 3px rgba(67, 56, 202, 0.18);
        }
        .crm-leads-ui .action-btns .btn-whatsapp i {
            font-size: 0.86rem;
            line-height: 1;
            font-weight: 400;
        }

        /* WhatsApp Web-style chat popup */
        #waChatModal .modal-dialog {
            max-width: 920px;
            margin: 1.25rem auto;
        }
        #waChatModal .modal-content {
            border: 0;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 18px 50px rgba(15, 23, 42, 0.28);
            height: min(86vh, 720px);
        }
        #waChatModal .wa-shell {
            display: flex;
            flex-direction: column;
            height: 100%;
            background: #efeae2;
        }
        #waChatModal .wa-header {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 0.65rem 0.9rem;
            background: #075e54;
            color: #fff;
            flex-shrink: 0;
        }
        #waChatModal .wa-avatar {
            width: 42px;
            height: 42px;
            border-radius: 50%;
            background: #128c7e;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 0.85rem;
            letter-spacing: 0.02em;
            flex-shrink: 0;
        }
        #waChatModal .wa-head-meta { min-width: 0; flex: 1; }
        #waChatModal .wa-head-name {
            font-size: 1rem;
            font-weight: 600;
            line-height: 1.25;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        #waChatModal .wa-head-sub {
            font-size: 0.78rem;
            opacity: 0.88;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        #waChatModal .wa-head-actions {
            display: flex;
            align-items: center;
            gap: 0.25rem;
        }
        #waChatModal .wa-icon-btn {
            width: 36px;
            height: 36px;
            border: 0;
            border-radius: 50%;
            background: transparent;
            color: #fff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
        }
        #waChatModal .wa-icon-btn:hover { background: rgba(255, 255, 255, 0.12); }
        #waChatModal .wa-messages {
            flex: 1;
            overflow-y: auto;
            padding: 1rem 1.1rem 0.75rem;
            background-color: #e5ddd5;
            background-image:
                linear-gradient(rgba(229, 221, 213,.92), rgba(229, 221, 213,.92)),
                url("data:image/svg+xml,%3Csvg width='60' height='60' viewBox='0 0 60 60' xmlns='http://www.w3.org/2000/svg'%3E%3Cg fill='none' fill-rule='evenodd'%3E%3Cg fill='%23d4ccc4' fill-opacity='0.45'%3E%3Cpath d='M36 34v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4zm0-30V0h-2v4h-4v2h4v4h2V6h4V4h-4zM6 34v-4H4v4H0v2h4v4h2v-4h4v-2H6zM6 4V0H4v4H0v2h4v4h2V6h4V4H6z'/%3E%3C/g%3E%3C/g%3E%3C/svg%3E");
        }
        #waChatModal .wa-day-sep { text-align: center; margin: 0.65rem 0; }
        #waChatModal .wa-day-sep span {
            display: inline-block;
            background: #e1f2fb;
            color: #54656f;
            font-size: 0.72rem;
            font-weight: 600;
            padding: 0.28rem 0.7rem;
            border-radius: 8px;
            box-shadow: 0 1px 1px rgba(0,0,0,.06);
        }
        #waChatModal .wa-empty {
            text-align: center;
            color: #667781;
            font-size: 0.88rem;
            padding: 2.5rem 1rem;
        }
        #waChatModal .wa-bubble-row { display: flex; margin-bottom: 0.35rem; }
        #waChatModal .wa-bubble-row.is-out { justify-content: flex-end; }
        #waChatModal .wa-bubble-row.is-in { justify-content: flex-start; }
        #waChatModal .wa-bubble {
            max-width: min(72%, 420px);
            padding: 0.4rem 0.55rem 0.3rem;
            border-radius: 8px;
            box-shadow: 0 1px 0.5px rgba(0,0,0,.13);
            word-wrap: break-word;
            white-space: pre-wrap;
        }
        #waChatModal .wa-bubble-row.is-out .wa-bubble {
            background: #d9fdd3;
            border-top-right-radius: 0;
        }
        #waChatModal .wa-bubble-row.is-in .wa-bubble {
            background: #fff;
            border-top-left-radius: 0;
        }
        #waChatModal .wa-bubble.is-failed { background: #ffe8e6; }
        #waChatModal .wa-bubble.is-template {
            border-left: 3px solid #128c7e;
        }
        #waChatModal .wa-bubble-kind {
            display: inline-block;
            font-size: 0.62rem;
            font-weight: 700;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            color: #128c7e;
            margin-bottom: 0.15rem;
        }
        #waChatModal .wa-bubble-row.is-out .wa-bubble.is-template .wa-bubble-kind {
            color: #056a5a;
        }
        #waChatModal .wa-bubble-text {
            font-size: 0.9rem;
            color: #111b21;
            line-height: 1.4;
        }
        #waChatModal .wa-bubble-meta {
            display: flex;
            justify-content: flex-end;
            align-items: center;
            gap: 0.28rem;
            margin-top: 0.15rem;
            font-size: 0.68rem;
            color: #667781;
        }
        #waChatModal .wa-bubble-meta .is-err { color: #c62828; }
        #waChatModal .wa-composer {
            flex-shrink: 0;
            background: #f0f2f5;
            padding: 0.55rem 0.65rem;
            border-top: 1px solid #d1d7db;
        }
        #waChatModal .wa-template-row {
            display: flex;
            align-items: center;
            gap: 0.45rem;
            margin-bottom: 0.45rem;
        }
        #waChatModal .wa-template-row label {
            margin: 0;
            font-size: 0.72rem;
            font-weight: 600;
            color: #54656f;
            white-space: nowrap;
        }
        #waChatModal #waChatTemplateSelect {
            flex: 1;
            min-width: 0;
            height: 2rem;
            border: 1px solid #d1d7db;
            border-radius: 8px;
            background: #fff;
            font-size: 0.8rem;
            color: #111b21;
            padding: 0 0.5rem;
        }
        #waChatModal .wa-attach-chip {
            display: none;
            align-items: center;
            gap: 0.45rem;
            background: #fff;
            border: 1px solid #d1d7db;
            border-radius: 8px;
            padding: 0.35rem 0.55rem;
            margin-bottom: 0.45rem;
            font-size: 0.8rem;
            color: #3b4a54;
        }
        #waChatModal .wa-attach-chip.is-on { display: flex; }
        #waChatModal .wa-attach-chip button {
            border: 0;
            background: transparent;
            color: #8696a0;
            cursor: pointer;
            margin-left: auto;
        }
        #waChatModal .wa-compose-row {
            display: flex;
            align-items: flex-end;
            gap: 0.4rem;
        }
        #waChatModal .wa-compose-tools {
            display: flex;
            align-items: center;
            gap: 0.15rem;
            padding-bottom: 0.2rem;
        }
        #waChatModal .wa-tool-btn {
            width: 38px;
            height: 38px;
            border: 0;
            border-radius: 50%;
            background: transparent;
            color: #54656f;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            font-size: 1.15rem;
        }
        #waChatModal .wa-tool-btn:hover {
            background: rgba(0,0,0,.05);
            color: #111b21;
        }
        #waChatModal .wa-input-wrap {
            flex: 1;
            background: #fff;
            border-radius: 24px;
            padding: 0.45rem 0.9rem;
            min-height: 42px;
            display: flex;
            align-items: center;
        }
        #waChatModal #waChatInput {
            width: 100%;
            border: 0;
            outline: none;
            resize: none;
            max-height: 120px;
            font-size: 0.92rem;
            line-height: 1.35;
            background: transparent;
            color: #111b21;
        }
        #waChatModal .wa-send-btn {
            width: 44px;
            height: 44px;
            border: 0;
            border-radius: 50%;
            background: #00a884;
            color: #fff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            flex-shrink: 0;
        }
        #waChatModal .wa-send-btn:disabled { opacity: .55; cursor: not-allowed; }
        #waChatModal .wa-send-btn:not(:disabled):hover { background: #029a78; }
        #waChatModal .wa-emoji-panel {
            display: none;
            background: #fff;
            border: 1px solid #d1d7db;
            border-radius: 10px;
            padding: 0.45rem;
            margin-bottom: 0.45rem;
            max-height: 140px;
            overflow-y: auto;
        }
        #waChatModal .wa-emoji-panel.is-open { display: block; }
        #waChatModal .wa-emoji-grid { display: flex; flex-wrap: wrap; gap: 0.2rem; }
        #waChatModal .wa-emoji-grid button {
            width: 34px;
            height: 34px;
            border: 0;
            border-radius: 6px;
            background: transparent;
            font-size: 1.15rem;
            cursor: pointer;
            line-height: 1;
        }
        #waChatModal .wa-emoji-grid button:hover { background: #f0f2f5; }
        #waChatModal .wa-status-bar {
            font-size: 0.75rem;
            color: #667781;
            padding: 0.2rem 0.35rem 0;
            min-height: 1.1rem;
        }
        #waChatModal .wa-status-bar.is-err { color: #c62828; }
        #waChatModal .wa-status-bar.is-ok { color: #128c7e; }
        #waChatModal .wa-file-input { display: none; }

        .crm-leads-ui .action-btns .btn-create-quote {
            background: #e3f2fd;
            border-color: #bbdefb;
            color: #1e88e5 !important;
        }

        .crm-leads-ui .action-btns .btn-create-quote:hover {
            background: #bbdefb;
            color: #1565c0 !important;
            border-color: #90caf9;
            box-shadow: 0 1px 3px rgba(30, 136, 229, 0.15);
        }

        .crm-leads-ui .action-btns .btn-book {
            background: #fff7ed;
            border-color: #fed7aa;
            color: #c2410c !important;
        }

        .crm-leads-ui .action-btns .btn-book .btn-book-img {
            width: 14px;
            height: 14px;
            object-fit: contain;
            display: block;
            pointer-events: none;
        }

        .crm-leads-ui .action-btns .btn-book:hover {
            background: #ffedd5;
            color: #9a3412 !important;
            border-color: #fdba74;
            box-shadow: 0 1px 3px rgba(194, 65, 12, 0.15);
        }

        .crm-leads-ui .action-btns .btn-confirmed {
            background: #dcfce7;
            border-color: #bbf7d0;
            color: #15803d !important;
        }

        .crm-leads-ui .action-btns .btn-confirmed:hover {
            background: #bbf7d0;
            color: #166534 !important;
            border-color: #86efac;
            box-shadow: 0 1px 3px rgba(22, 163, 74, 0.15);
        }

        .crm-leads-ui .action-btns .btn-more {
            background: #f5f5f5;
            border-color: #e0e0e0;
            color: #616161 !important;
        }

        .crm-leads-ui .action-btns .btn-more:hover,
        .crm-leads-ui .action-btns .btn-more[aria-expanded="true"] {
            background: #eeeeee;
            color: #424242 !important;
            border-color: #bdbdbd;
            box-shadow: 0 1px 3px rgba(97, 97, 97, 0.12);
        }

        .crm-leads-ui .action-btns .btn-more.dropdown-toggle::after {
            display: none;
        }

        .crm-leads-ui .lead-actions-menu,
        body > .lead-actions-menu.lead-actions-menu-portal {
            min-width: 10.5rem;
            padding: 0.28rem 0;
            border: 1px solid #e2e8f0;
            border-radius: 0.35rem;
            background: #fff;
            box-shadow: 0 8px 24px rgba(15, 23, 42, 0.12);
            z-index: 2060;
        }

        body > .lead-actions-menu.lead-actions-menu-portal {
            display: none;
            position: fixed;
            margin: 0;
            float: none;
        }

        body > .lead-actions-menu.lead-actions-menu-portal.show {
            display: block;
        }

        .crm-leads-ui table.crm-leads-table tbody tr.is-actions-dropdown-open {
            position: relative;
            z-index: 50;
        }

        .crm-leads-ui table.crm-leads-table tbody tr.is-actions-dropdown-open > td {
            z-index: auto;
        }

        .crm-leads-ui table.crm-leads-table tbody tr.is-actions-dropdown-open td.col-actions {
            overflow: visible;
            z-index: 51;
            position: relative;
        }

        .crm-leads-ui .lead-actions-more.show {
            position: relative;
            z-index: 52;
        }

        .crm-leads-ui .lead-actions-menu .dropdown-item,
        body > .lead-actions-menu .dropdown-item {
            display: flex;
            align-items: center;
            padding: 0.42rem 0.85rem;
            font-size: calc(0.8125rem + 1px);
            font-weight: 500;
            color: #334155;
            width: 100%;
            clear: both;
            text-align: left;
            background: transparent;
            border: 0;
        }

        .crm-leads-ui .lead-actions-menu .dropdown-item i,
        body > .lead-actions-menu .dropdown-item i {
            width: 1.1rem;
            text-align: center;
        }

        .crm-leads-ui .lead-actions-menu .dropdown-divider,
        body > .lead-actions-menu .dropdown-divider {
            margin: 0.28rem 0;
        }

        .crm-leads-ui .lead-actions-menu .dropdown-item:hover,
        .crm-leads-ui .lead-actions-menu .dropdown-item:focus,
        body > .lead-actions-menu .dropdown-item:hover,
        body > .lead-actions-menu .dropdown-item:focus {
            background: #f8fafc;
            color: #1e293b;
            text-decoration: none;
        }

        .crm-leads-ui .lead-actions-menu .dropdown-item.text-danger:hover,
        .crm-leads-ui .lead-actions-menu .dropdown-item.text-danger:focus,
        body > .lead-actions-menu .dropdown-item.text-danger:hover,
        body > .lead-actions-menu .dropdown-item.text-danger:focus {
            background: #fef2f2;
            color: #dc2626;
        }

        .crm-leads-ui .lead-actions-menu .dropdown-item.disabled,
        .crm-leads-ui .lead-actions-menu .dropdown-item:disabled,
        body > .lead-actions-menu .dropdown-item.disabled,
        body > .lead-actions-menu .dropdown-item:disabled {
            opacity: 0.45;
            pointer-events: none;
        }

        .crm-leads-ui td.col-actions {
            overflow: visible;
            white-space: nowrap;
            text-align: center;
        }

        .crm-leads-ui .pagination-bar {
            flex-shrink: 0;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            padding: 0.75rem 1rem;
            border-top: 1px solid var(--ld-border);
            background: #fafbfc;
            font-size: calc(0.875rem + 1px);
            position: static;
            z-index: auto;
        }

        .crm-leads-ui .pagination-bar-tools {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.65rem;
        }

        .crm-leads-ui .pagination-bar .leads-per-page-select {
            width: auto;
            min-width: 6.5rem;
            font-size: calc(0.78rem + 1px);
            height: calc(1.8rem + 2px);
            padding-top: 0.1rem;
            padding-bottom: 0.1rem;
        }

        .crm-leads-ui .pagination-bar .page-summary {
            color: var(--ld-text-muted);
        }

        .crm-leads-ui .pagination-bar .page-link {
            min-width: 36px;
            text-align: center;
            color: #475569;
            background: #f8fafc;
            border-color: #e2e8f0;
            border-radius: 6px;
            font-weight: 600;
            transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
        }

        .crm-leads-ui .pagination-bar .page-link:hover {
            background: #eff6ff;
            border-color: #bfdbfe;
            color: #1d4ed8;
        }

        .crm-leads-ui .pagination-bar .page-item.active .page-link {
            background: #dbeafe;
            border-color: #93c5fd;
            color: #1d4ed8;
        }

        .crm-leads-ui .pagination-bar .page-item.disabled .page-link {
            color: #94a3b8;
            background: #f8fafc;
        }

        @media (max-width: 575px) {
            .crm-leads-ui .content-wrapper > .content {
                padding: 0.5rem 0.35rem 0.35rem;
            }

            .crm-leads-ui .content-wrapper > .content > .container-fluid {
                padding-left: 0.35rem;
                padding-right: 0.35rem;
                padding-bottom: 0.35rem;
            }
        }

        /* Send Travel Preference Form (Customer Form Link) modal */
        #sendLinkModal .send-link-dialog {
            max-width: 720px;
            width: calc(100% - 1.25rem);
            margin: 1rem auto;
        }
        #sendLinkModal .send-link-shell {
            border: none;
            border-radius: 14px;
            overflow: hidden;
            box-shadow: 0 24px 48px rgba(15, 23, 42, 0.18);
        }
        #sendLinkModal .send-link-hd {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.65rem;
            padding: 0.7rem 1rem;
            border-bottom: 1px solid #eef2f7;
            background: #fff;
        }
        #sendLinkModal .send-link-hd-left {
            display: flex;
            align-items: center;
            gap: 0.55rem;
            min-width: 0;
        }
        #sendLinkModal .send-link-wa-icon {
            width: 40px;
            height: 40px;
            border-radius: 999px;
            background: #25d366;
            color: #fff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex: 0 0 40px;
            font-size: 1.15rem;
        }
        #sendLinkModal .send-link-title {
            margin: 0;
            font-size: 1.05rem;
            font-weight: 700;
            color: #0f172a;
            line-height: 1.3;
        }
        #sendLinkModal .send-link-subtitle {
            margin: 0.15rem 0 0;
            color: #64748b;
            font-size: 0.84rem;
            line-height: 1.4;
        }
        #sendLinkModal .send-link-close {
            width: 32px;
            height: 32px;
            border: 0;
            border-radius: 999px;
            background: #f1f5f9;
            color: #64748b;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.1rem;
            line-height: 1;
            cursor: pointer;
            flex: 0 0 32px;
        }
        #sendLinkModal .send-link-close:hover {
            background: #e2e8f0;
            color: #0f172a;
        }
        #sendLinkModal .send-link-bd {
            padding: 0.65rem 1rem 0.1rem;
            background: #fff;
            max-height: calc(100vh - 8rem);
            overflow-y: auto;
        }
        #sendLinkModal .sl-guest-card {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 0.65rem;
            padding: 0.65rem 0.75rem;
            border: 1px solid #eceff3;
            border-radius: 10px;
            background: #f8f9fb;
            margin-bottom: 0.55rem;
            flex-wrap: wrap;
        }
        #sendLinkModal .sl-guest-main {
            display: flex;
            align-items: flex-start;
            gap: 0.5rem;
            min-width: 0;
            flex: 1 1 280px;
        }
        #sendLinkModal .sl-avatar {
            width: 48px;
            height: 48px;
            border-radius: 999px;
            background: #ffe4e6;
            color: #e11d2e;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 0.9rem;
            flex: 0 0 48px;
        }
        #sendLinkModal .sl-guest-fields {
            flex: 1 1 auto;
            min-width: 0;
        }
        #sendLinkModal .sl-input {
            width: 100%;
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            background: #fff;
            height: 36px;
            padding: 0.35rem 0.65rem;
            font-size: 0.9rem;
            color: #0f172a;
            font-weight: 600;
        }
        #sendLinkModal .sl-input:focus {
            outline: none;
            border-color: #fca5a5;
            box-shadow: 0 0 0 3px rgba(225, 29, 46, 0.1);
        }
        #sendLinkModal .sl-input-name {
            font-size: 0.92rem;
            margin-bottom: 0.3rem;
        }
        #sendLinkModal .sl-contact-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0.35rem;
        }
        @media (max-width: 575px) {
            #sendLinkModal .sl-contact-row {
                grid-template-columns: 1fr;
            }
        }
        #sendLinkModal .sl-contact-field {
            position: relative;
        }
        #sendLinkModal .sl-contact-field i {
            position: absolute;
            left: 0.65rem;
            top: 50%;
            transform: translateY(-50%);
            color: #94a3b8;
            font-size: 0.78rem;
            pointer-events: none;
        }
        #sendLinkModal .sl-contact-field .sl-input {
            padding-left: 1.9rem;
            font-weight: 500;
            font-size: 0.84rem;
        }
        #sendLinkModal .sl-guest-meta {
            text-align: right;
            flex: 0 0 auto;
            min-width: 120px;
        }
        #sendLinkModal .sl-meta-label {
            display: block;
            color: #94a3b8;
            font-size: 0.72rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            margin-bottom: 0.15rem;
        }
        #sendLinkModal .sl-meta-value {
            display: block;
            color: #0f172a;
            font-weight: 700;
            font-size: 0.82rem;
            margin-bottom: 0.3rem;
        }
        #sendLinkModal .sl-status-badge {
            display: inline-flex;
            align-items: center;
            padding: 0.25rem 0.55rem;
            border-radius: 999px;
            background: #ffebee;
            color: #c62828;
            font-size: 0.72rem;
            font-weight: 700;
        }
        #sendLinkModal .sl-section {
            border: 1px solid #eceff3;
            border-radius: 10px;
            padding: 0.6rem 0.75rem;
            margin-bottom: 0;
            background: #fff;
        }
        #sendLinkModal .sl-section-hd {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
            margin-bottom: 0.4rem;
            flex-wrap: wrap;
        }
        #sendLinkModal .sl-section-title {
            margin: 0;
            font-size: 0.92rem;
            font-weight: 700;
            color: #0f172a;
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
        }
        #sendLinkModal .sl-section-title .fab.fa-whatsapp {
            color: #25d366;
        }
        #sendLinkModal .sl-section-hint {
            margin: 0;
            color: #94a3b8;
            font-size: 0.78rem;
        }
        #sendLinkModal .sl-wa-bubble {
            background: #e7f8ea;
            border-radius: 4px 12px 12px 12px;
            padding: 0.55rem 0.75rem 0.4rem;
            color: #1f2937;
            font-size: 0.82rem;
            line-height: 1.35;
            position: relative;
            white-space: pre-wrap;
            word-break: break-word;
        }
        #sendLinkModal .sl-wa-bubble::before {
            content: "";
            position: absolute;
            left: -6px;
            top: 0;
            width: 0;
            height: 0;
            border-style: solid;
            border-width: 0 8px 10px 0;
            border-color: transparent #e7f8ea transparent transparent;
        }
        #sendLinkModal .sl-wa-link {
            color: #1565c0;
            text-decoration: underline;
            word-break: break-all;
        }
        #sendLinkModal .sl-wa-meta {
            display: flex;
            justify-content: flex-end;
            align-items: center;
            gap: 0.25rem;
            margin-top: 0.25rem;
            color: #64748b;
            font-size: 0.7rem;
        }
        #sendLinkModal .sl-wa-meta .fa-check-double {
            color: #34b7f1;
            font-size: 0.78rem;
        }
        #sendLinkModal .sl-link-card {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.85rem;
            flex-wrap: wrap;
            border: 1px solid #eceff3;
            border-radius: 12px;
            padding: 0.85rem 1rem;
            margin-bottom: 0.35rem;
            background: #fff;
        }
        #sendLinkModal .sl-link-left {
            display: flex;
            align-items: flex-start;
            gap: 0.7rem;
            min-width: 0;
            flex: 1 1 240px;
        }
        #sendLinkModal .sl-link-icon {
            width: 38px;
            height: 38px;
            border-radius: 999px;
            background: #ffebee;
            color: #e11d2e;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex: 0 0 38px;
        }
        #sendLinkModal .sl-link-label-row {
            display: flex;
            align-items: center;
            gap: 0.45rem;
            flex-wrap: wrap;
            margin-bottom: 0.2rem;
        }
        #sendLinkModal .sl-link-label {
            margin: 0;
            font-weight: 700;
            color: #0f172a;
            font-size: 0.9rem;
        }
        #sendLinkModal .sl-short-badge {
            display: inline-flex;
            align-items: center;
            padding: 0.12rem 0.45rem;
            border-radius: 999px;
            background: #e8f5e9;
            color: #2e7d32;
            font-size: 0.68rem;
            font-weight: 700;
        }
        #sendLinkModal .sl-link-url {
            margin: 0;
            color: #e11d2e;
            font-size: 0.82rem;
            font-weight: 600;
            word-break: break-all;
            line-height: 1.35;
        }
        #sendLinkModal .sl-link-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 0.4rem;
            justify-content: flex-end;
        }
        #sendLinkModal .sl-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.35rem;
            height: 36px;
            padding: 0 0.8rem;
            border-radius: 8px;
            font-size: 0.82rem;
            font-weight: 600;
            border: 1px solid transparent;
            white-space: nowrap;
            cursor: pointer;
            transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
        }
        #sendLinkModal .sl-btn-red {
            background: #c62828;
            border-color: #c62828;
            color: #fff;
        }
        #sendLinkModal .sl-btn-red:hover {
            background: #b71c1c;
            border-color: #b71c1c;
            color: #fff;
        }
        #sendLinkModal .sl-btn-outline-red {
            background: #fff;
            border-color: #ef9a9a;
            color: #c62828;
        }
        #sendLinkModal .sl-btn-outline-red:hover {
            background: #fff5f5;
            color: #b71c1c;
        }
        #sendLinkModal .sl-btn-outline {
            background: #fff;
            border-color: #d1d5db;
            color: #374151;
        }
        #sendLinkModal .sl-btn-outline:hover {
            background: #f9fafb;
            color: #111827;
        }
        #sendLinkModal .sl-btn-wa {
            background: #25d366;
            border-color: #25d366;
            color: #fff;
            min-width: 150px;
        }
        #sendLinkModal .sl-btn-wa:hover {
            background: #1ebe57;
            border-color: #1ebe57;
            color: #fff;
        }
        #sendLinkModal .send-link-ft {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.45rem;
            flex-wrap: wrap;
            padding: 0.6rem 1rem 0.7rem;
            border-top: 1px solid #eef2f7;
            background: #fff;
        }
        #sendLinkModal .send-link-ft-right {
            display: flex;
            flex-wrap: wrap;
            gap: 0.35rem;
            margin-left: auto;
        }
        #sendLinkModal .send-link-loading,
        #sendLinkModal .send-link-error {
            margin-bottom: 0.45rem;
        }
        #sendLinkModal .send-link-loading {
            text-align: center;
            color: #64748b;
            padding: 0.4rem;
            background: #f8fafc;
            border-radius: 8px;
            font-size: 0.84rem;
        }
        #sendLinkModal #sendLinkUrl {
            position: absolute;
            left: -9999px;
            width: 1px;
            height: 1px;
            opacity: 0;
        }
        #leadFormModal .lead-form-dialog {
            max-width: 1180px;
            width: calc(100% - 1.5rem);
            max-height: calc(100vh - 1.5rem);
            margin: 0.75rem auto;
            display: flex;
            align-items: stretch;
        }
        #leadFormModal .modal-content.lead-form-shell {
            border: none;
            border-radius: 12px;
            box-shadow: 0 25px 50px -12px rgba(15, 23, 42, 0.22);
            display: flex;
            flex-direction: column;
            max-height: calc(100vh - 1.5rem);
            overflow: hidden;
            min-height: 0;
        }
        #leadFormModal .modal-header.lead-form-hd {
            flex: 0 0 auto;
            background: #e11d2e;
            color: #fff;
            border: none;
            padding: 0.95rem 1.25rem;
            border-radius: 12px 12px 0 0;
        }
        #leadFormModal .modal-header.lead-form-hd .modal-title {
            font-weight: 700;
            font-size: 1.15rem;
            display: inline-flex;
            align-items: center;
            gap: 0.55rem;
        }
        #leadFormModal .modal-header.lead-form-hd .modal-title i {
            font-size: 1.05rem;
        }
        #leadFormModal .modal-header.lead-form-hd .close {
            color: #fff;
            text-shadow: none;
            opacity: 0.95;
            font-size: 1.6rem;
            font-weight: 400;
            padding: 0.75rem 1.1rem;
            margin: -0.75rem -1rem -0.75rem auto;
        }
        #leadFormModal .modal-header.lead-form-hd .close:hover {
            opacity: 1;
            color: #fff;
        }
        #leadFormModal .modal-body.lead-form-bd {
            flex: 1 1 auto;
            min-height: 0;
            overflow-x: hidden;
            overflow-y: auto;
            -webkit-overflow-scrolling: touch;
            overscroll-behavior: contain;
            padding: 1.1rem 1.25rem 1.15rem;
            background: #f5f6f8;
        }
        #leadFormModal .lead-form-loading {
            text-align: center;
            padding: 3rem 1rem;
            color: #6c757d;
        }
        #leadFormModal .lead-form-loading i {
            font-size: 2rem;
            margin-bottom: 0.75rem;
            color: #e11d2e;
        }
        #leadFormModal .lead-form-error {
            padding: 2rem;
            text-align: center;
            color: #dc3545;
        }
        #leadDetailModal.lead-expand-drawer .lead-detail-modal-dialog {
            position: fixed;
            top: 0;
            left: 0;
            right: auto;
            bottom: 0;
            margin: 0;
            height: 100%;
            max-width: min(460px, 100vw);
            width: min(460px, 100vw);
            transform: translateX(-100%);
            transition: transform 0.28s ease;
        }

        #leadDetailModal.lead-expand-drawer.fade .lead-detail-modal-dialog {
            transform: translateX(-100%);
        }

        #leadDetailModal.lead-expand-drawer.show .lead-detail-modal-dialog,
        #leadDetailModal.lead-expand-drawer.fade.show .lead-detail-modal-dialog {
            transform: translateX(0);
        }

        #leadDetailModal.lead-expand-drawer .modal-content {
            height: 100%;
            border-radius: 0;
            display: flex;
            flex-direction: column;
            box-shadow: 12px 0 40px rgba(15, 23, 42, 0.18);
        }

        #leadDetailModal.lead-expand-drawer .modal-header {
            background: linear-gradient(105deg, #c41e20 0%, #9f1517 100%);
            color: #fff;
            flex-shrink: 0;
            padding: 0.85rem 1rem;
            align-items: center;
        }

        #leadDetailModal.lead-expand-drawer .modal-header .modal-title {
            font-size: 0.95rem;
            font-weight: 700;
        }

        #leadDetailModal.lead-expand-drawer .modal-header .close {
            color: #fff;
            text-shadow: none;
            opacity: 0.9;
            padding: 0.4rem;
            margin: -0.2rem -0.2rem -0.2rem auto;
        }

        #leadDetailModal.lead-expand-drawer .modal-body {
            background: #f8fafc;
            flex: 1 1 auto;
            max-height: none;
            overflow-y: auto;
            padding: 0.85rem;
        }

        #leadDetailModal.lead-expand-drawer .modal-footer {
            flex-shrink: 0;
            background: #fff;
            border-top: 1px solid #e2e8f0;
            padding: 0.65rem 0.85rem;
        }

        #leadDetailModal .lead-detail-modal-dialog {
            max-width: 980px;
            width: calc(100% - 1.5rem);
        }

        #leadDetailModal .modal-content {
            border: none;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 24px 48px rgba(15, 23, 42, 0.2);
        }

        #leadDetailModal .modal-header {
            background: #007bff;
            color: #fff;
        }

        #leadDetailModal .modal-header .close {
            color: #fff;
            text-shadow: none;
            opacity: 0.9;
        }

        #leadDetailModal .modal-body {
            background: #f8fafc;
            max-height: calc(100vh - 180px);
            overflow-y: auto;
            padding: 0.65rem;
        }

        #deletedLeadsModal .deleted-leads-toolbar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
            margin-bottom: 0.75rem;
        }

        #deletedLeadsModal .deleted-leads-table-wrap {
            max-height: min(420px, calc(100vh - 16rem));
            overflow: auto;
            border: 1px solid var(--ld-border-light);
            border-radius: 8px;
        }

        #deletedLeadsModal .deleted-leads-table {
            width: 100%;
            margin: 0;
            font-size: calc(0.8125rem + 1px);
        }

        #deletedLeadsModal .deleted-leads-table th,
        #deletedLeadsModal .deleted-leads-table td {
            padding: 0.55rem 0.65rem;
            vertical-align: middle;
            border-top: 1px solid #eef2f7;
            white-space: nowrap;
        }

        #deletedLeadsModal .deleted-leads-table thead th {
            background: #f8fafc;
            border-top: none;
            font-size: calc(0.72rem + 1px);
            text-transform: uppercase;
            letter-spacing: 0.03em;
            color: #64748b;
            position: sticky;
            top: 0;
            z-index: 1;
        }

        #deletedLeadsModal .deleted-leads-empty,
        #deletedLeadsModal .deleted-leads-loading {
            padding: 2rem 1rem;
            text-align: center;
            color: #94a3b8;
        }

        #deletedLeadsModal .deleted-leads-loading {
            color: #64748b;
        }

        #deletedLeadsModal .deleted-leads-pagination {
            display: none;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
            margin-top: 0.75rem;
            padding-top: 0.65rem;
            border-top: 1px solid #e2e8f0;
        }

        #deletedLeadsModal .deleted-leads-pagination.is-visible {
            display: flex;
        }

        #deletedLeadsModal .deleted-leads-pagination .page-summary {
            color: #64748b;
            font-size: calc(0.78rem + 1px);
        }

        #leadAttachmentsModal .lead-attachments-upload {
            border: 1px dashed #cbd5e1;
            border-radius: 8px;
            background: #f8fafc;
            padding: 0.85rem;
        }
        #leadAttachmentsModal .lead-attachments-list {
            margin-top: 1rem;
        }
        #leadAttachmentsModal .lead-attachment-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            padding: 0.65rem 0.75rem;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            background: #fff;
            margin-bottom: 0.5rem;
        }
        #leadAttachmentsModal .lead-attachment-item:last-child {
            margin-bottom: 0;
        }
        #leadAttachmentsModal .lead-attachment-name {
            font-weight: 600;
            color: #1e293b;
            word-break: break-word;
        }
        #leadAttachmentsModal .lead-attachment-meta {
            font-size: 0.78rem;
            color: #64748b;
            margin-top: 0.15rem;
        }
        #leadAttachmentsModal .lead-attachment-actions {
            display: inline-flex;
            gap: 0.35rem;
            flex-shrink: 0;
        }
        #leadAttachmentsModal .lead-attachments-empty,
        #leadAttachmentsModal .lead-attachments-loading {
            color: #64748b;
            font-size: 0.875rem;
            text-align: center;
            padding: 1rem 0.5rem;
        }

        #smsTemplatesModal .sms-tpl-dialog {
            max-width: 560px;
            width: calc(100% - 1.25rem);
        }

        #smsTemplatesModal .sms-tpl-shell {
            border-radius: 8px;
            overflow: hidden;
            border: none;
            box-shadow: 0 12px 40px rgba(15, 23, 42, 0.22);
        }

        #smsTemplatesModal .sms-tpl-hd {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            background: #1e3a5f;
            color: #fff;
            padding: 0.85rem 1rem;
        }

        #smsTemplatesModal .sms-tpl-title {
            margin: 0;
            font-size: 1.05rem;
            font-weight: 700;
            letter-spacing: 0.01em;
        }

        #smsTemplatesModal .sms-tpl-close {
            border: 0;
            background: transparent;
            color: #fff;
            font-size: 1.5rem;
            line-height: 1;
            padding: 0 0.15rem;
            cursor: pointer;
            opacity: 0.9;
        }

        #smsTemplatesModal .sms-tpl-close:hover {
            opacity: 1;
        }

        #smsTemplatesModal .sms-tpl-bd {
            padding: 1rem 1.1rem 0.75rem;
            background: #fff;
        }

        #smsTemplatesModal .sms-tpl-tabs {
            display: flex;
            flex-wrap: wrap;
            gap: 0.45rem;
            margin-bottom: 1rem;
        }

        #smsTemplatesModal .sms-tpl-tab {
            border: 1px solid #cbd5e1;
            background: #fff;
            color: #0f172a;
            border-radius: 6px;
            padding: 0.4rem 0.85rem;
            font-size: 0.82rem;
            font-weight: 600;
            cursor: pointer;
            line-height: 1.2;
        }

        #smsTemplatesModal .sms-tpl-tab:hover {
            border-color: #94a3b8;
        }

        #smsTemplatesModal .sms-tpl-tab.is-active {
            background: #2563eb;
            border-color: #2563eb;
            color: #fff;
        }

        #smsTemplatesModal .sms-tpl-list {
            max-height: 320px;
            overflow-y: auto;
        }

        #smsTemplatesModal .sms-tpl-item {
            display: block;
            padding: 0.55rem 0.15rem 0.75rem;
            border-bottom: 1px solid #e5e7eb;
            cursor: pointer;
        }

        #smsTemplatesModal .sms-tpl-item:last-child {
            border-bottom: none;
        }

        #smsTemplatesModal .sms-tpl-item-hd {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            margin-bottom: 0.35rem;
        }

        #smsTemplatesModal .sms-tpl-item-hd input[type="radio"] {
            margin: 0;
            flex-shrink: 0;
            accent-color: #2563eb;
        }

        #smsTemplatesModal .sms-tpl-item-title {
            font-weight: 700;
            color: #0f172a;
            font-size: 0.9rem;
        }

        #smsTemplatesModal .sms-tpl-item-body {
            margin: 0 0 0 1.35rem;
            color: #334155;
            font-size: 0.84rem;
            line-height: 1.45;
            white-space: pre-wrap;
            word-break: break-word;
        }

        #smsTemplatesModal .sms-tpl-custom-wrap,
        #smsTemplatesModal .sms-tpl-work-wrap {
            display: none;
        }

        #smsTemplatesModal .sms-tpl-custom-wrap.is-visible,
        #smsTemplatesModal .sms-tpl-work-wrap.is-visible {
            display: block;
        }

        #smsTemplatesModal .sms-tpl-custom-wrap label,
        #smsTemplatesModal .sms-tpl-work-wrap label {
            font-weight: 700;
            font-size: 0.82rem;
            color: #334155;
            margin-bottom: 0.35rem;
        }

        #smsTemplatesModal .sms-tpl-custom-wrap textarea {
            width: 100%;
            min-height: 150px;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            padding: 0.65rem 0.75rem;
            font-size: 0.875rem;
            line-height: 1.45;
            resize: vertical;
        }

        #smsTemplatesModal .sms-tpl-custom-wrap textarea:focus {
            outline: none;
            border-color: #2563eb;
            box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.15);
        }

        #smsTemplatesModal .sms-tpl-work-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0.65rem 0.75rem;
        }
        #smsTemplatesModal .sms-tpl-work-grid .is-full {
            grid-column: 1 / -1;
        }
        @media (max-width: 575.98px) {
            #smsTemplatesModal .sms-tpl-work-grid {
                grid-template-columns: 1fr;
            }
        }
        #smsTemplatesModal .sms-tpl-work-wrap .form-control,
        #smsTemplatesModal .sms-tpl-work-wrap select.form-control,
        #smsTemplatesModal .sms-tpl-work-wrap textarea.form-control {
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            font-size: 0.875rem;
            min-height: 38px;
        }
        #smsTemplatesModal .sms-tpl-work-wrap textarea.form-control {
            min-height: 88px;
            resize: vertical;
        }
        #smsTemplatesModal .sms-tpl-work-wrap .form-control:focus {
            outline: none;
            border-color: #2563eb;
            box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.15);
        }
        #smsTemplatesModal .sms-tpl-type-pills {
            display: flex;
            flex-wrap: wrap;
            gap: 0.35rem;
        }
        #smsTemplatesModal .sms-tpl-type-pill {
            border: 1px solid #cbd5e1;
            background: #fff;
            color: #475569;
            border-radius: 999px;
            padding: 0.28rem 0.7rem;
            font-size: 0.78rem;
            font-weight: 600;
            cursor: pointer;
        }
        #smsTemplatesModal .sms-tpl-type-pill.is-on {
            background: #eff6ff;
            border-color: #93c5fd;
            color: #1d4ed8;
        }
        #smsTemplatesModal .sms-tpl-btn-save {
            background: #0f766e;
            border-color: #0f766e;
            color: #fff;
        }
        #smsTemplatesModal .sms-tpl-btn-save:hover {
            background: #0d9488;
            border-color: #0d9488;
            color: #fff;
        }
        #smsTemplatesModal .sms-tpl-work-result {
            margin-top: 0.55rem;
            font-size: 0.8rem;
            display: none;
        }
        #smsTemplatesModal .sms-tpl-work-result.is-ok {
            display: block;
            color: #0f766e;
        }
        #smsTemplatesModal .sms-tpl-work-result.is-err {
            display: block;
            color: #b91c1c;
        }

        #smsTemplatesModal .sms-tpl-meta {
            font-size: 0.78rem;
            color: #64748b;
            margin-bottom: 0.65rem;
        }

        #smsTemplatesModal .sms-tpl-ft {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.55rem;
            padding: 0.85rem 1.1rem;
            border-top: 1px solid #e5e7eb;
            background: #fff;
        }

        #smsTemplatesModal .sms-tpl-ft-right {
            display: flex;
            flex-wrap: wrap;
            gap: 0.45rem;
            margin-left: auto;
        }

        #smsTemplatesModal .sms-tpl-btn {
            border-radius: 6px;
            font-size: 0.84rem;
            font-weight: 700;
            padding: 0.45rem 0.9rem;
            border: 1px solid transparent;
            cursor: pointer;
            line-height: 1.2;
        }

        #smsTemplatesModal .sms-tpl-btn-cancel {
            background: #fff;
            color: #e53935;
            border-color: #e53935;
        }

        #smsTemplatesModal .sms-tpl-btn-cancel:hover {
            background: #fff5f5;
        }

        #smsTemplatesModal .sms-tpl-btn-wa {
            background: #22c55e;
            color: #fff;
            border-color: #22c55e;
        }

        #smsTemplatesModal .sms-tpl-btn-wa:hover {
            background: #16a34a;
            border-color: #16a34a;
        }

        #smsTemplatesModal .sms-tpl-btn-sms {
            background: #f97316;
            color: #fff;
            border-color: #f97316;
        }

        #smsTemplatesModal .sms-tpl-btn-sms:hover {
            background: #ea580c;
            border-color: #ea580c;
        }

        #smsTemplatesModal .sms-tpl-btn-email {
            background: #2563eb;
            color: #fff;
            border-color: #2563eb;
        }

        #smsTemplatesModal .sms-tpl-btn-email:hover {
            background: #1d4ed8;
            border-color: #1d4ed8;
        }

        #smsTemplatesModal .sms-tpl-btn:disabled {
            opacity: 0.55;
            cursor: not-allowed;
        }

        #smsTemplatesModal .sms-tpl-api-box {
            margin-top: 0.75rem;
            padding-top: 0.7rem;
            border-top: 1px solid #e5e7eb;
        }

        #smsTemplatesModal .sms-tpl-api-session {
            display: flex;
            align-items: flex-start;
            gap: 0.45rem;
            margin: 0;
            font-size: 0.78rem;
            line-height: 1.35;
            color: #475569;
            font-weight: 600;
        }

        #smsTemplatesModal .sms-tpl-api-session input {
            margin-top: 0.15rem;
        }

        #smsTemplatesModal .sms-tpl-api-hint {
            margin: 0.4rem 0 0;
            font-size: 0.75rem;
            color: #64748b;
        }

        #smsTemplatesModal .sms-tpl-api-result {
            margin-top: 0.45rem;
            font-size: 0.78rem;
            line-height: 1.4;
        }

        #smsTemplatesModal .sms-tpl-api-result.is-ok {
            color: #15803d;
        }

        #smsTemplatesModal .sms-tpl-api-result.is-err {
            color: #b91c1c;
        }

        #smsTemplatesModal .sms-tpl-btn-api {
            background: #fff;
            color: #15803d;
            border-color: #16a34a;
        }

        #smsTemplatesModal .sms-tpl-btn-api:hover {
            background: #f0fdf4;
        }

        #deletedLeadsModal .deleted-leads-pagination .page-link {
            min-width: 32px;
            text-align: center;
            color: #334155;
            border-color: #e2e8f0;
            padding: 0.2rem 0.45rem;
            font-size: calc(0.78rem + 1px);
        }

        #deletedLeadsModal .deleted-leads-pagination .page-item.active .page-link {
            background: #2563eb;
            border-color: #2563eb;
            color: #fff;
        }

        #deletedLeadsModal .deleted-leads-pagination .page-item.disabled .page-link {
            color: #94a3b8;
        }

        #leadDetailModal .lead-detail-block {
            border: 1px solid #e9ecef;
            border-radius: 6px;
            overflow: hidden;
            margin-bottom: 0.55rem;
            background: #fff;
        }
        #leadDetailModal .lead-detail-block-hd {
            background: linear-gradient(180deg, #f8fbff 0%, #f3f8ff 100%);
            border-bottom: 1px solid #e9ecef;
            padding: 0.42rem 0.65rem;
            font-weight: 700;
            font-size: 0.82rem;
            color: #1f2937;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
        }
        #leadDetailModal .lead-detail-sub {
            font-size: 0.68rem;
            color: #64748b;
            font-weight: 600;
        }
        #leadDetailModal .lead-detail-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0.4rem;
            padding: 0.45rem;
        }
        @media (max-width: 768px) {
            #leadDetailModal .lead-detail-grid {
                grid-template-columns: 1fr;
            }
        }
        #leadDetailModal .lead-detail-item {
            border: 1px solid #e5e7eb;
            border-radius: 6px;
            background: #fff;
            padding: 0.38rem 0.45rem;
        }
        #leadDetailModal .lead-detail-item-label {
            display: block;
            font-size: 0.64rem;
            font-weight: 700;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            margin-bottom: 0.1rem;
        }
        #leadDetailModal .lead-detail-item-value {
            display: block;
            font-size: 0.8rem;
            color: #0f172a;
            line-height: 1.2;
            word-break: break-word;
        }
        #leadDetailModal .lead-detail-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.78rem;
        }
        #leadDetailModal .lead-detail-table th,
        #leadDetailModal .lead-detail-table td {
            padding: 0.32rem 0.5rem;
            border-top: 1px solid #eef1f4;
            vertical-align: top;
            line-height: 1.2;
        }
        #leadDetailModal .lead-detail-table th {
            width: 170px;
            background: #fcfcfd;
            color: #495057;
            font-weight: 600;
        }
        #leadDetailModal .lead-detail-table tbody tr:nth-child(even) td {
            background: #fbfdff;
        }
        #leadDetailModal .lead-detail-key {
            display: inline-flex;
            align-items: center;
            padding: 0.15rem 0.4rem;
            border-radius: 999px;
            background: #eef2ff;
            color: #334155;
            font-size: 0.74rem;
            font-weight: 700;
            line-height: 1.2;
        }

        /* Confirm Tour modal (Book from leads actions) */
        #confirmTourModal .modal-title {
            color: #64748b;
            font-size: 1.05rem;
            font-weight: 600;
        }

        #confirmTourModal .ct-label {
            font-size: 0.8rem;
            color: #94a3b8;
            margin-bottom: 0.2rem;
        }

        #confirmTourModal .ct-subtitle {
            font-size: 0.8rem;
            color: #94a3b8;
            margin-top: 0.15rem;
        }

        #confirmTourModal .ct-modal-header {
            align-items: flex-start;
        }

        #confirmTourModal .ct-confirm-hero {
            display: grid;
            grid-template-columns: minmax(0, 1.45fr) minmax(300px, 0.92fr);
            gap: 1rem;
            align-items: stretch;
            margin-bottom: 1.15rem;
        }

        #confirmTourModal .ct-primary-card,
        #confirmTourModal .ct-pay-summary {
            background: #fff;
            border: 1px solid #e8edf3;
            border-radius: 16px;
            box-shadow: 0 8px 22px rgba(15, 23, 42, 0.05);
        }

        #confirmTourModal .ct-primary-card {
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 0;
            padding: 0.5rem 0.5rem 0.5rem;
            margin-bottom: 0;
            min-width: 0;
        }

        #confirmTourModal .ct-primary-head {
            display: flex;
            align-items: center;
            gap: 0.9rem;
            min-width: 0;
        }

        #confirmTourModal .ct-primary-avatar {
            width: 58px;
            height: 58px;
            border-radius: 50%;
            background: #ff2d55;
            color: #fff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 1.05rem;
            letter-spacing: 0.02em;
            flex: 0 0 58px;
        }

        #confirmTourModal .ct-primary-identity {
            flex: 1 1 auto;
            min-width: 0;
        }

        #confirmTourModal .ct-primary-line {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 0.4rem 0.65rem;
        }

        #confirmTourModal .ct-primary-name {
            font-size: 1.12rem;
            font-weight: 700;
            color: #0f172a;
            line-height: 1.2;
        }

        #confirmTourModal .ct-primary-badge {
            display: inline-flex;
            align-items: center;
            margin: 0;
            padding: 0.16rem 0.62rem;
            border-radius: 999px;
            background: #ffe4ea;
            color: #ff2d55;
            font-size: 0.72rem;
            font-weight: 600;
            line-height: 1.25;
            white-space: nowrap;
        }

        #confirmTourModal .ct-primary-meta {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.35rem 1.25rem;
            margin-top: 0.32rem;
            color: #64748b;
            font-size: 0.86rem;
        }

        #confirmTourModal .ct-primary-meta i {
            color: #ff2d55;
            margin-right: 0.32rem;
            font-size: 0.78rem;
        }

        #confirmTourModal .ct-primary-stats {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 0.55rem 0.75rem;
            margin-top: 0.25rem;
            padding-top: 0.25rem;
            border-top: 1px solid #e6e8ec;
        }

        #confirmTourModal .ct-pstat {
            display: flex;
            align-items: center;
            gap: 0.55rem;
            min-width: 0;
        }

        #confirmTourModal .ct-pstat-icon {
            width: 38px;
            height: 38px;
            border-radius: 50%;
            background: #fff1f3;
            color: #ff2d55;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex: 0 0 38px;
            font-size: 0.86rem;
        }

        #confirmTourModal .ct-pstat-label {
            display: block;
            font-size: 0.7rem;
            color: #94a3b8;
            line-height: 1.15;
        }

        #confirmTourModal .ct-pstat-val {
            display: block;
            max-width: 140px;
            font-size: 0.92rem;
            font-weight: 700;
            color: #0f172a;
            line-height: 1.25;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        #confirmTourModal .ct-pay-summary {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
            padding: 0.25rem 0.65rem;
            min-width: 0;
        }

        #confirmTourModal .ct-pay-head {
            display: flex;
            align-items: center;
            gap: 0.45rem;
            font-size: 1rem;
            font-weight: 700;
            color: #0f172a;
        }

        #confirmTourModal .ct-pay-head-icon {
            width: 16px;
            height: 16px;
            color: #ff2d55;
            display: inline-flex;
            flex: 0 0 16px;
        }

        #confirmTourModal .ct-pay-head-icon svg {
            display: block;
            width: 16px;
            height: 16px;
        }

        #confirmTourModal .ct-pay-figures {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }

        #confirmTourModal .ct-pay-fig {
            min-width: 0;
            padding: 0 0.75rem;
            border-left: 1px solid #e2e8f0;
        }

        #confirmTourModal .ct-pay-fig:first-child {
            padding-left: 0;
            border-left: 0;
        }

        #confirmTourModal .ct-pay-label {
            display: block;
            margin-bottom: 0.12rem;
            font-size: 0.74rem;
            color: #94a3b8;
            line-height: 1.2;
        }

        #confirmTourModal .ct-pay-val {
            display: block;
            font-size: 1.05rem;
            font-weight: 700;
            color: #0f172a;
            line-height: 1.25;
            white-space: nowrap;
        }

        #confirmTourModal .ct-pay-val.is-due {
            color: #ff2d55;
        }

        #confirmTourModal .ct-pay-actions {
            display: grid;
            grid-template-columns: 1.15fr 1fr;
            gap: 0.65rem;
            margin-top: auto;
        }

        #confirmTourModal .ct-pay-add,
        #confirmTourModal .ct-pay-schedule {
            height: 42px;
            border-radius: 10px;
            font-size: 0.92rem;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.4rem;
            cursor: pointer;
            line-height: 1;
        }

        #confirmTourModal .ct-pay-add {
            border: 0;
            background: #ff2d55;
            color: #fff;
        }

        #confirmTourModal .ct-pay-add:hover {
            background: #e11d48;
            color: #fff;
        }

        #confirmTourModal .ct-pay-schedule {
            border: 1.5px solid #fda4af;
            background: #fff;
            color: #ff2d55;
        }

        #confirmTourModal .ct-pay-schedule:hover {
            background: #fff1f3;
            color: #e11d48;
        }

        #confirmTourModal .ct-primary-edit {
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 0.75rem;
            margin-bottom: 0.85rem;
            background: #f8fafc;
        }

        #confirmTourModal .ct-pax-section {
            margin-bottom: 1.15rem;
        }

        #confirmTourModal .ct-pax-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            margin-bottom: 0.85rem;
        }

        #confirmTourModal .ct-pax-section.is-collapsed .ct-pax-head {
            margin-bottom: 0;
        }

        #confirmTourModal .ct-pax-section.is-collapsed .ct-pax-table-wrap {
            display: none;
        }

        #confirmTourModal .ct-pax-head-main {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            min-width: 0;
        }

        #confirmTourModal .ct-pax-head-actions {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            flex-shrink: 0;
        }

        #confirmTourModal .ct-pax-toggle {
            width: 34px;
            height: 34px;
            padding: 0;
            border: 1.5px solid #fda4af;
            border-radius: 10px;
            background: #fff;
            color: #ff2d55;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            line-height: 1;
        }

        #confirmTourModal .ct-pax-toggle:hover {
            background: #fff1f3;
            border-color: #fb7185;
            color: #e11d48;
        }

        #confirmTourModal .ct-pax-toggle i {
            font-size: 0.78rem;
        }

        #confirmTourModal .ct-pax-head-icon {
            width: 42px;
            height: 42px;
            border-radius: 50%;
            background: #ffe4ea;
            color: #ff2d55;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex: 0 0 42px;
            font-size: 0.95rem;
        }

        #confirmTourModal .ct-pax-title {
            font-size: 1.02rem;
            font-weight: 700;
            color: #0f172a;
            line-height: 1.2;
        }

        #confirmTourModal .ct-pax-sub {
            font-size: 0.8rem;
            color: #94a3b8;
            margin-top: 0.12rem;
        }

        #confirmTourModal .ct-add-guest-btn {
            background: #fff;
            border: 1.5px solid #fda4af;
            color: #ff2d55;
            font-weight: 600;
            border-radius: 10px;
            white-space: nowrap;
            padding: 0.4rem 0.85rem;
        }

        #confirmTourModal .ct-add-guest-btn:hover {
            background: #fff1f3;
            border-color: #fb7185;
            color: #e11d48;
        }

        #confirmTourModal .ct-add-guest-btn:disabled,
        #confirmTourModal .ct-add-guest-btn:disabled:hover {
            background: #fff;
            border-color: #fda4af;
            color: #ff2d55;
            opacity: 0.45;
        }

        #confirmTourModal .ct-pax-table-wrap {
            border: 1px solid #e8edf3;
            border-radius: 14px;
            overflow: hidden;
            background: #fff;
        }

        #confirmTourModal .ct-pax-table {
            width: 100%;
            margin: 0;
            border-collapse: collapse;
        }

        #confirmTourModal .ct-pax-table th {
            font-size: 0.8rem;
            font-weight: 600;
            color: #94a3b8;
            text-transform: none;
            letter-spacing: 0;
            padding: 0.85rem 0.9rem;
            border-bottom: 1px solid #eef2f6;
            background: #f8fafc;
        }

        #confirmTourModal .ct-pax-table th,
        #confirmTourModal .ct-pax-table td {
            text-align: left !important;
        }

        #confirmTourModal .ct-pax-actions {
            justify-content: flex-start;
        }

        #confirmTourModal .ct-pax-table td {
            padding: 0.1rem 0.9rem;
            border-bottom: 1px solid #f1f5f9;
            vertical-align: middle;
            font-size: 0.9rem;
            color: #334155;
        }

        #confirmTourModal .ct-pax-table td:first-child {
            color: #94a3b8;
            font-weight: 600;
        }

        #confirmTourModal .ct-pax-table tr:last-child td {
            border-bottom: 0;
        }

        #confirmTourModal .ct-pax-name {
            font-weight: 700;
            color: #0f172a;
        }


        #confirmTourModal .ct-pax-relation {
            display: block;
            margin-top: 0.1rem;
            font-size: 0.72rem;
            color: #64748b;
        }

        #confirmTourModal .ct-pax-relation.is-primary {
            color: #e11d48;
            font-weight: 600;
        }

        #confirmTourModal .ct-pax-type {
            display: inline-block;
            padding: 0.15rem 0.55rem;
            border-radius: 999px;
            font-size: 0.72rem;
            font-weight: 700;
        }

        #confirmTourModal .ct-pax-type.is-adult {
            background: #ffe4ea;
            color: #f43f5e;
        }

        #confirmTourModal .ct-pax-type.is-child {
            background: #dbeafe;
            color: #1d4ed8;
        }

        #confirmTourModal .ct-pax-type.is-infant {
            background: #fef3c7;
            color: #b45309;
        }

        #confirmTourModal .ct-pax-passport-no {
            font-weight: 700;
            color: #0f172a;
        }

        #confirmTourModal .ct-pax-passport-exp {
            display: block;
            font-size: 0.72rem;
            color: #94a3b8;
        }

        #confirmTourModal .ct-pax-docs {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            padding: 0.28rem 0.7rem;
            border-radius: 999px;
            background: #e0f2fe;
            color: #0284c7;
            font-size: 0.78rem;
            font-weight: 600;
            border: 0;
            line-height: 1.2;
        }

        #confirmTourModal .ct-pax-docs:hover {
            background: #bae6fd;
            color: #0369a1;
        }

        #confirmTourModal .ct-pax-actions {
            display: flex;
            align-items: center;
            gap: 0.25rem;
        }

        #confirmTourModal .ct-pax-empty td {
            text-align: center;
            color: #94a3b8;
            padding: 1.1rem 0.75rem;
        }

        #confirmTourModal .ct-section-title {
            font-size: 0.9rem;
            font-weight: 600;
            color: #475569;
            margin: 0.85rem 0 0.45rem;
        }

        #confirmTourModal .ct-included-block {
            margin: 0.35rem 0 0.15rem;
        }

        #confirmTourModal .ct-included-head {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            margin-bottom: 0.15rem;
        }

        #confirmTourModal .ct-included-icon {
            width: 42px;
            height: 42px;
            border-radius: 12px;
            background: #fff1f3;
            color: #ff2d55;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex: 0 0 42px;
            font-size: 1rem;
        }

        #confirmTourModal .ct-included-title {
            font-size: 1.02rem;
            font-weight: 700;
            color: #0f172a;
            line-height: 1.2;
        }

        #confirmTourModal .ct-included-sub {
            font-size: 0.8rem;
            color: #94a3b8;
            margin-top: 0.12rem;
        }

        #confirmTourModal .ct-included {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
        }

        #confirmTourModal .ct-chip {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            border: 1px solid #e2e8f0;
            background: #fff;
            color: #334155;
            font-size: 0.82rem;
            font-weight: 600;
            padding: 0.08rem 0.45rem;
            border-radius: 999px;
            box-shadow: none;
            line-height: 1.2;
        }

        #confirmTourModal .ct-chip[data-key="visa"],
        #confirmTourModal .ct-chip[data-key="train"] {
            color: #7c3aed;
            border-color: #ddd6fe;
        }

        #confirmTourModal .ct-chip[data-key="hotels"],
        #confirmTourModal .ct-chip[data-key="flight"] {
            color: #2563eb;
            border-color: #bfdbfe;
        }

        #confirmTourModal .ct-chip[data-key="land_package"],
        #confirmTourModal .ct-chip[data-key="travel_insurance"] {
            color: #16a34a;
            border-color: #bbf7d0;
        }

        #confirmTourModal .ct-chip[data-key="forex"] {
            color: #d97706;
            border-color: #fde68a;
        }

        #confirmTourModal .ct-chip[data-key="tours"] {
            color: #e11d48;
            border-color: #fecdd3;
        }

        #confirmTourModal .ct-chip[data-key="cruise"],
        #confirmTourModal .ct-chip[data-key="transfers"] {
            color: #0284c7;
            border-color: #bae6fd;
        }

        #confirmTourModal .ct-chip:hover:not(.active) {
            background: #f8fafc;
        }

        #confirmTourModal .ct-chip.active {
            color: #fff;
            box-shadow: 0 4px 10px rgba(15, 23, 42, 0.12);
        }

        #confirmTourModal .ct-chip[data-key="visa"].active,
        #confirmTourModal .ct-chip[data-key="train"].active {
            background: #7c3aed;
            border-color: #7c3aed;
        }

        #confirmTourModal .ct-chip[data-key="hotels"].active,
        #confirmTourModal .ct-chip[data-key="flight"].active {
            background: #2563eb;
            border-color: #2563eb;
        }

        #confirmTourModal .ct-chip[data-key="land_package"].active,
        #confirmTourModal .ct-chip[data-key="travel_insurance"].active {
            background: #16a34a;
            border-color: #16a34a;
        }

        #confirmTourModal .ct-chip[data-key="forex"].active {
            background: #d97706;
            border-color: #d97706;
        }

        #confirmTourModal .ct-chip[data-key="tours"].active {
            background: #e11d48;
            border-color: #e11d48;
        }

        #confirmTourModal .ct-chip[data-key="cruise"].active,
        #confirmTourModal .ct-chip[data-key="transfers"].active {
            background: #0284c7;
            border-color: #0284c7;
        }

        #confirmTourModal .ct-detail-head,
        #confirmTourModal .ct-detail-row {
            display: grid;
            grid-template-columns: 100px 1fr 90px 90px 80px 168px;
            gap: 0.45rem;
            align-items: end;
        }

        #confirmTourModal .ct-detail-head {
            font-size: 0.75rem;
            color: #94a3b8;
            margin-top: 0.65rem;
            padding-bottom: 0.25rem;
            border-bottom: 1px solid #f1f5f9;
        }

        #confirmTourModal .ct-detail-row {
            padding: 0.45rem 0;
            border-bottom: 1px dashed #f1f5f9;
        }

        #confirmTourModal .ct-detail-label {
            font-size: 0.82rem;
            font-weight: 600;
            color: #334155;
            padding-bottom: 0.35rem;
        }

        #confirmTourModal .ct-detail-field .form-control {
            font-size: 0.82rem;
            padding: 0.3rem 0.45rem;
            height: calc(1.5em + 0.55rem + 2px);
            border: 0;
            border-bottom: 1px dotted #cbd5e1;
            border-radius: 0;
            background: transparent;
        }

        #confirmTourModal .ct-detail-field .form-control:focus {
            box-shadow: none;
            border-bottom-color: #3b82f6;
            background: #f8fafc;
        }

        #confirmTourModal .ct-balance-wrap {
            display: flex;
            justify-content: flex-end;
            text-align: right;
            padding-bottom: 0;
        }

        #confirmTourModal .ct-balance-label {
            display: block;
            font-size: 0.72rem;
            color: #94a3b8;
        }

        #confirmTourModal .ct-balance-val {
            display: block;
            width: 100%;
            box-sizing: border-box;
            text-align: right;
            font-size: 0.85rem;
            font-weight: 600;
            color: #334155;
            border-bottom: 0;
            padding-bottom: 0.15rem;
        }

        #confirmTourModal .ct-detail-actions {
            display: flex;
            align-items: center;
            gap: 0.25rem;
            padding-bottom: 0.2rem;
        }

        #confirmTourModal .ct-detail-actions .ct-reminders {
            font-size: 0.75rem;
            padding: 0.2rem 0.45rem;
        }

        #confirmTourModal .ct-row-btn {
            width: 30px;
            height: 30px;
            padding: 0;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            background: #fff;
            color: #64748b;
            line-height: 1;
        }

        #confirmTourModal .ct-row-btn:hover {
            border-color: #93c5fd;
            color: #1d4ed8;
            background: #eff6ff;
        }

        #confirmTourModal .ct-row-btn.is-attached {
            border-color: #86efac;
            color: #15803d;
            background: #f0fdf4;
        }

        #confirmTourModal .ct-row-btn.is-editing {
            border-color: #93c5fd;
            color: #1d4ed8;
            background: #eff6ff;
        }

        #confirmTourModal .ct-row-btn.ct-guest-clear:hover,
        #confirmTourModal .ct-row-btn.ct-remove-row:hover,
        #confirmTourModal .ct-detail-actions .ct-remove-row:hover {
            border-color: #fca5a5;
            color: #dc2626;
            background: #fef2f2;
        }

        #confirmTourModal .ct-detail-actions .ct-remove-row {
            border: 1px solid #e2e8f0;
            color: #64748b;
        }

        #confirmTourModal .ct-attach-file {
            display: none;
        }

        @media (max-width: 991.98px) {
            #confirmTourModal .ct-confirm-hero {
                grid-template-columns: 1fr;
            }

            #confirmTourModal .ct-primary-stats {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                row-gap: 0.75rem;
            }
        }

        @media (max-width: 767.98px) {
            #confirmTourModal .ct-pax-table-wrap {
                overflow-x: auto;
            }

            #confirmTourModal .ct-pax-table {
                min-width: 740px;
            }
        }

        #ctTravellerModal {
            z-index: 1080;
        }

        @media (max-width: 991.98px) {
            #confirmTourModal .ct-detail-head {
                display: none;
            }

            #confirmTourModal .ct-svc-v2 .ct-detail-head {
                display: grid;
            }

            #confirmTourModal .ct-detail-row {
                grid-template-columns: 1fr;
                gap: 0.35rem;
                border: 1px solid #e2e8f0;
                border-radius: 4px;
                padding: 0.5rem;
                margin-bottom: 0.45rem;
            }

            #confirmTourModal .ct-svc-v2 .ct-detail-row {
                border: 0;
                border-radius: 0;
                margin-bottom: 0;
            }
        }
        .modal-header,
        .send-link-hd,
        .sms-tpl-hd {
            background: #e11d2e !important;
            color: #fff !important;
            border-bottom-color: transparent !important;
        }

        .modal-header .modal-title,
        .modal-header .modal-title i,
        .modal-header .close,
        .modal-header .close span,
        .modal-header .text-muted,
        .modal-header .qp-modal-hint,
        .send-link-title,
        .send-link-subtitle,
        .send-link-close,
        .sms-tpl-title,
        .sms-tpl-close {
            color: #fff !important;
            text-shadow: none;
        }

        .send-link-close {
            background: transparent !important;
        }

        .send-link-close:hover,
        .sms-tpl-close:hover,
        .modal-header .close:hover {
            color: #fff !important;
            opacity: 1;
        }

        #leadQuotationPreviewModal .qp-modal-unsaved {
            color: #ffe08a !important;
        }

    </style>
</head>

<body class="hold-transition sidebar-mini layout-fixed">
    <div class="wrapper crm-leads-ui">

        <?php include __DIR__ . '/../includes/top-header.php'; ?>
        <?php include __DIR__ . '/../includes/sidebar.php'; ?>

        <div class="content-wrapper">

            <?php include __DIR__ . '/../includes/page-header.php'; ?>

            <section class="content">
                <div class="container-fluid">

                    <div class="page-title-row">
                        <div class="page-title-copy">
                            <h1 class="page-title">Leads</h1>
                        </div>
                        <div class="page-title-actions">
                            <span class="leads-trash-wrap">
                                <button type="button" class="btn btn-outline-leads btn-icon-square leads-trash-btn" id="btnOpenDeletedLeadsModal" title="Deleted leads">
                                    <i class="fas fa-trash-alt"></i>
                                </button>
                                <?php if ($deletedLeadsCount > 0) { ?>
                                    <span class="badge badge-danger trash-count-badge"><?= (int) $deletedLeadsCount ?></span>
                                <?php } ?>
                            </span>
                            <button type="button" class="btn btn-outline-leads btn-icon-square" id="btnOpenLeadsColumnSettings" title="Column settings">
                                <i class="fas fa-cog"></i>
                            </button>
                            <button type="button" class="btn btn-outline-leads btn-icon-square" id="btnOpenSendLinkModal" title="Send link">
                                <i class="fas fa-external-link-alt"></i>
                            </button>
                            <!-- <button type="button" class="btn btn-outline-leads" id="btnImportLeads" title="Import leads from spreadsheet">
                                <i class="fas fa-file-import mr-1"></i> Import Leads
                            </button> -->
                            <button type="button" class="btn leads-confirmed-tours-btn" id="btnOpenConfirmedTours" title="Confirmed Tours">
                                <i class="fas fa-check-circle" aria-hidden="true"></i> Confirmed Tours
                            </button>
                            <button type="button" class="btn btn-danger leads-create-btn" id="btnOpenLeadFormCreate">
                                <i class="fas fa-plus mr-1"></i> Create Lead
                            </button>
                        </div>
                    </div>

                    <div class="leads-panel">
                       

                        <div class="filter-bar">
                            <div class="search-wrap">
                                <i class="fas fa-search"></i>
                                <input type="search" class="form-control leads-search-input" placeholder="Search queries, client, company, destination..." value="<?= htmlspecialchars($searchFilter, ENT_QUOTES, 'UTF-8') ?>" aria-label="Search leads">
                            </div>
                            <div class="leads-stage-filters" role="group" aria-label="Filter by lead stage">
                                <?php
                                $allStageCount = array_sum($leadStageCounts);
                                $allStageActive = $stageFilter === '';
                                ?>
                                <button type="button"
                                    class="leads-stage-btn stage-all js-leads-stage-filter<?= $allStageActive ? ' is-active' : '' ?>"
                                    data-stage="all"
                                    aria-pressed="<?= $allStageActive ? 'true' : 'false' ?>"
                                    title="Show all leads">
                                    <span class="leads-stage-btn-label">All</span>
                                    <span class="leads-stage-count"><?= (int) $allStageCount ?></span>
                                </button>
                                <?php foreach ($leadStageOptions as $stageKey => $stageLabel) {
                                    $stageKey = (string) $stageKey;
                                    if ($stageKey === 'confirmed') {
                                        continue;
                                    }
                                    $stageActive = $stageFilter === $stageKey;
                                    $stageCount = (int) ($leadStageCounts[$stageKey] ?? 0);
                                ?>
                                    <button type="button"
                                        class="leads-stage-btn stage-<?= htmlspecialchars($stageKey, ENT_QUOTES, 'UTF-8') ?> js-leads-stage-filter<?= $stageActive ? ' is-active' : '' ?>"
                                        data-stage="<?= htmlspecialchars($stageKey, ENT_QUOTES, 'UTF-8') ?>"
                                        aria-pressed="<?= $stageActive ? 'true' : 'false' ?>"
                                        title="<?= $stageActive ? 'Show all leads' : 'Show ' . htmlspecialchars((string) $stageLabel, ENT_QUOTES, 'UTF-8') ?>">
                                        <span class="leads-stage-btn-label"><?= htmlspecialchars((string) $stageLabel, ENT_QUOTES, 'UTF-8') ?></span>
                                        <span class="leads-stage-count"><?= $stageCount ?></span>
                                    </button>
                                <?php } ?>
                            </div>
                            <select class="form-control leads-fy-select" style="width:auto; flex:0 0 auto;" aria-label="Financial year">
                                <?php foreach ($financialYearOptions as $fyOption) { ?>
                                    <option value="<?= htmlspecialchars((string) $fyOption['value'], ENT_QUOTES, 'UTF-8') ?>" <?= $fyFilter === (string) $fyOption['value'] ? 'selected' : '' ?>><?= htmlspecialchars((string) $fyOption['label'], ENT_QUOTES, 'UTF-8') ?></option>
                                <?php } ?>
                            </select>
                            <?php if ($pendingIntakeCount > 0) { ?>
                            <div class="filter-bar-actions">
                                <a href="crm/lead_intake_pending.php" class="btn btn-warning btn-sm">
                                    <i class="fas fa-user-clock mr-1"></i> Pending (<?= (int) $pendingIntakeCount ?>)
                                </a>
                            </div>
                            <?php } ?>
                        </div>

                        <div class="table-wrap">
                            <table class="crm-leads-table"
                                data-col-lead="<?= !empty($leadsColumnVisibility['lead']) ? '1' : '0' ?>"
                                data-col-guest="<?= !empty($leadsColumnVisibility['guest']) ? '1' : '0' ?>"
                                data-col-dest="<?= !empty($leadsColumnVisibility['dest']) ? '1' : '0' ?>"
                                data-col-date="<?= !empty($leadsColumnVisibility['date']) ? '1' : '0' ?>"
                                data-col-services="<?= !empty($leadsColumnVisibility['services']) ? '1' : '0' ?>"
                                data-col-source="<?= !empty($leadsColumnVisibility['source']) ? '1' : '0' ?>"
                                data-col-assign="<?= !empty($leadsColumnVisibility['assign']) ? '1' : '0' ?>"
                                data-col-stage="<?= !empty($leadsColumnVisibility['stage']) ? '1' : '0' ?>"
                                data-col-actions="<?= !empty($leadsColumnVisibility['actions']) ? '1' : '0' ?>">
                                <thead>
                                    <tr>
                                        <th class="col-ld-lead" data-col-key="lead"><span class="ld-th-label">Lead ID</span><span class="ld-col-resizer" title="Drag to resize"></span></th>
                                        <th class="col-ld-guest" data-col-key="guest"><span class="ld-th-label">Guest</span><span class="ld-col-resizer" title="Drag to resize"></span></th>
                                        <th class="col-ld-dest" data-col-key="dest"><span class="ld-th-label">Destination</span><span class="ld-col-resizer" title="Drag to resize"></span></th>
                                        <th class="col-ld-date" data-col-key="date"><span class="ld-th-label">Travel Date</span><span class="ld-col-resizer" title="Drag to resize"></span></th>
                                        <th class="col-ld-services" data-col-key="services"><span class="ld-th-label">Services</span><span class="ld-col-resizer" title="Drag to resize"></span></th>
                                        <th class="col-ld-source" data-col-key="source"><span class="ld-th-label">Lead Source</span><span class="ld-col-resizer" title="Drag to resize"></span></th>
                                        <th class="col-ld-assign" data-col-key="assign"><span class="ld-th-label">Assigned</span><span class="ld-col-resizer" title="Drag to resize"></span></th>
                                        <th class="col-ld-stage" data-col-key="stage"><span class="ld-th-label">Stage</span><span class="ld-col-resizer" title="Drag to resize"></span></th>
                                        <th class="col-actions" data-col-key="actions"><span class="ld-th-label">Actions</span><span class="ld-col-resizer" title="Drag to resize"></span></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($leadRows)) { ?>
                                        <tr>
                                            <td colspan="9" class="text-center text-muted">No leads found.</td>
                                        </tr>
                                    <?php } else { ?>
                                        <?php foreach ($leadRows as $lead) {
                                            include __DIR__ . '/includes/lead_list_row.php';
                                        } ?>
                                    <?php } ?>
                                </tbody>
                            </table>
                        </div>

                        <div class="pagination-bar">
                            <div class="page-summary">
                                <?php if ($totalLeads > 0) { ?>
                                    Showing <?= number_format($offset + 1) ?>–<?= number_format(min($offset + $perPage, $totalLeads)) ?> of <?= number_format($totalLeads) ?> leads
                                <?php } else { ?>
                                    No leads to display
                                <?php } ?>
                            </div>
                            <div class="pagination-bar-tools">
                                <select class="form-control form-control-sm leads-per-page-select" aria-label="Leads per page">
                                    <?php foreach ([10, 25, 50] as $ppOption) { ?>
                                        <option value="<?= (int) $ppOption ?>" <?= $perPage === $ppOption ? 'selected' : '' ?>><?= (int) $ppOption ?> / page</option>
                                    <?php } ?>
                                </select>
                                <?php if ($totalLeads > 0) { ?>
                                    <nav aria-label="Leads pagination">
                                        <ul class="pagination pagination-sm mb-0">
                                            <li class="page-item <?= $listPage <= 1 ? 'disabled' : '' ?>">
                                                <a class="page-link" href="<?= htmlspecialchars(crmLeadsPageUrl($listPage - 1, $perPage, $fyFilter, $searchFilter, $stageFilter), ENT_QUOTES, 'UTF-8') ?>">Prev</a>
                                            </li>
                                            <?php
                                            $startPage = max(1, $listPage - 2);
                                            $endPage = min($totalPages, $listPage + 2);
                                            for ($p = $startPage; $p <= $endPage; $p++) {
                                            ?>
                                                <li class="page-item <?= $p === $listPage ? 'active' : '' ?>">
                                                    <a class="page-link" href="<?= htmlspecialchars(crmLeadsPageUrl($p, $perPage, $fyFilter, $searchFilter, $stageFilter), ENT_QUOTES, 'UTF-8') ?>"><?= (int) $p ?></a>
                                                </li>
                                            <?php } ?>
                                            <li class="page-item <?= $listPage >= $totalPages ? 'disabled' : '' ?>">
                                                <a class="page-link" href="<?= htmlspecialchars(crmLeadsPageUrl($listPage + 1, $perPage, $fyFilter, $searchFilter, $stageFilter), ENT_QUOTES, 'UTF-8') ?>">Next</a>
                                            </li>
                                        </ul>
                                    </nav>
                                <?php } ?>
                            </div>
                        </div>
                    </div>

                </div>
            </section>

        </div>

        <!-- Send Travel Preference Form / Customer Form Link -->
        <div class="modal fade" id="sendLinkModal" tabindex="-1" role="dialog" aria-labelledby="sendLinkModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered send-link-dialog" role="document">
                <div class="modal-content send-link-shell">
                    <div class="send-link-hd">
                        <div class="send-link-hd-left">
                            <span class="send-link-wa-icon" aria-hidden="true"><i class="fab fa-whatsapp"></i></span>
                            <div>
                                <h5 class="send-link-title" id="sendLinkModalLabel">Send Travel Preference Form</h5>
                                <!-- <p class="send-link-subtitle">Share the form with your guest on WhatsApp</p> -->
                            </div>
                        </div>
                        <button type="button" class="send-link-close" data-dismiss="modal" aria-label="Close">&times;</button>
                    </div>
                    <div class="send-link-bd">
                        <div id="sendLinkLoading" class="send-link-loading">
                            <i class="fas fa-spinner fa-spin mr-1"></i> Generating link…
                        </div>
                        <div id="sendLinkError" class="alert alert-danger small send-link-error d-none mb-0"></div>

                        <div id="sendLinkReady" class="d-none">
                            <div class="sl-guest-card">
                                <div class="sl-guest-main">
                                    <span class="sl-avatar" id="sendLinkAvatar">GT</span>
                                    <div class="sl-guest-fields">
                                        <input type="text" class="sl-input sl-input-name" id="sendLinkGuestName" placeholder="Guest name" autocomplete="off">
                                        <div class="sl-contact-row">
                                            <div class="sl-contact-field">
                                                <i class="fas fa-phone"></i>
                                                <input type="text" class="sl-input" id="sendLinkGuestPhone" placeholder="Phone number" inputmode="tel" autocomplete="off">
                                            </div>
                                            <div class="sl-contact-field">
                                                <i class="far fa-envelope"></i>
                                                <input type="email" class="sl-input" id="sendLinkGuestEmail" placeholder="Email address" inputmode="email" autocomplete="off">
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="sl-section">
                                <div class="sl-section-hd">
                                    <h6 class="sl-section-title"><i class="fab fa-whatsapp"></i> WhatsApp Message Preview</h6>
                                    <p class="sl-section-hint">This is how your message will appear to the guest.</p>
                                </div>
                                <div class="sl-wa-bubble">
                                    <div id="sendLinkPreviewBody"></div>
                                    <div class="sl-wa-meta">
                                        <span id="sendLinkPreviewTime">10:30 AM</span>
                                        <i class="fas fa-check-double" aria-hidden="true"></i>
                                    </div>
                                </div>
                            </div>

                            <input type="text" id="sendLinkUrl" readonly tabindex="-1" aria-hidden="true">
                        </div>
                    </div>
                    <div class="send-link-ft">
                        <button type="button" class="sl-btn sl-btn-outline" data-dismiss="modal">Cancel</button>
                        <div class="send-link-ft-right">
                            <button type="button" class="sl-btn sl-btn-outline-red" id="btnCopySendLink"><i class="far fa-copy"></i> Copy Message</button>
                            <button type="button" class="sl-btn sl-btn-wa" id="btnOpenWhatsAppSendLink"><i class="fab fa-whatsapp"></i> Open WhatsApp</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Leads column settings -->
        <div class="modal fade" id="leadsColumnSettingsModal" tabindex="-1" role="dialog" aria-labelledby="leadsColumnSettingsModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable" role="document">
                <div class="modal-content">
                    <div class="modal-header py-3">
                        <h5 class="modal-title mb-0" id="leadsColumnSettingsModalLabel">
                            <i class="fas fa-columns mr-2 text-muted"></i> Column Settings
                        </h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                    </div>
                    <div class="modal-body">
                        <!-- <p class="leads-col-settings-hint mb-3">Check a column to show it in the table. Uncheck to hide it.</p> -->
                        <div class="leads-col-settings-list" id="leadsColumnSettingsList" role="group" aria-label="Visible columns">
                            <label class="leads-col-settings-item is-locked">
                                <input type="checkbox" class="js-leads-col-toggle" data-col-key="lead" checked disabled>
                                <span class="leads-col-settings-label">Lead ID</span>
                                <span class="leads-col-settings-lock">Required</span>
                            </label>
                            <label class="leads-col-settings-item">
                                <input type="checkbox" class="js-leads-col-toggle" data-col-key="guest"<?= !empty($leadsColumnVisibility['guest']) ? ' checked' : '' ?>>
                                <span class="leads-col-settings-label">Guest</span>
                            </label>
                            <label class="leads-col-settings-item">
                                <input type="checkbox" class="js-leads-col-toggle" data-col-key="dest"<?= !empty($leadsColumnVisibility['dest']) ? ' checked' : '' ?>>
                                <span class="leads-col-settings-label">Destination</span>
                            </label>
                            <label class="leads-col-settings-item">
                                <input type="checkbox" class="js-leads-col-toggle" data-col-key="date"<?= !empty($leadsColumnVisibility['date']) ? ' checked' : '' ?>>
                                <span class="leads-col-settings-label">Travel Date</span>
                            </label>
                            <label class="leads-col-settings-item">
                                <input type="checkbox" class="js-leads-col-toggle" data-col-key="services"<?= !empty($leadsColumnVisibility['services']) ? ' checked' : '' ?>>
                                <span class="leads-col-settings-label">Services</span>
                            </label>
                            <label class="leads-col-settings-item">
                                <input type="checkbox" class="js-leads-col-toggle" data-col-key="source"<?= !empty($leadsColumnVisibility['source']) ? ' checked' : '' ?>>
                                <span class="leads-col-settings-label">Lead Source</span>
                            </label>
                            <label class="leads-col-settings-item">
                                <input type="checkbox" class="js-leads-col-toggle" data-col-key="assign"<?= !empty($leadsColumnVisibility['assign']) ? ' checked' : '' ?>>
                                <span class="leads-col-settings-label">Assigned</span>
                            </label>
                            <label class="leads-col-settings-item">
                                <input type="checkbox" class="js-leads-col-toggle" data-col-key="stage"<?= !empty($leadsColumnVisibility['stage']) ? ' checked' : '' ?>>
                                <span class="leads-col-settings-label">Stage</span>
                            </label>
                            <label class="leads-col-settings-item is-locked">
                                <input type="checkbox" class="js-leads-col-toggle" data-col-key="actions" checked disabled>
                                <span class="leads-col-settings-label">Actions</span>
                                <span class="leads-col-settings-lock">Required</span>
                            </label>
                        </div>
                        <div class="leads-col-settings-actions">
                            <button type="button" class="btn btn-outline-secondary btn-sm" id="btnLeadsColumnsShowAll">Show all</button>
                            <button type="button" class="btn btn-outline-secondary btn-sm" id="btnLeadsColumnsHideOptional">Hide optional</button>
                        </div>
                    </div>
                    <div class="modal-footer py-2">
                        <button type="button" class="btn btn-outline-secondary btn-sm" id="btnLeadsColumnsReset">Reset</button>
                        <button type="button" class="btn btn-primary btn-sm" data-dismiss="modal" id="btnLeadsColumnsDone">Done</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Create Lead modal -->
        <div class="modal fade" id="leadFormModal" tabindex="-1" role="dialog" aria-labelledby="leadFormModalLabel" aria-hidden="true" data-backdrop="static">
            <div class="modal-dialog modal-dialog-centered modal-xl lead-form-dialog" role="document">
                <div class="modal-content lead-form-shell">
                    <div class="modal-header lead-form-hd text-white">
                        <h5 class="modal-title mb-0" id="leadFormModalLabel"><i class="fas fa-user-plus"></i><span>Create Lead</span></h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                    </div>
                    <div class="modal-body lead-form-bd" id="leadFormModalBody">
                        <div class="lead-form-loading">
                            <div><i class="fas fa-spinner fa-spin d-block"></i></div>
                            Loading form…
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="modal fade lead-expand-drawer" id="leadDetailModal" tabindex="-1" role="dialog" aria-labelledby="leadDetailModalLabel" aria-hidden="true">
            <div class="modal-dialog lead-detail-modal-dialog" role="document">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title mb-0" id="leadDetailModalLabel"><i class="fas fa-expand-alt mr-2"></i>Lead Details</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                    </div>
                    <div class="modal-body" id="leadDetailModalBody"></div>
                    <div class="modal-footer py-2">
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-dismiss="modal">Close</button>
                        <button type="button" class="btn btn-primary btn-sm" id="btnLeadExpandEdit">
                            <i class="fas fa-pen mr-1"></i> Edit Lead
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Lead attachments modal -->
        <div class="modal fade" id="leadAttachmentsModal" tabindex="-1" role="dialog" aria-labelledby="leadAttachmentsModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable" role="document">
                <div class="modal-content">
                    <div class="modal-header py-2">
                        <h5 class="modal-title mb-0" id="leadAttachmentsModalLabel"><i class="fas fa-paperclip mr-1 text-muted"></i> Lead Attachments</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                    </div>
                    <div class="modal-body py-3">
                        <div class="small text-muted mb-2" id="leadAttachmentsLeadMeta"></div>
                        <div class="lead-attachments-upload">
                            <label class="d-block font-weight-bold mb-2" for="leadAttachmentFile">Upload file</label>
                            <div class="form-row align-items-center">
                                <div class="col-md-8">
                                    <input type="file" class="form-control-file" id="leadAttachmentFile" accept=".pdf,.jpg,.jpeg,.png,.gif,.webp,.doc,.docx,.xls,.xlsx,.txt,.zip">
                                </div>
                                <div class="col-md-4 text-md-right mt-2 mt-md-0">
                                    <button type="button" class="btn btn-primary btn-sm" id="btnUploadLeadAttachment">
                                        <i class="fas fa-upload mr-1"></i> Upload
                                    </button>
                                </div>
                            </div>
                            <small class="text-muted d-block mt-2">PDF, images, DOC, XLS, TXT or ZIP up to 10MB.</small>
                        </div>
                        <div class="lead-attachments-list">
                            <div class="lead-attachments-loading" id="leadAttachmentsLoading">
                                <i class="fas fa-spinner fa-spin mr-1"></i> Loading attachments…
                            </div>
                            <div class="lead-attachments-empty d-none" id="leadAttachmentsEmpty">No attachments yet.</div>
                            <div id="leadAttachmentsList"></div>
                        </div>
                        <div class="alert alert-danger small mb-0 mt-2 d-none" id="leadAttachmentsError"></div>
                    </div>
                    <div class="modal-footer py-2">
                        <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Close</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- WhatsApp chat modal -->
        <div class="modal fade" id="waChatModal" tabindex="-1" role="dialog" aria-labelledby="waChatTitle" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered" role="document">
                <div class="modal-content">
                    <div class="wa-shell">
                        <div class="wa-header">
                            <div class="wa-avatar" id="waChatAvatar">WA</div>
                            <div class="wa-head-meta">
                                <div class="wa-head-name" id="waChatTitle">WhatsApp</div>
                                <div class="wa-head-sub" id="waChatSubtitle">Select a lead</div>
                            </div>
                            <div class="wa-head-actions">
                                <button type="button" class="wa-icon-btn" id="waChatRefresh" title="Refresh chat"><i class="fas fa-sync-alt"></i></button>
                                <a class="wa-icon-btn" id="waChatOpenExternal" href="#" target="_blank" rel="noopener" title="Open in WhatsApp"><i class="fab fa-whatsapp"></i></a>
                                <button type="button" class="wa-icon-btn" data-dismiss="modal" aria-label="Close"><i class="fas fa-times"></i></button>
                            </div>
                        </div>
                        <div class="wa-messages" id="waChatMessages" aria-live="polite"></div>
                        <div class="wa-composer">
                            <div class="wa-emoji-panel" id="waChatEmojiPanel" aria-hidden="true">
                                <div class="wa-emoji-grid" id="waChatEmojiGrid"></div>
                            </div>
                            <div class="wa-attach-chip" id="waChatAttachChip">
                                <i class="fas fa-paperclip"></i>
                                <span id="waChatAttachName">Attachment</span>
                                <button type="button" id="waChatAttachClear" title="Remove attachment">&times;</button>
                            </div>
                            <div class="wa-template-row" id="waChatTemplateRow">
                                <label for="waChatTemplateSelect">Template</label>
                                <select id="waChatTemplateSelect" aria-label="WhatsApp template">
                                    <option value="">Loading templates…</option>
                                </select>
                            </div>
                            <div class="wa-compose-row">
                                <div class="wa-compose-tools">
                                    <button type="button" class="wa-tool-btn" id="waChatEmojiBtn" title="Emoji"><i class="far fa-smile"></i></button>
                                    <button type="button" class="wa-tool-btn" id="waChatAttachBtn" title="Attach file"><i class="fas fa-paperclip"></i></button>
                                    <input type="file" class="wa-file-input" id="waChatFileInput" accept=".pdf,.jpg,.jpeg,.png,.gif,.webp,.doc,.docx,.xls,.xlsx,.txt,.zip">
                                </div>
                                <div class="wa-input-wrap">
                                    <textarea id="waChatInput" rows="1" placeholder="Type a message" aria-label="Message"></textarea>
                                </div>
                                <button type="button" class="wa-send-btn" id="waChatSendBtn" title="Send"><i class="fas fa-paper-plane"></i></button>
                            </div>
                            <div class="wa-status-bar" id="waChatStatus"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- SMS Templates modal -->
        <div class="modal fade" id="smsTemplatesModal" tabindex="-1" role="dialog" aria-labelledby="smsTemplatesModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered sms-tpl-dialog" role="document">
                <div class="modal-content sms-tpl-shell">
                    <div class="sms-tpl-hd">
                        <h5 class="sms-tpl-title" id="smsTemplatesModalLabel">Sms Templates</h5>
                        <button type="button" class="sms-tpl-close" data-dismiss="modal" aria-label="Close">&times;</button>
                    </div>
                    <div class="sms-tpl-bd">
                        <div class="sms-tpl-meta" id="smsTplLeadMeta"></div>
                        <div class="sms-tpl-tabs" role="tablist">
                            <button type="button" class="sms-tpl-tab is-active" data-sms-tab="email">Email</button>
                            <button type="button" class="sms-tpl-tab" data-sms-tab="followup">Follow-up</button>
                            <button type="button" class="sms-tpl-tab" data-sms-tab="task">Task</button>
                        </div>
                        <div class="sms-tpl-list" id="smsTplList"></div>
                        <div class="sms-tpl-custom-wrap" id="smsTplCustomWrap">
                            <label for="smsTplCustomText">Custom message</label>
                            <textarea id="smsTplCustomText" placeholder="Write your message…"></textarea>
                        </div>
                        <div class="sms-tpl-work-wrap" id="smsTplFollowupWrap">
                            <div class="sms-tpl-work-grid">
                                <div class="is-full">
                                    <label>Follow-up Type</label>
                                    <div class="sms-tpl-type-pills" id="smsTplFollowupTypes">
                                        <button type="button" class="sms-tpl-type-pill is-on" data-type="call">Call</button>
                                        <button type="button" class="sms-tpl-type-pill" data-type="whatsapp">WhatsApp</button>
                                        <button type="button" class="sms-tpl-type-pill" data-type="email">Email</button>
                                        <button type="button" class="sms-tpl-type-pill" data-type="meeting">Meeting</button>
                                        <button type="button" class="sms-tpl-type-pill" data-type="other">Other</button>
                                    </div>
                                </div>
                                <div class="is-full">
                                    <label for="smsTplFollowupTitle">Title</label>
                                    <input type="text" class="form-control" id="smsTplFollowupTitle" maxlength="200" placeholder="Enter follow-up title">
                                </div>
                                <div>
                                    <label for="smsTplFollowupDate">Date</label>
                                    <input type="date" class="form-control" id="smsTplFollowupDate">
                                </div>
                                <div>
                                    <label for="smsTplFollowupTime">Time</label>
                                    <input type="time" class="form-control" id="smsTplFollowupTime">
                                </div>
                                <div>
                                    <label for="smsTplFollowupPriority">Priority</label>
                                    <select class="form-control" id="smsTplFollowupPriority">
                                        <option value="high">High</option>
                                        <option value="medium" selected>Medium</option>
                                        <option value="low">Low</option>
                                    </select>
                                </div>
                                <div>
                                    <label for="smsTplFollowupReminder">Reminder</label>
                                    <select class="form-control" id="smsTplFollowupReminder">
                                        <option value="none">No reminder</option>
                                        <option value="15m">15 minutes before</option>
                                        <option value="30m" selected>30 minutes before</option>
                                        <option value="1h">1 hour before</option>
                                        <option value="1d">1 day before</option>
                                    </select>
                                </div>
                                <div class="is-full">
                                    <label for="smsTplFollowupNotes">Notes</label>
                                    <textarea class="form-control" id="smsTplFollowupNotes" maxlength="500" placeholder="Discussion points or next steps…"></textarea>
                                </div>
                            </div>
                            <div class="sms-tpl-work-result" id="smsTplFollowupResult"></div>
                        </div>
                        <div class="sms-tpl-work-wrap" id="smsTplTaskWrap">
                            <div class="sms-tpl-work-grid">
                                <div>
                                    <label for="smsTplTaskType">Task Type</label>
                                    <select class="form-control" id="smsTplTaskType">
                                        <option value="general">General</option>
                                        <option value="prepare_quotation">Prepare Quotation</option>
                                        <option value="check_payment">Check Payment Status</option>
                                        <option value="send_itinerary">Send Itinerary</option>
                                        <option value="collect_documents">Collect Documents</option>
                                        <option value="call_supplier">Call Supplier</option>
                                        <option value="other">Other</option>
                                    </select>
                                </div>
                                <div>
                                    <label for="smsTplTaskPriority">Priority</label>
                                    <select class="form-control" id="smsTplTaskPriority">
                                        <option value="high">High</option>
                                        <option value="medium" selected>Medium</option>
                                        <option value="low">Low</option>
                                    </select>
                                </div>
                                <div class="is-full">
                                    <label for="smsTplTaskTitle">Title</label>
                                    <input type="text" class="form-control" id="smsTplTaskTitle" maxlength="200" placeholder="Enter task title">
                                </div>
                                <div>
                                    <label for="smsTplTaskDue">Due Date</label>
                                    <input type="date" class="form-control" id="smsTplTaskDue">
                                </div>
                                <div>
                                    <label for="smsTplTaskTime">Time</label>
                                    <input type="time" class="form-control" id="smsTplTaskTime">
                                </div>
                                <div class="is-full">
                                    <label for="smsTplTaskNotes">Description / Notes</label>
                                    <textarea class="form-control" id="smsTplTaskNotes" maxlength="500" placeholder="Add task details…"></textarea>
                                </div>
                            </div>
                            <div class="sms-tpl-work-result" id="smsTplTaskResult"></div>
                        </div>
                        <div class="sms-tpl-api-box d-none" id="smsTplApiBox">
                            <div id="smsTplApiResult" class="sms-tpl-api-result" hidden></div>
                        </div>
                    </div>
                    <div class="sms-tpl-ft">
                        <button type="button" class="sms-tpl-btn sms-tpl-btn-cancel" data-dismiss="modal">Cancel</button>
                        <div class="sms-tpl-ft-right">
                            <button type="button" class="sms-tpl-btn sms-tpl-btn-email d-none" id="btnSmsTplSendEmail">Send Email</button>
                            <button type="button" class="sms-tpl-btn sms-tpl-btn-save d-none" id="btnSmsTplSaveFollowup">Save Follow-up</button>
                            <button type="button" class="sms-tpl-btn sms-tpl-btn-save d-none" id="btnSmsTplSaveTask">Save Task</button>
                            <button type="button" class="sms-tpl-btn sms-tpl-btn-api" id="btnSmsTplSendApi">Send via API</button>
                            <button type="button" class="sms-tpl-btn sms-tpl-btn-wa" id="btnSmsTplSendWhatsApp">Send on WhatsApp</button>
                            <button type="button" class="sms-tpl-btn sms-tpl-btn-sms" id="btnSmsTplSendSms">Send SMS</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Confirm Tour (Book) modal -->
        <div class="modal fade" id="confirmTourModal" tabindex="-1" role="dialog" aria-labelledby="confirmTourModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-xl modal-dialog-scrollable" role="document">
                <div class="modal-content">
                    <div class="modal-header py-2 ct-modal-header">
                        <div>
                            <h5 class="modal-title mb-0" id="confirmTourModalLabel">Confirm Tour</h5>
                            <!-- <p class="ct-subtitle mb-0">Review traveller details, supplier services and confirm the tour.</p> -->
                        </div>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" id="ctQuotationId" value="">
                        <input type="hidden" id="ctGuestName" value="">
                        <input type="hidden" id="ctMobileNo" value="">
                        <input type="hidden" id="ctEmail" value="">
                        <input type="hidden" id="ctGuestAttachmentName" value="">
                        <input type="hidden" id="ctGuestAttachmentPath" value="">

                        <div class="ct-confirm-hero">
                        <div class="ct-primary-card" id="ctPrimaryCard">
                                <div class="ct-primary-head">
                                    <div class="ct-primary-avatar" id="ctPrimaryAvatar">—</div>
                                    <div class="ct-primary-identity">
                                        <div class="ct-primary-line">
                                            <div class="ct-primary-name" id="ctPrimaryName">—</div>
                                            <span class="ct-primary-badge">Primary Traveller</span>
                                </div>
                                <div class="ct-primary-meta">
                                            <span><i class="fas fa-phone-alt"></i><span id="ctPrimaryPhone">—</span></span>
                                            <span><i class="fas fa-envelope"></i><span id="ctPrimaryEmail">—</span></span>
                                        </div>
                                    </div>
                                </div>
                                <div class="ct-primary-stats" aria-label="Tour summary">
                                    <div class="ct-pstat is-destination">
                                        <span class="ct-pstat-icon"><i class="fas fa-map-marker-alt"></i></span>
                                        <div>
                                            <span class="ct-pstat-label">Destination</span>
                                            <span class="ct-pstat-val js-pstat-val">—</span>
                                        </div>
                                    </div>
                                    <div class="ct-pstat is-travel-date">
                                        <span class="ct-pstat-icon"><i class="far fa-calendar-alt"></i></span>
                                        <div>
                                            <span class="ct-pstat-label">Travel Date</span>
                                            <span class="ct-pstat-val js-pstat-val">—</span>
                                        </div>
                                    </div>
                                    <div class="ct-pstat is-departure">
                                        <span class="ct-pstat-icon"><i class="fas fa-plane"></i></span>
                                        <div>
                                            <span class="ct-pstat-label">Ex-City</span>
                                            <span class="ct-pstat-val js-pstat-val">—</span>
                                        </div>
                                    </div>
                                    <div class="ct-pstat is-pax">
                                        <span class="ct-pstat-icon"><i class="fas fa-user-friends"></i></span>
                                        <div>
                                            <span class="ct-pstat-label">PAX</span>
                                            <span class="ct-pstat-val js-pstat-val">—</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="ct-pay-summary" id="ctPaySummary">
                                <div class="ct-pay-head">
                                    <span class="ct-pay-head-icon" aria-hidden="true">
                                        <svg viewBox="0 0 16 16" fill="currentColor">
                                            <rect x="1" y="9" width="3.2" height="6" rx="0.7"></rect>
                                            <rect x="6.4" y="5" width="3.2" height="10" rx="0.7"></rect>
                                            <rect x="11.8" y="1" width="3.2" height="14" rx="0.7"></rect>
                                        </svg>
                                    </span>
                                    Customer Payment
                                </div>
                                <div class="ct-pay-figures">
                                    <div class="ct-pay-fig">
                                        <span class="ct-pay-label">Total Amount</span>
                                        <span class="ct-pay-val js-pay-total">—</span>
                                    </div>
                                    <div class="ct-pay-fig">
                                        <span class="ct-pay-label">Paid Amount</span>
                                        <span class="ct-pay-val js-pay-paid">—</span>
                                    </div>
                                    <div class="ct-pay-fig">
                                        <span class="ct-pay-label">Outstanding</span>
                                        <span class="ct-pay-val is-due js-pay-due">—</span>
                                    </div>
                                </div>
                                <div class="ct-pay-actions">
                                    <button type="button" class="ct-pay-add js-cust-pay-add">
                                        <i class="fas fa-plus"></i> Add Payment
                                    </button>
                                    <button type="button" class="ct-pay-schedule js-cust-pay-view">
                                        <i class="far fa-calendar-alt"></i> View Schedule
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div class="ct-primary-edit d-none" id="ctPrimaryEditPanel">
                            <div class="row">
                                <div class="col-md-4 form-group mb-2">
                                    <label class="ct-label" for="ctGuestNameEdit">Guest Name</label>
                                    <input type="text" class="form-control" id="ctGuestNameEdit" autocomplete="off">
                                </div>
                                <div class="col-md-4 form-group mb-2">
                                    <label class="ct-label" for="ctMobileNoEdit">Mobile No</label>
                                    <input type="text" class="form-control" id="ctMobileNoEdit" autocomplete="off">
                                </div>
                                <div class="col-md-4 form-group mb-2">
                                    <label class="ct-label" for="ctEmailEdit">Email</label>
                                    <input type="email" class="form-control" id="ctEmailEdit" autocomplete="off">
                                </div>
                            </div>
                            <div class="text-right">
                                <button type="button" class="btn btn-sm btn-outline-secondary" id="ctPrimaryEditCancel">Cancel</button>
                                <button type="button" class="btn btn-sm btn-primary" id="ctPrimaryEditApply">Apply</button>
                            </div>
                        </div>

                        <div class="ct-pax-section is-collapsed">
                            <div class="ct-pax-head">
                                <div class="ct-pax-head-main">
                                    <span class="ct-pax-head-icon" aria-hidden="true"><i class="fas fa-user-friends"></i></span>
                                <div>
                                    <div class="ct-pax-title">Travellers (PAX)</div>
                                        <!-- <div class="ct-pax-sub">Review traveller details and confirm the travellers for this tour.</div> -->
                                    </div>
                                </div>
                                <div class="ct-pax-head-actions">
                                    <button type="button" class="btn btn-sm ct-pax-toggle" id="ctPaxToggle" aria-expanded="false" aria-controls="ctPaxTableWrap" title="Show travellers">
                                        <i class="fas fa-chevron-down" aria-hidden="true"></i>
                                    </button>
                                    <button type="button" class="btn btn-sm ct-add-guest-btn" id="ctAddGuestBtn">
                                        <i class="fas fa-plus mr-1"></i> Add Traveller
                                    </button>
                                </div>
                            </div>
                            <div class="ct-pax-table-wrap" id="ctPaxTableWrap">
                                <table class="ct-pax-table" id="ctPaxTable">
                                    <thead>
                                        <tr>
                                            <th style="width:42px;">#</th>
                                            <th>Name</th>
                                            <th style="width:90px;">Type</th>
                                            <th style="width:70px;">Age</th>
                                            <th>Passport</th>
                                            <th style="width:120px;">Documents</th>
                                            <th style="width:120px;">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody id="ctPaxRows">
                                        <tr class="ct-pax-empty"><td colspan="7">No travellers yet. Click Add Traveller.</td></tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <div class="ct-included-block">
                            <div class="ct-included-head">
                                <span class="ct-included-icon" aria-hidden="true"><i class="fas fa-gift"></i></span>
                                <div>
                                    <div class="ct-included-title">What is Included</div>
                                    <!-- <div class="ct-included-sub">Manage supplier services, costs and payments for this tour.</div> -->
                                </div>
                            </div>
                        <div class="ct-included" id="ctIncludedChips"></div>
                        </div>

                        <div class="ct-svc-section-head">
                            <span class="ct-svc-section-icon"><i class="fas fa-database"></i></span>
                            <div>
                                <div class="ct-svc-section-title">Supplier &amp; Services</div>
                                <!-- <div class="ct-svc-section-sub">Manage suppliers, costs and documents for each service.</div> -->
                            </div>
                        </div>
                        <div class="ct-svc-table ct-svc-v2">
                            <div class="ct-detail-head">
                                <div>Service</div>
                                <div>Supplier</div>
                                <div>Attachments</div>
                                <div class="text-right">Total Cost (&#8377;)</div>
                                <div class="text-right">Paid (&#8377;)</div>
                                <div>Status</div>
                                <div>Actions</div>
                            </div>
                            <div id="ctDetailRows"></div>
                        </div>
                    </div>
                    <div class="modal-footer ct-svc-footer ct-svc-footer-v2">
                        <div class="ct-foot-pay" id="ctSvcSummary">
                            <div class="ct-foot-pay-title">
                                <svg viewBox="0 0 16 16" width="16" height="16" fill="currentColor" aria-hidden="true">
                                    <rect x="1" y="9" width="3.2" height="6" rx="0.7"></rect>
                                    <rect x="6.4" y="5" width="3.2" height="10" rx="0.7"></rect>
                                    <rect x="11.8" y="1" width="3.2" height="14" rx="0.7"></rect>
                                </svg>
                                Supplier Payment
                            </div>
                            <div class="ct-foot-metric">
                                <span class="ct-foot-label">Total Amount</span>
                                <span class="ct-foot-val js-foot-total">—</span>
                            </div>
                            <div class="ct-foot-metric">
                                <span class="ct-foot-label">Paid Amount</span>
                                <span class="ct-foot-val is-paid js-foot-paid">—</span>
                            </div>
                            <div class="ct-foot-metric">
                                <span class="ct-foot-label">Outstanding</span>
                                <span class="ct-foot-val is-due js-foot-due">—</span>
                            </div>
                        </div>
                        <div class="ct-svc-footer-actions">
                            <button type="button" class="btn ct-btn-cancel" data-dismiss="modal">Cancel</button>
                            <button type="button" class="btn ct-btn-save" id="ctSaveBtn"><i class="fas fa-suitcase mr-2"></i>Save Tour</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="modal fade" id="askConfirmTourPopup" tabindex="-1" role="dialog" aria-labelledby="askConfirmTourPopupLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered" role="document" style="max-width: 420px;">
                <div class="modal-content" style="border: 0; border-radius: 16px; overflow: hidden;">
                    <div class="modal-body text-center" style="padding: 1.6rem 1.4rem 1.3rem;">
                        <div style="width: 58px; height: 58px; margin: 0 auto 0.8rem; border-radius: 50%; background: #fff1f2; color: #e11d48; display: flex; align-items: center; justify-content: center; font-size: 1.5rem;">
                            <i class="fas fa-suitcase-rolling"></i>
                        </div>
                        <h5 class="mb-2" id="askConfirmTourPopupLabel" style="font-weight: 800;">Confirm Tour</h5>
                        <p class="text-muted mb-3" style="font-size: 0.92rem;">Do you want to confirm this tour?</p>
                        <button type="button" class="btn btn-outline-secondary" data-dismiss="modal" id="askConfirmTourNo" style="min-width: 110px; border-radius: 10px; font-weight: 700;">No</button>
                        <button type="button" class="btn btn-danger ml-2" id="askConfirmTourYes" style="min-width: 110px; border-radius: 10px; font-weight: 700; background: #e11d48; border-color: #e11d48;">Yes</button>
                    </div>
                </div>
            </div>
        </div>

        <div class="modal fade" id="tourConfirmedPopup" tabindex="-1" role="dialog" aria-labelledby="tourConfirmedPopupLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered" role="document" style="max-width: 420px;">
                <div class="modal-content" style="border: 0; border-radius: 16px; overflow: hidden;">
                    <div class="modal-body text-center" style="padding: 1.6rem 1.4rem 1.3rem;">
                        <div style="width: 58px; height: 58px; margin: 0 auto 0.8rem; border-radius: 50%; background: #dcfce7; color: #15803d; display: flex; align-items: center; justify-content: center; font-size: 1.5rem;">
                            <i class="fas fa-check"></i>
                        </div>
                        <h5 class="mb-3" id="tourConfirmedPopupLabel" style="font-weight: 800;">Tour Confirmed</h5>
                        <button type="button" class="btn btn-outline-secondary" id="tourConfirmedOk" style="min-width: 110px; border-radius: 10px; font-weight: 700;">OK</button>
                        <button type="button" class="btn btn-danger ml-2" id="tourConfirmedShow" style="min-width: 140px; border-radius: 10px; font-weight: 700; background: #e11d48; border-color: #e11d48;">Show Booking</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Confirm Tour — traveller documents -->
        <div class="modal fade" id="ctPaxDocsModal" tabindex="-1" role="dialog" aria-labelledby="ctPaxDocsModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable" role="document">
                <div class="modal-content">
                    <div class="modal-header py-2">
                        <div>
                            <h5 class="modal-title mb-0" id="ctPaxDocsModalLabel"><i class="fas fa-paperclip mr-1 text-muted"></i> Traveller Attachments</h5>
                            <div class="small text-muted" id="ctPaxDocsMeta"></div>
                        </div>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                    </div>
                    <div class="modal-body">
                        <div class="ct-docs-note small text-muted mb-3">
                            <i class="fas fa-compress-alt mr-1"></i> One file per document, max 4 MB. Files are compressed automatically before saving.
                        </div>
                        <div class="row" id="ctDocCards"></div>
                    </div>
                    <div class="modal-footer py-2">
                        <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Close</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Confirm Tour — traveller edit -->
        <div class="modal fade" id="ctTravellerModal" tabindex="-1" role="dialog" aria-labelledby="ctTravellerModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered" role="document">
                <div class="modal-content">
                    <div class="modal-header py-2">
                        <h5 class="modal-title" id="ctTravellerModalLabel">Traveller</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" id="ctTravellerEditId" value="">
                        <div class="alert alert-info py-2 px-3 small d-none" id="ctTravellerPrimaryNote">
                            <i class="fas fa-user-check mr-1"></i> Primary Contact — changes also update the lead and contact profile.
                        </div>
                        <div class="form-group d-none" id="ctTravellerSavedWrap">
                            <label class="ct-label" for="ctTravellerSaved">Select saved family / friend</label>
                            <select class="form-control" id="ctTravellerSaved"></select>
                        </div>
                        <div class="form-row">
                            <div class="form-group col-md-7">
                                <label class="ct-label" for="ctTravellerName">Guest Name</label>
                                <input type="text" class="form-control" id="ctTravellerName" autocomplete="off">
                            </div>
                            <div class="form-group col-md-5" id="ctTravellerRelationWrap">
                                <label class="ct-label" for="ctTravellerRelation">Relation</label>
                                <select class="form-control" id="ctTravellerRelation">
                                    <option value="Spouse">Spouse</option>
                                    <option value="Parent">Parent</option>
                                    <option value="Sibling">Sibling</option>
                                    <option value="Son">Son</option>
                                    <option value="Daughter">Daughter</option>
                                    <option value="Friend">Friend</option>
                                    <option value="Relative" selected>Relative</option>
                                    <option value="Other">Other</option>
                                </select>
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group col-md-6">
                                <label class="ct-label" for="ctTravellerMobile">Mobile</label>
                                <input type="text" class="form-control" id="ctTravellerMobile" autocomplete="off">
                            </div>
                            <div class="form-group col-md-6">
                                <label class="ct-label" for="ctTravellerEmail">Email</label>
                                <input type="email" class="form-control" id="ctTravellerEmail" autocomplete="off">
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group col-md-6">
                                <label class="ct-label" for="ctTravellerType">Type</label>
                                <select class="form-control" id="ctTravellerType">
                                    <option value="adult">Adult</option>
                                    <option value="child">Child</option>
                                    <option value="infant">Infant</option>
                                </select>
                            </div>
                            <div class="form-group col-md-6">
                                <label class="ct-label" for="ctTravellerAge">Age</label>
                                <input type="number" min="0" max="120" class="form-control" id="ctTravellerAge" placeholder="Years">
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group col-md-6">
                                <label class="ct-label" for="ctTravellerPassport">Passport No</label>
                                <input type="text" class="form-control" id="ctTravellerPassport" autocomplete="off">
                            </div>
                            <div class="form-group col-md-6">
                                <label class="ct-label" for="ctTravellerPassportExpiry">Passport Expiry</label>
                                <input type="date" class="form-control" id="ctTravellerPassportExpiry">
                            </div>
                        </div>
                        <div class="small text-muted mb-0">
                            <i class="fas fa-paperclip mr-1"></i> Upload documents with the attachment button in the travellers list.
                        </div>
                    </div>
                    <div class="modal-footer py-2">
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-dismiss="modal">Cancel</button>
                        <button type="button" class="btn btn-primary btn-sm" id="ctTravellerSaveBtn">Save Traveller</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Deleted leads (trash) modal -->
        <div class="modal fade" id="deletedLeadsModal" tabindex="-1" role="dialog" aria-labelledby="deletedLeadsModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable" role="document">
                <div class="modal-content">
                    <div class="modal-header py-2">
                        <h5 class="modal-title mb-0" id="deletedLeadsModalLabel"><i class="fas fa-trash-alt mr-1 text-muted"></i> Deleted Leads</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                    </div>
                    <div class="modal-body py-3">
                        <div class="deleted-leads-toolbar">
                            <div class="text-muted small" id="deletedLeadsSummary">Loading…</div>
                            <div class="d-flex flex-wrap align-items-center" style="gap:0.35rem;">
                                <button type="button" class="btn btn-outline-success btn-sm" id="btnDeletedLeadsBulkRestore" disabled>
                                    <i class="fas fa-undo mr-1"></i> Restore selected
                                </button>
                                <button type="button" class="btn btn-outline-danger btn-sm" id="btnDeletedLeadsBulkDelete" disabled>
                                    <i class="fas fa-times-circle mr-1"></i> Delete selected permanently
                                </button>
                            </div>
                        </div>
                        <div class="deleted-leads-table-wrap">
                            <div class="deleted-leads-loading" id="deletedLeadsLoading">
                                <i class="fas fa-spinner fa-spin mr-1"></i> Loading deleted leads…
                            </div>
                            <table class="table table-sm deleted-leads-table mb-0 d-none" id="deletedLeadsTable">
                                <thead>
                                    <tr>
                                        <th style="width:36px;"><input type="checkbox" id="deletedLeadsSelectAll" aria-label="Select all deleted leads"></th>
                                        <th>Lead ID</th>
                                        <th>Guest</th>
                                        <th>Assigned</th>
                                        <th>Deleted</th>
                                        <th style="width:150px;">Action</th>
                                    </tr>
                                </thead>
                                <tbody id="deletedLeadsTableBody"></tbody>
                            </table>
                            <div class="deleted-leads-empty d-none" id="deletedLeadsEmpty">No deleted leads in trash.</div>
                        </div>
                        <div class="deleted-leads-pagination" id="deletedLeadsPagination" aria-label="Deleted leads pagination">
                            <div class="page-summary" id="deletedLeadsPageSummary"></div>
                            <nav>
                                <ul class="pagination pagination-sm mb-0" id="deletedLeadsPaginationList"></ul>
                            </nav>
                        </div>
                    </div>
                    <div class="modal-footer py-2">
                        <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Close</button>
                    </div>
                </div>
            </div>
        </div>

        <?php include __DIR__ . '/includes/quotation_supplier_mail_modal.php'; ?>
        <?php include __DIR__ . '/includes/quotation_share_modal.php'; ?>

        <div class="modal fade" id="leadQuotationPreviewModal" tabindex="-1" role="dialog"
            aria-labelledby="leadQuotationPreviewModalLabel" aria-hidden="true" data-backdrop="static">
            <div class="modal-dialog modal-dialog-centered qp-a4-dialog" role="document">
                <div class="modal-content qp-modal-content">
                    <div class="modal-header qp-modal-header">
                        <div class="qp-modal-title-wrap">
                            <h5 class="modal-title mb-0" id="leadQuotationPreviewModalLabel">
                                <i class="fas fa-eye mr-2"></i>Quotation Preview
                            </h5>
                            <small class="qp-modal-hint">Click any text to edit directly</small>
                            <small class="qp-modal-unsaved d-none ml-2" id="leadQPreviewUnsavedHint">
                                <i class="fas fa-circle" style="font-size:7px;vertical-align:middle;"></i> Unsaved changes
                            </small>
                        </div>
                        <button type="button" class="close qp-modal-close" data-dismiss="modal" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        <div class="lead-q-preview-loading" id="leadQPreviewLoading">
                            <i class="fas fa-spinner fa-spin"></i> Loading preview…
                        </div>
                        <iframe class="lead-q-preview-frame d-none" id="leadQPreviewFrame"
                            title="Quotation Preview" src="about:blank"></iframe>
                    </div>
                    <div class="modal-footer qp-modal-footer">
                        <a href="#" class="Btn lead-q-preview-edit-btn" id="leadQPreviewEditBtn" title="Open full quotation editor">
                            Edit
                            <svg viewBox="0 0 512 512" class="svg" aria-hidden="true" focusable="false">
                                <path d="M410.3 231l11.3-11.3-33.9-33.9-62.1-62.1L291.7 89.8l-11.3 11.3-22.6 22.6L58.6 322.9c-10.4 10.4-18 23.3-22.2 37.4L1 480.7c-2.5 8.4-.2 17.5 6.1 23.7s15.3 8.5 23.7 6.1l120.3-35.4c14.1-4.2 27-11.8 37.4-22.2L387.7 253.7 410.3 231zM160 399.4l-9.1 22.7c-4 3.1-8.5 5.4-13.3 6.9L59.4 452l23-78.1c1.4-4.9 3.8-9.4 6.9-13.3l22.7-9.1v32c0 8.8 7.2 16 16 16h32zM362.7 18.7L348.3 33.2 325.7 55.8 314.3 67.1l33.9 33.9 62.1 62.1 33.9 33.9 11.3-11.3 22.6-22.6 14.5-14.5c25-25 25-65.5 0-90.5L453.3 18.7c-25-25-65.5-25-90.5 0zm-47.4 168l-144 144c-6.2 6.2-16.4 6.2-22.6 0s-6.2-16.4 0-22.6l144-144c6.2-6.2 16.4-6.2 22.6 0s6.2 16.4 0 22.6z"></path>
                            </svg>
                        </a>
                        <button type="button" class="btn btn-success btn-sm d-none" id="leadQPreviewSaveBtn" disabled>
                            <i class="fas fa-save mr-1"></i>Save Changes
                        </button>
                        <button type="button" class="qp-dl-btn" id="leadQPreviewDownloadBtn" title="Download PDF">
                            <span class="qp-dl-btn__text">Download</span>
                            <span class="qp-dl-btn__icon" aria-hidden="true">
                                <svg class="qp-dl-btn__svg" data-name="Layer 2" viewBox="0 0 35 35" xmlns="http://www.w3.org/2000/svg">
                                    <path d="M17.5,22.131a1.249,1.249,0,0,1-1.25-1.25V2.187a1.25,1.25,0,0,1,2.5,0V20.881A1.25,1.25,0,0,1,17.5,22.131Z"></path>
                                    <path d="M17.5,22.693a3.189,3.189,0,0,1-2.262-.936L8.487,15.006a1.249,1.249,0,0,1,1.767-1.767l6.751,6.751a.7.7,0,0,0,.99,0l6.751-6.751a1.25,1.25,0,0,1,1.768,1.767l-6.752,6.751A3.191,3.191,0,0,1,17.5,22.693Z"></path>
                                    <path d="M31.436,34.063H3.564A3.318,3.318,0,0,1,.25,30.749V22.011a1.25,1.25,0,0,1,2.5,0v8.738a.815.815,0,0,0,.814.814H31.436a.815.815,0,0,0,.814-.814V22.011a1.25,1.25,0,1,1,2.5,0v8.738A3.318,3.318,0,0,1,31.436,34.063Z"></path>
                                </svg>
                            </span>
                        </button>
                        <button type="button" class="qp-print-btn" id="leadQPreviewPrintBtn" title="Print">
                            <span class="qp-printer-wrapper">
                                <span class="qp-printer-container">
                                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 92 75" aria-hidden="true" focusable="false">
                                        <path
                                            stroke-width="5"
                                            stroke="black"
                                            d="M12 37.5H80C85.2467 37.5 89.5 41.7533 89.5 47V69C89.5 70.933 87.933 72.5 86 72.5H6C4.067 72.5 2.5 70.933 2.5 69V47C2.5 41.7533 6.75329 37.5 12 37.5Z"
                                        ></path>
                                        <mask fill="white" id="qp-print-mask-lead">
                                            <path
                                                d="M12 12C12 5.37258 17.3726 0 24 0H57C70.2548 0 81 10.7452 81 24V29H12V12Z"
                                            ></path>
                                        </mask>
                                        <path
                                            mask="url(#qp-print-mask-lead)"
                                            fill="black"
                                            d="M7 12C7 2.61116 14.6112 -5 24 -5H57C73.0163 -5 86 7.98374 86 24H76C76 13.5066 67.4934 5 57 5H24C20.134 5 17 8.13401 17 12H7ZM81 29H12H81ZM7 29V12C7 2.61116 14.6112 -5 24 -5V5C20.134 5 17 8.13401 17 12V29H7ZM57 -5C73.0163 -5 86 7.98374 86 24V29H76V24C76 13.5066 67.4934 5 57 5V-5Z"
                                        ></path>
                                        <circle fill="black" r="3" cy="49" cx="78"></circle>
                                    </svg>
                                </span>
                                <span class="qp-printer-page-wrapper">
                                    <span class="qp-printer-page"></span>
                                </span>
                            </span>
                            Print
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <?php include __DIR__ . '/../includes/footer-links.php'; ?>
    <script src="plugins/sweetalert2/sweetalert2.min.js"></script>

    </div>

<script>
(function () {
    var leadRowsData = <?= json_encode($leadRows, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
    var destinationLookup = <?= json_encode($destinationLookup, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
    var leadFormUrl = 'crm/lead_add.php?embed=1';
    var leadsListPerPage = <?= (int) $perPage ?>;
    var leadsListFy = <?= json_encode($fyFilter, JSON_UNESCAPED_UNICODE) ?>;
    var leadsListSearch = <?= json_encode($searchFilter, JSON_UNESCAPED_UNICODE) ?>;
    var leadsListStage = <?= json_encode($stageFilter, JSON_UNESCAPED_UNICODE) ?>;
    var leadsHighlightId = <?= (int) $highlightLeadId ?>;
    var leadsSearchDebounceTimer = null;
    var sendLinkDefaultFields = <?= json_encode($sendLinkDefaultFields, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
    var sendLinkCompanyName = <?= json_encode($sendLinkCompanyName, JSON_UNESCAPED_UNICODE) ?>;
    var smsTplAgentName = <?= json_encode((string) ($_SESSION['name'] ?? 'Team'), JSON_UNESCAPED_UNICODE) ?>;
    var whatsappApiStatus = <?= json_encode($whatsappApiStatus, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
    var Q_SUPPLIER_MAIL_CATALOG = <?= json_encode($qSupplierMailCatalog, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?: '[]' ?>;
    var Q_DESTINATION_NAME_TO_ID = <?= json_encode($qDestinationNameToId, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?: '{}' ?>;
    window.Q_SUPPLIER_MAIL_CATALOG = Q_SUPPLIER_MAIL_CATALOG;
    window.Q_DESTINATION_NAME_TO_ID = Q_DESTINATION_NAME_TO_ID;

    if (leadsHighlightId > 0) {
        window.setTimeout(function () {
            var row = document.querySelector('tr.is-lead-highlight');
            if (!row) {
                return;
            }
            var wrap = row.closest('.table-wrap');
            if (wrap) {
                var top = row.getBoundingClientRect().top - wrap.getBoundingClientRect().top + wrap.scrollTop;
                wrap.scrollTop = Math.max(0, top - (wrap.clientHeight / 2) + (row.offsetHeight / 2));
            } else {
                row.scrollIntoView({ block: 'center' });
            }
        }, 80);
    }

    /* Keep table pane height within the viewport; footer scrolls with the page */
    var leadsTablePaneResizeTimer = null;
    function syncLeadsTablePaneHeight() {
        var wrap = document.querySelector('.crm-leads-ui .table-wrap');
        if (!wrap) {
            return;
        }
        var top = wrap.getBoundingClientRect().top;
        var bottomGap = 16;
        var available = Math.floor(window.innerHeight - top - bottomGap);
        wrap.style.maxHeight = Math.max(220, available) + 'px';
    }
    function scheduleLeadsTablePaneHeight() {
        if (leadsTablePaneResizeTimer) {
            window.clearTimeout(leadsTablePaneResizeTimer);
        }
        leadsTablePaneResizeTimer = window.setTimeout(syncLeadsTablePaneHeight, 50);
    }
    window.addEventListener('resize', scheduleLeadsTablePaneHeight);
    window.addEventListener('resize', function () {
        if (typeof leadsRedistributeColumnWidths === 'function') {
            leadsRedistributeColumnWidths(leadsLoadColumnVisibility());
        }
    });
    window.addEventListener('load', syncLeadsTablePaneHeight);
    $(document).on('collapsed.lte.pushmenu shown.lte.pushmenu', scheduleLeadsTablePaneHeight);
    $(function () {
        syncLeadsTablePaneHeight();
        window.setTimeout(syncLeadsTablePaneHeight, 120);
        window.setTimeout(syncLeadsTablePaneHeight, 400);
        var scrollRoot = document.querySelector('.crm-leads-ui .content-wrapper');
        if (scrollRoot) {
            scrollRoot.addEventListener('scroll', scheduleLeadsTablePaneHeight, { passive: true });
        }
    });

    var $modal = $('#leadFormModal');
    var $body = $('#leadFormModalBody');
    var loadSeq = 0;

    function showLeadFormLoading() {
        $body.html(
            '<div class="lead-form-loading">' +
            '<div><i class="fas fa-spinner fa-spin d-block"></i></div>Loading form…</div>'
        );
    }

    function loadLeadForm(editLead) {
        var seq = ++loadSeq;
        showLeadFormLoading();
        $body.load(leadFormUrl, function (response, status) {
            if (seq !== loadSeq) {
                return;
            }
            if (status === 'error' || !$.trim(response)) {
                $body.html('<div class="lead-form-error"><i class="fas fa-exclamation-triangle mr-2"></i>Could not load the lead form. Please try again.</div>');
                return;
            }
            var $form = $body.find('form.crm-lead-create-form').first();
            if (!$form.length) {
                return;
            }

            if (editLead) {
                var prefill = $.extend({}, editLead.payload || {}, {
                    customer_name: editLead.customer_name || '',
                    customer_phone: editLead.customer_phone || '',
                    customer_email: editLead.customer_email || '',
                    lead_source: editLead.lead_source || (editLead.payload ? editLead.payload.lead_source : '') || '',
                    referred_by: editLead.referred_by || (editLead.payload ? editLead.payload.referred_by : '') || '',
                    referred_contact_source: editLead.referred_contact_source || (editLead.payload ? editLead.payload.referred_contact_source : '') || '',
                    referred_contact_id: editLead.referred_contact_id || (editLead.payload ? editLead.payload.referred_contact_id : '') || '',
                    assign_to: editLead.assign_to || (editLead.payload ? editLead.payload.assign_to : '') || '',
                    itinerary_total_nights: (editLead.itinerary_total_nights != null && editLead.itinerary_total_nights !== '')
                        ? editLead.itinerary_total_nights
                        : ((editLead.payload && editLead.payload.itinerary_total_nights != null)
                            ? editLead.payload.itinerary_total_nights
                            : '')
                });
                if (prefill.itinerary_total_nights === '' || prefill.itinerary_total_nights == null || Number(prefill.itinerary_total_nights) < 1) {
                    var nightMap = (editLead.payload && editLead.payload.itinerary_dest_nights) || {};
                    var nightSum = 0;
                    if (nightMap && typeof nightMap === 'object') {
                        Object.keys(nightMap).forEach(function (k) {
                            nightSum += Math.max(parseInt(nightMap[k], 10) || 0, 0);
                        });
                    }
                    if (nightSum > 0) {
                        prefill.itinerary_total_nights = nightSum;
                    }
                }
                $form.attr('data-save-url', 'crm/ajax/update_lead.php');
                $form.find('input[name="lead_id"]').remove();
                $form.prepend('<input type="hidden" name="lead_id" value="' + editLead.id + '">');
                $form.attr('data-lead-prefill', JSON.stringify(prefill));
            }

            if (typeof window.initLeadCreateForm === 'function') {
                window.initLeadCreateForm($form[0]);
            }

            if (editLead) {
                $form.find('.js-lead-submit-btn').html('Update Lead <i class="fas fa-arrow-right"></i>');
            } else {
                $form.find('.js-lead-submit-btn').html('Create Lead <i class="fas fa-arrow-right"></i>');
            }
        });
    }

    function findLeadRowById(leadId) {
        leadId = Number(leadId || 0);
        if (!leadId) {
            return null;
        }
        for (var i = 0; i < leadRowsData.length; i++) {
            if (Number(leadRowsData[i].id) === leadId) {
                return leadRowsData[i];
            }
        }
        return null;
    }

    function openLeadFormModal(editLead) {
        loadSeq++;
        $('#leadFormModalLabel').html(
            editLead
                ? '<i class="fas fa-user-edit"></i><span>Edit Lead</span>'
                : '<i class="fas fa-user-plus"></i><span>Create Lead</span>'
        );
        $modal.modal('show');
        loadLeadForm(editLead);
    }

    function openLeadEditModal(leadId) {
        var lead = findLeadRowById(leadId);
        if (!lead) {
            window.alert('Could not load lead details for editing.');
            return;
        }
        openLeadFormModal(lead);
    }

    function openConfirmedToursTab() {
        var path = 'crm/bookings.php';
        var title = 'All Bookings';
        try {
            if (window.parent && window.parent !== window && window.parent.MZTabWorkspace
                && typeof window.parent.MZTabWorkspace.open === 'function') {
                window.parent.MZTabWorkspace.open(path, title, { pushHistory: true });
                return;
            }
        } catch (err) { /* ignore */ }
        try {
            if (window.parent && window.parent !== window) {
                window.parent.postMessage({ type: 'mz-tabs-open', path: path, title: title }, '*');
                return;
            }
        } catch (errMsg) { /* ignore */ }
        if (window.MZTabWorkspace && typeof window.MZTabWorkspace.open === 'function') {
            window.MZTabWorkspace.open(path, title, { pushHistory: true });
            return;
        }
        window.location.href = path;
    }

    $('#btnOpenConfirmedTours').on('click', function (e) {
        e.preventDefault();
        openConfirmedToursTab();
    });

    $('#btnOpenLeadFormCreate').on('click', function () {
        openLeadFormModal();
    });

    $('#btnImportLeads').on('click', function () {
        window.alert('Lead import will be available soon. Please create leads manually or share the customer form link for now.');
    });

    var LEADS_COL_SAVE_URL = 'crm/ajax/save_leads_column_settings.php';
    var LEADS_COL_WIDTHS_KEY = 'crm_leads_col_widths_v5';
    var LEADS_TABLE_COLUMNS = [
        { key: 'lead', className: 'col-ld-lead', label: 'Lead ID', locked: true, weight: 16, minWidth: 100 },
        { key: 'guest', className: 'col-ld-guest', label: 'Guest', locked: false, weight: 14, minWidth: 96 },
        { key: 'dest', className: 'col-ld-dest', label: 'Destination', locked: false, weight: 14, minWidth: 96 },
        { key: 'date', className: 'col-ld-date', label: 'Travel Date', locked: false, weight: 9, minWidth: 88 },
        { key: 'services', className: 'col-ld-services', label: 'Services', locked: false, weight: 10, minWidth: 80 },
        { key: 'source', className: 'col-ld-source', label: 'Lead Source', locked: false, weight: 11, minWidth: 88 },
        { key: 'assign', className: 'col-ld-assign', label: 'Assigned', locked: false, weight: 9, minWidth: 88 },
        { key: 'stage', className: 'col-ld-stage', label: 'Stage', locked: false, weight: 5, minWidth: 88, maxWidth: 110 },
        /* 5 × 28px buttons + 4 × 4px gaps + cell padding ≈ 180px — never shrink */
        { key: 'actions', className: 'col-actions', label: 'Actions', locked: true, fixedWidth: '11.25rem', minWidth: 180 }
    ];
    var leadsColumnVisibilityState = <?= json_encode($leadsColumnVisibility, JSON_UNESCAPED_UNICODE) ?>;
    var leadsColumnSaveTimer = null;
    var leadsColumnSaveXhr = null;
    var leadsColumnWidthsState = null;
    var leadsColResizeState = null;

    function leadsDefaultColumnVisibility() {
        var vis = {};
        LEADS_TABLE_COLUMNS.forEach(function (col) {
            vis[col.key] = true;
        });
        return vis;
    }

    function leadsColumnMeta(key) {
        for (var i = 0; i < LEADS_TABLE_COLUMNS.length; i++) {
            if (LEADS_TABLE_COLUMNS[i].key === key) {
                return LEADS_TABLE_COLUMNS[i];
            }
        }
        return null;
    }

    function leadsColumnIsVisible(col, state) {
        if (col.locked) {
            return true;
        }
        return !state || state[col.key] !== false;
    }

    function leadsLoadColumnWidths() {
        if (leadsColumnWidthsState && typeof leadsColumnWidthsState === 'object') {
            return leadsColumnWidthsState;
        }
        try {
            var raw = window.localStorage.getItem(LEADS_COL_WIDTHS_KEY);
            var parsed = raw ? JSON.parse(raw) : null;
            leadsColumnWidthsState = (parsed && typeof parsed === 'object') ? parsed : {};
        } catch (err) {
            leadsColumnWidthsState = {};
        }
        return leadsColumnWidthsState;
    }

    function leadsSaveColumnWidths(widths) {
        leadsColumnWidthsState = widths && typeof widths === 'object' ? widths : {};
        try {
            window.localStorage.setItem(LEADS_COL_WIDTHS_KEY, JSON.stringify(leadsColumnWidthsState));
        } catch (err) {}
        return leadsColumnWidthsState;
    }

    function leadsClearColumnWidths() {
        leadsColumnWidthsState = {};
        try {
            window.localStorage.removeItem(LEADS_COL_WIDTHS_KEY);
        } catch (err) {}
    }

    function leadsParseFixedWidthPx(fixedWidth) {
        if (!fixedWidth) {
            return 0;
        }
        var str = String(fixedWidth);
        if (str.indexOf('rem') !== -1) {
            var rem = parseFloat(str);
            if (isNaN(rem)) return 0;
            var root = parseFloat(window.getComputedStyle(document.documentElement).fontSize) || 16;
            return Math.round(rem * root);
        }
        var px = parseFloat(str);
        return isNaN(px) ? 0 : Math.round(px);
    }

    function leadsSetColumnCellsWidth($table, col, widthPx) {
        var widthVal = Math.round(widthPx) + 'px';
        var $cells = $table.find('.' + col.className);
        if (col.key === 'services') {
            $cells = $cells.add($table.find('.col-services'));
        }
        if (col.key === 'stage') {
            $cells = $cells.add($table.find('.col-stage'));
        }
        $cells.css({
            width: widthVal,
            maxWidth: widthVal,
            minWidth: 0
        });
    }

    function leadsCaptureCurrentColumnWidths($table, state) {
        var widths = {};
        var $ths = $table.find('thead th[data-col-key]');
        $ths.each(function () {
            var key = String($(this).attr('data-col-key') || '');
            var meta = leadsColumnMeta(key);
            if (!key || !meta || !leadsColumnIsVisible(meta, state)) {
                return;
            }
            var w = Math.round($(this).outerWidth());
            if (w > 0) {
                widths[key] = w;
            }
        });
        return widths;
    }

    function leadsGetTableWrapWidth($table) {
        var $wrap = $table.closest('.table-wrap');
        var w = $wrap.length ? $wrap.innerWidth() : 0;
        if (!(w > 0)) {
            w = $table.parent().innerWidth() || window.innerWidth || 1000;
        }
        // Leave room for vertical scrollbar + borders so the Actions column is never clipped.
        var scrollbar = 0;
        if ($wrap.length && $wrap[0].scrollHeight > $wrap[0].clientHeight) {
            scrollbar = Math.max(0, $wrap[0].offsetWidth - $wrap[0].clientWidth);
        }
        return Math.max(320, Math.floor(w) - Math.max(12, scrollbar + 4));
    }

    function leadsColIsWidthProtected(col) {
        return !!(col && (col.fixedWidth || col.key === 'actions'));
    }

    function leadsEventClientX(e) {
        var src = e.originalEvent || e;
        var touch = (src.touches && src.touches[0]) || (src.changedTouches && src.changedTouches[0]);
        if (touch && typeof touch.clientX === 'number') {
            return touch.clientX;
        }
        return typeof e.clientX === 'number' ? e.clientX : null;
    }

    function leadsApplyFittedColumnWidths($table, state, widthsMap, fitToWrap, lockKey) {
        var visible = [];
        var total = 0;
        var leadsMobileList = window.matchMedia('(max-width: 767.98px)').matches;
        lockKey = lockKey ? String(lockKey) : '';
        LEADS_TABLE_COLUMNS.forEach(function (col) {
            if (!leadsColumnIsVisible(col, state)) {
                $table.find('.' + col.className).css({ width: '', maxWidth: '', minWidth: '' });
                if (col.key === 'services') {
                    $table.find('.col-services').css({ width: '', maxWidth: '', minWidth: '' });
                }
                if (col.key === 'stage') {
                    $table.find('.col-stage').css({ width: '', maxWidth: '', minWidth: '' });
                }
                return;
            }
            var w = parseInt(widthsMap[col.key], 10);
            if (!(w > 0)) {
                w = col.minWidth || 100;
            }
            w = Math.max(col.minWidth || 40, w);
            if (col.fixedWidth && !leadsMobileList) {
                w = Math.max(w, leadsParseFixedWidthPx(col.fixedWidth) || (col.minWidth || 90));
            }
            if (!leadsMobileList) {
                // While dragging a column, do not clamp that column's maxWidth — let the user widen it.
                if (col.maxWidth && col.key !== lockKey) {
                    w = Math.min(w, col.maxWidth);
                } else if (col.maxWidth && col.key === lockKey) {
                    // Soft ceiling so a single drag cannot blow past ~1.5× configured max.
                    w = Math.min(w, Math.max(col.maxWidth, Math.round(col.maxWidth * 1.5)));
                }
            }
            visible.push({ col: col, width: w });
            total += w;
        });
        if (!visible.length) {
            return 0;
        }

        var wrapW = leadsGetTableWrapWidth($table);
        if (leadsMobileList) {
            fitToWrap = false;
        }
        if (fitToWrap && total > 0 && wrapW > 0) {
            if (total > wrapW) {
                // Shrink other columns only — Actions keeps full fixed width (no horizontal scroll).
                var protectedItems = [];
                var flexibleItems = [];
                var reserved = 0;
                visible.forEach(function (item) {
                    if (item.col.key === 'actions' || item.col.key === lockKey) {
                        protectedItems.push(item);
                        reserved += item.width;
                    } else {
                        flexibleItems.push(item);
                    }
                });
                var remain = Math.max(0, wrapW - reserved);
                if (flexibleItems.length) {
                    var flexTotal = 0;
                    flexibleItems.forEach(function (item) { flexTotal += item.width; });
                    var usedF = 0;
                    // Soft floor while fitting; may go below preferred minWidth to avoid overflow.
                    var hardFloor = 56;
                    flexibleItems.forEach(function (item, idx) {
                        var preferredMin = item.col.minWidth || hardFloor;
                        var floor = Math.min(preferredMin, hardFloor);
                        if (idx === flexibleItems.length - 1) {
                            item.width = Math.max(floor, remain - usedF);
                        } else {
                            var next = Math.max(
                                floor,
                                Math.floor(remain * (item.width / Math.max(1, flexTotal)))
                            );
                            if (item.col.maxWidth) {
                                next = Math.min(next, item.col.maxWidth);
                            }
                            item.width = next;
                            usedF += item.width;
                        }
                    });
                    // If preferred mins still overflowed the budget, force-fit proportionally.
                    var flexSum = 0;
                    flexibleItems.forEach(function (item) { flexSum += item.width; });
                    if (flexSum > remain && remain > 0) {
                        var usedForce = 0;
                        flexibleItems.forEach(function (item, idx) {
                            if (idx === flexibleItems.length - 1) {
                                item.width = Math.max(hardFloor, remain - usedForce);
                            } else {
                                item.width = Math.max(
                                    hardFloor,
                                    Math.floor(remain * (item.width / Math.max(1, flexSum)))
                                );
                                usedForce += item.width;
                            }
                        });
                    }
                } else if (reserved > wrapW) {
                    // Only non-actions protected left — scale those, never Actions.
                    var usedP = 0;
                    var scalable = protectedItems.filter(function (item) {
                        return item.col.key !== 'actions';
                    });
                    var actionsW = 0;
                    protectedItems.forEach(function (item) {
                        if (item.col.key === 'actions') {
                            actionsW = item.width;
                        }
                    });
                    var scaleBudget = Math.max(1, wrapW - actionsW);
                    var scaleFrom = Math.max(1, reserved - actionsW);
                    scalable.forEach(function (item, idx) {
                        if (idx === scalable.length - 1) {
                            item.width = Math.max(item.col.minWidth || 1, scaleBudget - usedP);
                        } else {
                            item.width = Math.max(
                                item.col.minWidth || 1,
                                Math.floor(item.width * (scaleBudget / scaleFrom))
                            );
                            usedP += item.width;
                        }
                    });
                }
            } else if (total < wrapW) {
                // Grow only non-protected / uncapped columns; keep Actions tight.
                var growable = [];
                var growTotal = 0;
                visible.forEach(function (item) {
                    if (item.col.key === lockKey || item.col.key === 'actions') {
                        return;
                    }
                    if (!leadsColIsWidthProtected(item.col) && !item.col.maxWidth) {
                        growable.push(item);
                        growTotal += item.width;
                    }
                });
                var extra = wrapW - total;
                if (growable.length && growTotal > 0 && extra > 0) {
                    var usedG = 0;
                    growable.forEach(function (item, idx) {
                        var add;
                        if (idx === growable.length - 1) {
                            add = extra - usedG;
                        } else {
                            add = Math.floor(extra * (item.width / growTotal));
                            usedG += add;
                        }
                        item.width += Math.max(0, add);
                    });
                }
            }
            total = wrapW;
        }

        visible.forEach(function (item) {
            leadsSetColumnCellsWidth($table, item.col, item.width);
        });

        if (leadsMobileList) {
            var mobileTotal = 0;
            visible.forEach(function (item) { mobileTotal += item.width; });
            $table.css({
                width: mobileTotal + 'px',
                minWidth: mobileTotal + 'px',
                maxWidth: 'none'
            });
            return mobileTotal;
        }

        $table.css({
            width: '100%',
            minWidth: '0',
            maxWidth: '100%'
        });
        return total;
    }

    function leadsRedistributeColumnWidths(state) {
        var $table = $('.crm-leads-ui table.crm-leads-table');
        if (!$table.length) {
            return;
        }

        if (window.matchMedia('(max-width: 767.98px)').matches) {
            var savedMobileWidths = leadsLoadColumnWidths();
            var mobileWidths = {};
            LEADS_TABLE_COLUMNS.forEach(function (col) {
                if (!leadsColumnIsVisible(col, state)) {
                    return;
                }
                var mobileW = col.minWidth || 100;
                if (col.fixedWidth) {
                    mobileW = Math.max(mobileW, leadsParseFixedWidthPx(col.fixedWidth) || mobileW);
                }
                if (savedMobileWidths && savedMobileWidths[col.key] > 0) {
                    mobileW = Math.max(col.minWidth || 40, parseInt(savedMobileWidths[col.key], 10) || mobileW);
                }
                mobileWidths[col.key] = mobileW;
            });
            leadsApplyFittedColumnWidths($table, state, mobileWidths, false);
            return;
        }

        var savedWidths = leadsLoadColumnWidths();
        var hasCustom = false;
        Object.keys(savedWidths || {}).forEach(function (k) {
            if (savedWidths[k] > 0) {
                hasCustom = true;
            }
        });

        var wrapW = leadsGetTableWrapWidth($table);
        var widthsMap = {};
        var visibleFlexible = [];
        var totalWeight = 0;
        var fixedBudget = 0;

        LEADS_TABLE_COLUMNS.forEach(function (col) {
            if (!leadsColumnIsVisible(col, state)) {
                return;
            }
            if (hasCustom && savedWidths[col.key] > 0) {
                var savedW = Math.max(col.minWidth || 80, parseInt(savedWidths[col.key], 10) || 0);
                if (col.maxWidth) {
                    savedW = Math.min(savedW, col.maxWidth);
                }
                widthsMap[col.key] = savedW;
                return;
            }
            if (col.fixedWidth && !hasCustom) {
                widthsMap[col.key] = Math.max(col.minWidth || 80, leadsParseFixedWidthPx(col.fixedWidth) || (col.minWidth || 120));
                fixedBudget += widthsMap[col.key];
                return;
            }
            visibleFlexible.push(col);
            totalWeight += Number(col.weight) || 1;
        });

        if (!hasCustom) {
            var remain = Math.max(wrapW - fixedBudget, visibleFlexible.length * 80);
            if (visibleFlexible.length && totalWeight > 0) {
                var used = 0;
                visibleFlexible.forEach(function (col, idx) {
                    var w;
                    if (idx === visibleFlexible.length - 1) {
                        w = Math.max(col.minWidth || 80, remain - used);
                    } else {
                        w = Math.max(col.minWidth || 80, Math.floor(remain * ((Number(col.weight) || 1) / totalWeight)));
                        used += w;
                    }
                    if (col.maxWidth) {
                        w = Math.min(w, col.maxWidth);
                    }
                    widthsMap[col.key] = w;
                });
            }
        } else if (visibleFlexible.length && totalWeight > 0) {
            var assigned = 0;
            Object.keys(widthsMap).forEach(function (k) { assigned += widthsMap[k]; });
            var remainCustom = Math.max(wrapW - assigned, visibleFlexible.length * 80);
            var usedC = 0;
            visibleFlexible.forEach(function (col, idx) {
                var w;
                if (idx === visibleFlexible.length - 1) {
                    w = Math.max(col.minWidth || 80, remainCustom - usedC);
                } else {
                    w = Math.max(col.minWidth || 80, Math.floor(remainCustom * ((Number(col.weight) || 1) / totalWeight)));
                    usedC += w;
                }
                if (col.maxWidth) {
                    w = Math.min(w, col.maxWidth);
                }
                widthsMap[col.key] = w;
            });
        }

        // Always fit within the page width (scale down if needed).
        leadsApplyFittedColumnWidths($table, state, widthsMap, true);
    }

    function leadsStartColumnResize(e, $th) {
        e.preventDefault();
        e.stopPropagation();
        var $table = $th.closest('table.crm-leads-table');
        var key = String($th.attr('data-col-key') || '');
        var meta = leadsColumnMeta(key);
        if (!$table.length || !meta) {
            return;
        }
        var state = leadsLoadColumnVisibility();
        // Capture live widths as the drag baseline — do not redistribute first
        // (that was clamping Status back to maxWidth and undoing the drag).
        var widths = leadsCaptureCurrentColumnWidths($table, state);
        leadsSaveColumnWidths(widths);

        var startX = leadsEventClientX(e);
        if (startX == null) {
            startX = 0;
        }
        var startW = Math.round($th.outerWidth());
        leadsColResizeState = {
            key: key,
            meta: meta,
            $table: $table,
            $th: $th,
            startX: startX,
            startW: startW,
            minW: meta.minWidth || 80,
            widths: widths
        };
        $table.addClass('is-col-resizing');
        $th.find('.ld-col-resizer').addClass('is-active');
    }

    function leadsMoveColumnResize(e) {
        if (!leadsColResizeState) {
            return;
        }
        var clientX = leadsEventClientX(e);
        if (clientX == null) {
            return;
        }
        e.preventDefault();
        var delta = clientX - leadsColResizeState.startX;
        var nextW = Math.max(leadsColResizeState.minW, Math.round(leadsColResizeState.startW + delta));
        var widths = $.extend({}, leadsColResizeState.widths || leadsLoadColumnWidths());
        widths[leadsColResizeState.key] = nextW;
        // Keep all columns inside the page while dragging; lock the active column width.
        leadsApplyFittedColumnWidths(
            leadsColResizeState.$table,
            leadsLoadColumnVisibility(),
            widths,
            true,
            leadsColResizeState.key
        );
    }

    function leadsEndColumnResize() {
        if (!leadsColResizeState) {
            return;
        }
        var $table = leadsColResizeState.$table;
        var state = leadsLoadColumnVisibility();
        var widths = leadsCaptureCurrentColumnWidths($table, state);
        leadsSaveColumnWidths(widths);
        leadsRedistributeColumnWidths(state);
        $table.removeClass('is-col-resizing');
        $table.find('.ld-col-resizer.is-active').removeClass('is-active');
        leadsColResizeState = null;
        if (typeof scheduleLeadsTablePaneHeight === 'function') {
            scheduleLeadsTablePaneHeight();
        }
    }

    function leadsInitColumnResize() {
        var $table = $('.crm-leads-ui table.crm-leads-table');
        if (!$table.length) {
            return;
        }
        $(document)
            .off('mousedown.leadsColResize', '.crm-leads-ui table.crm-leads-table thead th .ld-col-resizer')
            .on('mousedown.leadsColResize', '.crm-leads-ui table.crm-leads-table thead th .ld-col-resizer', function (e) {
                if (e.which !== 1) {
                    return;
                }
                leadsStartColumnResize(e, $(this).closest('th'));
            });

        if (!window.leadsColResizeTouchBound) {
            window.leadsColResizeTouchBound = true;
            document.addEventListener('touchstart', function (e) {
                var handle = e.target && e.target.closest
                    ? e.target.closest('.crm-leads-ui table.crm-leads-table thead th .ld-col-resizer')
                    : null;
                if (!handle) {
                    return;
                }
                e.preventDefault();
                leadsStartColumnResize(e, $(handle).closest('th'));
            }, { passive: false, capture: true });
            document.addEventListener('touchmove', function (e) {
                if (!leadsColResizeState) {
                    return;
                }
                e.preventDefault();
                leadsMoveColumnResize(e);
            }, { passive: false, capture: true });
            document.addEventListener('touchend', function () {
                leadsEndColumnResize();
            }, { capture: true });
            document.addEventListener('touchcancel', function () {
                leadsEndColumnResize();
            }, { capture: true });
        }

        $(document)
            .off('mousemove.leadsColResize touchmove.leadsColResize')
            .on('mousemove.leadsColResize', function (e) {
                leadsMoveColumnResize(e);
            });

        $(document)
            .off('mouseup.leadsColResize touchend.leadsColResize touchcancel.leadsColResize')
            .on('mouseup.leadsColResize', function () {
                leadsEndColumnResize();
            });

        $(document)
            .off('dblclick.leadsColResize', '.crm-leads-ui table.crm-leads-table thead th .ld-col-resizer')
            .on('dblclick.leadsColResize', '.crm-leads-ui table.crm-leads-table thead th .ld-col-resizer', function (e) {
                e.preventDefault();
                e.stopPropagation();
                var key = String($(this).closest('th').attr('data-col-key') || '');
                var widths = leadsLoadColumnWidths();
                if (key && Object.prototype.hasOwnProperty.call(widths, key)) {
                    delete widths[key];
                    if (!Object.keys(widths).length) {
                        leadsClearColumnWidths();
                    } else {
                        leadsSaveColumnWidths(widths);
                    }
                    leadsRedistributeColumnWidths(leadsLoadColumnVisibility());
                    if (typeof scheduleLeadsTablePaneHeight === 'function') {
                        scheduleLeadsTablePaneHeight();
                    }
                }
            });
    }

    function leadsNormalizeColumnVisibility(raw) {
        var vis = leadsDefaultColumnVisibility();
        if (!raw || typeof raw !== 'object') {
            return vis;
        }
        LEADS_TABLE_COLUMNS.forEach(function (col) {
            if (col.locked) {
                vis[col.key] = true;
                return;
            }
            if (Object.prototype.hasOwnProperty.call(raw, col.key)) {
                vis[col.key] = !!raw[col.key];
            }
        });
        return vis;
    }

    function leadsLoadColumnVisibility() {
        return leadsNormalizeColumnVisibility(leadsColumnVisibilityState);
    }

    function leadsSaveColumnVisibility(vis) {
        var state = leadsNormalizeColumnVisibility(vis || leadsDefaultColumnVisibility());
        leadsColumnVisibilityState = state;
        if (leadsColumnSaveTimer) {
            window.clearTimeout(leadsColumnSaveTimer);
        }
        leadsColumnSaveTimer = window.setTimeout(function () {
            leadsColumnSaveTimer = null;
            if (leadsColumnSaveXhr && typeof leadsColumnSaveXhr.abort === 'function') {
                try { leadsColumnSaveXhr.abort(); } catch (err) {}
            }
            leadsColumnSaveXhr = $.ajax({
                url: LEADS_COL_SAVE_URL,
                method: 'POST',
                dataType: 'json',
                data: { visibility: JSON.stringify(state) }
            }).done(function (res) {
                if (res && res.success && res.visibility) {
                    leadsColumnVisibilityState = leadsNormalizeColumnVisibility(res.visibility);
                }
            }).fail(function (xhr) {
                if (xhr && xhr.statusText === 'abort') {
                    return;
                }
                window.console && console.warn && console.warn('Could not save leads column settings.');
            });
        }, 180);
        return state;
    }

    function leadsReadVisibilityFromCheckboxes() {
        var vis = leadsDefaultColumnVisibility();
        $('#leadsColumnSettingsList .js-leads-col-toggle').each(function () {
            var key = String($(this).attr('data-col-key') || '');
            var meta = leadsColumnMeta(key);
            if (!key || !meta) {
                return;
            }
            vis[key] = meta.locked ? true : $(this).prop('checked');
        });
        return vis;
    }

    function leadsSyncColumnCheckboxes(vis) {
        var state = vis || leadsLoadColumnVisibility();
        $('#leadsColumnSettingsList .js-leads-col-toggle').each(function () {
            var $input = $(this);
            var key = String($input.attr('data-col-key') || '');
            var meta = leadsColumnMeta(key);
            if (!key || !meta) {
                return;
            }
            var checked = meta.locked ? true : state[key] !== false;
            $input.prop('checked', checked);
            if (meta.locked) {
                $input.prop('disabled', true);
                $input.closest('.leads-col-settings-item').addClass('is-locked');
            }
        });
    }

    function leadsApplyColumnVisibility(vis) {
        var state = vis || leadsLoadColumnVisibility();
        var $table = $('.crm-leads-ui table.crm-leads-table');
        if (!$table.length) {
            return state;
        }
        LEADS_TABLE_COLUMNS.forEach(function (col) {
            var show = leadsColumnIsVisible(col, state);
            $table.attr('data-col-' + col.key, show ? '1' : '0');
            $table.find('.' + col.className).toggleClass('is-col-hidden', !show);
            if (col.key === 'services') {
                $table.find('.col-services').toggleClass('is-col-hidden', !show);
            }
            if (col.key === 'stage') {
                $table.find('.col-stage').toggleClass('is-col-hidden', !show);
            }
        });
        leadsRedistributeColumnWidths(state);
        if (typeof scheduleLeadsTablePaneHeight === 'function') {
            scheduleLeadsTablePaneHeight();
        }
        return state;
    }

    function leadsPersistAndApplyFromCheckboxes() {
        var vis = leadsReadVisibilityFromCheckboxes();
        leadsSaveColumnVisibility(vis);
        leadsApplyColumnVisibility(vis);
        return vis;
    }

    $('#btnOpenLeadsColumnSettings').on('click', function () {
        leadsSyncColumnCheckboxes(leadsLoadColumnVisibility());
        $('#leadsColumnSettingsModal').modal('show');
    });

    $(document).on('change', '#leadsColumnSettingsList .js-leads-col-toggle', function () {
        var meta = leadsColumnMeta(String($(this).attr('data-col-key') || ''));
        if (meta && meta.locked) {
            $(this).prop('checked', true);
            return;
        }
        leadsPersistAndApplyFromCheckboxes();
    });

    $('#btnLeadsColumnsShowAll').on('click', function () {
        var vis = leadsDefaultColumnVisibility();
        leadsSaveColumnVisibility(vis);
        leadsApplyColumnVisibility(vis);
        leadsSyncColumnCheckboxes(vis);
    });

    $('#btnLeadsColumnsHideOptional').on('click', function () {
        var vis = leadsDefaultColumnVisibility();
        LEADS_TABLE_COLUMNS.forEach(function (col) {
            if (!col.locked) {
                vis[col.key] = false;
            }
        });
        leadsSaveColumnVisibility(vis);
        leadsApplyColumnVisibility(vis);
        leadsSyncColumnCheckboxes(vis);
    });

    $('#btnLeadsColumnsReset').on('click', function () {
        var vis = leadsDefaultColumnVisibility();
        leadsClearColumnWidths();
        leadsSaveColumnVisibility(vis);
        leadsApplyColumnVisibility(vis);
        leadsSyncColumnCheckboxes(vis);
    });

    leadsColumnVisibilityState = leadsNormalizeColumnVisibility(leadsColumnVisibilityState);
    leadsApplyColumnVisibility(leadsColumnVisibilityState);
    leadsInitColumnResize();

    function buildSendLinkPostData() {
        var data = [];
        (sendLinkDefaultFields || []).forEach(function (field) {
            data.push({ name: 'fields[]', value: field });
        });
        return $.param(data);
    }

    function sendLinkGuestName() {
        return String($('#sendLinkGuestName').val() || '').trim();
    }

    function sendLinkGuestEmail() {
        return String($('#sendLinkGuestEmail').val() || '').trim();
    }

    function sendLinkGuestPhone() {
        return String($('#sendLinkGuestPhone').val() || '').trim();
    }

    function sendLinkInitials(name) {
        var parts = String(name || '').trim().split(/\s+/).filter(Boolean);
        if (!parts.length) {
            return 'GT';
        }
        var initials = parts.slice(0, 2).map(function (p) {
            return p.charAt(0).toUpperCase();
        }).join('');
        return initials || 'GT';
    }

    function sendLinkEscapeHtml(text) {
        return $('<div>').text(text == null ? '' : String(text)).html();
    }

    /** Build emoji safely (avoids broken surrogate pairs in some deployments). */
    function sendLinkEmojis() {
        return {
            sparkle: String.fromCodePoint(0x2728),
            memo: String.fromCodePoint(0x1F4DD),
            plane: String.fromCodePoint(0x2708, 0xFE0F),
            globe: String.fromCodePoint(0x1F30D)
        };
    }

    function buildSendLinkWhatsAppUrl(phoneDigits, message) {
        var params = [];
        if (phoneDigits) {
            params.push('phone=' + encodeURIComponent(phoneDigits));
        }
        params.push('text=' + encodeURIComponent(String(message || '')));
        return 'https://api.whatsapp.com/send?' + params.join('&');
    }

    function sendLinkWhatsAppShareUrl(url) {
        var link = String(url || $('#sendLinkUrl').val() || '').trim();
        // WhatsApp caches link previews by exact URL. Bump this when OG title/image
        // change so the rich card (title + image) is re-scraped instead of the bare domain.
        var previewKey = 'wa27h';
        if (link) {
            link = link.replace(/([?&])preview=[^&]*/g, '$1').replace(/[?&]$/, '');
            link += (link.indexOf('?') >= 0 ? '&' : '?') + 'preview=' + previewKey;
        }
        return link;
    }

    function buildSendLinkCustomerMessage(url) {
        var company = 'Multi Zone Travels';
        var name = sendLinkGuestName();
        var link = sendLinkWhatsAppShareUrl(url);
        var emoji = sendLinkEmojis();
        var greetingName = name || 'Traveller';
        var lines = [
            'Dear ' + greetingName + ',',
            'Greetings from ' + company + '! ' + emoji.sparkle,
            '',
            'To help us create a personalized travel plan, kindly complete our Travel Preference Form.',
            ''
        ];
        if (link) {
            lines.push(emoji.memo + ' ' + link);
            lines.push('');
        }
        lines.push('Your responses will help us prepare a customized itinerary and quotation tailored to your preferences.');
        lines.push('');
        lines.push('Thank you. We look forward to planning your perfect journey! ' + emoji.plane);
        lines.push(emoji.globe);
        lines.push('');
        lines.push('Warm Regards,');
        lines.push('Multi Zone Travels');
        return lines.join('\n');
    }

    function refreshSendLinkPreview() {
        var name = sendLinkGuestName();
        var link = sendLinkWhatsAppShareUrl($('#sendLinkUrl').val() || '');
        var company = 'Multi Zone Travels';
        var emoji = sendLinkEmojis();
        var greetingName = name || 'Traveller';
        var html = '';
        html += 'Dear <strong>' + sendLinkEscapeHtml(greetingName) + '</strong>,\n';
        html += 'Greetings from ' + sendLinkEscapeHtml(company) + '! ' + emoji.sparkle + '\n\n';
        html += 'To help us create a personalized travel plan, kindly complete our Travel Preference Form.\n\n';
        if (link) {
            html += emoji.memo + ' <a class="sl-wa-link" href="' + sendLinkEscapeHtml(link) + '" target="_blank" rel="noopener">' + sendLinkEscapeHtml(link) + '</a>\n\n';
        }
        html += 'Your responses will help us prepare a customized itinerary and quotation tailored to your preferences.\n\n';
        html += 'Thank you. We look forward to planning your perfect journey! ' + emoji.plane + '\n';
        html += emoji.globe + '\n\n';
        html += 'Warm Regards,\n';
        html += 'Multi Zone Travels';
        $('#sendLinkPreviewBody').html(html);
        $('#sendLinkAvatar').text(sendLinkInitials(name || 'Guest'));
        var now = new Date();
        var hours = now.getHours();
        var minutes = now.getMinutes();
        var ampm = hours >= 12 ? 'PM' : 'AM';
        hours = hours % 12;
        if (hours === 0) {
            hours = 12;
        }
        $('#sendLinkPreviewTime').text(hours + ':' + (minutes < 10 ? '0' : '') + minutes + ' ' + ampm);
    }

    function resetSendLinkGuestFields() {
        $('#sendLinkGuestName').val('');
        $('#sendLinkGuestPhone').val('');
        $('#sendLinkGuestEmail').val('');
        $('#sendLinkAvatar').text('GT');
    }

    function requestSendLink($triggerBtn) {
        var $btn = $triggerBtn || $();
        if ($btn.length) {
            $btn.prop('disabled', true);
        }
        $('#sendLinkUrl').val('');
        $('#sendLinkReady').addClass('d-none');
        $('#sendLinkError').addClass('d-none').text('');
        $('#sendLinkLoading').removeClass('d-none');

        $.post('crm/ajax/create_intake_link.php', buildSendLinkPostData(), function (res) {
            if ($btn.length) {
                $btn.prop('disabled', false);
            }
            $('#sendLinkLoading').addClass('d-none');
            if (res && res.success && res.url) {
                $('#sendLinkUrl').val(res.url);
                $('#sendLinkReady').removeClass('d-none');
                refreshSendLinkPreview();
            } else {
                $('#sendLinkError').text((res && res.message) ? res.message : 'Could not create link.').removeClass('d-none');
            }
        }, 'json').fail(function () {
            if ($btn.length) {
                $btn.prop('disabled', false);
            }
            $('#sendLinkLoading').addClass('d-none');
            $('#sendLinkError').text('Request failed. Please try again.').removeClass('d-none');
        });
    }

    $('#btnOpenSendLinkModal').on('click', function () {
        resetSendLinkGuestFields();
        refreshSendLinkPreview();
        $('#sendLinkModal').modal('show');
        requestSendLink($(this));
    });

    $('#sendLinkGuestName, #sendLinkGuestEmail').on('input', function () {
        refreshSendLinkPreview();
    });

    function flashSendLinkBtn($btn, doneLabel) {
        var original = $btn.data('orig-label') || $btn.html();
        $btn.data('orig-label', original);
        $btn.html(doneLabel || 'Copied!');
        window.setTimeout(function () {
            $btn.html(original);
        }, 1800);
    }

    $('#btnCopySendLink').on('click', function () {
        var $btn = $(this);
        var message = buildSendLinkCustomerMessage($('#sendLinkUrl').val() || '');
        copyTextToClipboard(message, function () {
            flashSendLinkBtn($btn, '<i class="fas fa-check"></i> Copied');
        });
    });

    $('#btnOpenWhatsAppSendLink').on('click', function () {
        var phoneDigits = sendLinkGuestPhone().replace(/\D+/g, '');
        if (phoneDigits.length === 10) {
            phoneDigits = '91' + phoneDigits;
        }
        var message = buildSendLinkCustomerMessage($('#sendLinkUrl').val() || '');
        var waUrl = buildSendLinkWhatsAppUrl(phoneDigits, message);
        window.open(waUrl, '_blank', 'noopener');
    });

    function copyTextToClipboard(text, onSuccess) {
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(onSuccess).catch(function () {
                copyTextToClipboardFallback(text, onSuccess);
            });
            return;
        }
        copyTextToClipboardFallback(text, onSuccess);
    }

    function copyTextToClipboardFallback(text, onSuccess) {
        var $ta = $('<textarea>').css({ position: 'fixed', left: '-9999px', top: '0' }).val(text).appendTo('body');
        $ta[0].focus();
        $ta[0].select();
        try {
            if (document.execCommand('copy') && typeof onSuccess === 'function') {
                onSuccess();
            }
        } catch (e) {}
        $ta.remove();
    }

    $modal.on('hidden.bs.modal', function () {
        loadSeq++;
        showLeadFormLoading();
    });

    $(document).on('click', '.btn-lead-form-cancel', function () {
        $modal.modal('hide');
    });

    function escHtml(value) {
        return $('<div>').text(value == null ? '' : String(value)).html();
    }

    function formatLeadValue(value) {
        if (value === null || value === undefined) return '—';
        if (Array.isArray(value)) {
            if (!value.length) return '—';
            return value.map(function (v) { return formatLeadValue(v); }).join(', ');
        }
        if (typeof value === 'object') {
            var keys = Object.keys(value);
            if (!keys.length) return '—';
            return keys.map(function (k) {
                return k + ': ' + formatLeadValue(value[k]);
            }).join(' | ');
        }
        var str = String(value).trim();
        return str === '' ? '—' : str;
    }

    function normalizePayloadKey(key) {
        return String(key || '').replace(/\[\]/g, '').trim();
    }

    function formatLeadKeyLabel(key) {
        var normalized = normalizePayloadKey(key);
        var labelMap = {
            customer_name: 'Customer Name',
            customer_phone: 'Customer Phone',
            customer_email: 'Customer Email',
            lead_source: 'Lead Source',
            referred_by: 'Referred By',
            assign_to: 'Assigned To',
            services: 'Services',
            tp_travel_date: 'Preferred Travel Date',
            tp_departure: 'Departure City',
            tp_arrival: 'Arrival City',
            tp_tour_type: 'Tour Type',
            tp_destination: 'Selected Destinations',
            tp_budget: 'Approx. Budget',
            tp_hotel_category: 'Preferred Hotel Category',
            tp_rooms: 'Rooms',
            tp_child_cnb: 'CNB (Child No Bed)',
            tp_child_cwb: 'CWB (Child With Bed)',
            tp_child_bed_type: 'Child Bed Type',
            tp_adults: 'Adults',
            tp_children: 'Children',
            tp_infants: 'Infants',
            tp_children_ages: 'Children Ages',
            tp_notes: 'Package Notes',
            itinerary_total_nights: 'Total Nights',
            itinerary_total_days: 'Total Days',
            itinerary_dest_id: 'Itinerary Destinations',
            itinerary_dest_nights: 'Destination Nights',
            itinerary_days: 'Day-wise Itinerary',
            cruise_embark_date: 'Cruise Embark Date',
            cruise_line: 'Cruise Line / Route',
            cruise_cabin: 'Cruise Cabin',
            cruise_pax: 'Cruise Passengers',
            cruise_port: 'Cruise Port',
            vehicle_type: 'Vehicle Types'
        };
        if (labelMap[normalized]) {
            return labelMap[normalized];
        }
        var text = normalized.replace(/[_\[\]]+/g, ' ').trim();
        if (text === '') return 'Field';
        text = text.replace(/\s+/g, ' ');
        return text.replace(/\b\w/g, function (m) { return m.toUpperCase(); });
    }

    function buildLeadInfoGridRows(items) {
        var html = '';
        items.forEach(function (item) {
            html += ''
                + '<div class="lead-detail-item">'
                + '  <span class="lead-detail-item-label">' + escHtml(item.label) + '</span>'
                + '  <span class="lead-detail-item-value">' + escHtml(formatLeadValue(item.value)) + '</span>'
                + '</div>';
        });
        return html;
    }

    function renderLeadDetailsModal(lead) {
        var payload = (lead && lead.payload && typeof lead.payload === 'object') ? lead.payload : {};
        var serviceLabels = {
            tour_package: 'Tour',
            cruise: 'Cruise',
            flight: 'Flight',
            hotel: 'Hotel',
            vehicle: 'Vehicle',
            sightseeing: 'Sightseeing',
            visa: 'Visa',
            passport: 'Passport',
            forex: 'Forex'
        };
        var servicesText = '—';
        if (Array.isArray(lead.services) && lead.services.length) {
            servicesText = lead.services.map(function (s) {
                return serviceLabels[s] || s;
            }).join(', ');
        }
        var destText = lead.travel_destination_text
            || [lead.travel_dest_display, lead.travel_departure_display].filter(Boolean).join(' | ')
            || '—';

        var infoItems = [
            { label: 'Lead UID', value: lead.lead_uid },
            { label: 'Created', value: lead.created_at },
            { label: 'Stage', value: lead.stage_label || lead.stage },
            { label: 'Guest', value: lead.customer_display_name || lead.customer_name },
            { label: 'Pax', value: lead.pax_text },
            { label: 'Phone', value: lead.customer_phone },
            { label: 'Email', value: lead.customer_email },
            { label: 'Lead Source', value: lead.lead_source },
            { label: 'Referred By', value: lead.referred_by },
            { label: 'Assigned To', value: lead.assign_to },
            { label: 'Destination', value: destText },
            { label: 'Travel Date', value: lead.travel_date_text },
            { label: 'Services', value: servicesText }
        ];
        var basicRows = buildLeadInfoGridRows(infoItems);

        var payloadRows = '';
        var payloadKeys = Object.keys(payload);
        var skipKeys = {
            customer_initial: true,
            customer_name: true,
            customer_phone: true,
            customer_email: true,
            lead_source: true,
            referred_by: true,
            assign_to: true,
            services: true,
            itinerary_total_nights: true,
            itinerary_total_days: true,
            tp_pets: true
        };

        function resolveDestinationNames(value) {
            var ids = Array.isArray(value) ? value : [value];
            var names = [];
            ids.forEach(function (id) {
                id = String(id).trim();
                if (id === '') return;
                names.push(destinationLookup[id] ? destinationLookup[id] : id);
            });
            return names.length ? names.join(', ') : '—';
        }
        var seenSignature = {};
        payloadKeys.sort();
        payloadKeys.forEach(function (key) {
            var normalizedKey = normalizePayloadKey(key);
            if (skipKeys[normalizedKey]) {
                return;
            }
            var formatted;
            if (normalizedKey === 'tp_destination' || normalizedKey === 'itinerary_dest_id') {
                formatted = resolveDestinationNames(payload[key]);
            } else {
                formatted = formatLeadValue(payload[key]);
            }
            if (formatted === '—') {
                return;
            }
            var signature = normalizedKey + '::' + formatted;
            if (seenSignature[signature]) {
                return;
            }
            seenSignature[signature] = true;
            payloadRows += '<tr><th><span class="lead-detail-key">' + escHtml(formatLeadKeyLabel(normalizedKey)) + '</span></th><td>' + escHtml(formatted) + '</td></tr>';
        });
        if (!payloadRows) {
            payloadRows = '<tr><td colspan="2" class="text-muted">No additional unique payload details.</td></tr>';
        }

        var html = ''
            + '<div class="lead-detail-block">'
            + '  <div class="lead-detail-block-hd">Lead Summary <span class="lead-detail-sub">All list fields</span></div>'
            + '  <div class="lead-detail-grid">' + basicRows + '</div>'
            + '</div>'
            + '<div class="lead-detail-block">'
            + '  <div class="lead-detail-block-hd">Form Payload <span class="lead-detail-sub">Submitted details</span></div>'
            + '  <table class="lead-detail-table"><tbody>' + payloadRows + '</tbody></table>'
            + '</div>';

        $('#leadDetailModalBody').html(html);
        $('#leadDetailModalLabel').html('<i class="fas fa-expand-alt mr-2"></i>' + escHtml(formatLeadValue(lead.lead_uid)));
        $('#btnLeadExpandEdit').attr('data-lead-id', String(lead.id || ''));
    }

    $(document).on('change', '.js-lead-stage-select', function () {
        var $sel = $(this);
        var leadId = Number($sel.attr('data-lead-id') || 0);
        var stage = String($sel.val() || '');
        var previousStage = String($sel.attr('data-stage') || '');
        if (!leadId || !stage || stage === previousStage) {
            return;
        }

        $sel.prop('disabled', true);
        $.post('crm/ajax/update_lead_stage.php', { lead_id: leadId, stage: stage }, function (res) {
            if (res && res.success) {
                var nextStage = String(res.stage || stage);
                var nextClass = 'stage-' + nextStage;
                $sel.attr('data-stage', nextStage);
                $sel.removeClass('stage-new_lead stage-quoted stage-confirmed stage-lost');
                $sel.addClass(nextClass);
                var isAuto = res.stage_is_auto !== false && nextStage !== 'lost';
                $sel.attr('data-stage-auto', isAuto ? '1' : '0');
                $sel.find('option').each(function () {
                    var val = String($(this).val() || '');
                    $(this).prop('disabled', nextStage !== 'lost' && val !== 'lost');
                });
                for (var i = 0; i < leadRowsData.length; i++) {
                    if (Number(leadRowsData[i].id) === leadId) {
                        leadRowsData[i].stage = nextStage;
                        leadRowsData[i].stage_label = res.stage_label || leadRowsData[i].stage_label;
                        leadRowsData[i].stage_class = nextClass;
                        break;
                    }
                }
                if (leadsListStage && nextStage !== leadsListStage) {
                    window.location.href = crmLeadsListUrl({ stage: leadsListStage, page: 1 });
                    return;
                }
                leadsShiftStageCount(previousStage, -1);
                leadsShiftStageCount(nextStage, 1);
                if (nextStage === 'confirmed') {
                    $sel.closest('tr').remove();
                    leadsShiftStageCount('all', -1);
                }
            } else {
                window.alert((res && res.message) ? res.message : 'Could not update stage.');
                $sel.val(previousStage);
            }
        }, 'json').fail(function () {
            window.alert('Could not update stage. Please try again.');
            $sel.val(previousStage);
        }).always(function () {
            $sel.prop('disabled', false);
        });
    });

    var $activeLeadActionsMenu = null;
    var $activeLeadActionsWrap = null;

    function closeLeadActionsMenu() {
        if ($activeLeadActionsMenu && $activeLeadActionsMenu.length) {
            $activeLeadActionsMenu
                .removeClass('show lead-actions-menu-portal')
                .css({ display: '', position: '', left: '', top: '', right: '', zIndex: '', visibility: '' });
            if ($activeLeadActionsWrap && $activeLeadActionsWrap.length) {
                $activeLeadActionsWrap.append($activeLeadActionsMenu);
                $activeLeadActionsWrap.removeClass('show');
                $activeLeadActionsWrap.find('.js-lead-actions-toggle').attr('aria-expanded', 'false');
            }
        }
        $('.crm-leads-ui table.crm-leads-table tbody tr.is-actions-dropdown-open')
            .removeClass('is-actions-dropdown-open');
        $activeLeadActionsMenu = null;
        $activeLeadActionsWrap = null;
    }

    function openLeadActionsMenu($wrap) {
        if (!$wrap || !$wrap.length) {
            return;
        }
        var $btn = $wrap.find('.js-lead-actions-toggle').first();
        var $menu = $wrap.children('.lead-actions-menu');
        if (!$menu.length && $activeLeadActionsWrap && $activeLeadActionsWrap[0] === $wrap[0] && $activeLeadActionsMenu) {
            $menu = $activeLeadActionsMenu;
        }
        if (!$btn.length || !$menu.length) {
            return;
        }

        if ($activeLeadActionsWrap && $activeLeadActionsWrap[0] === $wrap[0] && $activeLeadActionsMenu) {
            closeLeadActionsMenu();
            return;
        }

        closeLeadActionsMenu();

        var $row = $wrap.closest('tr');
        $row.addClass('is-actions-dropdown-open');
        $wrap.addClass('show');
        $btn.attr('aria-expanded', 'true');

        if ($menu.parent()[0] !== document.body) {
            $menu.appendTo(document.body);
        }

        $menu.addClass('show lead-actions-menu-portal').css({
            display: 'block',
            visibility: 'hidden',
            position: 'fixed',
            zIndex: 2060,
            left: 0,
            top: 0,
            right: 'auto'
        });

        var rect = $btn[0].getBoundingClientRect();
        var menuWidth = $menu.outerWidth() || 168;
        var menuHeight = $menu.outerHeight() || 180;
        var gap = 4;
        var left = rect.right - menuWidth;
        left = Math.max(8, Math.min(left, window.innerWidth - menuWidth - 8));
        var top = rect.bottom + gap;
        if (top + menuHeight > window.innerHeight - 8) {
            top = Math.max(8, rect.top - menuHeight - gap);
        }

        $menu.css({
            left: left + 'px',
            top: top + 'px',
            visibility: 'visible'
        });

        $activeLeadActionsMenu = $menu;
        $activeLeadActionsWrap = $wrap;
    }

    $(document).on('click', '.js-lead-actions-toggle', function (e) {
        e.preventDefault();
        e.stopPropagation();
        openLeadActionsMenu($(this).closest('.lead-actions-more'));
    });

    $(document).on('click', function (e) {
        if ($(e.target).closest('.lead-actions-more, body > .lead-actions-menu-portal').length) {
            return;
        }
        closeLeadActionsMenu();
    });

    $(document).on('keydown', function (e) {
        if (e.key === 'Escape') {
            closeLeadActionsMenu();
        }
    });

    $(window).on('resize scroll', function () {
        if ($activeLeadActionsMenu) {
            closeLeadActionsMenu();
        }
    });

    $('.crm-leads-ui .table-wrap').on('scroll', function () {
        if ($activeLeadActionsMenu) {
            closeLeadActionsMenu();
        }
    });

    $(document).on('click', 'body > .lead-actions-menu-portal .dropdown-item', function () {
        // Close after choosing an action (links navigate away anyway).
        window.setTimeout(closeLeadActionsMenu, 0);
    });

    $(document).on('click', '.js-lead-action-preview, .js-lead-row-expand', function (e) {
        e.preventDefault();
        e.stopPropagation();
        openLeadViewModal(Number($(this).attr('data-lead-id') || 0));
    });

    var leadQPreviewEditHref = '';
    var leadQPreviewDirty = false;
    var leadQPreviewSaveBtnHtml = '<i class="fas fa-save mr-1"></i>Save Changes';

    function setLeadQPreviewDirty(isDirty) {
        leadQPreviewDirty = !!isDirty;
        var $btn = $('#leadQPreviewSaveBtn');
        var $hint = $('#leadQPreviewUnsavedHint');
        if (leadQPreviewDirty) {
            $btn.removeClass('d-none').prop('disabled', false).html(leadQPreviewSaveBtnHtml);
            $hint.removeClass('d-none');
        } else {
            $btn.addClass('d-none').prop('disabled', true).html(leadQPreviewSaveBtnHtml);
            $hint.addClass('d-none');
        }
    }

    function openLeadQuotationPreview(quotationId, editHref) {
        quotationId = Number(quotationId || 0);
        editHref = String(editHref || '').trim();
        if (quotationId <= 0) {
            window.alert('Quotation not found.');
            return;
        }
        if (!editHref) {
            editHref = 'crm/quotation_generator.php?id=' + quotationId;
        }
        leadQPreviewEditHref = editHref;
        setLeadQPreviewDirty(false);
        $('#leadQPreviewEditBtn').attr('href', editHref);
        $('#leadQPreviewLoading').removeClass('d-none');
        $('#leadQPreviewFrame').addClass('d-none').attr('src', 'about:blank');
        $('#leadQuotationPreviewModal').modal('show');

        var frameSrc = 'crm/quotation_generator.php?id=' + encodeURIComponent(String(quotationId))
            + '&preview=1&preview_only=1&mz_embed=1';
        window.setTimeout(function () {
            $('#leadQPreviewFrame').attr('src', frameSrc);
        }, 40);
    }

    $(document).on('click', '.js-lead-q-preview', function (e) {
        e.preventDefault();
        e.stopPropagation();
        openLeadQuotationPreview($(this).attr('data-quotation-id'), $(this).attr('data-edit-href'));
    });

    $('#leadQPreviewFrame').on('load', function () {
        var src = String($(this).attr('src') || '');
        if (!src || src === 'about:blank') {
            return;
        }
        $('#leadQPreviewLoading').addClass('d-none');
        $(this).removeClass('d-none');
    });

    function refreshLeadListRow(leadId, opts) {
        leadId = parseInt(leadId, 10) || 0;
        if (leadId <= 0) {
            return;
        }
        opts = opts || {};
        var $tbody = $('table.crm-leads-table tbody').first();
        var $existing = $tbody.length ? $tbody.find('tr[data-lead-id="' + leadId + '"]') : $();
        var previousStage = '';
        if ($existing.length) {
            previousStage = String(
                $existing.find('.js-lead-stage-select').attr('data-stage')
                || $existing.find('.js-lead-stage-select').val()
                || ''
            );
        }
        $.getJSON('crm/leads.php', { ajax_row: leadId })
            .done(function (res) {
                if (!res || !res.success || !res.html) {
                    return;
                }
                if (!$tbody.length) {
                    $tbody = $('table.crm-leads-table tbody').first();
                }
                if (!$tbody.length) {
                    return;
                }
                $existing = $tbody.find('tr[data-lead-id="' + leadId + '"]');
                var $row = $(res.html);
                if ($existing.length) {
                    $existing.replaceWith($row);
                } else if (opts.prependIfMissing) {
                    $tbody.find('td[colspan]').closest('tr').remove();
                    $tbody.prepend($row);
                } else {
                    return;
                }
                var nextStage = String(
                    $row.find('.js-lead-stage-select').attr('data-stage')
                    || $row.find('.js-lead-stage-select').val()
                    || ''
                );
                if (previousStage && nextStage && previousStage !== nextStage
                    && typeof leadsShiftStageCount === 'function') {
                    leadsShiftStageCount(previousStage, -1);
                    leadsShiftStageCount(nextStage, 1);
                }
                if (typeof scheduleLeadsTablePaneHeight === 'function') {
                    scheduleLeadsTablePaneHeight();
                }
                if (typeof syncLeadsTablePaneHeight === 'function') {
                    syncLeadsTablePaneHeight();
                }
            });
    }
    window.refreshLeadListRow = refreshLeadListRow;

    window.addEventListener('message', function (ev) {
        var data = ev && ev.data;
        if (!data || typeof data !== 'object') {
            return;
        }
        if (data.type === 'mz-leads-refresh-row') {
            refreshLeadListRow(data.lead_id || data.leadId);
            return;
        }
        if (data.type === 'mz-quotation-preview-ready') {
            $('#leadQPreviewLoading').addClass('d-none');
            $('#leadQPreviewFrame').removeClass('d-none');
            return;
        }
        if (data.type !== 'mz-quotation-preview-state') {
            return;
        }
        if (data.saving) {
            $('#leadQPreviewSaveBtn')
                .removeClass('d-none')
                .prop('disabled', true)
                .html('<i class="fas fa-spinner fa-spin mr-1"></i>Saving...');
            return;
        }
        if (data.saveError) {
            setLeadQPreviewDirty(true);
            return;
        }
        if (data.saved) {
            setLeadQPreviewDirty(false);
            var okMsg = data.message || 'Quotation saved.';
            if (data.version) {
                okMsg += ' (v' + data.version + ')';
            }
            if (window.toastr && typeof window.toastr.success === 'function') {
                window.toastr.success(okMsg);
            }
            var refreshLeadId = parseInt(data.lead_id, 10) || 0;
            if (!refreshLeadId) {
                var $activeRow = $('table.crm-leads-table tbody tr.is-lead-highlight[data-lead-id]').first();
                if (!$activeRow.length) {
                    $activeRow = $('table.crm-leads-table tbody tr[data-lead-id]').has('.js-lead-q-preview').first();
                }
                refreshLeadId = parseInt($activeRow.attr('data-lead-id'), 10) || 0;
            }
            if (refreshLeadId > 0) {
                refreshLeadListRow(refreshLeadId);
            }
            return;
        }
        if (typeof data.dirty === 'boolean') {
            setLeadQPreviewDirty(data.dirty);
        }
    });

    $('#leadQPreviewSaveBtn').on('click', function (e) {
        e.preventDefault();
        var frame = document.getElementById('leadQPreviewFrame');
        try {
            if (frame && frame.contentWindow && typeof frame.contentWindow.qSavePreviewOnly === 'function') {
                frame.contentWindow.qSavePreviewOnly();
                return;
            }
            if (frame && frame.contentWindow) {
                frame.contentWindow.postMessage({ type: 'mz-quotation-preview-save' }, '*');
                return;
            }
        } catch (err) { /* ignore */ }
        window.alert('Could not save preview changes. Please try again.');
    });

    $('#leadQPreviewPrintBtn').on('click', function (e) {
        e.preventDefault();
        var frame = document.getElementById('leadQPreviewFrame');
        try {
            if (frame && frame.contentWindow && typeof frame.contentWindow.qPrintPreviewOnly === 'function') {
                frame.contentWindow.qPrintPreviewOnly();
                return;
            }
            if (frame && frame.contentWindow) {
                frame.contentWindow.postMessage({ type: 'mz-quotation-preview-print' }, '*');
                return;
            }
        } catch (err) { /* ignore */ }
        window.alert('Could not print preview. Please try again.');
    });

    $('#leadQPreviewDownloadBtn').on('click', function (e) {
        e.preventDefault();
        var frame = document.getElementById('leadQPreviewFrame');
        try {
            if (frame && frame.contentWindow && typeof frame.contentWindow.qDownloadPreviewPdf === 'function') {
                frame.contentWindow.qDownloadPreviewPdf();
                return;
            }
            if (frame && frame.contentWindow) {
                frame.contentWindow.postMessage({ type: 'mz-quotation-preview-download' }, '*');
                return;
            }
        } catch (err) { /* ignore */ }
        window.alert('Could not download preview. Please try again.');
    });

    $('#leadQuotationPreviewModal').on('hide.bs.modal', function (e) {
        if (!leadQPreviewDirty) {
            return;
        }
        if (!window.confirm('You have unsaved preview edits. Close without saving?')) {
            e.preventDefault();
        }
    });

    $('#leadQuotationPreviewModal').on('hidden.bs.modal', function () {
        $('#leadQPreviewFrame').addClass('d-none').attr('src', 'about:blank');
        $('#leadQPreviewLoading').removeClass('d-none');
        leadQPreviewEditHref = '';
        setLeadQPreviewDirty(false);
    });

    function openQuotationInWorkspaceTab(href, title) {
        href = String(href || '').trim();
        if (!href || href === '#') {
            return false;
        }
        title = title || 'Edit Quotation';
        try {
            if (window.parent && window.parent !== window && window.parent.MZTabWorkspace
                && typeof window.parent.MZTabWorkspace.open === 'function') {
                window.parent.MZTabWorkspace.open(href, title, { pushHistory: true });
                return true;
            }
        } catch (err) { /* ignore */ }
        window.location.href = href;
        return true;
    }

    $(document).on('click', 'a.js-open-quotation-tab', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var href = String($(this).attr('href') || '').trim();
        var title = $(this).hasClass('btn-create-quote') ? 'Create Quotation' : 'Edit Quotation';
        openQuotationInWorkspaceTab(href, title);
    });

    $('#leadQPreviewEditBtn').on('click', function (e) {
        e.preventDefault();
        if (leadQPreviewDirty) {
            if (!window.confirm('You have unsaved preview edits. Open the editor without saving?')) {
                return;
            }
            leadQPreviewDirty = false;
        }
        var href = String($(this).attr('href') || leadQPreviewEditHref || '').trim();
        if (!href || href === '#') {
            return;
        }
        $('#leadQuotationPreviewModal').modal('hide');
        openQuotationInWorkspaceTab(href, 'Edit Quotation');
    });

    $(document).on('click', '#btnLeadExpandEdit', function () {
        var leadId = Number($(this).attr('data-lead-id') || 0);
        $('#leadDetailModal').modal('hide');
        if (leadId > 0) {
            window.setTimeout(function () {
                openLeadEditModal(leadId);
            }, 220);
        }
    });

    $(document).on('click', '.js-lead-edit-btn', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var leadId = Number($(this).attr('data-lead-id') || 0);
        if (leadId < 1) {
            return;
        }
        // Close the more-actions dropdown if Edit was chosen from there.
        $(this).closest('.lead-actions-more').removeClass('show')
            .find('.lead-actions-menu').removeClass('show');
        $(this).closest('.lead-actions-more').find('.js-lead-actions-toggle').attr('aria-expanded', 'false');
        openLeadEditModal(leadId);
    });

    $(document).on('click', '.js-lead-action-email', function (e) {
        e.preventDefault();
        var $wrap = $(this).closest('.lead-actions-more');
        var email = ($wrap.attr('data-lead-email') || '').trim();
        if (!email) {
            return;
        }
        window.location.href = 'mailto:' + encodeURIComponent(email);
    });

    $(document).on('click', '.js-lead-action-whatsapp', function (e) {
        e.preventDefault();
        var $wrap = $(this).closest('.lead-actions-more');
        openWaChat({
            leadId: Number($wrap.attr('data-lead-id') || 0),
            name: '',
            phone: ($wrap.attr('data-lead-phone') || '').trim(),
            letters: '',
            dest: '',
            uid: ''
        });
    });

    var waChatState = {
        lastMsgId: 0,
        pollTimer: null,
        leadId: 0,
        name: '',
        phone: '',
        phoneDigits: '',
        letters: '',
        dest: '',
        uid: '',
        loading: false,
        sending: false,
        attach: null,
        api: null
    };

    var WA_EMOJI_LIST = [
        '😀', '😁', '😂', '🤣', '😊', '😍', '😘', '😎', '🤗', '🙏',
        '👍', '👎', '👏', '🔥', '✨', '🎉', '❤️', '💯', '✅', '❌',
        '👋', '🤝', '✈️', '🏨', '🏖️', '🗺️', '📞', '💬', '📎', '📄'
    ];

    function waChatEsc(value) {
        return String(value || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function waChatSetStatus(message, kind) {
        var $bar = $('#waChatStatus');
        $bar.removeClass('is-ok is-err').text(message || '');
        if (kind === 'ok') {
            $bar.addClass('is-ok');
        } else if (kind === 'err') {
            $bar.addClass('is-err');
        }
    }

    function waChatRenderHeader() {
        var name = waChatState.name || 'Guest';
        var letters = waChatState.letters || name.replace(/[^A-Za-z]/g, '').slice(0, 2).toUpperCase() || 'G';
        var phone = waChatState.phone || waChatState.phoneDigits || 'No phone';
        var bits = [];
        if (waChatState.uid) {
            bits.push(waChatState.uid);
        }
        bits.push(phone);
        if (waChatState.dest) {
            bits.push(waChatState.dest);
        }
        $('#waChatAvatar').text(letters);
        $('#waChatTitle').text(name);
        $('#waChatSubtitle').text(bits.join(' · '));
        if (waChatState.phoneDigits) {
            $('#waChatOpenExternal').attr('href', 'https://wa.me/' + waChatState.phoneDigits).removeClass('d-none');
        } else {
            $('#waChatOpenExternal').attr('href', '#').addClass('d-none');
        }
    }

    function waChatTrackLastMsgId(messages) {
        var maxId = waChatState.lastMsgId || 0;
        (Array.isArray(messages) ? messages : []).forEach(function (msg) {
            var id = Number(msg && msg.id ? msg.id : 0);
            if (id > maxId) maxId = id;
        });
        waChatState.lastMsgId = maxId;
    }

    function waChatRenderMessages(messages) {
        var $box = $('#waChatMessages').empty();
        messages = Array.isArray(messages) ? messages : [];
        waChatTrackLastMsgId(messages);
        if (!messages.length) {
            $box.html('<div class="wa-empty">No messages yet. Say hello to start the conversation.</div>');
            return;
        }
        var lastDate = '';
        var html = '';
        messages.forEach(function (msg) {
            var dateLabel = String(msg.date_label || '');
            if (dateLabel && dateLabel !== lastDate) {
                lastDate = dateLabel;
                html += '<div class="wa-day-sep"><span>' + waChatEsc(dateLabel) + '</span></div>';
            }
            var isOut = String(msg.direction || 'outbound') !== 'inbound';
            var status = String(msg.status || '');
            var failed = status === 'failed';
            var ticks = '';
            if (isOut) {
                if (status === 'accepted') {
                    ticks = '<i class="fas fa-check-double" title="Accepted"></i>';
                } else if (status === 'pending' || status === 'unknown') {
                    ticks = '<i class="fas fa-check" title="Pending"></i>';
                } else if (failed) {
                    ticks = '<i class="fas fa-exclamation-circle is-err" title="Failed"></i>';
                }
            }
            var isTemplate = !!msg.is_template;
            var kindLabel = String(msg.kind_label || (isTemplate ? 'Template' : (isOut ? 'Text' : '')));
            var bubbleClass = 'wa-bubble'
                + (failed ? ' is-failed' : '')
                + (isTemplate ? ' is-template' : '');
            html += '<div class="wa-bubble-row ' + (isOut ? 'is-out' : 'is-in') + '">'
                + '<div class="' + bubbleClass + '">'
                + (isOut && kindLabel ? ('<div class="wa-bubble-kind">' + waChatEsc(kindLabel) + '</div>') : '')
                + '<div class="wa-bubble-text">' + waChatEsc(msg.body || '') + '</div>'
                + '<div class="wa-bubble-meta"><span>' + waChatEsc(msg.time_label || '') + '</span>' + ticks + '</div>'
                + '</div></div>';
        });
        $box.html(html);
        $box.scrollTop($box[0].scrollHeight);
    }

    function waChatApplyApi(api) {
        waChatState.api = api || {};
        var isTrial = !!(waChatState.api.is_trial || waChatState.api.twilio_mode === 'trial');
        var templates = Array.isArray(waChatState.api.templates) ? waChatState.api.templates : [];
        var defaultSid = String(waChatState.api.default_content_sid || '');
        var $sel = $('#waChatTemplateSelect').empty();
        if (!isTrial) {
            $sel.append($('<option></option>').val('').text('Free text (24-hour window)'));
        }
        if (!templates.length && defaultSid) {
            templates = [{ sid: defaultSid, label: 'Default template', preview: '' }];
        }
        templates.forEach(function (tpl) {
            var sid = String(tpl.sid || '');
            if (!sid) return;
            var label = String(tpl.label || sid);
            $sel.append($('<option></option>').val(sid).text(label));
        });
        if (defaultSid && $sel.find('option[value="' + defaultSid.replace(/"/g, '\\"') + '"]').length) {
            $sel.val(defaultSid);
        } else if (isTrial && templates.length) {
            $sel.prop('selectedIndex', 0);
        }
        $('#waChatTemplateRow').toggle(isTrial || templates.length > 0);
        waChatSyncComposerMode();
    }

    function waChatSyncComposerMode() {
        var api = waChatState.api || {};
        var isTrial = !!(api.is_trial || api.twilio_mode === 'trial');
        var sid = String($('#waChatTemplateSelect').val() || '');
        var usingTemplate = isTrial || sid !== '';
        if (usingTemplate) {
            $('#waChatInput').attr('placeholder', isTrial
                ? 'Optional: value for first template variable'
                : 'Optional note / first template variable');
        } else {
            $('#waChatInput').attr('placeholder', 'Type a message');
        }
    }

    function waChatStopPoll() {
        if (waChatState.pollTimer) {
            clearInterval(waChatState.pollTimer);
            waChatState.pollTimer = null;
        }
    }

    function waChatStartPoll() {
        waChatStopPoll();
        waChatState.pollTimer = setInterval(function () {
            waChatPollNew();
        }, 4000);
    }

    function waChatPollNew() {
        if (!waChatState.leadId || waChatState.loading || waChatState.sending) return;
        if (!$('#waChatModal').hasClass('show')) return;
        $.getJSON('crm/ajax/whatsapp_chat.php', {
            action: 'poll',
            lead_id: waChatState.leadId,
            after_id: waChatState.lastMsgId || 0
        }).done(function (res) {
            res = res || {};
            if (!res.success) return;
            var msgs = res.messages || [];
            if (!msgs.length) return;
            // Reload full thread so day separators / layout stay consistent (no modal redesign).
            waChatLoadThreadQuiet();
        });
    }

    function waChatLoadThreadQuiet() {
        if (!waChatState.leadId || waChatState.loading) return;
        waChatState.loading = true;
        $.getJSON('crm/ajax/whatsapp_chat.php', {
            action: 'list',
            lead_id: waChatState.leadId
        }).done(function (res) {
            waChatState.loading = false;
            res = res || {};
            if (!res.success) return;
            waChatRenderMessages(res.messages || []);
        }).fail(function () {
            waChatState.loading = false;
        });
    }

    function waChatBuildEmojiPanel() {
        var $grid = $('#waChatEmojiGrid').empty();
        WA_EMOJI_LIST.forEach(function (emoji) {
            $grid.append($('<button type="button"></button>').text(emoji).attr('data-emoji', emoji));
        });
    }

    function waChatInsertEmoji(emoji) {
        var $input = $('#waChatInput');
        var el = $input.get(0);
        var start = el.selectionStart || 0;
        var end = el.selectionEnd || 0;
        var val = String($input.val() || '');
        $input.val(val.slice(0, start) + emoji + val.slice(end));
        var next = start + emoji.length;
        el.focus();
        try { el.setSelectionRange(next, next); } catch (err) {}
        waChatAutoSizeInput();
    }

    function waChatAutoSizeInput() {
        var el = $('#waChatInput').get(0);
        if (!el) return;
        el.style.height = 'auto';
        el.style.height = Math.min(120, Math.max(24, el.scrollHeight)) + 'px';
    }

    function waChatClearAttach() {
        waChatState.attach = null;
        $('#waChatFileInput').val('');
        $('#waChatAttachChip').removeClass('is-on');
        $('#waChatAttachName').text('Attachment');
    }

    function openWaChat(opts) {
        opts = opts || {};
        waChatStopPoll();
        waChatState.leadId = Number(opts.leadId || 0);
        waChatState.name = String(opts.name || '').trim();
        waChatState.phone = String(opts.phone || '').trim();
        waChatState.phoneDigits = waChatState.phone.replace(/\D+/g, '');
        waChatState.letters = String(opts.letters || '').trim();
        waChatState.dest = String(opts.dest || '').trim();
        waChatState.uid = String(opts.uid || '').trim();
        waChatState.lastMsgId = 0;
        waChatClearAttach();
        $('#waChatInput').val('');
        waChatAutoSizeInput();
        $('#waChatEmojiPanel').removeClass('is-open').attr('aria-hidden', 'true');
        waChatSetStatus('');
        waChatRenderHeader();
        $('#waChatMessages').html('<div class="wa-empty"><i class="fas fa-spinner fa-spin mr-1"></i> Loading chat…</div>');
        $('#waChatModal').modal('show');
        waChatLoadThread();
    }

    function waChatLoadThread() {
        if (!waChatState.leadId || waChatState.loading) return;
        waChatState.loading = true;
        $.getJSON('crm/ajax/whatsapp_chat.php', {
            action: 'list',
            lead_id: waChatState.leadId
        }).done(function (res) {
            waChatState.loading = false;
            res = res || {};
            if (!res.success) {
                waChatSetStatus(res.message || 'Could not load chat.', 'err');
                return;
            }
            var lead = res.lead || {};
            if (lead.name) waChatState.name = lead.name;
            if (lead.phone) waChatState.phone = lead.phone;
            if (lead.phone_digits) waChatState.phoneDigits = lead.phone_digits;
            if (lead.initials) waChatState.letters = lead.initials;
            if (lead.lead_uid) waChatState.uid = lead.lead_uid;
            if (lead.destination && !waChatState.dest) waChatState.dest = lead.destination;
            waChatRenderHeader();
            waChatRenderMessages(res.messages || []);
            waChatStartPoll();
            var api = res.api || {};
            waChatApplyApi(api);
            if (api.can_send || api.twilio_configured) {
                if (api.is_trial && !(api.templates && api.templates.length) && !api.default_content_sid) {
                    waChatSetStatus('Trial mode needs a Content SID — add twilio_content_sid / twilio_content_templates in whatsapp_config.local.php.', 'err');
                } else {
                    waChatSetStatus('');
                }
            } else {
                waChatSetStatus('Twilio WhatsApp is not configured — set Account SID, Auth Token, and WhatsApp From in whatsapp_config.local.php on this server.', 'err');
            }
        }).fail(function () {
            waChatState.loading = false;
            waChatSetStatus('Could not load chat. Check your connection and try again.', 'err');
        });
    }

    function waChatSend(confirmResend) {
        if (!waChatState.leadId || waChatState.sending) return;
        var text = String($('#waChatInput').val() || '').trim();
        var attach = waChatState.attach;
        var api = waChatState.api || {};
        var isTrial = !!(api.is_trial || api.twilio_mode === 'trial');
        var contentSid = String($('#waChatTemplateSelect').val() || '');
        var sendMode = (isTrial || contentSid) ? 'template' : 'session';
        if (sendMode === 'template' && !contentSid) {
            waChatSetStatus('Select a WhatsApp template (Content SID is required).', 'err');
            return;
        }
        if (sendMode === 'session' && !text && !attach) {
            waChatSetStatus('Type a message or attach a file.', 'err');
            return;
        }
        if (!waChatState.phoneDigits) {
            waChatSetStatus('This lead does not have a valid phone number.', 'err');
            return;
        }

        function doSend(finalText) {
            waChatState.sending = true;
            $('#waChatSendBtn').prop('disabled', true);
            waChatSetStatus('Sending…', '');
            $.post('crm/ajax/whatsapp_chat.php', {
                action: 'send',
                lead_id: waChatState.leadId,
                message: finalText,
                content_sid: contentSid,
                send_mode: sendMode,
                confirm_resend: confirmResend ? '1' : '0'
            }, function (res) {
                waChatState.sending = false;
                $('#waChatSendBtn').prop('disabled', false);
                res = res || {};
                if (res.api) waChatApplyApi(res.api);
                if (res.needs_confirm) {
                    waChatSetStatus(res.message || 'Already sent.', 'err');
                    if (window.confirm(res.message || 'Send this message again?')) {
                        waChatSend(true);
                    }
                    return;
                }
                if (res.success) {
                    $('#waChatInput').val('');
                    waChatAutoSizeInput();
                    waChatClearAttach();
                    waChatRenderMessages(res.messages || []);
                    waChatSetStatus(res.message || 'Message sent.', 'ok');
                } else {
                    if (Array.isArray(res.messages)) waChatRenderMessages(res.messages);
                    waChatSetStatus(res.message || 'WhatsApp did not accept the message.', 'err');
                }
            }, 'json').fail(function (xhr) {
                waChatState.sending = false;
                $('#waChatSendBtn').prop('disabled', false);
                var message = 'Send failed before WhatsApp answered.';
                if (xhr && xhr.status === 401) message = 'Your session has expired. Sign in again.';
                waChatSetStatus(message, 'err');
            });
        }

        if (attach && attach.file) {
            waChatSetStatus('Uploading attachment…', '');
            var fd = new FormData();
            fd.append('lead_id', String(waChatState.leadId));
            fd.append('attachment', attach.file);
            $.ajax({
                url: 'crm/ajax/upload_lead_attachment.php',
                method: 'POST',
                data: fd,
                processData: false,
                contentType: false,
                dataType: 'json'
            }).done(function (up) {
                up = up || {};
                if (!up.success || !up.attachment) {
                    waChatSetStatus((up && up.message) || 'Attachment upload failed.', 'err');
                    return;
                }
                var fileUrl = String(up.attachment.file_url || '');
                var fileName = String(up.attachment.original_name || attach.name || 'attachment');
                var absUrl = fileUrl;
                if (fileUrl && fileUrl.indexOf('http') !== 0) {
                    absUrl = window.location.origin + '/' + String(fileUrl).replace(/^\/+/, '');
                }
                var combined = text ? (text + '\n\n') : '';
                combined += 'Attachment: ' + fileName + (absUrl ? ('\n' + absUrl) : '');
                doSend(combined);
            }).fail(function () {
                waChatSetStatus('Attachment upload failed.', 'err');
            });
            return;
        }

        doSend(text);
    }

    $(document).on('click', '.js-lead-wa-chat', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var $btn = $(this);
        openWaChat({
            leadId: Number($btn.attr('data-lead-id') || 0),
            name: $btn.attr('data-lead-name') || '',
            phone: $btn.attr('data-lead-phone') || '',
            letters: $btn.attr('data-lead-letters') || '',
            dest: $btn.attr('data-lead-dest') || '',
            uid: $btn.attr('data-lead-uid') || ''
        });
    });

    $('#waChatRefresh').on('click', function () { waChatLoadThread(); });
    $('#waChatTemplateSelect').on('change', waChatSyncComposerMode);
    $('#waChatModal').on('hidden.bs.modal', function () {
        waChatStopPoll();
        waChatState.lastMsgId = 0;
    });
    $('#waChatEmojiBtn').on('click', function () {
        var $panel = $('#waChatEmojiPanel');
        var open = !$panel.hasClass('is-open');
        $panel.toggleClass('is-open', open).attr('aria-hidden', open ? 'false' : 'true');
    });
    $(document).on('click', '#waChatEmojiGrid button', function () {
        waChatInsertEmoji(String($(this).attr('data-emoji') || $(this).text() || ''));
    });
    $('#waChatAttachBtn').on('click', function () { $('#waChatFileInput').trigger('click'); });
    $('#waChatFileInput').on('change', function () {
        var file = this.files && this.files[0] ? this.files[0] : null;
        if (!file) { waChatClearAttach(); return; }
        waChatState.attach = { file: file, name: file.name };
        $('#waChatAttachName').text(file.name);
        $('#waChatAttachChip').addClass('is-on');
    });
    $('#waChatAttachClear').on('click', function () { waChatClearAttach(); });
    $('#waChatInput').on('input', waChatAutoSizeInput);
    $('#waChatInput').on('keydown', function (e) {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            waChatSend(false);
        }
    });
    $('#waChatSendBtn').on('click', function () { waChatSend(false); });
    waChatBuildEmojiPanel();

    var smsTplState = {
        leadId: 0,
        tab: 'email',
        templateId: '',
        guestName: '',
        guestPhone: '',
        guestEmail: '',
        company: '',
        agentName: '',
        followupType: 'call'
    };

    function smsTplEsc(value) {
        return String(value || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/"/g, '&quot;');
    }

    function smsTplFirstName(fullName) {
        var name = String(fullName || '').trim();
        if (!name) {
            return 'Guest';
        }
        return name.split(/\s+/)[0];
    }

    function smsTplFill(template) {
        var guest = smsTplFirstName(smsTplState.guestName);
        var agent = smsTplState.agentName || 'Team';
        var company = smsTplState.company || 'Multi Zone Travels';
        return String(template || '')
            .replace(/\{guest\}/g, guest)
            .replace(/\{agent\}/g, agent)
            .replace(/\{company\}/g, company);
    }

    function smsTplCatalog() {
        return {
            // Kept for compatibility with existing send/API flows.
            default: [
                {
                    id: 'phone_not_picked',
                    title: "Phone Didn't Picked",
                    body: 'Dear {guest},\nGreetings! We tried to reach you for your trip planning but couldn\'t talk to you. Pls call {agent}.\nThanks,\n{company}'
                },
                {
                    id: 'follow_up',
                    title: 'Follow Up',
                    body: 'Dear {guest},\nJust following up on your travel enquiry. Please let us know a convenient time to discuss your trip.\nThanks,\n{agent}\n{company}'
                },
                {
                    id: 'thanks_enquiry',
                    title: 'Thanks for Enquiry',
                    body: 'Dear {guest},\nThank you for your enquiry with {company}. Our team will share suitable options shortly.\nRegards,\n{agent}'
                }
            ],
            whatsapp: [
                {
                    id: 'wa_intro',
                    title: 'WhatsApp Intro',
                    body: 'Hi {guest},\nThis is {agent} from {company}. Sharing travel options for your trip. Please reply here if you have any preferences.'
                },
                {
                    id: 'wa_callback',
                    title: 'Callback Request',
                    body: 'Hi {guest},\nWe tried calling you regarding your trip planning. Please reply or call {agent} when free.\n— {company}'
                }
            ],
            email: [
                {
                    id: 'email_intro',
                    title: 'Travel Enquiry Reply',
                    subject: 'Your travel enquiry with {company}',
                    body: 'Dear {guest},\n\nThank you for contacting {company}. We are reviewing your requirements and will share suitable packages shortly.\n\nBest regards,\n{agent}\n{company}'
                },
                {
                    id: 'email_callback',
                    title: "Couldn't Reach You",
                    subject: 'Missed call regarding your trip — {company}',
                    body: 'Dear {guest},\n\nWe tried to reach you for your trip planning but couldn\'t connect. Please reply to this email or call {agent}.\n\nThanks,\n{company}'
                }
            ],
            custom: []
        };
    }

    function smsTplGetSelectedBody() {
        if (smsTplState.tab === 'custom') {
            return String($('#smsTplCustomText').val() || '').trim();
        }
        if (smsTplState.tab === 'followup' || smsTplState.tab === 'task') {
            return '';
        }
        var catalog = smsTplCatalog();
        var list = catalog[smsTplState.tab] || catalog.email || [];
        var selected = null;
        for (var i = 0; i < list.length; i++) {
            if (list[i].id === smsTplState.templateId) {
                selected = list[i];
                break;
            }
        }
        if (!selected && list.length) {
            selected = list[0];
        }
        return selected ? smsTplFill(selected.body) : '';
    }

    function smsTplGetSelectedSubject() {
        if (smsTplState.tab !== 'email') {
            return '';
        }
        var catalog = smsTplCatalog();
        var list = catalog.email || [];
        var selected = null;
        for (var i = 0; i < list.length; i++) {
            if (list[i].id === smsTplState.templateId) {
                selected = list[i];
                break;
            }
        }
        if (!selected && list.length) {
            selected = list[0];
        }
        return selected ? smsTplFill(selected.subject || '') : '';
    }

    function smsTplToday() {
        var d = new Date();
        var m = String(d.getMonth() + 1).padStart(2, '0');
        var day = String(d.getDate()).padStart(2, '0');
        return d.getFullYear() + '-' + m + '-' + day;
    }

    function smsTplDefaultTime() {
        var d = new Date();
        d.setMinutes(d.getMinutes() + 30);
        var h = String(d.getHours()).padStart(2, '0');
        var m = String(d.getMinutes()).padStart(2, '0');
        return h + ':' + m;
    }

    function smsTplResetWorkForms() {
        smsTplState.followupType = 'call';
        $('#smsTplFollowupTypes .sms-tpl-type-pill').removeClass('is-on');
        $('#smsTplFollowupTypes .sms-tpl-type-pill[data-type="call"]').addClass('is-on');
        $('#smsTplFollowupTitle').val('Follow-up with ' + (smsTplState.guestName || 'guest'));
        $('#smsTplFollowupDate').val(smsTplToday());
        $('#smsTplFollowupTime').val(smsTplDefaultTime());
        $('#smsTplFollowupPriority').val('medium');
        $('#smsTplFollowupReminder').val('30m');
        $('#smsTplFollowupNotes').val('');
        $('#smsTplFollowupResult').removeClass('is-ok is-err').text('');

        $('#smsTplTaskType').val('general');
        $('#smsTplTaskTitle').val('Task for ' + (smsTplState.guestName || 'guest'));
        $('#smsTplTaskDue').val(smsTplToday());
        $('#smsTplTaskTime').val(smsTplDefaultTime());
        $('#smsTplTaskPriority').val('medium');
        $('#smsTplTaskNotes').val('');
        $('#smsTplTaskResult').removeClass('is-ok is-err').text('');
    }

    function smsTplShowWorkResult(kind, message, ok) {
        var $el = kind === 'task' ? $('#smsTplTaskResult') : $('#smsTplFollowupResult');
        $el.removeClass('is-ok is-err').text(message || '');
        if (!message) {
            return;
        }
        $el.addClass(ok ? 'is-ok' : 'is-err');
    }

    function smsTplRenderList() {
        var $list = $('#smsTplList');
        var $custom = $('#smsTplCustomWrap');
        var $follow = $('#smsTplFollowupWrap');
        var $task = $('#smsTplTaskWrap');
        var isEmail = smsTplState.tab === 'email';
        var isFollowup = smsTplState.tab === 'followup';
        var isTask = smsTplState.tab === 'task';
        var isCustom = smsTplState.tab === 'custom';
        var isWork = isFollowup || isTask;

        $('#btnSmsTplSendEmail').toggleClass('d-none', !isEmail);
        $('#btnSmsTplSaveFollowup').toggleClass('d-none', !isFollowup);
        $('#btnSmsTplSaveTask').toggleClass('d-none', !isTask);
        // Keep existing send/API controls available on Email (and legacy custom) tabs.
        $('#btnSmsTplSendWhatsApp').toggleClass('d-none', isWork);
        $('#btnSmsTplSendSms').toggleClass('d-none', isWork);
        $('#btnSmsTplSendApi').toggleClass('d-none', isWork);
        // Keep API result available after send; hide the box until there is feedback.
        if (isWork) {
            $('#smsTplApiBox').addClass('d-none');
        }

        $follow.removeClass('is-visible');
        $task.removeClass('is-visible');
        $custom.removeClass('is-visible');

        if (isFollowup) {
            $list.hide().empty();
            $follow.addClass('is-visible');
            return;
        }
        if (isTask) {
            $list.hide().empty();
            $task.addClass('is-visible');
            return;
        }
        if (isCustom) {
            $list.hide().empty();
            $custom.addClass('is-visible');
            if (!$('#smsTplCustomText').val()) {
                $('#smsTplCustomText').val(smsTplFill('Dear {guest},\n\n\nThanks,\n{agent}\n{company}'));
            }
            return;
        }

        $list.show();
        var catalog = smsTplCatalog();
        var items = catalog[smsTplState.tab] || [];
        if (!smsTplState.templateId && items.length) {
            smsTplState.templateId = items[0].id;
        }
        var html = '';
        items.forEach(function (item) {
            var checked = item.id === smsTplState.templateId ? ' checked' : '';
            html += ''
                + '<label class="sms-tpl-item">'
                + '  <span class="sms-tpl-item-hd">'
                + '    <input type="radio" name="smsTplRadio" value="' + smsTplEsc(item.id) + '"' + checked + '>'
                + '    <span class="sms-tpl-item-title">' + smsTplEsc(item.title) + '</span>'
                + '  </span>'
                + '  <div class="sms-tpl-item-body">' + smsTplEsc(smsTplFill(item.body)) + '</div>'
                + '</label>';
        });
        $list.html(html || '<div class="text-muted small">No templates available.</div>');
    }

    function openSmsTemplatesModal(leadId) {
        var lead = findLeadRowById(Number(leadId || 0));
        if (!lead) {
            return;
        }
        smsTplState.leadId = Number(lead.id || 0);
        smsTplState.tab = 'email';
        smsTplState.templateId = '';
        smsTplState.guestName = lead.customer_name || lead.customer_display_name || '';
        smsTplState.guestPhone = String(lead.customer_phone || '').trim();
        smsTplState.guestEmail = String(lead.customer_email || '').trim();
        smsTplState.company = sendLinkCompanyName || 'Multi Zone Travels';
        smsTplState.agentName = smsTplAgentName || 'Team';

        $('#smsTplLeadMeta').text(
            (lead.lead_uid ? lead.lead_uid + ' · ' : '') +
            (smsTplState.guestName || 'Guest') +
            (smsTplState.guestPhone ? ' · ' + smsTplState.guestPhone : '')
        );
        $('#smsTemplatesModal .sms-tpl-tab').removeClass('is-active');
        $('#smsTemplatesModal .sms-tpl-tab[data-sms-tab="email"]').addClass('is-active');
        $('#smsTplCustomText').val('');
        smsTplShowApiResult('', '');
        smsTplResetWorkForms();
        smsTplRenderList();
        $('#smsTemplatesModal').modal('show');
    }

    $(document).on('click', '.js-lead-action-message', function (e) {
        e.preventDefault();
        openSmsTemplatesModal(Number($(this).attr('data-lead-id') || 0));
    });

    $(document).on('click', '#smsTemplatesModal .sms-tpl-tab', function () {
        var tab = $(this).attr('data-sms-tab') || 'email';
        smsTplState.tab = tab;
        smsTplState.templateId = '';
        $('#smsTemplatesModal .sms-tpl-tab').removeClass('is-active');
        $(this).addClass('is-active');
        smsTplRenderList();
    });

    $(document).on('change', '#smsTplList input[name="smsTplRadio"]', function () {
        smsTplState.templateId = String($(this).val() || '');
    });

    $(document).on('click', '#smsTplFollowupTypes .sms-tpl-type-pill', function () {
        $('#smsTplFollowupTypes .sms-tpl-type-pill').removeClass('is-on');
        $(this).addClass('is-on');
        smsTplState.followupType = String($(this).attr('data-type') || 'call');
    });

    function smsTplSaveWorkItem(kind) {
        if (!smsTplState.leadId) {
            smsTplShowWorkResult(kind, 'Choose a lead first.', false);
            return;
        }
        var isTask = kind === 'task';
        var title = String($(isTask ? '#smsTplTaskTitle' : '#smsTplFollowupTitle').val() || '').trim();
        var notes = String($(isTask ? '#smsTplTaskNotes' : '#smsTplFollowupNotes').val() || '').trim();
        var date = String($(isTask ? '#smsTplTaskDue' : '#smsTplFollowupDate').val() || '').trim();
        var time = String($(isTask ? '#smsTplTaskTime' : '#smsTplFollowupTime').val() || '').trim() || '10:00';
        var priority = String($(isTask ? '#smsTplTaskPriority' : '#smsTplFollowupPriority').val() || 'medium');
        var itemType = isTask
            ? String($('#smsTplTaskType').val() || 'general')
            : String(smsTplState.followupType || 'call');
        if (!title) {
            smsTplShowWorkResult(kind, (isTask ? 'Task' : 'Follow-up') + ' title is required.', false);
            return;
        }
        if (!date) {
            smsTplShowWorkResult(kind, (isTask ? 'Due date' : 'Follow-up date') + ' is required.', false);
            return;
        }
        var $btn = $(isTask ? '#btnSmsTplSaveTask' : '#btnSmsTplSaveFollowup');
        $btn.prop('disabled', true);
        smsTplShowWorkResult(kind, 'Saving…', true);
        $.post('crm/ajax/work_items.php', {
            action: 'save',
            kind: isTask ? 'task' : 'followup',
            lead_id: smsTplState.leadId,
            client_name: smsTplState.guestName || 'Guest',
            client_phone: smsTplState.guestPhone || '',
            client_email: smsTplState.guestEmail || '',
            item_type: itemType,
            title: title,
            notes: notes,
            scheduled_at: date + ' ' + time + ':00',
            priority: priority,
            status: 'pending',
            assigned_name: smsTplState.agentName || '',
            reminder: isTask ? '30m' : String($('#smsTplFollowupReminder').val() || '30m')
        }, function (res) {
            $btn.prop('disabled', false);
            res = res || {};
            if (res.success) {
                smsTplShowWorkResult(kind, res.message || ((isTask ? 'Task' : 'Follow-up') + ' saved.'), true);
            } else {
                smsTplShowWorkResult(kind, res.message || 'Could not save.', false);
            }
        }, 'json').fail(function () {
            $btn.prop('disabled', false);
            smsTplShowWorkResult(kind, 'Could not save. Please try again.', false);
        });
    }

    $('#btnSmsTplSaveFollowup').on('click', function () {
        smsTplSaveWorkItem('followup');
    });
    $('#btnSmsTplSaveTask').on('click', function () {
        smsTplSaveWorkItem('task');
    });

    $('#btnSmsTplSendWhatsApp').on('click', function () {
        var phone = String(smsTplState.guestPhone || '').replace(/\D+/g, '');
        var text = smsTplGetSelectedBody();
        if (!phone) {
            window.alert('Guest phone number is missing.');
            return;
        }
        if (!text) {
            window.alert('Please select or write a message.');
            return;
        }
        window.open('https://wa.me/' + phone + '?text=' + encodeURIComponent(text), '_blank', 'noopener');
    });

    function smsTplShowApiResult(message, kind) {
        var $box = $('#smsTplApiBox');
        var $result = $('#smsTplApiResult');
        $result.removeClass('is-ok is-err');
        if (!message) {
            $result.attr('hidden', 'hidden').text('');
            $box.addClass('d-none');
            return;
        }
        $box.removeClass('d-none');
        $result.removeAttr('hidden').text(message);
        if (kind === 'ok') {
            $result.addClass('is-ok');
        } else if (kind === 'err') {
            $result.addClass('is-err');
        }
    }

    function smsTplPostApi(confirmResend) {
        var $btn = $('#btnSmsTplSendApi');
        var text = smsTplGetSelectedBody();
        if (!smsTplState.leadId) {
            smsTplShowApiResult('Choose a lead first.', 'err');
            return;
        }
        $btn.prop('disabled', true);
        smsTplShowApiResult('Sending…', '');
        $.post('crm/ajax/send_whatsapp.php', {
            lead_id: smsTplState.leadId,
            mode: 'template',
            message: '',
            confirm_resend: confirmResend ? '1' : '0'
        }, function (res) {
            $btn.prop('disabled', false);
            res = res || {};
            if (res.needs_confirm) {
                smsTplShowApiResult(res.message || 'This message was already sent.', 'err');
                if (window.confirm(res.message || 'Send this message again?')) {
                    smsTplPostApi(true);
                }
                return;
            }
            var message = res.message || (res.success ? 'WhatsApp accepted the message.' : 'WhatsApp did not accept the message.');
            smsTplShowApiResult(message, res.success ? 'ok' : 'err');
        }, 'json').fail(function (xhr) {
            $btn.prop('disabled', false);
            var message = 'The send request failed before Twilio answered. It was not retried.';
            if (xhr && xhr.status === 401) {
                message = 'Your session has expired. Sign in again. Nothing was retried.';
            }
            smsTplShowApiResult(message, 'err');
        });
    }

    $('#btnSmsTplSendApi').on('click', function () {
        smsTplPostApi(false);
    });

    $('#btnSmsTplSendSms').on('click', function () {
        var phone = String(smsTplState.guestPhone || '').replace(/\D+/g, '');
        var text = smsTplGetSelectedBody();
        if (!phone) {
            window.alert('Guest phone number is missing.');
            return;
        }
        if (!text) {
            window.alert('Please select or write a message.');
            return;
        }
        var href = 'sms:' + phone + '?body=' + encodeURIComponent(text);
        window.location.href = href;
    });

    $('#btnSmsTplSendEmail').on('click', function () {
        var email = String(smsTplState.guestEmail || '').trim();
        var subject = smsTplGetSelectedSubject();
        var body = smsTplGetSelectedBody();
        var guestName = String(smsTplState.guestName || '').trim() || email;
        var destination = '';
        var lead = findLeadRowById(smsTplState.leadId);
        if (lead) {
            destination = String(lead.travel_dest_display || '').trim();
            if (!destination && Array.isArray(lead.destination_names) && lead.destination_names.length) {
                destination = lead.destination_names.filter(function (name) {
                    return String(name || '').trim() && String(name).toUpperCase() !== 'N/A';
                }).join(', ');
            }
        }

        if (!body) {
            window.alert('Please select or write a message.');
            return;
        }

        if (!window.QSupplierMail || typeof window.QSupplierMail.open !== 'function') {
            window.alert('Email composer is not available. Please refresh the page.');
            return;
        }

        var recipients = [];
        if (email) {
            recipients.push({
                id: '',
                name: guestName,
                email: email
            });
        }

        $('#smsTemplatesModal').modal('hide');
        window.setTimeout(function () {
            window.QSupplierMail.open({
                skipTemplate: true,
                subject: subject || ('Message from ' + (smsTplState.company || 'Multi Zone Travels')),
                bodyText: body,
                recipients: recipients,
                destination: destination
            });
        }, 250);
    });

    var leadAttachmentsLeadId = 0;

    function escAttachmentHtml(value) {
        return String(value || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/"/g, '&quot;');
    }

    function showLeadAttachmentsError(message) {
        var $err = $('#leadAttachmentsError');
        if (!message) {
            $err.addClass('d-none').text('');
            return;
        }
        $err.removeClass('d-none').text(message);
    }

    function renderLeadAttachmentsList(items) {
        var $list = $('#leadAttachmentsList');
        var $empty = $('#leadAttachmentsEmpty');
        $list.empty();
        if (!items || !items.length) {
            $empty.removeClass('d-none');
            return;
        }
        $empty.addClass('d-none');
        items.forEach(function (item) {
            var meta = [];
            if (item.file_size_text) meta.push(item.file_size_text);
            if (item.created_at_text) meta.push(item.created_at_text);
            if (item.uploaded_by_name) meta.push(item.uploaded_by_name);
            var fileUrl = escAttachmentHtml(item.file_url || '#');
            var html = ''
                + '<div class="lead-attachment-item">'
                + '  <div class="lead-attachment-info">'
                + '    <div class="lead-attachment-name">' + escAttachmentHtml(item.original_name || 'Attachment') + '</div>'
                + '    <div class="lead-attachment-meta">' + escAttachmentHtml(meta.join(' Â· ')) + '</div>'
                + '  </div>'
                + '  <div class="lead-attachment-actions">'
                + '    <a class="btn btn-outline-primary btn-xs btn-sm" href="' + fileUrl + '" target="_blank" rel="noopener">Open</a>'
                + '    <button type="button" class="btn btn-outline-danger btn-xs btn-sm js-lead-attachment-delete" data-attachment-id="' + escAttachmentHtml(item.id) + '">Delete</button>'
                + '  </div>'
                + '</div>';
            $list.append(html);
        });
    }

    function loadLeadAttachmentsModal() {
        if (!leadAttachmentsLeadId) {
            return;
        }
        showLeadAttachmentsError('');
        $('#leadAttachmentsLoading').show();
        $('#leadAttachmentsEmpty').addClass('d-none');
        $('#leadAttachmentsList').empty();
        $.getJSON('crm/ajax/list_lead_attachments.php', { lead_id: leadAttachmentsLeadId })
            .done(function (response) {
                $('#leadAttachmentsLoading').hide();
                if (!response || !response.success) {
                    showLeadAttachmentsError((response && response.message) ? response.message : 'Could not load attachments.');
                    return;
                }
                var lead = response.lead || {};
                var label = (lead.lead_uid || 'Lead') + (lead.customer_name ? (' Â· ' + lead.customer_name) : '');
                $('#leadAttachmentsLeadMeta').text(label);
                renderLeadAttachmentsList(response.data || []);
            })
            .fail(function () {
                $('#leadAttachmentsLoading').hide();
                showLeadAttachmentsError('Could not load attachments. Please try again.');
            });
    }

    function openLeadAttachmentsModal(leadId) {
        leadAttachmentsLeadId = Number(leadId || 0);
        if (!leadAttachmentsLeadId) {
            return;
        }
        $('#leadAttachmentFile').val('');
        showLeadAttachmentsError('');
        $('#leadAttachmentsModalLabel').html('<i class="fas fa-paperclip mr-1 text-muted"></i> Lead Attachments');
        $('#leadAttachmentsModal').modal('show');
        loadLeadAttachmentsModal();
    }

    $(document).on('click', '.js-lead-action-attachment', function (e) {
        e.preventDefault();
        openLeadAttachmentsModal(Number($(this).attr('data-lead-id') || 0));
    });

    $('#btnUploadLeadAttachment').on('click', function () {
        if (!leadAttachmentsLeadId) {
            return;
        }
        var fileInput = document.getElementById('leadAttachmentFile');
        if (!fileInput || !fileInput.files || !fileInput.files.length) {
            showLeadAttachmentsError('Please choose a file to upload.');
            return;
        }
        var formData = new FormData();
        formData.append('lead_id', String(leadAttachmentsLeadId));
        formData.append('attachment', fileInput.files[0]);
        var $btn = $('#btnUploadLeadAttachment');
        $btn.prop('disabled', true);
        showLeadAttachmentsError('');
        $.ajax({
            url: 'crm/ajax/upload_lead_attachment.php',
            method: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            dataType: 'json'
        }).done(function (response) {
            if (response && response.success) {
                $('#leadAttachmentFile').val('');
                loadLeadAttachmentsModal();
                return;
            }
            showLeadAttachmentsError((response && response.message) ? response.message : 'Could not upload attachment.');
        }).fail(function () {
            showLeadAttachmentsError('Could not upload attachment. Please try again.');
        }).always(function () {
            $btn.prop('disabled', false);
        });
    });

    $(document).on('click', '.js-lead-attachment-delete', function () {
        if (!leadAttachmentsLeadId) {
            return;
        }
        var attachmentId = Number($(this).attr('data-attachment-id') || 0);
        if (!attachmentId) {
            return;
        }
        if (!window.confirm('Delete this attachment?')) {
            return;
        }
        var $btn = $(this);
        $btn.prop('disabled', true);
        $.ajax({
            url: 'crm/ajax/delete_lead_attachment.php',
            method: 'POST',
            data: { lead_id: leadAttachmentsLeadId, attachment_id: attachmentId },
            dataType: 'json'
        }).done(function (response) {
            if (response && response.success) {
                loadLeadAttachmentsModal();
                return;
            }
            showLeadAttachmentsError((response && response.message) ? response.message : 'Could not delete attachment.');
            $btn.prop('disabled', false);
        }).fail(function () {
            showLeadAttachmentsError('Could not delete attachment. Please try again.');
            $btn.prop('disabled', false);
        });
    });

    $(document).on('click', '.js-lead-delete-btn', function (e) {
        e.preventDefault();
        var $btn = $(this);
        var leadId = Number($btn.attr('data-lead-id') || 0);
        if (!leadId) {
            return;
        }
        var $row = $btn.closest('tr[data-lead-id]');
        var stage = String($row.find('.js-lead-stage-select').attr('data-stage') || $row.find('.js-lead-stage-select').val() || '');
        closeLeadActionsMenu();
        showLeadsConfirm({
            icon: 'warning',
            iconHtml: '<i class="fas fa-trash-alt"></i>',
            customClass: { icon: 'leads-swal-trash-icon' },
            title: 'Move Lead to Trash?',
            text: 'Are you sure you want to move this lead to the trash? It will be hidden from the leads list.',
            confirmText: 'Move to Trash',
            cancelText: 'Cancel',
            confirmColor: '#dc3545'
        }).then(function (result) {
            if (!leadsSwalConfirmed(result)) {
                return;
            }
            deleteLeadByMode(leadId, 'soft', $btn, stage);
        });
    });

    function deleteLeadByMode(leadId, mode, $btn, stageHint) {
        var $items = ($btn && $btn.length) ? $btn.closest('.lead-actions-menu').find('.dropdown-item') : $();
        $items.prop('disabled', true);
        if ($btn && $btn.length) {
            $btn.prop('disabled', true);
        }
        $.ajax({
            url: 'crm/ajax/delete_lead.php',
            method: 'POST',
            data: { lead_id: leadId, mode: mode },
            dataType: 'json'
        }).done(function (response) {
            if (response && response.success) {
                if (mode === 'soft') {
                    var stage = String(response.stage || stageHint || '');
                    if (typeof response.trash_count !== 'undefined') {
                        updateTrashBadge(Number(response.trash_count) || 0);
                    } else {
                        var currentTrash = parseInt($('.trash-count-badge').first().text(), 10) || 0;
                        updateTrashBadge(currentTrash + 1);
                    }
                    removeLeadRowFromList(leadId, stage);
                    showLeadsAlert('success', 'Moved to trash', response.message || 'Lead moved to trash.');
                    return;
                }
                showLeadsAlert('success', 'Deleted', response.message || 'Lead deleted.');
                return;
            }
            showLeadsAlert('error', 'Could not delete', (response && response.message) ? response.message : 'Could not delete lead.');
            $items.prop('disabled', false);
            if ($btn && $btn.length) {
                $btn.prop('disabled', false);
            }
        }).fail(function () {
            showLeadsAlert('error', 'Could not delete', 'Could not delete lead. Please try again.');
            $items.prop('disabled', false);
            if ($btn && $btn.length) {
                $btn.prop('disabled', false);
            }
        });
    }

    $(document).on('click', '.js-lead-action-duplicate', function (e) {
        e.preventDefault();
        var leadId = Number($(this).attr('data-lead-id') || 0);
        if (!leadId) {
            return;
        }
        var $item = $(this);
        $item.prop('disabled', true);
        $.ajax({
            url: 'crm/ajax/duplicate_lead.php',
            method: 'POST',
            data: { lead_id: leadId },
            dataType: 'json'
        }).done(function (response) {
            if (response && response.success) {
                window.location.reload();
                return;
            }
            window.alert((response && response.message) ? response.message : 'Could not duplicate lead.');
            $item.prop('disabled', false);
        }).fail(function () {
            window.alert('Could not duplicate lead. Please try again.');
            $item.prop('disabled', false);
        });
    });

    function openLeadViewModal(leadId) {
        var lead = null;
        for (var i = 0; i < leadRowsData.length; i++) {
            if (Number(leadRowsData[i].id) === leadId) {
                lead = leadRowsData[i];
                break;
            }
        }
        if (!lead) {
            $('#leadDetailModalBody').html('<div class="text-danger">Could not load lead details.</div>');
            $('#leadDetailModal').modal('show');
            return;
        }
        renderLeadDetailsModal(lead);
        $('#leadDetailModal').modal('show');
    }

    $(document).on('crm:lead-created', function () {
        window.location.reload();
    });

    function crmTitleCaseGuestName(name) {
        name = String(name || '').trim().replace(/\s+/g, ' ');
        if (!name) {
            return '';
        }
        return name.split(' ').map(function (word) {
            var match = word.match(/^([^A-Za-z]*)([A-Za-z])(.*)$/);
            if (!match) {
                return word;
            }
            return match[1] + match[2].toUpperCase() + String(match[3] || '').toLowerCase();
        }).join(' ');
    }

    $(document).on('crm:lead-guest-updated', function (_e, payload) {
        payload = payload || {};
        var leadId = Number(payload.lead_id || 0);
        if (!leadId) {
            return;
        }
        var name = String(payload.customer_name || '').trim();
        var displayName = crmTitleCaseGuestName(name);
        var phone = String(payload.customer_phone || '').trim();
        var email = String(payload.customer_email || '').trim();
        for (var i = 0; i < leadRowsData.length; i++) {
            if (Number(leadRowsData[i].id) !== leadId) {
                continue;
            }
            if (name) {
                leadRowsData[i].customer_name = name;
                leadRowsData[i].customer_display_name = displayName;
                var letters = name.replace(/[^A-Za-z]/g, '');
                leadRowsData[i].customer_name_letters = (letters.charAt(0) + letters.charAt(1)).toUpperCase();
            }
            leadRowsData[i].customer_phone = phone;
            leadRowsData[i].customer_email = email;
            if (leadRowsData[i].payload && typeof leadRowsData[i].payload === 'object') {
                leadRowsData[i].payload.customer_name = name || leadRowsData[i].payload.customer_name;
                leadRowsData[i].payload.customer_phone = phone;
                leadRowsData[i].payload.customer_email = email;
            }
            break;
        }
        var $row = $('tr[data-lead-id="' + leadId + '"]');
        if ($row.length) {
            if (name) {
                $row.find('.lead-name-text').text(displayName)
                    .attr('title', 'Phone: ' + (phone || '—') + '\nEmail: ' + (email || '—'));
            }
            $row.find('[data-lead-email]').attr('data-lead-email', email);
            $row.find('[data-lead-phone]').attr('data-lead-phone', phone);
        }
    });

    function crmLeadsListUrl(params) {
        var query = $.extend({
            page: 1,
            per_page: leadsListPerPage,
            fy: leadsListFy,
            q: leadsListSearch,
            stage: leadsListStage
        }, params || {});
        if (!query.fy) {
            delete query.fy;
        }
        if (!query.q) {
            delete query.q;
        }
        if (!query.stage) {
            delete query.stage;
        }
        if (Number(query.page) <= 1) {
            delete query.page;
        }
        if (Number(query.per_page) === 25) {
            delete query.per_page;
        }
        var qs = $.param(query);
        return qs ? ('crm/leads.php?' + qs) : 'crm/leads.php';
    }

    function applyLeadsSearch(searchValue) {
        var val = $.trim(String(searchValue || ''));
        if (val === leadsListSearch) {
            return;
        }
        window.location.href = crmLeadsListUrl({ q: val, page: 1 });
    }

    $('.leads-search-input').on('input', function () {
        var val = $.trim($(this).val());
        clearTimeout(leadsSearchDebounceTimer);
        leadsSearchDebounceTimer = setTimeout(function () {
            applyLeadsSearch(val);
        }, 450);
    });

    $('.leads-search-input').on('keydown', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            clearTimeout(leadsSearchDebounceTimer);
            applyLeadsSearch($(this).val());
        }
    });

    $('.leads-fy-select').on('change', function () {
        var fy = String($(this).val() || '');
        if (fy === leadsListFy) {
            return;
        }
        window.location.href = crmLeadsListUrl({ fy: fy, page: 1 });
    });

    function leadsShiftStageCount(stage, delta) {
        stage = String(stage || '');
        if (!stage || !delta) {
            return;
        }
        var $badge = $('.js-leads-stage-filter[data-stage="' + stage + '"] .leads-stage-count');
        if (!$badge.length) {
            return;
        }
        var next = Math.max(0, (parseInt($badge.text(), 10) || 0) + delta);
        $badge.text(String(next));
    }

    function leadsSwalAvailable() {
        return typeof window.Swal === 'function' || (window.Swal && typeof window.Swal.fire === 'function');
    }

    function leadsSwalConfirmed(result) {
        return !!(result && (result.value === true || result.isConfirmed));
    }

    function showLeadsAlert(type, title, text) {
        if (!leadsSwalAvailable()) {
            window.alert((title ? title + '\n' : '') + (text || ''));
            return Promise.resolve();
        }
        return Swal.fire({
            icon: type || 'info',
            title: title || '',
            text: text || '',
            width: 352,
            confirmButtonColor: type === 'error' ? '#dc3545' : '#007bff',
            confirmButtonText: 'OK',
            customClass: { popup: 'leads-swal-popup' }
        });
    }

    function showLeadsConfirm(options) {
        options = options || {};
        if (!leadsSwalAvailable()) {
            return Promise.resolve({
                isConfirmed: window.confirm(String(options.text || options.title || 'Please confirm')),
                value: true
            });
        }
        var cfg = {
            icon: options.icon || 'warning',
            title: options.title || 'Please confirm',
            text: options.text || '',
            width: options.width || 352,
            showCancelButton: true,
            focusCancel: true,
            reverseButtons: true,
            confirmButtonColor: options.confirmColor || '#dc3545',
            cancelButtonColor: options.cancelColor || '#6c757d',
            confirmButtonText: options.confirmText || 'Confirm',
            cancelButtonText: options.cancelText || 'Cancel',
            customClass: $.extend({
                popup: 'leads-swal-popup'
            }, options.customClass || {})
        };
        if (options.iconHtml) {
            cfg.iconHtml = options.iconHtml;
            var iconClass = ((options.customClass && options.customClass.icon) ? options.customClass.icon + ' ' : '') + 'leads-swal-custom-icon';
            cfg.customClass = $.extend({}, cfg.customClass, { icon: iconClass });
        }
        return Swal.fire(cfg);
    }

    function updateLeadsPageSummaryAfterRemove(removedCount) {
        removedCount = Math.max(0, parseInt(removedCount, 10) || 0);
        if (!removedCount) {
            return;
        }
        var $summary = $('.pagination-bar .page-summary').first();
        if (!$summary.length) {
            return;
        }
        var text = $.trim($summary.text());
        var match = text.match(/Showing\s+([\d,]+)–([\d,]+)\s+of\s+([\d,]+)\s+leads/i);
        if (!match) {
            if (!$('table.crm-leads-table tbody tr[data-lead-id]').length) {
                $summary.text('No leads to display');
            }
            return;
        }
        var start = parseInt(String(match[1]).replace(/,/g, ''), 10) || 0;
        var end = parseInt(String(match[2]).replace(/,/g, ''), 10) || 0;
        var total = Math.max(0, (parseInt(String(match[3]).replace(/,/g, ''), 10) || 0) - removedCount);
        var visible = $('table.crm-leads-table tbody tr[data-lead-id]').length;
        if (total <= 0 || visible <= 0) {
            $summary.text('No leads to display');
            return;
        }
        var nextEnd = Math.min(end, start + visible - 1);
        $summary.text('Showing ' + start.toLocaleString() + '–' + nextEnd.toLocaleString() + ' of ' + total.toLocaleString() + ' leads');
    }

    function removeLeadRowFromList(leadId, stage) {
        leadId = parseInt(leadId, 10) || 0;
        if (!leadId) {
            return;
        }
        var $row = $('table.crm-leads-table tbody tr[data-lead-id="' + leadId + '"]');
        var $expand = $('table.crm-leads-table tbody tr.lead-expand-row[data-lead-id="' + leadId + '"]');
        leadRowsData = (leadRowsData || []).filter(function (row) {
            return Number(row && row.id) !== leadId;
        });
        if (stage) {
            leadsShiftStageCount(stage, -1);
            leadsShiftStageCount('all', -1);
        }
        function afterRemove() {
            updateLeadsPageSummaryAfterRemove(1);
            if (!$('table.crm-leads-table tbody tr[data-lead-id]').length) {
                window.location.href = crmLeadsListUrl({ page: 1 });
            }
        }
        if ($row.length) {
            $expand.remove();
            $row.fadeOut(180, function () {
                $(this).remove();
                afterRemove();
            });
        } else {
            afterRemove();
        }
    }

    $(document).on('click', '.js-leads-stage-filter', function () {
        var stage = String($(this).attr('data-stage') || '');
        if (stage === 'all') {
            if (!leadsListStage) {
                return;
            }
            window.location.href = crmLeadsListUrl({ stage: '', page: 1 });
            return;
        }
        if (!stage) {
            return;
        }
        if (stage === leadsListStage) {
            stage = '';
        }
        window.location.href = crmLeadsListUrl({ stage: stage, page: 1 });
    });

    $('.leads-per-page-select').on('change', function () {
        var perPage = Number($(this).val()) || 25;
        if (perPage === leadsListPerPage) {
            return;
        }
        window.location.href = crmLeadsListUrl({ per_page: perPage, page: 1 });
    });

    var $activeSvcPopup = null;
    var $activeSvcWrap = null;
    var svcPopupHideTimer = null;

    function closeSvcServicesPopup() {
        if (svcPopupHideTimer) {
            window.clearTimeout(svcPopupHideTimer);
            svcPopupHideTimer = null;
        }
        if ($activeSvcPopup && $activeSvcPopup.length) {
            $activeSvcPopup.removeClass('is-open').hide().css({ visibility: '', left: '', top: '', zIndex: '' });
            if ($activeSvcWrap && $activeSvcWrap.length) {
                $activeSvcWrap.append($activeSvcPopup);
            }
        }
        $('.crm-leads-ui table.crm-leads-table tbody tr.is-svc-popup-open').removeClass('is-svc-popup-open');
        $('.crm-leads-ui .svc-pills-collapsible.is-open').removeClass('is-open');
        $activeSvcPopup = null;
        $activeSvcWrap = null;
    }

    function positionSvcServicesPopup($wrap) {
        if (!$wrap || !$wrap.length) {
            return;
        }

        var $popup = $wrap.children('.svc-pills-popup');
        if (!$popup.length && $activeSvcWrap && $activeSvcWrap[0] === $wrap[0] && $activeSvcPopup) {
            $popup = $activeSvcPopup;
        }
        if (!$popup.length) {
            return;
        }

        if ($activeSvcWrap && $activeSvcWrap[0] !== $wrap[0]) {
            closeSvcServicesPopup();
            $popup = $wrap.children('.svc-pills-popup');
            if (!$popup.length) {
                return;
            }
        }

        var $row = $wrap.closest('tr');
        $row.addClass('is-svc-popup-open');
        $wrap.addClass('is-open');

        // Portal to body so later table rows cannot cover it
        if ($popup.parent()[0] !== document.body) {
            $popup.appendTo(document.body);
        }

        $popup.addClass('is-open').css({
            display: 'flex',
            visibility: 'hidden',
            position: 'fixed',
            zIndex: 2050
        });

        var trigger = $wrap.find('.svc-pill').first()[0] || $wrap[0];
        var rect = trigger.getBoundingClientRect();
        var gap = 6;
        var popupWidth = $popup.outerWidth() || 144;
        var popupHeight = $popup.outerHeight() || 40;
        var left = Math.min(rect.left, window.innerWidth - popupWidth - 8);
        left = Math.max(8, left);
        var top = rect.bottom + gap;
        if (top + popupHeight > window.innerHeight - 8) {
            top = Math.max(8, rect.top - popupHeight - gap);
        }

        $popup.css({
            left: left + 'px',
            top: top + 'px',
            visibility: 'visible'
        });

        $activeSvcPopup = $popup;
        $activeSvcWrap = $wrap;
    }

    $(document).on('mouseenter', '.svc-pills-collapsible', function () {
        if (svcPopupHideTimer) {
            window.clearTimeout(svcPopupHideTimer);
            svcPopupHideTimer = null;
        }
        positionSvcServicesPopup($(this));
    });

    $(document).on('mouseleave', '.svc-pills-collapsible', function () {
        svcPopupHideTimer = window.setTimeout(closeSvcServicesPopup, 140);
    });

    $(document).on('mouseenter', '.svc-pills-popup', function () {
        if (svcPopupHideTimer) {
            window.clearTimeout(svcPopupHideTimer);
            svcPopupHideTimer = null;
        }
    });

    $(document).on('mouseleave', '.svc-pills-popup', function () {
        svcPopupHideTimer = window.setTimeout(closeSvcServicesPopup, 140);
    });

    $(window).on('scroll resize', function () {
        if ($activeSvcWrap && $activeSvcWrap.length && $activeSvcPopup && $activeSvcPopup.length) {
            positionSvcServicesPopup($activeSvcWrap);
        }
    });

    var deletedLeadsCache = [];
    var deletedLeadsRestored = false;
    var deletedLeadsPage = 1;
    var deletedLeadsPerPage = 10;
    var deletedLeadsPagination = { page: 1, total_pages: 1, total: 0, from: 0, to: 0 };

    function escDeletedHtml(value) {
        return $('<div>').text(value == null ? '' : String(value)).html();
    }

    function updateDeletedLeadsBulkState() {
        var selected = $('.js-deleted-lead-check:checked').length;
        $('#btnDeletedLeadsBulkDelete').prop('disabled', selected === 0);
        $('#btnDeletedLeadsBulkRestore').prop('disabled', selected === 0);
        var total = $('.js-deleted-lead-check').length;
        $('#deletedLeadsSelectAll').prop('checked', total > 0 && selected === total);
        $('#deletedLeadsSelectAll').prop('indeterminate', selected > 0 && selected < total);
    }

    function updateTrashBadge(count) {
        var $btn = $('#btnOpenDeletedLeadsModal');
        var $wrap = $btn.closest('.leads-trash-wrap');
        var $host = $wrap.length ? $wrap : $btn;
        var $badge = $host.children('.trash-count-badge');
        if (count > 0) {
            if (!$badge.length) {
                $host.append('<span class="badge badge-danger trash-count-badge">' + count + '</span>');
            } else {
                $badge.text(count);
            }
        } else if ($badge.length) {
            $badge.remove();
        }
    }

    function renderDeletedLeadsPagination(meta) {
        meta = meta || {};
        deletedLeadsPagination = {
            page: Number(meta.page || 1),
            total_pages: Number(meta.total_pages || 1),
            total: Number(meta.total || 0),
            from: Number(meta.from || 0),
            to: Number(meta.to || 0),
            per_page: Number(meta.per_page || deletedLeadsPerPage)
        };

        var $bar = $('#deletedLeadsPagination');
        var $summary = $('#deletedLeadsPageSummary');
        var $list = $('#deletedLeadsPaginationList');

        if (deletedLeadsPagination.total <= 0 || deletedLeadsPagination.total_pages <= 1) {
            $bar.removeClass('is-visible');
            $list.empty();
            return;
        }

        $bar.addClass('is-visible');
        $summary.text(
            'Showing ' + deletedLeadsPagination.from + '–' + deletedLeadsPagination.to
            + ' of ' + deletedLeadsPagination.total + ' deleted leads'
        );

        var page = deletedLeadsPagination.page;
        var totalPages = deletedLeadsPagination.total_pages;
        var startPage = Math.max(1, page - 2);
        var endPage = Math.min(totalPages, page + 2);
        var html = '';

        html += '<li class="page-item' + (page <= 1 ? ' disabled' : '') + '">'
            + '<button type="button" class="page-link js-deleted-leads-page" data-page="' + (page - 1) + '"'
            + (page <= 1 ? ' disabled' : '') + '>Prev</button></li>';

        for (var p = startPage; p <= endPage; p++) {
            html += '<li class="page-item' + (p === page ? ' active' : '') + '">'
                + '<button type="button" class="page-link js-deleted-leads-page" data-page="' + p + '">' + p + '</button></li>';
        }

        html += '<li class="page-item' + (page >= totalPages ? ' disabled' : '') + '">'
            + '<button type="button" class="page-link js-deleted-leads-page" data-page="' + (page + 1) + '"'
            + (page >= totalPages ? ' disabled' : '') + '>Next</button></li>';

        $list.html(html);
    }

    function renderDeletedLeadsTable(rows, meta) {
        deletedLeadsCache = Array.isArray(rows) ? rows : [];
        meta = meta || deletedLeadsPagination;
        var $loading = $('#deletedLeadsLoading');
        var $table = $('#deletedLeadsTable');
        var $empty = $('#deletedLeadsEmpty');
        var $body = $('#deletedLeadsTableBody');

        $loading.addClass('d-none');
        $body.empty();

        if (!deletedLeadsCache.length) {
            $table.addClass('d-none');
            $empty.removeClass('d-none');
            if (Number(meta.total || 0) > 0) {
                $('#deletedLeadsSummary').text('No deleted leads on this page');
            } else {
                $('#deletedLeadsSummary').text('0 deleted leads');
            }
            $('#btnDeletedLeadsBulkDelete').prop('disabled', true);
            $('#btnDeletedLeadsBulkRestore').prop('disabled', true);
            $('#deletedLeadsSelectAll').prop('checked', false).prop('indeterminate', false);
            renderDeletedLeadsPagination(meta);
            return;
        }

        $empty.addClass('d-none');
        $table.removeClass('d-none');
        if (Number(meta.total || 0) > 0) {
            $('#deletedLeadsSummary').text(
                meta.total + ' deleted lead' + (Number(meta.total) === 1 ? '' : 's')
            );
        } else {
            $('#deletedLeadsSummary').text(deletedLeadsCache.length + ' deleted lead' + (deletedLeadsCache.length === 1 ? '' : 's'));
        }

        deletedLeadsCache.forEach(function (lead) {
            var deletedMeta = lead.deleted_at_text || lead.deleted_at || '—';
            if (lead.deleted_by_name) {
                deletedMeta += ' Â· ' + lead.deleted_by_name;
            }
            $body.append(
                '<tr>'
                + '<td><input type="checkbox" class="js-deleted-lead-check" value="' + escDeletedHtml(lead.id) + '" aria-label="Select lead"></td>'
                + '<td><strong>' + escDeletedHtml(lead.lead_uid) + '</strong></td>'
                + '<td>' + escDeletedHtml(lead.customer_display_name || lead.customer_name) + '</td>'
                + '<td>' + escDeletedHtml(lead.assign_to || '—') + '</td>'
                + '<td class="text-muted">' + escDeletedHtml(deletedMeta) + '</td>'
                + '<td>'
                + '<button type="button" class="btn btn-outline-success btn-xs btn-sm mr-1 js-deleted-lead-restore-one" data-lead-id="' + escDeletedHtml(lead.id) + '">Restore</button>'
                + '<button type="button" class="btn btn-outline-danger btn-xs btn-sm js-deleted-lead-delete-one" data-lead-id="' + escDeletedHtml(lead.id) + '">Delete</button>'
                + '</td>'
                + '</tr>'
            );
        });

        updateDeletedLeadsBulkState();
        renderDeletedLeadsPagination(meta);
    }

    function loadDeletedLeadsModal(page) {
        if (page != null) {
            deletedLeadsPage = Math.max(1, Number(page) || 1);
        }

        $('#deletedLeadsLoading').removeClass('d-none').html('<i class="fas fa-spinner fa-spin mr-1"></i> Loading deleted leads…');
        $('#deletedLeadsTable').addClass('d-none');
        $('#deletedLeadsEmpty').addClass('d-none');
        $('#deletedLeadsTableBody').empty();
        $('#deletedLeadsSummary').text('Loading…');
        $('#deletedLeadsPagination').removeClass('is-visible');
        $('#deletedLeadsPaginationList').empty();
        $('#btnDeletedLeadsBulkDelete').prop('disabled', true);
        $('#btnDeletedLeadsBulkRestore').prop('disabled', true);
        $('#deletedLeadsSelectAll').prop('checked', false).prop('indeterminate', false);

        $.ajax({
            url: 'crm/ajax/list_deleted_leads.php',
            method: 'GET',
            data: { page: deletedLeadsPage, per_page: deletedLeadsPerPage },
            dataType: 'json'
        }).done(function (response) {
            if (!response || !response.success) {
                $('#deletedLeadsLoading').removeClass('d-none').html('<span class="text-danger">Could not load deleted leads.</span>');
                return;
            }

            var meta = response.pagination || {};
            deletedLeadsPage = Number(meta.page || deletedLeadsPage);

            if (!response.data || !response.data.length) {
                if (Number(meta.total || 0) > 0 && deletedLeadsPage > 1) {
                    loadDeletedLeadsModal(deletedLeadsPage - 1);
                    return;
                }
            }

            renderDeletedLeadsTable(response.data || [], meta);
            updateTrashBadge(Number(response.count || meta.total || 0));
        }).fail(function () {
            $('#deletedLeadsLoading').removeClass('d-none').html('<span class="text-danger">Could not load deleted leads.</span>');
        });
    }

    function permanentlyDeleteLeads(leadIds, onDone) {
        if (!leadIds.length) {
            return;
        }
        $.ajax({
            url: 'crm/ajax/bulk_delete_leads.php',
            method: 'POST',
            data: { lead_ids: leadIds },
            dataType: 'json',
            traditional: true
        }).done(function (response) {
            if (response && response.success) {
                updateTrashBadge(Number(response.remaining || 0));
                loadDeletedLeadsModal(deletedLeadsPage);
                showLeadsAlert('success', 'Deleted', response.message || 'Lead(s) permanently deleted.');
                if (typeof onDone === 'function') {
                    onDone(true, response);
                }
                return;
            }
            showLeadsAlert('error', 'Could not delete', (response && response.message) ? response.message : 'Could not delete selected leads.');
            if (typeof onDone === 'function') {
                onDone(false, response);
            }
        }).fail(function () {
            showLeadsAlert('error', 'Could not delete', 'Could not delete selected leads. Please try again.');
            if (typeof onDone === 'function') {
                onDone(false);
            }
        });
    }

    function restoreDeletedLeads(leadIds, onDone) {
        if (!leadIds.length) {
            return;
        }
        $.ajax({
            url: 'crm/ajax/restore_leads.php',
            method: 'POST',
            data: { lead_ids: leadIds },
            dataType: 'json',
            traditional: true
        }).done(function (response) {
            if (response && response.success) {
                deletedLeadsRestored = true;
                updateTrashBadge(Number(response.remaining || 0));
                loadDeletedLeadsModal(deletedLeadsPage);
                showLeadsAlert('success', 'Restored', response.message || 'Lead(s) restored to the leads list.');
                if (typeof onDone === 'function') {
                    onDone(true, response);
                }
                return;
            }
            showLeadsAlert('error', 'Could not restore', (response && response.message) ? response.message : 'Could not restore selected leads.');
            if (typeof onDone === 'function') {
                onDone(false, response);
            }
        }).fail(function () {
            showLeadsAlert('error', 'Could not restore', 'Could not restore selected leads. Please try again.');
            if (typeof onDone === 'function') {
                onDone(false);
            }
        });
    }

    $('#btnOpenDeletedLeadsModal').on('click', function () {
        deletedLeadsRestored = false;
        deletedLeadsPage = 1;
        $('#deletedLeadsModal').modal('show');
        loadDeletedLeadsModal(1);
    });

    $(document).on('click', '.js-deleted-leads-page', function (e) {
        e.preventDefault();
        if ($(this).is(':disabled') || $(this).closest('.page-item').hasClass('disabled')) {
            return;
        }
        var page = Number($(this).attr('data-page') || 1);
        if (page === deletedLeadsPage) {
            return;
        }
        loadDeletedLeadsModal(page);
    });

    $('#deletedLeadsModal').on('hidden.bs.modal', function () {
        if (deletedLeadsRestored) {
            window.location.reload();
        }
    });

    $(document).on('change', '.js-deleted-lead-check, #deletedLeadsSelectAll', function () {
        if (this.id === 'deletedLeadsSelectAll') {
            var checked = $(this).is(':checked');
            $('.js-deleted-lead-check').prop('checked', checked);
        }
        updateDeletedLeadsBulkState();
    });

    $('#btnDeletedLeadsBulkDelete').on('click', function () {
        var leadIds = $('.js-deleted-lead-check:checked').map(function () {
            return Number($(this).val());
        }).get().filter(function (id) { return id > 0; });

        if (!leadIds.length) {
            return;
        }
        var countLabel = leadIds.length === 1 ? '1 selected lead' : (leadIds.length + ' selected leads');
        var $btn = $(this);
        showLeadsConfirm({
            icon: 'warning',
            title: 'Permanently Delete Leads?',
            text: 'Permanently delete ' + countLabel + '? This cannot be undone.',
            confirmText: 'Delete Permanently',
            cancelText: 'Cancel',
            confirmColor: '#dc3545'
        }).then(function (result) {
            if (!leadsSwalConfirmed(result)) {
                return;
            }
            $btn.prop('disabled', true);
            permanentlyDeleteLeads(leadIds, function () {
                $btn.prop('disabled', false);
            });
        });
    });

    $('#btnDeletedLeadsBulkRestore').on('click', function () {
        var leadIds = $('.js-deleted-lead-check:checked').map(function () {
            return Number($(this).val());
        }).get().filter(function (id) { return id > 0; });

        if (!leadIds.length) {
            return;
        }
        var countLabel = leadIds.length === 1 ? '1 selected lead' : (leadIds.length + ' selected leads');
        var $btn = $(this);
        showLeadsConfirm({
            icon: 'question',
            title: 'Restore Leads?',
            text: 'Restore ' + countLabel + ' to the leads list?',
            confirmText: 'Restore',
            cancelText: 'Cancel',
            confirmColor: '#28a745'
        }).then(function (result) {
            if (!leadsSwalConfirmed(result)) {
                return;
            }
            $btn.prop('disabled', true);
            restoreDeletedLeads(leadIds, function () {
                $btn.prop('disabled', false);
            });
        });
    });

    $(document).on('click', '.js-deleted-lead-restore-one', function () {
        var leadId = Number($(this).attr('data-lead-id') || 0);
        if (!leadId) {
            return;
        }
        var $btn = $(this);
        showLeadsConfirm({
            icon: 'question',
            title: 'Restore Lead?',
            text: 'Restore this lead to the leads list?',
            confirmText: 'Restore',
            cancelText: 'Cancel',
            confirmColor: '#28a745'
        }).then(function (result) {
            if (!leadsSwalConfirmed(result)) {
                return;
            }
            $btn.prop('disabled', true);
            restoreDeletedLeads([leadId], function () {
                $btn.prop('disabled', false);
            });
        });
    });

    $(document).on('click', '.js-deleted-lead-delete-one', function () {
        var leadId = Number($(this).attr('data-lead-id') || 0);
        if (!leadId) {
            return;
        }
        var $btn = $(this);
        showLeadsConfirm({
            icon: 'warning',
            title: 'Permanently Delete Lead?',
            text: 'Permanently delete this lead? This cannot be undone.',
            confirmText: 'Delete Permanently',
            cancelText: 'Cancel',
            confirmColor: '#dc3545'
        }).then(function (result) {
            if (!leadsSwalConfirmed(result)) {
                return;
            }
            $btn.prop('disabled', true);
            permanentlyDeleteLeads([leadId], function () {
                $btn.prop('disabled', false);
            });
        });
    });
})();
</script>
<script src="crm/assets/quotation_confirm_tour.js?v=64"></script>
<script src="crm/assets/quotation_supplier_mail.js?v=26"></script>
<script src="crm/assets/quotation_share.js?v=2"></script>
<script>
(function () {
    // Keep Confirm Tour / Book popups on body so Bootstrap shows them above AdminLTE chrome.
    function moveConfirmModalsToBody() {
        if (typeof window.jQuery === 'undefined') {
            return;
        }
        window.jQuery('#confirmTourModal, #askConfirmTourPopup, #tourConfirmedPopup, #ctTravellerModal, #ctPaxDocsModal, #leadQuotationPreviewModal')
            .appendTo(document.body);
    }

    function ensureLeadsBookStyles() {
        if (document.getElementById('leadsBookQuickStyles')) {
            return;
        }
        var style = document.createElement('style');
        style.id = 'leadsBookQuickStyles';
        style.textContent =
            '#leadsBookQuickOverlay{position:fixed;inset:0;z-index:2147483000;background:rgba(15,23,42,.48);' +
            'display:flex;align-items:center;justify-content:center;padding:16px;box-sizing:border-box}' +
            '#leadsBookQuickCard{width:100%;max-width:420px;background:#fff;border-radius:16px;' +
            'box-shadow:0 20px 50px rgba(15,23,42,.3);text-align:center;padding:1.6rem 1.4rem 1.3rem;color:#0f172a}' +
            '#leadsBookQuickCard .lbq-icon{width:58px;height:58px;margin:0 auto .8rem;border-radius:50%;' +
            'background:#fff1f2;color:#e11d48;display:flex;align-items:center;justify-content:center;font-size:1.5rem}' +
            '#leadsBookQuickCard .lbq-icon.is-ok{background:#dcfce7;color:#15803d}' +
            '#leadsBookQuickCard h5{font-weight:800;margin:0 0 .55rem;font-size:1.15rem}' +
            '#leadsBookQuickCard p{color:#64748b;font-size:.92rem;margin:0 0 1rem}' +
            '#leadsBookQuickCard .lbq-actions{display:flex;justify-content:center;gap:.55rem;flex-wrap:wrap}' +
            '#leadsBookQuickCard .lbq-btn{min-width:110px;border-radius:10px;font-weight:700;padding:.45rem .9rem;' +
            'border:1px solid transparent;cursor:pointer;font-size:.92rem;line-height:1.3;background:#fff}' +
            '#leadsBookQuickCard .lbq-btn:disabled{opacity:.65;cursor:wait}' +
            '#leadsBookQuickCard .lbq-no,#leadsBookQuickCard .lbq-ok{border-color:#cbd5e1;color:#334155}' +
            '#leadsBookQuickCard .lbq-yes,#leadsBookQuickCard .lbq-show{background:#e11d48;border-color:#e11d48;color:#fff}';
        (document.head || document.documentElement).appendChild(style);
    }

    function removeLeadsBookOverlay() {
        var el = document.getElementById('leadsBookQuickOverlay');
        if (el && el.parentNode) {
            el.parentNode.removeChild(el);
        }
    }

    function showLeadsBookDone(quotationId) {
        ensureLeadsBookStyles();
        removeLeadsBookOverlay();
        var overlay = document.createElement('div');
        overlay.id = 'leadsBookQuickOverlay';
        overlay.innerHTML =
            '<div id="leadsBookQuickCard" role="dialog" aria-modal="true">' +
            '<div class="lbq-icon is-ok"><i class="fas fa-check"></i></div>' +
            '<h5>Tour Confirmed</h5>' +
            '<div class="lbq-actions">' +
            '<button type="button" class="lbq-btn lbq-ok" id="leadsBookQuickOk">OK</button>' +
            '<button type="button" class="lbq-btn lbq-show" id="leadsBookQuickShow">Show Booking</button>' +
            '</div></div>';
        document.body.appendChild(overlay);
        document.getElementById('leadsBookQuickOk').onclick = function () {
            removeLeadsBookOverlay();
        };
        document.getElementById('leadsBookQuickShow').onclick = function () {
            removeLeadsBookOverlay();
            openLeadsBookingsAfterConfirm(quotationId);
        };
    }

    function openLeadsBookingsAfterConfirm(quotationId) {
        quotationId = parseInt(quotationId, 10) || 0;
        if (window.CrmConfirmTour && typeof window.CrmConfirmTour.openBookings === 'function') {
            window.CrmConfirmTour.openBookings(quotationId);
            return;
        }
        var path = 'crm/bookings.php' + (quotationId ? ('?highlight=' + encodeURIComponent(String(quotationId))) : '');
        var payload = {
            type: 'mz-data-changed',
            resource: 'bookings',
            quotationId: quotationId,
            id: quotationId,
            at: Date.now()
        };
        try {
            if (window.parent && window.parent !== window) {
                window.parent.postMessage(payload, '*');
            }
        } catch (e1) { /* ignore */ }
        try {
            var topWin = window.parent && window.parent !== window ? window.parent : window;
            if (topWin.MZTabWorkspace && typeof topWin.MZTabWorkspace.open === 'function') {
                topWin.MZTabWorkspace.open(path, 'All Bookings', { pushHistory: true });
                window.setTimeout(function () {
                    try { window.parent.postMessage(payload, '*'); } catch (e2) { /* ignore */ }
                }, 250);
                return;
            }
        } catch (e3) { /* ignore */ }
        window.location.href = path;
    }

    var leadsQuickConfirmInFlight = false;
    function runLeadsQuickConfirm(quotationId, row) {
        if (leadsQuickConfirmInFlight) {
            return;
        }
        var yesBtn = document.getElementById('leadsBookQuickYes');
        if (yesBtn) {
            yesBtn.disabled = true;
            yesBtn.textContent = 'Confirming…';
        }
        leadsQuickConfirmInFlight = true;
        var body = new FormData();
        body.append('id', String(quotationId));
        fetch('crm/ajax/confirm_tour_quick.php', {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: body,
            credentials: 'same-origin'
        })
            .then(function (r) {
                return r.json().then(function (data) {
                    return { ok: r.ok, data: data };
                }).catch(function () {
                    return { ok: false, data: null };
                });
            })
            .then(function (result) {
                removeLeadsBookOverlay();
                if (!result.data || !result.data.success) {
                    window.alert((result.data && result.data.message) || 'Could not confirm tour.');
                    return;
                }
                if (row && row.parentNode) {
                    row.parentNode.removeChild(row);
                }
                // Auto-open/switch All Bookings with refreshed list
                openLeadsBookingsAfterConfirm(quotationId);
            })
            .catch(function () {
                if (yesBtn) {
                    yesBtn.disabled = false;
                    yesBtn.textContent = 'Yes';
                }
                window.alert('Could not confirm tour. Please try again.');
            })
            .then(function () {
                leadsQuickConfirmInFlight = false;
            });
    }

    function showLeadsBookAsk(quotationId, row) {
        ensureLeadsBookStyles();
        removeLeadsBookOverlay();
        var overlay = document.createElement('div');
        overlay.id = 'leadsBookQuickOverlay';
        overlay.innerHTML =
            '<div id="leadsBookQuickCard" role="dialog" aria-modal="true" aria-labelledby="leadsBookQuickTitle">' +
            '<div class="lbq-icon"><i class="fas fa-suitcase-rolling"></i></div>' +
            '<h5 id="leadsBookQuickTitle">Confirm Tour</h5>' +
            '<p>Do you want to confirm this tour?</p>' +
            '<div class="lbq-actions">' +
            '<button type="button" class="lbq-btn lbq-no" id="leadsBookQuickNo">No</button>' +
            '<button type="button" class="lbq-btn lbq-yes" id="leadsBookQuickYes">Yes</button>' +
            '</div></div>';
        document.body.appendChild(overlay);
        document.getElementById('leadsBookQuickNo').onclick = function () {
            removeLeadsBookOverlay();
        };
        document.getElementById('leadsBookQuickYes').onclick = function () {
            runLeadsQuickConfirm(quotationId, row);
        };
        overlay.addEventListener('click', function (ev) {
            if (ev.target === overlay) {
                removeLeadsBookOverlay();
            }
        });
    }

    // Capture-phase listener: works even if jQuery handlers fail inside the tab iframe.
    document.addEventListener('click', function (e) {
        var target = e.target;
        if (!target || !target.closest) {
            return;
        }
        var btn = target.closest('.js-q-book');
        if (!btn || !btn.closest('.crm-leads-ui')) {
            return;
        }
        e.preventDefault();
        e.stopPropagation();
        if (typeof e.stopImmediatePropagation === 'function') {
            e.stopImmediatePropagation();
        }

        var quotationId = parseInt(btn.getAttribute('data-quotation-id') || btn.getAttribute('data-id') || '0', 10) || 0;
        var row = btn.closest('tr');
        var leadId = parseInt(
            btn.getAttribute('data-lead-id') ||
            (row && row.getAttribute('data-lead-id')) ||
            '0',
            10
        ) || 0;

        if (!quotationId) {
            window.alert('No quotation found to book for this lead.');
            return;
        }

        // Already confirmed → open full Confirm Tour modal for this quotation/lead.
        if (btn.classList.contains('btn-confirmed') || btn.getAttribute('data-open-confirm') === '1') {
            if (window.CrmConfirmTour && typeof window.CrmConfirmTour.open === 'function' && window.jQuery) {
                window.CrmConfirmTour.open(quotationId, window.jQuery(row));
            } else {
                window.alert('Confirm Tour is unavailable. Please refresh the page.');
            }
            return;
        }

        // Unconfirmed Book on Leads: always use local Yes/No overlay + existing quick-confirm API.
        showLeadsBookAsk(quotationId, row);
    }, true);

    if (window.jQuery) {
        window.jQuery(function () {
            moveConfirmModalsToBody();
            // Avoid double-handling from the shared script once capture handler owns Book.
            window.jQuery(document).off('click.ctQuickBook', '.js-q-book');

            if (window.QSupplierMail) {
                window.QSupplierMail.init({
                    suppliers: window.Q_SUPPLIER_MAIL_CATALOG || [],
                    destinationNameToId: window.Q_DESTINATION_NAME_TO_ID || {},
                    mailTemplate: { subject: '', body_html: '', meta: {} }
                });
            }
        });
    } else {
        moveConfirmModalsToBody();
    }
})();
</script>

</body>

</html>
