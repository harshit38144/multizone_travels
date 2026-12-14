<?php
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../../includes/geo_locations.php';

header('Content-Type: application/json; charset=utf-8');

if (!isset($conn) || !($conn instanceof mysqli) || $conn->connect_errno) {
    echo json_encode(['success' => false, 'message' => 'Database connection failed.', 'data' => []]);
    exit;
}

geoEnsureTables($conn);

$query = trim((string) ($_GET['q'] ?? ''));
$destinationId = max(0, (int) ($_GET['destination_id'] ?? 0));
$countryId = max(0, (int) ($_GET['country_id'] ?? 0));
$limit = min(30, max(5, (int) ($_GET['limit'] ?? 20)));

function citySearchTableExists(mysqli $conn, string $table): bool
{
    static $cache = [];
    if (isset($cache[$table])) {
        return $cache[$table];
    }
    $safe = $conn->real_escape_string($table);
    $res = $conn->query("SHOW TABLES LIKE '{$safe}'");
    $cache[$table] = $res && $res->num_rows > 0;

    return $cache[$table];
}

function citySearchColumnExists(mysqli $conn, string $table, string $column): bool
{
    static $cache = [];
    $key = $table . '.' . $column;
    if (isset($cache[$key])) {
        return $cache[$key];
    }
    $safeTable = str_replace('`', '', $table);
    $safeCol = $conn->real_escape_string($column);
    $res = $conn->query("SHOW COLUMNS FROM `{$safeTable}` LIKE '{$safeCol}'");
    $cache[$key] = $res && $res->num_rows > 0;

    return $cache[$key];
}

$destName = '';
$destRegion = '';
$destCountry = '';
if ($destinationId > 0 && citySearchTableExists($conn, 'destinations')) {
    $destStmt = $conn->prepare('SELECT name, country, region FROM destinations WHERE id = ? LIMIT 1');
    if ($destStmt) {
        $destStmt->bind_param('i', $destinationId);
        $destStmt->execute();
        $destRes = $destStmt->get_result();
        $destRow = $destRes ? $destRes->fetch_assoc() : null;
        $destStmt->close();

        $destName = trim((string) ($destRow['name'] ?? ''));
        $destRegion = trim((string) ($destRow['region'] ?? ''));
        $destCountry = trim((string) ($destRow['country'] ?? ''));
        if ($countryId <= 0 && $destCountry !== '' && citySearchTableExists($conn, 'countries')) {
            $countryStmt = $conn->prepare('SELECT id FROM countries WHERE name = ? LIMIT 1');
            if ($countryStmt) {
                $countryStmt->bind_param('s', $destCountry);
                $countryStmt->execute();
                $countryRes = $countryStmt->get_result();
                $countryRow = $countryRes ? $countryRes->fetch_assoc() : null;
                $countryStmt->close();
                if ($countryRow) {
                    $countryId = (int) $countryRow['id'];
                }
            }
        }
    }
}

function citySearchPreferredNames(string $destinationName, string $region): array
{
    $key = strtolower(trim($destinationName));
    $map = [
        'kerala' => ['Kochi', 'Cochin', 'Munnar', 'Alleppey', 'Alappuzha', 'Thekkady', 'Kumarakom', 'Kovalam', 'Thiruvananthapuram', 'Trivandrum', 'Kozhikode', 'Calicut', 'Wayanad', 'Varkala', 'Thrissur', 'Guruvayur', 'Kottayam', 'Kumily', 'Vagamon', 'Kannur', 'Bekal', 'Athirappilly'],
        'goa' => ['Panaji', 'Panjim', 'Calangute', 'Candolim', 'Baga', 'Anjuna', 'Colva', 'Palolem', 'Margao', 'Vasco da Gama', 'Mapusa', 'Dona Paula'],
        'goa beach escape' => ['Panaji', 'Panjim', 'Calangute', 'Candolim', 'Baga', 'Anjuna', 'Colva', 'Palolem', 'Margao'],
        'kashmir' => ['Srinagar', 'Gulmarg', 'Pahalgam', 'Sonmarg', 'Anantnag', 'Baramulla'],
        'manali' => ['Manali', 'Kullu', 'Naggar', 'Solang', 'Manikaran', 'Kasol', 'Shimla'],
        'rajasthan' => ['Jaipur', 'Udaipur', 'Jodhpur', 'Jaisalmer', 'Pushkar', 'Mount Abu', 'Bikaner', 'Ajmer', 'Ranthambore'],
        'andaman islands' => ['Port Blair', 'Havelock', 'Swaraj Dweep', 'Neil Island', 'Shaheed Dweep'],
        'dubai' => ['Dubai', 'Sharjah', 'Abu Dhabi'],
        'bali' => ['Denpasar', 'Ubud', 'Kuta', 'Seminyak', 'Nusa Dua', 'Sanur', 'Canggu', 'Jimbaran'],
        'maldives' => ['Male', 'Maafushi', 'Hulhumale'],
        'singapore' => ['Singapore'],
        'thailand' => ['Bangkok', 'Phuket', 'Pattaya', 'Krabi', 'Chiang Mai', 'Koh Samui'],
        'bhutan' => ['Thimphu', 'Paro', 'Punakha', 'Phuentsholing'],
        'switzerland' => ['Zurich', 'Geneva', 'Lucerne', 'Interlaken', 'Zermatt', 'Bern'],
        'tokyo' => ['Tokyo'],
        'ranchi' => ['Ranchi'],
    ];

    $names = [];
    if ($destinationName !== '') {
        $names[] = $destinationName;
    }
    if (isset($map[$key])) {
        $names = array_merge($names, $map[$key]);
    }
    if ($region !== '' && strcasecmp($region, $destinationName) !== 0) {
        $names[] = $region;
    }

    $unique = [];
    foreach ($names as $name) {
        $name = trim((string) $name);
        if ($name === '') {
            continue;
        }
        $unique[strtolower($name)] = $name;
    }

    return array_values($unique);
}

