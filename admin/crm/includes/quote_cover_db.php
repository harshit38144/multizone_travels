<?php

function crmEnsureQuoteCoverPagesTable($conn)
{
    if (!($conn instanceof mysqli)) {
        return false;
    }

    $sql = "CREATE TABLE IF NOT EXISTS `crm_quote_cover_pages` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `name` VARCHAR(120) NOT NULL,
        `destination_id` INT NOT NULL DEFAULT 0,
        `image_path` VARCHAR(255) NOT NULL DEFAULT '',
        `is_default` TINYINT(1) NOT NULL DEFAULT 0,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        KEY `idx_quote_cover_destination` (`destination_id`),
        KEY `idx_quote_cover_default` (`is_default`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    if (!$conn->query($sql)) {
        return false;
    }

    $chk = $conn->query("SHOW COLUMNS FROM `crm_quote_cover_pages` LIKE 'design_json'");
    if ($chk && $chk->num_rows === 0) {
        $conn->query("ALTER TABLE `crm_quote_cover_pages` ADD `design_json` LONGTEXT NULL");
    }

    return true;
}

function crmQuoteCoverDecodeDesign($raw)
{
    if (is_array($raw)) {
        return isset($raw['elements']) && is_array($raw['elements']) ? $raw : null;
    }
    $raw = trim((string) $raw);
    if ($raw === '') {
        return null;
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded) || empty($decoded['elements']) || !is_array($decoded['elements'])) {
        return null;
    }
    return $decoded;
}

function crmQuoteCoverEncodeDesign($design)
{
    if (!is_array($design) || empty($design['elements']) || !is_array($design['elements'])) {
        return '';
    }
    $json = json_encode($design, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false || strlen($json) > 500000) {
        return '';
    }
    return $json;
}

function crmQuoteCoverGetDesignJson($conn, $id)
{
    $id = (int) $id;
    if ($id <= 0 || !crmEnsureQuoteCoverPagesTable($conn)) {
        return '';
    }
    $stmt = $conn->prepare('SELECT design_json FROM crm_quote_cover_pages WHERE id = ? LIMIT 1');
    if (!$stmt) {
        return '';
    }
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    $design = crmQuoteCoverDecodeDesign($row['design_json'] ?? '');
    return $design ? crmQuoteCoverEncodeDesign($design) : '';
}

function crmQuoteCoverDesignFingerprint($conn = null)
{
    if (!($conn instanceof mysqli)) {
        global $conn;
    }
    if (!($conn instanceof mysqli) || !crmEnsureQuoteCoverPagesTable($conn)) {
        return '';
    }
    $parts = [];
    $res = $conn->query('SELECT id, design_json, updated_at FROM crm_quote_cover_pages ORDER BY id ASC');
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $parts[] = (int) $row['id'] . ':' . hash('sha256', (string) ($row['design_json'] ?? '')) . ':' . (string) ($row['updated_at'] ?? '');
        }
    }
    return hash('sha256', implode('|', $parts));
}

function crmQuoteCoverIsDesignAsset($path)
{
    $path = str_replace('\\', '/', (string) $path);
    return strpos($path, 'uploads/quote_covers/') === 0;
}

function crmQuoteCoverUploadDir()
{
    return dirname(__DIR__, 2) . '/uploads/quote_covers';
}

function crmQuoteCoverIsManagedImage($path)
{
    $path = str_replace('\\', '/', (string) $path);
    return strpos($path, 'uploads/quote_covers/') === 0;
}

function crmQuoteCoverPublicImage($path)
{
    $path = str_replace('\\', '/', trim((string) $path));
    if ($path === '') {
        return '';
    }
    if (crmQuoteCoverIsManagedImage($path) || strpos($path, 'crm/assets/quote-covers/') === 0) {
        return $path;
    }
    return '';
}

function crmQuoteCoverUsesOverlay($path)
{
    return strpos(str_replace('\\', '/', (string) $path), 'crm/assets/quote-covers/') === 0;
}

function crmQuoteCoverPagesList($conn)
{
    $rows = [];
    $sql = "SELECT c.id, c.name, c.destination_id, c.image_path, c.is_default, c.design_json, d.name AS destination_name
            FROM crm_quote_cover_pages c
            LEFT JOIN destinations d ON d.id = c.destination_id
            ORDER BY c.is_default DESC, c.id ASC";
    $res = $conn->query($sql);
    if (!$res) {
        return $rows;
    }
    while ($row = $res->fetch_assoc()) {
        $image = crmQuoteCoverPublicImage($row['image_path'] ?? '');
        $rows[] = [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'destination_id' => (int) $row['destination_id'],
            'destination' => (string) ($row['destination_name'] ?? ''),
            'image' => $image,
            'overlay' => crmQuoteCoverUsesOverlay($image),
            'is_default' => !empty($row['is_default']),
            'design' => crmQuoteCoverDecodeDesign($row['design_json'] ?? ''),
        ];
    }
    return $rows;
}

