<?php

function crmQuoteServiceIconCatalog()
{
    return [
        'flight' => 'Flight',
        'train' => 'Train',
        'hotel' => 'Hotel',
        'visa' => 'Visa',
        'meals' => 'Meals',
        'sightseeing' => 'Sightseeing',
        'transfers' => 'Transfers',
        'insurance' => 'Travel Insurance',
        'cruise' => 'Cruise',
        'activities' => 'Activities',
        'itinerary' => 'Itinerary',
    ];
}

function crmQuoteServiceIconSeedFiles()
{
    return [
        'flight' => 'airplane.png',
        'hotel' => '5-stars.png',
        'sightseeing' => 'itinerary.png',
        'transfers' => 'taxi.png',
    ];
}

function crmQuoteServiceIconDir()
{
    return dirname(__DIR__, 3) . '/images/services_icon_img';
}

function crmQuoteServiceIconIsManagedPath($path)
{
    $path = str_replace('\\', '/', trim((string) $path));
    return (bool) preg_match('#^images/services_icon_img/[A-Za-z0-9._-]+$#', $path);
}

function crmEnsureQuoteServiceIconsTable($conn)
{
    if (!($conn instanceof mysqli)) {
        return false;
    }

    $sql = "CREATE TABLE IF NOT EXISTS `crm_quote_service_icons` (
        `service_key` VARCHAR(40) NOT NULL,
        `image_path` VARCHAR(255) NOT NULL DEFAULT '',
        `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`service_key`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    if (!$conn->query($sql)) {
        return false;
    }

    $dir = crmQuoteServiceIconDir();
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        return false;
    }

    $seeds = crmQuoteServiceIconSeedFiles();
    $stmt = $conn->prepare('INSERT IGNORE INTO crm_quote_service_icons (service_key, image_path) VALUES (?, ?)');
    if (!$stmt) {
        return false;
    }
    foreach (crmQuoteServiceIconCatalog() as $key => $label) {
        $path = '';
        if (isset($seeds[$key]) && is_file($dir . '/' . $seeds[$key])) {
            $path = 'images/services_icon_img/' . $seeds[$key];
        }
        $stmt->bind_param('ss', $key, $path);
        $stmt->execute();
    }
    $stmt->close();

    return true;
}

function crmQuoteServiceIconPublicPath($path)
{
    $path = str_replace('\\', '/', trim((string) $path));
    if (!crmQuoteServiceIconIsManagedPath($path)) {
        return '';
    }
    $full = dirname(__DIR__, 3) . '/' . $path;
    if (!is_file($full)) {
        return '';
    }
    return '../' . $path;
}

function crmQuoteServiceIconsList($conn)
{
    $catalog = crmQuoteServiceIconCatalog();
    $rows = [];
    foreach ($catalog as $key => $label) {
        $rows[$key] = [
            'key' => $key,
            'label' => $label,
            'image' => '',
            'path' => '',
        ];
    }

    $res = $conn->query('SELECT service_key, image_path, updated_at FROM crm_quote_service_icons');
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $key = (string) ($row['service_key'] ?? '');
            if (!isset($rows[$key])) {
                continue;
            }
            $path = str_replace('\\', '/', (string) ($row['image_path'] ?? ''));
            $public = crmQuoteServiceIconPublicPath($path);
            $rows[$key]['path'] = $public !== '' ? $path : '';
            $rows[$key]['image'] = $public;
            $rows[$key]['updated_at'] = (string) ($row['updated_at'] ?? '');
        }
    }

    return array_values($rows);
}

function crmQuoteServiceIconMap($conn)
{
    $map = [];
    foreach (crmQuoteServiceIconsList($conn) as $row) {
        if (!empty($row['image'])) {
            $map[$row['key']] = $row['image'];
        }
    }
    return $map;
}

function crmQuoteServiceIconsFingerprint()
{
    global $conn;
    if (!($conn instanceof mysqli) || !crmEnsureQuoteServiceIconsTable($conn)) {
        return '';
    }
    $parts = [];
    foreach (crmQuoteServiceIconsList($conn) as $row) {
        $parts[] = $row['key'] . ':' . $row['path'] . ':' . ($row['updated_at'] ?? '');
    }
    return hash('sha256', implode('|', $parts));
}

function crmQuoteServiceIconStoreUpload($file, $serviceKey)
{
    $catalog = crmQuoteServiceIconCatalog();
    if (!isset($catalog[$serviceKey])) {
        return ['ok' => false, 'message' => 'Unknown service.'];
    }
    if (empty($file['name'])) {
        return ['ok' => false, 'message' => 'Please choose an image.'];
    }
    if (!empty($file['error'])) {
        return ['ok' => false, 'message' => 'Image upload failed.'];
    }
    if ((int) $file['size'] > 2 * 1024 * 1024) {
        return ['ok' => false, 'message' => 'Service icon must be under 2MB.'];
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
        return ['ok' => false, 'message' => 'Only PNG, JPG, JPEG, and WebP images are allowed.'];
    }

    $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
        return ['ok' => false, 'message' => 'Only PNG, JPG, JPEG, and WebP images are allowed.'];
    }

    $info = @getimagesize($file['tmp_name']);
    if (!$info || empty($info[0]) || empty($info[1])) {
        return ['ok' => false, 'message' => 'The uploaded file is not a valid image.'];
    }

    $dir = crmQuoteServiceIconDir();
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        return ['ok' => false, 'message' => 'Could not open the service icon folder.'];
    }

    $filename = 'svc_' . $serviceKey . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $allowed[$mime];
    $target = $dir . '/' . $filename;
    if (!move_uploaded_file($file['tmp_name'], $target)) {
        return ['ok' => false, 'message' => 'Could not save the service icon.'];
    }

    return ['ok' => true, 'path' => 'images/services_icon_img/' . $filename];
}

function crmQuoteServiceIconDeleteManagedFile($path)
{
    $path = str_replace('\\', '/', trim((string) $path));
    if (!crmQuoteServiceIconIsManagedPath($path)) {
        return;
    }
    $name = basename($path);
    if (strpos($name, 'svc_') !== 0) {
        return;
    }
    $full = dirname(__DIR__, 3) . '/' . $path;
    if (is_file($full)) {
        @unlink($full);
    }
}

function crmQuoteServiceIconSave($conn, $serviceKey, $path)
{
    $stmt = $conn->prepare('INSERT INTO crm_quote_service_icons (service_key, image_path) VALUES (?, ?) ON DUPLICATE KEY UPDATE image_path = VALUES(image_path)');
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('ss', $serviceKey, $path);
    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
}

function crmQuoteServiceIconCurrentPath($conn, $serviceKey)
{
    $stmt = $conn->prepare('SELECT image_path FROM crm_quote_service_icons WHERE service_key = ? LIMIT 1');
    if (!$stmt) {
        return '';
    }
    $stmt->bind_param('s', $serviceKey);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return $row ? str_replace('\\', '/', (string) ($row['image_path'] ?? '')) : '';
}
