<?php

/**
 * Schema + helpers for the Quotation Generator.
 */

function crmEnsureQuotationTables(mysqli $conn)
{
    $sql = "CREATE TABLE IF NOT EXISTS `crm_quotations` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `quotation_uid` VARCHAR(40) NOT NULL,
        `guest_name` VARCHAR(150) NOT NULL,
        `reference_name` VARCHAR(150) DEFAULT NULL,
        `mobile_no` VARCHAR(40) DEFAULT NULL,
        `email` VARCHAR(190) DEFAULT NULL,
        `destination` VARCHAR(190) DEFAULT NULL,
        `tentative_date` DATE DEFAULT NULL,
        `no_of_nights` INT DEFAULT 0,
        `no_of_adults` INT DEFAULT 1,
        `no_of_children` INT DEFAULT 0,
        `flights_json` LONGTEXT,
        `hotels_json` LONGTEXT,
        `itinerary_json` LONGTEXT,
        `inclusion` MEDIUMTEXT,
        `exclusion` MEDIUMTEXT,
        `payment_policy` MEDIUMTEXT,
        `cancellation_policy` MEDIUMTEXT,
        `terms_conditions` MEDIUMTEXT,
        `other_details` MEDIUMTEXT,
        `cost_sheet_json` LONGTEXT,
        `total_cost` DECIMAL(14,2) DEFAULT 0,
        `profit_type` VARCHAR(10) DEFAULT 'percent',
        `profit_value` DECIMAL(14,2) DEFAULT 0,
        `package_total` DECIMAL(14,2) DEFAULT 0,
        `price_per_adult` DECIMAL(14,2) DEFAULT 0,
        `quotation_total` DECIMAL(14,2) DEFAULT 0,
        `without_itinerary` TINYINT(1) DEFAULT 0,
        `hide_gst_note` TINYINT(1) DEFAULT 0,
        `created_by_id` INT DEFAULT NULL,
        `created_by_name` VARCHAR(120) DEFAULT NULL,
        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uniq_quotation_uid` (`quotation_uid`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    $conn->query($sql);

    $cols = [
        'tour_confirmed' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'tour_confirm_json' => 'LONGTEXT DEFAULT NULL',
        'tour_confirmed_at' => 'DATETIME DEFAULT NULL',
        'lead_id' => 'INT UNSIGNED DEFAULT NULL',
        'version' => 'INT UNSIGNED NOT NULL DEFAULT 1',
        'status' => "VARCHAR(20) NOT NULL DEFAULT 'published'",
        'wizard_step' => 'TINYINT UNSIGNED NOT NULL DEFAULT 1',
        'no_of_infants' => 'INT DEFAULT 0',
        'cover_page_id' => 'INT UNSIGNED NOT NULL DEFAULT 0',
        'cover_page_image' => "VARCHAR(255) NOT NULL DEFAULT ''",
        'cover_page_design' => 'LONGTEXT NULL',
        'section_flights_enabled' => 'TINYINT(1) NOT NULL DEFAULT 1',
        'section_hotels_enabled' => 'TINYINT(1) NOT NULL DEFAULT 1',
        'section_itinerary_enabled' => 'TINYINT(1) NOT NULL DEFAULT 1',
    ];
    foreach ($cols as $col => $ddl) {
        $chk = $conn->query("SHOW COLUMNS FROM `crm_quotations` LIKE '" . $conn->real_escape_string($col) . "'");
        if ($chk && $chk->num_rows === 0) {
            $conn->query("ALTER TABLE `crm_quotations` ADD `" . $col . "` " . $ddl);
        }
    }

    $conn->query("CREATE TABLE IF NOT EXISTS `crm_quotation_versions` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `quotation_id` INT UNSIGNED NOT NULL,
        `lead_id` INT UNSIGNED DEFAULT NULL,
        `version` INT UNSIGNED NOT NULL DEFAULT 1,
        `quotation_uid` VARCHAR(40) NOT NULL,
        `snapshot_json` LONGTEXT NOT NULL,
        `saved_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `idx_qv_quotation` (`quotation_id`),
        KEY `idx_qv_lead` (`lead_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    crmQuotationRepairInconsistentRecords($conn);
}

/**
 * One-shot per request: repair corrupt status values and bind orphans by Lead UID only.
 * Never links quotations by customer phone/email/name.
 */
function crmQuotationRepairInconsistentRecords(mysqli $conn): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    // Bind orphan quotations to leads via unique quotation_uid = lead_uid (Lead identity).
    @$conn->query(
        "UPDATE `crm_quotations` q
         INNER JOIN `crm_leads` l
            ON l.`lead_uid` = q.`quotation_uid`
           AND TRIM(IFNULL(l.`lead_uid`, '')) <> ''
         SET q.`lead_id` = l.`id`
         WHERE (q.`lead_id` IS NULL OR q.`lead_id` = 0 OR q.`lead_id` <> l.`id`)"
    );

    // Confirmed tours must be published.
    @$conn->query(
        "UPDATE `crm_quotations`
         SET `status` = 'published'
         WHERE `tour_confirmed` = 1
           AND `status` IN ('0', '', 'draft')"
    );

    // Rows with archived versions were published at least once.
    @$conn->query(
        "UPDATE `crm_quotations` q
         SET q.`status` = 'published'
         WHERE q.`status` IN ('0', '')
           AND EXISTS (
             SELECT 1 FROM `crm_quotation_versions` v
             WHERE v.`quotation_id` = q.`id`
           )"
    );

    // Corrupt status on leads already marked Quoted/Confirmed → published.
    @$conn->query(
        "UPDATE `crm_quotations` q
         INNER JOIN `crm_leads` l ON l.`id` = q.`lead_id`
         SET q.`status` = 'published'
         WHERE q.`status` IN ('0', '')
           AND l.`stage` IN ('quoted', 'confirmed')"
    );

    // Remaining corrupt statuses are unfinished drafts.
    @$conn->query(
        "UPDATE `crm_quotations`
         SET `status` = 'draft'
         WHERE `status` IN ('0', '')"
    );
}

/** @return array<string, string> */
/**
 * Customer-facing total for Confirm Tour: the pricing Grand Total (package + GST + TCS when international).
 * Falls back to the saved quotation total, then the package total.
 */
function crmQuotationGrandTotal(array $row): float
{
    $package = round((float) ($row['package_total'] ?? 0));
    $quoted = round((float) ($row['quotation_total'] ?? 0));
    $sheet = $row['cost_sheet_json'] ?? '';
    if (is_string($sheet) && $sheet !== '') {
        $decoded = json_decode($sheet, true);
        if (is_array($decoded) && isset($decoded['tour_cost']) && is_array($decoded['tour_cost'])) {
            $grand = round((float) ($decoded['tour_cost']['grand_total'] ?? 0));
            if ($grand > 0) {
                return (float) $grand;
            }
        }
    }
    if ($quoted > 0) {
        return (float) $quoted;
    }
    return (float) $package;
}

/**
 * Supplier-facing Confirm Tour Cost: Pricing "TOTAL COST" (before profit / GST).
 * Prefers the active pricing option total_cost from cost_sheet_json, then the column.
 */
function crmQuotationSupplierTotal(array $row): float
{
    $column = round((float) ($row['total_cost'] ?? 0));
    $sheet = $row['cost_sheet_json'] ?? '';
    if (is_string($sheet) && $sheet !== '') {
        $decoded = json_decode($sheet, true);
        if (is_array($decoded)) {
            $options = $decoded['options'] ?? null;
            if (is_array($options) && $options) {
                $activeId = (string) ($decoded['active_option_id'] ?? '');
                $picked = null;
                foreach ($options as $opt) {
                    if (!is_array($opt)) {
                        continue;
                    }
                    if ($activeId !== '' && (string) ($opt['category_id'] ?? '') === $activeId) {
                        $picked = $opt;
                        break;
                    }
                    if ($picked === null) {
                        $picked = $opt;
                    }
                }
                if (is_array($picked)) {
                    $optTotal = round((float) ($picked['total_cost'] ?? 0));
                    if ($optTotal > 0) {
                        return (float) $optTotal;
                    }
                }
            }
        }
    }
    return (float) $column;
}

function crmQuotationConfirmServiceMap()
{
    return [
        'visa' => 'Visa',
        'hotels' => 'Hotels',
        'land_package' => 'Land Package',
        'forex' => 'Forex',
        'train' => 'Train',
        'flight' => 'Flight',
        'travel_insurance' => 'Travel Insurance',
        'transfers' => 'Transfers',
        'tours' => 'Tours',
        'cruise' => 'Cruise',
    ];
}

/**
 * @return 'full'|'half'|'minimum'|null
 */
function crmQuotationPaymentLevel($total, $paid)
{
    $total = (float) $total;
    $paid = (float) $paid;
    if ($paid <= 0) {
        return null;
    }
    if ($total <= 0) {
        return 'minimum';
    }
    if ($paid >= $total) {
        return 'full';
    }
    if ($paid >= ($total / 2)) {
        return 'half';
    }
    return 'minimum';
}

/**
 * Stable id of a Confirm Tour service row (vouchers are linked to it). Rows saved before uids
 * existed get a position-based id, which is persisted on the next save.
 */
function crmQuotationServiceUid(array $row, int $index): string
{
    $uid = substr((string) preg_replace('/[^A-Za-z0-9_\-]/', '', (string) ($row['uid'] ?? '')), 0, 60);
    if ($uid !== '') {
        return $uid;
    }
    $key = preg_replace('/[^A-Za-z0-9_\-]/', '', (string) ($row['key'] ?? ''));
    return 's' . ($index + 1) . '_' . $key;
}

function crmQuotationNormalizeConfirmPayload($raw)
{
    $map = crmQuotationConfirmServiceMap();
    $services = [];
    if (is_array($raw)) {
        $list = isset($raw['services']) && is_array($raw['services']) ? $raw['services'] : [];
        foreach ($list as $row) {
            if (!is_array($row)) {
                continue;
            }
            $key = trim((string) ($row['key'] ?? ''));
            if ($key === '' || !isset($map[$key])) {
                continue;
            }
            $total = (float) ($row['total'] ?? 0);
            $paid = (float) ($row['paid'] ?? 0);
            $label = trim((string) ($row['label'] ?? ''));
            if ($label === '') {
                $label = $map[$key];
            }
            $service = [
                'uid' => crmQuotationServiceUid($row, count($services)),
                'key' => $key,
                'label' => $label,
                'supplier' => trim((string) ($row['supplier'] ?? '')),
                'total' => $total,
                'paid' => $paid,
                'balance' => max(0, round($total - $paid, 2)),
            ];
            $supplierId = (int) ($row['supplier_id'] ?? 0);
            if ($supplierId > 0) {
                $service['supplier_id'] = $supplierId;
            }
            $sourceId = substr((string) preg_replace('/[^A-Za-z0-9_\-]/', '', (string) ($row['source_id'] ?? '')), 0, 40);
            if ($sourceId !== '') {
                $service['source_id'] = $sourceId;
            }
            $services[] = $service;
        }
    }

    $guestAttachmentName = trim((string) ($raw['guest_attachment_name'] ?? ''));
    $guestAttachmentPath = trim((string) ($raw['guest_attachment_path'] ?? ''));
    $travellers = crmQuotationNormalizeConfirmTravellers(is_array($raw) ? ($raw['travellers'] ?? []) : []);

    $out = [
        'guest_name' => trim((string) ($raw['guest_name'] ?? '')),
        'mobile_no' => trim((string) ($raw['mobile_no'] ?? '')),
        'email' => trim((string) ($raw['email'] ?? '')),
        'travellers' => $travellers,
        'services' => $services,
    ];
    if ($guestAttachmentName !== '' || $guestAttachmentPath !== '') {
        $out['guest_attachment_name'] = $guestAttachmentName;
        $out['guest_attachment_path'] = $guestAttachmentPath;
    }
    return $out;
}

/**
 * @param mixed $raw
 * @return list<array<string, mixed>>
 */
function crmQuotationNormalizeConfirmTravellers($raw): array
{
    if (!is_array($raw)) {
        return [];
    }
    $out = [];
    foreach ($raw as $row) {
        if (!is_array($row)) {
            continue;
        }
        $name = trim((string) ($row['name'] ?? ''));
        if ($name === '') {
            continue;
        }
        $type = strtolower(trim((string) ($row['type'] ?? 'adult')));
        if (!in_array($type, ['adult', 'child', 'infant'], true)) {
            $type = 'adult';
        }
        $age = $row['age'] ?? null;
        $ageVal = ($age === '' || $age === null) ? null : max(0, (int) $age);
        $docs = [];
        if (!empty($row['documents']) && is_array($row['documents'])) {
            foreach ($row['documents'] as $doc) {
                if (!is_array($doc)) {
                    continue;
                }
                $docName = trim((string) ($doc['name'] ?? ''));
                $docPath = trim((string) ($doc['path'] ?? ''));
                if ($docName === '' && $docPath === '') {
                    continue;
                }
                $docs[] = [
                    'name' => $docName !== '' ? $docName : basename($docPath),
                    'path' => $docPath,
                ];
            }
        }
        $id = trim((string) ($row['id'] ?? ''));
        if ($id === '') {
            $id = 't_' . substr(sha1($name . '|' . $type . '|' . microtime(true) . '|' . count($out)), 0, 12);
        }
        $dob = trim((string) ($row['dob'] ?? ''));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dob)) {
            $dob = '';
        }
        if ($ageVal === null && $dob !== '') {
            $ageVal = crmQuotationAgeFromDob($dob);
        }
        $gender = ucfirst(strtolower(trim((string) ($row['gender'] ?? ''))));
        if (!in_array($gender, ['Male', 'Female', 'Other'], true)) {
            $gender = '';
        }
        $out[] = [
            'id' => $id,
            'name' => $name,
            'type' => $type,
            'age' => $ageVal,
            'passport_number' => trim((string) ($row['passport_number'] ?? '')),
            'passport_expiry' => trim((string) ($row['passport_expiry'] ?? '')),
            'relation' => trim((string) ($row['relation'] ?? '')),
            'mobile' => trim((string) ($row['mobile'] ?? '')),
            'email' => trim((string) ($row['email'] ?? '')),
            'dob' => $dob,
            'gender' => $gender,
            'nationality' => mb_substr(trim((string) ($row['nationality'] ?? '')), 0, 80),
            'id_type' => mb_substr(trim((string) ($row['id_type'] ?? '')), 0, 60),
            'id_number' => mb_substr(trim((string) ($row['id_number'] ?? '')), 0, 80),
            'address' => mb_substr(trim((string) ($row['address'] ?? '')), 0, 255),
            'city' => mb_substr(trim((string) ($row['city'] ?? '')), 0, 120),
            'state' => mb_substr(trim((string) ($row['state'] ?? '')), 0, 120),
            'country' => mb_substr(trim((string) ($row['country'] ?? '')), 0, 120),
            'pincode' => mb_substr(trim((string) ($row['pincode'] ?? '')), 0, 20),
            'documents' => $docs,
        ];
    }
    return $out;
}

/** Contact columns ↔ traveller keys for the identity/address details read from documents. */
function crmQuotationTravellerDetailColumns(): array
{
    return [
        'dob' => 'date_of_birth',
        'gender' => 'gender',
        'nationality' => 'nationality',
        'id_type' => 'id_proof_type',
        'id_number' => 'id_proof_number',
        'address' => 'address_line1',
        'city' => 'city',
        'state' => 'state',
        'country' => 'country',
        'pincode' => 'pincode',
    ];
}

function crmQuotationTravellerDetailsFromRow(?array $row): array
{
    $out = [];
    foreach (crmQuotationTravellerDetailColumns() as $key => $col) {
        $val = is_array($row) ? trim((string) ($row[$col] ?? '')) : '';
        if ($key === 'dob' && ($val === '0000-00-00' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $val))) {
            $val = '';
        }
        $out[$key] = $val;
    }
    return $out;
}

/**
 * Update only the non-empty detail fields of a contact row (crm_contact_profiles / crm_contact_family).
 */
function crmQuotationUpdateContactDetails(mysqli $conn, string $table, string $whereSql, string $whereTypes, array $whereParams, array $traveller): void
{
    if (!in_array($table, ['crm_contact_profiles', 'crm_contact_family'], true)) {
        return;
    }
    $sets = [];
    $types = '';
    $params = [];
    foreach (crmQuotationTravellerDetailColumns() as $key => $col) {
        $val = trim((string) ($traveller[$key] ?? ''));
        if ($val === '') {
            continue;
        }
        $sets[] = '`' . $col . '` = ?';
        $types .= 's';
        $params[] = $val;
    }
    if (!$sets) {
        return;
    }
    $stmt = $conn->prepare('UPDATE `' . $table . '` SET ' . implode(', ', $sets) . ' WHERE ' . $whereSql . ' LIMIT 1');
    if (!$stmt) {
        return;
    }
    $types .= $whereTypes;
    $params = array_merge($params, $whereParams);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $stmt->close();
}

function crmQuotationDocKey(string $value): string
{
    return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $value));
}

/**
 * Find the lead's primary contact or saved family member matching a scanned document
 * (document number first, then name).
 *
 * @param array{name?: string, passport_number?: string, id_number?: string} $data
 * @return array{id: string, name: string, relation: string, by: string}|null
 */
function crmQuotationFindContactMatch(mysqli $conn, int $leadId, array $data): ?array
{
    if ($leadId <= 0) {
        return null;
    }
    $docKeys = array_values(array_filter([
        crmQuotationDocKey((string) ($data['passport_number'] ?? '')),
        crmQuotationDocKey((string) ($data['id_number'] ?? '')),
    ], static function ($k) {
        return strlen($k) >= 5;
    }));
    $nameKey = crmQuotationNameKey((string) ($data['name'] ?? ''));

    $candidates = [];
    $profile = lcGetProfile($conn, $leadId);
    if (is_array($profile)) {
        $candidates[] = [
            'id' => 'primary_' . $leadId,
            'name' => trim(($profile['first_name'] ?? '') . ' ' . ($profile['last_name'] ?? '')),
            'relation' => 'Primary Contact',
            'row' => $profile,
        ];
    }
    foreach (lcGetFamily($conn, $leadId) as $member) {
        $candidates[] = [
            'id' => 'family_' . (int) ($member['id'] ?? 0),
            'name' => trim(($member['first_name'] ?? '') . ' ' . ($member['last_name'] ?? '')),
            'relation' => trim((string) ($member['relation'] ?? '')),
            'row' => $member,
        ];
    }

    foreach (['doc', 'name'] as $pass) {
        foreach ($candidates as $c) {
            if ($pass === 'doc') {
                $theirs = [
                    crmQuotationDocKey((string) ($c['row']['passport_number'] ?? '')),
                    crmQuotationDocKey((string) ($c['row']['id_proof_number'] ?? '')),
                ];
                if ($docKeys && array_intersect($docKeys, array_filter($theirs))) {
                    return ['id' => $c['id'], 'name' => $c['name'], 'relation' => $c['relation'], 'by' => 'document number'];
                }
            } elseif ($nameKey !== '' && crmQuotationNameKey($c['name']) === $nameKey) {
                return ['id' => $c['id'], 'name' => $c['name'], 'relation' => $c['relation'], 'by' => 'name'];
            }
        }
    }
    return null;
}

function crmQuotationAgeFromDob(?string $dob): ?int
{
    $dob = trim((string) $dob);
    if ($dob === '' || $dob === '0000-00-00' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dob)) {
        return null;
    }
    try {
        $born = new DateTimeImmutable($dob);
        $now = new DateTimeImmutable('today');
        return max(0, (int) $born->diff($now)->y);
    } catch (Throwable $e) {
        return null;
    }
}

function crmQuotationLoadContactsLib(mysqli $conn): bool
{
    $contactsFile = __DIR__ . '/../../includes/lead_contacts_db.php';
    if (!is_file($contactsFile)) {
        return false;
    }
    require_once $contactsFile;
    if (function_exists('lcEnsureContactTables')) {
        lcEnsureContactTables($conn);
    }
    return function_exists('lcGetProfile') && function_exists('lcGetFamily');
}

/** Remove a leading honorific (Mr/Mrs/…) so names stored in contacts don't double up with the title column. */
function crmQuotationStripNameTitle(string $name, string $title = ''): string
{
    $name = trim(preg_replace('/\s+/', ' ', $name));
    $titles = ['mr', 'mrs', 'ms', 'miss', 'master', 'dr'];
    $title = strtolower(rtrim(trim($title), '.'));
    if ($title !== '' && !in_array($title, $titles, true)) {
        $titles[] = $title;
    }
    if (preg_match('/^([A-Za-z]+)\.?\s+(.+)$/', $name, $m) && in_array(strtolower($m[1]), $titles, true)) {
        return trim($m[2]);
    }
    return $name;
}

function crmQuotationNameKey(string $name): string
{
    return strtolower(crmQuotationStripNameTitle($name));
}

function crmQuotationTravellerTypeFor(?int $age, string $relation = ''): string
{
    if ($age !== null) {
        if ($age < 2) {
            return 'infant';
        }
        return $age < 12 ? 'child' : 'adult';
    }
    $relation = strtolower($relation);
    if ($relation === 'son' || $relation === 'daughter' || strpos($relation, 'child') !== false) {
        return 'child';
    }
    if (strpos($relation, 'infant') !== false || strpos($relation, 'baby') !== false) {
        return 'infant';
    }
    return 'adult';
}

function crmQuotationDocsFromContactRow(array $row, array $fields): array
{
    $docs = [];
    foreach ($fields as $field) {
        $path = trim((string) ($row[$field] ?? ''));
        if ($path !== '') {
            $docs[] = ['name' => basename($path), 'path' => $path];
        }
    }
    return $docs;
}

function crmQuotationTravellerFromFamilyRow(array $member): ?array
{
    $name = trim(trim((string) ($member['first_name'] ?? '')) . ' ' . trim((string) ($member['last_name'] ?? '')));
    if ($name === '') {
        return null;
    }
    $age = crmQuotationAgeFromDob((string) ($member['date_of_birth'] ?? ''));
    $relation = trim((string) ($member['relation'] ?? ''));
    return array_merge([
        'id' => 'family_' . (int) ($member['id'] ?? 0),
        'name' => $name,
        'type' => crmQuotationTravellerTypeFor($age, $relation),
        'age' => $age,
        'passport_number' => trim((string) ($member['passport_number'] ?? '')),
        'passport_expiry' => trim((string) ($member['passport_expiry'] ?? '')),
        'relation' => $relation,
        'mobile' => trim((string) ($member['mobile'] ?? '')),
        'email' => trim((string) ($member['email'] ?? '')),
        'documents' => crmQuotationDocsFromContactRow($member, ['photo', 'id_proof_front', 'id_proof_back']),
    ], crmQuotationTravellerDetailsFromRow($member));
}

function crmQuotationPrimaryTraveller(mysqli $conn, int $leadId, string $fallbackName = ''): ?array
{
    $profile = lcGetProfile($conn, $leadId);
    $lead = function_exists('lcGetLead') ? lcGetLead($conn, $leadId) : null;

    $name = '';
    if (is_array($profile)) {
        $name = trim(trim((string) ($profile['first_name'] ?? '')) . ' ' . trim((string) ($profile['last_name'] ?? '')));
    }
    if ($name === '' && is_array($lead)) {
        $name = trim((string) ($lead['customer_name'] ?? ''));
    }
    if ($name === '') {
        $name = trim($fallbackName);
    }
    if ($name === '') {
        return null;
    }
    $age = crmQuotationAgeFromDob(is_array($profile) ? (string) ($profile['date_of_birth'] ?? '') : '');
    $mobile = is_array($profile) ? trim((string) ($profile['mobile'] ?? '')) : '';
    $email = is_array($profile) ? trim((string) ($profile['email'] ?? '')) : '';
    if ($mobile === '' && is_array($lead)) {
        $mobile = trim((string) ($lead['customer_phone'] ?? ''));
    }
    if ($email === '' && is_array($lead)) {
        $email = trim((string) ($lead['customer_email'] ?? ''));
    }
    return array_merge([
        'id' => 'primary_' . $leadId,
        'name' => $name,
        'type' => crmQuotationTravellerTypeFor($age),
        'age' => $age,
        'passport_number' => is_array($profile) ? trim((string) ($profile['passport_number'] ?? '')) : '',
        'passport_expiry' => is_array($profile) ? trim((string) ($profile['passport_expiry'] ?? '')) : '',
        'relation' => 'Self',
        'mobile' => $mobile,
        'email' => $email,
        'documents' => is_array($profile)
            ? crmQuotationDocsFromContactRow($profile, ['photo', 'id_proof_front', 'id_proof_back', 'profile_photo'])
            : [],
    ], crmQuotationTravellerDetailsFromRow(is_array($profile) ? $profile : null));
}

/**
 * Prefill travellers from lead contact profile + family members.
 *
 * @return list<array<string, mixed>>
 */
function crmQuotationBuildTravellersFromLead(mysqli $conn, int $leadId, string $fallbackName = ''): array
{
    if ($leadId <= 0 || !crmQuotationLoadContactsLib($conn)) {
        return [];
    }
    $travellers = [];
    $primary = crmQuotationPrimaryTraveller($conn, $leadId, $fallbackName);
    if ($primary) {
        $travellers[] = $primary;
    }
    foreach (lcGetFamily($conn, $leadId) as $member) {
        $t = is_array($member) ? crmQuotationTravellerFromFamilyRow($member) : null;
        if ($t) {
            $travellers[] = $t;
        }
    }
    return crmQuotationNormalizeConfirmTravellers($travellers);
}

/**
 * Saved family members / friends of the lead's primary contact (for reuse in Add Guest).
 *
 * @return list<array<string, mixed>>
 */
function crmQuotationSavedGuestsForLead(mysqli $conn, int $leadId): array
{
    if ($leadId <= 0 || !crmQuotationLoadContactsLib($conn)) {
        return [];
    }
    $out = [];
    foreach (lcGetFamily($conn, $leadId) as $member) {
        $t = is_array($member) ? crmQuotationTravellerFromFamilyRow($member) : null;
        if ($t) {
            $out[] = $t;
        }
    }
    return crmQuotationNormalizeConfirmTravellers($out);
}

/**
 * Overlay the latest contact data onto stored travellers so edits made on
 * lead_contacts.php show up in Confirm Tour. Tour-only fields (documents, type, age) are kept.
 *
 * @return list<array<string, mixed>>
 */
function crmQuotationRefreshTravellersFromContacts(mysqli $conn, int $leadId, array $travellers): array
{
    if ($leadId <= 0 || empty($travellers) || !crmQuotationLoadContactsLib($conn)) {
        return $travellers;
    }
    $familyById = [];
    foreach (lcGetFamily($conn, $leadId) as $member) {
        $familyById[(int) ($member['id'] ?? 0)] = $member;
    }
    foreach ($travellers as $i => $t) {
        $fresh = null;
        if ($i === 0) {
            $fresh = crmQuotationPrimaryTraveller($conn, $leadId, (string) ($t['name'] ?? ''));
        } elseif (preg_match('/^family_(\d+)$/', (string) ($t['id'] ?? ''), $m) && isset($familyById[(int) $m[1]])) {
            $fresh = crmQuotationTravellerFromFamilyRow($familyById[(int) $m[1]]);
        }
        if (!$fresh) {
            continue;
        }
        $travellers[$i]['id'] = $fresh['id'];
        $overlay = array_merge(
            ['name', 'relation', 'mobile', 'email', 'passport_number', 'passport_expiry'],
            array_keys(crmQuotationTravellerDetailColumns())
        );
        foreach ($overlay as $key) {
            if ((string) $fresh[$key] !== '') {
                $travellers[$i][$key] = $fresh[$key];
            }
        }
    }
    return crmQuotationNormalizeConfirmTravellers($travellers);
}

/**
 * Persist PAX list into lead contacts:
 *  - traveller #1 → primary contact profile + crm_leads (name / mobile / email / passport)
 *  - others       → crm_contact_family rows of that lead (matched by id, then by name; created if new)
 * Returns travellers with contact-linked ids (primary_{lead}, family_{id}).
 *
 * @return array{travellers: list<array<string, mixed>>, primary: array{name: string, mobile: string, email: string}|null}
 */
function crmQuotationSyncTravellersWithContacts(mysqli $conn, int $leadId, array $travellers, string $mobile, string $email): array
{
    $travellers = crmQuotationNormalizeConfirmTravellers($travellers);
    if ($leadId <= 0 || empty($travellers) || !crmQuotationLoadContactsLib($conn)) {
        return ['travellers' => $travellers, 'primary' => null];
    }

    $first = $travellers[0];
    $primaryName = crmQuotationStripNameTitle((string) $first['name']);
    $primaryMobile = $first['mobile'] !== '' ? $first['mobile'] : trim($mobile);
    $primaryEmail = $first['email'] !== '' ? $first['email'] : trim($email);
    lcSyncLeadGuestDetails($conn, $leadId, $primaryName, $primaryMobile, $primaryEmail);

    $passport = (string) $first['passport_number'];
    $passportExpiry = lcNullableDate($first['passport_expiry']);
    if ($passport !== '' || $passportExpiry !== null) {
        $upd = $conn->prepare(
            'UPDATE `crm_contact_profiles`
             SET `passport_number` = IF(? = \'\', `passport_number`, ?),
                 `passport_expiry` = COALESCE(?, `passport_expiry`)
             WHERE `lead_id` = ? LIMIT 1'
        );
        if ($upd) {
            $upd->bind_param('sssi', $passport, $passport, $passportExpiry, $leadId);
            $upd->execute();
            $upd->close();
        }
    }
    crmQuotationUpdateContactDetails($conn, 'crm_contact_profiles', '`lead_id` = ?', 'i', [$leadId], $first);
    $travellers[0]['id'] = 'primary_' . $leadId;
    $travellers[0]['name'] = $primaryName;
    $travellers[0]['relation'] = 'Self';
    $travellers[0]['mobile'] = $primaryMobile;
    $travellers[0]['email'] = $primaryEmail;

    $familyById = [];
    $familyByName = [];
    $familyByDoc = [];
    foreach (lcGetFamily($conn, $leadId) as $member) {
        $mid = (int) ($member['id'] ?? 0);
        $familyById[$mid] = $member;
        $key = crmQuotationNameKey(trim(($member['first_name'] ?? '') . ' ' . ($member['last_name'] ?? '')));
        if ($key !== '' && !isset($familyByName[$key])) {
            $familyByName[$key] = $mid;
        }
        foreach (['passport_number', 'id_proof_number'] as $docCol) {
            $docKey = crmQuotationDocKey((string) ($member[$docCol] ?? ''));
            if (strlen($docKey) >= 5 && !isset($familyByDoc[$docKey])) {
                $familyByDoc[$docKey] = $mid;
            }
        }
    }

    $usedIds = [];
    $count = count($travellers);
    for ($i = 1; $i < $count; $i++) {
        $t = $travellers[$i];
        $name = crmQuotationStripNameTitle((string) $t['name']);
        $key = crmQuotationNameKey($name);

        $memberId = 0;
        if (preg_match('/^family_(\d+)$/', (string) $t['id'], $m) && isset($familyById[(int) $m[1]])) {
            $memberId = (int) $m[1];
        } else {
            foreach ([(string) $t['passport_number'], (string) $t['id_number']] as $docVal) {
                $docKey = crmQuotationDocKey($docVal);
                if (strlen($docKey) >= 5 && isset($familyByDoc[$docKey]) && !isset($usedIds[$familyByDoc[$docKey]])) {
                    $memberId = $familyByDoc[$docKey];
                    break;
                }
            }
            if ($memberId === 0 && $key !== '' && isset($familyByName[$key])) {
                $memberId = $familyByName[$key];
            }
        }
        if ($memberId > 0 && isset($usedIds[$memberId])) {
            $memberId = 0;
        }

        $existing = $memberId > 0 ? $familyById[$memberId] : null;
        $relation = $t['relation'] !== '' && strcasecmp($t['relation'], 'Self') !== 0
            ? $t['relation']
            : (($existing && trim((string) $existing['relation']) !== '') ? (string) $existing['relation'] : 'Relative');
        $tMobile = (string) $t['mobile'];
        $tEmail = (string) $t['email'];
        $tPassport = (string) $t['passport_number'];
        $tExpiry = lcNullableDate($t['passport_expiry']);

        if ($existing) {
            $stmt = $conn->prepare(
                'UPDATE `crm_contact_family`
                 SET `relation` = ?, `first_name` = ?, `last_name` = \'\',
                     `mobile` = IF(? = \'\', `mobile`, ?),
                     `email` = IF(? = \'\', `email`, ?),
                     `passport_number` = IF(? = \'\', `passport_number`, ?),
                     `passport_expiry` = COALESCE(?, `passport_expiry`)
                 WHERE `id` = ? AND `lead_id` = ? AND `contact_id` = 0 LIMIT 1'
            );
            if ($stmt) {
                $stmt->bind_param(
                    'sssssssssii',
                    $relation, $name, $tMobile, $tMobile, $tEmail, $tEmail, $tPassport, $tPassport, $tExpiry,
                    $memberId, $leadId
                );
                $stmt->execute();
                $stmt->close();
            }
        } else {
            $stmt = $conn->prepare(
                'INSERT INTO `crm_contact_family`
                    (`lead_id`, `contact_id`, `relation`, `first_name`, `last_name`, `mobile`, `email`, `passport_number`, `passport_expiry`)
                 VALUES (?, 0, ?, ?, \'\', ?, ?, ?, ?)'
            );
            if ($stmt) {
                $stmt->bind_param('issssss', $leadId, $relation, $name, $tMobile, $tEmail, $tPassport, $tExpiry);
                if ($stmt->execute()) {
                    $memberId = (int) $stmt->insert_id;
                    if ($key !== '') {
                        $familyByName[$key] = $memberId;
                    }
                    foreach ([$tPassport, (string) $t['id_number']] as $docVal) {
                        $docKey = crmQuotationDocKey($docVal);
                        if (strlen($docKey) >= 5) {
                            $familyByDoc[$docKey] = $memberId;
                        }
                    }
                }
                $stmt->close();
            }
        }

        if ($memberId > 0) {
            $usedIds[$memberId] = true;
            $travellers[$i]['id'] = 'family_' . $memberId;
            crmQuotationUpdateContactDetails(
                $conn, 'crm_contact_family', '`id` = ? AND `lead_id` = ?', 'ii', [$memberId, $leadId], $t
            );
        }
        $travellers[$i]['name'] = $name;
        $travellers[$i]['relation'] = $relation;
    }

    return [
        'travellers' => $travellers,
        'primary' => ['name' => $primaryName, 'mobile' => $primaryMobile, 'email' => $primaryEmail],
    ];
}

/**
 * Active hotel list from hotels_json (supports multi-option + flat list).
 *
 * @param mixed $raw
 * @return list<array<string, mixed>>
 */
function crmQuotationActiveHotelsFromJson($raw): array
{
    $decoded = is_array($raw) ? $raw : json_decode((string) $raw, true);
    if (!is_array($decoded)) {
        return [];
    }

    if (isset($decoded['categories']) && is_array($decoded['categories'])) {
        $activeId = (string) ($decoded['active_category_id'] ?? '');
        $active = null;
        foreach ($decoded['categories'] as $cat) {
            if (!is_array($cat)) {
                continue;
            }
            if ($activeId !== '' && (string) ($cat['id'] ?? '') === $activeId) {
                $active = $cat;
                break;
            }
        }
        if ($active === null) {
            foreach ($decoded['categories'] as $cat) {
                if (is_array($cat)) {
                    $active = $cat;
                    break;
                }
            }
        }
        $hotels = is_array($active['hotels'] ?? null) ? $active['hotels'] : [];
        return array_values(array_filter($hotels, 'is_array'));
    }

    if (array_keys($decoded) === range(0, count($decoded) - 1)) {
        return array_values(array_filter($decoded, 'is_array'));
    }

    return [];
}

function crmQuotationConfirmMoney($v): float
{
    if (is_string($v)) {
        $v = str_replace(',', '', $v);
    }
    $n = (float) $v;
    return is_finite($n) ? $n : 0.0;
}

function crmQuotationConfirmMoneySame($a, $b): bool
{
    return abs(round(crmQuotationConfirmMoney($a), 2) - round(crmQuotationConfirmMoney($b), 2)) < 0.01;
}

function crmQuotationConfirmSupplierName($row): string
{
    if (!is_array($row)) {
        return '';
    }
    foreach (['supplier', 'supplier_name', 'airline_supplier'] as $k) {
        $name = trim((string) ($row[$k] ?? ''));
        if ($name !== '' && strcasecmp($name, 'Select') !== 0 && stripos($name, 'Create new') !== 0) {
            return $name;
        }
    }
    return '';
}

function crmQuotationConfirmNormSupplier(string $name): string
{
    $name = strtolower(trim($name));
    if ($name === '' || $name === 'select' || strpos($name, 'create new') === 0) {
        return '';
    }
    return $name;
}

function crmQuotationConfirmSourceId(string $prefix, string $identity, int $dup): string
{
    return $prefix . substr(sha1($identity . '#' . $dup), 0, 16);
}

function crmQuotationHotelServiceLabel(array $hotel): string
{
    $name = trim((string) ($hotel['name'] ?? ($hotel['hotel_name'] ?? '')));
    if ($name === '') {
        $name = trim((string) ($hotel['city'] ?? ''));
    }
    return $name !== '' ? $name : 'Hotel';
}

function crmQuotationFlightAirportCode(string $place): string
{
    $s = trim($place);
    if ($s === '') {
        return '';
    }
    if (preg_match('/\(([A-Za-z0-9]{3})\)\s*$/', $s, $m)) {
        return strtoupper($m[1]);
    }
    if (preg_match('/^([A-Za-z]{3})$/', $s, $m)) {
        return strtoupper($m[1]);
    }
    if (preg_match('/\b([A-Za-z]{3})\b\s*$/', $s, $m)) {
        return strtoupper($m[1]);
    }
    return '';
}

function crmQuotationFlightPlaceToken(string $place): string
{
    $code = crmQuotationFlightAirportCode($place);
    if ($code !== '') {
        return $code;
    }
    $s = trim(preg_replace('/\s*\([^)]*\)\s*$/', '', $place));
    return $s;
}

function crmQuotationFlightServiceDateShort($raw): string
{
    $raw = trim((string) $raw);
    if ($raw === '' || strpos($raw, '0000-00-00') === 0) {
        return '';
    }
    $candidates = [$raw];
    if (preg_match('/^\d{4}-\d{2}-\d{2}/', $raw)) {
        $candidates[] = substr($raw, 0, 10);
    }
    foreach ($candidates as $value) {
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'd.m.Y'] as $fmt) {
            $d = DateTime::createFromFormat('!' . $fmt, $value);
            if ($d instanceof DateTime && $d->format($fmt) === $value) {
                return $d->format('j M');
            }
        }
    }
    $ts = strtotime($raw);
    if ($ts === false) {
        return '';
    }
    return date('j M', $ts);
}

function crmQuotationFlightServiceLabel(array $flight): string
{
    $from = trim((string) ($flight['from'] ?? ''));
    $to = trim((string) ($flight['to'] ?? ''));
    $fromToken = crmQuotationFlightPlaceToken($from);
    $toToken = crmQuotationFlightPlaceToken($to);
    $route = '';
    if ($fromToken !== '' || $toToken !== '') {
        $route = ($fromToken !== '' ? $fromToken : '?') . '-' . ($toToken !== '' ? $toToken : '?');
    }
    $dateLabel = crmQuotationFlightServiceDateShort($flight['dep_date'] ?? ($flight['date'] ?? ''));
    if ($dateLabel !== '' && $route !== '') {
        return $dateLabel . ' | ' . $route;
    }
    if ($dateLabel !== '') {
        return $dateLabel;
    }
    if ($route !== '') {
        return $route;
    }

    $name = trim((string) ($flight['name'] ?? ''));
    $no = trim((string) ($flight['fl_tr_no'] ?? ($flight['pnr'] ?? '')));
    $head = trim($name . ($no !== '' ? ' ' . $no : ''));
    return $head !== '' ? $head : 'Flight';
}

function crmQuotationConfirmItemUid(string $key, string $sourceId): string
{
    $uid = preg_replace('/[^A-Za-z0-9_\-]/', '', $key) . '_' . preg_replace('/[^A-Za-z0-9_\-]/', '', $sourceId);
    return substr($uid, 0, 60);
}

/**
 * Build Confirm-Tour service rows from quotation flights / hotels / land / cost sheet.
 * Each hotel and each flight is its own row. Other services stay one row per supplier.
 *
 * @param array<string, mixed> $quotation DB row or partial row with JSON columns
 * @return list<array<string, mixed>>
 */
function crmQuotationBuildConfirmServicesFromQuote(array $quotation): array
{
    $map = crmQuotationConfirmServiceMap();
    /** @var array<string, array{key:string,supplier:string,total:float}> $buckets */
    $buckets = [];

    $add = static function (string $key, string $supplier, float $total) use (&$buckets, $map): void {
        if (!isset($map[$key])) {
            return;
        }
        $supplier = trim($supplier);
        $total = round(max(0, $total), 2);
        if ($supplier === '' && $total <= 0) {
            return;
        }
        $bucketKey = $key . "\0" . strtolower($supplier !== '' ? $supplier : '__none__');
        if (!isset($buckets[$bucketKey])) {
            $buckets[$bucketKey] = [
                'key' => $key,
                'supplier' => $supplier,
                'total' => 0.0,
            ];
        }
        $buckets[$bucketKey]['total'] += $total;
        if ($supplier !== '' && $buckets[$bucketKey]['supplier'] === '') {
            $buckets[$bucketKey]['supplier'] = $supplier;
        }
    };

    $num = static function ($v): float {
        return crmQuotationConfirmMoney($v);
    };

    $supplierName = static function ($row): string {
        return crmQuotationConfirmSupplierName($row);
    };

    $isTrain = static function ($row) use ($supplierName): bool {
        if (!is_array($row)) {
            return false;
        }
        $type = strtolower(trim((string) ($row['_legacy_type'] ?? $row['mode'] ?? $row['type'] ?? '')));
        if ($type === 'train' || $type === 'rail') {
            return true;
        }
        $blob = strtolower(
            trim((string) ($row['name'] ?? '')) . ' ' .
            trim((string) ($row['fl_tr_no'] ?? '')) . ' ' .
            $supplierName($row)
        );
        return (bool) preg_match('/\b(train|rail|irctc)\b/', $blob);
    };

    $lineItems = [];
    $hotels = crmQuotationActiveHotelsFromJson($quotation['hotels_json'] ?? '[]');
    $hotelSeen = [];
    foreach ($hotels as $h) {
        if (!is_array($h)) {
            continue;
        }
        $amt = $num($h['rate'] ?? ($h['amount'] ?? 0));
        $supplier = $supplierName($h);
        $label = crmQuotationHotelServiceLabel($h);
        if ($label === 'Hotel' && $supplier === '' && $amt <= 0) {
            continue;
        }
        $identity = strtolower($label) . '|' . strtolower(trim((string) ($h['city'] ?? '')))
            . '|' . trim((string) ($h['checkin'] ?? ($h['check_in'] ?? '')))
            . '|' . trim((string) ($h['checkout'] ?? ($h['check_out'] ?? '')))
            . '|' . strtolower(trim((string) ($h['room_type'] ?? '')));
        $dup = $hotelSeen[$identity] ?? 0;
        $hotelSeen[$identity] = $dup + 1;
        $lineItems[] = [
            'key' => 'hotels',
            'label' => $label,
            'supplier' => $supplier,
            'total' => round(max(0, $amt), 2),
            'source_id' => crmQuotationConfirmSourceId('h', $identity, $dup),
        ];
    }

    $flights = json_decode((string) ($quotation['flights_json'] ?? '[]'), true);
    $flightSeen = [];
    if (is_array($flights)) {
        foreach ($flights as $f) {
            if (!is_array($f)) {
                continue;
            }
            $amt = $num($f['fare'] ?? ($f['amount'] ?? 0));
            $supplier = $supplierName($f);
            $label = crmQuotationFlightServiceLabel($f);
            $key = $isTrain($f) ? 'train' : 'flight';
            if ($label === 'Flight' && $supplier === '' && $amt <= 0) {
                continue;
            }
            $identity = $key . '|' . strtolower(trim((string) ($f['name'] ?? '')))
                . '|' . strtolower(trim((string) ($f['fl_tr_no'] ?? ($f['pnr'] ?? ''))))
                . '|' . strtolower(trim((string) ($f['from'] ?? '')))
                . '|' . strtolower(trim((string) ($f['to'] ?? '')))
                . '|' . trim((string) ($f['dep_date'] ?? ($f['date'] ?? '')));
            $dup = $flightSeen[$identity] ?? 0;
            $flightSeen[$identity] = $dup + 1;
            $lineItems[] = [
                'key' => $key,
                'label' => $label,
                'supplier' => $supplier,
                'total' => round(max(0, $amt), 2),
                'source_id' => crmQuotationConfirmSourceId($key === 'train' ? 't' : 'f', $identity, $dup),
            ];
        }
    }

    $costSheet = json_decode((string) ($quotation['cost_sheet_json'] ?? '{}'), true);
    if (!is_array($costSheet)) {
        $costSheet = [];
    }

    $itinMeta = is_array($costSheet['itinerary_meta'] ?? null) ? $costSheet['itinerary_meta'] : [];
    $landSuppliers = [];
    if (!empty($itinMeta['suppliers']) && is_array($itinMeta['suppliers'])) {
        $landSuppliers = $itinMeta['suppliers'];
    } elseif (!empty($itinMeta['supplier']) || isset($itinMeta['rate'])) {
        $landSuppliers = [$itinMeta];
    }
    foreach ($landSuppliers as $ls) {
        if (!is_array($ls)) {
            continue;
        }
        $amt = $num($ls['rate'] ?? ($ls['amount'] ?? 0));
        $name = $supplierName($ls);
        if ($amt <= 0 && $name === '') {
            continue;
        }
        $add('land_package', $name, $amt);
    }

    // Cost-sheet fixed amounts (active option) for services that may lack a dedicated supplier row.
    $fixed = [];
    if (!empty($costSheet['options']) && is_array($costSheet['options'])) {
        $activeId = (string) ($costSheet['active_option_id'] ?? '');
        $activeOpt = null;
        foreach ($costSheet['options'] as $opt) {
            if (!is_array($opt)) {
                continue;
            }
            if ($activeId !== '' && (string) ($opt['category_id'] ?? '') === $activeId) {
                $activeOpt = $opt;
                break;
            }
        }
        if ($activeOpt === null) {
            foreach ($costSheet['options'] as $opt) {
                if (is_array($opt)) {
                    $activeOpt = $opt;
                    break;
                }
            }
        }
        if (is_array($activeOpt['fixed'] ?? null)) {
            $fixed = $activeOpt['fixed'];
        }
    }
    if (!$fixed && is_array($costSheet['fixed'] ?? null)) {
        $fixed = $costSheet['fixed'];
    }

    $fixedMap = [
        'visa' => 'visa',
        'travel_insurance' => 'travel_insurance',
        'transport' => 'transfers',
    ];
    foreach ($fixedMap as $sheetKey => $serviceKey) {
        $amt = $num($fixed[$sheetKey] ?? 0);
        if ($amt <= 0) {
            continue;
        }
        // Skip if we already have any row for this service (prefer supplier-linked source data).
        $already = false;
        foreach ($buckets as $b) {
            if ($b['key'] === $serviceKey) {
                $already = true;
                break;
            }
        }
        if (!$already) {
            $add($serviceKey, '', $amt);
        }
    }

    $linesByKey = [];
    foreach ($lineItems as $item) {
        $linesByKey[$item['key']][] = $item;
    }
    $bucketsByKey = [];
    foreach ($buckets as $b) {
        $bucketsByKey[$b['key']][] = $b;
    }

    $out = [];
    foreach ($map as $key => $defaultLabel) {
        if (!empty($linesByKey[$key])) {
            foreach ($linesByKey[$key] as $item) {
                $total = round((float) $item['total'], 2);
                $out[] = [
                    'key' => $key,
                    'label' => (string) $item['label'],
                    'supplier' => (string) $item['supplier'],
                    'total' => $total,
                    'paid' => 0.0,
                    'balance' => $total,
                    'source_id' => (string) $item['source_id'],
                ];
            }
            continue;
        }
        foreach ($bucketsByKey[$key] ?? [] as $b) {
            $total = round((float) $b['total'], 2);
            $out[] = [
                'key' => $b['key'],
                'label' => $defaultLabel,
                'supplier' => $b['supplier'],
                'total' => $total,
                'paid' => 0.0,
                'balance' => $total,
            ];
        }
    }

    return $out;
}

/**
 * Keep saved payment rows attached to the hotel or flight they belong to, and add any
 * quotation hotels or flights that are not in the saved Confirm Tour yet.
 *
 * @param list<array<string, mixed>> $quoteRows
 * @param list<array<string, mixed>> $storedRows
 * @return list<array<string, mixed>>
 */
function crmQuotationMergeConfirmServices(array $quoteRows, array $storedRows): array
{
    $map = crmQuotationConfirmServiceMap();
    $lineKeys = ['hotels' => true, 'flight' => true, 'train' => true];
    $storedRows = array_values(array_filter($storedRows, 'is_array'));
    $used = [];

    $take = static function (int $index) use (&$used): void {
        $used[$index] = true;
    };

    $finish = static function (array $row, array $stored) use ($map): array {
        // Prefer Confirm Tour saved Total Cost so edits persist across reopen/reload.
        // Quote total is only the autofill when there is no saved service match yet.
        $quoteTotal = round(crmQuotationConfirmMoney($row['total'] ?? 0), 2);
        if ($stored !== [] && array_key_exists('total', $stored)) {
            $total = round(crmQuotationConfirmMoney($stored['total']), 2);
        } else {
            $total = $quoteTotal;
        }
        $paid = round(max(0, crmQuotationConfirmMoney($stored['paid'] ?? 0)), 2);
        $supplier = trim((string) ($stored['supplier'] ?? ''));
        if ($supplier === '') {
            $supplier = trim((string) ($row['supplier'] ?? ''));
        }
        $uid = trim((string) ($stored['uid'] ?? ''));
        if ($uid === '') {
            $uid = crmQuotationConfirmItemUid((string) $row['key'], (string) ($row['source_id'] ?? ''));
        }
        $label = trim((string) ($row['label'] ?? ''));
        if ($label === '') {
            $label = $map[$row['key']] ?? (string) $row['key'];
        }
        $out = [
            'uid' => $uid,
            'key' => (string) $row['key'],
            'label' => $label,
            'supplier' => $supplier,
            'total' => $total,
            'paid' => $paid,
            'balance' => max(0, round($total - $paid, 2)),
            'source_id' => (string) ($row['source_id'] ?? ''),
        ];
        $supplierId = (int) ($stored['supplier_id'] ?? 0);
        if ($supplierId < 1) {
            $supplierId = (int) ($row['supplier_id'] ?? 0);
        }
        if ($supplierId > 0) {
            $out['supplier_id'] = $supplierId;
        }
        return $out;
    };

    $merged = [];
    $pending = [];
    foreach ($quoteRows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $key = (string) ($row['key'] ?? '');
        if (!isset($lineKeys[$key])) {
            $pending[] = $row;
            continue;
        }
        $sourceId = (string) ($row['source_id'] ?? '');
        $matched = null;
        if ($sourceId !== '') {
            foreach ($storedRows as $i => $stored) {
                if (isset($used[$i])) {
                    continue;
                }
                if ((string) ($stored['key'] ?? '') === $key && (string) ($stored['source_id'] ?? '') === $sourceId) {
                    $matched = $i;
                    break;
                }
            }
        }
        if ($matched === null) {
            $pending[] = $row;
            continue;
        }
        $take($matched);
        $merged[] = $finish($row, $storedRows[$matched]);
    }

    $claimExact = static function (array $row) use (&$storedRows, &$used, $take): ?int {
        $key = (string) ($row['key'] ?? '');
        $supplier = crmQuotationConfirmNormSupplier((string) ($row['supplier'] ?? ''));
        $uid = trim((string) ($row['uid'] ?? ''));
        // Prefer stable uid match so edited totals still reconnect to the saved row.
        if ($uid !== '') {
            foreach ($storedRows as $i => $stored) {
                if (isset($used[$i])) {
                    continue;
                }
                if (trim((string) ($stored['uid'] ?? '')) === $uid) {
                    $take($i);
                    return $i;
                }
            }
        }
        $found = null;
        foreach ($storedRows as $i => $stored) {
            if (isset($used[$i]) || (string) ($stored['source_id'] ?? '') !== '') {
                continue;
            }
            if ((string) ($stored['key'] ?? '') !== $key) {
                continue;
            }
            $storedSupplier = crmQuotationConfirmNormSupplier((string) ($stored['supplier'] ?? ''));
            if ($supplier !== '' && $storedSupplier !== '' && $supplier !== $storedSupplier) {
                continue;
            }
            // Same supplier: keep match even when Confirm Tour total was edited.
            if ($supplier !== '' && $storedSupplier !== '' && $supplier === $storedSupplier) {
                $take($i);
                return $i;
            }
            // No supplier on either side: only match when totals still agree (ambiguous otherwise).
            if (!crmQuotationConfirmMoneySame($stored['total'] ?? 0, $row['total'] ?? 0)) {
                continue;
            }
            if ($found === null && ($supplier === '' || $storedSupplier === '')) {
                $found = $i;
            }
        }
        if ($found !== null) {
            $take($found);
        }
        return $found;
    };

    $stillPending = [];
    foreach ($pending as $row) {
        $key = (string) ($row['key'] ?? '');
        if (!isset($lineKeys[$key])) {
            $stillPending[] = $row;
            continue;
        }
        $exact = $claimExact($row);
        if ($exact === null) {
            $stillPending[] = $row;
            continue;
        }
        $merged[] = $finish($row, $storedRows[$exact]);
    }

    $byKey = [];
    foreach ($stillPending as $idx => $row) {
        $byKey[(string) ($row['key'] ?? '')][] = $idx;
    }
    $consumedPending = [];
    foreach ($byKey as $key => $indexes) {
        if (!isset($lineKeys[$key]) || count($indexes) < 2) {
            continue;
        }
        $legacy = null;
        foreach ($storedRows as $i => $stored) {
            if (isset($used[$i]) || (string) ($stored['source_id'] ?? '') !== '') {
                continue;
            }
            if ((string) ($stored['key'] ?? '') === $key) {
                $legacy = $i;
                break;
            }
        }
        if ($legacy === null) {
            continue;
        }
        $sum = 0.0;
        foreach ($indexes as $idx) {
            $sum += crmQuotationConfirmMoney($stillPending[$idx]['total'] ?? 0);
        }
        if (!crmQuotationConfirmMoneySame($storedRows[$legacy]['total'] ?? 0, $sum)) {
            continue;
        }
        $take($legacy);
        $remainingPaid = round(crmQuotationConfirmMoney($storedRows[$legacy]['paid'] ?? 0), 2);
        $lastPayIndex = $indexes[count($indexes) - 1];
        foreach ($indexes as $idx) {
            if (crmQuotationConfirmMoney($stillPending[$idx]['total'] ?? 0) > 0) {
                $lastPayIndex = $idx;
            }
        }
        $first = true;
        foreach ($indexes as $idx) {
            $row = $stillPending[$idx];
            $total = round(crmQuotationConfirmMoney($row['total'] ?? 0), 2);
            $paid = ($idx === $lastPayIndex) ? $remainingPaid : min($remainingPaid, max(0, $total));
            $paid = round(max(0, $paid), 2);
            $remainingPaid = round($remainingPaid - $paid, 2);
            $stored = $first ? $storedRows[$legacy] : [];
            $first = false;
            $built = $finish($row, $stored);
            $built['paid'] = $paid;
            $built['balance'] = max(0, round($total - $paid, 2));
            $merged[] = $built;
            $consumedPending[$idx] = true;
        }
    }

    foreach ($stillPending as $idx => $row) {
        if (isset($consumedPending[$idx])) {
            continue;
        }
        $key = (string) ($row['key'] ?? '');
        if (!isset($lineKeys[$key])) {
            $hasStored = false;
            foreach ($storedRows as $stored) {
                if ((string) ($stored['key'] ?? '') === $key) {
                    $hasStored = true;
                    break;
                }
            }
            if (!$hasStored) {
                $merged[] = $finish($row, []);
            }
            continue;
        }
        $sole = null;
        if (isset($lineKeys[$key])) {
            $unusedQuote = 0;
            foreach ($stillPending as $otherIdx => $other) {
                if (!isset($consumedPending[$otherIdx]) && (string) ($other['key'] ?? '') === $key) {
                    $unusedQuote++;
                }
            }
            $unusedStored = [];
            foreach ($storedRows as $i => $stored) {
                if (!isset($used[$i]) && (string) ($stored['source_id'] ?? '') === '' && (string) ($stored['key'] ?? '') === $key) {
                    $unusedStored[] = $i;
                }
            }
            if ($unusedQuote === 1 && count($unusedStored) === 1) {
                $sole = $unusedStored[0];
                $take($sole);
            }
        }
        $merged[] = $finish($row, $sole === null ? [] : $storedRows[$sole]);
    }

    $presentKeys = [];
    foreach ($merged as $row) {
        $presentKeys[(string) $row['key']] = true;
    }
    foreach ($storedRows as $i => $stored) {
        if (isset($used[$i])) {
            continue;
        }
        $key = (string) ($stored['key'] ?? '');
        if (!isset($map[$key])) {
            continue;
        }
        $paid = crmQuotationConfirmMoney($stored['paid'] ?? 0);
        $label = trim((string) ($stored['label'] ?? ''));
        $generic = $label === '' || strcasecmp($label, (string) $map[$key]) === 0;
        if (isset($lineKeys[$key], $presentKeys[$key]) && $paid <= 0 && $generic && (string) ($stored['source_id'] ?? '') === '') {
            continue;
        }
        $total = round(crmQuotationConfirmMoney($stored['total'] ?? 0), 2);
        $paid = round(max(0, $paid), 2);
        $kept = [
            'uid' => (string) ($stored['uid'] ?? crmQuotationServiceUid($stored, count($merged))),
            'key' => $key,
            'label' => $label !== '' ? $label : $map[$key],
            'supplier' => trim((string) ($stored['supplier'] ?? '')),
            'total' => $total,
            'paid' => $paid,
            'balance' => max(0, round($total - $paid, 2)),
        ];
        if ((string) ($stored['source_id'] ?? '') !== '') {
            $kept['source_id'] = (string) $stored['source_id'];
        }
        $keptSupplierId = (int) ($stored['supplier_id'] ?? 0);
        if ($keptSupplierId > 0) {
            $kept['supplier_id'] = $keptSupplierId;
        }
        $merged[] = $kept;
        $presentKeys[$key] = true;
    }

    $ordered = [];
    foreach ($map as $key => $_label) {
        foreach ($merged as $row) {
            if ((string) $row['key'] === $key) {
                $ordered[] = $row;
            }
        }
    }
    return $ordered;
}

function crmQuotationRenderStatusBadges($tourConfirmJson)
{
    $payload = json_decode((string) $tourConfirmJson, true);
    if (!is_array($payload) || empty($payload['services'])) {
        return '<span class="text-muted">—</span>';
    }

    $html = '<div class="q-status-wrap">';
    foreach ($payload['services'] as $svc) {
        if (!is_array($svc)) {
            continue;
        }
        $label = htmlspecialchars((string) ($svc['label'] ?? $svc['key'] ?? 'Service'));
        $level = crmQuotationPaymentLevel($svc['total'] ?? 0, $svc['paid'] ?? 0);
        if ($level === null) {
            $html .= '<span class="q-status-badge status-added">' . $label . '</span>';
            continue;
        }
        $class = [
            'full' => 'status-full',
            'half' => 'status-half',
            'minimum' => 'status-minimum',
        ][$level];
        $html .= '<span class="q-status-badge ' . $class . '">' . $label . '</span>';
    }
    $html .= '</div>';

    return $html;
}

/**
 * Compact booking-status icons for leads table (payment traffic-light).
 *
 * @return string HTML
 */
function crmQuotationBookingStatusIconsHtml($tourConfirmJson): string
{
    $payload = json_decode((string) $tourConfirmJson, true);
    if (!is_array($payload) || empty($payload['services']) || !is_array($payload['services'])) {
        return '<span class="ld-book-status-empty" title="No booking services yet">—</span>';
    }

    $map = crmQuotationConfirmServiceMap();
    $icons = [
        'visa' => 'fas fa-passport',
        'hotels' => 'fas fa-hotel',
        'land_package' => 'fas fa-map-marked-alt',
        'forex' => 'fas fa-exchange-alt',
        'train' => 'fas fa-train',
        'flight' => 'fas fa-plane',
        'travel_insurance' => 'fas fa-shield-alt',
        'transfers' => 'fas fa-shuttle-van',
        'tours' => 'fas fa-binoculars',
        'cruise' => 'fas fa-ship',
    ];

    /** @var array<string, array{key:string,label:string,total:float,paid:float}> $byKey */
    $byKey = [];
    foreach ($payload['services'] as $svc) {
        if (!is_array($svc)) {
            continue;
        }
        $key = trim((string) ($svc['key'] ?? ''));
        if ($key === '' || !isset($map[$key])) {
            continue;
        }
        $total = (float) ($svc['total'] ?? 0);
        $paid = (float) ($svc['paid'] ?? 0);
        if (!isset($byKey[$key])) {
            $byKey[$key] = [
                'key' => $key,
                'label' => $map[$key],
                'total' => 0.0,
                'paid' => 0.0,
            ];
        }
        $byKey[$key]['total'] += $total;
        $byKey[$key]['paid'] += $paid;
    }

    if (!$byKey) {
        return '<span class="ld-book-status-empty" title="No booking services yet">—</span>';
    }

    // Keep stable service order from the confirm map.
    $ordered = [];
    foreach ($map as $key => $_label) {
        if (isset($byKey[$key])) {
            $ordered[] = $byKey[$key];
        }
    }

    $html = '<div class="ld-book-status" role="list" aria-label="Booking payment status">';
    foreach ($ordered as $row) {
        $level = crmQuotationPaymentLevel($row['total'], $row['paid']);
        if ($level === 'full') {
            $state = 'paid';
            $stateLabel = 'Fully Paid';
        } elseif ($level === null) {
            $state = 'unpaid';
            $stateLabel = 'Unpaid';
        } else {
            $state = 'partial';
            $stateLabel = 'Partially Paid';
        }
        $icon = $icons[$row['key']] ?? 'fas fa-circle';
        $title = $row['label'] . ' — ' . $stateLabel;
        $html .= '<span class="ld-book-status-icon is-' . $state . ' js-booking-status-open" role="button" tabindex="0"'
            . ' data-key="' . htmlspecialchars($row['key'], ENT_QUOTES, 'UTF-8') . '"'
            . ' title="' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '"'
            . ' aria-label="' . htmlspecialchars($title . ' — Open Confirm Tour', ENT_QUOTES, 'UTF-8') . '">'
            . '<i class="' . htmlspecialchars($icon, ENT_QUOTES, 'UTF-8') . '" aria-hidden="true"></i>'
            . '</span>';
    }
    $html .= '</div>';

    return $html;
}

function crmQuotationLeadUid(mysqli $conn, int $leadId): string
{
    if ($leadId <= 0) {
        return '';
    }

    $stmt = $conn->prepare('SELECT `lead_uid` FROM `crm_leads` WHERE `id` = ? LIMIT 1');
    if (!$stmt) {
        return '';
    }
    $stmt->bind_param('i', $leadId);
    if (!$stmt->execute()) {
        $stmt->close();
        return '';
    }
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();

    return trim((string) ($row['lead_uid'] ?? ''));
}

function crmQuotationUidAvailable(mysqli $conn, string $uid, int $excludeQuotationId = 0): bool
{
    $uid = trim($uid);
    if ($uid === '') {
        return false;
    }

    $stmt = $conn->prepare(
        'SELECT `id` FROM `crm_quotations` WHERE `quotation_uid` = ? AND `id` != ? LIMIT 1'
    );
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('si', $uid, $excludeQuotationId);
    if (!$stmt->execute()) {
        $stmt->close();
        return false;
    }
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();

    return !$row;
}

function crmQuotationUpdateUid(mysqli $conn, int $quotationId, string $uid): void
{
    $uid = trim($uid);
    if ($quotationId <= 0 || $uid === '') {
        return;
    }

    $stmt = $conn->prepare('UPDATE `crm_quotations` SET `quotation_uid` = ? WHERE `id` = ?');
    if ($stmt) {
        $stmt->bind_param('si', $uid, $quotationId);
        $stmt->execute();
        $stmt->close();
    }

    $verStmt = $conn->prepare('UPDATE `crm_quotation_versions` SET `quotation_uid` = ? WHERE `quotation_id` = ?');
    if ($verStmt) {
        $verStmt->bind_param('si', $uid, $quotationId);
        $verStmt->execute();
        $verStmt->close();
    }
}

function crmQuotationSyncUidFromLead(mysqli $conn, int $quotationId, int $leadId): bool
{
    if ($quotationId <= 0 || $leadId <= 0) {
        return false;
    }

    $leadUid = crmQuotationLeadUid($conn, $leadId);
    if ($leadUid === '' || !crmQuotationUidAvailable($conn, $leadUid, $quotationId)) {
        return false;
    }

    crmQuotationUpdateUid($conn, $quotationId, $leadUid);

    return true;
}

function crmQuotationNextLdSerial(mysqli $conn): int
{
    $next = 1;
    $sql = "SELECT MAX(`max_serial`) AS max_serial FROM (
                SELECT MAX(CAST(SUBSTRING(`lead_uid`, 4) AS UNSIGNED)) AS max_serial
                FROM `crm_leads`
                WHERE `lead_uid` REGEXP '^LD-[0-9]{4}$'
                UNION ALL
                SELECT MAX(CAST(SUBSTRING(`quotation_uid`, 4) AS UNSIGNED)) AS max_serial
                FROM `crm_quotations`
                WHERE `quotation_uid` REGEXP '^LD-[0-9]{4}$'
            ) AS serials";
    $result = $conn->query($sql);
    if ($result) {
        $row = $result->fetch_assoc();
        if ($row && $row['max_serial'] !== null && $row['max_serial'] !== '') {
            $next = max(1, (int) $row['max_serial']) + 1;
        }
        $result->free();
    }

    return $next;
}

function crmGenerateOrphanQuotationUid(mysqli $conn): string
{
    $serial = crmQuotationNextLdSerial($conn);
    $uid = 'LD-' . str_pad((string) $serial, 4, '0', STR_PAD_LEFT);
    while (!crmQuotationUidAvailable($conn, $uid, 0)) {
        $serial++;
        $uid = 'LD-' . str_pad((string) $serial, 4, '0', STR_PAD_LEFT);
    }

    return $uid;
}

/**
 * Use the linked lead UID when available; otherwise assign the next LD-XXXX id.
 */
function crmResolveQuotationUid(mysqli $conn, int $leadId = 0, int $excludeQuotationId = 0): string
{
    if ($leadId > 0) {
        $leadUid = crmQuotationLeadUid($conn, $leadId);
        if ($leadUid !== '' && crmQuotationUidAvailable($conn, $leadUid, $excludeQuotationId)) {
            return $leadUid;
        }
    }

    return crmGenerateOrphanQuotationUid($conn);
}

/**
 * Set quotation_uid to the linked lead's lead_uid wherever possible.
 */
function crmSyncQuotationUidsFromLeads(mysqli $conn): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    crmEnsureQuotationTables($conn);

    $res = $conn->query(
        'SELECT q.`id`, q.`quotation_uid`, q.`lead_id`, l.`lead_uid`
         FROM `crm_quotations` q
         INNER JOIN `crm_leads` l ON l.`id` = q.`lead_id`
         WHERE q.`lead_id` > 0 AND l.`lead_uid` != \'\'
         ORDER BY q.`id` ASC'
    );
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $quotationId = (int) ($row['id'] ?? 0);
            $leadUid = trim((string) ($row['lead_uid'] ?? ''));
            if ($quotationId <= 0 || $leadUid === '') {
                continue;
            }
            if ((string) ($row['quotation_uid'] ?? '') === $leadUid) {
                continue;
            }
            crmQuotationSyncUidFromLead($conn, $quotationId, (int) ($row['lead_id'] ?? 0));
        }
        $res->free();
    }

    $unlinked = $conn->query(
        'SELECT `id`, `mobile_no`, `email`, `lead_id`
         FROM `crm_quotations`
         WHERE (`lead_id` IS NULL OR `lead_id` = 0)
         ORDER BY `id` ASC'
    );
    if ($unlinked) {
        while ($row = $unlinked->fetch_assoc()) {
            $quotationId = (int) ($row['id'] ?? 0);
            if ($quotationId <= 0) {
                continue;
            }
            $resolvedLeadId = crmQuotationResolveLeadId($conn, $row);
            if ($resolvedLeadId <= 0) {
                continue;
            }
            crmQuotationPersistLeadLink($conn, $quotationId, $resolvedLeadId);
            crmQuotationSyncUidFromLead($conn, $quotationId, $resolvedLeadId);
        }
        $unlinked->free();
    }
}

/** @deprecated Use crmResolveQuotationUid() */
function crmGenerateQuotationUid(mysqli $conn, int $leadId = 0)
{
    crmSyncQuotationUidsFromLeads($conn);

    return crmResolveQuotationUid($conn, $leadId);
}

function crmQuotationNormalizePhone($phone): string
{
    return preg_replace('/\D+/', '', (string) $phone);
}

/**
 * Match phones allowing country-code vs local 10-digit differences.
 */
function crmQuotationPhonesMatch($a, $b): bool
{
    $a = crmQuotationNormalizePhone($a);
    $b = crmQuotationNormalizePhone($b);
    if ($a === '' || $b === '') {
        return false;
    }
    if ($a === $b) {
        return true;
    }
    $a10 = strlen($a) > 10 ? substr($a, -10) : $a;
    $b10 = strlen($b) > 10 ? substr($b, -10) : $b;

    return strlen($a10) >= 10 && strlen($b10) >= 10 && $a10 === $b10;
}

function crmQuotationPhoneKey($phone): string
{
    $digits = crmQuotationNormalizePhone($phone);
    if ($digits === '') {
        return '';
    }

    return strlen($digits) > 10 ? substr($digits, -10) : $digits;
}

function crmQuotationNormalizeEmail($email): string
{
    return strtolower(trim((string) $email));
}

/**
 * Find a lead for a quotation when lead_id is not stored yet.
 * Uses the same phone/email matching as the leads list quotation column.
 */
function crmQuotationResolveLeadId(mysqli $conn, array $quotation): int
{
    $leadId = (int) ($quotation['lead_id'] ?? 0);
    if ($leadId > 0) {
        return $leadId;
    }

    $phone = crmQuotationNormalizePhone($quotation['mobile_no'] ?? '');
    $email = crmQuotationNormalizeEmail($quotation['email'] ?? '');
    if ($phone === '' && $email === '') {
        return 0;
    }

    $activeSql = '(`deleted_at` IS NULL)';

    if ($phone !== '') {
        $res = $conn->query(
            'SELECT `id`, `customer_phone`
             FROM `crm_leads`
             WHERE ' . $activeSql . '
             ORDER BY `id` DESC'
        );
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                if (crmQuotationPhonesMatch($row['customer_phone'] ?? '', $phone)) {
                    return (int) ($row['id'] ?? 0);
                }
            }
        }
    }

    if ($email !== '') {
        $stmt = $conn->prepare(
            'SELECT `id`
             FROM `crm_leads`
             WHERE ' . $activeSql . ' AND LOWER(TRIM(`customer_email`)) = ?
             ORDER BY `id` DESC
             LIMIT 1'
        );
        if ($stmt) {
            $stmt->bind_param('s', $email);
            if ($stmt->execute()) {
                $result = $stmt->get_result();
                $row = $result ? $result->fetch_assoc() : null;
                if ($row) {
                    $stmt->close();
                    return (int) ($row['id'] ?? 0);
                }
            }
            $stmt->close();
        }
    }

    return 0;
}

function crmQuotationPersistLeadLink(mysqli $conn, int $quotationId, int $leadId): void
{
    if ($quotationId <= 0 || $leadId <= 0) {
        return;
    }

    crmEnsureQuotationTables($conn);
    $stmt = $conn->prepare(
        'UPDATE `crm_quotations`
         SET `lead_id` = ?
         WHERE `id` = ? AND (`lead_id` IS NULL OR `lead_id` = 0)'
    );
    if (!$stmt) {
        return;
    }
    $stmt->bind_param('ii', $leadId, $quotationId);
    $stmt->execute();
    $stmt->close();

    crmQuotationSyncUidFromLead($conn, $quotationId, $leadId);
}

function crmQuotationArchiveCurrentVersion(mysqli $conn, int $quotationId): bool
{
    if ($quotationId <= 0) {
        return false;
    }

    $stmt = $conn->prepare('SELECT * FROM `crm_quotations` WHERE `id` = ? LIMIT 1');
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('i', $quotationId);
    if (!$stmt->execute()) {
        $stmt->close();
        return false;
    }
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    if (!$row) {
        return false;
    }

    $version = max(1, (int) ($row['version'] ?? 1));
    $leadId = (int) ($row['lead_id'] ?? 0);
    $leadIdParam = $leadId > 0 ? $leadId : null;
    $uid = (string) ($row['quotation_uid'] ?? '');
    $snapshot = json_encode($row, JSON_UNESCAPED_UNICODE);
    if ($snapshot === false) {
        $snapshot = '{}';
    }

    $insert = $conn->prepare(
        'INSERT INTO `crm_quotation_versions`
            (`quotation_id`, `lead_id`, `version`, `quotation_uid`, `snapshot_json`)
         VALUES (?, ?, ?, ?, ?)'
    );
    if (!$insert) {
        return false;
    }
    $insert->bind_param('iiiss', $quotationId, $leadIdParam, $version, $uid, $snapshot);
    $ok = $insert->execute();
    $insert->close();

    return $ok;
}

function crmQuotationLoadArchivedVersion(mysqli $conn, int $quotationId, int $version): ?array
{
    if ($quotationId <= 0 || $version <= 0) {
        return null;
    }

    $stmt = $conn->prepare(
        'SELECT `snapshot_json`
         FROM `crm_quotation_versions`
         WHERE `quotation_id` = ? AND `version` = ?
         LIMIT 1'
    );
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('ii', $quotationId, $version);
    if (!$stmt->execute()) {
        $stmt->close();
        return null;
    }
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    if (!$row || empty($row['snapshot_json'])) {
        return null;
    }

    $snapshot = json_decode((string) $row['snapshot_json'], true);

    return is_array($snapshot) ? $snapshot : null;
}

/**
 * Missing/legacy values stay enabled so existing quotations keep current behaviour.
 *
 * @param array<string, mixed> $row
 */
function crmQuotationSectionEnabledFlag(array $row, string $column): int
{
    if (!array_key_exists($column, $row) || $row[$column] === null || $row[$column] === '') {
        return 1;
    }

    return ((int) $row[$column]) === 0 ? 0 : 1;
}

/**
 * @param array<string, mixed> $quotation
 * @return array<string, mixed>
 */
function crmQuotationRowToPrefill(array $quotation): array
{
    require_once __DIR__ . '/legacy_quotation_normalize.php';

    $quotation = crmLegacyNormalizeQuotationRowForCrm($quotation);

    return [
        'id' => (int) ($quotation['id'] ?? 0),
        'quotation_uid' => (string) ($quotation['quotation_uid'] ?? ''),
        'guest_name' => (string) ($quotation['guest_name'] ?? ''),
        'reference_name' => (string) ($quotation['reference_name'] ?? ''),
        'mobile_no' => (string) ($quotation['mobile_no'] ?? ''),
        'email' => (string) ($quotation['email'] ?? ''),
        'destination' => (string) ($quotation['destination'] ?? ''),
        'header_text' => (static function ($raw) {
            $cs = json_decode((string) $raw, true);
            if (!is_array($cs)) {
                return '';
            }
            return trim((string) ($cs['header_text'] ?? ''));
        })($quotation['cost_sheet_json'] ?? ''),
        'tentative_date' => (string) ($quotation['tentative_date'] ?? ''),
        'no_of_nights' => (int) ($quotation['no_of_nights'] ?? 0),
        'no_of_adults' => (int) ($quotation['no_of_adults'] ?? 1),
        'no_of_children' => (int) ($quotation['no_of_children'] ?? 0),
        'no_of_infants' => (int) ($quotation['no_of_infants'] ?? 0),
        'children_ages' => (static function ($raw) {
            $cs = json_decode((string) $raw, true);
            if (!is_array($cs)) {
                return [];
            }
            $ages = $cs['tour_cost']['children_ages'] ?? [];
            if (!is_array($ages)) {
                return [];
            }
            $out = [];
            foreach ($ages as $age) {
                $out[] = max(0, (int) $age);
            }
            return $out;
        })($quotation['cost_sheet_json'] ?? ''),
        'flights' => json_decode($quotation['flights_json'] ?? '[]', true) ?: [],
        'hotels' => (static function ($raw) {
            $decoded = json_decode((string) $raw, true);
            if (!is_array($decoded)) {
                return [];
            }
            // Keep new multi-option shape; fall back to flat list / empty.
            if (isset($decoded['categories']) && is_array($decoded['categories'])) {
                return $decoded;
            }
            return $decoded;
        })($quotation['hotels_json'] ?? '[]'),
        'itinerary' => json_decode($quotation['itinerary_json'] ?? '[]', true) ?: [],
        'inclusion' => (string) ($quotation['inclusion'] ?? ''),
        'exclusion' => (string) ($quotation['exclusion'] ?? ''),
        'payment_policy' => (string) ($quotation['payment_policy'] ?? ''),
        'cancellation_policy' => (string) ($quotation['cancellation_policy'] ?? ''),
        'terms_conditions' => (string) ($quotation['terms_conditions'] ?? ''),
        'other_details' => (string) ($quotation['other_details'] ?? ''),
        'cost_sheet' => json_decode($quotation['cost_sheet_json'] ?? '{}', true) ?: [],
        'profit_type' => (string) ($quotation['profit_type'] ?? 'percent'),
        'profit_value' => (float) ($quotation['profit_value'] ?? 0),
        'price_per_adult' => (float) ($quotation['price_per_adult'] ?? 0),
        'without_itinerary' => (int) ($quotation['without_itinerary'] ?? 0),
        'hide_gst_note' => (int) ($quotation['hide_gst_note'] ?? 0),
        'section_flights_enabled' => crmQuotationSectionEnabledFlag($quotation, 'section_flights_enabled'),
        'section_hotels_enabled' => crmQuotationSectionEnabledFlag($quotation, 'section_hotels_enabled'),
        'section_itinerary_enabled' => crmQuotationSectionEnabledFlag($quotation, 'section_itinerary_enabled'),
        'lead_id' => (int) ($quotation['lead_id'] ?? 0),
        'version' => max(1, (int) ($quotation['version'] ?? 1)),
        'status' => (string) ($quotation['status'] ?? 'published'),
        'wizard_step' => max(1, min(6, (int) ($quotation['wizard_step'] ?? 1))),
        'cover_page_id' => max(0, (int) ($quotation['cover_page_id'] ?? 0)),
        'cover_page_image' => (string) ($quotation['cover_page_image'] ?? ''),
        'cover_page_design' => (string) ($quotation['cover_page_design'] ?? ''),
    ];
}

function crmQuotationIsDraft(array $quotation): bool
{
    return !crmQuotationIsSuccessfullySaved($quotation);
}

/**
 * Successfully saved (published) quotation — source of truth for Quoted stage / action buttons.
 *
 * @param array<string, mixed> $quotation
 */
function crmQuotationIsSuccessfullySaved(array $quotation): bool
{
    if ((int) ($quotation['tour_confirmed'] ?? 0) === 1) {
        return true;
    }
    $status = strtolower(trim((string) ($quotation['status'] ?? '')));

    return $status === 'published';
}

/**
 * @param array<string, mixed> $quotationRow
 * @param array<int, array<string, mixed>> $versionRows
 * @return array<int, array<string, mixed>>
 */
function crmQuotationBuildDisplayLines(array $quotationRow, array $versionRows): array
{
    $lines = [];
    $currentVersion = max(1, (int) ($quotationRow['version'] ?? 1));
    $qid = (int) ($quotationRow['id'] ?? 0);
    $uid = (string) ($quotationRow['quotation_uid'] ?? '');

    $lines[] = [
        'quotation_id' => $qid,
        'quotation_uid' => $uid,
        'version' => $currentVersion,
        'is_current' => true,
    ];

    foreach ($versionRows as $vr) {
        if (!is_array($vr)) {
            continue;
        }
        $lines[] = [
            'quotation_id' => $qid,
            'quotation_uid' => (string) ($vr['quotation_uid'] ?? $uid),
            'version' => max(1, (int) ($vr['version'] ?? 1)),
            'is_current' => false,
        ];
    }

    usort($lines, static function ($a, $b) {
        return ((int) $b['version']) <=> ((int) $a['version']);
    });

    $maxVersion = !empty($lines) ? (int) $lines[0]['version'] : 1;
    foreach ($lines as &$line) {
        $line['show_version'] = $maxVersion > 1;
    }
    unset($line);

    return $lines;
}

/**
 * @param array<int, array<string, mixed>> $lines
 * @return array<int, array<string, mixed>>
 */
function crmLeadsGroupQuotationLines(array $lines): array
{
    $groups = [];

    foreach ($lines as $line) {
        if (!is_array($line)) {
            continue;
        }

        $qid = (int) ($line['quotation_id'] ?? 0);
        if ($qid <= 0) {
            continue;
        }

        if (!isset($groups[$qid])) {
            $groups[$qid] = [
                'quotation_id' => $qid,
                'quotation_uid' => (string) ($line['quotation_uid'] ?? ''),
                'versions' => [],
                'show_versions' => false,
                'current_href' => 'crm/quotation_generator.php?id=' . $qid,
            ];
        }

        $ver = max(1, (int) ($line['version'] ?? 1));
        $href = 'crm/quotation_generator.php?id=' . $qid;
        if (empty($line['is_current'])) {
            $href .= '&version=' . $ver;
        } elseif (!empty($line['show_version'])) {
            $groups[$qid]['current_href'] = $href;
        }

        $groups[$qid]['versions'][] = [
            'version' => $ver,
            'is_current' => !empty($line['is_current']),
            'href' => $href,
        ];

        if (!empty($line['show_version'])) {
            $groups[$qid]['show_versions'] = true;
        }
    }

    foreach ($groups as &$group) {
        usort($group['versions'], static function ($a, $b) {
            return ((int) $b['version']) <=> ((int) $a['version']);
        });
    }
    unset($group);

    return array_values($groups);
}

/**
 * @param array<string, mixed> $lead
 * @return array{ver:int,qid:int,href:string}|null
 */
function crmLeadLatestQuotationPick(array $lead): ?array
{
    $groups = $lead['quotation_groups'] ?? [];
    if (empty($groups)) {
        return null;
    }

    $best = null;
    foreach ($groups as $group) {
        if (!is_array($group)) {
            continue;
        }

        $currentVer = 1;
        foreach ($group['versions'] ?? [] as $vLine) {
            if (!empty($vLine['is_current'])) {
                $currentVer = max(1, (int) ($vLine['version'] ?? 1));
                break;
            }
        }

        $qid = (int) ($group['quotation_id'] ?? 0);
        if ($best === null
            || $currentVer > $best['ver']
            || ($currentVer === $best['ver'] && $qid > $best['qid'])) {
            $best = [
                'ver' => $currentVer,
                'qid' => $qid,
                'href' => (string) ($group['current_href'] ?? ('crm/quotation_generator.php?id=' . $qid)),
            ];
        }
    }

    return $best;
}

/**
 * @param array<string, mixed> $lead
 */
function crmLeadLatestQuotationHref(array $lead): string
{
    $best = crmLeadLatestQuotationPick($lead);

    return $best ? (string) $best['href'] : '';
}

/**
 * @param array<string, mixed>|null $currentRow
 * @return array<int, array<string, mixed>>
 */
function crmQuotationGetVersionOptions(mysqli $conn, int $quotationId, ?array $currentRow = null): array
{
    if ($quotationId <= 0) {
        return [];
    }

    if ($currentRow === null) {
        $stmt = $conn->prepare(
            'SELECT `id`, `quotation_uid`, `version`, `status`, `updated_at`
             FROM `crm_quotations` WHERE `id` = ? LIMIT 1'
        );
        if (!$stmt) {
            return [];
        }
        $stmt->bind_param('i', $quotationId);
        if (!$stmt->execute()) {
            $stmt->close();
            return [];
        }
        $res = $stmt->get_result();
        $currentRow = $res ? $res->fetch_assoc() : null;
        $stmt->close();
        if (!$currentRow) {
            return [];
        }
    }

    $currentVersion = max(1, (int) ($currentRow['version'] ?? 1));
    $options = [[
        'version' => $currentVersion,
        'is_current' => true,
        'href' => 'crm/quotation_generator.php?id=' . $quotationId,
        'label' => 'Version ' . $currentVersion . ' (Latest)',
        'saved_at' => (string) ($currentRow['updated_at'] ?? ''),
        'status' => (string) ($currentRow['status'] ?? 'published'),
    ]];

    $stmt = $conn->prepare(
        'SELECT `version`, `saved_at`
         FROM `crm_quotation_versions`
         WHERE `quotation_id` = ?
         ORDER BY `version` DESC'
    );
    if ($stmt) {
        $stmt->bind_param('i', $quotationId);
        if ($stmt->execute()) {
            $res = $stmt->get_result();
            while ($row = $res ? $res->fetch_assoc() : null) {
                if (!$row) {
                    break;
                }
                $ver = max(1, (int) ($row['version'] ?? 1));
                if ($ver >= $currentVersion) {
                    continue;
                }
                $options[] = [
                    'version' => $ver,
                    'is_current' => false,
                    'href' => 'crm/quotation_generator.php?id=' . $quotationId . '&version=' . $ver,
                    'label' => 'Version ' . $ver,
                    'saved_at' => (string) ($row['saved_at'] ?? ''),
                    'status' => 'archived',
                ];
            }
        }
        $stmt->close();
    }

    usort($options, static function ($a, $b) {
        return ((int) $b['version']) <=> ((int) $a['version']);
    });

    return $options;
}

/**
 * @param array<string, mixed> $leadRow
 */
function crmLeadHasLinkedQuotation(mysqli $conn, int $leadId, array $leadRow = []): bool
{
    if ($leadId <= 0) {
        return false;
    }

    crmEnsureQuotationTables($conn);

    // Only Lead ID–linked, successfully saved quotations count (never phone/email matching).
    $stmt = $conn->prepare(
        'SELECT `id`, `status`, `tour_confirmed`
         FROM `crm_quotations`
         WHERE `lead_id` = ?
         ORDER BY `id` DESC
         LIMIT 50'
    );
    if ($stmt) {
        $stmt->bind_param('i', $leadId);
        if ($stmt->execute()) {
            $res = $stmt->get_result();
            while ($res && ($row = $res->fetch_assoc())) {
                if (crmQuotationIsSuccessfullySaved($row)) {
                    $stmt->close();
                    return true;
                }
            }
        }
        $stmt->close();
    }

    return false;
}

/**
 * @param array<string, mixed> $leadRow
 */
function crmLeadHasConfirmedQuotation(mysqli $conn, int $leadId, array $leadRow = []): bool
{
    if ($leadId <= 0) {
        return false;
    }

    crmEnsureQuotationTables($conn);

    // Confirmed tours are linked by Lead ID only.
    $stmt = $conn->prepare('SELECT `id` FROM `crm_quotations` WHERE `lead_id` = ? AND `tour_confirmed` = 1 LIMIT 1');
    if ($stmt) {
        $stmt->bind_param('i', $leadId);
        if ($stmt->execute()) {
            $res = $stmt->get_result();
            if ($res && $res->fetch_assoc()) {
                $stmt->close();
                return true;
            }
        }
        $stmt->close();
    }

    return false;
}

/**
 * @param array<int, array<string, mixed>> $leadRows
 */
function crmLeadsAttachQuotationLines(mysqli $conn, array &$leadRows): void
{
    if (empty($leadRows)) {
        return;
    }

    crmEnsureQuotationTables($conn);

    $leadById = [];
    $leadUidToId = [];
    foreach ($leadRows as &$lead) {
        $lead['quotation_lines'] = [];
        $lead['quotation_groups'] = [];
        $lead['latest_quotation_href'] = '';
        $lead['latest_quotation_id'] = 0;
        $lead['latest_quotation_status'] = '';
        $lead['has_quotation'] = false;
        $lead['is_tour_confirmed'] = false;
        $lid = (int) ($lead['id'] ?? 0);
        if ($lid <= 0) {
            continue;
        }
        $leadById[$lid] = true;
        $uid = trim((string) ($lead['lead_uid'] ?? ''));
        if ($uid !== '') {
            $leadUidToId[$uid] = $lid;
        }
    }
    unset($lead);

    $leadIds = array_keys($leadById);
    if (empty($leadIds)) {
        return;
    }

    $idsSql = implode(',', array_map('intval', $leadIds));
    $quotations = [];
    $matchedIds = [];

    // Source of truth: quotations linked by lead_id only.
    $res = $conn->query(
        'SELECT `id`, `lead_id`, `quotation_uid`, `version`, `mobile_no`, `email`, `tour_confirmed`, `status`
         FROM `crm_quotations`
         WHERE `lead_id` IN (' . $idsSql . ')
         ORDER BY `id` DESC'
    );
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $quotations[] = $row;
            $matchedIds[(int) ($row['id'] ?? 0)] = true;
        }
    }

    // Bind orphans that share this page's lead_uid (= quotation_uid). Never phone/email/name.
    if ($leadUidToId !== []) {
        $uidList = [];
        foreach (array_keys($leadUidToId) as $uid) {
            $uidList[] = "'" . $conn->real_escape_string($uid) . "'";
        }
        $uidSql = implode(',', $uidList);
        $resUid = $conn->query(
            'SELECT `id`, `lead_id`, `quotation_uid`, `version`, `mobile_no`, `email`, `tour_confirmed`, `status`
             FROM `crm_quotations`
             WHERE `quotation_uid` IN (' . $uidSql . ')
               AND (`lead_id` IS NULL OR `lead_id` = 0)
             ORDER BY `id` DESC'
        );
        if ($resUid) {
            while ($row = $resUid->fetch_assoc()) {
                $qid = (int) ($row['id'] ?? 0);
                $qUid = trim((string) ($row['quotation_uid'] ?? ''));
                if ($qid <= 0 || $qUid === '' || !empty($matchedIds[$qid])) {
                    continue;
                }
                $targetLead = (int) ($leadUidToId[$qUid] ?? 0);
                if ($targetLead <= 0) {
                    continue;
                }
                $row['lead_id'] = $targetLead;
                $quotations[] = $row;
                $matchedIds[$qid] = true;
                crmQuotationPersistLeadLink($conn, $qid, $targetLead);
            }
        }
    }

    $byLead = [];
    foreach ($quotations as $q) {
        $lid = (int) ($q['lead_id'] ?? 0);
        if ($lid <= 0 || !isset($leadById[$lid])) {
            continue;
        }
        if (!isset($byLead[$lid])) {
            $byLead[$lid] = [];
        }
        $byLead[$lid][] = $q;
    }

    $versionsByQ = [];
    $qIds = array_values(array_unique(array_map(static function ($q) {
        return (int) ($q['id'] ?? 0);
    }, $quotations)));
    $qIds = array_values(array_filter($qIds));
    if (!empty($qIds)) {
        $qIdsSql = implode(',', array_map('intval', $qIds));
        $vRes = $conn->query(
            'SELECT `quotation_id`, `version`, `quotation_uid`
             FROM `crm_quotation_versions`
             WHERE `quotation_id` IN (' . $qIdsSql . ')
             ORDER BY `version` DESC'
        );
        if ($vRes) {
            while ($vr = $vRes->fetch_assoc()) {
                $qid = (int) ($vr['quotation_id'] ?? 0);
                if (!isset($versionsByQ[$qid])) {
                    $versionsByQ[$qid] = [];
                }
                $versionsByQ[$qid][] = $vr;
            }
        }
    }

    foreach ($leadRows as &$lead) {
        $lid = (int) ($lead['id'] ?? 0);
        $leadQuotations = $byLead[$lid] ?? [];
        $lines = [];
        foreach ($leadQuotations as $q) {
            $qid = (int) ($q['id'] ?? 0);
            $lines = array_merge($lines, crmQuotationBuildDisplayLines($q, $versionsByQ[$qid] ?? []));
        }
        usort($lines, static function ($a, $b) {
            if ((int) $a['version'] !== (int) $b['version']) {
                return ((int) $b['version']) <=> ((int) $a['version']);
            }

            return ((int) $b['quotation_id']) <=> ((int) $a['quotation_id']);
        });
        $lead['quotation_lines'] = $lines;
        $lead['quotation_groups'] = crmLeadsGroupQuotationLines($lines);

        // Action buttons + stage use successfully saved quotations only (not drafts/autosaves).
        $savedRows = [];
        foreach ($leadQuotations as $qHasRow) {
            if (crmQuotationIsSuccessfullySaved($qHasRow)) {
                $savedRows[] = $qHasRow;
            }
        }
        $lead['has_quotation'] = $savedRows !== [];
        $lead['is_tour_confirmed'] = false;
        $lead['latest_is_tour_confirmed'] = false;
        $lead['latest_quotation_href'] = '';
        $lead['latest_quotation_id'] = 0;
        $lead['latest_quotation_status'] = '';

        $confirmedPick = null;
        $latestSaved = null;
        foreach ($savedRows as $qRow) {
            $qid = (int) ($qRow['id'] ?? 0);
            $rowConfirmed = (int) ($qRow['tour_confirmed'] ?? 0) === 1;
            if ($rowConfirmed) {
                $lead['is_tour_confirmed'] = true;
                if ($confirmedPick === null && $qid > 0) {
                    $confirmedPick = $qRow;
                }
            }
            if ($qid > 0 && ($latestSaved === null || $qid > (int) ($latestSaved['id'] ?? 0))) {
                $latestSaved = $qRow;
            }
        }

        $actionRow = $confirmedPick ?: $latestSaved;
        if ($actionRow !== null) {
            $aqid = (int) ($actionRow['id'] ?? 0);
            if ($aqid > 0) {
                $lead['latest_quotation_id'] = $aqid;
                $lead['latest_quotation_href'] = 'crm/quotation_generator.php?id=' . $aqid;
                $lead['latest_quotation_status'] = (string) ($actionRow['status'] ?? 'published');
                $lead['latest_is_tour_confirmed'] = (int) ($actionRow['tour_confirmed'] ?? 0) === 1;
            }
        }
    }
    unset($lead);
}

/**
 * Fill missing latest quotation href/id for quoted/confirmed leads (Actions eye button).
 *
 * @param array<int, array<string, mixed>> $leadRows
 */
function crmLeadsResolveMissingQuotationActions(mysqli $conn, array &$leadRows): void
{
    if (empty($leadRows)) {
        return;
    }

    if (!function_exists('crmLeadNormalizeStage')) {
        require_once __DIR__ . '/lead_db.php';
    }

    crmEnsureQuotationTables($conn);

    foreach ($leadRows as &$lead) {
        $href = trim((string) ($lead['latest_quotation_href'] ?? ''));
        $qid = (int) ($lead['latest_quotation_id'] ?? 0);
        if ($href !== '' && $qid > 0 && !empty($lead['has_quotation'])) {
            continue;
        }

        if ($qid > 0 && $href === '' && !empty($lead['has_quotation'])) {
            $lead['latest_quotation_href'] = 'crm/quotation_generator.php?id=' . $qid;
            continue;
        }

        $leadId = (int) ($lead['id'] ?? 0);
        if ($leadId <= 0) {
            continue;
        }

        // Lookup by Lead ID only — successfully saved / confirmed quotations.
        $preferConfirmed = !empty($lead['is_tour_confirmed'])
            || crmLeadNormalizeStage($lead['stage'] ?? 'new_lead') === 'confirmed';
        $sql = 'SELECT `id`, `status`, `tour_confirmed`
                FROM `crm_quotations`
                WHERE `lead_id` = ' . $leadId . '
                  AND (`tour_confirmed` = 1 OR `status` = \'published\')';
        if ($preferConfirmed) {
            $sql .= ' ORDER BY (`tour_confirmed` = 1) DESC, `id` DESC LIMIT 1';
        } else {
            $sql .= ' ORDER BY `id` DESC LIMIT 1';
        }
        $res = $conn->query($sql);
        $qRow = ($res && ($row = $res->fetch_assoc())) ? $row : null;
        if (!$qRow || !crmQuotationIsSuccessfullySaved($qRow)) {
            // No saved quotation for this lead — keep Create (+) actions.
            if (empty($lead['has_quotation'])) {
                $lead['latest_quotation_id'] = 0;
                $lead['latest_quotation_href'] = '';
                $lead['latest_quotation_status'] = '';
            }
            continue;
        }

        $foundId = (int) ($qRow['id'] ?? 0);
        if ($foundId <= 0) {
            continue;
        }

        $lead['latest_quotation_id'] = $foundId;
        $lead['latest_quotation_href'] = 'crm/quotation_generator.php?id=' . $foundId;
        $lead['latest_quotation_status'] = (string) ($qRow['status'] ?? 'published');
        $lead['has_quotation'] = true;
        $lead['latest_is_tour_confirmed'] = (int) ($qRow['tour_confirmed'] ?? 0) === 1;
        if ($lead['latest_is_tour_confirmed']) {
            $lead['is_tour_confirmed'] = true;
        }
    }
    unset($lead);
}

/**
 * Attach booking-status icons HTML from latest quotation tour_confirm_json.
 *
 * @param array<int, array<string, mixed>> $leadRows
 */
function crmLeadsAttachBookingStatus(mysqli $conn, array &$leadRows): void
{
    if (empty($leadRows)) {
        return;
    }

    crmEnsureQuotationTables($conn);

    $ids = [];
    foreach ($leadRows as $lead) {
        $qid = (int) ($lead['latest_quotation_id'] ?? 0);
        if ($qid > 0) {
            $ids[$qid] = true;
        }
    }

    $byId = [];
    if (!empty($ids)) {
        $idsSql = implode(',', array_map('intval', array_keys($ids)));
        $res = $conn->query(
            'SELECT `id`, `tour_confirm_json` FROM `crm_quotations` WHERE `id` IN (' . $idsSql . ')'
        );
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $byId[(int) ($row['id'] ?? 0)] = (string) ($row['tour_confirm_json'] ?? '');
            }
        }
    }

    foreach ($leadRows as &$lead) {
        $qid = (int) ($lead['latest_quotation_id'] ?? 0);
        $json = ($qid > 0 && isset($byId[$qid])) ? $byId[$qid] : '';
        $lead['latest_tour_confirm_json'] = $json;
        $lead['booking_status_html'] = crmQuotationBookingStatusIconsHtml($json);
    }
    unset($lead);
}

/**
 * Normalize destination for itinerary matching (case/spacing insensitive).
 */
function crmQuotationNormalizeDestinationKey(string $destination): string
{
    $destination = strtolower(trim($destination));
    $destination = preg_replace('/\s+/u', ' ', $destination) ?? $destination;
    return $destination;
}

/**
 * True when two destination strings refer to the same place (exact or containment).
 */
function crmQuotationDestinationsMatch(string $a, string $b): bool
{
    $a = crmQuotationNormalizeDestinationKey($a);
    $b = crmQuotationNormalizeDestinationKey($b);
    if ($a === '' || $b === '') {
        return false;
    }
    if ($a === $b) {
        return true;
    }
    $lenA = function_exists('mb_strlen') ? mb_strlen($a) : strlen($a);
    $lenB = function_exists('mb_strlen') ? mb_strlen($b) : strlen($b);
    if ($lenA < 3 || $lenB < 3) {
        return false;
    }
    if (function_exists('mb_strpos')) {
        return (mb_strpos($a, $b) !== false) || (mb_strpos($b, $a) !== false);
    }
    return (strpos($a, $b) !== false) || (strpos($b, $a) !== false);
}

/**
 * @param array<int, mixed> $days
 */
function crmQuotationItineraryHasContent(array $days): bool
{
    foreach ($days as $day) {
        if (!is_array($day)) {
            continue;
        }
        $title = trim((string) ($day['title'] ?? ''));
        $desc = trim(strip_tags((string) ($day['description'] ?? '')));
        if ($title !== '' || $desc !== '') {
            return true;
        }
    }
    return false;
}

/**
 * Find a previously saved itinerary with the same destination + nights.
 * Checks prior quotations first, then published/draft packages.
 *
 * @return array<string, mixed>|null
 */
function crmFindMatchingPreviousItinerary(
    mysqli $conn,
    string $destination,
    int $nights,
    int $excludeQuotationId = 0
): ?array {
    crmEnsureQuotationTables($conn);

    $destination = trim($destination);
    $nights = max(0, $nights);
    if ($destination === '' || $nights < 1) {
        return null;
    }

    $exactMatch = null;
    $fuzzyMatch = null;

    $sql = 'SELECT `id`, `quotation_uid`, `guest_name`, `destination`, `no_of_nights`, `itinerary_json`, `updated_at`
            FROM `crm_quotations`
            WHERE `no_of_nights` = ?
              AND IFNULL(`without_itinerary`, 0) = 0
              AND `itinerary_json` IS NOT NULL
              AND TRIM(`itinerary_json`) NOT IN (\'\', \'[]\', \'null\')';
    if ($excludeQuotationId > 0) {
        $sql .= ' AND `id` != ?';
    }
    $sql .= ' ORDER BY `updated_at` DESC, `id` DESC LIMIT 80';

    $stmt = $conn->prepare($sql);
    if ($stmt) {
        if ($excludeQuotationId > 0) {
            $stmt->bind_param('ii', $nights, $excludeQuotationId);
        } else {
            $stmt->bind_param('i', $nights);
        }
        $stmt->execute();
        $res = $stmt->get_result();
        while ($res && ($row = $res->fetch_assoc())) {
            $rowDest = trim((string) ($row['destination'] ?? ''));
            if (!crmQuotationDestinationsMatch($destination, $rowDest)) {
                continue;
            }
            $days = json_decode((string) ($row['itinerary_json'] ?? '[]'), true);
            if (!is_array($days) || !crmQuotationItineraryHasContent($days)) {
                continue;
            }
            $payload = [
                'match_type' => 'quotation',
                'match_id' => (int) ($row['id'] ?? 0),
                'match_label' => trim((string) ($row['quotation_uid'] ?? '')) !== ''
                    ? (string) $row['quotation_uid']
                    : ('Quotation #' . (int) ($row['id'] ?? 0)),
                'match_destination' => $rowDest,
                'match_nights' => (int) ($row['no_of_nights'] ?? $nights),
                'itinerary' => $days,
                'exact_destination' => crmQuotationNormalizeDestinationKey($destination)
                    === crmQuotationNormalizeDestinationKey($rowDest),
            ];
            if ($payload['exact_destination']) {
                $exactMatch = $payload;
                break;
            }
            if ($fuzzyMatch === null) {
                $fuzzyMatch = $payload;
            }
        }
        $stmt->close();
    }

    if ($exactMatch !== null) {
        return $exactMatch;
    }
    if ($fuzzyMatch !== null) {
        return $fuzzyMatch;
    }

    if (!function_exists('crmPackageTablesExist')) {
        $pkgFile = __DIR__ . '/package_quotation.php';
        if (is_file($pkgFile)) {
            require_once $pkgFile;
        }
    }
    if (!function_exists('crmPackageTablesExist') || !crmPackageTablesExist($conn)) {
        return null;
    }

    $sql = "SELECT p.id, p.title, p.duration_nights,
            (SELECT GROUP_CONCAT(d.name ORDER BY d.name SEPARATOR ', ')
             FROM destinations d
             INNER JOIN package_destination_map pdm ON pdm.destination_id = d.id
             WHERE pdm.package_id = p.id) AS dest_names
        FROM packages p
        WHERE p.status IN ('Published', 'Draft')
          AND p.duration_nights = ?
        ORDER BY p.id DESC
        LIMIT 40";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('i', $nights);
    $stmt->execute();
    $res = $stmt->get_result();
    $packageCandidate = null;
    while ($res && ($row = $res->fetch_assoc())) {
        $rowDest = trim((string) ($row['dest_names'] ?? ''));
        if (!crmQuotationDestinationsMatch($destination, $rowDest)
            && !crmQuotationDestinationsMatch($destination, (string) ($row['title'] ?? ''))
        ) {
            continue;
        }
        $pkgId = (int) ($row['id'] ?? 0);
        if ($pkgId <= 0 || !function_exists('crmGetPackageForQuotation')) {
            continue;
        }
        $pkg = crmGetPackageForQuotation($conn, $pkgId);
        if (!$pkg || empty($pkg['itinerary']) || !is_array($pkg['itinerary'])) {
            continue;
        }
        if (!crmQuotationItineraryHasContent($pkg['itinerary'])) {
            continue;
        }
        $isExact = crmQuotationNormalizeDestinationKey($destination)
            === crmQuotationNormalizeDestinationKey($rowDest);
        $payload = [
            'match_type' => 'package',
            'match_id' => $pkgId,
            'match_label' => (string) ($pkg['title'] ?? $row['title'] ?? ('Package #' . $pkgId)),
            'match_destination' => $rowDest !== '' ? $rowDest : (string) ($pkg['destination'] ?? ''),
            'match_nights' => (int) ($row['duration_nights'] ?? $nights),
            'itinerary' => $pkg['itinerary'],
            'exact_destination' => $isExact,
        ];
        if ($isExact) {
            $packageCandidate = $payload;
            break;
        }
        if ($packageCandidate === null) {
            $packageCandidate = $payload;
        }
    }
    $stmt->close();

    return $packageCandidate;
}
