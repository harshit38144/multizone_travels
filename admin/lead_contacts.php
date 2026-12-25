<?php
session_start();
require_once __DIR__ . '/connection.php';
require_once __DIR__ . '/includes/lead_contacts_db.php';
require_once __DIR__ . '/crm/includes/lead_db.php';
require_once __DIR__ . '/crm/includes/tour_portfolio.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] != '1') {
    header('location:index.php');
    exit;
}

lcEnsureContactTables($conn);
crmEnsureLeadReferralColumns($conn);

$contacts = lcListAllContacts($conn);
$contactTourSummaries = tpContactTourSummaries($conn, $contacts);

$contactStats = [
    'total' => count($contacts),
    'profiled' => 0,
    'family_members' => 0,
    'with_family' => 0,
    'recent' => 0,
];
$recentCutoff = strtotime('-7 days');
foreach ($contacts as $contactRow) {
    if (!empty($contactRow['has_profile'])) {
        $contactStats['profiled']++;
    }
    $familyCount = (int) ($contactRow['family_count'] ?? 0);
    $contactStats['family_members'] += $familyCount;
    if ($familyCount > 0) {
        $contactStats['with_family']++;
    }
    $createdTs = !empty($contactRow['created_at']) ? strtotime((string) $contactRow['created_at']) : false;
    if ($createdTs !== false && $createdTs >= $recentCutoff) {
        $contactStats['recent']++;
    }
}

$avatarColors = [
    ['bg' => '#fce7f3', 'fg' => '#db2777'],
    ['bg' => '#dcfce7', 'fg' => '#16a34a'],
    ['bg' => '#dbeafe', 'fg' => '#2563eb'],
    ['bg' => '#ede9fe', 'fg' => '#7c3aed'],
    ['bg' => '#ffedd5', 'fg' => '#ea580c'],
    ['bg' => '#e0e7ff', 'fg' => '#4f46e5'],
];

function lcInr($amount): string
{
    $amount = (int) round((float) $amount);
    $sign = $amount < 0 ? '-' : '';
    $digits = (string) abs($amount);
    if (strlen($digits) > 3) {
        $last = substr($digits, -3);
        $rest = substr($digits, 0, -3);
        $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
        $digits = $rest . ',' . $last;
    }
    return $sign . '₹' . $digits;
}

function lcRelativeActivity(?string $createdAt): string
{
    $ts = $createdAt ? strtotime($createdAt) : false;
    if ($ts === false) {
        return '—';
    }
    $diff = time() - $ts;
    if ($diff < 60) {
        return 'Just now';
    }
    if ($diff < 3600) {
        $m = (int) floor($diff / 60);
        return $m . ' min' . ($m === 1 ? '' : 's') . ' ago';
    }
    if ($diff < 86400) {
        $h = (int) floor($diff / 3600);
        return $h . ' hour' . ($h === 1 ? '' : 's') . ' ago';
    }
    if ($diff < 86400 * 30) {
        $d = (int) floor($diff / 86400);
        return $d . ' day' . ($d === 1 ? '' : 's') . ' ago';
    }
    return date('d M Y', $ts);
}

