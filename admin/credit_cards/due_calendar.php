<?php
/**
 * Due Calendar — live statement and payment due dates.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['role']) || (string) $_SESSION['role'] !== '1') {
    header('Location: ../index.php');
    exit;
}
require_once __DIR__ . '/../connection.php';
require_once __DIR__ . '/includes/credit_card_calendar_db.php';

ccEnsureCreditCardTables($conn);
$filters = ccCalendarFiltersFromRequest($_GET);
$calendar = ccBuildDueCalendar($conn, $filters);
$bounds = $calendar['bounds'];
$isEmbed = isset($_GET['mz_embed']) && (string) $_GET['mz_embed'] === '1';
$weekdays = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

ob_start();
?>
<div class="cc-cal-page">
    <div class="cc-cal-head">
        <div class="cc-cal-head-left">
            <a href="credit_cards/dashboard.php" class="cc-cal-back" title="Back to Dashboard" aria-label="Back to Dashboard" data-mz-tab-title="Dashboard"><i class="fas fa-arrow-left"></i></a>
            <div>
                <h1 class="cc-cal-title">Due Calendar</h1>
                <nav class="cc-cal-crumb" aria-label="Breadcrumb">
                    <a href="credit_cards/dashboard.php">Dashboard</a>
                    <span class="sep">›</span>
                    <span class="current">Due Calendar</span>
                </nav>
            </div>
        </div>
        <div class="cc-cal-head-actions">
            <a href="credit_cards/bill_entry.php" class="btn cc-cal-tool"><i class="fas fa-file-invoice"></i> Bill Entry</a>
            <a href="credit_cards/payment_entry.php" class="btn cc-cal-solid"><i class="fas fa-rupee-sign"></i> Record Payment</a>
        </div>
    </div>

    <form class="cc-cal-toolbar" method="get" action="credit_cards/due_calendar.php">
        <?php if ($isEmbed): ?>
            <input type="hidden" name="mz_embed" value="1">
        <?php endif; ?>
        <input type="hidden" name="month" value="<?= htmlspecialchars($bounds['month'], ENT_QUOTES, 'UTF-8') ?>">
        <div class="cc-cal-nav">
            <a class="cc-cal-nav-btn" href="credit_cards/due_calendar.php<?= htmlspecialchars(ccCalendarQuery($filters, ['month' => $bounds['prev']]), ENT_QUOTES, 'UTF-8') ?>" aria-label="Previous month"><i class="fas fa-chevron-left"></i></a>
            <div class="cc-cal-month-label"><?= htmlspecialchars($bounds['label'], ENT_QUOTES, 'UTF-8') ?></div>
            <a class="cc-cal-nav-btn" href="credit_cards/due_calendar.php<?= htmlspecialchars(ccCalendarQuery($filters, ['month' => $bounds['next']]), ENT_QUOTES, 'UTF-8') ?>" aria-label="Next month"><i class="fas fa-chevron-right"></i></a>
            <a class="btn cc-cal-tool" href="credit_cards/due_calendar.php<?= htmlspecialchars(ccCalendarQuery($filters, ['month' => date('Y-m')]), ENT_QUOTES, 'UTF-8') ?>">Today</a>
        </div>
        <div class="cc-cal-filters">
            <div class="cc-cal-select">
                <i class="fas fa-credit-card"></i>
                <select name="card_id" aria-label="Card Filter" onchange="this.form.submit()">
                    <option value="">All Cards</option>
                    <?php foreach ($calendar['cards'] as $card): ?>
                        <option value="<?= (int) $card['id'] ?>"<?= (int) $card['id'] === (int) $filters['card_id'] ? ' selected' : '' ?>><?= htmlspecialchars($card['label'], ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="cc-cal-select">
                <i class="fas fa-university"></i>
                <select name="bank" aria-label="Bank Filter" onchange="this.form.submit()">
                    <option value="">All Banks</option>
                    <?php foreach ($calendar['banks'] as $bank): ?>
                        <option value="<?= htmlspecialchars($bank['name'], ENT_QUOTES, 'UTF-8') ?>"<?= $bank['name'] === $filters['bank'] ? ' selected' : '' ?>><?= htmlspecialchars($bank['name'], ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <a href="credit_cards/due_calendar.php<?= $isEmbed ? '?mz_embed=1' : '' ?>" class="btn cc-cal-tool">Reset Filters</a>
        </div>
    </form>

    <div class="cc-cal-legend">
        <span><i class="dot blue"></i>Statement Generated</span>
        <span><i class="dot blue expected"></i>Expected Statement</span>
        <span><i class="dot orange"></i>Upcoming Due</span>
        <span><i class="dot purple"></i>Due Today</span>
        <span><i class="dot red"></i>Overdue</span>
        <span><i class="dot green"></i>Paid</span>
        <span><i class="dot yellow"></i>Partially Paid</span>
    </div>

    <div class="cc-cal-layout">
        <div class="cc-cal-panel">
            <div class="cc-cal-weekdays">
                <?php foreach ($weekdays as $weekday): ?>
                    <div><?= htmlspecialchars($weekday, ENT_QUOTES, 'UTF-8') ?></div>
                <?php endforeach; ?>
            </div>
            <div class="cc-cal-grid">
                <?php foreach ($calendar['days'] as $day): ?>
                    <div class="cc-cal-day<?= $day['in_month'] ? '' : ' is-out' ?><?= $day['is_today'] ? ' is-today' : '' ?>">
                        <div class="cc-cal-daynum"><?= (int) $day['day'] ?></div>
                        <div class="cc-cal-events">
                            <?php foreach (array_slice($day['events'], 0, 3) as $event): ?>
                                <button type="button" class="cc-cal-event tone-<?= htmlspecialchars($event['tone'], ENT_QUOTES, 'UTF-8') ?><?= !empty($event['is_expected']) ? ' is-expected' : '' ?>" data-event-key="<?= htmlspecialchars($event['key'], ENT_QUOTES, 'UTF-8') ?>">
                                    <?= htmlspecialchars($event['card_name'], ENT_QUOTES, 'UTF-8') ?>
                                </button>
                            <?php endforeach; ?>
                            <?php if (count($day['events']) > 3): ?>
                                <button type="button" class="cc-cal-more" data-day="<?= htmlspecialchars($day['date'], ENT_QUOTES, 'UTF-8') ?>">+<?= count($day['events']) - 3 ?> more</button>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="cc-cal-side">
            <div class="cc-cal-side-head">
                <h2>This Month</h2>
                <span><?= count($calendar['month_events']) ?> event<?= count($calendar['month_events']) === 1 ? '' : 's' ?></span>
            </div>
            <?php if ($calendar['month_events']): ?>
                <div class="cc-cal-side-list">
                    <?php foreach ($calendar['month_events'] as $event): ?>
                        <button type="button" class="cc-cal-side-item" data-event-key="<?= htmlspecialchars($event['key'], ENT_QUOTES, 'UTF-8') ?>">
                            <span class="dot <?= htmlspecialchars($event['color'], ENT_QUOTES, 'UTF-8') ?><?= !empty($event['is_expected']) ? ' expected' : '' ?>"></span>
                            <span class="meta">
                                <strong><?= htmlspecialchars($event['card_name'], ENT_QUOTES, 'UTF-8') ?></strong>
                                <small><?= htmlspecialchars(ccFormatDateDmy($event['date']) . ' · ' . $event['label'], ENT_QUOTES, 'UTF-8') ?></small>
                            </span>
                        </button>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="cc-cal-empty">No statement or due events for this month.</div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="modal fade" id="ccCalModal" tabindex="-1" role="dialog" aria-labelledby="ccCalModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered cc-cal-dialog" role="document">
        <div class="modal-content cc-cal-modal">
            <div class="cc-cal-modal-header">
                <div>
                    <h5 class="cc-cal-modal-title" id="ccCalModalTitle">Event Details</h5>
                    <p class="cc-cal-modal-sub" id="ccCalModalSub"></p>
                </div>
                <button type="button" class="cc-cal-modal-close" data-dismiss="modal" aria-label="Close"><i class="fas fa-times"></i></button>
            </div>
            <div class="cc-cal-modal-body">
                <div class="cc-cal-detail-grid" id="ccCalDetailGrid"></div>
                <div class="cc-cal-modal-actions">
                    <a href="#" class="btn cc-cal-tool is-hidden" id="ccCalViewBillBtn"><i class="far fa-eye"></i> View Bill</a>
                    <a href="#" class="btn cc-cal-solid is-hidden" id="ccCalPayBtn"><i class="fas fa-rupee-sign"></i> Record Payment</a>
                </div>
            </div>
        </div>
    </div>
</div>
<?php
$ccBodyHtml = ob_get_clean();

$ccExtraHead = <<<'CSS'
<style>
.cc-cal-page { --cc-red:#e11d2e; --cc-border:#e7ebf1; --cc-text:#0f172a; --cc-muted:#64748b; padding:.35rem 0 1.5rem; }
.cc-cal-head { display:flex; align-items:flex-start; justify-content:space-between; gap:1rem; flex-wrap:wrap; margin-bottom:1rem; }
.cc-cal-head-left { display:flex; align-items:flex-start; gap:.75rem; min-width:0; }
.cc-cal-back { width:36px; height:36px; border-radius:8px; border:1px solid #e2e8f0; background:#fff; color:#475569; display:inline-flex; align-items:center; justify-content:center; text-decoration:none; }
.cc-cal-title { margin:0; font-size:1.45rem; font-weight:750; color:var(--cc-text); }
.cc-cal-crumb { margin-top:.3rem; font-size:.8rem; color:var(--cc-muted); display:flex; flex-wrap:wrap; gap:.3rem; }
.cc-cal-crumb a { color:var(--cc-muted); text-decoration:none; }
.cc-cal-crumb .current { color:#334155; font-weight:600; }
.cc-cal-head-actions, .cc-cal-nav, .cc-cal-filters, .cc-cal-toolbar { display:flex; align-items:center; gap:.5rem; flex-wrap:wrap; }
.cc-cal-toolbar { justify-content:space-between; margin-bottom:.85rem; }
.cc-cal-tool, .cc-cal-nav-btn { height:40px; border:1px solid #e2e8f0; background:#fff; color:#334155; border-radius:10px; font-size:.84rem; font-weight:650; padding:0 .85rem; display:inline-flex; align-items:center; gap:.4rem; text-decoration:none; }
.cc-cal-nav-btn { width:40px; justify-content:center; padding:0; }
.cc-cal-solid { height:40px; border:1px solid var(--cc-red); background:var(--cc-red); color:#fff; border-radius:10px; font-size:.84rem; font-weight:650; padding:0 .9rem; display:inline-flex; align-items:center; gap:.4rem; text-decoration:none; }
.cc-cal-solid:hover { background:#c81a28; border-color:#c81a28; color:#fff; text-decoration:none; }
.cc-cal-month-label { min-width:150px; text-align:center; font-size:1.05rem; font-weight:750; color:var(--cc-text); }
.cc-cal-select { position:relative; min-width:190px; }
.cc-cal-select i { position:absolute; left:.75rem; top:50%; transform:translateY(-50%); color:#94a3b8; z-index:1; }
.cc-cal-select select { width:100%; height:40px; border:1px solid #e2e8f0; border-radius:10px; padding:0 1.6rem 0 2.1rem; background:#fff; appearance:none; font-weight:600; color:#334155; }
.cc-cal-legend { display:flex; flex-wrap:wrap; gap:.7rem 1rem; margin-bottom:.85rem; color:#475569; font-size:.78rem; font-weight:650; }
.cc-cal-legend span, .cc-cal-side-item { display:inline-flex; align-items:center; gap:.4rem; }
.dot { width:10px; height:10px; border-radius:50%; display:inline-block; }
.dot.blue, .cc-cal-event.tone-statement { background:#2563eb; color:#fff; }
.dot.orange, .cc-cal-event.tone-upcoming { background:#ea580c; color:#fff; }
.dot.purple, .cc-cal-event.tone-today { background:#7c3aed; color:#fff; }
.dot.red, .cc-cal-event.tone-overdue { background:#dc2626; color:#fff; }
.dot.green, .cc-cal-event.tone-paid { background:#16a34a; color:#fff; }
.dot.yellow, .cc-cal-event.tone-partial { background:#ca8a04; color:#fff; }
.dot.expected, .cc-cal-event.is-expected { background:#fff; color:#1d4ed8; border:1px dashed #2563eb; }
.cc-cal-event.tone-expected.is-expected { background:#eff6ff; }
.cc-cal-layout { display:grid; grid-template-columns:minmax(0,1.7fr) minmax(260px,.8fr); gap:.85rem; }
.cc-cal-panel, .cc-cal-side { background:#fff; border:1px solid var(--cc-border); border-radius:14px; box-shadow:0 1px 2px rgba(15,23,42,.04); }
.cc-cal-weekdays, .cc-cal-grid { display:grid; grid-template-columns:repeat(7,minmax(0,1fr)); }
.cc-cal-weekdays div { padding:.7rem .4rem; text-align:center; font-size:.74rem; font-weight:750; color:#64748b; text-transform:uppercase; border-bottom:1px solid var(--cc-border); }
.cc-cal-day { min-height:112px; border-right:1px solid #f1f5f9; border-bottom:1px solid #f1f5f9; padding:.4rem; }
.cc-cal-day:nth-child(7n) { border-right:0; }
.cc-cal-day.is-out { background:#f8fafc; color:#94a3b8; }
.cc-cal-day.is-today { box-shadow:inset 0 0 0 2px #e11d2e; background:#fff7f7; }
.cc-cal-daynum { font-size:.78rem; font-weight:750; margin-bottom:.3rem; }
.cc-cal-events { display:flex; flex-direction:column; gap:.22rem; }
.cc-cal-event, .cc-cal-more { border:0; border-radius:6px; font-size:.68rem; font-weight:700; text-align:left; padding:.18rem .35rem; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; cursor:pointer; }
.cc-cal-more { background:#f1f5f9; color:#475569; }
.cc-cal-side { padding:.9rem 1rem 1rem; }
.cc-cal-side-head { display:flex; justify-content:space-between; align-items:center; margin-bottom:.7rem; }
.cc-cal-side-head h2 { margin:0; font-size:.95rem; font-weight:750; }
.cc-cal-side-head span { color:var(--cc-muted); font-size:.78rem; font-weight:650; }
.cc-cal-side-list { display:flex; flex-direction:column; gap:.45rem; max-height:640px; overflow:auto; }
.cc-cal-side-item { width:100%; border:1px solid #eef2f7; background:#fafbfc; border-radius:10px; padding:.55rem .65rem; text-align:left; }
.cc-cal-side-item .meta { display:flex; flex-direction:column; min-width:0; }
.cc-cal-side-item strong { font-size:.8rem; color:var(--cc-text); }
.cc-cal-side-item small { color:var(--cc-muted); font-size:.72rem; }
.cc-cal-empty { min-height:140px; display:flex; align-items:center; justify-content:center; text-align:center; color:var(--cc-muted); font-size:.84rem; padding:1rem; background:#f8fafc; border:1px dashed #e2e8f0; border-radius:12px; }
.cc-cal-dialog { max-width:720px; }
.cc-cal-modal { border:0; border-radius:18px; overflow:hidden; }
.cc-cal-modal-header { display:flex; justify-content:space-between; gap:1rem; padding:1.1rem 1.2rem; background:linear-gradient(135deg,#e11d2e,#9f1239); color:#fff; }
.cc-cal-modal-title { margin:0; font-size:1.15rem; font-weight:750; }
.cc-cal-modal-sub { margin:.25rem 0 0; color:rgba(255,255,255,.88); font-size:.82rem; }
.cc-cal-modal-close { width:32px; height:32px; border:0; border-radius:50%; background:rgba(255,255,255,.18); color:#fff; }
.cc-cal-modal-body { padding:1.1rem 1.2rem 1.25rem; background:#fff; }
.cc-cal-detail-grid { display:grid; grid-template-columns:1fr 1fr; gap:.65rem .9rem; margin-bottom:1rem; }
.cc-cal-detail-row { display:flex; justify-content:space-between; gap:.75rem; font-size:.84rem; padding:.45rem .55rem; background:#f8fafc; border:1px solid #eef2f7; border-radius:10px; }
.cc-cal-detail-row span { color:#64748b; }
.cc-cal-modal-actions { display:flex; gap:.5rem; flex-wrap:wrap; }
.is-hidden { display:none !important; }
@media (max-width:991.98px) { .cc-cal-layout, .cc-cal-detail-grid { grid-template-columns:1fr; } }
@media (max-width:767.98px) { .cc-cal-day { min-height:86px; } .cc-cal-title { font-size:1.2rem; } }
</style>
CSS;

$ccExtraFooter = '<script>window.CC_CAL_BOOT = ' . json_encode([
    'events' => $calendar['events'],
    'days' => array_map(static function ($day) {
        return [
            'date' => $day['date'],
            'keys' => array_map(static function ($event) {
                return $event['key'];
            }, $day['events']),
        ];
    }, $calendar['days']),
], JSON_UNESCAPED_UNICODE) . ';</script>' . "\n" . <<<'JS'
<script>
(function ($) {
  var boot = window.CC_CAL_BOOT || {};
  var events = Array.isArray(boot.events) ? boot.events : [];
  var byKey = {};
  events.forEach(function (event) { byKey[event.key] = event; });

  function escapeHtml(value) {
    return String(value == null ? '' : value)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  }
  function detailRow(label, value) {
    return '<div class="cc-cal-detail-row"><span>' + escapeHtml(label) + '</span><strong>' + escapeHtml(value || '—') + '</strong></div>';
  }
  function openEvent(key) {
    var event = byKey[key];
    if (!event) return;
    $('#ccCalModalTitle').text(event.label || 'Event Details');
    $('#ccCalModalSub').text((event.is_expected ? 'Expected date · ' : 'Confirmed statement · ') + (event.card_name || ''));
    $('#ccCalDetailGrid').html(
      detailRow('Card Name', event.card_name) +
      detailRow('Bank', event.bank_name) +
      detailRow('Last 4 Digits', event.last4) +
      detailRow('Billing Month', event.bill_month_label) +
      detailRow('Statement Date', event.statement_date_label) +
      detailRow('Due Date', event.due_date_label) +
      detailRow('Total Bill Amount', event.statement_amount_label) +
      detailRow('Minimum Amount Due', event.minimum_due_label) +
      detailRow('Paid Amount', event.paid_amount_label) +
      detailRow('Outstanding Amount', event.outstanding_amount_label) +
      detailRow('Payment Status', event.payment_status)
    );
    if (event.can_view_bill && event.view_bill_url) {
      $('#ccCalViewBillBtn').attr('href', event.view_bill_url).removeClass('is-hidden');
    } else {
      $('#ccCalViewBillBtn').addClass('is-hidden');
    }
    if (event.can_record_payment && event.record_payment_url) {
      $('#ccCalPayBtn').attr('href', event.record_payment_url).removeClass('is-hidden');
    } else {
      $('#ccCalPayBtn').addClass('is-hidden');
    }
    $('#ccCalModal').modal('show');
  }

  $(document).on('click', '[data-event-key]', function () {
    openEvent(String($(this).attr('data-event-key') || ''));
  });
  $(document).on('click', '[data-day]', function () {
    var date = String($(this).attr('data-day') || '');
    var day = (boot.days || []).filter(function (row) { return row.date === date; })[0];
    if (day && day.keys && day.keys[0]) openEvent(day.keys[0]);
  });

  if (window.MZ_EMBED && window.parent && window.parent !== window) {
    document.addEventListener('click', function (event) {
      var link = event.target && event.target.closest ? event.target.closest('a[href]') : null;
      if (!link || link.getAttribute('target') === '_blank') return;
      var href = String(link.getAttribute('href') || '');
      if (href.indexOf('credit_cards/') !== 0 || href.indexOf('credit_cards/due_calendar.php') === 0) return;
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
})(jQuery);
</script>
JS;

$ccPageTitle = 'Due Calendar';
$ccPageSubtitle = 'Credit Card Management';
$ccBodyClass = 'cc-due-calendar-page';
include __DIR__ . '/_layout.php';
