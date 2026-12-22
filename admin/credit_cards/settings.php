<?php
/**
 * Credit Card Settings — organization, currency and reminder configuration.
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

$ccCsrf = ccCsrfToken();
$organization = ccGetSetting($conn, 'organization_name', 'Multizone Travels');
$currency = ccGetSetting($conn, 'currency', 'INR');
$settings = ccReminderSettings($conn);
$cronToken = ccReminderCronToken($conn);
$lastRun = ccGetSetting($conn, 'reminder_last_run_at', '');
$cronCli = 'php ' . str_replace('\\', '/', realpath(__DIR__) ?: __DIR__) . '/cron/process_reminders.php';
$cronUrl = ((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://')
    . ($_SERVER['HTTP_HOST'] ?? 'localhost')
    . rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/admin/credit_cards/settings.php')), '/')
    . '/cron/process_reminders.php?token=' . urlencode($cronToken);

ob_start();
?>
<div class="cc-st-page">
    <div class="cc-st-head">
        <div class="cc-st-head-left">
            <a href="credit_cards/dashboard.php" class="cc-st-back" title="Back to Dashboard" aria-label="Back to Dashboard" data-mz-tab-title="Dashboard"><i class="fas fa-arrow-left"></i></a>
            <div>
                <h1 class="cc-st-title">Settings</h1>
                <nav class="cc-st-crumb" aria-label="Breadcrumb">
                    <a href="credit_cards/dashboard.php">Dashboard</a>
                    <span class="sep">›</span>
                    <span class="current">Settings</span>
                </nav>
            </div>
        </div>
    </div>

    <form id="ccStForm" class="cc-st-panel">
        <div class="cc-st-panel-head">
            <h2>Organization</h2>
            <span>Used by credit card reports and reminders</span>
        </div>
        <div class="cc-st-grid">
            <label>Organization Name
                <input type="text" class="form-control" id="ccStOrgName" name="organization_name" maxlength="120" value="<?= htmlspecialchars($organization, ENT_QUOTES, 'UTF-8') ?>">
            </label>
            <label>Currency
                <input type="text" class="form-control" id="ccStCurrency" value="<?= htmlspecialchars($currency !== '' ? $currency : 'INR', ENT_QUOTES, 'UTF-8') ?>" readonly>
            </label>
        </div>
    </form>

    <form id="ccStReminderForm" class="cc-st-panel">
        <div class="cc-st-panel-head">
            <h2>Reminder Configuration</h2>
            <span>Same reminder rules used by Notifications</span>
        </div>
        <div class="cc-st-checks">
            <?php foreach (ccReminderOffsetCatalog() as $meta): ?>
                <label class="cc-st-check">
                    <input type="checkbox" name="<?= htmlspecialchars($meta['key'], ENT_QUOTES, 'UTF-8') ?>" value="1"<?= !empty($settings[$meta['key']]) ? ' checked' : '' ?>>
                    <span><?= htmlspecialchars($meta['label'], ENT_QUOTES, 'UTF-8') ?></span>
                </label>
            <?php endforeach; ?>
        </div>
        <div class="cc-st-actions">
            <button type="submit" class="btn cc-st-solid" id="ccStSaveBtn">Save Settings</button>
            <a href="credit_cards/notifications.php" class="btn cc-st-tool">Open Notifications</a>
        </div>
        <div class="cc-st-cron">
            <div><strong>Cron job</strong> · last run <?= htmlspecialchars($lastRun !== '' ? $lastRun : 'not yet', ENT_QUOTES, 'UTF-8') ?></div>
            <code><?= htmlspecialchars($cronCli, ENT_QUOTES, 'UTF-8') ?></code>
            <code>wget -q -O /dev/null "<?= htmlspecialchars($cronUrl, ENT_QUOTES, 'UTF-8') ?>"</code>
        </div>
    </form>
</div>
<?php
$ccBodyHtml = ob_get_clean();

$ccExtraHead = '<link rel="stylesheet" href="plugins/sweetalert2/sweetalert2.min.css">' . <<<'CSS'
<style>
.cc-st-page { --cc-red:#e11d2e; --cc-border:#e7ebf1; --cc-text:#0f172a; --cc-muted:#64748b; padding:.35rem 0 1.5rem; }
.cc-st-head { display:flex; align-items:flex-start; justify-content:space-between; gap:1rem; flex-wrap:wrap; margin-bottom:1rem; }
.cc-st-head-left { display:flex; align-items:flex-start; gap:.75rem; }
.cc-st-back { width:36px; height:36px; border-radius:8px; border:1px solid #e2e8f0; background:#fff; color:#475569; display:inline-flex; align-items:center; justify-content:center; text-decoration:none; }
.cc-st-title { margin:0; font-size:1.45rem; font-weight:750; color:var(--cc-text); }
.cc-st-crumb { margin-top:.3rem; font-size:.8rem; color:var(--cc-muted); display:flex; gap:.3rem; flex-wrap:wrap; }
.cc-st-crumb a { color:var(--cc-muted); text-decoration:none; }
.cc-st-crumb .current { color:#334155; font-weight:600; }
.cc-st-panel { background:#fff; border:1px solid var(--cc-border); border-radius:14px; padding:1rem; margin-bottom:.9rem; box-shadow:0 1px 2px rgba(15,23,42,.04); }
.cc-st-panel-head { display:flex; justify-content:space-between; gap:.5rem; margin-bottom:.75rem; flex-wrap:wrap; }
.cc-st-panel-head h2 { margin:0; font-size:.98rem; font-weight:750; }
.cc-st-panel-head span { color:var(--cc-muted); font-size:.78rem; font-weight:650; }
.cc-st-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:.8rem; }
.cc-st-grid label { display:flex; flex-direction:column; gap:.35rem; font-size:.8rem; font-weight:650; color:#334155; margin:0; }
.cc-st-checks { display:flex; flex-wrap:wrap; gap:.65rem 1rem; }
.cc-st-check { display:inline-flex; align-items:center; gap:.4rem; font-size:.84rem; font-weight:650; color:#334155; margin:0; }
.cc-st-actions { display:flex; gap:.5rem; flex-wrap:wrap; margin-top:1rem; }
.cc-st-tool { height:40px; border:1px solid #e2e8f0; background:#fff; color:#334155; border-radius:10px; font-size:.84rem; font-weight:650; padding:0 .85rem; display:inline-flex; align-items:center; }
.cc-st-solid { height:40px; border:1px solid var(--cc-red); background:var(--cc-red); color:#fff; border-radius:10px; font-size:.84rem; font-weight:650; padding:0 .9rem; }
.cc-st-cron { margin-top:.85rem; display:flex; flex-direction:column; gap:.35rem; color:#475569; font-size:.78rem; }
.cc-st-cron code { display:block; background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:.45rem .6rem; white-space:nowrap; overflow:auto; }
@media (max-width:767.98px) { .cc-st-grid { grid-template-columns:1fr; } }
</style>
CSS;

$ccExtraFooter = '<script src="plugins/sweetalert2/sweetalert2.min.js"></script>' . "\n"
    . '<script>window.CC_ST_BOOT = ' . json_encode([
        'csrf' => $ccCsrf,
        'endpoint' => 'credit_cards/ajax/settings.php',
    ], JSON_UNESCAPED_UNICODE) . ';</script>' . "\n" . <<<'JS'
<script>
(function ($) {
  var boot = window.CC_ST_BOOT || {};
  var csrf = String(boot.csrf || '');
  var endpoint = String(boot.endpoint || 'credit_cards/ajax/settings.php');
  function notify(type, title, text) {
    if (window.Swal) Swal.fire({ icon: type, title: title, text: text, confirmButtonColor: '#e11d2e' });
  }
  $('#ccStForm').on('submit', function (event) { event.preventDefault(); $('#ccStReminderForm').trigger('submit'); });
  $('#ccStReminderForm').on('submit', function (event) {
    event.preventDefault();
    var payload = {
      action: 'save',
      csrf_token: csrf,
      organization_name: $('#ccStOrgName').val()
    };
    $('#ccStReminderForm input[type="checkbox"]').each(function () {
      payload[this.name] = this.checked ? '1' : '0';
    });
    $('#ccStSaveBtn').prop('disabled', true);
    $.post(endpoint, payload).done(function (res) {
      if (res && res.success) notify('success', 'Saved', res.message || 'Credit card settings saved.');
      else notify('error', 'Could not save', (res && res.message) || 'Please try again.');
    }).fail(function () {
      notify('error', 'Could not save', 'Please try again.');
    }).always(function () {
      $('#ccStSaveBtn').prop('disabled', false);
    });
  });
})(jQuery);
</script>
JS;

include __DIR__ . '/_layout.php';