?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title>Lead Contacts</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php include 'includes/header-links.php'; ?>
    <style>
        .lead-contacts-page { --lc-red:#e11d2e; --lc-border:#e8eaed; --lc-muted:#6b7280; --lc-text:#111827; }
        .lead-contacts-page .content-wrapper,
        .lead-contacts-page .content-wrapper > .content { background:#f3f4f6; }
        .lead-contacts-page .content-header { display:none; }
        .lead-contacts-page .content { padding:1rem .75rem .75rem; }
        .lead-contacts-page .content > .container-fluid { padding:0 .65rem .65rem; max-width:100%; }

        .lead-contacts-page .page-title-row {
            display:flex; justify-content:space-between; align-items:flex-start;
            margin-bottom:1.15rem; flex-wrap:wrap; gap:1rem;
        }
        .lead-contacts-page .page-title { font-size:1.9rem; line-height:1.2; font-weight:700; color:var(--lc-text); margin:0 0 .25rem; letter-spacing:-.02em; }
        .lead-contacts-page .page-subtitle { margin:0; color:#6b7280; font-size:.98rem; }
        .lead-contacts-page .btn-add-contact {
            height:42px; display:inline-flex; align-items:center; gap:.45rem; padding:0 1rem;
            border:0; border-radius:10px; background:var(--lc-red);
            color:#fff; font-size:.92rem; font-weight:600; box-shadow:0 2px 8px rgba(225,29,46,.28);
        }
        .lead-contacts-page .btn-add-contact:hover { color:#fff; background:#c81a28; }
        .lead-contacts-page .btn-add-contact .lc-btn-caret { opacity:.85; font-size:.7rem; margin-left:.15rem; }

        .lead-contacts-page .contacts-card {
            background:#fff; border:1px solid var(--lc-border); border-radius:10px;
            box-shadow:0 1px 3px rgba(0,0,0,.06); overflow:hidden;
            display:flex; flex-direction:column; min-height:0; width:100%; max-width:100%;
        }
        .lead-contacts-page .lc-toolbar {
            display:flex; flex-wrap:wrap; align-items:flex-end; gap:.7rem; padding:1rem 1.1rem;
            border-bottom:1px solid var(--lc-border);
        }
        .lead-contacts-page .lc-search { position:relative; flex:1 1 240px; min-width:220px; }
        .lead-contacts-page .lc-search i { position:absolute; left:13px; top:50%; transform:translateY(-50%); color:#9ca3af; }
        .lead-contacts-page .lc-search input { padding-left:2.35rem; }
        .lead-contacts-page .lc-filter { flex:0 1 140px; min-width:120px; }
        .lead-contacts-page .lc-filter.lc-filter-wide { flex:0 1 170px; }
        .lead-contacts-page .lc-filter label {
            display:block; margin:0 0 .28rem; color:#4b5563; font-size:.72rem; font-weight:700; letter-spacing:.01em;
        }
        .lead-contacts-page .lc-toolbar .form-control {
            height:40px; border:1px solid #d1d5db; border-radius:9px; color:#374151; font-size:.88rem; box-shadow:none;
            background:#fff;
        }
        .lead-contacts-page .lc-toolbar-actions { display:flex; gap:.5rem; margin-left:auto; align-items:flex-end; }
        .lead-contacts-page .lc-export-btn,
        .lead-contacts-page .lc-refresh-btn {
            height:40px; display:inline-flex; align-items:center; justify-content:center; gap:.4rem;
            padding:0 .95rem; border:1px solid #d1d5db; border-radius:9px;
            background:#fff; color:#374151; font-size:.86rem; font-weight:600;
        }
        .lead-contacts-page .lc-refresh-btn { color:var(--lc-red); border-color:#fecaca; }
        .lead-contacts-page .lc-refresh-btn:hover { background:#fff1f2; }
        .lead-contacts-page .lc-export-btn:hover { background:#f9fafb; }

        .lead-contacts-page .lc-summary-strip {
            display:grid; grid-template-columns:repeat(4,minmax(0,1fr));
            border-bottom:1px solid var(--lc-border); background:#fafbfc;
        }
        .lead-contacts-page .lc-summary-item {
            display:flex; align-items:center; gap:.7rem; padding:.85rem 1.1rem;
            border-right:1px solid var(--lc-border);
        }
        .lead-contacts-page .lc-summary-item:last-child { border-right:0; }
        .lead-contacts-page .lc-summary-item > i {
            width:28px; height:28px; display:inline-flex; align-items:center; justify-content:center;
            border-radius:8px; background:#ffe4e6; color:#e11d48; font-size:.85rem;
        }
        .lead-contacts-page .lc-summary-item:nth-child(2) > i { background:#ede9fe; color:#7c3aed; }
        .lead-contacts-page .lc-summary-item:nth-child(3) > i { background:#dcfce7; color:#16a34a; }
        .lead-contacts-page .lc-summary-item:nth-child(4) > i { background:#ffedd5; color:#ea580c; }
        .lead-contacts-page .lc-summary-label { color:#6b7280; font-size:.72rem; font-weight:500; }
        .lead-contacts-page .lc-summary-value { color:#1f2937; font-size:1rem; font-weight:700; }

        .lead-contacts-page .lc-toolbar,
        .lead-contacts-page .lc-summary-strip,
        .lead-contacts-page .lc-table-footer { flex-shrink:0; }
        .lead-contacts-page .table-wrap {
            flex:1 1 auto; min-height:14rem; max-height:calc(100dvh - 22rem);
            max-width:100%; width:100%; overflow-x:auto; overflow-y:auto;
            background:#fff; border-top:1px solid var(--lc-border);
            scrollbar-width:thin; scrollbar-color:#475569 #e5e7eb;
            -webkit-overflow-scrolling:touch; box-sizing:border-box;
        }
        .lead-contacts-page .table-wrap::-webkit-scrollbar { width:10px; height:10px; }
        .lead-contacts-page .table-wrap::-webkit-scrollbar-thumb {
            background:#475569; border-radius:999px; border:2px solid #e5e7eb;
        }
        .lead-contacts-page .table-wrap::-webkit-scrollbar-thumb:hover { background:#334155; }
        .lead-contacts-page .table-wrap::-webkit-scrollbar-track,
        .lead-contacts-page .table-wrap::-webkit-scrollbar-corner { background:#e5e7eb; }
        .lead-contacts-page table.contacts-table {
            width:max-content; min-width:100%; table-layout:auto;
            border-collapse:separate; border-spacing:0;
            font-size:calc(0.8125rem + 1px); background:#fff; box-sizing:border-box;
        }
        .lead-contacts-page table.contacts-table thead th {
            padding:.85rem .75rem; border:0; border-bottom:1px solid var(--lc-border);
            background:#fff; color:#6b7280; font-size:calc(0.72rem + 1px); font-weight:700;
            white-space:nowrap; text-transform:uppercase; letter-spacing:.04em;
            vertical-align:middle; position:sticky; top:0; z-index:3;
            box-shadow:inset 0 -1px 0 var(--lc-border); user-select:none; line-height:1.2;
        }
        .lead-contacts-page table.contacts-table thead th .lc-th-sort {
            display:inline-flex; align-items:center; gap:.25rem; color:inherit; white-space:nowrap;
        }
        .lead-contacts-page table.contacts-table thead th .lc-th-sort i { font-size:.62rem; opacity:.55; }
        .lead-contacts-page table.contacts-table thead th .lc-th-sort.is-sortable { cursor:pointer; user-select:none; }
        .lead-contacts-page table.contacts-table thead th .lc-th-sort.is-sortable:hover { color:#111827; }
        .lead-contacts-page table.contacts-table thead th.lc-th-num,
        .lead-contacts-page table.contacts-table tbody td.lc-td-num { text-align:right; }
        .lead-contacts-page table.contacts-table thead th.lc-th-num .lc-th-sort { justify-content:flex-end; width:100%; }
        .lead-contacts-page .lc-tour-metric {
            display:inline-block; font-weight:700; font-variant-numeric:tabular-nums;
            letter-spacing:.01em; white-space:nowrap;
        }
        .lead-contacts-page .lc-tour-metric.is-count { color:#334155; }
        .lead-contacts-page .lc-tour-metric.is-value { color:#1e3a8a; }
        .lead-contacts-page .lc-tour-metric.is-paid { color:#15803d; }
        .lead-contacts-page .lc-tour-metric.is-out { color:#dc2626; }
        .lead-contacts-page table.contacts-table tbody td {
            padding:.35rem .75rem; border-bottom:1px solid #f3f4f6; color:#374151;
            vertical-align:middle; white-space:nowrap; background:#fff; line-height:1.35;
        }
        .lead-contacts-page table.contacts-table tbody tr:hover td { background:#fafafa; }
        .lead-contacts-page table.contacts-table tbody tr:last-child td { border-bottom:1px solid var(--lc-border); }
        .lead-contacts-page table.contacts-table .col-check { width:36px; min-width:36px; text-align:center; padding-left:.45rem; padding-right:.35rem; }
        .lead-contacts-page table.contacts-table .col-contact { width:280px; min-width:248px; max-width:280px; }
        .lead-contacts-page table.contacts-table tbody td.col-contact { white-space:normal; }
        .lead-contacts-page table.contacts-table .col-id,
        .lead-contacts-page table.contacts-table .col-mobile,
        .lead-contacts-page table.contacts-table .col-source,
        .lead-contacts-page table.contacts-table .col-family,
        .lead-contacts-page table.contacts-table .col-referrals,
        .lead-contacts-page table.contacts-table .col-tours,
        .lead-contacts-page table.contacts-table .col-value,
        .lead-contacts-page table.contacts-table .col-paid,
        .lead-contacts-page table.contacts-table .col-outstanding { width:auto; }
        .lead-contacts-page table.contacts-table thead th.col-actions,
        .lead-contacts-page table.contacts-table tbody td.col-actions {
            position:sticky; right:0; width:108px; min-width:108px; max-width:108px;
            padding-left:.4rem; padding-right:.45rem; text-align:center; white-space:nowrap;
            box-shadow:-8px 0 10px -8px rgba(15,23,42,.18);
        }
        .lead-contacts-page table.contacts-table thead th.col-actions { z-index:5; background:#fff; }
        .lead-contacts-page table.contacts-table tbody td.col-actions { z-index:2; overflow:visible; }
        .lead-contacts-page .lc-check { width:15px; height:15px; margin:0; vertical-align:middle; cursor:pointer; }
        .lead-contacts-page .lc-contact-cell { display:flex; align-items:center; gap:.45rem; min-width:0; }
        .lead-contacts-page .lc-contact-meta { min-width:0; }
        .lead-contacts-page .lc-avatar {
            width:28px; height:28px; flex:0 0 28px; display:inline-flex; align-items:center; justify-content:center;
            border-radius:50%; font-size:.68rem; font-weight:700; letter-spacing:.02em; overflow:hidden;
            background:#e0f2fe; color:#0369a1; border:0; padding:0; line-height:1;
        }
        .lead-contacts-page .lc-avatar.has-photo {
            cursor:pointer;
            transition:transform .12s ease, box-shadow .12s ease;
        }
        .lead-contacts-page .lc-avatar.has-photo:hover {
            transform:scale(1.06);
            box-shadow:0 0 0 2px #fff, 0 0 0 4px rgba(225, 29, 46, .35);
        }
        .lead-contacts-page .lc-avatar img {
            width:100%; height:100%; object-fit:cover; display:block;
            pointer-events:none;
        }
        .lead-contacts-page .lc-contact-name { color:#111827; font-size:calc(0.8125rem + 1px); font-weight:600; line-height:1.25; white-space:normal; overflow-wrap:anywhere; word-break:break-word; }
        .lead-contacts-page .lc-contact-email { color:#9ca3af; font-size:calc(0.72rem + 1px); margin-top:.05rem; white-space:normal; overflow-wrap:anywhere; word-break:break-word; line-height:1.25; }
        .lead-contacts-page .lc-contact-id { color:#e53935; font-size:calc(0.8125rem + 1px); font-weight:700; font-variant-numeric:tabular-nums; white-space:nowrap; }
        .lead-contacts-page .lc-badge {
            display:inline-flex; align-items:center; padding:.18rem .5rem; border-radius:999px;
            background:#eafaf0; color:#16a34a; font-size:calc(0.72rem + 1px); font-weight:600; line-height:1.25;
        }
        .lead-contacts-page .lc-badge.source-lead { background:#eff6ff; color:#2563eb; }
        .lead-contacts-page .lc-badge.source-manual { background:#fff7ed; color:#ea580c; }
        .lead-contacts-page .lc-profile-status { background:#ecfdf5; color:#059669; }
        .lead-contacts-page .lc-profile-status.pending { background:#fff7ed; color:#d97706; }
        .lead-contacts-page .lc-family-count { display:inline-flex; align-items:center; gap:.3rem; color:#4b5563; font-size:calc(0.8125rem + 1px); }
        .lead-contacts-page .lc-family-count i { color:#9ca3af; font-size:.75rem; }
        .lead-contacts-page .lc-activity {
            display:inline-flex; align-items:center; gap:.4rem; color:#4b5563; font-size:.88rem;
        }
        .lead-contacts-page .lc-activity-dot {
            width:8px; height:8px; border-radius:50%; background:#22c55e; flex:0 0 auto;
        }
        .lead-contacts-page .lc-actions { display:inline-flex; align-items:center; justify-content:center; gap:4px; flex-wrap:nowrap; }
        .lead-contacts-page .lc-actions .btn {
            width:28px; height:28px; min-width:28px; min-height:28px; flex:0 0 28px;
            display:inline-flex; align-items:center; justify-content:center;
            padding:0; border:1px solid transparent; border-radius:7px; background:transparent;
            font-size:calc(0.72rem + 1px); line-height:1;
            transition:background-color .15s ease, border-color .15s ease, color .15s ease, box-shadow .15s ease;
        }
        .lead-contacts-page .lc-actions .js-lc-view { background:#e8f5e9; border-color:#c8e6c9; color:#2e7d32; }
        .lead-contacts-page .lc-actions .js-lc-view:hover { background:#c8e6c9; border-color:#a5d6a7; color:#1b5e20; box-shadow:0 1px 3px rgba(46,125,50,.15); }
        .lead-contacts-page .lc-actions .js-lc-edit { background:#eef2ff; border-color:#c7d2fe; color:#4338ca; }
        .lead-contacts-page .lc-actions .js-lc-edit:hover { background:#e0e7ff; border-color:#a5b4fc; color:#3730a3; box-shadow:0 1px 3px rgba(67,56,202,.18); }
        .lead-contacts-page .lc-actions .js-lc-more { background:#f5f5f5; border-color:#e0e0e0; color:#616161; }
        .lead-contacts-page .lc-actions .js-lc-more:hover,
        .lead-contacts-page .lc-more.open > .js-lc-more { background:#eeeeee; border-color:#bdbdbd; color:#424242; box-shadow:0 1px 3px rgba(97,97,97,.12); }
        .lead-contacts-page .lc-more { position:relative; display:inline-flex; }
        .lead-contacts-page .lc-more-menu {
            display:none; position:fixed; z-index:1080;
            min-width:188px; padding:.35rem; border:1px solid var(--lc-border); border-radius:10px;
            background:#fff; box-shadow:0 10px 28px rgba(15,23,42,.14);
        }
        .lead-contacts-page .lc-more.open .lc-more-menu { display:block; }
        .lead-contacts-page .lc-more-menu a,
        .lead-contacts-page .lc-more-menu button,
        .lead-contacts-page .lc-more-menu .is-disabled {
            display:flex; width:100%; align-items:center; gap:.55rem; border:0; background:transparent;
            padding:.48rem .65rem; border-radius:8px; color:#374151; font-size:.84rem; font-weight:600;
            text-align:left; text-decoration:none; line-height:1.2;
        }
        .lead-contacts-page .lc-more-menu a:hover,
        .lead-contacts-page .lc-more-menu button:hover { background:#f8fafc; color:#111827; }
        .lead-contacts-page .lc-more-menu i { width:16px; text-align:center; color:#6b7280; }
        .lead-contacts-page .lc-more-menu .js-lc-whatsapp i { color:#16a34a; }
        .lead-contacts-page .lc-more-menu .js-lc-whatsapp:hover { background:#ecfdf5; color:#166534; }
        .lead-contacts-page .lc-more-menu .is-disabled { color:#9ca3af; cursor:not-allowed; }
        .lead-contacts-page .lc-more-menu .is-disabled i { color:#cbd5e1; }
        .lead-contacts-page .lc-more-menu button.text-danger,
        .lead-contacts-page .lc-more-menu button.text-danger i { color:#e11d48; }
        .lead-contacts-page .lc-more-menu button.text-danger:hover { background:#fff1f2; }

        .lead-contacts-page .lc-table-footer {
            display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap;
            gap:.85rem; padding:.9rem 1.1rem; border-top:1px solid var(--lc-border); background:#fff;
        }
        .lead-contacts-page .lc-footer-info { color:#6b7280; font-size:.86rem; }
        .lead-contacts-page .lc-footer-right { display:flex; align-items:center; gap:.85rem; flex-wrap:wrap; }
        .lead-contacts-page .lc-per-page {
            display:inline-flex; align-items:center; gap:.45rem; color:#6b7280; font-size:.84rem;
        }
        .lead-contacts-page .lc-per-page select {
            height:34px; border:1px solid #e5e7eb; border-radius:8px; padding:0 .5rem; background:#fff; color:#374151;
        }
        .lead-contacts-page .lc-pagination { display:flex; gap:.3rem; align-items:center; }
        .lead-contacts-page .lc-page-btn {
            min-width:34px; height:34px; padding:0 .55rem; border:1px solid #e5e7eb;
            border-radius:8px; background:#fff; color:#4b5563; font-size:.84rem;
            display:inline-flex; align-items:center; justify-content:center;
        }
        .lead-contacts-page .lc-page-btn.active { background:var(--lc-red); border-color:var(--lc-red); color:#fff; }
        .lead-contacts-page .lc-page-btn:disabled { opacity:.4; cursor:not-allowed; }

        .lc-preview a { display:inline-block; margin-top:4px; }
        .lc-preview img { max-height:48px; border-radius:4px; border:1px solid #dee2e6; }
        .lc-section-label {
            font-size:.8rem; font-weight:700; text-transform:uppercase; letter-spacing:.06em;
            color:#6c757d; margin:1rem 0 .5rem; padding-bottom:.35rem; border-bottom:1px solid #eef1f4;
        }

        /* Contact & family modal.
           Confirm-tour stacking moves this modal onto body, outside .lead-contacts-page,
           so page-level custom properties do not inherit. Define them on the modal itself. */
        #lcFamilyModal {
            --lc-red:#e11d2e; --lc-border:#e8eaed; --lc-muted:#6b7280; --lc-text:#111827;
        }
        #lcFamilyModal .modal-dialog { max-width:980px; }
        #lcFamilyModal.modal { overflow-y: auto; }
        #ctTravellerModal.lc-family-guest-modal { z-index: 1090; }
        #ctTravellerModal.lc-family-guest-modal .modal-dialog { max-width: 680px; }
        #ctTravellerModal.lc-family-guest-modal .modal-content {
            border: 0; border-radius: 16px; overflow: hidden;
            box-shadow: 0 18px 40px rgba(15, 23, 42, .22);
        }
        #ctTravellerModal.lc-family-guest-modal .modal-header {
            display: flex; align-items: center; gap: .55rem;
            background: linear-gradient(90deg, #c8102e 0%, #e11d2e 55%, #ef3346 100%);
            border: 0; padding: .75rem 1.05rem;
        }
        #ctTravellerModal.lc-family-guest-modal .lc-fm-head-icon {
            width: 28px; height: 28px; border-radius: 8px; color: #fff;
            display: inline-flex; align-items: center; justify-content: center; font-size: 1rem;
        }
        #ctTravellerModal.lc-family-guest-modal .modal-title {
            color: #fff; font-size: 1.15rem; font-weight: 700; margin: 0; min-width: 0;
        }
        #ctTravellerModal.lc-family-guest-modal .modal-header .close {
            color: #fff; opacity: 1; text-shadow: none; font-size: 1.5rem; margin: 0; padding: 0; line-height: 1;
        }
        #ctTravellerModal.lc-family-guest-modal .modal-body {
            max-height: calc(100vh - 180px); overflow-y: auto; padding: 1rem 1.1rem .4rem; background: #fff;
        }
        #ctTravellerModal.lc-family-guest-modal #ctScanBox,
        #ctTravellerModal.lc-family-guest-modal #ctScanStatus { display: none !important; }
        #ctTravellerModal.lc-family-guest-modal .lc-fm-scan-actions {
            display: flex; align-items: center; gap: .4rem; flex: 0 0 auto; margin-left: auto;
        }
        #ctTravellerModal.lc-family-guest-modal .ct-scan-hint {
            width: 118px; flex: 0 0 118px; height: 32px; border: 0; border-radius: 8px;
            background: #fff; color: #111827; font-size: .75rem; padding: 0 .45rem;
        }
        #ctTravellerModal.lc-family-guest-modal .ct-scan-drop { display: none; }
        #ctTravellerModal.lc-family-guest-modal .lc-fm-upload {
            height: 32px; border: 0; border-radius: 8px; padding: 0 .7rem;
            background: #6d28d9; color: #fff; font-size: .76rem; font-weight: 700;
            display: inline-flex; align-items: center; gap: .3rem; white-space: nowrap;
        }
        #ctTravellerModal.lc-family-guest-modal .lc-fm-upload:hover { background: #5b21b6; color: #fff; }
        #ctTravellerModal.lc-family-guest-modal .lc-fm-section { margin-bottom: .95rem; }
        #ctTravellerModal.lc-family-guest-modal .lc-fm-section-title {
            display: flex; align-items: center; gap: .45rem; margin: 0 0 .65rem;
            color: #111827; font-size: .95rem; font-weight: 700;
        }
        #ctTravellerModal.lc-family-guest-modal .lc-fm-section-title i { color: #e11d2e; width: 16px; text-align: center; }
        #ctTravellerModal.lc-family-guest-modal .lc-fm-grid { display: grid; gap: .7rem .75rem; margin-bottom: .7rem; }
        #ctTravellerModal.lc-family-guest-modal .lc-fm-grid-2 { grid-template-columns: 1fr 1fr; }
        #ctTravellerModal.lc-family-guest-modal .lc-fm-grid-3 { grid-template-columns: 1.3fr .85fr .85fr; }
        #ctTravellerModal.lc-family-guest-modal .lc-fm-grid-4 { grid-template-columns: 1.2fr .75fr .9fr 1.05fr; }
        #ctTravellerModal.lc-family-guest-modal .lc-fm-grid-4eq { grid-template-columns: repeat(4, 1fr); }
        #ctTravellerModal.lc-family-guest-modal .form-group {
            margin-bottom: 0; width: 100%; max-width: none; flex: none;
            padding-left: 0; padding-right: 0;
        }
        #ctTravellerModal.lc-family-guest-modal .ct-label,
        #ctTravellerModal.lc-family-guest-modal label {
            display: block; margin: 0 0 .28rem; color: #111827; font-size: .78rem; font-weight: 700;
            white-space: nowrap;
        }
        #ctTravellerModal.lc-family-guest-modal .form-control { width: 100%; }
        #ctTravellerModal.lc-family-guest-modal .form-control {
            height: 38px; border-radius: 8px; border-color: #e5e7eb; font-size: .86rem; color: #111827;
            box-shadow: none;
        }
        #ctTravellerModal.lc-family-guest-modal .form-control:focus {
            border-color: #fca5a5; box-shadow: 0 0 0 .12rem rgba(225, 29, 46, .12);
        }
        #ctTravellerModal.lc-family-guest-modal .form-control.ct-scan-hint { height: 34px; }
        #ctTravellerModal.lc-family-guest-modal .lc-fm-field-icon { position: relative; }
        #ctTravellerModal.lc-family-guest-modal .lc-fm-field-icon > i {
            position: absolute; left: 12px; top: 50%; transform: translateY(-50%);
            color: #9ca3af; font-size: .8rem; pointer-events: none;
        }
        #ctTravellerModal.lc-family-guest-modal .lc-fm-field-icon .form-control { padding-left: 2.05rem; }
        #ctTravellerModal.lc-family-guest-modal .lc-fm-date { position: relative; }
        #ctTravellerModal.lc-family-guest-modal .lc-fm-date-native {
            position: absolute; inset: 0; width: 100%; height: 38px; opacity: 0; pointer-events: none;
        }
        #ctTravellerModal.lc-family-guest-modal .lc-fm-date-native.is-picking {
            opacity: 1; pointer-events: auto; z-index: 2;
        }
        #ctTravellerModal.lc-family-guest-modal .lc-fm-date-text { padding-right: 2.1rem; }
        #ctTravellerModal.lc-family-guest-modal .lc-fm-date-btn {
            position: absolute; right: 10px; top: 50%; transform: translateY(-50%);
            border: 0; background: transparent; color: #6b7280; padding: 0; line-height: 1;
        }
        #ctTravellerModal.lc-family-guest-modal .ct-scan-verify label {
            display: flex; align-items: flex-start; gap: .5rem;
            margin: 0; white-space: normal;
        }
        #ctTravellerModal.lc-family-guest-modal .ct-scan-verify input {
            margin: .15rem 0 0; flex: 0 0 auto;
        }
        #ctTravellerModal.lc-family-guest-modal .modal-footer {
            border-top: 1px solid #f1f5f9; padding: .8rem 1.1rem 1rem; background: #fff;
        }
        #ctTravellerModal.lc-family-guest-modal .modal-footer .btn {
            min-width: 108px; height: 38px; border-radius: 8px; font-weight: 700;
        }
        #ctTravellerModal.lc-family-guest-modal .modal-footer .btn-outline-secondary {
            background: #fff; border-color: #d1d5db; color: #111827;
        }
        #ctTravellerModal.lc-family-guest-modal #ctTravellerSaveBtn {
            background: #e11d2e; border-color: #e11d2e; color: #fff;
        }
        #ctTravellerModal.lc-family-guest-modal #ctTravellerSaveBtn:hover { background: #c81a28; border-color: #c81a28; }
        @media (max-width: 640px) {
            #ctTravellerModal.lc-family-guest-modal .ct-scan-head { flex-wrap: wrap; }
            #ctTravellerModal.lc-family-guest-modal .lc-fm-grid-2,
            #ctTravellerModal.lc-family-guest-modal .lc-fm-grid-3,
            #ctTravellerModal.lc-family-guest-modal .lc-fm-grid-4,
            #ctTravellerModal.lc-family-guest-modal .lc-fm-grid-4eq { grid-template-columns: 1fr; }
        }
        #lcFamilyModal .modal-content {
            border:0; border-radius:20px; overflow:hidden;
            box-shadow:0 20px 50px rgba(15,23,42,.18);
        }
        #lcFamilyModal .modal-content::before {
            background: linear-gradient(90deg, #e11d2e 0%, #ef4444 50%, #f87171 100%);
        }
        #lcFamilyModal .modal-header {
            display:flex; align-items:flex-start; gap:.85rem;
            border:0; padding:1.25rem 1.35rem 0.85rem; background:#fff;
        }
        #lcFamilyModal .lc-modal-brand-icon {
            width:46px; height:46px; flex:0 0 46px; border-radius:50%;
            display:inline-flex; align-items:center; justify-content:center;
            background:#e11d2e; color:#fff; font-size:1.1rem;
            box-shadow:0 6px 16px rgba(225,29,46,.28);
        }
        #lcFamilyModal .lc-modal-brand-icon i { color:#fff; opacity:1; }
        #lcFamilyModal .lc-modal-head-text { flex:1 1 auto; min-width:0; padding-top:.1rem; }
        #lcFamilyModal .lc-modal-title {
            margin:0; color:#111827; font-size:1.35rem; font-weight:700; line-height:1.25;
        }
        #lcFamilyModal .lc-modal-subtitle {
            margin:.2rem 0 0; color:#6b7280; font-size:.9rem;
        }
        #lcFamilyModal .modal-header .close {
            margin:0; padding:.25rem; opacity:.55; font-size:1.5rem; line-height:1;
        }
        #lcFamilyModal .modal-header .close:hover { opacity:.9; }
        #lcFamilyModal .modal-body { padding:0.85rem 1.35rem 1.1rem; }
        #lcFamilyModal .lc-primary-card {
            position:relative; overflow:hidden;
            display:flex; align-items:center; gap:1rem; flex-wrap:wrap;
            padding:1.15rem 1.2rem; margin-bottom:1.25rem;
            border:1px solid #fecaca; border-radius:16px;
            background:linear-gradient(120deg, #fff1f2 0%, #ffe4e6 55%, #fff5f5 100%);
        }
        #lcFamilyModal .lc-primary-card::after {
            content:""; position:absolute; right:-30px; top:-40px; width:180px; height:180px;
            border-radius:50%; background:radial-gradient(circle, rgba(248,113,113,.22), transparent 70%);
            pointer-events:none;
        }
        #lcFamilyModal .lc-primary-card::before {
            content:""; position:absolute; right:40px; bottom:-50px; width:140px; height:140px;
            border-radius:50%; background:radial-gradient(circle, rgba(239,68,68,.12), transparent 70%);
            pointer-events:none;
        }
        #lcFamilyModal .lc-primary-avatar {
            position: relative; z-index: 1;
            width: 64px; height: 64px; flex: 0 0 64px; border-radius: 50%;
            display: inline-flex; align-items: center; justify-content: center;
            background: #e11d2e; color: #fff; font-size: 1.25rem; font-weight: 700;
            box-shadow: 0 6px 16px rgba(225,29,46,.3);
            overflow: hidden;
            border: 0; padding: 0;
        }
        #lcFamilyModal .lc-primary-avatar.has-photo {
            cursor: pointer;
        }
        #lcFamilyModal .lc-primary-avatar.has-photo:hover {
            box-shadow: 0 0 0 3px #fff, 0 0 0 5px rgba(225, 29, 46, .35), 0 6px 16px rgba(225,29,46,.3);
        }
        #lcFamilyModal .lc-primary-avatar img {
            width: 100%; height: 100%; object-fit: cover; display: block;
            pointer-events: none;
        }
        #lcFamilyModal .lc-primary-meta { position:relative; z-index:1; flex:1 1 220px; min-width:0; }
        #lcFamilyModal .lc-primary-badge {
            display:inline-flex; align-items:center; gap:.35rem;
            padding:.22rem .6rem; margin-bottom:.4rem; border-radius:999px;
            background:#fecaca; color:#b91c1c; font-size:.72rem; font-weight:700;
        }
        #lcFamilyModal .lc-primary-name {
            display:inline-flex; align-items:center; gap:.4rem;
            margin:0 0 .4rem; color:#111827; font-size:1.25rem; font-weight:700; line-height:1.25;
        }
        #lcFamilyModal .lc-primary-name .lc-verified {
            width:18px; height:18px; border-radius:50%; display:inline-flex;
            align-items:center; justify-content:center; background:#e11d2e; color:#fff; font-size:.65rem;
        }
        #lcFamilyModal .lc-primary-details {
            display:flex; flex-wrap:wrap; gap:.4rem 1rem; color:#4b5563; font-size:.9rem;
        }
        #lcFamilyModal .lc-primary-details span { display:inline-flex; align-items:center; gap:.4rem; }
        #lcFamilyModal .lc-primary-details i { color:#e11d2e; width:14px; text-align:center; }
        #lcFamilyModal .lc-primary-actions { position:relative; z-index:1; display:flex; gap:.4rem; margin-left:auto; }
        #lcFamilyModal .lc-primary-actions .btn {
            border-color:#fca5a5; color:#e11d2e; background:#fff; font-weight:600; border-radius:10px;
        }
        #lcFamilyModal .lc-primary-actions .btn:hover { background:#fff1f2; color:#b91c1c; border-color:#f87171; }
        #lcFamilyModal .lc-members-hd {
            display:flex; align-items:center; justify-content:space-between; gap:.75rem;
            margin-bottom:.7rem;
        }
        #lcFamilyModal .lc-members-hd h6 {
            margin:0; color:#111827; font-size:1rem; font-weight:700;
            display:inline-flex; align-items:center; gap:.45rem;
        }
        #lcFamilyModal .lc-members-hd h6 i { color:#e11d2e; }
        #lcFamilyModal .lc-members-count {
            color:#6b7280; font-size:.85rem; font-weight:600;
        }
        #lcFamilyModal .lc-family-count-badge {
            min-width:22px; height:22px; padding:0 .4rem; border-radius:999px;
            display:inline-flex; align-items:center; justify-content:center;
            background:#e11d2e; color:#fff; font-size:.75rem; font-weight:700; line-height:1;
        }
        #lcFamilyModal .lc-family-add-btn {
            height:36px; padding:0 .9rem; border:0; border-radius:8px;
            background:#e11d2e; color:#fff; font-size:.86rem; font-weight:700;
            display:inline-flex; align-items:center; gap:.35rem; white-space:nowrap;
        }
        #lcFamilyModal .lc-family-add-btn:hover,
        #lcFamilyModal .lc-family-add-btn:focus { background:#c81a28; color:#fff; }
        #lcFamilyModal .lc-member-list { display:block; }
        #lcFamilyModal .lc-member-table-wrap {
            border:1px solid #e5e7eb; border-radius:12px; overflow:auto; background:#fff;
        }
        #lcFamilyModal .lc-member-table {
            width:100%; margin:0; border-collapse:collapse; min-width:680px;
        }
        #lcFamilyModal .lc-member-table th {
            background:#f3f4f6; color:#6b7280; font-size:.78rem; font-weight:700;
            text-align:left; padding:.7rem .85rem; border-bottom:1px solid #e5e7eb; white-space:nowrap;
        }
        #lcFamilyModal .lc-member-table td {
            padding:.72rem .85rem; border-bottom:1px solid #f1f5f9; color:#374151;
            font-size:.88rem; vertical-align:middle; white-space:nowrap;
        }
        #lcFamilyModal .lc-member-table tbody tr:last-child td { border-bottom:0; }
        #lcFamilyModal .lc-member-table tbody tr:hover td { background:#fafafa; }
        #lcFamilyModal .lc-member-namecell {
            display:flex; align-items:center; gap:.65rem; min-width:0;
        }
        #lcFamilyModal .lc-member-avatar {
            width:34px; height:34px; flex:0 0 34px; border-radius:50%;
            display:inline-flex; align-items:center; justify-content:center;
            color:#fff; font-size:.72rem; font-weight:700;
        }
        #lcFamilyModal .lc-member-name { color:#111827; font-size:.9rem; font-weight:700; }
        #lcFamilyModal .lc-member-type {
            display:inline-flex; align-items:center; padding:.15rem .55rem; border-radius:999px;
            font-size:.75rem; font-weight:700; line-height:1.3;
        }
        #lcFamilyModal .lc-member-type.is-adult { background:#dcfce7; color:#15803d; }
        #lcFamilyModal .lc-member-type.is-child { background:#dbeafe; color:#1d4ed8; }
        #lcFamilyModal .lc-member-type.is-infant { background:#fef3c7; color:#b45309; }
        #lcFamilyModal .lc-member-docs {
            border:0; background:transparent; padding:0; color:#2563eb; font-size:.86rem; font-weight:600;
            display:inline-flex; align-items:center; gap:.35rem;
        }
        #lcFamilyModal .lc-member-docs.is-empty { color:#94a3b8; font-weight:600; }
        #lcFamilyModal .lc-member-docs:hover { color:#1d4ed8; text-decoration:underline; }
        #lcFamilyModal .lc-member-actions { display:flex; align-items:center; gap:.55rem; }
        #lcFamilyModal .lc-member-actions .btn {
            width:28px; height:28px; padding:0; border:0; border-radius:6px;
            background:transparent; display:inline-flex; align-items:center; justify-content:center;
            font-size:.92rem;
        }
        #lcFamilyModal .lc-member-actions .js-lc-member-view { color:#6b7280; }
        #lcFamilyModal .lc-member-actions .js-lc-edit-family { color:#f59e0b; }
        #lcFamilyModal .lc-member-actions .js-lc-del-family { color:#ef4444; }
        #lcFamilyModal .lc-member-actions .btn:hover { background:#f8fafc; }
        #lcFamilyModal .lc-member-empty {
            padding:1.2rem; border:1px dashed #fca5a5; border-radius:12px;
            text-align:center; color:#6b7280; background:#fff7f7; font-size:.9rem;
        }
        @media (max-width: 640px) {
            #lcFamilyModal .lc-members-hd { flex-wrap:wrap; }
            #lcFamilyModal .lc-family-add-btn { width:100%; justify-content:center; }
        }
        #lcFamilyModal .lc-pax-add-wrap {
            display:none; margin-top:1.15rem; padding:1rem 1.05rem;
            border:1px solid #fecaca; border-radius:14px; background:#fff7f7;
        }
        #lcFamilyModal .lc-pax-add-wrap.is-open { display:block; }
        #lcFamilyModal .lc-pax-add-title {
            display:flex; align-items:center; gap:.45rem;
            margin:0 0 .75rem; color:#111827; font-size:.95rem; font-weight:700;
        }
        #lcFamilyModal .lc-pax-add-title i {
            width:26px; height:26px; border-radius:7px; display:inline-flex;
            align-items:center; justify-content:center; border:1px dashed #f87171; color:#e11d2e; font-size:.8rem;
        }
        #lcFamilyModal .lc-pax-rows { display:flex; flex-direction:column; gap:.65rem; }
        #lcFamilyModal .lc-pax-row {
            display:grid;
            grid-template-columns:110px 80px minmax(120px,1.2fr) 128px 110px minmax(120px,1fr) auto auto;
            gap:.55rem .55rem; align-items:end;
        }
        #lcFamilyModal .lc-pax-row.is-extra > div > label {
            visibility:hidden; height:0; margin:0; overflow:hidden; padding:0;
        }
        #lcFamilyModal .lc-pax-row label {
            display:block; margin:0 0 .28rem; color:#374151; font-size:.78rem; font-weight:700;
        }
        #lcFamilyModal .lc-pax-row .lc-pax-age {
            margin-left:.35rem; color:#e11d2e; font-weight:600; font-size:.72rem;
        }
        #lcFamilyModal .lc-pax-row .form-control {
            height:38px; padding:.25rem .55rem; font-size:.88rem; border-color:#e5e7eb; border-radius:10px;
        }
        #lcFamilyModal .lc-pax-row .form-control:focus {
            border-color:#fca5a5; box-shadow:0 0 0 .15rem rgba(225,29,46,.12);
        }
        #lcFamilyModal .lc-attach-btn,
        #lcFamilyModal .lc-pax-add-submit {
            width:38px; height:38px; padding:0; display:inline-flex;
            align-items:center; justify-content:center; border-radius:10px; font-size:1.05rem;
        }
        #lcFamilyModal .lc-attach-btn {
            border:1px solid #e5e7eb; background:#fff; color:#6b7280;
        }
        #lcFamilyModal .lc-attach-btn.has-file { border-color:#fca5a5; color:#e11d2e; background:#fff1f2; }
        #lcFamilyModal .lc-pax-add-submit { background:#e11d2e; border-color:#e11d2e; color:#fff; }
        #lcFamilyModal .lc-pax-add-submit i { color:#fff; opacity:1; }
        #lcFamilyModal .lc-pax-add-submit:hover { background:#c81a28; border-color:#c81a28; color:#fff; }
        #lcFamilyModal .lc-pax-add-submit.is-remove {
            background:#fff; border:1px solid #fecaca; color:#e11d48;
        }
        #lcFamilyModal .lc-pax-add-submit.is-remove:hover {
            background:#fef2f2; border-color:#f87171; color:#b91c1c;
        }
        #lcFamilyModal .lc-pax-attach-name {
            grid-column:1 / -1; margin:0; color:#6b7280; font-size:.78rem;
        }
        #lcFamilyModal .lc-pax-err {
            margin:0; color:#dc2626; font-size:.82rem;
        }
        #lcFamilyModal .lc-member-thumbs {
            display:flex; gap:.35rem; flex-wrap:wrap; margin-top:.4rem;
        }
        #lcFamilyModal .lc-member-thumbs a {
            display:inline-block; width:40px; height:40px; border-radius:8px; overflow:hidden;
            border:1px solid #e5e7eb; background:#fff;
        }
        #lcFamilyModal .lc-member-thumbs img {
            width:100%; height:100%; object-fit:cover;
        }
        #lcFamilyModal .lc-member-thumbs .lc-thumb-pdf {
            display:inline-flex; align-items:center; justify-content:center;
            width:40px; height:40px; color:#dc2626; font-size:.8rem; background:#fef2f2;
        }
        #lcFamilyModal .modal-footer.lc-family-footer {
            display:flex; justify-content:center; align-items:center; gap:.75rem; flex-wrap:wrap;
            padding:1rem 1.25rem 1.25rem; border-top:1px solid #f3f4f6; background:#fff;
        }
        #lcFamilyModal .modal-footer.lc-family-footer .btn {
            min-width:160px; height:42px; border-radius:12px; font-weight:600;
        }
        #lcFamilyModal .modal-footer.lc-family-footer .btn-outline-secondary {
            border-color:#d1d5db; color:#111827; background:#fff;
        }
        #lcFamilyModal .modal-footer.lc-family-footer #lcFamilyModalAddBtn,
        #lcFamilyModal .modal-footer.lc-family-footer #lcFamilyModalAddBtn:focus {
            background:#e11d2e; border-color:#e11d2e; color:#fff;
            box-shadow:0 6px 16px rgba(225,29,46,.25);
            opacity:1;
        }
        #lcFamilyModal .modal-footer.lc-family-footer #lcFamilyModalAddBtn i,
        #lcFamilyModal .modal-footer.lc-family-footer #lcFamilyModalAddBtn .lc-footer-btn-label {
            color:#fff; opacity:1;
        }
        #lcFamilyModal .modal-footer.lc-family-footer #lcFamilyModalAddBtn:hover,
        #lcFamilyModal .modal-footer.lc-family-footer #lcFamilyModalAddBtn:focus:hover {
            background:#c81a28; border-color:#c81a28; color:#fff;
        }
        #lcFamilyModal .modal-footer.lc-family-footer #lcFamilyModalAddBtn:disabled {
            background:#e11d2e; border-color:#e11d2e; color:#fff; opacity:.7;
        }

        /* Tour History */
        #lcFamilyModal .lc-tour-history {
            margin-top:1.15rem; padding-top:1rem;
            border-top:1px solid #f1f5f9;
        }
        #lcFamilyModal .lc-tour-hd { margin-bottom:.65rem; }
        #lcFamilyModal .lc-tour-filters {
            display:grid; grid-template-columns:repeat(6, minmax(0,1fr));
            gap:.45rem; margin-bottom:.75rem;
        }
        #lcFamilyModal .lc-tour-filters .form-control {
            border-radius:8px; border-color:#e2e8f0; font-size:.8rem; height:34px;
        }
        #lcFamilyModal .lc-tour-summary {
            display:grid; grid-template-columns:repeat(6, minmax(0,1fr));
            gap:.55rem; margin-bottom:.75rem;
        }
        #lcFamilyModal .lc-tour-card {
            background:#fff; border:1px solid #eef2f7; border-radius:12px;
            padding:.65rem .7rem; min-width:0;
            box-shadow:0 1px 2px rgba(15,23,42,.04);
        }
        #lcFamilyModal .lc-tour-card .k {
            font-size:.68rem; font-weight:600; color:#64748b;
            text-transform:uppercase; letter-spacing:.04em; margin-bottom:.2rem;
        }
        #lcFamilyModal .lc-tour-card .v {
            font-size:1.05rem; font-weight:700; color:#0f172a; line-height:1.2;
        }
        #lcFamilyModal .lc-tour-card.is-out .v { color:#e11d48; }
        #lcFamilyModal .lc-tour-table-wrap {
            border:1px solid #e2e8f0; border-radius:12px; overflow:auto; background:#fff;
        }
        #lcFamilyModal .lc-tour-table {
            width:100%; margin:0; border-collapse:collapse; min-width:980px;
        }
        #lcFamilyModal .lc-tour-table th {
            background:#f8fafc; color:#475569; font-size:.72rem; font-weight:700;
            text-transform:uppercase; letter-spacing:.04em; padding:.55rem .65rem;
            border-bottom:1px solid #e2e8f0; white-space:nowrap;
        }
        #lcFamilyModal .lc-tour-table td {
            padding:.55rem .65rem; font-size:.82rem; color:#1e293b;
            border-bottom:1px solid #f1f5f9; vertical-align:middle;
        }
        #lcFamilyModal .lc-tour-table tr:last-child td { border-bottom:0; }
        #lcFamilyModal .lc-pay-pill {
            display:inline-flex; align-items:center; gap:.3rem;
            font-size:.72rem; font-weight:700; padding:.2rem .5rem; border-radius:999px;
        }
        #lcFamilyModal .lc-pay-pill.is-paid { background:#dcfce7; color:#15803d; }
        #lcFamilyModal .lc-pay-pill.is-partial { background:#ffedd5; color:#c2410c; }
        #lcFamilyModal .lc-pay-pill.is-unpaid { background:#fee2e2; color:#b91c1c; }
        #lcFamilyModal .lc-tour-empty {
            text-align:center; color:#64748b; padding:1.5rem 1rem; font-size:.9rem;
        }
        #lcFamilyModal .lc-tour-pager {
            display:flex; align-items:center; justify-content:flex-end; gap:.35rem;
            margin-top:.65rem;
        }
        #lcFamilyModal .lc-tour-pager .btn {
            min-width:32px; padding:.2rem .55rem; font-size:.78rem; border-radius:8px;
        }
        #lcFamilyModal .js-lc-view-tour {
            border:1px solid #fecaca; color:#e11d48; background:#fff;
            border-radius:8px; font-size:.75rem; font-weight:600; padding:.25rem .55rem;
        }
        #lcFamilyModal .js-lc-view-tour:hover { background:#fff1f2; }
        @media (max-width: 991.98px) {
            #lcFamilyModal .lc-tour-filters,
            #lcFamilyModal .lc-tour-summary { grid-template-columns:repeat(2, minmax(0,1fr)); }
        }
        @media (max-width: 575.98px) {
            #lcFamilyModal .lc-tour-filters,
            #lcFamilyModal .lc-tour-summary { grid-template-columns:1fr; }
        }

        /* Add / Edit Contact modal */
        #lcProfileModal .lc-profile-dialog {
            max-width: 760px; width: calc(100% - 1.5rem); margin: 1rem auto;
        }
        #lcProfileModal .lc-profile-content {
            border: 0; border-radius: 18px; overflow: hidden;
            box-shadow: 0 22px 60px rgba(15,23,42,.28);
            max-height: calc(100vh - 2rem); display: flex; flex-direction: column;
            font-family: inherit;
        }
        #lcProfileModal #lcProfileForm {
            min-height: 0; display: flex; flex: 1 1 auto; flex-direction: column;
        }
        #lcProfileModal .lc-profile-header {
            display: flex; align-items: center; justify-content: space-between; gap: .85rem;
            padding: .95rem 1.15rem .85rem;
            background: linear-gradient(90deg, #c4122a 0%, #e31b32 48%, #f03a45 100%);
            border-bottom: 0; color: #fff;
        }
        #lcProfileModal .lc-profile-head-main {
            display: flex; align-items: center; gap: .75rem; min-width: 0;
        }
        #lcProfileModal .lc-profile-head-icon {
            width: 42px; height: 42px; border-radius: 10px; flex: 0 0 42px;
            display: inline-flex; align-items: center; justify-content: center;
            background: rgba(255,255,255,.16); color: #fff; font-size: 1.05rem;
            box-shadow: inset 0 0 0 1px rgba(255,255,255,.12);
        }
        #lcProfileModal .lc-profile-header .modal-title {
            color: #fff; font-size: 1.2rem; font-weight: 700; letter-spacing: .01em; line-height: 1.2;
        }
        #lcProfileModal .lc-profile-head-sub {
            margin: .15rem 0 0; color: rgba(255,255,255,.86); font-size: .74rem; font-weight: 500;
        }
        #lcProfileModal .lc-profile-head-actions {
            display: flex; align-items: center; gap: .65rem; flex: 0 0 auto;
        }
        #lcProfileModal .lc-ai-launch {
            display: inline-flex; flex-direction: column; align-items: flex-end; gap: .2rem;
            border: 0; background: transparent; padding: 0; cursor: pointer;
            outline: none; box-shadow: none;
        }
        #lcProfileModal .lc-ai-launch:focus,
        #lcProfileModal .lc-ai-launch:focus-visible,
        #lcProfileModal .lc-ai-launch:active {
            outline: none; box-shadow: none; border: 0;
        }
        #lcProfileModal .lc-ai-launch-btn {
            display: inline-flex; align-items: center; gap: .4rem;
            background: #fff; color: #1f2937; border-radius: 999px;
            padding: .38rem .7rem .38rem .55rem; font-size: .78rem; font-weight: 700;
            box-shadow: 0 6px 16px rgba(127, 16, 32, .18); line-height: 1;
        }
        #lcProfileModal .lc-ai-launch-btn svg { width: 14px; height: 14px; color: #7c3aed; }
        #lcProfileModal .lc-ai-badge {
            display: inline-flex; align-items: center; justify-content: center;
            min-width: 22px; height: 16px; padding: 0 .28rem; border-radius: 999px;
            background: #7c3aed; color: #fff; font-size: .62rem; font-weight: 800; letter-spacing: .04em;
        }
        #lcProfileModal .lc-ai-launch-hint {
            color: rgba(255,255,255,.88); font-size: .64rem; font-weight: 500; white-space: nowrap;
        }
        #lcProfileModal .lc-ai-launch.is-busy { cursor: wait; }
        #lcProfileModal .lc-ai-launch-hint.is-error { color: #fff; font-weight: 700; }
        #lcProfileModal .lc-profile-header .close {
            padding: 0; margin: 0; width: 28px; height: 28px;
            font-size: 1.45rem; font-weight: 400; color: #fff; opacity: .95;
            text-shadow: none; line-height: 1;
        }
        #lcProfileModal .lc-profile-header .close:hover { color: #fff; opacity: 1; }
        #lcProfileModal .lc-profile-body {
            min-height: 0; flex: 1 1 auto; overflow-y: auto;
            padding: 1.05rem 1.2rem .4rem; background: #fff;
        }
        #lcProfileModal .lc-field label,
        #lcProfileModal .lc-profile-photo-label {
            display: block; margin: 0 0 .38rem; color: #1e3a5f;
            font-size: .84rem; font-weight: 700;
        }
        #lcProfileModal .lc-req { color: #e11d2e; }
        #lcProfileModal .lc-field-grid {
            display: grid; grid-template-columns: 1fr 1fr; gap: .85rem 1rem;
        }
        #lcProfileModal .lc-input-wrap { position: relative; }
        #lcProfileModal .lc-profile-body .form-control {
            height: 42px; border: 1px solid #e5e7eb; border-radius: 10px;
            color: #0f172a; font-size: .9rem; line-height: 1.25; box-shadow: none; background: #fff;
            padding: .45rem .8rem;
        }
        #lcProfileModal .lc-profile-body .lc-input-icon > .form-control {
            padding-top: 0 !important;
            padding-bottom: 0 !important;
            padding-left: 2.4rem !important;
            padding-right: .8rem !important;
        }
        #lcProfileModal .lc-input-icon > i {
            position: absolute; left: .85rem; top: 50%;
            width: 1rem; height: 1rem; margin: 0;
            display: inline-flex; align-items: center; justify-content: center;
            transform: translateY(-50%);
            color: #94a3b8; font-size: .82rem; line-height: 1;
            pointer-events: none; z-index: 2;
        }
        #lcProfileModal .lc-input-icon > i.lc-dob-icon {
            pointer-events: auto; cursor: pointer;
        }
        #lcProfileModal .lc-profile-body select.form-control {
            appearance: none; -webkit-appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath fill='%2394a3b8' d='M1.4.6 6 5.2 10.6.6 12 2 6 8 0 2z'/%3E%3C/svg%3E");
            background-repeat: no-repeat; background-position: right .85rem center; padding-right: 2rem;
        }
        #lcProfileModal .lc-profile-body .form-control::placeholder { color: #b0b7c3; }
        #lcProfileModal .lc-profile-body .form-control:focus {
            border-color: #f0a3ab; box-shadow: 0 0 0 3px rgba(227, 27, 50, .12);
        }
        #lcProfileModal .lc-profile-photo-row {
            display: flex; align-items: center; gap: .9rem;
            margin-bottom: 1.05rem; padding: .75rem .9rem;
            border: 1px solid #eef2f6; border-radius: 14px; background: #f7f8fa;
        }
        #lcProfileModal .lc-profile-photo-preview {
            width: 58px; height: 58px; border-radius: 50%; overflow: hidden; flex: 0 0 58px;
            background: #e8edf3; display: flex; align-items: center; justify-content: center;
            border: 2px solid #fff; box-shadow: 0 1px 4px rgba(15, 23, 42, .1);
        }
        #lcProfileModal .lc-profile-photo-preview img.lc-profile-photo-img {
            width: 100%; height: 100%; object-fit: cover; display: block;
        }
        #lcProfileModal .lc-profile-photo-placeholder { color: #94a3b8; font-size: 1.35rem; }
        #lcProfileModal .lc-profile-photo-meta { min-width: 0; flex: 1 1 auto; }
        #lcProfileModal .lc-profile-photo-label { margin-bottom: .15rem; }
        #lcProfileModal .lc-profile-photo-help {
            margin: 0; color: #94a3b8; font-size: .74rem; font-weight: 500;
        }
        #lcProfileModal .lc-profile-photo-actions {
            display: flex; flex-wrap: wrap; align-items: center; justify-content: flex-end; gap: .4rem;
        }
        #lcProfileModal .lc-profile-photo-btn {
            display: inline-flex; align-items: center; gap: .4rem; cursor: pointer;
            height: 36px; padding: 0 .85rem; border: 1px solid #e5e7eb; border-radius: 10px;
            background: #fff; color: #334155; font-size: .82rem; font-weight: 600;
        }
        #lcProfileModal .lc-profile-photo-btn:hover { background: #fff; border-color: #d1d5db; }
        #lcProfileModal .lc-profile-photo-clear {
            border: 0; background: transparent; color: #e11d2e; font-size: .78rem; font-weight: 600; padding: 0 .2rem;
        }
        #lcProfileModal .lc-mobile-row {
            display: flex; align-items: center; gap: .45rem;
        }
        #lcProfileModal .lc-mobile-row + .lc-mobile-row { margin-top: .45rem; }
        #lcProfileModal .lc-mobile-row .lc-input-wrap { flex: 1 1 auto; min-width: 0; }
        #lcProfileModal .lc-btn-contact-action {
            width: 42px; height: 42px; padding: 0; flex: 0 0 42px;
            display: inline-flex; align-items: center; justify-content: center;
            border: 0; border-radius: 10px; background: #e11d2e; color: #fff; font-size: .95rem;
        }
        #lcProfileModal .lc-btn-contact-action:hover { background: #c4122a; color: #fff; }
        #lcProfileModal .lc-btn-contact-action.is-remove { background: #9f1239; }
        #lcProfileModal .lc-city-wrap { position: relative; }
        #lcCitySearchDropdown.lc-city-dropdown {
            position: fixed; z-index: 3000; left: 0; top: 0;
            background: #fff; border: 1px solid #e5e7eb; border-radius: 10px;
            max-height: 220px; overflow-y: auto; display: none;
            box-shadow: 0 12px 28px rgba(15,23,42,.16);
        }
        #lcCitySearchDropdown.lc-city-dropdown .item {
            padding: .55rem .8rem; cursor: pointer; font-size: .86rem; color: #334155;
            line-height: 1.35;
        }
        #lcCitySearchDropdown.lc-city-dropdown .item:hover,
        #lcCitySearchDropdown.lc-city-dropdown .item.is-active { background: #f8fafc; }
        .ui-datepicker.lc-dob-datepicker {
            position: fixed !important;
            z-index: 3000 !important; width: 17.2em; padding: .45rem;
            border: 1px solid #e5e7eb; border-radius: 12px;
            box-shadow: 0 12px 28px rgba(15,23,42,.16); background: #fff;
            font-size: .84rem;
        }
        .ui-datepicker.lc-dob-datepicker .ui-datepicker-header {
            background: #fff; border: 0; color: #1e3a5f; font-weight: 700;
        }
        .ui-datepicker.lc-dob-datepicker .ui-datepicker-title select {
            margin: 0 .15rem; border: 1px solid #e5e7eb; border-radius: 6px;
            height: 26px; font-size: .78rem;
        }
        .ui-datepicker.lc-dob-datepicker td a,
        .ui-datepicker.lc-dob-datepicker td span {
            text-align: center; border-radius: 6px; border: 0;
        }
        .ui-datepicker.lc-dob-datepicker .ui-state-active,
        .ui-datepicker.lc-dob-datepicker .ui-state-highlight {
            background: #e11d2e; color: #fff;
        }
        .ui-datepicker.lc-dob-datepicker .ui-datepicker-buttonpane button {
            border: 0; background: #f8fafc; border-radius: 6px; font-weight: 600;
        }
        #lcProfileModal .lc-profile-footer {
            display: flex; justify-content: flex-end; align-items: center; gap: .55rem;
            padding: .9rem 1.2rem 1.1rem; border-top: 1px solid #eef2f6; background: #fff;
        }
        #lcProfileModal .lc-btn-save {
            min-width: 132px; height: 40px; padding: 0 1rem; border: 0; border-radius: 10px;
            background: #d3122b; color: #fff; font-weight: 700; font-size: .9rem;
            display: inline-flex; align-items: center; justify-content: center; gap: .4rem;
        }
        #lcProfileModal .lc-btn-save:hover { background: #b91024; color: #fff; }
        #lcProfileModal .lc-btn-save:disabled { opacity: .7; }
        #lcProfileModal .lc-btn-cancel {
            min-width: 92px; height: 40px; padding: 0 1rem; border-radius: 10px;
            background: #fff; border: 1px solid #e5e7eb; color: #334155; font-weight: 600; font-size: .9rem;
        }
        #lcProfileModal .lc-btn-cancel:hover { background: #f8fafc; }
        @media (max-width: 767.98px) {
            #lcProfileModal .lc-profile-dialog { width: calc(100% - 1rem); margin: .5rem auto; }
            #lcProfileModal .lc-profile-header { align-items: flex-start; flex-wrap: wrap; }
            #lcProfileModal .lc-profile-head-actions { width: 100%; justify-content: flex-end; }
            #lcProfileModal .lc-ai-launch-hint { white-space: normal; text-align: right; }
            #lcProfileModal .lc-field-grid { grid-template-columns: 1fr; }
            #lcProfileModal .lc-profile-photo-row { flex-wrap: wrap; }
            #lcProfileModal .lc-profile-photo-actions { width: 100%; justify-content: flex-start; }
        }

        /* Attachments modal */
        #lcAttachModal .lc-attach-grid {
            display:grid; grid-template-columns:repeat(auto-fill,minmax(160px,1fr)); gap:.75rem;
        }
        #lcAttachModal .lc-attach-tile {
            position:relative; border:1px solid #e5e7eb; border-radius:10px; background:#fafafa;
            min-height:160px; display:flex; flex-direction:column; overflow:hidden;
        }
        #lcAttachModal .lc-attach-tile-preview {
            flex:1; display:flex; align-items:center; justify-content:center;
            min-height:110px; background:#fff; padding:.4rem; cursor:pointer;
        }
        #lcAttachModal .lc-attach-tile-preview img {
            max-width:100%; max-height:120px; object-fit:contain; border-radius:4px;
        }
        #lcAttachModal .lc-attach-tile-preview .lc-pdf-box {
            text-align:center; color:#dc2626; font-size:.85rem; font-weight:600;
            word-break:break-word; padding:0 .35rem;
        }
        #lcAttachModal .lc-attach-tile-meta {
            padding:.45rem .5rem; border-top:1px solid #eef2f7; color:#4b5563; font-size:.75rem;
            display:flex; flex-direction:column; gap:.4rem;
        }
        #lcAttachModal .lc-attach-file-name {
            display:block; color:#111827; font-weight:600; font-size:.78rem; line-height:1.25;
            white-space:nowrap; overflow:hidden; text-overflow:ellipsis; max-width:100%;
        }
        #lcAttachModal .lc-attach-actions {
            display:flex; align-items:center; justify-content:flex-end; gap:.3rem;
        }
        #lcAttachModal .lc-attach-actions .btn {
            width:30px; height:30px; padding:0; display:inline-flex; align-items:center; justify-content:center;
            border-radius:8px; border:1px solid #e5e7eb; background:#fff; color:#4b5563; font-size:.82rem;
        }
        #lcAttachModal .lc-attach-actions .btn:hover { background:#f9fafb; color:#111827; border-color:#d1d5db; }
        #lcAttachModal .lc-attach-actions .js-lc-attach-download:hover { color:#2563eb; border-color:#93c5fd; background:#eff6ff; }
        #lcAttachModal .lc-attach-actions .js-lc-attach-edit:hover { color:#d97706; border-color:#fcd34d; background:#fffbeb; }
        #lcAttachModal .lc-attach-actions .js-lc-attach-delete:hover,
        #lcAttachModal .lc-attach-actions .js-lc-remove-pending:hover {
            color:#dc2626; border-color:#fecaca; background:#fef2f2;
        }
        #lcAttachModal .lc-attach-empty {
            grid-column:1 / -1; text-align:center; color:#6b7280; padding:1.5rem;
            border:1px dashed #d1d5db; border-radius:10px; background:#fafafa;
        }
        #lcAttachModal .lc-attach-add-zone {
            margin-top:1rem; padding:1rem; border:1px dashed #93c5fd; border-radius:10px;
            background:#eff6ff; text-align:center;
        }
        #lcAttachModal .lc-attach-add-zone p { margin:0 0 .65rem; color:#1e40af; font-size:.9rem; }

        /* Attachment viewer */
        #lcAttachViewerModal .modal-dialog { max-width:920px; }
        #lcAttachViewerModal .lc-viewer-toolbar {
            display:flex; align-items:center; justify-content:space-between; gap:.75rem; flex-wrap:wrap;
            margin-bottom:.85rem;
        }
        #lcAttachViewerModal .lc-viewer-filename {
            font-weight:700; color:#111827; font-size:.95rem; word-break:break-all;
        }
        #lcAttachViewerModal .lc-viewer-frame {
            min-height:420px; max-height:70vh; border:1px solid #e5e7eb; border-radius:12px;
            background:#111827; display:flex; align-items:center; justify-content:center; overflow:auto;
        }
        #lcAttachViewerModal .lc-viewer-frame img {
            max-width:100%; max-height:68vh; object-fit:contain;
        }
        #lcAttachViewerModal .lc-viewer-frame iframe {
            width:100%; height:68vh; border:0; background:#fff;
        }
        #lcAttachViewerModal .lc-viewer-pdf-fallback {
            color:#fff; text-align:center; padding:2rem;
        }
        @media (max-width:991.98px) {
            #lcFamilyModal .lc-pax-row {
                grid-template-columns:1fr 1fr;
            }
            #lcFamilyModal .lc-pax-row .lc-pax-name,
            #lcFamilyModal .lc-pax-row .lc-pax-email,
            #lcFamilyModal .lc-pax-row .lc-pax-dob { grid-column:1 / -1; }
        }
        @media (max-width:575.98px) {
            #lcFamilyModal .lc-pax-row { grid-template-columns:1fr; }
            #lcFamilyModal .lc-primary-actions { margin-left:0; width:100%; }
        }
        @media (max-width:1199.98px) {
            .lead-contacts-page .lc-toolbar-actions { margin-left:0; width:100%; }
        }
        @media (max-width:767.98px) {
            .lead-contacts-page .lc-summary-strip { grid-template-columns:1fr; }
            .lead-contacts-page .lc-summary-item { border-right:0; border-bottom:1px solid var(--lc-border); }
            .lead-contacts-page .lc-filter { flex:1 1 calc(50% - .5rem); }
        }
        @media (max-width:575.98px) {
            #ctTravellerModal.lc-family-guest-modal .modal-header { flex-wrap: wrap; }
            #ctTravellerModal.lc-family-guest-modal .modal-title { flex: 1 1 auto; }
            #ctTravellerModal.lc-family-guest-modal .lc-fm-scan-actions { margin-left: 0; order: 3; width: 100%; }
            #ctTravellerModal.lc-family-guest-modal .ct-scan-hint { flex: 1 1 auto; width: auto; }
            #ctTravellerModal.lc-family-guest-modal .modal-header .close { margin-left: auto; }
        }

        .lead-contacts-page button:focus:not(:focus-visible),
        .lead-contacts-page .btn:focus:not(:focus-visible),
        .lead-contacts-page a.btn:focus:not(:focus-visible),
        .lead-contacts-page button:active,
        .lead-contacts-page .btn:active,
        .lead-contacts-page a.btn:active,
        #ctTravellerModal button:focus:not(:focus-visible),
        #ctTravellerModal .btn:focus:not(:focus-visible),
        #ctTravellerModal button:active,
        #ctTravellerModal .btn:active,
        #lcFamilyModal button:focus:not(:focus-visible),
        #lcFamilyModal .btn:focus:not(:focus-visible),
        #lcFamilyModal button:active,
        #lcFamilyModal .btn:active,
        #lcProfileModal button:focus:not(:focus-visible),
        #lcProfileModal .btn:focus:not(:focus-visible),
        #lcProfileModal button:active,
        #lcProfileModal .btn:active,
        #lcAttachModal button:focus:not(:focus-visible),
        #lcAttachModal .btn:focus:not(:focus-visible),
        #lcAttachModal button:active,
        #lcAttachModal .btn:active,
        #lcAttachViewerModal button:focus:not(:focus-visible),
        #lcAttachViewerModal .btn:focus:not(:focus-visible),
        #lcAttachViewerModal button:active,
        #lcAttachViewerModal .btn:active,
        #confirmTourModal button:focus:not(:focus-visible),
        #confirmTourModal .btn:focus:not(:focus-visible),
        #confirmTourModal button:active,
        #confirmTourModal .btn:active,
        #ctPaxDocsModal button:focus:not(:focus-visible),
        #ctPaxDocsModal .btn:focus:not(:focus-visible),
        #ctPaxDocsModal button:active,
        #ctPaxDocsModal .btn:active {
            outline: none !important;
        }
        .lead-contacts-page button:focus:not(:focus-visible):not(:hover),
        .lead-contacts-page .btn:focus:not(:focus-visible):not(:hover),
        .lead-contacts-page a.btn:focus:not(:focus-visible):not(:hover),
        .lead-contacts-page button:active:not(:hover),
        .lead-contacts-page .btn:active:not(:hover),
        .lead-contacts-page a.btn:active:not(:hover),
        #ctTravellerModal button:focus:not(:focus-visible):not(:hover),
        #ctTravellerModal .btn:focus:not(:focus-visible):not(:hover),
        #ctTravellerModal button:active:not(:hover),
        #ctTravellerModal .btn:active:not(:hover),
        #lcFamilyModal button:focus:not(:focus-visible):not(:hover),
        #lcFamilyModal .btn:focus:not(:focus-visible):not(:hover),
        #lcFamilyModal button:active:not(:hover),
        #lcFamilyModal .btn:active:not(:hover),
        #lcProfileModal button:focus:not(:focus-visible):not(:hover),
        #lcProfileModal .btn:focus:not(:focus-visible):not(:hover),
        #lcProfileModal button:active:not(:hover),
        #lcProfileModal .btn:active:not(:hover),
        #lcAttachModal button:focus:not(:focus-visible):not(:hover),
        #lcAttachModal .btn:focus:not(:focus-visible):not(:hover),
        #lcAttachModal button:active:not(:hover),
        #lcAttachModal .btn:active:not(:hover),
        #lcAttachViewerModal button:focus:not(:focus-visible):not(:hover),
        #lcAttachViewerModal .btn:focus:not(:focus-visible):not(:hover),
        #lcAttachViewerModal button:active:not(:hover),
        #lcAttachViewerModal .btn:active:not(:hover),
        #confirmTourModal button:focus:not(:focus-visible):not(:hover),
        #confirmTourModal .btn:focus:not(:focus-visible):not(:hover),
        #confirmTourModal button:active:not(:hover),
        #confirmTourModal .btn:active:not(:hover),
        #ctPaxDocsModal button:focus:not(:focus-visible):not(:hover),
        #ctPaxDocsModal .btn:focus:not(:focus-visible):not(:hover),
        #ctPaxDocsModal button:active:not(:hover),
        #ctPaxDocsModal .btn:active:not(:hover) {
            box-shadow: none;
        }
        .lead-contacts-page button:focus-visible,
        .lead-contacts-page .btn:focus-visible,
        .lead-contacts-page a.btn:focus-visible,
        #ctTravellerModal button:focus-visible,
        #ctTravellerModal .btn:focus-visible,
        #lcFamilyModal button:focus-visible,
        #lcFamilyModal .btn:focus-visible,
        #lcProfileModal button:focus-visible,
        #lcProfileModal .btn:focus-visible,
        #lcAttachModal button:focus-visible,
        #lcAttachModal .btn:focus-visible,
        #lcAttachViewerModal button:focus-visible,
        #lcAttachViewerModal .btn:focus-visible,
        #confirmTourModal button:focus-visible,
        #confirmTourModal .btn:focus-visible,
        #ctPaxDocsModal button:focus-visible,
        #ctPaxDocsModal .btn:focus-visible {
            outline: 2px solid #2563eb;
            outline-offset: 2px;
        }
    </style>
