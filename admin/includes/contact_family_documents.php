<?php
/**
 * Contact & Family document slots. Reuses Confirm Tour traveller-document storage
 * (family_{memberId}) so a member keeps the same files with or without a booking.
 */
require_once __DIR__ . '/../crm/includes/traveller_documents.php';

function cfdEnsureSourceTable(mysqli $conn): void
{
    $conn->query("CREATE TABLE IF NOT EXISTS `crm_contact_family_doc_sources` (
        `member_id` INT UNSIGNED NOT NULL,
        `document_type` VARCHAR(30) NOT NULL,
        `source_column` VARCHAR(30) NOT NULL,
        `source_path` VARCHAR(255) NOT NULL,
        PRIMARY KEY (`member_id`, `document_type`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

function cfdTravellerKey(int $memberId): string
{
    return 'family_' . $memberId;
}

function cfdFindMember(mysqli $conn, int $memberId, string $source, int $refId): ?array
{
    if ($memberId <= 0 || $refId <= 0) {
        return null;
    }
    if ($source === 'manual') {
        $stmt = $conn->prepare('SELECT * FROM `crm_contact_family` WHERE `id` = ? AND `contact_id` = ? LIMIT 1');
    } else {
        $stmt = $conn->prepare('SELECT * FROM `crm_contact_family` WHERE `id` = ? AND `lead_id` = ? AND `contact_id` = 0 LIMIT 1');
    }
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('ii', $memberId, $refId);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return $row ?: null;
}

function cfdSlotFromIdType(string $type): string
{
    $type = strtolower(trim($type));
    if ($type === '') {
        return '';
    }
    if (strpos($type, 'aadhaar') !== false || strpos($type, 'aadhar') !== false) {
        return 'aadhaar';
    }
    if (strpos($type, 'pan') !== false) {
        return 'pan';
    }
    if (strpos($type, 'passport') !== false) {
        return 'passport';
    }
    if (strpos($type, 'visa') !== false) {
        return 'visa';
    }
    return '';
}

function cfdResolveLegacyPath(string $stored): string
{
    $stored = trim(str_replace('\\', '/', $stored));
    if ($stored === '') {
        return '';
    }
    $stored = preg_replace('#^https?://[^/]+/#i', '', $stored);
    $stored = ltrim((string) $stored, '/');
    if (strpos($stored, 'admin/') === 0) {
        $stored = substr($stored, 6);
    }
    $base = basename($stored);
    if ($base === '' || $base === '.' || $base === '..') {
        return '';
    }
    $candidates = [];
    if (strpos($stored, 'uploads/contact_documents/') === 0) {
        $candidates[] = dirname(__DIR__) . '/' . $stored;
    }
    $candidates[] = lcUploadDir() . $base;
    foreach ($candidates as $abs) {
        $real = realpath($abs);
        $root = realpath(lcUploadDir());
        if ($real && $root && strpos($real, $root) === 0 && is_file($real)) {
            return $real;
        }
    }
    return '';
}

/**
 * @return list<array{column: string, slot: string, path: string, abs: string}>
 */
function cfdLegacyFiles(array $member): array
{
    $items = [];
    $defaults = [
        'photo' => 'pan',
        'id_proof_front' => 'aadhaar',
        'id_proof_back' => 'other',
    ];
    foreach ($defaults as $column => $slot) {
        $path = trim((string) ($member[$column] ?? ''));
        if ($path === '') {
            continue;
        }
        $abs = cfdResolveLegacyPath($path);
        if ($abs === '') {
            continue;
        }
        $items[] = [
            'column' => $column,
            'slot' => $slot,
            'path' => $path,
            'abs' => $abs,
        ];
    }

    $preferred = cfdSlotFromIdType((string) ($member['id_proof_type'] ?? ''));
    if ($preferred !== '' && $items) {
        $already = false;
        foreach ($items as $item) {
            if ($item['slot'] === $preferred) {
                $already = true;
                break;
            }
        }
        if (!$already) {
            $order = ['id_proof_front', 'id_proof_back', 'photo'];
            foreach ($order as $column) {
                foreach ($items as $i => $item) {
                    if ($item['column'] === $column) {
                        $items[$i]['slot'] = $preferred;
                        break 2;
                    }
                }
            }
        }
    }

    $used = [];
    foreach ($items as $i => $item) {
        if (isset($used[$item['slot']])) {
            if (!isset($used['other'])) {
                $items[$i]['slot'] = 'other';
                $used['other'] = true;
            } else {
                $items[$i]['slot'] = '';
            }
            continue;
        }
        $used[$item['slot']] = true;
    }

    return array_values(array_filter($items, static function (array $item): bool {
        return $item['slot'] !== '';
    }));
}

function cfdSourceImported(mysqli $conn, int $memberId, string $column, string $path): bool
{
    $stmt = $conn->prepare('SELECT `document_type` FROM `crm_contact_family_doc_sources` WHERE `member_id` = ? AND `source_column` = ? AND `source_path` = ? LIMIT 1');
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('iss', $memberId, $column, $path);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return (bool) $row;
}

function cfdRememberSource(mysqli $conn, int $memberId, string $type, string $column, string $path): void
{
    $stmt = $conn->prepare(
        'INSERT INTO `crm_contact_family_doc_sources` (`member_id`, `document_type`, `source_column`, `source_path`)
         VALUES (?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE `source_column` = VALUES(`source_column`), `source_path` = VALUES(`source_path`)'
    );
    if (!$stmt) {
        return;
    }
    $stmt->bind_param('isss', $memberId, $type, $column, $path);
    $stmt->execute();
    $stmt->close();
}

function cfdClearImportedColumn(mysqli $conn, array $member, string $type): void
{
    $memberId = (int) $member['id'];
    $stmt = $conn->prepare('SELECT `source_column` FROM `crm_contact_family_doc_sources` WHERE `member_id` = ? AND `document_type` = ? LIMIT 1');
    if (!$stmt) {
        return;
    }
    $stmt->bind_param('is', $memberId, $type);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    if (!$row) {
        return;
    }
    $column = (string) $row['source_column'];
    if (!in_array($column, ['photo', 'id_proof_front', 'id_proof_back'], true)) {
        return;
    }
    $empty = '';
    $upd = $conn->prepare("UPDATE `crm_contact_family` SET `{$column}` = ? WHERE `id` = ? LIMIT 1");
    if ($upd) {
        $upd->bind_param('si', $empty, $memberId);
        $upd->execute();
        $upd->close();
    }
}

/**
 * Copy legacy contact files and AI Auto-fill scans into empty traveller slots.
 * Original contact_documents files are left on disk.
 */
function cfdSyncFamilyDocuments(mysqli $conn, array $member): void
{
    tdEnsureTable($conn);
    cfdEnsureSourceTable($conn);
    $memberId = (int) ($member['id'] ?? 0);
    if ($memberId <= 0) {
        return;
    }
    $key = cfdTravellerKey($memberId);
    $leadId = (int) ($member['lead_id'] ?? 0);

    foreach (cfdLegacyFiles($member) as $item) {
        if (cfdSourceImported($conn, $memberId, $item['column'], $item['path'])) {
            continue;
        }
        if (tdGetDocument($conn, $key, $item['slot'])) {
            continue;
        }
        $stored = tdStoreExistingFile($conn, $key, 0, $leadId, $item['slot'], $item['abs'], basename($item['path']));
        if (!empty($stored['ok'])) {
            cfdRememberSource($conn, $memberId, $item['slot'], $item['column'], $item['path']);
        }
    }
}

function cfdPublicDocuments(mysqli $conn, int $memberId): array
{
    return array_map('tdPublicDocument', tdListDocuments($conn, cfdTravellerKey($memberId)));
}

function cfdDocumentCount(mysqli $conn, array $member): int
{
    cfdSyncFamilyDocuments($conn, $member);
    return count(tdListDocuments($conn, cfdTravellerKey((int) $member['id'])));
}

function cfdFamilyWithDocumentCounts(mysqli $conn, array $family): array
{
    foreach ($family as $i => $member) {
        if (!is_array($member)) {
            continue;
        }
        $family[$i]['document_count'] = cfdDocumentCount($conn, $member);
    }
    return $family;
}
