<?php
/**
 * Bill History — historical monthly statements and reporting.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['role']) || (string) $_SESSION['role'] !== '1') {
    header('Location: ../index.php');
    exit;
}
require_once __DIR__ . '/../connection.php';
require_once __DIR__ . '/includes/credit_card_bill_history_db.php';

ccEnsureCreditCardTables($conn);
$bills = ccFetchHistoryBills($conn);
$summary = ccHistorySummary($bills);
$cards = ccHistoryCardOptions($conn);
$banks = ccFetchBanks($conn);
$months = ccHistoryMonthOptions($bills);
$years = ccHistoryYearOptions($bills);
$preselectCardId = (int) ($_GET['card_id'] ?? 0);
$preselectStatus = trim((string) ($_GET['status'] ?? ''));
$preselectFy = trim((string) ($_GET['fy'] ?? ''));
$preselectFrom = ccHistoryParseDate($_GET['date_from'] ?? '');
$preselectTo = ccHistoryParseDate($_GET['date_to'] ?? '');
$preselectFromLabel = $preselectFrom !== '' ? ccFormatDateDmy($preselectFrom) : '';
$preselectToLabel = $preselectTo !== '' ? ccFormatDateDmy($preselectTo) : '';
$preselectBillId = (int) ($_GET['id'] ?? 0);

function ccRenderHistoryRow(array $bill, $index): string
{
    ob_start();
    ?>
    <tr data-id="<?= (int) $bill['id'] ?>">
        <td><?= (int) $index ?></td>
        <td>
            <div class="cc-hist-card-cell">
                <span class="cc-hist-mini-card tone-<?= htmlspecialchars($bill['card_tone'], ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"><span class="chip"></span></span>
                <strong><?= htmlspecialchars($bill['card_name'], ENT_QUOTES, 'UTF-8') ?></strong>
            </div>
        </td>
        <td>
            <div class="cc-hist-bank-cell">
                <span class="cc-hist-bank-logo tone-<?= htmlspecialchars($bill['bank_tone'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($bill['bank_mark'], ENT_QUOTES, 'UTF-8') ?></span>
                <span><?= htmlspecialchars($bill['bank_name'], ENT_QUOTES, 'UTF-8') ?></span>
            </div>
        </td>
        <td><?= htmlspecialchars($bill['last4'], ENT_QUOTES, 'UTF-8') ?></td>
        <td><span class="cc-hist-month"><i class="far fa-calendar-alt"></i><?= htmlspecialchars($bill['bill_month_label'], ENT_QUOTES, 'UTF-8') ?></span></td>
        <td><?= htmlspecialchars($bill['statement_date_label'], ENT_QUOTES, 'UTF-8') ?></td>
        <td><span class="cc-hist-due"><i class="far fa-calendar-times"></i><?= htmlspecialchars($bill['due_date_label'], ENT_QUOTES, 'UTF-8') ?></span></td>
        <td class="cc-hist-amt"><?= htmlspecialchars($bill['statement_amount_label'], ENT_QUOTES, 'UTF-8') ?></td>
        <td class="cc-hist-amt"><?= htmlspecialchars($bill['minimum_due_label'], ENT_QUOTES, 'UTF-8') ?></td>
        <td class="cc-hist-paid"><?= htmlspecialchars($bill['paid_amount_label'], ENT_QUOTES, 'UTF-8') ?></td>
        <td class="cc-hist-pending"><?= htmlspecialchars($bill['outstanding_amount_label'], ENT_QUOTES, 'UTF-8') ?></td>
        <td>
            <div class="cc-hist-status-stack">
                <span class="cc-hist-status <?= htmlspecialchars($bill['status_cls'], ENT_QUOTES, 'UTF-8') ?>">
                    <i class="fas <?= htmlspecialchars($bill['status_icon'], ENT_QUOTES, 'UTF-8') ?>"></i>
                    <?= htmlspecialchars($bill['status_label'], ENT_QUOTES, 'UTF-8') ?>
                </span>
                <?php if (!empty($bill['is_overdue'])): ?>
                    <span class="cc-hist-status is-overdue"><i class="fas fa-exclamation-triangle"></i> Overdue</span>
                <?php endif; ?>
            </div>
        </td>
        <td class="cc-hist-actions-col">
            <div class="cc-hist-actions">
                <button type="button" class="cc-hist-act is-view" title="View Bill" aria-label="View Bill" data-hist-action="view" data-id="<?= (int) $bill['id'] ?>"><i class="far fa-eye"></i></button>
                <?php if (!empty($bill['has_statement'])): ?>
                    <a class="cc-hist-act is-download" title="Download Statement" aria-label="Download Statement" href="credit_cards/ajax/bills.php?action=download&amp;id=<?= (int) $bill['id'] ?>"><i class="fas fa-file-pdf"></i></a>
                <?php else: ?>
                    <button type="button" class="cc-hist-act is-download" title="No statement uploaded" disabled><i class="fas fa-file-pdf"></i></button>
                <?php endif; ?>
                <a class="cc-hist-act is-history" title="View Payment History" aria-label="View Payment History" href="credit_cards/payment_history.php?bill_id=<?= (int) $bill['id'] ?>&amp;card_id=<?= (int) $bill['card_id'] ?>"><i class="fas fa-history"></i></a>
                <?php if (!empty($bill['can_record_payment'])): ?>
                    <a class="cc-hist-act is-pay" title="Record Payment" aria-label="Record Payment" href="credit_cards/payment_entry.php?bill_id=<?= (int) $bill['id'] ?>&amp;card_id=<?= (int) $bill['card_id'] ?>"><i class="fas fa-rupee-sign"></i></a>
                <?php else: ?>
                    <button type="button" class="cc-hist-act is-pay" title="Bill is fully settled" disabled><i class="fas fa-rupee-sign"></i></button>
                <?php endif; ?>
            </div>
        </td>
    </tr>
    <?php
    return (string) ob_get_clean();
}

ob_start();
?>
<div class="cc-hist-page">
    <div class="cc-hist-head">
        <div class="cc-hist-head-left">
            <a href="credit_cards/bill_entry.php" class="cc-hist-back" title="Back" aria-label="Back"><i class="fas fa-arrow-left"></i></a>
            <div>
                <h1 class="cc-hist-title">Bill History</h1>
                <nav class="cc-hist-crumb" aria-label="Breadcrumb">
                    <a href="credit_cards/dashboard.php">Dashboard</a>
                    <span class="sep">›</span>
                    <a href="credit_cards/bills.php">Bills</a>
                    <span class="sep">›</span>
                    <span class="current">Bill History</span>
                </nav>
            </div>
        </div>
        <div class="cc-hist-head-actions">
            <a href="credit_cards/dashboard.php" class="btn cc-hist-tool" data-mz-tab-title="Dashboard"><i class="fas fa-tachometer-alt"></i> Back to Dashboard</a>
            <button type="button" class="btn cc-hist-tool" id="ccHistExcelBtn"><i class="fas fa-file-excel"></i> Excel Export</button>
            <button type="button" class="btn cc-hist-tool" id="ccHistPdfBtn"><i class="fas fa-file-pdf"></i> PDF Export</button>
            <button type="button" class="btn cc-hist-tool" id="ccHistPrintBtn"><i class="fas fa-print"></i> Print</button>
        </div>
    </div>

    <div class="cc-hist-kpis">
        <div class="cc-hist-kpi"><span class="cc-hist-kpi-icon tone-red"><i class="fas fa-file-invoice"></i></span><div><div class="k">Statements</div><div class="v" id="ccHistKpiCount"><?= (int) $summary['total_bills'] ?></div></div></div>
        <div class="cc-hist-kpi"><span class="cc-hist-kpi-icon tone-blue"><i class="fas fa-rupee-sign"></i></span><div><div class="k">Total Bill Amount</div><div class="v" id="ccHistKpiTotal"><?= htmlspecialchars($summary['total_amount_label'], ENT_QUOTES, 'UTF-8') ?></div></div></div>
        <div class="cc-hist-kpi"><span class="cc-hist-kpi-icon tone-green"><i class="fas fa-check-circle"></i></span><div><div class="k">Paid Amount</div><div class="v" id="ccHistKpiPaid"><?= htmlspecialchars($summary['paid_amount_label'], ENT_QUOTES, 'UTF-8') ?></div></div></div>
        <div class="cc-hist-kpi"><span class="cc-hist-kpi-icon tone-orange"><i class="fas fa-clock"></i></span><div><div class="k">Outstanding Amount</div><div class="v" id="ccHistKpiDue"><?= htmlspecialchars($summary['outstanding_amount_label'], ENT_QUOTES, 'UTF-8') ?></div></div></div>
    </div>

    <div class="cc-hist-toolbar">
        <div class="cc-hist-search">
            <i class="fas fa-search"></i>
            <input type="search" id="ccHistSearch" placeholder="Search by card, bank, last 4 digits or month..." autocomplete="off" aria-label="Search bill history">
        </div>
        <div class="cc-hist-filters">
            <div class="cc-hist-select">
                <i class="fas fa-credit-card"></i>
                <select id="ccHistCard" aria-label="Credit Card">
                    <option value="">All Cards</option>
                    <?php foreach ($cards as $card): ?>
                        <option value="<?= (int) $card['id'] ?>"<?= (int) $card['id'] === $preselectCardId ? ' selected' : '' ?>><?= htmlspecialchars($card['label'], ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="cc-hist-select">
                <i class="fas fa-university"></i>
                <select id="ccHistBank" aria-label="Bank">
                    <option value="">All Banks</option>
                    <?php foreach ($banks as $bank): ?>
                        <option value="<?= htmlspecialchars($bank['name'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($bank['name'], ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="cc-hist-select">
                <i class="far fa-calendar-alt"></i>
                <select id="ccHistMonth" aria-label="Billing Month">
                    <option value="">All Months</option>
                    <?php foreach ($months as $month): ?>
                        <option value="<?= htmlspecialchars($month['value'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($month['label'], ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="cc-hist-select">
                <i class="fas fa-calendar"></i>
                <select id="ccHistYear" aria-label="Financial Year">
                    <option value="">All Years</option>
                    <?php foreach ($years as $year): ?>
                        <option value="<?= htmlspecialchars($year, ENT_QUOTES, 'UTF-8') ?>"<?= $year === $preselectFy ? ' selected' : '' ?>><?= htmlspecialchars($year, ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="cc-hist-select">
                <i class="fas fa-tag"></i>
                <select id="ccHistStatus" aria-label="Payment Status">
                    <option value="">All Statuses</option>
                    <option value="paid"<?= $preselectStatus === 'paid' ? ' selected' : '' ?>>Paid</option>
                    <option value="partial"<?= $preselectStatus === 'partial' ? ' selected' : '' ?>>Partially Paid</option>
                    <option value="unpaid"<?= $preselectStatus === 'unpaid' ? ' selected' : '' ?>>Unpaid</option>
                    <option value="overdue"<?= $preselectStatus === 'overdue' ? ' selected' : '' ?>>Overdue</option>
                </select>
            </div>
            <div class="cc-hist-date">
                <input type="text" id="ccHistDateFrom" placeholder="From DD/MM/YYYY" maxlength="10" aria-label="Statement date from" value="<?= htmlspecialchars($preselectFromLabel, ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <div class="cc-hist-date">
                <input type="text" id="ccHistDateTo" placeholder="To DD/MM/YYYY" maxlength="10" aria-label="Statement date to" value="<?= htmlspecialchars($preselectToLabel, ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <button type="button" class="btn cc-hist-reset" id="ccHistResetBtn">Reset Filters</button>
        </div>
    </div>

    <div class="cc-hist-panel">
        <div class="cc-hist-table-wrap<?= $bills ? '' : ' is-hidden' ?>">
            <table class="cc-hist-table" id="ccHistTable">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Card Name</th>
                        <th>Bank</th>
                        <th>Last 4 Digits</th>
                        <th>Billing Month</th>
                        <th>Statement Date</th>
                        <th>Due Date</th>
                        <th>Total Bill Amount</th>
                        <th>Minimum Amount Due</th>
                        <th>Paid Amount</th>
                        <th>Outstanding Amount</th>
                        <th>Payment Status</th>
                        <th class="cc-hist-actions-col">Actions</th>
                    </tr>
                </thead>
                <tbody id="ccHistTableBody">
                    <?php foreach ($bills as $i => $bill) { echo ccRenderHistoryRow($bill, $i + 1); } ?>
                </tbody>
            </table>
        </div>
        <div class="cc-hist-empty<?= $bills ? ' is-hidden' : '' ?>" id="ccHistEmpty">
            <div class="cc-hist-empty-icon"><i class="far fa-calendar-alt"></i></div>
            <h3>No bill history yet</h3>
            <p>Monthly statements saved in Bill Entry will appear here for review and reporting.</p>
        </div>
        <div class="cc-hist-foot">
            <span id="ccHistShowing"><?= $bills ? ('Showing 1 to ' . count($bills) . ' of ' . count($bills) . ' entries') : 'Showing 0 of 0 entries' ?></span>
            <div class="cc-hist-pager" id="ccHistPager" aria-label="Pagination"></div>
        </div>
    </div>
</div>

<div class="modal fade" id="ccHistModal" tabindex="-1" role="dialog" aria-labelledby="ccHistModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered cc-hist-dialog" role="document">
        <div class="modal-content cc-hist-content">
            <div class="cc-hist-modal-header">
                <div>
                    <h5 class="cc-hist-modal-title" id="ccHistModalTitle">Bill Details</h5>
                    <p class="cc-hist-modal-sub" id="ccHistModalSub">Monthly statement and payment history.</p>
                </div>
                <button type="button" class="cc-hist-modal-close" data-dismiss="modal" aria-label="Close"><i class="fas fa-times"></i></button>
            </div>
            <div class="cc-hist-modal-body" id="ccHistModalBody">
                <p class="cc-hist-modal-loading">Loading bill details...</p>
            </div>
        </div>
    </div>
</div>
<?php
$ccBodyHtml = ob_get_clean();

$ccExtraHead = '<link rel="stylesheet" href="plugins/sweetalert2/sweetalert2.min.css">' . <<<'CSS'
<style>
.cc-hist-page { --cc-red:#e11d2e; --cc-border:#e7ebf1; --cc-text:#0f172a; --cc-muted:#64748b; padding:.35rem 0 1.5rem; }
.cc-hist-head { display:flex; align-items:flex-start; justify-content:space-between; gap:1rem; flex-wrap:wrap; margin-bottom:1rem; }
.cc-hist-head-left { display:flex; align-items:flex-start; gap:.75rem; min-width:0; }
.cc-hist-back { width:36px; height:36px; border-radius:8px; border:1px solid #e2e8f0; background:#fff; color:#475569; display:inline-flex; align-items:center; justify-content:center; text-decoration:none; }
.cc-hist-title { margin:0; font-size:1.45rem; font-weight:750; color:var(--cc-text); }
.cc-hist-crumb { margin-top:.3rem; font-size:.8rem; color:var(--cc-muted); display:flex; flex-wrap:wrap; gap:.3rem; }
.cc-hist-crumb a { color:var(--cc-muted); text-decoration:none; }
.cc-hist-crumb .current { color:#334155; font-weight:600; }
.cc-hist-head-actions { display:flex; gap:.45rem; flex-wrap:wrap; }
.cc-hist-tool, .cc-hist-reset { height:40px; border:1px solid #e2e8f0; background:#fff; color:#334155; border-radius:10px; font-size:.84rem; font-weight:650; padding:0 .85rem; display:inline-flex; align-items:center; gap:.4rem; }
.cc-hist-kpis { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:.7rem; margin-bottom:.9rem; }
.cc-hist-kpi { background:#fff; border:1px solid var(--cc-border); border-radius:14px; padding:.85rem .9rem; display:flex; align-items:center; gap:.75rem; }
.cc-hist-kpi-icon { width:42px; height:42px; border-radius:12px; display:inline-flex; align-items:center; justify-content:center; }
.cc-hist-kpi-icon.tone-red { background:#fee2e2; color:#dc2626; }
.cc-hist-kpi-icon.tone-blue { background:#dbeafe; color:#2563eb; }
.cc-hist-kpi-icon.tone-green { background:#dcfce7; color:#16a34a; }
.cc-hist-kpi-icon.tone-orange { background:#ffedd5; color:#ea580c; }
.cc-hist-kpi .k { font-size:.72rem; font-weight:650; color:var(--cc-muted); text-transform:uppercase; }
.cc-hist-kpi .v { font-size:1.05rem; font-weight:750; color:var(--cc-text); }
.cc-hist-toolbar { display:flex; flex-direction:column; gap:.7rem; margin-bottom:.85rem; }
.cc-hist-search { position:relative; max-width:460px; }
.cc-hist-search i { position:absolute; left:.85rem; top:50%; transform:translateY(-50%); color:#94a3b8; }
.cc-hist-search input, .cc-hist-date input { width:100%; height:40px; border:1px solid #e2e8f0; border-radius:10px; padding:0 1rem; background:#fff; }
.cc-hist-search input { padding-left:2.35rem; }
.cc-hist-filters { display:flex; align-items:center; gap:.5rem; flex-wrap:wrap; }
.cc-hist-select { position:relative; min-width:150px; }
.cc-hist-select i { position:absolute; left:.75rem; top:50%; transform:translateY(-50%); color:#94a3b8; z-index:1; }
.cc-hist-select select { width:100%; height:40px; border:1px solid #e2e8f0; border-radius:10px; padding:0 1.6rem 0 2.1rem; background:#fff; appearance:none; font-weight:600; color:#334155; }
.cc-hist-date { width:140px; }
.cc-hist-panel { background:#fff; border:1px solid var(--cc-border); border-radius:14px; overflow:hidden; }
.cc-hist-table-wrap { overflow:auto; }
.cc-hist-table-wrap.is-hidden, .cc-hist-empty.is-hidden { display:none; }
.cc-hist-table { width:100%; border-collapse:collapse; min-width:1480px; }
.cc-hist-table th { background:#fff1f2; color:#0f172a; font-size:.74rem; font-weight:750; text-align:left; padding:.8rem .85rem; border-bottom:1px solid #fecaca; text-transform:uppercase; white-space:nowrap; }
.cc-hist-table td { padding:.85rem; border-bottom:1px solid #f1f5f9; color:#1e293b; font-size:.86rem; vertical-align:middle; }
.cc-hist-card-cell, .cc-hist-bank-cell { display:flex; align-items:center; gap:.65rem; }
.cc-hist-mini-card { width:40px; height:26px; border-radius:6px; position:relative; background:linear-gradient(135deg,#e11d2e,#9f1239); }
.cc-hist-mini-card .chip { position:absolute; left:5px; top:6px; width:10px; height:7px; border-radius:2px; background:rgba(255,255,255,.45); }
.cc-hist-mini-card.tone-regalia { background:linear-gradient(135deg,#1f2937,#111827); }
.cc-hist-mini-card.tone-sbi { background:linear-gradient(135deg,#2563eb,#1d4ed8); }
.cc-hist-mini-card.tone-amazon { background:linear-gradient(135deg,#f97316,#ea580c); }
.cc-hist-mini-card.tone-axis { background:linear-gradient(135deg,#7c3aed,#5b21b6); }
.cc-hist-bank-logo { width:26px; height:26px; border-radius:8px; display:inline-flex; align-items:center; justify-content:center; font-size:.58rem; font-weight:800; color:#fff; background:#be123c; }
.cc-hist-bank-logo.tone-hdfc { background:#1d4ed8; }
.cc-hist-bank-logo.tone-sbi { background:#2563eb; }
.cc-hist-bank-logo.tone-icici { background:#f97316; }
.cc-hist-bank-logo.tone-axis { background:#7c3aed; }
.cc-hist-month, .cc-hist-due { display:inline-flex; align-items:center; gap:.35rem; white-space:nowrap; }
.cc-hist-due { color:#dc2626; font-weight:650; }
.cc-hist-amt { font-weight:650; white-space:nowrap; }
.cc-hist-paid { color:#16a34a; font-weight:750; white-space:nowrap; }
.cc-hist-pending { color:#ea580c; font-weight:750; white-space:nowrap; }
.cc-hist-status { display:inline-flex; align-items:center; gap:.35rem; padding:.28rem .6rem; border-radius:999px; font-size:.72rem; font-weight:750; white-space:nowrap; }
.cc-hist-status.is-paid { background:#dcfce7; color:#15803d; }
.cc-hist-status.is-partial { background:#ffedd5; color:#c2410c; }
.cc-hist-status.is-unpaid { background:#fee2e2; color:#b91c1c; }
.cc-hist-status.is-overdue { background:#ffe4e6; color:#9f1239; }
.cc-hist-status-stack { display:inline-flex; flex-direction:column; align-items:flex-start; gap:.28rem; }
.cc-hist-actions { display:inline-flex; gap:.3rem; }
.cc-hist-act { width:30px; height:30px; border-radius:8px; border:1px solid #e2e8f0; background:#fff; display:inline-flex; align-items:center; justify-content:center; color:#2563eb; text-decoration:none; }
.cc-hist-act:disabled { opacity:.55; cursor:not-allowed; }
.cc-hist-empty { padding:2.4rem 1.25rem; text-align:center; }
.cc-hist-empty-icon { width:52px; height:52px; margin:0 auto .85rem; border-radius:14px; display:flex; align-items:center; justify-content:center; background:#fff1f2; color:#e11d2e; }
.cc-hist-foot { display:flex; justify-content:space-between; gap:.75rem; padding:.85rem 1rem; border-top:1px solid #f1f5f9; color:var(--cc-muted); font-size:.82rem; }
.cc-hist-pager { display:inline-flex; gap:.3rem; }
.cc-page-btn { min-width:32px; height:32px; border-radius:8px; border:1px solid #e2e8f0; background:#fff; color:#475569; }
.cc-page-btn.is-active { background:#e11d2e; border-color:#e11d2e; color:#fff; }
.cc-hist-dialog { max-width:1080px; }
.cc-hist-txn-wrap { max-height:280px; overflow:auto; border:1px solid #e7ebf1; border-radius:12px; }
.cc-hist-txn-table { width:100%; min-width:860px; border-collapse:separate; border-spacing:0; font-size:.8rem; }
.cc-hist-txn-table th { position:sticky; top:0; background:#fff1f2; color:#9f1239; padding:.45rem .4rem; text-align:left; }
.cc-hist-txn-table td { padding:.4rem; border-top:1px solid #f1f5f9; }
.cc-hist-txn-table .is-dr { color:#dc2626; font-weight:700; }
.cc-hist-txn-table .is-cr { color:#059669; font-weight:700; }
.cc-hist-txn-kpis { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:.45rem; margin:.7rem 0; }
.cc-hist-txn-kpi { background:#fff7f7; border:1px solid #fde2e4; border-radius:10px; padding:.45rem .55rem; }
.cc-hist-txn-kpi span { display:block; color:#64748b; font-size:.7rem; }
.cc-hist-txn-kpi strong.is-dr { color:#dc2626; }
.cc-hist-txn-kpi strong.is-cr { color:#059669; }
.cc-hist-content { border:0; border-radius:18px; overflow:hidden; }
.cc-hist-modal-header { display:flex; justify-content:space-between; gap:1rem; padding:1.1rem 1.2rem; background:linear-gradient(135deg,#e11d2e,#9f1239); color:#fff; }
.cc-hist-modal-title { margin:0; font-size:1.15rem; font-weight:750; }
.cc-hist-modal-sub { margin:.25rem 0 0; color:rgba(255,255,255,.88); font-size:.82rem; }
.cc-hist-modal-close { width:32px; height:32px; border:0; border-radius:50%; background:rgba(255,255,255,.18); color:#fff; }
.cc-hist-modal-body { padding:1.1rem 1.2rem 1.25rem; background:#fff; }
.cc-hist-detail-grid { display:grid; grid-template-columns:1fr 1fr; gap:.8rem; margin-bottom:1rem; }
.cc-hist-detail-card { border:1px solid #e7ebf1; border-radius:12px; padding:.85rem .9rem; background:#f8fafc; }
.cc-hist-detail-card h6 { margin:0 0 .55rem; color:#e11d2e; font-size:.82rem; font-weight:750; }
.cc-hist-detail-row { display:flex; justify-content:space-between; gap:.75rem; font-size:.84rem; margin-bottom:.3rem; }
.cc-hist-detail-row span { color:#64748b; }
.cc-hist-pay-table { width:100%; border-collapse:collapse; }
.cc-hist-pay-table th, .cc-hist-pay-table td { padding:.55rem .45rem; border-bottom:1px solid #f1f5f9; font-size:.82rem; text-align:left; }
@media (max-width:991.98px) { .cc-hist-kpis, .cc-hist-detail-grid { grid-template-columns:1fr 1fr; } }
@media (max-width:767.98px) { .cc-hist-kpis, .cc-hist-detail-grid { grid-template-columns:1fr; } }
</style>
CSS;

$ccExtraFooter = '<script src="plugins/sweetalert2/sweetalert2.min.js"></script>' . "\n"
    . '<script>window.CC_HIST_BOOT = ' . json_encode([
        'bills' => $bills,
        'summary' => $summary,
        'endpoint' => 'credit_cards/ajax/bill_history.php',
        'statement_endpoint' => 'credit_cards/ajax/bills.php',
        'page_size' => 10,
        'open_id' => $preselectBillId,
    ], JSON_UNESCAPED_UNICODE) . ';</script>' . "\n" . <<<'JS'
<script>
(function ($) {
  var boot = window.CC_HIST_BOOT || {};
  var bills = Array.isArray(boot.bills) ? boot.bills.slice() : [];
  var endpoint = String(boot.endpoint || 'credit_cards/ajax/bill_history.php');
  var statementEndpoint = String(boot.statement_endpoint || 'credit_cards/ajax/bills.php');
  var pageSize = parseInt(boot.page_size, 10) || 10;
  var currentPage = 1;

  function notify(type, title, text) {
    if (window.Swal && typeof window.Swal.fire === 'function') {
      return Swal.fire({ icon: type || 'info', title: title || '', text: text || '', width: 352, confirmButtonColor: type === 'error' ? '#dc3545' : '#c4121a' });
    }
    window.alert(text || title);
    return Promise.resolve();
  }

  function escapeHtml(value) {
    return String(value == null ? '' : value).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  }

  function maskDmy(value) {
    var digits = String(value || '').replace(/\D+/g, '').slice(0, 8);
    if (digits.length >= 5) return digits.slice(0, 2) + '/' + digits.slice(2, 4) + '/' + digits.slice(4);
    if (digits.length >= 3) return digits.slice(0, 2) + '/' + digits.slice(2);
    return digits;
  }

  function dmyToIso(value) {
    var match = String(value || '').trim().match(/^(\d{2})\/(\d{2})\/(\d{4})$/);
    return match ? match[3] + '-' + match[2] + '-' + match[1] : '';
  }

  function currentFilters() {
    return {
      q: $('#ccHistSearch').val() || '',
      card_id: $('#ccHistCard').val() || '',
      bank: $('#ccHistBank').val() || '',
      month: $('#ccHistMonth').val() || '',
      fy: $('#ccHistYear').val() || '',
      status: $('#ccHistStatus').val() || '',
      date_from: $('#ccHistDateFrom').val() || '',
      date_to: $('#ccHistDateTo').val() || ''
    };
  }

  function filteredBills() {
    var filters = currentFilters();
    var q = String(filters.q).trim().toLowerCase();
    var from = dmyToIso(filters.date_from);
    var to = dmyToIso(filters.date_to);
    return bills.filter(function (bill) {
      var hay = String((bill.card_name || '') + ' ' + (bill.last4 || '') + ' ' + (bill.bank_name || '') + ' ' + (bill.bill_month_label || '') + ' ' + (bill.status || '') + ' ' + (bill.status_label || '')).toLowerCase();
      var statusMatch = !filters.status || (filters.status === 'overdue' ? bill.due_status === 'overdue' : bill.status === filters.status);
      return (!q || hay.indexOf(q) !== -1)
        && (!filters.card_id || String(bill.card_id) === String(filters.card_id))
        && (!filters.bank || bill.bank_name === filters.bank)
        && (!filters.month || bill.bill_month === filters.month)
        && (!filters.fy || bill.financial_year === filters.fy)
        && statusMatch
        && (!from || bill.bill_date >= from)
        && (!to || bill.bill_date <= to);
    });
  }

  function summaryOf(rows) {
    var total = 0, paid = 0, outstanding = 0;
    rows.forEach(function (bill) {
      total += Number(bill.statement_amount || 0);
      paid += Number(bill.paid_amount || 0);
      outstanding += Number(bill.pending_amount || 0);
    });
    function label(amount) {
      var value = Math.abs(Number(amount || 0));
      var parts = value.toFixed(2).split('.');
      var last3 = parts[0].slice(-3);
      var rest = parts[0].slice(0, -3);
      if (rest) rest = rest.replace(/\B(?=(\d{2})+(?!\d))/g, ',');
      var text = '₹' + (rest ? rest + ',' + last3 : last3);
      if (parts[1] !== '00') text += '.' + parts[1];
      return text;
    }
    return { total_bills: rows.length, total_amount_label: label(total), paid_amount_label: label(paid), outstanding_amount_label: label(outstanding) };
  }

  function renderPager(total) {
    var pages = Math.max(1, Math.ceil((total || 1) / pageSize));
    if (currentPage > pages) currentPage = pages;
    var html = '<button type="button" class="cc-page-btn" data-page="prev"' + (currentPage <= 1 ? ' disabled' : '') + '>&lsaquo;</button>';
    for (var i = 1; i <= pages; i++) html += '<button type="button" class="cc-page-btn' + (i === currentPage ? ' is-active' : '') + '" data-page="' + i + '">' + i + '</button>';
    html += '<button type="button" class="cc-page-btn" data-page="next"' + (currentPage >= pages ? ' disabled' : '') + '>&rsaquo;</button>';
    $('#ccHistPager').html(total ? html : '');
  }

  function renderRow(bill, index) {
    var download = bill.has_statement
      ? '<a class="cc-hist-act is-download" title="Download Statement" href="' + statementEndpoint + '?action=download&id=' + bill.id + '"><i class="fas fa-file-pdf"></i></a>'
      : '<button type="button" class="cc-hist-act is-download" title="No statement uploaded" disabled><i class="fas fa-file-pdf"></i></button>';
    var pay = bill.can_record_payment
      ? '<a class="cc-hist-act is-pay" title="Record Payment" href="credit_cards/payment_entry.php?bill_id=' + bill.id + '&card_id=' + bill.card_id + '"><i class="fas fa-rupee-sign"></i></a>'
      : '<button type="button" class="cc-hist-act is-pay" title="Bill is fully settled" disabled><i class="fas fa-rupee-sign"></i></button>';
    return '<tr data-id="' + bill.id + '">' +
      '<td>' + index + '</td>' +
      '<td><div class="cc-hist-card-cell"><span class="cc-hist-mini-card tone-' + escapeHtml(bill.card_tone) + '"><span class="chip"></span></span><strong>' + escapeHtml(bill.card_name) + '</strong></div></td>' +
      '<td><div class="cc-hist-bank-cell"><span class="cc-hist-bank-logo tone-' + escapeHtml(bill.bank_tone) + '">' + escapeHtml(bill.bank_mark) + '</span><span>' + escapeHtml(bill.bank_name) + '</span></div></td>' +
      '<td>' + escapeHtml(bill.last4) + '</td>' +
      '<td><span class="cc-hist-month"><i class="far fa-calendar-alt"></i>' + escapeHtml(bill.bill_month_label) + '</span></td>' +
      '<td>' + escapeHtml(bill.statement_date_label) + '</td>' +
      '<td><span class="cc-hist-due"><i class="far fa-calendar-times"></i>' + escapeHtml(bill.due_date_label) + '</span></td>' +
      '<td class="cc-hist-amt">' + escapeHtml(bill.statement_amount_label) + '</td>' +
      '<td class="cc-hist-amt">' + escapeHtml(bill.minimum_due_label) + '</td>' +
      '<td class="cc-hist-paid">' + escapeHtml(bill.paid_amount_label) + '</td>' +
      '<td class="cc-hist-pending">' + escapeHtml(bill.outstanding_amount_label) + '</td>' +
      '<td><div class="cc-hist-status-stack"><span class="cc-hist-status ' + escapeHtml(bill.status_cls) + '"><i class="fas ' + escapeHtml(bill.status_icon) + '"></i> ' + escapeHtml(bill.status_label) + '</span>' + (bill.is_overdue ? '<span class="cc-hist-status is-overdue"><i class="fas fa-exclamation-triangle"></i> Overdue</span>' : '') + '</div></td>' +
      '<td class="cc-hist-actions-col"><div class="cc-hist-actions">' +
        '<button type="button" class="cc-hist-act is-view" title="View Bill" data-hist-action="view" data-id="' + bill.id + '"><i class="far fa-eye"></i></button>' +
        download +
        '<a class="cc-hist-act is-history" title="View Payment History" href="credit_cards/payment_history.php?bill_id=' + bill.id + '&card_id=' + bill.card_id + '"><i class="fas fa-history"></i></a>' +
        pay +
      '</div></td></tr>';
  }

  function applyFilters() {
    var matched = filteredBills();
    var summary = summaryOf(matched);
    var total = matched.length;
    var start = total ? ((currentPage - 1) * pageSize) : 0;
    var pageRows = matched.slice(start, start + pageSize);
    var html = '';
    pageRows.forEach(function (bill, idx) { html += renderRow(bill, start + idx + 1); });
    $('#ccHistTableBody').html(html);
    $('#ccHistKpiCount').text(summary.total_bills);
    $('#ccHistKpiTotal').text(summary.total_amount_label);
    $('#ccHistKpiPaid').text(summary.paid_amount_label);
    $('#ccHistKpiDue').text(summary.outstanding_amount_label);
    if (!bills.length) $('#ccHistShowing').text('Showing 0 of 0 entries');
    else if (!total) $('#ccHistShowing').text('Showing 0 of ' + bills.length + ' entries');
    else $('#ccHistShowing').text('Showing ' + (start + 1) + ' to ' + (start + pageRows.length) + ' of ' + total + ' entries');
    $('#ccHistEmpty').toggleClass('is-hidden', bills.length > 0);
    $('.cc-hist-table-wrap').toggleClass('is-hidden', bills.length === 0);
    renderPager(total);
  }

  function exportUrl(action) {
    return endpoint + '?' + $.param($.extend({ action: action }, currentFilters()));
  }

  function detailRow(label, value) {
    return '<div class="cc-hist-detail-row"><span>' + escapeHtml(label) + '</span><strong>' + escapeHtml(value || '—') + '</strong></div>';
  }

  function openBill(id) {
    $('#ccHistModalBody').html('<p class="cc-hist-modal-loading">Loading bill details...</p>');
    $('#ccHistModal').modal('show');
    $.ajax({ url: endpoint, method: 'POST', dataType: 'json', data: { action: 'get', id: id } })
      .done(function (res) {
        if (!res || !res.success || !res.bill) {
          $('#ccHistModalBody').html('<p>Could not load this bill.</p>');
          notify('error', 'Unable to load bill', (res && res.message) || 'Bill not found.');
          return;
        }
        var bill = res.bill;
        var card = res.card || {};
        var payments = Array.isArray(res.payments) ? res.payments : [];
        var statement = bill.has_statement
          ? '<a href="' + statementEndpoint + '?action=download&id=' + bill.id + '">Download ' + escapeHtml(bill.statement_original_name || 'statement') + '</a>'
          : 'No statement uploaded';
        var payRows = payments.length ? payments.map(function (payment) {
          return '<tr><td>' + escapeHtml(payment.payment_date_label) + '</td><td>' + escapeHtml(payment.amount_label) + '</td><td>' + escapeHtml(payment.payment_method_label) + '</td><td>' + escapeHtml(payment.paid_from_account) + '</td><td>' + escapeHtml(payment.reference_no) + '</td></tr>';
        }).join('') : '<tr><td colspan="5">No payments recorded for this bill.</td></tr>';
        var txns = Array.isArray(bill.transactions) ? bill.transactions : [];
        var summary = bill.account_summary || {};
        var txnRows = txns.length ? txns.map(function (txn) {
          var tone = txn.direction === 'CR' ? 'is-cr' : 'is-dr';
          return '<tr><td>' + escapeHtml(txn.txn_date_label || txn.txn_date) + '</td><td>' + escapeHtml(txn.description) + '</td><td>' + escapeHtml(txn.merchant_category || '—') + '</td><td>' + escapeHtml(txn.txn_type_label || txn.txn_type) + '</td><td class="' + tone + '">' + escapeHtml(txn.direction) + '</td><td class="' + tone + '">' + escapeHtml(txn.amount_label) + '</td><td>' + escapeHtml(txn.reward_points == null ? '—' : txn.reward_points) + '</td><td>' + escapeHtml(txn.cashback == null ? '—' : txn.cashback) + '</td></tr>';
        }).join('') : '<tr><td colspan="8">No account summary transactions saved for this bill.</td></tr>';
        var txnHtml = '<div class="cc-hist-detail-card"><h6>Account Summary</h6>' +
          '<div class="cc-hist-txn-kpis">' +
            '<div class="cc-hist-txn-kpi"><span>Opening Balance</span><strong>' + escapeHtml(summary.opening_balance_label || '₹0.00') + '</strong></div>' +
            '<div class="cc-hist-txn-kpi"><span>Total Purchases</span><strong class="is-dr">' + escapeHtml(summary.total_purchases_label || '₹0.00') + '</strong></div>' +
            '<div class="cc-hist-txn-kpi"><span>Total Payments Received</span><strong class="is-cr">' + escapeHtml(summary.total_payments_label || '₹0.00') + '</strong></div>' +
            '<div class="cc-hist-txn-kpi"><span>Total Refunds</span><strong class="is-cr">' + escapeHtml(summary.total_refunds_label || '₹0.00') + '</strong></div>' +
            '<div class="cc-hist-txn-kpi"><span>Total Debits</span><strong class="is-dr">' + escapeHtml(summary.total_debits_label || '₹0.00') + '</strong></div>' +
            '<div class="cc-hist-txn-kpi"><span>Total Credits</span><strong class="is-cr">' + escapeHtml(summary.total_credits_label || '₹0.00') + '</strong></div>' +
            '<div class="cc-hist-txn-kpi"><span>Closing Balance</span><strong>' + escapeHtml(summary.closing_balance_label || '₹0.00') + '</strong></div>' +
          '</div>' +
          '<div class="cc-hist-txn-wrap"><table class="cc-hist-txn-table"><thead><tr><th>Date</th><th>Details</th><th>Category</th><th>Type</th><th>DR/CR</th><th>Amount</th><th>Points</th><th>Cashback</th></tr></thead><tbody>' + txnRows + '</tbody></table></div>' +
        '</div>';
        $('#ccHistModalSub').text((bill.card_name || '') + ' · ' + (bill.bill_month_label || ''));
        $('#ccHistModalBody').html(
          '<div class="cc-hist-detail-grid">' +
            '<div class="cc-hist-detail-card"><h6>Credit Card Information</h6>' +
              detailRow('Card Name', card.card_name || bill.card_name) +
              detailRow('Bank', card.bank_name || bill.bank_name) +
              detailRow('Last 4 Digits', card.last4 || bill.last4) +
              detailRow('Card Holder', card.holder_name || '—') +
              detailRow('Card Type', card.card_type_label || card.card_type || '—') +
            '</div>' +
            '<div class="cc-hist-detail-card"><h6>Monthly Statement Details</h6>' +
              detailRow('Billing Month', bill.bill_month_label) +
              detailRow('Financial Year', bill.financial_year) +
              detailRow('Statement Date', bill.statement_date_label) +
              detailRow('Due Date', bill.due_date_label) +
              detailRow('Payment Status', bill.status_label + (bill.is_overdue ? ' · Overdue' : '')) +
            '</div>' +
          '</div>' +
          '<div class="cc-hist-detail-grid">' +
            '<div class="cc-hist-detail-card"><h6>Amounts</h6>' +
              detailRow('Total Bill Amount', bill.statement_amount_label) +
              detailRow('Minimum Amount Due', bill.minimum_due_label) +
              detailRow('Total Paid', bill.paid_amount_label) +
              detailRow('Remaining Balance', bill.outstanding_amount_label) +
            '</div>' +
            '<div class="cc-hist-detail-card"><h6>Statement &amp; Notes</h6>' +
              detailRow('Uploaded Statement', '') +
              '<div class="cc-hist-detail-row"><span></span><strong>' + statement + '</strong></div>' +
              detailRow('Notes', bill.notes || '—') +
            '</div>' +
          '</div>' +
          txnHtml +
          '<div class="cc-hist-detail-card"><h6>Associated Payment History</h6>' +
            '<table class="cc-hist-pay-table"><thead><tr><th>Date</th><th>Amount</th><th>Mode</th><th>Paid From</th><th>Reference</th></tr></thead><tbody>' + payRows + '</tbody></table>' +
          '</div>'
        );
      })
      .fail(function (xhr) {
        $('#ccHistModalBody').html('<p>Could not load this bill.</p>');
        notify('error', 'Unable to load bill', (xhr.responseJSON && xhr.responseJSON.message) || 'Could not load the bill.');
      });
  }

  $('#ccHistSearch').on('input', function () { currentPage = 1; applyFilters(); });
  $('#ccHistCard, #ccHistBank, #ccHistMonth, #ccHistYear, #ccHistStatus').on('change', function () { currentPage = 1; applyFilters(); });
  $('#ccHistDateFrom, #ccHistDateTo').on('input', function () { this.value = maskDmy(this.value); currentPage = 1; applyFilters(); });
  $('#ccHistResetBtn').on('click', function () {
    $('#ccHistSearch, #ccHistDateFrom, #ccHistDateTo').val('');
    $('#ccHistCard, #ccHistBank, #ccHistMonth, #ccHistYear, #ccHistStatus').val('');
    currentPage = 1;
    applyFilters();
  });
  $('#ccHistPager').on('click', '[data-page]', function () {
    var page = String($(this).attr('data-page') || '');
    var pages = Math.max(1, Math.ceil((filteredBills().length || 1) / pageSize));
    if (page === 'prev') currentPage = Math.max(1, currentPage - 1);
    else if (page === 'next') currentPage = Math.min(pages, currentPage + 1);
    else currentPage = parseInt(page, 10) || 1;
    applyFilters();
  });
  $('#ccHistExcelBtn').on('click', function () { window.location.href = exportUrl('export_excel'); });
  $('#ccHistPdfBtn').on('click', function () { window.location.href = exportUrl('export_pdf'); });
  $('#ccHistPrintBtn').on('click', function () { window.open(exportUrl('print'), '_blank'); });
  $(document).on('click', '[data-hist-action="view"]', function () {
    openBill(parseInt($(this).attr('data-id'), 10) || 0);
  });

  applyFilters();
  if (parseInt(boot.open_id, 10) > 0) {
    openBill(parseInt(boot.open_id, 10));
  }
})(jQuery);
</script>
JS;

$ccPageTitle = 'Bill History';
$ccBodyClass = 'cc-bill-history-page';
include __DIR__ . '/_layout.php';