function crmQuoteCoverPagesForQuotation($conn, $destinationName)
{
    $rows = crmQuoteCoverPagesList($conn);
    $needle = strtolower(trim((string) $destinationName));
    usort($rows, static function ($a, $b) use ($needle) {
        $aMatch = $needle !== '' && strtolower(trim((string) ($a['destination'] ?? ''))) === $needle;
        $bMatch = $needle !== '' && strtolower(trim((string) ($b['destination'] ?? ''))) === $needle;
        if ($aMatch !== $bMatch) {
            return $aMatch ? -1 : 1;
        }
        $aDefault = !empty($a['is_default']);
        $bDefault = !empty($b['is_default']);
        if ($aMatch && $bMatch && $aDefault !== $bDefault) {
            return $aDefault ? -1 : 1;
        }
        if (!$aMatch && !$bMatch && $aDefault !== $bDefault) {
            return $aDefault ? -1 : 1;
        }
        return strcasecmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? ''));
    });
    return $rows;
}

function crmQuoteCoverFind($conn, $id)
{
    $stmt = $conn->prepare('SELECT id, name, destination_id, image_path, is_default, design_json FROM crm_quote_cover_pages WHERE id = ? LIMIT 1');
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return $row ?: null;
}

function crmQuoteCoverDestinationExists($conn, $destinationId)
{
    $stmt = $conn->prepare('SELECT id, name FROM destinations WHERE id = ? AND is_active = 1 LIMIT 1');
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('i', $destinationId);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return $row ?: null;
}

function crmQuoteCoverStoreUpload($file)
{
    if (empty($file['name'])) {
        return ['ok' => false, 'message' => 'Please upload a cover image.'];
    }
    if (!empty($file['error'])) {
        return ['ok' => false, 'message' => 'Cover image upload failed.'];
    }
    if ((int) $file['size'] > 5 * 1024 * 1024) {
        return ['ok' => false, 'message' => 'Cover image must be under 5MB.'];
    }

    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    $mime = '';
    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = (string) finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);
    } else {
        $mime = (string) ($file['type'] ?? '');
    }
    if (!isset($allowed[$mime])) {
        return ['ok' => false, 'message' => 'Only JPG, JPEG, PNG, and WebP images are allowed.'];
    }

    $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
        return ['ok' => false, 'message' => 'Only JPG, JPEG, PNG, and WebP images are allowed.'];
    }

    $dir = crmQuoteCoverUploadDir();
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        return ['ok' => false, 'message' => 'Could not create the cover image folder.'];
    }

    $filename = 'cover_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $allowed[$mime];
    $target = $dir . '/' . $filename;
    if (!move_uploaded_file($file['tmp_name'], $target)) {
        return ['ok' => false, 'message' => 'Could not save the uploaded cover image.'];
    }

    return ['ok' => true, 'path' => 'uploads/quote_covers/' . $filename];
}

function crmQuoteCoverDeleteManagedImage($conn, $path, $exceptId = 0)
{
    if (!crmQuoteCoverIsManagedImage($path)) {
        return;
    }
    $stmt = $conn->prepare('SELECT id FROM crm_quote_cover_pages WHERE image_path = ? AND id != ? LIMIT 1');
    if ($stmt) {
        $stmt->bind_param('si', $path, $exceptId);
        $stmt->execute();
        $res = $stmt->get_result();
        $used = $res && $res->fetch_assoc();
        $stmt->close();
        if ($used) {
            return;
        }
    }
    $full = dirname(__DIR__, 2) . '/' . $path;
    if (is_file($full)) {
        @unlink($full);
    }
}

function crmQuoteCoverCopyImage($path)
{
    $path = crmQuoteCoverPublicImage($path);
    if ($path === '') {
        return '';
    }
    if (!crmQuoteCoverIsManagedImage($path)) {
        return $path;
    }
    $source = dirname(__DIR__, 2) . '/' . $path;
    if (!is_file($source)) {
        return $path;
    }
    $dir = crmQuoteCoverUploadDir();
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $ext = strtolower(pathinfo($source, PATHINFO_EXTENSION)) ?: 'jpg';
    $filename = 'cover_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    if (!@copy($source, $dir . '/' . $filename)) {
        return $path;
    }
    return 'uploads/quote_covers/' . $filename;
}
