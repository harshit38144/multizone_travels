<?php
/**
 * Payment History — confirmed and reversed credit card payments.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['role']) || (string) $_SESSION['role'] !== '1') {
    header('Location: ../index.php');
    exit;
}
require_once __DIR__ . '/../connection.php';
require_once __DIR__ . '/includes/credit_card_payment_history_db.php';

ccEnsureCreditCardTables($conn);
$ccCsrf = ccCsrfToken();
$payments = ccFetchPaymentHistory($conn);
$preselectBillId = (int) ($_GET['bill_id'] ?? 0);
$preselectCardId = (int) ($_GET['card_id'] ?? 0);
$preselectStatus = trim((string) ($_GET['status'] ?? ''));
$preselectFrom = ccHistoryParseDate($_GET['date_from'] ?? '');
$preselectTo = ccHistoryParseDate($_GET['date_to'] ?? '');
$preselectFromLabel = $preselectFrom !== '' ? ccFormatDateDmy($preselectFrom) : '';
$preselectToLabel = $preselectTo !== '' ? ccFormatDateDmy($preselectTo) : '';
$filters = [
    'bill_id' => $preselectBillId,
    'card_id' => $preselectCardId,
    'status' => $preselectStatus,
    'date_from' => $preselectFrom,
    'date_to' => $preselectTo,
];
$visiblePayments = ccFilterPaymentHistory($payments, $filters);
$summary = ccPaymentHistorySummary($visiblePayments);
$cards = ccHistoryCardOptions($conn);
$banks = ccFetchBanks($conn);
$modes = ccPaymentModes();
$canManage = ccCanManagePaymentRecords();

function ccRenderPaymentHistoryRow(array $payment, $index, $canManage): string
{
    ob_start();
    ?>
    <tr data-id="<?= (int) $payment['id'] ?>">
        <td><?= (int) $index ?></td>
        <td><?= htmlspecialchars($payment['payment_date_label'], ENT_QUOTES, 'UTF-8') ?></td>
        <td>
            <div class="cc-ph-card-cell">
                <span class="cc-ph-mini-card tone-<?= htmlspecialchars($payment['card_tone'], ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"><span class="chip"></span></span>
                <strong><?= htmlspecialchars($payment['card_name'], ENT_QUOTES, 'UTF-8') ?></strong>
            </div>
        </td>
        <td>
            <div class="cc-ph-bank-cell">
                <span class="cc-ph-bank-logo tone-<?= htmlspecialchars($payment['bank_tone'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($payment['bank_mark'], ENT_QUOTES, 'UTF-8') ?></span>
                <span><?= htmlspecialchars($payment['bank_name'], ENT_QUOTES, 'UTF-8') ?></span>
            </div>
        </td>
        <td><?= htmlspecialchars($payment['last4'], ENT_QUOTES, 'UTF-8') ?></td>
        <td><?= htmlspecialchars($payment['bill_month_label'] ?: '—', ENT_QUOTES, 'UTF-8') ?></td>
        <td class="cc-ph-amt"><?= htmlspecialchars($payment['amount_label'], ENT_QUOTES, 'UTF-8') ?></td>
        <td><?= htmlspecialchars($payment['payment_method_label'], ENT_QUOTES, 'UTF-8') ?></td>
        <td><?= htmlspecialchars($payment['paid_from_account'] ?: '—', ENT_QUOTES, 'UTF-8') ?></td>
        <td><?= htmlspecialchars($payment['reference_no'] ?: '—', ENT_QUOTES, 'UTF-8') ?></td>
        <td>
            <?php if (!empty($payment['has_receipt'])): ?>
                <a href="credit_cards/ajax/payments.php?action=receipt&amp;id=<?= (int) $payment['id'] ?>">Download</a>
            <?php else: ?>
                —
            <?php endif; ?>
        </td>
        <td><span class="cc-ph-status <?= htmlspecialchars($payment['status_cls'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($payment['status_label'], ENT_QUOTES, 'UTF-8') ?></span></td>
        <td><?= htmlspecialchars($payment['recorded_by'], ENT_QUOTES, 'UTF-8') ?></td>
        <td class="cc-ph-actions-col">
            <div class="cc-ph-actions">
                <button type="button" class="cc-ph-act is-view" title="View Payment Details" data-pay-action="view" data-id="<?= (int) $payment['id'] ?>"><i class="far fa-eye"></i></button>
                <?php if (!empty($payment['has_receipt'])): ?>
                    <a class="cc-ph-act is-download" title="Download Receipt" href="credit_cards/ajax/payments.php?action=receipt&amp;id=<?= (int) $payment['id'] ?>"><i class="fas fa-download"></i></a>
                <?php else: ?>
                    <button type="button" class="cc-ph-act is-download" title="No receipt uploaded" disabled><i class="fas fa-download"></i></button>
                <?php endif; ?>
                <?php if ($canManage && !empty($payment['can_correct'])): ?>
                    <button type="button" class="cc-ph-act is-edit" title="Correct Payment" data-pay-action="correct" data-id="<?= (int) $payment['id'] ?>"><i class="fas fa-pen"></i></button>
                <?php endif; ?>
                <?php if ($canManage && !empty($payment['can_reverse'])): ?>
                    <button type="button" class="cc-ph-act is-reverse" title="Reverse Payment" data-pay-action="reverse" data-id="<?= (int) $payment['id'] ?>"><i class="fas fa-undo"></i></button>
                <?php endif; ?>
            </div>
        </td>
    </tr>
    <?php
    return (string) ob_get_clean();
}

ob_start();
?>
<div class="cc-ph-page">
    <div class="cc-ph-head">
        <div class="cc-ph-head-left">
            <a href="credit_cards/payment_entry.php" class="cc-ph-back" title="Back" aria-label="Back"><i class="fas fa-arrow-left"></i></a>
            <div>
                <h1 class="cc-ph-title">Payment History</h1>
                <nav class="cc-ph-crumb" aria-label="Breadcrumb">
                    <a href="credit_cards/dashboard.php">Dashboard</a>
                    <span class="sep">›</span>
                    <a href="credit_cards/payments.php">Payments</a>
                    <span class="sep">›</span>
                    <span class="current">Payment History</span>
                </nav>
            </div>
        </div>
        <div class="cc-ph-head-actions">
            <a href="credit_cards/dashboard.php" class="btn cc-ph-tool" data-mz-tab-title="Dashboard"><i class="fas fa-tachometer-alt"></i> Back to Dashboard</a>
            <button type="button" class="btn cc-ph-tool" id="ccPhExcelBtn"><i class="fas fa-file-excel"></i> Excel Export</button>
            <button type="button" class="btn cc-ph-tool" id="ccPhPdfBtn"><i class="fas fa-file-pdf"></i> PDF Export</button>
            <button type="button" class="btn cc-ph-tool" id="ccPhPrintBtn"><i class="fas fa-print"></i> Print</button>
        </div>
    </div>

    <div class="cc-ph-kpis">
        <div class="cc-ph-kpi"><span class="cc-ph-kpi-icon tone-red"><i class="fas fa-receipt"></i></span><div><div class="k">Total Payment Records</div><div class="v" id="ccPhKpiRecords"><?= (int) $summary['total_records'] ?></div></div></div>
        <div class="cc-ph-kpi"><span class="cc-ph-kpi-icon tone-green"><i class="fas fa-check-circle"></i></span><div><div class="k">Total Confirmed Payments</div><div class="v" id="ccPhKpiConfirmed"><?= htmlspecialchars($summary['confirmed_amount_label'], ENT_QUOTES, 'UTF-8') ?></div></div></div>
        <div class="cc-ph-kpi"><span class="cc-ph-kpi-icon tone-blue"><i class="fas fa-calendar-alt"></i></span><div><div class="k">Payments This Month</div><div class="v" id="ccPhKpiMonth"><?= htmlspecialchars($summary['month_amount_label'], ENT_QUOTES, 'UTF-8') ?> <span class="sub" id="ccPhKpiMonthCount">(<?= (int) $summary['month_count'] ?>)</span></div></div></div>
        <div class="cc-ph-kpi"><span class="cc-ph-kpi-icon tone-orange"><i class="fas fa-undo"></i></span><div><div class="k">Reversed Payments</div><div class="v" id="ccPhKpiReversed"><?= (int) $summary['reversed_count'] ?></div></div></div>
    </div>

    <div class="cc-ph-toolbar">
        <div class="cc-ph-search">
            <i class="fas fa-search"></i>
            <input type="search" id="ccPhSearch" placeholder="Search by card, bank, reference or account..." autocomplete="off">
        </div>
        <div class="cc-ph-filters">
            <div class="cc-ph-select">
                <select id="ccPhCard" aria-label="Card Filter">
                    <option value="">All Cards</option>
                    <?php foreach ($cards as $card): ?>
                        <option value="<?= (int) $card['id'] ?>"<?= (int) $card['id'] === $preselectCardId ? ' selected' : '' ?>><?= htmlspecialchars($card['label'], ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="cc-ph-select">
                <select id="ccPhBank" aria-label="Bank Filter">
                    <option value="">All Banks</option>
                    <?php foreach ($banks as $bank): ?>
                        <option value="<?= htmlspecialchars($bank['name'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($bank['name'], ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="cc-ph-select">
                <select id="ccPhMode" aria-label="Payment Mode Filter">
                    <option value="">All Modes</option>
                    <?php foreach ($modes as $modeKey => $modeLabel): ?>
                        <option value="<?= htmlspecialchars($modeKey, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($modeLabel, ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="cc-ph-select">
                <select id="ccPhStatus" aria-label="Status Filter">
                    <option value="">All Statuses</option>
                    <option value="posted"<?= $preselectStatus === 'posted' ? ' selected' : '' ?>>Confirmed</option>
                    <option value="void"<?= $preselectStatus === 'void' ? ' selected' : '' ?>>Reversed</option>
                </select>
            </div>
            <input type="text" class="cc-ph-date" id="ccPhDateFrom" placeholder="From DD/MM/YYYY" maxlength="10" value="<?= htmlspecialchars($preselectFromLabel, ENT_QUOTES, 'UTF-8') ?>">
            <input type="text" class="cc-ph-date" id="ccPhDateTo" placeholder="To DD/MM/YYYY" maxlength="10" value="<?= htmlspecialchars($preselectToLabel, ENT_QUOTES, 'UTF-8') ?>">
            <button type="button" class="btn cc-ph-tool" id="ccPhResetBtn">Reset Filters</button>
        </div>
    </div>

    <div class="cc-ph-panel">
        <div class="cc-ph-table-wrap<?= $visiblePayments ? '' : ' is-hidden' ?>">
            <table class="cc-ph-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Payment Date</th>
                        <th>Card Name</th>
                        <th>Bank</th>
                        <th>Last 4 Digits</th>
                        <th>Billing Month</th>
                        <th>Payment Amount</th>
                        <th>Payment Mode</th>
                        <th>Paid From Account</th>
                        <th>Transaction Reference</th>
                        <th>Receipt</th>
                        <th>Payment Status</th>
                        <th>Recorded By</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="ccPhTableBody">
                    <?php foreach ($visiblePayments as $i => $payment) { echo ccRenderPaymentHistoryRow($payment, $i + 1, $canManage); } ?>
                </tbody>
            </table>
        </div>
        <div class="cc-ph-empty<?= $visiblePayments ? ' is-hidden' : '' ?>" id="ccPhEmpty">
            <div class="cc-ph-empty-icon"><i class="fas fa-receipt"></i></div>
            <h3>No payment records yet</h3>
            <p>Payments recorded in Payment Entry will appear here for review, correction and reversal.</p>
        </div>
        <div class="cc-ph-foot">
            <span id="ccPhShowing"><?= $visiblePayments ? ('Showing 1 to ' . count($visiblePayments) . ' of ' . count($visiblePayments) . ' entries') : 'Showing 0 of 0 entries' ?></span>
            <div class="cc-ph-pager" id="ccPhPager"></div>
        </div>
    </div>
</div>

<div class="modal fade" id="ccPhViewModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered cc-ph-dialog" role="document">
        <div class="modal-content cc-ph-content">
            <div class="cc-ph-modal-header">
                <div>
                    <h5 class="cc-ph-modal-title">Payment Details</h5>
                    <p class="cc-ph-modal-sub" id="ccPhViewSub">Review the recorded payment.</p>
                </div>
                <button type="button" class="cc-ph-modal-close" data-dismiss="modal" aria-label="Close"><i class="fas fa-times"></i></button>
            </div>
            <div class="cc-ph-modal-body" id="ccPhViewBody"><p>Loading payment details...</p></div>
        </div>
    </div>
</div>

<div class="modal fade" id="ccPhCorrectModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered cc-ph-dialog" role="document">
        <div class="modal-content cc-ph-content">
            <div class="cc-ph-modal-header">
                <div>
                    <h5 class="cc-ph-modal-title">Correct Payment</h5>
                    <p class="cc-ph-modal-sub">Update the confirmed payment. The original values stay in the audit history.</p>
                </div>
                <button type="button" class="cc-ph-modal-close" data-dismiss="modal" aria-label="Close"><i class="fas fa-times"></i></button>
            </div>
            <form id="ccPhCorrectForm" onsubmit="return false;">
                <input type="hidden" id="ccPhCorrectId" value="">
                <div class="cc-ph-modal-body">
                    <div class="cc-ph-form-grid">
                        <label>Payment Amount<input type="text" class="form-control" id="ccPhCorrectAmount" inputmode="decimal"></label>
                        <label>Payment Date<input type="text" class="form-control" id="ccPhCorrectDate" maxlength="10" placeholder="DD/MM/YYYY"></label>
                        <label>Payment Mode
                            <select class="form-control" id="ccPhCorrectMode">
                                <?php foreach ($modes as $modeKey => $modeLabel): ?>
                                    <option value="<?= htmlspecialchars($modeKey, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($modeLabel, ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label>Paid From Account<input type="text" class="form-control" id="ccPhCorrectAccount" maxlength="120"></label>
                        <label>Transaction Reference<input type="text" class="form-control" id="ccPhCorrectReference" maxlength="80"></label>
                        <label class="full">Remarks<textarea class="form-control" id="ccPhCorrectRemarks" rows="2" maxlength="500"></textarea></label>
                        <label class="full">Correction Reason<textarea class="form-control" id="ccPhCorrectReason" rows="2" maxlength="500" placeholder="Why is this payment being corrected?"></textarea></label>
                    </div>
                </div>
                <div class="cc-ph-modal-footer">
                    <button type="button" class="btn cc-ph-tool" data-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn cc-ph-save" id="ccPhCorrectSave">Save Correction</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php
$ccBodyHtml = ob_get_clean();

$ccExtraHead = '<link rel="stylesheet" href="plugins/sweetalert2/sweetalert2.min.css">' . <<<'CSS'
<style>
.cc-ph-page { --cc-red:#e11d2e; --cc-border:#e7ebf1; --cc-text:#0f172a; --cc-muted:#64748b; padding:.35rem 0 1.5rem; }
.cc-ph-head { display:flex; justify-content:space-between; gap:1rem; flex-wrap:wrap; margin-bottom:1rem; }
.cc-ph-head-left { display:flex; gap:.75rem; }
.cc-ph-back { width:36px; height:36px; border-radius:8px; border:1px solid #e2e8f0; background:#fff; color:#475569; display:inline-flex; align-items:center; justify-content:center; text-decoration:none; }
.cc-ph-title { margin:0; font-size:1.45rem; font-weight:750; }
.cc-ph-crumb { margin-top:.3rem; font-size:.8rem; color:var(--cc-muted); display:flex; gap:.3rem; flex-wrap:wrap; }
.cc-ph-crumb a { color:var(--cc-muted); text-decoration:none; }
.cc-ph-head-actions, .cc-ph-filters { display:flex; gap:.45rem; flex-wrap:wrap; }
.cc-ph-tool, .cc-ph-save { height:40px; border-radius:10px; font-size:.84rem; font-weight:650; padding:0 .85rem; display:inline-flex; align-items:center; gap:.4rem; }
.cc-ph-tool { border:1px solid #e2e8f0; background:#fff; color:#334155; }
.cc-ph-save { border:1px solid #e11d2e; background:#e11d2e; color:#fff; }
.cc-ph-kpis { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:.7rem; margin-bottom:.9rem; }
.cc-ph-kpi { background:#fff; border:1px solid var(--cc-border); border-radius:14px; padding:.85rem .9rem; display:flex; gap:.75rem; align-items:center; }
.cc-ph-kpi-icon { width:42px; height:42px; border-radius:12px; display:inline-flex; align-items:center; justify-content:center; }
.cc-ph-kpi-icon.tone-red { background:#fee2e2; color:#dc2626; }
.cc-ph-kpi-icon.tone-green { background:#dcfce7; color:#16a34a; }
.cc-ph-kpi-icon.tone-blue { background:#dbeafe; color:#2563eb; }
.cc-ph-kpi-icon.tone-orange { background:#ffedd5; color:#ea580c; }
.cc-ph-kpi .k { font-size:.72rem; font-weight:650; color:var(--cc-muted); text-transform:uppercase; }
.cc-ph-kpi .v { font-size:1.05rem; font-weight:750; }
.cc-ph-kpi .sub { font-size:.78rem; color:var(--cc-muted); }
.cc-ph-toolbar { display:flex; flex-direction:column; gap:.7rem; margin-bottom:.85rem; }
.cc-ph-search { position:relative; max-width:460px; }
.cc-ph-search i { position:absolute; left:.85rem; top:50%; transform:translateY(-50%); color:#94a3b8; }
.cc-ph-search input, .cc-ph-date, .cc-ph-select select { height:40px; border:1px solid #e2e8f0; border-radius:10px; background:#fff; }
.cc-ph-search input { width:100%; padding:0 1rem 0 2.35rem; }
.cc-ph-select select, .cc-ph-date { padding:0 .8rem; min-width:140px; }
.cc-ph-panel { background:#fff; border:1px solid var(--cc-border); border-radius:14px; overflow:hidden; }
.cc-ph-table-wrap { overflow:auto; }
.cc-ph-table-wrap.is-hidden, .cc-ph-empty.is-hidden { display:none; }
.cc-ph-table { width:100%; border-collapse:collapse; min-width:1560px; }
.cc-ph-table th { background:#fff1f2; font-size:.74rem; text-transform:uppercase; padding:.8rem; text-align:left; white-space:nowrap; }
.cc-ph-table td { padding:.8rem; border-bottom:1px solid #f1f5f9; font-size:.86rem; vertical-align:middle; }
.cc-ph-card-cell, .cc-ph-bank-cell { display:flex; align-items:center; gap:.55rem; }
.cc-ph-mini-card { width:36px; height:24px; border-radius:6px; position:relative; background:linear-gradient(135deg,#e11d2e,#9f1239); }
.cc-ph-mini-card .chip { position:absolute; left:5px; top:6px; width:9px; height:6px; border-radius:2px; background:rgba(255,255,255,.45); }
.cc-ph-mini-card.tone-regalia { background:linear-gradient(135deg,#1f2937,#111827); }
.cc-ph-mini-card.tone-sbi { background:linear-gradient(135deg,#2563eb,#1d4ed8); }
.cc-ph-mini-card.tone-amazon { background:linear-gradient(135deg,#f97316,#ea580c); }
.cc-ph-mini-card.tone-axis { background:linear-gradient(135deg,#7c3aed,#5b21b6); }
.cc-ph-bank-logo { width:24px; height:24px; border-radius:8px; display:inline-flex; align-items:center; justify-content:center; font-size:.55rem; font-weight:800; color:#fff; background:#be123c; }
.cc-ph-bank-logo.tone-hdfc { background:#1d4ed8; }
.cc-ph-bank-logo.tone-sbi { background:#2563eb; }
.cc-ph-amt { font-weight:750; color:#16a34a; white-space:nowrap; }
.cc-ph-status { display:inline-flex; padding:.25rem .55rem; border-radius:999px; font-size:.72rem; font-weight:750; }
.cc-ph-status.is-confirmed { background:#dcfce7; color:#15803d; }
.cc-ph-status.is-reversed { background:#fee2e2; color:#b91c1c; }
.cc-ph-actions { display:inline-flex; gap:.3rem; }
.cc-ph-act { width:30px; height:30px; border-radius:8px; border:1px solid #e2e8f0; background:#fff; display:inline-flex; align-items:center; justify-content:center; color:#2563eb; text-decoration:none; }
.cc-ph-act.is-reverse { color:#e11d48; }
.cc-ph-act:disabled { opacity:.55; }
.cc-ph-empty { padding:2.4rem 1.25rem; text-align:center; }
.cc-ph-empty-icon { width:52px; height:52px; margin:0 auto .85rem; border-radius:14px; display:flex; align-items:center; justify-content:center; background:#fff1f2; color:#e11d2e; }
.cc-ph-foot { display:flex; justify-content:space-between; padding:.85rem 1rem; border-top:1px solid #f1f5f9; color:var(--cc-muted); font-size:.82rem; }
.cc-ph-pager { display:inline-flex; gap:.3rem; }
.cc-page-btn { min-width:32px; height:32px; border-radius:8px; border:1px solid #e2e8f0; background:#fff; }
.cc-page-btn.is-active { background:#e11d2e; border-color:#e11d2e; color:#fff; }
.cc-ph-dialog { max-width:760px; }
.cc-ph-content { border:0; border-radius:18px; overflow:hidden; }
.cc-ph-modal-header { display:flex; justify-content:space-between; padding:1.1rem 1.2rem; background:linear-gradient(135deg,#e11d2e,#9f1239); color:#fff; }
.cc-ph-modal-title { margin:0; font-size:1.15rem; font-weight:750; }
.cc-ph-modal-sub { margin:.25rem 0 0; color:rgba(255,255,255,.88); font-size:.82rem; }
.cc-ph-modal-close { width:32px; height:32px; border:0; border-radius:50%; background:rgba(255,255,255,.18); color:#fff; }
.cc-ph-modal-body { padding:1.1rem 1.2rem; }
.cc-ph-modal-footer { display:flex; justify-content:flex-end; gap:.55rem; padding:0 1.2rem 1.15rem; }
.cc-ph-detail-row { display:flex; justify-content:space-between; gap:.75rem; margin-bottom:.35rem; font-size:.86rem; }
.cc-ph-detail-row span { color:#64748b; }
.cc-ph-form-grid { display:grid; grid-template-columns:1fr 1fr; gap:.75rem; }
.cc-ph-form-grid label { display:flex; flex-direction:column; gap:.3rem; font-size:.8rem; font-weight:650; color:#334155; }
.cc-ph-form-grid .full { grid-column:1 / -1; }
.cc-ph-audit { margin-top:1rem; }
.cc-ph-audit h6 { color:#e11d2e; font-weight:750; }
@media (max-width:991.98px) { .cc-ph-kpis { grid-template-columns:1fr 1fr; } }
@media (max-width:767.98px) { .cc-ph-kpis, .cc-ph-form-grid { grid-template-columns:1fr; } }
</style>
CSS;

$ccExtraFooter = '<script src="plugins/sweetalert2/sweetalert2.min.js"></script>' . "\n"
    . '<script>window.CC_PH_BOOT = ' . json_encode([
        'csrf' => $ccCsrf,
        'payments' => $visiblePayments,
        'all_payments' => $payments,
        'summary' => $summary,
        'can_manage' => $canManage,
        'bill_id' => $preselectBillId,
        'card_id' => $preselectCardId,
        'status' => $preselectStatus,
        'date_from' => $preselectFromLabel,
        'date_to' => $preselectToLabel,
        'endpoint' => 'credit_cards/ajax/payment_history.php',
        'receipt_endpoint' => 'credit_cards/ajax/payments.php',
        'page_size' => 10,
    ], JSON_UNESCAPED_UNICODE) . ';</script>' . "\n" . <<<'JS'
<script>
(function ($) {
  var boot = window.CC_PH_BOOT || {};
  var payments = Array.isArray(boot.all_payments) ? boot.all_payments.slice() : [];
  var csrf = String(boot.csrf || '');
  var endpoint = String(boot.endpoint || 'credit_cards/ajax/payment_history.php');
  var receiptEndpoint = String(boot.receipt_endpoint || 'credit_cards/ajax/payments.php');
  var canManage = !!boot.can_manage;
  var billFilter = parseInt(boot.bill_id, 10) || 0;
  var pageSize = parseInt(boot.page_size, 10) || 10;
  var currentPage = 1;
  var saving = false;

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
      q: $('#ccPhSearch').val() || '',
      card_id: $('#ccPhCard').val() || '',
      bank: $('#ccPhBank').val() || '',
      mode: $('#ccPhMode').val() || '',
      status: $('#ccPhStatus').val() || '',
      bill_id: billFilter || '',
      date_from: $('#ccPhDateFrom').val() || '',
      date_to: $('#ccPhDateTo').val() || ''
    };
  }

  function filteredPayments() {
    var filters = currentFilters();
    var q = String(filters.q).trim().toLowerCase();
    var from = dmyToIso(filters.date_from);
    var to = dmyToIso(filters.date_to);
    return payments.filter(function (payment) {
      var hay = String((payment.card_name || '') + ' ' + (payment.last4 || '') + ' ' + (payment.bank_name || '') + ' ' + (payment.reference_no || '') + ' ' + (payment.paid_from_account || '') + ' ' + (payment.payment_method_label || '') + ' ' + (payment.status_label || '') + ' ' + (payment.recorded_by || '')).toLowerCase();
      return (!q || hay.indexOf(q) !== -1)
        && (!filters.card_id || String(payment.card_id) === String(filters.card_id))
        && (!filters.bank || payment.bank_name === filters.bank)
        && (!filters.mode || payment.payment_method === filters.mode)
        && (!filters.status || payment.status === filters.status)
        && (!billFilter || Number(payment.bill_id) === billFilter)
        && (!from || payment.payment_date >= from)
        && (!to || payment.payment_date <= to);
    });
  }

  function moneyLabel(amount) {
    var value = Math.abs(Number(amount || 0));
    var parts = value.toFixed(2).split('.');
    var last3 = parts[0].slice(-3);
    var rest = parts[0].slice(0, -3);
    if (rest) rest = rest.replace(/\B(?=(\d{2})+(?!\d))/g, ',');
    var text = '₹' + (rest ? rest + ',' + last3 : last3);
    if (parts[1] !== '00') text += '.' + parts[1];
    return text;
  }

  function summaryOf(rows) {
    var confirmed = 0, monthAmount = 0, monthCount = 0, reversed = 0;
    var now = new Date();
    var month = now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0');
    rows.forEach(function (payment) {
      if (payment.status === 'void') { reversed += 1; return; }
      confirmed += Number(payment.amount || 0);
      if (String(payment.payment_date || '').indexOf(month) === 0) {
        monthAmount += Number(payment.amount || 0);
        monthCount += 1;
      }
    });
    return { total_records: rows.length, confirmed_amount_label: moneyLabel(confirmed), month_amount_label: moneyLabel(monthAmount), month_count: monthCount, reversed_count: reversed };
  }

  function renderPager(total) {
    var pages = Math.max(1, Math.ceil((total || 1) / pageSize));
    if (currentPage > pages) currentPage = pages;
    var html = '<button type="button" class="cc-page-btn" data-page="prev"' + (currentPage <= 1 ? ' disabled' : '') + '>&lsaquo;</button>';
    for (var i = 1; i <= pages; i++) html += '<button type="button" class="cc-page-btn' + (i === currentPage ? ' is-active' : '') + '" data-page="' + i + '">' + i + '</button>';
    html += '<button type="button" class="cc-page-btn" data-page="next"' + (currentPage >= pages ? ' disabled' : '') + '>&rsaquo;</button>';
    $('#ccPhPager').html(total ? html : '');
  }

  function renderRow(payment, index) {
    var receipt = payment.has_receipt
      ? '<a class="cc-ph-act is-download" title="Download Receipt" href="' + receiptEndpoint + '?action=receipt&id=' + payment.id + '"><i class="fas fa-download"></i></a>'
      : '<button type="button" class="cc-ph-act is-download" title="No receipt uploaded" disabled><i class="fas fa-download"></i></button>';
    var manage = '';
    if (canManage && payment.can_correct) manage += '<button type="button" class="cc-ph-act is-edit" title="Correct Payment" data-pay-action="correct" data-id="' + payment.id + '"><i class="fas fa-pen"></i></button>';
    if (canManage && payment.can_reverse) manage += '<button type="button" class="cc-ph-act is-reverse" title="Reverse Payment" data-pay-action="reverse" data-id="' + payment.id + '"><i class="fas fa-undo"></i></button>';
    return '<tr data-id="' + payment.id + '">' +
      '<td>' + index + '</td>' +
      '<td>' + escapeHtml(payment.payment_date_label) + '</td>' +
      '<td><div class="cc-ph-card-cell"><span class="cc-ph-mini-card tone-' + escapeHtml(payment.card_tone) + '"><span class="chip"></span></span><strong>' + escapeHtml(payment.card_name) + '</strong></div></td>' +
      '<td><div class="cc-ph-bank-cell"><span class="cc-ph-bank-logo tone-' + escapeHtml(payment.bank_tone) + '">' + escapeHtml(payment.bank_mark) + '</span><span>' + escapeHtml(payment.bank_name) + '</span></div></td>' +
      '<td>' + escapeHtml(payment.last4) + '</td>' +
      '<td>' + escapeHtml(payment.bill_month_label || '—') + '</td>' +
      '<td class="cc-ph-amt">' + escapeHtml(payment.amount_label) + '</td>' +
      '<td>' + escapeHtml(payment.payment_method_label) + '</td>' +
      '<td>' + escapeHtml(payment.paid_from_account || '—') + '</td>' +
      '<td>' + escapeHtml(payment.reference_no || '—') + '</td>' +
      '<td>' + (payment.has_receipt ? '<a href="' + receiptEndpoint + '?action=receipt&id=' + payment.id + '">Download</a>' : '—') + '</td>' +
      '<td><span class="cc-ph-status ' + escapeHtml(payment.status_cls) + '">' + escapeHtml(payment.status_label) + '</span></td>' +
      '<td>' + escapeHtml(payment.recorded_by) + '</td>' +
      '<td><div class="cc-ph-actions"><button type="button" class="cc-ph-act is-view" title="View Payment Details" data-pay-action="view" data-id="' + payment.id + '"><i class="far fa-eye"></i></button>' + receipt + manage + '</div></td>' +
    '</tr>';
  }

  function applyFilters() {
    var matched = filteredPayments();
    var summary = summaryOf(matched);
    var total = matched.length;
    var start = total ? ((currentPage - 1) * pageSize) : 0;
    var pageRows = matched.slice(start, start + pageSize);
    var html = '';
    pageRows.forEach(function (payment, idx) { html += renderRow(payment, start + idx + 1); });
    $('#ccPhTableBody').html(html);
    $('#ccPhKpiRecords').text(summary.total_records);
    $('#ccPhKpiConfirmed').text(summary.confirmed_amount_label);
    $('#ccPhKpiMonth').html(summary.month_amount_label + ' <span class="sub" id="ccPhKpiMonthCount">(' + summary.month_count + ')</span>');
    $('#ccPhKpiReversed').text(summary.reversed_count);
    if (!payments.length) $('#ccPhShowing').text('Showing 0 of 0 entries');
    else if (!total) $('#ccPhShowing').text('Showing 0 of ' + payments.length + ' entries');
    else $('#ccPhShowing').text('Showing ' + (start + 1) + ' to ' + (start + pageRows.length) + ' of ' + total + ' entries');
    $('#ccPhEmpty').toggleClass('is-hidden', total > 0);
    $('.cc-ph-table-wrap').toggleClass('is-hidden', total === 0);
    renderPager(total);
  }

  function refreshPayments(next) {
    if (Array.isArray(next)) payments = next.slice();
    currentPage = 1;
    applyFilters();
  }

  function exportUrl(action) {
    return endpoint + '?' + $.param($.extend({ action: action }, currentFilters()));
  }

  function detailRow(label, value) {
    return '<div class="cc-ph-detail-row"><span>' + escapeHtml(label) + '</span><strong>' + escapeHtml(value || '—') + '</strong></div>';
  }

  function openView(id) {
    $('#ccPhViewBody').html('<p>Loading payment details...</p>');
    $('#ccPhViewModal').modal('show');
    $.ajax({ url: endpoint, method: 'POST', dataType: 'json', data: { action: 'get', id: id } }).done(function (res) {
      if (!res || !res.success || !res.payment) {
        notify('error', 'Unable to load payment', (res && res.message) || 'Payment not found.');
        return;
      }
      var payment = res.payment;
      var bill = res.bill || {};
      var audit = Array.isArray(res.audit) ? res.audit : [];
      var auditHtml = audit.length ? audit.map(function (row) {
        return '<div class="cc-ph-detail-row"><span>' + escapeHtml(row.created_at_label) + ' · ' + escapeHtml(row.created_by) + '</span><strong>' + escapeHtml(row.action) + '</strong></div>';
      }).join('') : '<p>No audit entries yet.</p>';
      $('#ccPhViewSub').text((payment.card_name || '') + ' · ' + (payment.amount_label || ''));
      $('#ccPhViewBody').html(
        detailRow('Payment Date', payment.payment_date_label) +
        detailRow('Card', payment.card_name + ' · ' + payment.bank_name + ' · ' + payment.last4) +
        detailRow('Billing Month', payment.bill_month_label) +
        detailRow('Payment Amount', payment.amount_label) +
        detailRow('Payment Mode', payment.payment_method_label) +
        detailRow('Paid From Account', payment.paid_from_account) +
        detailRow('Transaction Reference', payment.reference_no) +
        detailRow('Payment Status', payment.status_label) +
        detailRow('Recorded By', payment.recorded_by) +
        detailRow('Remarks', payment.notes) +
        detailRow('Bill Paid / Outstanding', (bill.paid_amount_label || '—') + ' / ' + (bill.pending_amount_label || '—')) +
        (payment.correction_reason ? detailRow('Last Correction', payment.correction_reason) : '') +
        (payment.reversal_reason ? detailRow('Reversal Reason', payment.reversal_reason) : '') +
        '<div class="cc-ph-audit"><h6>Audit History</h6>' + auditHtml + '</div>'
      );
    });
  }

  function openCorrect(id) {
    $.ajax({ url: endpoint, method: 'POST', dataType: 'json', data: { action: 'get', id: id } }).done(function (res) {
      if (!res || !res.success || !res.payment) {
        notify('error', 'Unable to load payment', (res && res.message) || 'Payment not found.');
        return;
      }
      var payment = res.payment;
      $('#ccPhCorrectId').val(payment.id);
      $('#ccPhCorrectAmount').val(payment.amount);
      $('#ccPhCorrectDate').val(payment.payment_date_label);
      $('#ccPhCorrectMode').val(payment.payment_method);
      $('#ccPhCorrectAccount').val(payment.paid_from_account);
      $('#ccPhCorrectReference').val(payment.reference_no);
      $('#ccPhCorrectRemarks').val(payment.notes || '');
      $('#ccPhCorrectReason').val('');
      $('#ccPhCorrectModal').modal('show');
    });
  }

  $('#ccPhSearch').on('input', function () { currentPage = 1; applyFilters(); });
  $('#ccPhCard, #ccPhBank, #ccPhMode, #ccPhStatus').on('change', function () { currentPage = 1; applyFilters(); });
  $('#ccPhDateFrom, #ccPhDateTo, #ccPhCorrectDate').on('input', function () { this.value = maskDmy(this.value); if (this.id !== 'ccPhCorrectDate') { currentPage = 1; applyFilters(); } });
  $('#ccPhResetBtn').on('click', function () {
    $('#ccPhSearch, #ccPhDateFrom, #ccPhDateTo').val('');
    $('#ccPhCard, #ccPhBank, #ccPhMode, #ccPhStatus').val('');
    billFilter = 0;
    currentPage = 1;
    applyFilters();
  });
  $('#ccPhPager').on('click', '[data-page]', function () {
    var page = String($(this).attr('data-page') || '');
    var pages = Math.max(1, Math.ceil((filteredPayments().length || 1) / pageSize));
    if (page === 'prev') currentPage = Math.max(1, currentPage - 1);
    else if (page === 'next') currentPage = Math.min(pages, currentPage + 1);
    else currentPage = parseInt(page, 10) || 1;
    applyFilters();
  });
  $('#ccPhExcelBtn').on('click', function () { window.location.href = exportUrl('export_excel'); });
  $('#ccPhPdfBtn').on('click', function () { window.location.href = exportUrl('export_pdf'); });
  $('#ccPhPrintBtn').on('click', function () { window.open(exportUrl('print'), '_blank'); });

  $(document).on('click', '[data-pay-action]', function () {
    var action = String($(this).attr('data-pay-action') || '');
    var id = parseInt($(this).attr('data-id'), 10) || 0;
    if (!id) return;
    if (action === 'view') openView(id);
    if (action === 'correct') openCorrect(id);
    if (action === 'reverse') {
      Swal.fire({
        icon: 'warning', title: 'Reverse payment?', text: 'The payment will stay in history as reversed and the bill balance will be restored.',
        input: 'text', inputPlaceholder: 'Reason for reversal', showCancelButton: true, confirmButtonColor: '#c4121a', confirmButtonText: 'Reverse'
      }).then(function (result) {
        if (!result || !result.isConfirmed) return;
        $.ajax({ url: endpoint, method: 'POST', dataType: 'json', data: { action: 'reverse', csrf_token: csrf, id: id, reason: result.value || '' } })
          .done(function (res) {
            if (!res || !res.success) { notify('error', 'Could not reverse payment', (res && res.message) || 'Could not reverse the payment.'); return; }
            refreshPayments(res.payments || []);
            notify('success', 'Payment reversed', res.message || 'Payment reversed successfully.');
          })
          .fail(function (xhr) { notify('error', 'Could not reverse payment', (xhr.responseJSON && xhr.responseJSON.message) || 'Could not reverse the payment.'); });
      });
    }
  });

  $('#ccPhCorrectForm').on('submit', function () {
    if (saving) return;
    var paymentDate = dmyToIso($('#ccPhCorrectDate').val());
    if (!paymentDate) { notify('warning', 'Check correction details', 'Enter the payment date as DD/MM/YYYY.'); return; }
    saving = true;
    $('#ccPhCorrectSave').prop('disabled', true);
    $.ajax({
      url: endpoint, method: 'POST', dataType: 'json',
      data: {
        action: 'correct', csrf_token: csrf, id: $('#ccPhCorrectId').val(),
        payment_amount: $('#ccPhCorrectAmount').val(), payment_date: paymentDate,
        payment_mode: $('#ccPhCorrectMode').val(), paid_from_account: $('#ccPhCorrectAccount').val(),
        reference_no: $('#ccPhCorrectReference').val(), remarks: $('#ccPhCorrectRemarks').val(),
        correction_reason: $('#ccPhCorrectReason').val()
      }
    }).done(function (res) {
      if (!res || !res.success) { notify('error', 'Could not correct payment', (res && res.message) || 'Could not correct the payment.'); return; }
      $('#ccPhCorrectModal').modal('hide');
      refreshPayments(res.payments || []);
      notify('success', 'Payment corrected', res.message || 'Payment corrected successfully.');
    }).fail(function (xhr) {
      notify('error', 'Could not correct payment', (xhr.responseJSON && xhr.responseJSON.message) || 'Could not correct the payment.');
    }).always(function () {
      saving = false;
      $('#ccPhCorrectSave').prop('disabled', false);
    });
  });

  if (boot.card_id) $('#ccPhCard').val(String(boot.card_id));
  if (boot.status) $('#ccPhStatus').val(boot.status);
  if (boot.date_from) $('#ccPhDateFrom').val(boot.date_from);
  if (boot.date_to) $('#ccPhDateTo').val(boot.date_to);
  applyFilters();
})(jQuery);
</script>
JS;

$ccPageTitle = 'Payment History';
$ccBodyClass = 'cc-payment-history-page';
include __DIR__ . '/_layout.php';