if (!citySearchTableExists($conn, 'cities') || !citySearchTableExists($conn, 'countries')) {
    echo json_encode(['success' => true, 'data' => []], JSON_UNESCAPED_UNICODE);
    exit;
}

$hasStates = citySearchTableExists($conn, 'states')
    && citySearchColumnExists($conn, 'cities', 'state_id');
$hasIsDeleted = citySearchColumnExists($conn, 'cities', 'is_deleted');

$sql = 'SELECT ci.id, ci.name, co.name AS country_name';
$sql .= $hasStates ? ', st.name AS state_name, ci.state_id' : ", '' AS state_name, 0 AS state_id";
$sql .= citySearchColumnExists($conn, 'cities', 'airport_code')
    ? ', ci.airport_code'
    : ", '' AS airport_code";
$sql .= ' FROM cities ci INNER JOIN countries co ON co.id = ci.country_id';
if ($hasStates) {
    $sql .= ' LEFT JOIN states st ON st.id = ci.state_id';
}

$where = ['1=1'];
if ($hasIsDeleted) {
    $where[] = 'COALESCE(ci.is_deleted, 0) = 0';
}

$params = [];
$types = '';

if ($countryId > 0) {
    $where[] = 'ci.country_id = ?';
    $types .= 'i';
    $params[] = $countryId;
}

$cityAliases = [
    'alleppey' => 'Alappuzha',
    'cochin' => 'Kochi',
    'trivandrum' => 'Thiruvananthapuram',
    'calicut' => 'Kozhikode',
    'bombay' => 'Mumbai',
    'madras' => 'Chennai',
    'calcutta' => 'Kolkata',
    'bangalore' => 'Bengaluru',
    'pondicherry' => 'Puducherry',
];
$aliasTarget = $cityAliases[strtolower($query)] ?? '';

if ($query !== '') {
    if ($aliasTarget !== '') {
        $where[] = '(ci.name LIKE ? OR LOWER(ci.name) = LOWER(?))';
        $types .= 'ss';
        $params[] = '%' . $query . '%';
        $params[] = $aliasTarget;
    } else {
        $where[] = 'ci.name LIKE ?';
        $types .= 's';
        $params[] = '%' . $query . '%';
    }
}

$preferredNames = $destinationId > 0 ? citySearchPreferredNames($destName, $destRegion) : [];
$preferredLookup = [];
foreach ($preferredNames as $preferredName) {
    $preferredLookup[strtolower($preferredName)] = true;
}

$hotelCityIds = [];
if ($destinationId > 0 && citySearchTableExists($conn, 'crm_hotels')) {
    $hotelStmt = $conn->prepare('SELECT DISTINCT city_id FROM crm_hotels WHERE destination_id = ? AND is_active = 1 AND city_id > 0');
    if ($hotelStmt) {
        $hotelStmt->bind_param('i', $destinationId);
        $hotelStmt->execute();
        $hotelRes = $hotelStmt->get_result();
        while ($hotelRes && ($hotelRow = $hotelRes->fetch_assoc())) {
            $hotelCityIds[(int) $hotelRow['city_id']] = true;
        }
        $hotelStmt->close();
    }
}

$stateId = 0;
if ($hasStates && ($destName !== '' || $destRegion !== '')) {
    $stateStmt = $conn->prepare('SELECT id FROM states WHERE LOWER(name) = LOWER(?) OR LOWER(name) = LOWER(?) LIMIT 1');
    if ($stateStmt) {
        $stateName = $destName;
        $stateRegion = $destRegion !== '' ? $destRegion : $destName;
        $stateStmt->bind_param('ss', $stateName, $stateRegion);
        $stateStmt->execute();
        $stateRes = $stateStmt->get_result();
        $stateRow = $stateRes ? $stateRes->fetch_assoc() : null;
        $stateStmt->close();
        $stateId = (int) ($stateRow['id'] ?? 0);
    }
}