</head>
<body class="hold-transition sidebar-mini layout-fixed">
    <div class="wrapper lead-contacts-page">
        <?php include 'includes/top-header.php'; ?>
        <?php include 'includes/sidebar.php'; ?>

        <div class="content-wrapper">
            <?php include 'includes/page-header.php'; ?>

            <section class="content">
                <div class="container-fluid">
                    <div class="page-title-row">
                        <div>
                            <h1 class="page-title">Contacts</h1>
                            <p class="page-subtitle">Manage customer profiles, family members and contact information</p>
                        </div>
                        <button type="button" class="btn btn-add-contact" id="lcAddContactBtn">
                            <i class="fas fa-plus"></i> Add Contact
                            <i class="fas fa-chevron-down lc-btn-caret"></i>
                        </button>
                    </div>

                    <div id="lcAlert"></div>

                    <div class="contacts-card">
                        <div class="lc-toolbar">
                            <div class="lc-search">
                                <i class="fas fa-search"></i>
                                <input type="search" class="form-control" id="lcContactSearch" placeholder="Search contacts by name, email or mobile...">
                            </div>
                            <div class="lc-filter">
                                <label for="lcSourceFilter">Source</label>
                                <select class="form-control" id="lcSourceFilter">
                                    <option value="">All Sources</option>
                                    <option value="lead">Lead</option>
                                    <option value="manual">Manual</option>
                                </select>
                            </div>
                            <div class="lc-filter">
                                <label for="lcProfileFilter">Profile Status</label>
                                <select class="form-control" id="lcProfileFilter">
                                    <option value="">All Profiles</option>
                                    <option value="complete">Completed</option>
                                    <option value="pending">Pending</option>
                                </select>
                            </div>
                            <div class="lc-filter">
                                <label for="lcFamilyFilter">Family</label>
                                <select class="form-control" id="lcFamilyFilter">
                                    <option value="">All</option>
                                    <option value="with">With family</option>
                                    <option value="without">No family</option>
                                </select>
                            </div>
                            <div class="lc-filter">
                                <label for="lcDateFilter">Date Range</label>
                                <select class="form-control" id="lcDateFilter">
                                    <option value="">All Time</option>
                                    <option value="7">Last 7 days</option>
                                    <option value="30">Last 30 days</option>
                                    <option value="90">Last 90 days</option>
                                </select>
                            </div>
                            <div class="lc-filter lc-filter-wide">
                                <label for="lcSortFilter">Sort By</label>
                                <select class="form-control" id="lcSortFilter">
                                    <option value="newest">Added On (Newest)</option>
                                    <option value="oldest">Added On (Oldest)</option>
                                    <option value="name_asc">Name (A–Z)</option>
                                    <option value="name_desc">Name (Z–A)</option>
                                    <option value="family_desc">Family (High–Low)</option>
                                    <option value="referrals_desc">Referrals (High–Low)</option>
                                </select>
                            </div>
                            <div class="lc-toolbar-actions">
                                <button type="button" class="lc-export-btn" id="lcExportContacts"><i class="fas fa-upload"></i> Export</button>
                                <button type="button" class="lc-refresh-btn" id="lcRefreshContacts"><i class="fas fa-sync-alt"></i> Refresh</button>
                            </div>
                        </div>

                        <div class="lc-summary-strip">
                            <div class="lc-summary-item"><i class="far fa-address-book"></i><div><div class="lc-summary-label">Total Contacts</div><div class="lc-summary-value" id="lcSumTotal"><?= number_format($contactStats['total']) ?></div></div></div>
                            <div class="lc-summary-item"><i class="fas fa-users"></i><div><div class="lc-summary-label">With Family</div><div class="lc-summary-value" id="lcSumFamily"><?= number_format($contactStats['with_family']) ?></div></div></div>
                            <div class="lc-summary-item"><i class="fas fa-user-shield"></i><div><div class="lc-summary-label">Profiles Completed</div><div class="lc-summary-value" id="lcSumProfiled"><?= number_format($contactStats['profiled']) ?></div></div></div>
                            <div class="lc-summary-item"><i class="far fa-clock"></i><div><div class="lc-summary-label">Recently Added</div><div class="lc-summary-value" id="lcSumRecent"><?= number_format($contactStats['recent']) ?></div></div></div>
                        </div>

                        <div class="table-wrap">
                            <table class="contacts-table" id="contactsTable">
                                <thead>
                                    <tr>
                                        <th class="col-check"><input type="checkbox" class="lc-check" id="lcSelectAll" title="Select all"></th>
                                        <th class="col-id"><span class="lc-th-sort">Contact ID <i class="fas fa-sort"></i></span></th>
                                        <th class="col-contact"><span class="lc-th-sort">Contact <i class="fas fa-sort"></i></span></th>
                                        <th class="col-mobile"><span class="lc-th-sort">Mobile <i class="fas fa-sort"></i></span></th>
                                        <th class="col-source"><span class="lc-th-sort">Source <i class="fas fa-sort"></i></span></th>
                                        <th class="col-family"><span class="lc-th-sort">Family Members <i class="fas fa-sort"></i></span></th>
                                        <th class="col-referrals"><span class="lc-th-sort">Referrals <i class="fas fa-sort"></i></span></th>
                                        <th class="lc-th-num col-tours"><span class="lc-th-sort is-sortable" data-sort="tours" role="button" tabindex="0">Total Tours <i class="fas fa-sort"></i></span></th>
                                        <th class="lc-th-num col-value"><span class="lc-th-sort is-sortable" data-sort="value" role="button" tabindex="0">Total Booking Value <i class="fas fa-sort"></i></span></th>
                                        <th class="lc-th-num col-paid"><span class="lc-th-sort is-sortable" data-sort="paid" role="button" tabindex="0">Total Paid Amount <i class="fas fa-sort"></i></span></th>
                                        <th class="lc-th-num col-outstanding"><span class="lc-th-sort is-sortable" data-sort="outstanding" role="button" tabindex="0">Total Outstanding <i class="fas fa-sort"></i></span></th>
                                        <th class="col-actions">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($contacts)) { ?>
                                        <tr><td colspan="12" class="text-center text-muted py-4">No contacts yet. Add a contact or create a lead in CRM.</td></tr>
                                    <?php } else { ?>
                                        <?php foreach ($contacts as $index => $c) {
                                            $name = trim((string) ($c['customer_name'] ?? ''));
                                            $fc = (int) ($c['family_count'] ?? 0);
                                            $hasProf = !empty($c['has_profile']);
                                            $source = (string) ($c['source'] ?? 'lead');
                                            $refId = (int) ($c['ref_id'] ?? 0);
                                            $phone = (string) ($c['customer_phone'] ?? '');
                                            $email = (string) ($c['customer_email'] ?? '');
                                            $createdAt = (string) ($c['created_at'] ?? '');
                                            $initials = strtoupper(substr(preg_replace('/^(Mr|Mrs|Ms|Master|Miss)\.?\s+/i', '', $name !== '' ? $name : 'C'), 0, 1));
                                            $contactId = 'CT' . str_pad((string) $refId, 5, '0', STR_PAD_LEFT);
                                            $addedOn = $createdAt !== '' ? date('d M Y', strtotime($createdAt)) : '—';
                                            $activity = lcRelativeActivity($createdAt);
                                            $av = $avatarColors[$index % count($avatarColors)];
                                            $waPhone = preg_replace('/\D+/', '', $phone);
                                            if (strlen($waPhone) === 10) {
                                                $waPhone = '91' . $waPhone;
                                            }
                                            $profilePhoto = trim((string) ($c['profile_photo'] ?? ''));
                                            $createdTs = $createdAt !== '' ? (int) strtotime($createdAt) : 0;
                                            $referralCount = (int) ($c['referral_count'] ?? 0);
                                            $tourSummary = $contactTourSummaries[$source . ':' . $refId] ?? tpEmptyContactTourSummary();
                                            $totalTours = (int) ($tourSummary['total_tours'] ?? 0);
                                            $bookingValue = (float) ($tourSummary['total_booking_value'] ?? 0);
                                            $paidAmount = (float) ($tourSummary['total_paid'] ?? 0);
                                            $outstandingAmount = (float) ($tourSummary['total_outstanding'] ?? 0);
                                        ?>
                                            <tr data-source="<?= htmlspecialchars($source, ENT_QUOTES, 'UTF-8') ?>"
                                                data-profile="<?= $hasProf ? 'complete' : 'pending' ?>"
                                                data-family="<?= $fc > 0 ? 'with' : 'without' ?>"
                                                data-family-count="<?= $fc ?>"
                                                data-referral-count="<?= $referralCount ?>"
                                                data-created="<?= $createdTs ?>"
                                                data-added="<?= htmlspecialchars($addedOn, ENT_QUOTES, 'UTF-8') ?>"
                                                data-activity="<?= htmlspecialchars($activity, ENT_QUOTES, 'UTF-8') ?>"
                                                data-tours="<?= $totalTours ?>"
                                                data-booking-value="<?= htmlspecialchars((string) $bookingValue, ENT_QUOTES, 'UTF-8') ?>"
                                                data-paid="<?= htmlspecialchars((string) $paidAmount, ENT_QUOTES, 'UTF-8') ?>"
                                                data-outstanding="<?= htmlspecialchars((string) $outstandingAmount, ENT_QUOTES, 'UTF-8') ?>"
                                                data-name="<?= htmlspecialchars(strtolower($name), ENT_QUOTES, 'UTF-8') ?>"
                                                data-ref-id="<?= $refId ?>"
                                                data-photo="<?= htmlspecialchars($profilePhoto, ENT_QUOTES, 'UTF-8') ?>"
                                                data-search="<?= htmlspecialchars(strtolower($name . ' ' . $phone . ' ' . $email . ' ' . $contactId), ENT_QUOTES, 'UTF-8') ?>">
                                                <td class="col-check"><input type="checkbox" class="lc-check lc-row-check"></td>
                                                <td class="col-id"><span class="lc-contact-id"><?= htmlspecialchars($contactId) ?></span></td>
                                                <td class="col-contact">
                                                    <div class="lc-contact-cell">
                                                        <?php if ($profilePhoto !== '') { ?>
                                                            <button type="button" class="lc-avatar has-photo js-lc-avatar-view" title="View profile photo" data-photo="<?= htmlspecialchars($profilePhoto, ENT_QUOTES, 'UTF-8') ?>" data-name="<?= htmlspecialchars($name !== '' ? $name : 'Profile photo', ENT_QUOTES, 'UTF-8') ?>">
                                                                <img src="<?= htmlspecialchars($profilePhoto, ENT_QUOTES, 'UTF-8') ?>" alt="">
                                                            </button>
                                                        <?php } else { ?>
                                                            <span class="lc-avatar" style="background:<?= $av['bg'] ?>;color:<?= $av['fg'] ?>;"><?= htmlspecialchars($initials) ?></span>
                                                        <?php } ?>
                                                        <div class="lc-contact-meta">
                                                            <div class="lc-contact-name"><?= htmlspecialchars($name !== '' ? $name : '—', ENT_QUOTES, 'UTF-8') ?></div>
                                                            <div class="lc-contact-email"><?= htmlspecialchars($email !== '' ? $email : 'No email', ENT_QUOTES, 'UTF-8') ?></div>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td class="col-mobile"><?= htmlspecialchars($phone !== '' ? $phone : '—', ENT_QUOTES, 'UTF-8') ?></td>
                                                <td class="col-source"><span class="lc-badge source-<?= $source === 'manual' ? 'manual' : 'lead' ?>"><?= $source === 'manual' ? 'Manual' : 'Lead' ?></span></td>
                                                <td class="col-family"><span class="lc-family-count"><i class="fas fa-user-friends"></i><span data-family-count><?= $fc ?></span></span></td>
                                                <td class="col-referrals"><span class="lc-family-count" title="Leads referred by this contact"><i class="fas fa-user-plus"></i><span><?= $referralCount ?></span></span></td>
                                                <td class="lc-td-num col-tours"><span class="lc-tour-metric is-count"><?= $totalTours ?></span></td>
                                                <td class="lc-td-num col-value"><span class="lc-tour-metric is-value"><?= htmlspecialchars(lcInr($bookingValue)) ?></span></td>
                                                <td class="lc-td-num col-paid"><span class="lc-tour-metric is-paid"><?= htmlspecialchars(lcInr($paidAmount)) ?></span></td>
                                                <td class="lc-td-num col-outstanding"><span class="lc-tour-metric is-out"><?= htmlspecialchars(lcInr($outstandingAmount)) ?></span></td>
                                                <td class="col-actions">
                                                    <div class="lc-actions">
                                                        <button type="button" class="btn js-lc-view" title="View"
                                                            data-source="<?= htmlspecialchars($source, ENT_QUOTES, 'UTF-8') ?>"
                                                            data-ref-id="<?= $refId ?>"
                                                            data-name="<?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?>"
                                                            data-phone="<?= htmlspecialchars($phone, ENT_QUOTES, 'UTF-8') ?>"
                                                            data-email="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>">
                                                            <i class="far fa-eye"></i>
                                                        </button>
                                                        <button type="button" class="btn js-lc-edit" title="Edit"
                                                            data-source="<?= htmlspecialchars($source, ENT_QUOTES, 'UTF-8') ?>"
                                                            data-ref-id="<?= $refId ?>"
                                                            data-name="<?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?>"
                                                            data-phone="<?= htmlspecialchars($phone, ENT_QUOTES, 'UTF-8') ?>"
                                                            data-email="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>">
                                                            <i class="fas fa-pen"></i>
                                                        </button>
                                                        <div class="lc-more">
                                                            <button type="button" class="btn js-lc-more" title="More options" aria-label="More options" aria-haspopup="true" aria-expanded="false"><i class="fas fa-ellipsis-v"></i></button>
                                                            <div class="lc-more-menu" role="menu">
                                                                <?php if ($waPhone !== '') { ?>
                                                                <a class="js-lc-whatsapp" role="menuitem" title="WhatsApp" href="https://wa.me/<?= htmlspecialchars($waPhone, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener">
                                                                    <i class="fab fa-whatsapp"></i><span>WhatsApp</span>
                                                                </a>
                                                                <?php } else { ?>
                                                                <span class="is-disabled" title="No mobile"><i class="fab fa-whatsapp"></i><span>WhatsApp</span></span>
                                                                <?php } ?>
                                                                <button type="button" class="js-lc-docs" role="menuitem"
                                                                    data-source="<?= htmlspecialchars($source, ENT_QUOTES, 'UTF-8') ?>"
                                                                    data-ref-id="<?= $refId ?>"
                                                                    data-name="<?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?>"
                                                                    data-phone="<?= htmlspecialchars($phone, ENT_QUOTES, 'UTF-8') ?>"
                                                                    data-email="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>">
                                                                    <i class="far fa-file-alt"></i><span>Documents</span>
                                                                </button>
                                                                <button type="button" class="js-lc-view" role="menuitem"
                                                                    data-source="<?= htmlspecialchars($source, ENT_QUOTES, 'UTF-8') ?>"
                                                                    data-ref-id="<?= $refId ?>"
                                                                    data-name="<?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?>"
                                                                    data-phone="<?= htmlspecialchars($phone, ENT_QUOTES, 'UTF-8') ?>"
                                                                    data-email="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>">
                                                                    <i class="far fa-eye"></i><span>View details</span>
                                                                </button>
                                                                <?php if ($source === 'manual') { ?>
                                                                <button type="button" class="text-danger js-lc-delete-contact" role="menuitem" data-ref-id="<?= $refId ?>">
                                                                    <i class="fas fa-trash"></i><span>Delete</span>
                                                                </button>
                                                                <?php } ?>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php } ?>
                                    <?php } ?>
                                </tbody>
                            </table>
                        </div>
                        <div class="lc-table-footer">
                            <div class="lc-footer-info" id="lcContactInfo">Showing contacts</div>
                            <div class="lc-footer-right">
                                <label class="lc-per-page">Rows per page
                                    <select id="lcPerPage">
                                        <option value="8">8 per page</option>
                                        <option value="10" selected>10 per page</option>
                                        <option value="25">25 per page</option>
                                        <option value="50">50 per page</option>
                                    </select>
                                </label>
                                <div class="lc-pagination" id="lcContactPagination"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        </div>

        <!-- Contact + family list modal -->
        <div class="modal fade" id="lcFamilyModal" tabindex="-1">
            <div class="modal-dialog modal-xl modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header">
                        <span class="lc-modal-brand-icon"><i class="fas fa-user-friends"></i></span>
                        <div class="lc-modal-head-text">
                            <h5 class="lc-modal-title mb-0">Contact &amp; Family</h5>
                            <p class="lc-modal-subtitle">Manage traveler's contact details and family members</p>
                            <span class="sr-only" id="lcFamilyLeadName"></span>
                        </div>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" id="lcFamilySource" value="lead">
                        <input type="hidden" id="lcFamilyRefId">

                        <div id="lcPrimaryCard">
                            <div class="text-muted text-center py-3">Loading…</div>
                        </div>

                        <div class="lc-members-hd">
                            <h6><i class="fas fa-users"></i> Family Members <span class="lc-family-count-badge" id="lcMembersCount">0</span></h6>
                            <button type="button" class="lc-family-add-btn" id="lcFamilyModalAddBtn" data-mode="add">
                                <i class="fas fa-plus"></i><span class="lc-footer-btn-label">Add Family Member</span>
                            </button>
                        </div>
                        <div class="lc-member-list" id="lcFamilyListBody"></div>

                        <div class="lc-tour-history" id="lcTourHistory">
                            <div class="lc-members-hd lc-tour-hd">
                                <h6><i class="fas fa-suitcase-rolling"></i> Tour History</h6>
                                <span class="lc-members-count" id="lcTourCount">0 tours</span>
                            </div>
                            <div class="lc-tour-filters">
                                <input type="search" class="form-control form-control-sm" id="lcTourSearch" placeholder="Search booking, destination…">
                                <input type="text" class="form-control form-control-sm" id="lcTourDest" placeholder="Destination">
                                <input type="date" class="form-control form-control-sm" id="lcTourFrom" title="Travel from">
                                <input type="date" class="form-control form-control-sm" id="lcTourTo" title="Travel to">
                                <select class="form-control form-control-sm" id="lcTourStatus">
                                    <option value="">Tour status</option>
                                    <option value="upcoming">Upcoming</option>
                                    <option value="ongoing">In Progress</option>
                                    <option value="completed">Completed</option>
                                    <option value="cancelled">Cancelled</option>
                                </select>
                                <select class="form-control form-control-sm" id="lcTourPay">
                                    <option value="">Payment status</option>
                                    <option value="paid">Paid</option>
                                    <option value="partial">Partially Paid</option>
                                    <option value="unpaid">Unpaid</option>
                                </select>
                            </div>
                            <div class="lc-tour-summary" id="lcTourSummary"></div>
                            <div class="lc-tour-table-wrap" id="lcTourTableWrap">
                                <div class="text-muted text-center py-3">Loading tour history…</div>
                            </div>
                            <div class="lc-tour-pager" id="lcTourPager"></div>
                        </div>
                    </div>
                    <div class="modal-footer lc-family-footer">
                        <button type="button" class="btn btn-outline-secondary" data-dismiss="modal">Close</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Attachments modal -->
        <div class="modal fade" id="lcAttachModal" tabindex="-1">
            <div class="modal-dialog modal-dialog-centered modal-lg">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title mb-0"><i class="fas fa-paperclip mr-2"></i>Attachments — <span id="lcAttachModalName">Member</span></h5>
                        <button type="button" class="close" data-dismiss="modal">&times;</button>
                    </div>
                    <div class="modal-body">
                        <div class="lc-attach-grid" id="lcAttachGrid">
                            <div class="lc-attach-empty">No attachments yet.</div>
                        </div>
                        <div class="lc-attach-add-zone">
                            <p><i class="fas fa-cloud-upload-alt mr-1"></i>Add image or PDF attachment (max 3 files)</p>
                            <button type="button" class="btn btn-primary btn-sm" id="lcAttachAddBtn">
                                <i class="fas fa-plus mr-1"></i>Add attachment
                            </button>
                            <input type="file" id="lcAttachFileInput" accept="image/*,.pdf" multiple hidden>
                            <p class="small text-muted mb-0 mt-2" id="lcAttachHint">You can attach up to 3 documents.</p>
                        </div>
                        <p class="small text-danger d-none mb-0 mt-2" id="lcAttachErr"></p>
                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-outline-secondary" data-dismiss="modal">Done</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Attachment viewer -->
        <div class="modal fade" id="lcAttachViewerModal" tabindex="-1">
            <div class="modal-dialog modal-dialog-centered modal-xl">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title mb-0"><i class="far fa-eye mr-2"></i>View attachment</h5>
                        <button type="button" class="close" data-dismiss="modal">&times;</button>
                    </div>
                    <div class="modal-body">
                        <div class="lc-viewer-toolbar">
                            <div class="lc-viewer-filename" id="lcViewerFileName">Attachment</div>
                            <button type="button" class="btn btn-primary btn-sm" id="lcViewerDownloadBtn">
                                <i class="fas fa-download mr-1"></i>Download
                            </button>
                        </div>
                        <div class="lc-viewer-frame" id="lcViewerFrame"></div>
                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-outline-secondary" data-dismiss="modal">Close</button>
                        <button type="button" class="btn btn-primary" id="lcViewerDownloadBtnFooter">
                            <i class="fas fa-download mr-1"></i>Download
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <?php include __DIR__ . '/crm/includes/confirm_tour_modals.php'; ?>
        <?php include 'includes/footer-links.php'; ?>
        <link rel="stylesheet" href="crm/assets/quotation_confirm_tour_page.css?v=2">
        <link rel="stylesheet" href="assets/mz_orbit_loader.css?v=3">
        <script src="assets/mz_orbit_loader.js?v=4"></script>
        <script src="crm/assets/quotation_confirm_tour.js?v=76"></script>
        <script src="assets/lead_contacts.js?v=44"></script>
    </div>
</body>
</html>
