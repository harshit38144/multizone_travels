<?php
/**
 * Credit Card Reports — card, bank, bill, payment, outstanding, overdue, utilization, rewards, FY and ledger.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['role']) || (string) $_SESSION['role'] !== '1') {
    header('Location: ../index.php');
    exit;
}
require_once __DIR__ . '/../connection.php';
require_once __DIR__ . '/includes/credit_card_reports_db.php';

ccEnsureCreditCardTables($conn);
$filters = ccReportFiltersFromRequest($_GET);
$report = ccBuildCreditCardReport($conn, $filters);
$cards = ccLedgerCardOptions($conn);
$banks = ccFetchBanks($conn);
$months = ccBillMonthOptions();
$years = ccDashboardYearOptions($conn);
$statuses = ccReportPaymentStatusOptions();
$catalog = ccReportCatalog();
$dateFromLabel = $filters['date_from'] !== '' ? ccFormatDateDmy($filters['date_from']) : '';
$dateToLabel = $filters['date_to'] !== '' ? ccFormatDateDmy($filters['date_to']) : '';

ob_start();
?>
<div class="cc-rp-page">
    <div class="cc-rp-head">
        <div class="cc-rp-head-left">
            <a href="credit_cards/dashboard.php" class="cc-rp-back" title="Back to Dashboard" aria-label="Back to Dashboard" data-mz-tab-title="Dashboard"><i class="fas fa-arrow-left"></i></a>
            <div>
                <h1 class="cc-rp-title">Reports</h1>
                <nav class="cc-rp-crumb" aria-label="Breadcrumb">
                    <a href="credit_cards/dashboard.php">Dashboard</a>
                    <span class="sep">›</span>
                    <span class="current">Reports</span>
                </nav>
            </div>
        </div>
        <div class="cc-rp-head-actions">
            <button type="button" class="btn cc-rp-tool" id="ccRpExcelBtn"><i class="fas fa-file-excel"></i> Excel Export</button>
            <button type="button" class="btn cc-rp-tool" id="ccRpPdfBtn"><i class="fas fa-file-pdf"></i> PDF Export</button>
            <button type="button" class="btn cc-rp-tool" id="ccRpPrintBtn"><i class="fas fa-print"></i> Print</button>
        </div>
    </div>

    <div class="cc-rp-tabs" id="ccRpTabs">
        <?php foreach ($catalog as $key => $label): ?>
            <button type="button" class="cc-rp-tab<?= $key === $filters['report'] ? ' is-active' : '' ?>" data-report="<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></button>
        <?php endforeach; ?>
    </div>

    <div class="cc-rp-kpis" id="ccRpKpis">
        <?php foreach ($report['summary'] as $item): ?>
            <div class="cc-rp-kpi"><div class="k"><?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?></div><div class="v"><?= htmlspecialchars($item['value'], ENT_QUOTES, 'UTF-8') ?></div></div>
        <?php endforeach; ?>
    </div>

    <div class="cc-rp-toolbar">
        <div class="cc-rp-search">
            <i class="fas fa-search"></i>
            <input type="search" id="ccRpSearch" placeholder="Search this report..." autocomplete="off">
        </div>
        <div class="cc-rp-filters">
            <div class="cc-rp-select">
                <select id="ccRpCard" aria-label="Select Credit Card">
                    <option value="">All Cards</option>
                    <?php foreach ($cards as $card): ?>
                        <option value="<?= (int) $card['id'] ?>"<?= (int) $card['id'] === (int) $filters['card_id'] ? ' selected' : '' ?>><?= htmlspecialchars($card['label'], ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="cc-rp-select">
                <select id="ccRpBank" aria-label="Select Bank">
                    <option value="">All Banks</option>
                    <?php foreach ($banks as $bank): ?>
                        <option value="<?= htmlspecialchars($bank['name'], ENT_QUOTES, 'UTF-8') ?>"<?= $bank['name'] === $filters['bank'] ? ' selected' : '' ?>><?= htmlspecialchars($bank['name'], ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="cc-rp-select">
                <select id="ccRpMonth" aria-label="Billing Month">
                    <option value="">All Months</option>
                    <?php foreach ($months as $month): ?>
                        <option value="<?= htmlspecialchars($month['value'], ENT_QUOTES, 'UTF-8') ?>"<?= $month['value'] === $filters['month'] ? ' selected' : '' ?>><?= htmlspecialchars($month['label'], ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="cc-rp-select">
                <select id="ccRpFy" aria-label="Financial Year">
                    <option value="">All Years</option>
                    <?php foreach ($years as $year): ?>
                        <option value="<?= htmlspecialchars($year, ENT_QUOTES, 'UTF-8') ?>"<?= $year === $filters['fy'] ? ' selected' : '' ?>><?= htmlspecialchars($year, ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="cc-rp-select">
                <select id="ccRpStatus" aria-label="Payment Status">
                    <option value="">All Statuses</option>
                    <?php foreach ($statuses as $statusKey => $statusLabel): ?>
                        <option value="<?= htmlspecialchars($statusKey, ENT_QUOTES, 'UTF-8') ?>"<?= $statusKey === $filters['payment_status'] ? ' selected' : '' ?>><?= htmlspecialchars($statusLabel, ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <input type="text" class="cc-rp-date" id="ccRpDateFrom" placeholder="From DD/MM/YYYY" maxlength="10" value="<?= htmlspecialchars($dateFromLabel, ENT_QUOTES, 'UTF-8') ?>">
            <input type="text" class="cc-rp-date" id="ccRpDateTo" placeholder="To DD/MM/YYYY" maxlength="10" value="<?= htmlspecialchars($dateToLabel, ENT_QUOTES, 'UTF-8') ?>">
            <button type="button" class="btn cc-rp-save" id="ccRpApplyBtn">Apply</button>
            <button type="button" class="btn cc-rp-tool" id="ccRpResetBtn">Reset Filters</button>
        </div>
    </div>

    <div class="cc-rp-panel">
        <div class="cc-rp-panel-head">
            <h2 id="ccRpReportTitle"><?= htmlspecialchars($report['title'], ENT_QUOTES, 'UTF-8') ?></h2>
            <span id="ccRpRecordCount"><?= (int) $report['record_count'] ?> records</span>
        </div>
        <div class="cc-rp-table-wrap<?= $report['rows'] ? '' : ' is-hidden' ?>">
            <table class="cc-rp-table">
                <thead id="ccRpTableHead"></thead>
                <tbody id="ccRpTableBody"></tbody>
            </table>
        </div>
        <div class="cc-rp-empty<?= $report['rows'] ? ' is-hidden' : '' ?>" id="ccRpEmpty">
            <div class="cc-rp-empty-icon"><i class="fas fa-chart-bar"></i></div>
            <h3>No records match this report</h3>
            <p>Adjust the filters or add bills, payments and rewards to generate live report rows.</p>
        </div>
        <div class="cc-rp-foot">
            <span id="ccRpShowing">Showing 0 of 0 entries</span>
            <div class="cc-rp-pager" id="ccRpPager"></div>
        </div>
    </div>
</div>
<?php
$ccBodyHtml = ob_get_clean();

$ccExtraHead = '<link rel="stylesheet" href="plugins/sweetalert2/sweetalert2.min.css">' . <<<'CSS'
<style>
.cc-rp-page { --cc-red:#e11d2e; --cc-border:#e7ebf1; --cc-text:#0f172a; --cc-muted:#64748b; padding:.35rem 0 1.5rem; }
.cc-rp-head { display:flex; justify-content:space-between; gap:1rem; flex-wrap:wrap; margin-bottom:1rem; }
.cc-rp-head-left { display:flex; gap:.75rem; }
.cc-rp-back { width:36px; height:36px; border-radius:8px; border:1px solid #e2e8f0; background:#fff; color:#475569; display:inline-flex; align-items:center; justify-content:center; text-decoration:none; }
.cc-rp-title { margin:0; font-size:1.45rem; font-weight:750; }
.cc-rp-crumb { margin-top:.3rem; font-size:.8rem; color:var(--cc-muted); display:flex; gap:.3rem; flex-wrap:wrap; }
.cc-rp-crumb a { color:var(--cc-muted); text-decoration:none; }
.cc-rp-head-actions, .cc-rp-filters, .cc-rp-tabs { display:flex; gap:.45rem; flex-wrap:wrap; }
.cc-rp-tabs { margin-bottom:.9rem; }
.cc-rp-tab { height:36px; border:1px solid #e2e8f0; background:#fff; color:#334155; border-radius:999px; font-size:.78rem; font-weight:650; padding:0 .8rem; }
.cc-rp-tab.is-active { background:#fff1f2; border-color:#fecdd3; color:#be123c; }
.cc-rp-tool, .cc-rp-save { height:40px; border-radius:10px; font-size:.84rem; font-weight:650; padding:0 .85rem; display:inline-flex; align-items:center; gap:.4rem; }
.cc-rp-tool { border:1px solid #e2e8f0; background:#fff; color:#334155; }
.cc-rp-save { border:1px solid #e11d2e; background:#e11d2e; color:#fff; }
.cc-rp-kpis { display:grid; grid-template-columns:repeat(auto-fit,minmax(160px,1fr)); gap:.7rem; margin-bottom:.9rem; }
.cc-rp-kpi { background:#fff; border:1px solid var(--cc-border); border-radius:14px; padding:.85rem .9rem; }
.cc-rp-kpi .k { font-size:.72rem; font-weight:650; color:var(--cc-muted); text-transform:uppercase; }
.cc-rp-kpi .v { font-size:1.05rem; font-weight:750; margin-top:.2rem; }
.cc-rp-toolbar { display:flex; flex-direction:column; gap:.7rem; margin-bottom:.85rem; }
.cc-rp-search { position:relative; max-width:460px; }
.cc-rp-search i { position:absolute; left:.85rem; top:50%; transform:translateY(-50%); color:#94a3b8; }
.cc-rp-search input, .cc-rp-date, .cc-rp-select select { height:40px; border:1px solid #e2e8f0; border-radius:10px; background:#fff; }
.cc-rp-search input { width:100%; padding:0 1rem 0 2.35rem; }
.cc-rp-select select, .cc-rp-date { padding:0 .8rem; min-width:140px; }
.cc-rp-panel { background:#fff; border:1px solid var(--cc-border); border-radius:14px; overflow:hidden; }
.cc-rp-panel-head { display:flex; justify-content:space-between; gap:.5rem; padding:.9rem 1rem; border-bottom:1px solid #f1f5f9; }
.cc-rp-panel-head h2 { margin:0; font-size:.98rem; font-weight:750; }
.cc-rp-panel-head span { color:var(--cc-muted); font-size:.78rem; font-weight:650; }
.cc-rp-table-wrap { overflow:auto; }
.cc-rp-table-wrap.is-hidden, .cc-rp-empty.is-hidden { display:none; }
.cc-rp-table { width:100%; border-collapse:collapse; min-width:1100px; }
.cc-rp-table th { background:#fff1f2; font-size:.74rem; text-transform:uppercase; padding:.8rem; text-align:left; white-space:nowrap; cursor:pointer; }
.cc-rp-table td { padding:.8rem; border-bottom:1px solid #f1f5f9; font-size:.86rem; vertical-align:middle; }
.cc-rp-empty { padding:2.4rem 1.25rem; text-align:center; }
.cc-rp-empty-icon { width:52px; height:52px; margin:0 auto .85rem; border-radius:14px; display:flex; align-items:center; justify-content:center; background:#fff1f2; color:#e11d2e; }
.cc-rp-foot { display:flex; justify-content:space-between; padding:.85rem 1rem; border-top:1px solid #f1f5f9; color:var(--cc-muted); font-size:.82rem; }
.cc-rp-pager { display:inline-flex; gap:.3rem; }
.cc-page-btn { min-width:32px; height:32px; border-radius:8px; border:1px solid #e2e8f0; background:#fff; }
.cc-page-btn.is-active { background:#e11d2e; border-color:#e11d2e; color:#fff; }
@media (max-width:767.98px) { .cc-rp-kpis { grid-template-columns:1fr 1fr; } }
</style>
CSS;

$ccExtraFooter = '<script src="plugins/sweetalert2/sweetalert2.min.js"></script>' . "\n"
    . '<script>window.CC_RP_BOOT = ' . json_encode([
        'endpoint' => 'credit_cards/ajax/reports.php',
        'report' => $report,
        'filters' => $filters,
        'page_size' => 10,
    ], JSON_UNESCAPED_UNICODE) . ';</script>' . "\n" . <<<'JS'
<script>
(function ($) {
  var boot = window.CC_RP_BOOT || {};
  var endpoint = String(boot.endpoint || 'credit_cards/ajax/reports.php');
  var report = boot.report || { columns: [], rows: [], summary: [], title: 'Reports', record_count: 0 };
  var currentReport = String((boot.filters && boot.filters.report) || 'card_wise');
  var pageSize = parseInt(boot.page_size, 10) || 10;
  var currentPage = 1;
  var sortKey = '';
  var sortDir = 'asc';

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
      report: currentReport,
      card_id: $('#ccRpCard').val() || '',
      bank: $('#ccRpBank').val() || '',
      month: $('#ccRpMonth').val() || '',
      fy: $('#ccRpFy').val() || '',
      payment_status: $('#ccRpStatus').val() || '',
      date_from: $('#ccRpDateFrom').val() || '',
      date_to: $('#ccRpDateTo').val() || '',
      q: $('#ccRpSearch').val() || '',
      sort: sortKey,
      dir: sortDir
    };
  }
  function displayValue(row, column) {
    var key = column.key;
    if (row[key + '_label']) return row[key + '_label'];
    if (key === 'bill_date' && row.bill_date_label) return row.bill_date_label;
    if (key === 'due_date' && row.due_date_label) return row.due_date_label;
    if (key === 'payment_date' && row.payment_date_label) return row.payment_date_label;
    if (key === 'txn_date' && row.txn_date_label) return row.txn_date_label;
    return row[key] == null ? '' : row[key];
  }
  function renderPager(total) {
    var pages = Math.max(1, Math.ceil((total || 1) / pageSize));
    if (currentPage > pages) currentPage = pages;
    var html = '<button type="button" class="cc-page-btn" data-page="prev"' + (currentPage <= 1 ? ' disabled' : '') + '>&lsaquo;</button>';
    for (var i = 1; i <= pages; i++) html += '<button type="button" class="cc-page-btn' + (i === currentPage ? ' is-active' : '') + '" data-page="' + i + '">' + i + '</button>';
    html += '<button type="button" class="cc-page-btn" data-page="next"' + (currentPage >= pages ? ' disabled' : '') + '>&rsaquo;</button>';
    $('#ccRpPager').html(total ? html : '');
  }
  function render() {
    var rows = Array.isArray(report.rows) ? report.rows : [];
    var columns = Array.isArray(report.columns) ? report.columns : [];
    var total = rows.length;
    var start = total ? ((currentPage - 1) * pageSize) : 0;
    var pageRows = rows.slice(start, start + pageSize);
    $('#ccRpReportTitle').text(report.title || 'Reports');
    $('#ccRpRecordCount').text(total + ' records');
    $('#ccRpKpis').html((report.summary || []).map(function (item) {
      return '<div class="cc-rp-kpi"><div class="k">' + escapeHtml(item.label) + '</div><div class="v">' + escapeHtml(item.value) + '</div></div>';
    }).join(''));
    $('#ccRpTableHead').html('<tr>' + columns.map(function (column) {
      return '<th data-sort="' + escapeHtml(column.key) + '">' + escapeHtml(column.label) + (sortKey === column.key ? (sortDir === 'desc' ? ' ↓' : ' ↑') : '') + '</th>';
    }).join('') + '</tr>');
    $('#ccRpTableBody').html(pageRows.map(function (row) {
      return '<tr>' + columns.map(function (column) {
        return '<td>' + escapeHtml(displayValue(row, column)) + '</td>';
      }).join('') + '</tr>';
    }).join(''));
    if (!total) $('#ccRpShowing').text('Showing 0 of 0 entries');
    else $('#ccRpShowing').text('Showing ' + (start + 1) + ' to ' + (start + pageRows.length) + ' of ' + total + ' entries');
    $('#ccRpEmpty').toggleClass('is-hidden', total > 0);
    $('.cc-rp-table-wrap').toggleClass('is-hidden', total === 0);
    renderPager(total);
  }
  function loadReport() {
    $.ajax({ url: endpoint, method: 'GET', dataType: 'json', data: $.extend({ action: 'list' }, currentFilters()) })
      .done(function (res) {
        if (!res || !res.success || !res.report) return;
        report = res.report;
        currentPage = 1;
        render();
      });
  }
  function exportUrl(action) {
    return endpoint + '?' + $.param($.extend({ action: action }, currentFilters()));
  }

  $('#ccRpTabs').on('click', '[data-report]', function () {
    currentReport = String($(this).data('report') || 'card_wise');
    $('#ccRpTabs .cc-rp-tab').removeClass('is-active');
    $(this).addClass('is-active');
    sortKey = '';
    loadReport();
  });
  $('#ccRpApplyBtn').on('click', loadReport);
  $('#ccRpSearch').on('input', function () { loadReport(); });
  $('#ccRpDateFrom, #ccRpDateTo').on('input', function () { this.value = maskDmy(this.value); });
  $('#ccRpResetBtn').on('click', function () {
    $('#ccRpSearch, #ccRpDateFrom, #ccRpDateTo').val('');
    $('#ccRpCard, #ccRpBank, #ccRpMonth, #ccRpFy, #ccRpStatus').val('');
    sortKey = '';
    sortDir = 'asc';
    loadReport();
  });
  $('#ccRpTableHead').on('click', '[data-sort]', function () {
    var key = String($(this).data('sort') || '');
    if (sortKey === key) sortDir = sortDir === 'asc' ? 'desc' : 'asc';
    else { sortKey = key; sortDir = 'asc'; }
    loadReport();
  });
  $('#ccRpPager').on('click', '[data-page]', function () {
    var page = String($(this).attr('data-page') || '');
    var pages = Math.max(1, Math.ceil(((report.rows || []).length || 1) / pageSize));
    if (page === 'prev') currentPage = Math.max(1, currentPage - 1);
    else if (page === 'next') currentPage = Math.min(pages, currentPage + 1);
    else currentPage = parseInt(page, 10) || 1;
    render();
  });
  $('#ccRpExcelBtn').on('click', function () { window.location.href = exportUrl('export_excel'); });
  $('#ccRpPdfBtn').on('click', function () { window.location.href = exportUrl('export_pdf'); });
  $('#ccRpPrintBtn').on('click', function () { window.open(exportUrl('print'), '_blank'); });

  if (window.MZ_EMBED && window.parent && window.parent !== window) {
    document.addEventListener('click', function (event) {
      var link = event.target && event.target.closest ? event.target.closest('a[href]') : null;
      if (!link || link.getAttribute('target') === '_blank') return;
      var href = String(link.getAttribute('href') || '');
      if (href.indexOf('credit_cards/') !== 0 || href.indexOf('credit_cards/reports.php') === 0) return;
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

$ccPageTitle = 'Reports';
$ccPageSubtitle = 'Credit Card Management';
$ccBodyClass = 'cc-reports-page';
include __DIR__ . '/_layout.php';