if ($destinationId > 0 && $query === '') {
    $preferredWhere = $where;
    $preferredTypes = $types;
    $preferredParams = $params;
    $namePlaceholders = [];
    foreach ($preferredNames as $preferredName) {
        $namePlaceholders[] = '?';
        $preferredTypes .= 's';
        $preferredParams[] = strtolower($preferredName);
    }
    $idPlaceholders = [];
    foreach (array_keys($hotelCityIds) as $hotelCityId) {
        $idPlaceholders[] = '?';
        $preferredTypes .= 'i';
        $preferredParams[] = (int) $hotelCityId;
    }
    $matchParts = [];
    if ($namePlaceholders) {
        $matchParts[] = 'LOWER(ci.name) IN (' . implode(',', $namePlaceholders) . ')';
    }
    if ($idPlaceholders) {
        $matchParts[] = 'ci.id IN (' . implode(',', $idPlaceholders) . ')';
    }
    if ($stateId > 0 && $hasStates) {
        $matchParts[] = 'ci.state_id = ?';
        $preferredTypes .= 'i';
        $preferredParams[] = $stateId;
    }
    if ($matchParts) {
        $preferredWhere[] = '(' . implode(' OR ', $matchParts) . ')';
        $sql .= ' WHERE ' . implode(' AND ', $preferredWhere);
        $sql .= ' ORDER BY ci.name ASC LIMIT ' . (int) max($limit, 40);
        $types = $preferredTypes;
        $params = $preferredParams;
    } else {
        $sql .= ' WHERE ' . implode(' AND ', $where) . ' ORDER BY ci.name ASC LIMIT ' . (int) $limit;
    }
} else {
    $sql .= ' WHERE ' . implode(' AND ', $where);
    if ($query !== '') {
        $prefix = $query . '%';
        $sql .= ' ORDER BY
            (LOWER(ci.name) = LOWER(?)) DESC,
            (ci.name LIKE ?) DESC,
            CHAR_LENGTH(ci.name) ASC,
            ci.name ASC';
        $types .= 'ss';
        $params[] = $query;
        $params[] = $prefix;
    } else {
        $sql .= ' ORDER BY ci.name ASC';
    }
    $fetchLimit = $destinationId > 0 ? 80 : (int) $limit;
    $sql .= ' LIMIT ' . (int) $fetchLimit;
}

$rows = [];
$stmt = $conn->prepare($sql);
if ($stmt) {
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $res = $stmt->get_result();
    $seen = [];
    while ($row = $res->fetch_assoc()) {
        $cityId = (int) ($row['id'] ?? 0);
        $cityName = trim((string) ($row['name'] ?? ''));
        if ($cityId <= 0 || $cityName === '' || isset($seen[$cityId])) {
            continue;
        }
        $seen[$cityId] = true;
        $stateName = trim((string) ($row['state_name'] ?? ''));
        $isPreferred = isset($preferredLookup[strtolower($cityName)])
            || ($aliasTarget !== '' && strcasecmp($cityName, $aliasTarget) === 0)
            || isset($hotelCityIds[$cityId])
            || ($stateId > 0 && (int) ($row['state_id'] ?? 0) === $stateId)
            || ($destName !== '' && $stateName !== '' && strcasecmp($stateName, $destName) === 0)
            || ($destRegion !== '' && $stateName !== '' && strcasecmp($stateName, $destRegion) === 0);
        $rows[] = [
            'id' => $cityId,
            'name' => $cityName,
            'country_name' => (string) ($row['country_name'] ?? ''),
            'state_name' => $stateName,
            'airport_code' => (string) ($row['airport_code'] ?? ''),
            'preferred' => $isPreferred ? 1 : 0,
        ];
    }
    $stmt->close();
}

if ($destinationId > 0) {
    usort($rows, static function ($a, $b) use ($query, $preferredNames) {
        if ((int) $a['preferred'] !== (int) $b['preferred']) {
            return (int) $b['preferred'] <=> (int) $a['preferred'];
        }
        if ($query === '') {
            $order = [];
            foreach ($preferredNames as $index => $name) {
                $order[strtolower($name)] = $index;
            }
            $aOrder = $order[strtolower($a['name'])] ?? 1000;
            $bOrder = $order[strtolower($b['name'])] ?? 1000;
            if ($aOrder !== $bOrder) {
                return $aOrder <=> $bOrder;
            }
        }
        return strcasecmp($a['name'], $b['name']);
    });

    if ($query === '') {
        $preferredRows = array_values(array_filter($rows, static function ($row) {
            return !empty($row['preferred']);
        }));
        if ($preferredRows) {
            $rows = $preferredRows;
        }
    }

    $rows = array_slice($rows, 0, (int) $limit);
    foreach ($rows as &$row) {
        unset($row['preferred']);
    }
    unset($row);
} else {
    $rows = array_slice($rows, 0, (int) $limit);
}

echo json_encode([
    'success' => true,
    'data' => $rows,
], JSON_UNESCAPED_UNICODE);
