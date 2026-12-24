<?php
require_once __DIR__ . '/../connection.php';
require_once __DIR__ . '/../includes/lead_contacts_db.php';

lcRequireAdmin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    lcJson(false, 'Invalid request.');
}

$token = trim((string) ($_POST['scan_token'] ?? ''));
if ($token !== '') {
    lcDiscardFamilyScan($token);
}
lcJson(true, 'Scan discarded.');
