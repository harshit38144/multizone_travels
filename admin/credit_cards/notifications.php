<?php
/**
 * Credit Card Notifications — automatic bill reminders.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['role']) || (string) $_SESSION['role'] !== '1') {
    header('Location: ../index.php');
    exit;
}
require_once __DIR__ . '/../connection.php';
require_once __DIR__ . '/includes/credit_card_notifications_db.php';

ccEnsureCreditCardTables($conn);
if (!ccCanManageCreditCardNotifications()) {
    header('Location: ../index.php');
    exit;
}
ccProcessCreditCardReminders($conn);
$ccCsrf = ccCsrfToken();
$notifications = ccFetchCreditCardNotifications($conn, true);
$summary = ccCreditCardNotificationSummary($notifications);
$settings = ccReminderSettings($conn);
$cronToken = ccReminderCronToken($conn);
$lastRun = ccGetSetting($conn, 'reminder_last_run_at', '');
$cronCli = 'php ' . str_replace('\\', '/', realpath(__DIR__) ?: __DIR__) . '/cron/process_reminders.php';
$cronUrl = ((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://')
    . ($_SERVER['HTTP_HOST'] ?? 'localhost')
    . rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/admin/credit_cards/notifications.php')), '/')
    . '/cron/process_reminders.php?token=' . urlencode($cronToken);

ob_start();
?>
<div class="cc-nt-page">
    <div class="cc-nt-head">
        <div class="cc-nt-head-left">
            <a href="credit_cards/dashboard.php" class="cc-nt-back" title="Back to Dashboard" aria-label="Back to Dashboard" data-mz-tab-title="Dashboard"><i class="fas fa-arrow-left"></i></a>
            <div>
                <h1 class="cc-nt-title">Notifications</h1>
                <nav class="cc-nt-crumb" aria-label="Breadcrumb">
                    <a href="credit_cards/dashboard.php">Dashboard</a>
                    <span class="sep">›</span>
                    <span class="current">Notifications</span>
                </nav>
            </div>
        </div>
        <div class="cc-nt-head-actions">
            <button type="button" class="btn cc-nt-tool" id="ccNtProcessBtn"><i class="fas fa-sync-alt"></i> Process Reminders</button>
            <button type="button" class="btn cc-nt-solid" id="ccNtReadAllBtn"><i class="fas fa-check-double"></i> Mark All Read</button>
        </div>
    </div>

    <div class="cc-nt-kpis">
        <div class="cc-nt-kpi"><span class="cc-nt-kpi-icon tone-red"><i class="fas fa-bell"></i></span><div><div class="k">Unread</div><div class="v" id="ccNtKpiUnread"><?= (int) $summary['unread'] ?></div></div></div>
        <div class="cc-nt-kpi"><span class="cc-nt-kpi-icon tone-orange"><i class="fas fa-clock"></i></span><div><div class="k">Active Reminders</div><div class="v" id="ccNtKpiActive"><?= (int) $summary['active'] ?></div></div></div>
        <div class="cc-nt-kpi"><span class="cc-nt-kpi-icon tone-blue"><i class="fas fa-history"></i></span><div><div class="k">History</div><div class="v" id="ccNtKpiTotal"><?= (int) $summary['total'] ?></div></div></div>
    </div>

    <div class="cc-nt-panel cc-nt-config">
        <div class="cc-nt-panel-head">
            <h2>Reminder Configuration</h2>
            <span>In-app CRM notifications</span>
        </div>
        <form id="ccNtSettingsForm" class="cc-nt-config-grid">
            <?php foreach (ccReminderOffsetCatalog() as $meta): ?>
                <label class="cc-nt-check">
                    <input type="checkbox" name="<?= htmlspecialchars($meta['key'], ENT_QUOTES, 'UTF-8') ?>" value="1"<?= !empty($settings[$meta['key']]) ? ' checked' : '' ?>>
                    <span><?= htmlspecialchars($meta['label'], ENT_QUOTES, 'UTF-8') ?></span>
                </label>
            <?php endforeach; ?>
            <button type="submit" class="btn cc-nt-solid">Save Settings</button>
        </form>
        <div class="cc-nt-cron">
            <div><strong>Cron job</strong> · last run <?= htmlspecialchars($lastRun !== '' ? $lastRun : 'not yet', ENT_QUOTES, 'UTF-8') ?></div>
            <code><?= htmlspecialchars($cronCli, ENT_QUOTES, 'UTF-8') ?></code>
            <code>wget -q -O /dev/null "<?= htmlspecialchars($cronUrl, ENT_QUOTES, 'UTF-8') ?>"</code>
        </div>
    </div>

    <div class="cc-nt-toolbar">
        <div class="cc-nt-filters">
            <button type="button" class="cc-nt-filter is-active" data-filter="active">Active</button>
            <button type="button" class="cc-nt-filter" data-filter="unread">Unread</button>
            <button type="button" class="cc-nt-filter" data-filter="history">History</button>
        </div>
    </div>

    <div class="cc-nt-panel">
        <div class="cc-nt-list" id="ccNtList"></div>
        <div class="cc-nt-empty is-hidden" id="ccNtEmpty">No notifications to display.</div>
    </div>
</div>
<?php
$ccBodyHtml = ob_get_clean();

$ccExtraHead = '<link rel="stylesheet" href="plugins/sweetalert2/sweetalert2.min.css">' . <<<'CSS'
<style>
.cc-nt-page { --cc-red:#e11d2e; --cc-border:#e7ebf1; --cc-text:#0f172a; --cc-muted:#64748b; padding:.35rem 0 1.5rem; }
.cc-nt-head { display:flex; align-items:flex-start; justify-content:space-between; gap:1rem; flex-wrap:wrap; margin-bottom:1rem; }
.cc-nt-head-left { display:flex; align-items:flex-start; gap:.75rem; }
.cc-nt-back { width:36px; height:36px; border-radius:8px; border:1px solid #e2e8f0; background:#fff; color:#475569; display:inline-flex; align-items:center; justify-content:center; text-decoration:none; }
.cc-nt-title { margin:0; font-size:1.45rem; font-weight:750; color:var(--cc-text); }
.cc-nt-crumb { margin-top:.3rem; font-size:.8rem; color:var(--cc-muted); display:flex; gap:.3rem; flex-wrap:wrap; }
.cc-nt-crumb a { color:var(--cc-muted); text-decoration:none; }
.cc-nt-crumb .current { color:#334155; font-weight:600; }
.cc-nt-head-actions, .cc-nt-filters { display:flex; gap:.5rem; flex-wrap:wrap; }
.cc-nt-tool, .cc-nt-filter { height:40px; border:1px solid #e2e8f0; background:#fff; color:#334155; border-radius:10px; font-size:.84rem; font-weight:650; padding:0 .85rem; }
.cc-nt-solid { height:40px; border:1px solid var(--cc-red); background:var(--cc-red); color:#fff; border-radius:10px; font-size:.84rem; font-weight:650; padding:0 .9rem; }
.cc-nt-kpis { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:.7rem; margin-bottom:.9rem; }
.cc-nt-kpi { background:#fff; border:1px solid var(--cc-border); border-radius:14px; padding:.85rem .9rem; display:flex; align-items:center; gap:.75rem; }
.cc-nt-kpi-icon { width:42px; height:42px; border-radius:12px; display:inline-flex; align-items:center; justify-content:center; }
.cc-nt-kpi-icon.tone-red { background:#fee2e2; color:#dc2626; }
.cc-nt-kpi-icon.tone-orange { background:#ffedd5; color:#ea580c; }
.cc-nt-kpi-icon.tone-blue { background:#dbeafe; color:#2563eb; }
.cc-nt-kpi .k { font-size:.72rem; font-weight:650; color:var(--cc-muted); text-transform:uppercase; }
.cc-nt-kpi .v { font-size:1.05rem; font-weight:750; }
.cc-nt-panel { background:#fff; border:1px solid var(--cc-border); border-radius:14px; padding:1rem; margin-bottom:.9rem; box-shadow:0 1px 2px rgba(15,23,42,.04); }
.cc-nt-panel-head { display:flex; justify-content:space-between; gap:.5rem; margin-bottom:.75rem; }
.cc-nt-panel-head h2 { margin:0; font-size:.98rem; font-weight:750; }
.cc-nt-panel-head span { color:var(--cc-muted); font-size:.78rem; font-weight:650; }
.cc-nt-config-grid { display:flex; flex-wrap:wrap; gap:.65rem 1rem; align-items:center; }
.cc-nt-check { display:inline-flex; align-items:center; gap:.4rem; font-size:.84rem; font-weight:650; color:#334155; margin:0; }
.cc-nt-cron { margin-top:.85rem; display:flex; flex-direction:column; gap:.35rem; color:#475569; font-size:.78rem; }
.cc-nt-cron code { display:block; background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:.45rem .6rem; white-space:nowrap; overflow:auto; }
.cc-nt-toolbar { margin-bottom:.7rem; }
.cc-nt-filter.is-active { background:#fff1f2; border-color:#fecdd3; color:#be123c; }
.cc-nt-item { display:grid; grid-template-columns:minmax(0,1.4fr) repeat(4,minmax(90px,.6fr)) auto; gap:.7rem; align-items:center; padding:.8rem 0; border-bottom:1px solid #f1f5f9; }
.cc-nt-item:last-child { border-bottom:0; }
.cc-nt-item.is-unread { background:#fff7f7; margin:0 -.6rem; padding-left:.6rem; padding-right:.6rem; border-radius:10px; }
.cc-nt-item .name { font-weight:750; color:var(--cc-text); }
.cc-nt-item .sub, .cc-nt-item .meta { color:var(--cc-muted); font-size:.76rem; }
.cc-nt-item .amt { font-weight:750; }
.cc-nt-actions { display:flex; gap:.35rem; justify-content:flex-end; }
.cc-nt-empty { min-height:140px; display:flex; align-items:center; justify-content:center; color:var(--cc-muted); background:#f8fafc; border:1px dashed #e2e8f0; border-radius:12px; }
.is-hidden { display:none !important; }
@media (max-width:991.98px) { .cc-nt-kpis, .cc-nt-item { grid-template-columns:1fr; } }
</style>
CSS;

$ccExtraFooter = '<script src="plugins/sweetalert2/sweetalert2.min.js"></script>' . "\n"
    . '<script>window.CC_NT_BOOT = ' . json_encode([
        'csrf' => $ccCsrf,
        'endpoint' => 'credit_cards/ajax/notifications.php',
        'notifications' => $notifications,
        'summary' => $summary,
    ], JSON_UNESCAPED_UNICODE) . ';</script>' . "\n" . <<<'JS'
<script>
(function ($) {
  var boot = window.CC_NT_BOOT || {};
  var items = Array.isArray(boot.notifications) ? boot.notifications.slice() : [];
  var csrf = String(boot.csrf || '');
  var endpoint = String(boot.endpoint || 'credit_cards/ajax/notifications.php');
  var filter = 'active';

  function escapeHtml(value) {
    return String(value == null ? '' : value)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  }
  function notify(type, title, text) {
    if (window.Swal) Swal.fire({ icon: type, title: title, text: text, confirmButtonColor: '#e11d2e' });
  }
  function visibleItems() {
    return items.filter(function (row) {
      if (filter === 'history') return true;
      if (filter === 'unread') return row.is_active && !row.is_read;
      return !!row.is_active;
    });
  }
  function render() {
    var rows = visibleItems();
    var unread = items.filter(function (row) { return row.is_active && !row.is_read; }).length;
    var active = items.filter(function (row) { return row.is_active; }).length;
    $('#ccNtKpiUnread').text(unread);
    $('#ccNtKpiActive').text(active);
    $('#ccNtKpiTotal').text(items.length);
    if (!rows.length) {
      $('#ccNtList').empty();
      $('#ccNtEmpty').removeClass('is-hidden');
      return;
    }
    $('#ccNtEmpty').addClass('is-hidden');
    $('#ccNtList').html(rows.map(function (row) {
      return '<div class="cc-nt-item' + (!row.is_read && row.is_active ? ' is-unread' : '') + '">' +
        '<div><div class="name">' + escapeHtml(row.card_name) + ' •••• ' + escapeHtml(row.last4) + '</div>' +
        '<div class="sub">' + escapeHtml(row.bill_month_label) + ' · ' + escapeHtml(row.status_label) + '</div></div>' +
        '<div><div class="meta">Outstanding</div><div class="amt">' + escapeHtml(row.outstanding_amount_label) + '</div></div>' +
        '<div><div class="meta">Due Date</div><div>' + escapeHtml(row.due_date_label) + '</div></div>' +
        '<div><div class="meta">Remaining Days</div><div>' + escapeHtml(row.remaining_label) + '</div></div>' +
        '<div><div class="meta">Reminder</div><div>' + escapeHtml(row.remind_on_label) + '</div></div>' +
        '<div class="cc-nt-actions">' +
          (row.view_bill_url ? '<a class="btn cc-nt-tool" href="' + escapeHtml(row.view_bill_url) + '">View Bill</a>' : '') +
          (!row.is_read ? '<button type="button" class="btn cc-nt-tool" data-read-id="' + Number(row.id) + '">Mark Read</button>' : '') +
        '</div></div>';
    }).join(''));
  }
  function applyResponse(res) {
    items = Array.isArray(res.notifications) ? res.notifications : items;
    render();
  }

  $('.cc-nt-filter').on('click', function () {
    filter = String($(this).data('filter') || 'active');
    $('.cc-nt-filter').removeClass('is-active');
    $(this).addClass('is-active');
    render();
  });
  $(document).on('click', '[data-read-id]', function () {
    $.post(endpoint, { action: 'mark_read', csrf_token: csrf, id: $(this).data('read-id') })
      .done(function (res) {
        if (!res || !res.success) { notify('error', 'Unable to update', (res && res.message) || 'Could not mark the notification as read.'); return; }
        applyResponse(res);
      });
  });
  $('#ccNtReadAllBtn').on('click', function () {
    $.post(endpoint, { action: 'mark_all_read', csrf_token: csrf })
      .done(function (res) {
        if (!res || !res.success) { notify('error', 'Unable to update', (res && res.message) || 'Could not mark notifications as read.'); return; }
        applyResponse(res);
      });
  });
  $('#ccNtProcessBtn').on('click', function () {
    $.post(endpoint, { action: 'process', csrf_token: csrf })
      .done(function (res) {
        if (!res || !res.success) { notify('error', 'Processing failed', (res && res.message) || 'Could not process reminders.'); return; }
        applyResponse(res);
        notify('success', 'Reminders processed', res.message || 'Reminders processed.');
      });
  });
  $('#ccNtSettingsForm').on('submit', function (e) {
    e.preventDefault();
    var data = { action: 'save_settings', csrf_token: csrf };
    $('#ccNtSettingsForm input[type="checkbox"]').each(function () {
      data[this.name] = this.checked ? '1' : '0';
    });
    $.post(endpoint, data).done(function (res) {
      if (!res || !res.success) { notify('error', 'Unable to save', (res && res.message) || 'Could not save reminder settings.'); return; }
      applyResponse(res);
      notify('success', 'Settings saved', res.message || 'Reminder settings saved.');
    });
  });

  if (window.MZ_EMBED && window.parent && window.parent !== window) {
    document.addEventListener('click', function (event) {
      var link = event.target && event.target.closest ? event.target.closest('a[href]') : null;
      if (!link || link.getAttribute('target') === '_blank') return;
      var href = String(link.getAttribute('href') || '');
      if (href.indexOf('credit_cards/') !== 0 || href.indexOf('credit_cards/notifications.php') === 0) return;
      try {
        var url = new URL(link.href, window.location.href);
        var path = String(url.pathname || '');
        var adminIdx = path.toLowerCase().indexOf('/admin/');
        path = (adminIdx >= 0 ? path.slice(adminIdx + 7) : path.replace(/^\/+/, '')) + String(url.search || '');
        path = path.replace(/([?&])mz_embed=1&?/, '$1').replace(/[?&]$/, '');
        if (!path) return;
        event.preventDefault();
        window.parent.postMessage({ type: 'mz-tabs-open', path: path, title: String(link.textContent || '').replace(/\s+/g, ' ').trim() }, '*');
      } catch (err) {}
    });
  }

  render();
})(jQuery);
</script>
JS;

$ccPageTitle = 'Notifications';
$ccPageSubtitle = 'Credit Card Management';
$ccBodyClass = 'cc-notifications-page';
include __DIR__ . '/_layout.php';
