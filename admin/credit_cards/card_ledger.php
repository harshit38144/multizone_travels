<?php
/**
 * Card Ledger — chronological debit, credit and running balance for one card.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['role']) || (string) $_SESSION['role'] !== '1') {
    header('Location: ../index.php');
    exit;
}
require_once __DIR__ . '/../connection.php';
require_once __DIR__ . '/includes/credit_card_ledger_db.php';

ccEnsureCreditCardTables($conn);
$cards = ccLedgerCardOptions($conn);
$preselectCardId = (int) ($_GET['card_id'] ?? 0);
if ($preselectCardId <= 0 && $cards) {
    $preselectCardId = (int) $cards[0]['id'];
}
$fy = trim((string) ($_GET['fy'] ?? ccLedgerCurrentFinancialYear()));
$filters = ccLedgerFiltersFromRequest([
    'card_id' => $preselectCardId,
    'fy' => $fy,
    'date_from' => $_GET['date_from'] ?? '',
    'date_to' => $_GET['date_to'] ?? '',
]);
$ledger = ccBuildCardLedger($conn, $filters);
$summary = $ledger['summary'];
$entries = $ledger['entries'];
$years = $ledger['years'];
$selectedCard = null;
foreach ($cards as $card) {
    if ((int) $card['id'] === $preselectCardId) {
        $selectedCard = $card;
        break;
    }
}
$fyBounds = ccLedgerFyBounds($filters['fy']);
$dateFromLabel = $filters['date_from'] !== '' ? ccFormatDateDmy($filters['date_from']) : ($fyBounds[0] !== '' ? ccFormatDateDmy($fyBounds[0]) : '');
$dateToLabel = $filters['date_to'] !== '' ? ccFormatDateDmy($filters['date_to']) : ($fyBounds[1] !== '' ? ccFormatDateDmy($fyBounds[1]) : '');

function ccRenderLedgerRow(array $entry, $index): string
{
    ob_start();
    ?>
    <tr data-key="<?= htmlspecialchars($entry['key'], ENT_QUOTES, 'UTF-8') ?>">
        <td><?= (int) $index ?></td>
        <td><?= htmlspecialchars($entry['txn_date_label'], ENT_QUOTES, 'UTF-8') ?></td>
        <td><span class="cc-led-type is-<?= htmlspecialchars($entry['txn_type_key'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($entry['txn_type'], ENT_QUOTES, 'UTF-8') ?></span></td>
        <td><?= htmlspecialchars($entry['particulars'], ENT_QUOTES, 'UTF-8') ?></td>
        <td><?= htmlspecialchars($entry['reference_no'] ?: '—', ENT_QUOTES, 'UTF-8') ?></td>
        <td class="cc-led-debit"><?= htmlspecialchars($entry['debit_label'], ENT_QUOTES, 'UTF-8') ?></td>
        <td class="cc-led-credit"><?= htmlspecialchars($entry['credit_label'], ENT_QUOTES, 'UTF-8') ?></td>
        <td class="cc-led-balance"><?= htmlspecialchars($entry['running_balance_label'], ENT_QUOTES, 'UTF-8') ?></td>
        <td>
            <a class="cc-led-act" href="<?= htmlspecialchars($entry['open_url'], ENT_QUOTES, 'UTF-8') ?>" title="<?= htmlspecialchars($entry['open_label'], ENT_QUOTES, 'UTF-8') ?>">
                <i class="far fa-eye"></i>
            </a>
        </td>
    </tr>
    <?php
    return (string) ob_get_clean();
}

ob_start();
?>
<div class="cc-led-page">
    <div class="cc-led-head">
        <div class="cc-led-head-left">
            <a href="credit_cards/dashboard.php" class="cc-led-back" title="Back to Dashboard" aria-label="Back to Dashboard" data-mz-tab-title="Dashboard"><i class="fas fa-arrow-left"></i></a>
            <div>
                <h1 class="cc-led-title">Card Ledger</h1>
                <nav class="cc-led-crumb" aria-label="Breadcrumb">
                    <a href="credit_cards/dashboard.php">Dashboard</a>
                    <span class="sep">›</span>
                    <span class="current">Card Ledger</span>
                </nav>
            </div>
        </div>
        <div class="cc-led-head-actions">
            <button type="button" class="btn cc-led-tool" id="ccLedPrintBtn"><i class="fas fa-print"></i> Print</button>
            <button type="button" class="btn cc-led-tool" id="ccLedExcelBtn"><i class="fas fa-file-excel"></i> Excel Export</button>
            <button type="button" class="btn cc-led-tool" id="ccLedPdfBtn"><i class="fas fa-file-pdf"></i> PDF Export</button>
        </div>
    </div>

    <div class="cc-led-toolbar">
        <div class="cc-led-card-field">
            <label for="ccLedCardSearch">Select Credit Card</label>
            <div class="cc-led-card-combo" id="ccLedCardCombo">
                <div class="cc-led-input has-card">
                    <span class="cc-led-mini-card" aria-hidden="true"></span>
                    <input type="hidden" id="ccLedCardId" value="<?= (int) $preselectCardId ?>">
                    <input type="text" class="form-control" id="ccLedCardSearch" placeholder="Search card, bank or last 4 digits" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="ccLedCardMenu" value="<?= htmlspecialchars($selectedCard['label'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                    <i class="fas fa-chevron-down caret"></i>
                </div>
                <div class="cc-led-card-menu" id="ccLedCardMenu" hidden></div>
            </div>
        </div>
        <div class="cc-led-filters">
            <input type="text" class="cc-led-date" id="ccLedDateFrom" placeholder="From DD/MM/YYYY" maxlength="10" value="<?= htmlspecialchars($dateFromLabel, ENT_QUOTES, 'UTF-8') ?>">
            <input type="text" class="cc-led-date" id="ccLedDateTo" placeholder="To DD/MM/YYYY" maxlength="10" value="<?= htmlspecialchars($dateToLabel, ENT_QUOTES, 'UTF-8') ?>">
            <div class="cc-led-select">
                <select id="ccLedFy" aria-label="Financial Year Filter">
                    <option value="">All Years</option>
                    <?php foreach ($years as $year): ?>
                        <option value="<?= htmlspecialchars($year, ENT_QUOTES, 'UTF-8') ?>"<?= $year === $filters['fy'] ? ' selected' : '' ?>><?= htmlspecialchars($year, ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="button" class="btn cc-led-tool" id="ccLedApplyBtn">Apply</button>
            <button type="button" class="btn cc-led-tool" id="ccLedResetBtn">Reset Filters</button>
        </div>
    </div>

    <div class="cc-led-kpis">
        <div class="cc-led-kpi"><span class="cc-led-kpi-icon tone-blue"><i class="fas fa-folder-open"></i></span><div><div class="k">Opening Balance</div><div class="v" id="ccLedKpiOpening"><?= htmlspecialchars($summary['opening_balance_label'], ENT_QUOTES, 'UTF-8') ?></div></div></div>
        <div class="cc-led-kpi"><span class="cc-led-kpi-icon tone-red"><i class="fas fa-arrow-up"></i></span><div><div class="k">Total Debits</div><div class="v" id="ccLedKpiDebits"><?= htmlspecialchars($summary['total_debits_label'], ENT_QUOTES, 'UTF-8') ?></div></div></div>
        <div class="cc-led-kpi"><span class="cc-led-kpi-icon tone-green"><i class="fas fa-arrow-down"></i></span><div><div class="k">Total Payments</div><div class="v" id="ccLedKpiPayments"><?= htmlspecialchars($summary['total_payments_label'], ENT_QUOTES, 'UTF-8') ?></div></div></div>
        <div class="cc-led-kpi"><span class="cc-led-kpi-icon tone-orange"><i class="fas fa-undo"></i></span><div><div class="k">Total Refunds</div><div class="v" id="ccLedKpiRefunds"><?= htmlspecialchars($summary['total_refunds_label'], ENT_QUOTES, 'UTF-8') ?></div></div></div>
        <div class="cc-led-kpi"><span class="cc-led-kpi-icon tone-slate"><i class="fas fa-balance-scale"></i></span><div><div class="k">Closing Balance</div><div class="v" id="ccLedKpiClosing"><?= htmlspecialchars($summary['closing_balance_label'], ENT_QUOTES, 'UTF-8') ?></div></div></div>
    </div>

    <div class="cc-led-panel">
        <div class="cc-led-table-wrap<?= $entries ? '' : ' is-hidden' ?>">
            <table class="cc-led-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Date</th>
                        <th>Transaction Type</th>
                        <th>Particulars</th>
                        <th>Reference Number</th>
                        <th>Debit Amount</th>
                        <th>Credit Amount</th>
                        <th>Running Balance</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="ccLedTableBody">
                    <?php foreach ($entries as $i => $entry) { echo ccRenderLedgerRow($entry, $i + 1); } ?>
                </tbody>
            </table>
        </div>
        <div class="cc-led-empty<?= $entries ? ' is-hidden' : '' ?>" id="ccLedEmpty">
            <div class="cc-led-empty-icon"><i class="fas fa-book"></i></div>
            <h3>No ledger entries yet</h3>
            <p>Select a credit card to view monthly charges, payments, refunds, adjustments and reversals in date order.</p>
        </div>
        <div class="cc-led-foot">
            <span id="ccLedShowing"><?= $entries ? ('Showing 1 to ' . count($entries) . ' of ' . count($entries) . ' entries') : 'Showing 0 of 0 entries' ?></span>
        </div>
    </div>
</div>
<?php
$ccBodyHtml = ob_get_clean();

$ccExtraHead = <<<'CSS'
<style>
.cc-led-page { --cc-red:#e11d2e; --cc-border:#e7ebf1; --cc-text:#0f172a; --cc-muted:#64748b; padding:.35rem 0 1.5rem; }
.cc-led-head { display:flex; justify-content:space-between; gap:1rem; flex-wrap:wrap; margin-bottom:1rem; }
.cc-led-head-left { display:flex; gap:.75rem; }
.cc-led-back { width:36px; height:36px; border-radius:8px; border:1px solid #e2e8f0; background:#fff; color:#475569; display:inline-flex; align-items:center; justify-content:center; text-decoration:none; }
.cc-led-title { margin:0; font-size:1.45rem; font-weight:750; }
.cc-led-crumb { margin-top:.3rem; font-size:.8rem; color:var(--cc-muted); display:flex; gap:.3rem; flex-wrap:wrap; }
.cc-led-crumb a { color:var(--cc-muted); text-decoration:none; }
.cc-led-head-actions, .cc-led-filters { display:flex; gap:.45rem; flex-wrap:wrap; align-items:center; }
.cc-led-tool { height:40px; border-radius:10px; font-size:.84rem; font-weight:650; padding:0 .85rem; display:inline-flex; align-items:center; gap:.4rem; border:1px solid #e2e8f0; background:#fff; color:#334155; }
.cc-led-toolbar { display:flex; flex-direction:column; gap:.75rem; margin-bottom:.9rem; }
.cc-led-card-field label { display:block; font-size:.78rem; font-weight:700; color:#334155; margin-bottom:.3rem; }
.cc-led-card-combo { position:relative; max-width:460px; }
.cc-led-input { position:relative; }
.cc-led-input .form-control, .cc-led-date, .cc-led-select select { height:40px; border:1px solid #e2e8f0; border-radius:10px; background:#fff; }
.cc-led-input .form-control { padding-left:2.4rem; padding-right:2rem; }
.cc-led-mini-card { position:absolute; left:.7rem; top:50%; transform:translateY(-50%); width:22px; height:15px; border-radius:4px; background:linear-gradient(135deg,#e11d2e,#9f1239); }
.cc-led-input .caret { position:absolute; right:.8rem; top:50%; transform:translateY(-50%); color:#94a3b8; }
.cc-led-card-menu { position:absolute; left:0; right:0; top:calc(100% + 4px); z-index:20; max-height:220px; overflow:auto; background:#fff; border:1px solid #e2e8f0; border-radius:10px; box-shadow:0 12px 28px rgba(15,23,42,.14); }
.cc-led-card-option, .cc-led-card-empty { display:block; width:100%; border:0; background:#fff; text-align:left; padding:.55rem .8rem; font-size:.86rem; color:#0f172a; cursor:pointer; }
.cc-led-card-option:hover, .cc-led-card-option.is-active { background:#fff1f2; }
.cc-led-card-empty { color:#64748b; cursor:default; }
.cc-led-date, .cc-led-select select { padding:0 .8rem; min-width:140px; }
.cc-led-kpis { display:grid; grid-template-columns:repeat(5,minmax(0,1fr)); gap:.7rem; margin-bottom:.9rem; }
.cc-led-kpi { background:#fff; border:1px solid var(--cc-border); border-radius:14px; padding:.85rem .9rem; display:flex; gap:.75rem; align-items:center; }
.cc-led-kpi-icon { width:42px; height:42px; border-radius:12px; display:inline-flex; align-items:center; justify-content:center; }
.cc-led-kpi-icon.tone-red { background:#fee2e2; color:#dc2626; }
.cc-led-kpi-icon.tone-green { background:#dcfce7; color:#16a34a; }
.cc-led-kpi-icon.tone-blue { background:#dbeafe; color:#2563eb; }
.cc-led-kpi-icon.tone-orange { background:#ffedd5; color:#ea580c; }
.cc-led-kpi-icon.tone-slate { background:#e2e8f0; color:#334155; }
.cc-led-kpi .k { font-size:.72rem; font-weight:650; color:var(--cc-muted); text-transform:uppercase; }
.cc-led-kpi .v { font-size:1.05rem; font-weight:750; }
.cc-led-panel { background:#fff; border:1px solid var(--cc-border); border-radius:14px; overflow:hidden; }
.cc-led-table-wrap { overflow:auto; }
.cc-led-table-wrap.is-hidden, .cc-led-empty.is-hidden { display:none; }
.cc-led-table { width:100%; border-collapse:collapse; min-width:1180px; }
.cc-led-table th { background:#fff1f2; font-size:.74rem; text-transform:uppercase; padding:.8rem; text-align:left; white-space:nowrap; }
.cc-led-table td { padding:.8rem; border-bottom:1px solid #f1f5f9; font-size:.86rem; vertical-align:middle; }
.cc-led-type { display:inline-flex; padding:.22rem .55rem; border-radius:999px; font-size:.72rem; font-weight:750; background:#f1f5f9; color:#334155; }
.cc-led-type.is-charge, .cc-led-type.is-adjustment, .cc-led-type.is-reversal { background:#fee2e2; color:#b91c1c; }
.cc-led-type.is-payment, .cc-led-type.is-refund { background:#dcfce7; color:#15803d; }
.cc-led-debit { font-weight:750; color:#dc2626; white-space:nowrap; }
.cc-led-credit { font-weight:750; color:#16a34a; white-space:nowrap; }
.cc-led-balance { font-weight:750; white-space:nowrap; }
.cc-led-act { width:30px; height:30px; border-radius:8px; border:1px solid #e2e8f0; background:#fff; display:inline-flex; align-items:center; justify-content:center; color:#2563eb; text-decoration:none; }
.cc-led-empty { padding:2.4rem 1.25rem; text-align:center; }
.cc-led-empty-icon { width:52px; height:52px; margin:0 auto .85rem; border-radius:14px; display:flex; align-items:center; justify-content:center; background:#fff1f2; color:#e11d2e; }
.cc-led-foot { display:flex; justify-content:space-between; padding:.85rem 1rem; border-top:1px solid #f1f5f9; color:var(--cc-muted); font-size:.82rem; }
@media (max-width:1199.98px) { .cc-led-kpis { grid-template-columns:repeat(3,minmax(0,1fr)); } }
@media (max-width:767.98px) { .cc-led-kpis { grid-template-columns:1fr; } }
</style>
CSS;

$ccExtraFooter = '<script>window.CC_LED_BOOT = ' . json_encode([
        'cards' => $cards,
        'card_id' => $preselectCardId,
        'fy' => $filters['fy'],
        'date_from' => $dateFromLabel,
        'date_to' => $dateToLabel,
        'entries' => $entries,
        'summary' => $summary,
        'years' => $years,
        'endpoint' => 'credit_cards/ajax/card_ledger.php',
        'default_fy' => ccLedgerCurrentFinancialYear(),
    ], JSON_UNESCAPED_UNICODE) . ';</script>' . "\n" . <<<'JS'
<script>
(function ($) {
  var boot = window.CC_LED_BOOT || {};
  var cards = Array.isArray(boot.cards) ? boot.cards : [];
  var entries = Array.isArray(boot.entries) ? boot.entries.slice() : [];
  var endpoint = String(boot.endpoint || 'credit_cards/ajax/card_ledger.php');
  var cardHighlight = -1;

  function escapeHtml(value) {
    return String(value == null ? '' : value).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  }

  function maskDmy(value) {
    var digits = String(value || '').replace(/\D+/g, '').slice(0, 8);
    if (digits.length >= 5) return digits.slice(0, 2) + '/' + digits.slice(2, 4) + '/' + digits.slice(4);
    if (digits.length >= 3) return digits.slice(0, 2) + '/' + digits.slice(2);
    return digits;
  }

  function currentFilters() {
    return {
      card_id: $('#ccLedCardId').val() || '',
      fy: $('#ccLedFy').val() || '',
      date_from: $('#ccLedDateFrom').val() || '',
      date_to: $('#ccLedDateTo').val() || ''
    };
  }

  function closeCardMenu() {
    $('#ccLedCardMenu').attr('hidden', true).empty();
    $('#ccLedCardSearch').attr('aria-expanded', 'false');
    cardHighlight = -1;
  }

  function renderCardMenu() {
    var query = String($('#ccLedCardSearch').val() || '').trim().toLowerCase();
    var matches = cards.filter(function (card) {
      var hay = String((card.label || '') + ' ' + (card.card_name || '') + ' ' + (card.bank_name || '') + ' ' + (card.last4 || '')).toLowerCase();
      return !query || hay.indexOf(query) !== -1;
    });
    var html = '';
    matches.forEach(function (card, index) {
      html += '<button type="button" class="cc-led-card-option' + (index === cardHighlight ? ' is-active' : '') + '" data-card-id="' + card.id + '">' + escapeHtml(card.label) + '</button>';
    });
    if (!matches.length) html = '<div class="cc-led-card-empty">No matching cards</div>';
    $('#ccLedCardMenu').html(html).removeAttr('hidden');
    $('#ccLedCardSearch').attr('aria-expanded', 'true');
  }

  function selectCard(id) {
    var card = null;
    cards.forEach(function (item) { if (String(item.id) === String(id)) card = item; });
    if (!card) return;
    $('#ccLedCardId').val(card.id);
    $('#ccLedCardSearch').val(card.label);
    closeCardMenu();
    loadLedger();
  }

  function renderRows(rows) {
    var html = '';
    rows.forEach(function (entry, idx) {
      html += '<tr data-key="' + escapeHtml(entry.key) + '">' +
        '<td>' + (idx + 1) + '</td>' +
        '<td>' + escapeHtml(entry.txn_date_label) + '</td>' +
        '<td><span class="cc-led-type is-' + escapeHtml(entry.txn_type_key) + '">' + escapeHtml(entry.txn_type) + '</span></td>' +
        '<td>' + escapeHtml(entry.particulars) + '</td>' +
        '<td>' + escapeHtml(entry.reference_no || '—') + '</td>' +
        '<td class="cc-led-debit">' + escapeHtml(entry.debit_label) + '</td>' +
        '<td class="cc-led-credit">' + escapeHtml(entry.credit_label) + '</td>' +
        '<td class="cc-led-balance">' + escapeHtml(entry.running_balance_label) + '</td>' +
        '<td><a class="cc-led-act" href="' + escapeHtml(entry.open_url) + '" title="' + escapeHtml(entry.open_label) + '"><i class="far fa-eye"></i></a></td>' +
      '</tr>';
    });
    $('#ccLedTableBody').html(html);
    $('#ccLedEmpty').toggleClass('is-hidden', rows.length > 0);
    $('.cc-led-table-wrap').toggleClass('is-hidden', rows.length === 0);
    $('#ccLedShowing').text(rows.length ? ('Showing 1 to ' + rows.length + ' of ' + rows.length + ' entries') : 'Showing 0 of 0 entries');
  }

  function renderSummary(summary) {
    summary = summary || {};
    $('#ccLedKpiOpening').text(summary.opening_balance_label || '₹0');
    $('#ccLedKpiDebits').text(summary.total_debits_label || '₹0');
    $('#ccLedKpiPayments').text(summary.total_payments_label || '₹0');
    $('#ccLedKpiRefunds').text(summary.total_refunds_label || '₹0');
    $('#ccLedKpiClosing').text(summary.closing_balance_label || '₹0');
  }

  function fillYears(years, selected) {
    var html = '<option value="">All Years</option>';
    (years || []).forEach(function (year) {
      html += '<option value="' + escapeHtml(year) + '"' + (year === selected ? ' selected' : '') + '>' + escapeHtml(year) + '</option>';
    });
    $('#ccLedFy').html(html);
  }

  function loadLedger() {
    $.ajax({ url: endpoint, method: 'POST', dataType: 'json', data: $.extend({ action: 'list' }, currentFilters()) })
      .done(function (res) {
        if (!res || !res.success) return;
        entries = Array.isArray(res.entries) ? res.entries : [];
        renderRows(entries);
        renderSummary(res.summary || {});
        if (Array.isArray(res.years)) fillYears(res.years, $('#ccLedFy').val() || '');
      });
  }

  function exportUrl(action) {
    return endpoint + '?' + $.param($.extend({ action: action }, currentFilters()));
  }

  $('#ccLedCardSearch').on('focus input', renderCardMenu);
  $('#ccLedCardSearch').on('keydown', function (e) {
    var options = $('#ccLedCardMenu .cc-led-card-option');
    if (e.key === 'ArrowDown') { e.preventDefault(); cardHighlight = Math.min(options.length - 1, cardHighlight + 1); renderCardMenu(); }
    if (e.key === 'ArrowUp') { e.preventDefault(); cardHighlight = Math.max(0, cardHighlight - 1); renderCardMenu(); }
    if (e.key === 'Enter') {
      e.preventDefault();
      var chosen = options.eq(Math.max(0, cardHighlight));
      if (chosen.length) selectCard(chosen.attr('data-card-id'));
    }
    if (e.key === 'Escape') closeCardMenu();
  });
  $('#ccLedCardMenu').on('mousedown', '.cc-led-card-option', function (e) {
    e.preventDefault();
    selectCard($(this).attr('data-card-id'));
  });
  $(document).on('click', function (e) {
    if (!$(e.target).closest('#ccLedCardCombo').length) closeCardMenu();
  });
  $('#ccLedDateFrom, #ccLedDateTo').on('input', function () { this.value = maskDmy(this.value); });
  $('#ccLedFy').on('change', function () {
    var fy = String($(this).val() || '');
    var match = fy.match(/^(\d{4})-(\d{2})$/);
    if (match) {
      $('#ccLedDateFrom').val('01/04/' + match[1]);
      $('#ccLedDateTo').val('31/03/' + (parseInt(match[1], 10) + 1));
    }
    loadLedger();
  });
  $('#ccLedApplyBtn').on('click', loadLedger);
  $('#ccLedResetBtn').on('click', function () {
    var fy = String(boot.default_fy || '');
    $('#ccLedFy').val(fy);
    var match = fy.match(/^(\d{4})-(\d{2})$/);
    if (match) {
      $('#ccLedDateFrom').val('01/04/' + match[1]);
      $('#ccLedDateTo').val('31/03/' + (parseInt(match[1], 10) + 1));
    } else {
      $('#ccLedDateFrom, #ccLedDateTo').val('');
    }
    loadLedger();
  });
  $('#ccLedExcelBtn').on('click', function () { window.location.href = exportUrl('export_excel'); });
  $('#ccLedPdfBtn').on('click', function () { window.location.href = exportUrl('export_pdf'); });
  $('#ccLedPrintBtn').on('click', function () { window.open(exportUrl('print'), '_blank'); });
})(jQuery);
</script>
JS;

$ccPageTitle = 'Card Ledger';
$ccBodyClass = 'cc-card-ledger-page';
include __DIR__ . '/_layout.php';
