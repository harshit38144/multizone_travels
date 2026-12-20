<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['role']) || (string) $_SESSION['role'] !== '1') {
    header('Location: ../index.php');
    exit;
}
$embed = isset($_GET['mz_embed']) && (string) $_GET['mz_embed'] === '1' ? '?mz_embed=1' : '';
header('Location: payment_entry.php' . $embed);
exit;
