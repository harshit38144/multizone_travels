<?php
/**
 * Credit Card Rewards — points, cashback, bill-linked earnings and history.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['role']) || (string) $_SESSION['role'] !== '1') {
    header('Location: ../index.php');
    exit;
}
require_once __DIR__ . '/../connection.php';
require_once __DIR__ . '/includes/credit_card_rewards_db.php';

ccEnsureCreditCardTables($conn);
$ccCsrf = ccCsrfToken();
$rewards = ccFetchRewards($conn);
$preselectCardId = (int) ($_GET['card_id'] ?? 0);
$preselectFrom = ccHistoryParseDate($_GET['date_from'] ?? '');
$preselectTo = ccHistoryParseDate($_GET['date_to'] ?? '');
$preselectFromLabel = $preselectFrom !== '' ? ccFormatDateDmy($preselectFrom) : '';
$preselectToLabel = $preselectTo !== '' ? ccFormatDateDmy($preselectTo) : '';
$filters = [
    'card_id' => $preselectCardId,
    'date_from' => $preselectFrom,
    'date_to' => $preselectTo,
];
$visibleRewards = ccFilterRewards($rewards, $filters);
$summary = ccRewardSummary($visibleRewards);
$cards = ccRewardCardOptions($conn);
$types = ccRewardTypeCatalog();
$canManage = ccCanManageCreditCardRewards();

function ccRenderRewardRow(array $reward, $index, $canManage): string
{
    ob_start();
    ?>
    <tr data-id="<?= (int) $reward['id'] ?>">
        <td><?= (int) $index ?></td>
        <td><?= htmlspecialchars($reward['entry_date_label'], ENT_QUOTES, 'UTF-8') ?></td>
        <td>
            <div class="cc-rw-card-cell">
                <span class="cc-rw-mini-card tone-<?= htmlspecialchars($reward['card_tone'], ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"><span class="chip"></span></span>
                <strong><?= htmlspecialchars($reward['card_name'], ENT_QUOTES, 'UTF-8') ?></strong>
            </div>
        </td>
        <td>
            <div class="cc-rw-bank-cell">
                <span class="cc-rw-bank-logo tone-<?= htmlspecialchars($reward['bank_tone'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($reward['bank_mark'], ENT_QUOTES, 'UTF-8') ?></span>
                <span><?= htmlspecialchars($reward['bank_name'], ENT_QUOTES, 'UTF-8') ?></span>
            </div>
        </td>
        <td><?= htmlspecialchars($reward['last4'], ENT_QUOTES, 'UTF-8') ?></td>
        <td><span class="cc-rw-status <?= htmlspecialchars($reward['entry_type_cls'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($reward['entry_type_label'], ENT_QUOTES, 'UTF-8') ?></span></td>
        <td class="cc-rw-pts"><?= htmlspecialchars($reward['points_label'], ENT_QUOTES, 'UTF-8') ?></td>
        <td class="cc-rw-amt"><?= htmlspecialchars($reward['cashback_amount_label'], ENT_QUOTES, 'UTF-8') ?></td>
        <td><?= htmlspecialchars($reward['expiry_date_label'] ?: '—', ENT_QUOTES, 'UTF-8') ?></td>
        <td><?= htmlspecialchars($reward['reference_no'] ?: '—', ENT_QUOTES, 'UTF-8') ?></td>
        <td><?= htmlspecialchars($reward['source_label'], ENT_QUOTES, 'UTF-8') ?></td>
        <td><?= htmlspecialchars($reward['bill_month_label'] ?: '—', ENT_QUOTES, 'UTF-8') ?></td>
        <td class="cc-rw-actions-col">
            <div class="cc-rw-actions">
                <button type="button" class="cc-rw-act is-view" title="View Details" data-rw-action="view" data-id="<?= (int) $reward['id'] ?>"><i class="far fa-eye"></i></button>
                <?php if ($canManage && !empty($reward['can_correct'])): ?>
                    <button type="button" class="cc-rw-act is-edit" title="Correct Reward Entry" data-rw-action="correct" data-id="<?= (int) $reward['id'] ?>"><i class="fas fa-pen"></i></button>
                <?php endif; ?>
            </div>
        </td>
    </tr>
    <?php
    return (string) ob_get_clean();
}

ob_start();
?>
<div class="cc-rw-page">
    <div class="cc-rw-head">
        <div class="cc-rw-head-left">
            <a href="credit_cards/dashboard.php" class="cc-rw-back" title="Back to Dashboard" aria-label="Back to Dashboard" data-mz-tab-title="Dashboard"><i class="fas fa-arrow-left"></i></a>
            <div>
                <h1 class="cc-rw-title">Rewards</h1>
                <nav class="cc-rw-crumb" aria-label="Breadcrumb">
                    <a href="credit_cards/dashboard.php">Dashboard</a>
                    <span class="sep">›</span>
                    <span class="current">Rewards</span>
                </nav>
            </div>
        </div>
        <div class="cc-rw-head-actions">
            <button type="button" class="btn cc-rw-tool" id="ccRwExcelBtn"><i class="fas fa-file-excel"></i> Excel Export</button>
            <button type="button" class="btn cc-rw-tool" id="ccRwPdfBtn"><i class="fas fa-file-pdf"></i> PDF Export</button>
            <button type="button" class="btn cc-rw-tool" id="ccRwPrintBtn"><i class="fas fa-print"></i> Print</button>
            <?php if ($canManage): ?>
                <button type="button" class="btn cc-rw-save" id="ccRwAddBtn"><i class="fas fa-plus"></i> Add Reward</button>
            <?php endif; ?>
        </div>
    </div>

    <div class="cc-rw-kpis">
        <div class="cc-rw-kpi"><span class="cc-rw-kpi-icon tone-green"><i class="fas fa-gift"></i></span><div><div class="k">Total Reward Points Earned</div><div class="v" id="ccRwKpiEarned"><?= htmlspecialchars($summary['total_earned_label'], ENT_QUOTES, 'UTF-8') ?></div></div></div>
        <div class="cc-rw-kpi"><span class="cc-rw-kpi-icon tone-orange"><i class="fas fa-exchange-alt"></i></span><div><div class="k">Total Redeemed Points</div><div class="v" id="ccRwKpiRedeemed"><?= htmlspecialchars($summary['total_redeemed_label'], ENT_QUOTES, 'UTF-8') ?></div></div></div>
        <div class="cc-rw-kpi"><span class="cc-rw-kpi-icon tone-blue"><i class="fas fa-coins"></i></span><div><div class="k">Available Reward Points</div><div class="v" id="ccRwKpiAvailable"><?= htmlspecialchars($summary['available_points_label'], ENT_QUOTES, 'UTF-8') ?></div></div></div>
        <div class="cc-rw-kpi"><span class="cc-rw-kpi-icon tone-red"><i class="fas fa-hourglass-half"></i></span><div><div class="k">Expiring Points</div><div class="v" id="ccRwKpiExpiring"><?= htmlspecialchars($summary['expiring_points_label'], ENT_QUOTES, 'UTF-8') ?></div></div></div>
        <div class="cc-rw-kpi"><span class="cc-rw-kpi-icon tone-teal"><i class="fas fa-rupee-sign"></i></span><div><div class="k">Total Cashback</div><div class="v" id="ccRwKpiCashback"><?= htmlspecialchars($summary['total_cashback_label'], ENT_QUOTES, 'UTF-8') ?></div></div></div>
    </div>

    <div class="cc-rw-toolbar">
        <div class="cc-rw-search">
            <i class="fas fa-search"></i>
            <input type="search" id="ccRwSearch" placeholder="Search by card, bank, type, reference or remarks..." autocomplete="off">
        </div>
        <div class="cc-rw-filters">
            <div class="cc-rw-select">
                <select id="ccRwCard" aria-label="Card Filter">
                    <option value="">All Cards</option>
                    <?php foreach ($cards as $card): ?>
                        <option value="<?= (int) $card['id'] ?>"<?= (int) $card['id'] === $preselectCardId ? ' selected' : '' ?>><?= htmlspecialchars($card['label'], ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <input type="text" class="cc-rw-date" id="ccRwDateFrom" placeholder="From DD/MM/YYYY" maxlength="10" value="<?= htmlspecialchars($preselectFromLabel, ENT_QUOTES, 'UTF-8') ?>">
            <input type="text" class="cc-rw-date" id="ccRwDateTo" placeholder="To DD/MM/YYYY" maxlength="10" value="<?= htmlspecialchars($preselectToLabel, ENT_QUOTES, 'UTF-8') ?>">
            <button type="button" class="btn cc-rw-tool" id="ccRwResetBtn">Reset Filters</button>
        </div>
    </div>

    <div class="cc-rw-panel">
        <div class="cc-rw-table-wrap<?= $visibleRewards ? '' : ' is-hidden' ?>">
            <table class="cc-rw-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Transaction Date</th>
                        <th>Card Name</th>
                        <th>Bank</th>
                        <th>Last 4 Digits</th>
                        <th>Transaction Type</th>
                        <th>Reward Points</th>
                        <th>Cashback Amount</th>
                        <th>Expiry Date</th>
                        <th>Reference Number</th>
                        <th>Source</th>
                        <th>Billing Month</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="ccRwTableBody">
                    <?php foreach ($visibleRewards as $i => $reward) { echo ccRenderRewardRow($reward, $i + 1, $canManage); } ?>
                </tbody>
            </table>
        </div>
        <div class="cc-rw-empty<?= $visibleRewards ? ' is-hidden' : '' ?>" id="ccRwEmpty">
            <div class="cc-rw-empty-icon"><i class="fas fa-gift"></i></div>
            <h3>No reward records yet</h3>
            <p>Add a reward entry or save reward points on a monthly bill to start the reward history.</p>
        </div>
        <div class="cc-rw-foot">
            <span id="ccRwShowing"><?= $visibleRewards ? ('Showing 1 to ' . count($visibleRewards) . ' of ' . count($visibleRewards) . ' entries') : 'Showing 0 of 0 entries' ?></span>
            <div class="cc-rw-pager" id="ccRwPager"></div>
        </div>
    </div>
</div>

<div class="modal fade" id="ccRwFormModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered cc-rw-dialog" role="document">
        <div class="modal-content cc-rw-content">
            <div class="cc-rw-modal-header">
                <div>
                    <h5 class="cc-rw-modal-title" id="ccRwFormTitle">Add Reward</h5>
                    <p class="cc-rw-modal-sub" id="ccRwFormSub">Record reward points or cashback for a credit card.</p>
                </div>
                <button type="button" class="cc-rw-modal-close" data-dismiss="modal" aria-label="Close"><i class="fas fa-times"></i></button>
            </div>
            <form id="ccRwForm" onsubmit="return false;">
                <input type="hidden" id="ccRwFormId" value="">
                <div class="cc-rw-modal-body">
                    <div class="cc-rw-form-grid">
                        <label>Select Credit Card
                            <select class="form-control" id="ccRwFormCard">
                                <option value="">Select card</option>
                                <?php foreach ($cards as $card): ?>
                                    <option value="<?= (int) $card['id'] ?>"><?= htmlspecialchars($card['label'], ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label>Reward Transaction Date<input type="text" class="form-control" id="ccRwFormDate" maxlength="10" placeholder="DD/MM/YYYY"></label>
                        <label>Transaction Type
                            <select class="form-control" id="ccRwFormType">
                                <?php foreach ($types as $typeKey => $typeLabel): ?>
                                    <option value="<?= htmlspecialchars($typeKey, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($typeLabel, ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label>Reward Points<input type="text" class="form-control" id="ccRwFormPoints" inputmode="numeric" placeholder="e.g. 250"></label>
                        <label>Cashback Amount<input type="text" class="form-control" id="ccRwFormCashback" inputmode="decimal" placeholder="0.00"></label>
                        <label>Expiry Date<input type="text" class="form-control" id="ccRwFormExpiry" maxlength="10" placeholder="DD/MM/YYYY"></label>
                        <label>Reference Number<input type="text" class="form-control" id="ccRwFormReference" maxlength="80"></label>
                        <label class="full">Remarks<textarea class="form-control" id="ccRwFormRemarks" rows="2" maxlength="500"></textarea></label>
                        <label class="full is-hidden" id="ccRwReasonWrap">Correction Reason<textarea class="form-control" id="ccRwFormReason" rows="2" maxlength="500" placeholder="Why is this reward entry being corrected?"></textarea></label>
                    </div>
                </div>
                <div class="cc-rw-modal-footer">
                    <button type="button" class="btn cc-rw-tool" data-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn cc-rw-save" id="ccRwFormSave">Save Reward</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="ccRwViewModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered cc-rw-dialog" role="document">
        <div class="modal-content cc-rw-content">
            <div class="cc-rw-modal-header">
                <div>
                    <h5 class="cc-rw-modal-title">Reward Details</h5>
                    <p class="cc-rw-modal-sub" id="ccRwViewSub">Review the recorded reward entry.</p>
                </div>
                <button type="button" class="cc-rw-modal-close" data-dismiss="modal" aria-label="Close"><i class="fas fa-times"></i></button>
            </div>
            <div class="cc-rw-modal-body" id="ccRwViewBody"><p>Loading reward details...</p></div>
        </div>
    </div>
</div>
<?php
$ccBodyHtml = ob_get_clean();

$ccExtraHead = '<link rel="stylesheet" href="plugins/sweetalert2/sweetalert2.min.css">' . <<<'CSS'
<style>
.cc-rw-page { --cc-red:#e11d2e; --cc-border:#e7ebf1; --cc-text:#0f172a; --cc-muted:#64748b; padding:.35rem 0 1.5rem; }
.cc-rw-head { display:flex; justify-content:space-between; gap:1rem; flex-wrap:wrap; margin-bottom:1rem; }
.cc-rw-head-left { display:flex; gap:.75rem; }
.cc-rw-back { width:36px; height:36px; border-radius:8px; border:1px solid #e2e8f0; background:#fff; color:#475569; display:inline-flex; align-items:center; justify-content:center; text-decoration:none; }
.cc-rw-title { margin:0; font-size:1.45rem; font-weight:750; }
.cc-rw-crumb { margin-top:.3rem; font-size:.8rem; color:var(--cc-muted); display:flex; gap:.3rem; flex-wrap:wrap; }
.cc-rw-crumb a { color:var(--cc-muted); text-decoration:none; }
.cc-rw-head-actions, .cc-rw-filters { display:flex; gap:.45rem; flex-wrap:wrap; }
.cc-rw-tool, .cc-rw-save { height:40px; border-radius:10px; font-size:.84rem; font-weight:650; padding:0 .85rem; display:inline-flex; align-items:center; gap:.4rem; }
.cc-rw-tool { border:1px solid #e2e8f0; background:#fff; color:#334155; }
.cc-rw-save { border:1px solid #e11d2e; background:#e11d2e; color:#fff; }
.cc-rw-kpis { display:grid; grid-template-columns:repeat(5,minmax(0,1fr)); gap:.7rem; margin-bottom:.9rem; }
.cc-rw-kpi { background:#fff; border:1px solid var(--cc-border); border-radius:14px; padding:.85rem .9rem; display:flex; gap:.75rem; align-items:center; }
.cc-rw-kpi-icon { width:42px; height:42px; border-radius:12px; display:inline-flex; align-items:center; justify-content:center; }
.cc-rw-kpi-icon.tone-red { background:#fee2e2; color:#dc2626; }
.cc-rw-kpi-icon.tone-green { background:#dcfce7; color:#16a34a; }
.cc-rw-kpi-icon.tone-blue { background:#dbeafe; color:#2563eb; }
.cc-rw-kpi-icon.tone-orange { background:#ffedd5; color:#ea580c; }
.cc-rw-kpi-icon.tone-teal { background:#ccfbf1; color:#0f766e; }
.cc-rw-kpi .k { font-size:.72rem; font-weight:650; color:var(--cc-muted); text-transform:uppercase; }
.cc-rw-kpi .v { font-size:1.05rem; font-weight:750; }
.cc-rw-toolbar { display:flex; flex-direction:column; gap:.7rem; margin-bottom:.85rem; }
.cc-rw-search { position:relative; max-width:460px; }
.cc-rw-search i { position:absolute; left:.85rem; top:50%; transform:translateY(-50%); color:#94a3b8; }
.cc-rw-search input, .cc-rw-date, .cc-rw-select select { height:40px; border:1px solid #e2e8f0; border-radius:10px; background:#fff; }
.cc-rw-search input { width:100%; padding:0 1rem 0 2.35rem; }
.cc-rw-select select, .cc-rw-date { padding:0 .8rem; min-width:140px; }
.cc-rw-panel { background:#fff; border:1px solid var(--cc-border); border-radius:14px; overflow:hidden; }
.cc-rw-table-wrap { overflow:auto; }
.cc-rw-table-wrap.is-hidden, .cc-rw-empty.is-hidden, .cc-rw-form-grid .is-hidden { display:none !important; }
.cc-rw-table { width:100%; border-collapse:collapse; min-width:1480px; }
.cc-rw-table th { background:#fff1f2; font-size:.74rem; text-transform:uppercase; padding:.8rem; text-align:left; white-space:nowrap; }
.cc-rw-table td { padding:.8rem; border-bottom:1px solid #f1f5f9; font-size:.86rem; vertical-align:middle; }
.cc-rw-card-cell, .cc-rw-bank-cell { display:flex; align-items:center; gap:.55rem; }
.cc-rw-mini-card { width:36px; height:24px; border-radius:6px; position:relative; background:linear-gradient(135deg,#e11d2e,#9f1239); }
.cc-rw-mini-card .chip { position:absolute; left:5px; top:6px; width:9px; height:6px; border-radius:2px; background:rgba(255,255,255,.45); }
.cc-rw-mini-card.tone-regalia { background:linear-gradient(135deg,#1f2937,#111827); }
.cc-rw-mini-card.tone-sbi { background:linear-gradient(135deg,#2563eb,#1d4ed8); }
.cc-rw-mini-card.tone-amazon { background:linear-gradient(135deg,#f97316,#ea580c); }
.cc-rw-mini-card.tone-axis { background:linear-gradient(135deg,#7c3aed,#5b21b6); }
.cc-rw-bank-logo { width:24px; height:24px; border-radius:8px; display:inline-flex; align-items:center; justify-content:center; font-size:.55rem; font-weight:800; color:#fff; background:#be123c; }
.cc-rw-bank-logo.tone-hdfc { background:#1d4ed8; }
.cc-rw-bank-logo.tone-sbi { background:#2563eb; }
.cc-rw-pts { font-weight:750; }
.cc-rw-amt { font-weight:750; color:#16a34a; white-space:nowrap; }
.cc-rw-status { display:inline-flex; padding:.25rem .55rem; border-radius:999px; font-size:.72rem; font-weight:750; }
.cc-rw-status.is-opening { background:#e0e7ff; color:#3730a3; }
.cc-rw-status.is-earned { background:#dcfce7; color:#15803d; }
.cc-rw-status.is-redeemed { background:#ffedd5; color:#c2410c; }
.cc-rw-status.is-expired { background:#fee2e2; color:#b91c1c; }
.cc-rw-status.is-adjustment { background:#dbeafe; color:#1d4ed8; }
.cc-rw-status.is-cashback { background:#ccfbf1; color:#0f766e; }
.cc-rw-actions { display:inline-flex; gap:.3rem; }
.cc-rw-act { width:30px; height:30px; border-radius:8px; border:1px solid #e2e8f0; background:#fff; display:inline-flex; align-items:center; justify-content:center; color:#2563eb; text-decoration:none; }
.cc-rw-empty { padding:2.4rem 1.25rem; text-align:center; }
.cc-rw-empty-icon { width:52px; height:52px; margin:0 auto .85rem; border-radius:14px; display:flex; align-items:center; justify-content:center; background:#fff1f2; color:#e11d2e; }
.cc-rw-foot { display:flex; justify-content:space-between; padding:.85rem 1rem; border-top:1px solid #f1f5f9; color:var(--cc-muted); font-size:.82rem; }
.cc-rw-pager { display:inline-flex; gap:.3rem; }
.cc-page-btn { min-width:32px; height:32px; border-radius:8px; border:1px solid #e2e8f0; background:#fff; }
.cc-page-btn.is-active { background:#e11d2e; border-color:#e11d2e; color:#fff; }
.cc-rw-dialog { max-width:760px; }
.cc-rw-content { border:0; border-radius:18px; overflow:hidden; }
.cc-rw-modal-header { display:flex; justify-content:space-between; padding:1.1rem 1.2rem; background:linear-gradient(135deg,#e11d2e,#9f1239); color:#fff; }
.cc-rw-modal-title { margin:0; font-size:1.15rem; font-weight:750; }
.cc-rw-modal-sub { margin:.25rem 0 0; color:rgba(255,255,255,.88); font-size:.82rem; }
.cc-rw-modal-close { width:32px; height:32px; border:0; border-radius:50%; background:rgba(255,255,255,.18); color:#fff; }
.cc-rw-modal-body { padding:1.1rem 1.2rem; }
.cc-rw-modal-footer { display:flex; justify-content:flex-end; gap:.55rem; padding:0 1.2rem 1.15rem; }
.cc-rw-detail-row { display:flex; justify-content:space-between; gap:.75rem; margin-bottom:.35rem; font-size:.86rem; }
.cc-rw-detail-row span { color:#64748b; }
.cc-rw-form-grid { display:grid; grid-template-columns:1fr 1fr; gap:.75rem; }
.cc-rw-form-grid label { display:flex; flex-direction:column; gap:.3rem; font-size:.8rem; font-weight:650; color:#334155; }
.cc-rw-form-grid .full { grid-column:1 / -1; }
.cc-rw-audit { margin-top:1rem; }
.cc-rw-audit h6 { color:#e11d2e; font-weight:750; }
@media (max-width:1199.98px) { .cc-rw-kpis { grid-template-columns:repeat(3,minmax(0,1fr)); } }
@media (max-width:991.98px) { .cc-rw-kpis { grid-template-columns:1fr 1fr; } }
@media (max-width:767.98px) { .cc-rw-kpis, .cc-rw-form-grid { grid-template-columns:1fr; } }
</style>
CSS;

$ccExtraFooter = '<script src="plugins/sweetalert2/sweetalert2.min.js"></script>' . "\n"
    . '<script>window.CC_RW_BOOT = ' . json_encode([
        'csrf' => $ccCsrf,
        'rewards' => $rewards,
        'summary' => $summary,
        'can_manage' => $canManage,
        'card_id' => $preselectCardId,
        'date_from' => $preselectFromLabel,
        'date_to' => $preselectToLabel,
        'endpoint' => 'credit_cards/ajax/rewards.php',
        'page_size' => 10,
    ], JSON_UNESCAPED_UNICODE) . ';</script>' . "\n" . <<<'JS'
<script>
(function ($) {
  var boot = window.CC_RW_BOOT || {};
  var rewards = Array.isArray(boot.rewards) ? boot.rewards.slice() : [];
  var csrf = String(boot.csrf || '');
  var endpoint = String(boot.endpoint || 'credit_cards/ajax/rewards.php');
  var canManage = !!boot.can_manage;
  var pageSize = parseInt(boot.page_size, 10) || 10;
  var currentPage = 1;
  var saving = false;
  var formMode = 'add';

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
      q: $('#ccRwSearch').val() || '',
      card_id: $('#ccRwCard').val() || '',
      date_from: $('#ccRwDateFrom').val() || '',
      date_to: $('#ccRwDateTo').val() || ''
    };
  }
  function filteredRewards() {
    var filters = currentFilters();
    var q = String(filters.q).trim().toLowerCase();
    var from = dmyToIso(filters.date_from);
    var to = dmyToIso(filters.date_to);
    return rewards.filter(function (row) {
      var hay = String((row.card_name || '') + ' ' + (row.last4 || '') + ' ' + (row.bank_name || '') + ' ' + (row.entry_type_label || '') + ' ' + (row.reference_no || '') + ' ' + (row.notes || '') + ' ' + (row.bill_month_label || '') + ' ' + (row.source_label || '')).toLowerCase();
      return (!q || hay.indexOf(q) !== -1)
        && (!filters.card_id || String(row.card_id) === String(filters.card_id))
        && (!from || row.entry_date >= from)
        && (!to || row.entry_date <= to);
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
    var earned = 0, redeemed = 0, opening = 0, expired = 0, adjustments = 0, cashback = 0, expiring = 0;
    var today = new Date();
    var horizon = new Date(today.getTime() + (30 * 86400000));
    var todayIso = today.toISOString().slice(0, 10);
    var horizonIso = horizon.toISOString().slice(0, 10);
    rows.forEach(function (row) {
      var type = String(row.entry_type || '');
      var points = Number(row.points || 0);
      cashback += Number(row.cashback_amount || 0);
      if (type === 'earned') earned += Math.abs(points);
      else if (type === 'redeemed') redeemed += Math.abs(points);
      else if (type === 'opening') opening += Math.abs(points);
      else if (type === 'expired') expired += Math.abs(points);
      else if (type === 'adjustment') adjustments += points;
      if (row.expiry_date && row.expiry_date >= todayIso && row.expiry_date <= horizonIso && (type === 'opening' || type === 'earned')) {
        expiring += Math.abs(points);
      }
    });
    var available = opening + earned - redeemed - expired + adjustments;
    if (expiring > Math.max(0, available)) expiring = Math.max(0, available);
    return {
      total_earned_label: earned.toLocaleString('en-IN'),
      total_redeemed_label: redeemed.toLocaleString('en-IN'),
      available_points_label: available.toLocaleString('en-IN'),
      expiring_points_label: expiring.toLocaleString('en-IN'),
      total_cashback_label: moneyLabel(cashback)
    };
  }
  function renderPager(total) {
    var pages = Math.max(1, Math.ceil((total || 1) / pageSize));
    if (currentPage > pages) currentPage = pages;
    var html = '<button type="button" class="cc-page-btn" data-page="prev"' + (currentPage <= 1 ? ' disabled' : '') + '>&lsaquo;</button>';
    for (var i = 1; i <= pages; i++) html += '<button type="button" class="cc-page-btn' + (i === currentPage ? ' is-active' : '') + '" data-page="' + i + '">' + i + '</button>';
    html += '<button type="button" class="cc-page-btn" data-page="next"' + (currentPage >= pages ? ' disabled' : '') + '>&rsaquo;</button>';
    $('#ccRwPager').html(total ? html : '');
  }
  function renderRow(row, index) {
    var manage = canManage && row.can_correct
      ? '<button type="button" class="cc-rw-act is-edit" title="Correct Reward Entry" data-rw-action="correct" data-id="' + row.id + '"><i class="fas fa-pen"></i></button>'
      : '';
    return '<tr data-id="' + row.id + '">' +
      '<td>' + index + '</td>' +
      '<td>' + escapeHtml(row.entry_date_label) + '</td>' +
      '<td><div class="cc-rw-card-cell"><span class="cc-rw-mini-card tone-' + escapeHtml(row.card_tone) + '"><span class="chip"></span></span><strong>' + escapeHtml(row.card_name) + '</strong></div></td>' +
      '<td><div class="cc-rw-bank-cell"><span class="cc-rw-bank-logo tone-' + escapeHtml(row.bank_tone) + '">' + escapeHtml(row.bank_mark) + '</span><span>' + escapeHtml(row.bank_name) + '</span></div></td>' +
      '<td>' + escapeHtml(row.last4) + '</td>' +
      '<td><span class="cc-rw-status ' + escapeHtml(row.entry_type_cls) + '">' + escapeHtml(row.entry_type_label) + '</span></td>' +
      '<td class="cc-rw-pts">' + escapeHtml(row.points_label) + '</td>' +
      '<td class="cc-rw-amt">' + escapeHtml(row.cashback_amount_label) + '</td>' +
      '<td>' + escapeHtml(row.expiry_date_label || '—') + '</td>' +
      '<td>' + escapeHtml(row.reference_no || '—') + '</td>' +
      '<td>' + escapeHtml(row.source_label) + '</td>' +
      '<td>' + escapeHtml(row.bill_month_label || '—') + '</td>' +
      '<td><div class="cc-rw-actions"><button type="button" class="cc-rw-act is-view" title="View Details" data-rw-action="view" data-id="' + row.id + '"><i class="far fa-eye"></i></button>' + manage + '</div></td>' +
    '</tr>';
  }
  function applyFilters() {
    var matched = filteredRewards();
    var summary = summaryOf(matched);
    var total = matched.length;
    var start = total ? ((currentPage - 1) * pageSize) : 0;
    var pageRows = matched.slice(start, start + pageSize);
    var html = '';
    pageRows.forEach(function (row, idx) { html += renderRow(row, start + idx + 1); });
    $('#ccRwTableBody').html(html);
    $('#ccRwKpiEarned').text(summary.total_earned_label);
    $('#ccRwKpiRedeemed').text(summary.total_redeemed_label);
    $('#ccRwKpiAvailable').text(summary.available_points_label);
    $('#ccRwKpiExpiring').text(summary.expiring_points_label);
    $('#ccRwKpiCashback').text(summary.total_cashback_label);
    if (!rewards.length) $('#ccRwShowing').text('Showing 0 of 0 entries');
    else if (!total) $('#ccRwShowing').text('Showing 0 of ' + rewards.length + ' entries');
    else $('#ccRwShowing').text('Showing ' + (start + 1) + ' to ' + (start + pageRows.length) + ' of ' + total + ' entries');
    $('#ccRwEmpty').toggleClass('is-hidden', total > 0);
    $('.cc-rw-table-wrap').toggleClass('is-hidden', total === 0);
    renderPager(total);
  }
  function refreshRewards(next) {
    if (Array.isArray(next)) rewards = next.slice();
    currentPage = 1;
    applyFilters();
  }
  function exportUrl(action) {
    return endpoint + '?' + $.param($.extend({ action: action }, currentFilters()));
  }
  function detailRow(label, value) {
    return '<div class="cc-rw-detail-row"><span>' + escapeHtml(label) + '</span><strong>' + escapeHtml(value || '—') + '</strong></div>';
  }
  function syncTypeFields() {
    var type = String($('#ccRwFormType').val() || '');
    $('#ccRwFormPoints').prop('disabled', type === 'cashback');
    if (type === 'cashback') $('#ccRwFormPoints').val('0');
  }
  function openAdd() {
    formMode = 'add';
    $('#ccRwFormId').val('');
    $('#ccRwFormTitle').text('Add Reward');
    $('#ccRwFormSub').text('Record reward points or cashback for a credit card.');
    $('#ccRwFormSave').text('Save Reward');
    $('#ccRwFormCard').prop('disabled', false).val('');
    $('#ccRwFormType').prop('disabled', false).val('earned');
    $('#ccRwFormDate, #ccRwFormPoints, #ccRwFormCashback, #ccRwFormExpiry, #ccRwFormReference, #ccRwFormRemarks, #ccRwFormReason').val('');
    $('#ccRwReasonWrap').addClass('is-hidden');
    syncTypeFields();
    $('#ccRwFormModal').modal('show');
  }
  function openView(id) {
    $('#ccRwViewBody').html('<p>Loading reward details...</p>');
    $('#ccRwViewModal').modal('show');
    $.ajax({ url: endpoint, method: 'POST', dataType: 'json', data: { action: 'get', id: id } }).done(function (res) {
      if (!res || !res.success || !res.reward) {
        notify('error', 'Unable to load reward', (res && res.message) || 'Reward entry not found.');
        return;
      }
      var row = res.reward;
      var audit = Array.isArray(res.audit) ? res.audit : [];
      var auditHtml = audit.length ? audit.map(function (item) {
        return '<div class="cc-rw-detail-row"><span>' + escapeHtml(item.created_at_label) + ' · ' + escapeHtml(item.created_by) + '</span><strong>' + escapeHtml(item.action) + '</strong></div>';
      }).join('') : '<p>No audit entries yet.</p>';
      $('#ccRwViewSub').text((row.card_name || '') + ' · ' + (row.entry_type_label || ''));
      $('#ccRwViewBody').html(
        detailRow('Transaction Date', row.entry_date_label) +
        detailRow('Card', row.card_name + ' · ' + row.bank_name + ' · ' + row.last4) +
        detailRow('Transaction Type', row.entry_type_label) +
        detailRow('Reward Points', row.points_label) +
        detailRow('Cashback Amount', row.cashback_amount_label) +
        detailRow('Expiry Date', row.expiry_date_label) +
        detailRow('Reference Number', row.reference_no) +
        detailRow('Source', row.source_label) +
        detailRow('Billing Month', row.bill_month_label) +
        detailRow('Remarks', row.notes) +
        detailRow('Recorded By', row.recorded_by) +
        (row.correction_reason ? detailRow('Last Correction', row.correction_reason) : '') +
        '<div class="cc-rw-audit"><h6>Audit History</h6>' + auditHtml + '</div>'
      );
    });
  }
  function openCorrect(id) {
    $.ajax({ url: endpoint, method: 'POST', dataType: 'json', data: { action: 'get', id: id } }).done(function (res) {
      if (!res || !res.success || !res.reward) {
        notify('error', 'Unable to load reward', (res && res.message) || 'Reward entry not found.');
        return;
      }
      var row = res.reward;
      formMode = 'correct';
      $('#ccRwFormId').val(row.id);
      $('#ccRwFormTitle').text('Correct Reward Entry');
      $('#ccRwFormSub').text(row.is_bill_linked ? 'This reward is linked to a monthly bill. Points stay in sync with that bill.' : 'Update the reward entry. The original values stay in the audit history.');
      $('#ccRwFormSave').text('Save Correction');
      $('#ccRwFormCard').val(String(row.card_id)).prop('disabled', !!row.is_bill_linked);
      $('#ccRwFormType').val(row.entry_type).prop('disabled', !!row.is_bill_linked);
      $('#ccRwFormDate').val(row.entry_date_label);
      $('#ccRwFormPoints').val(row.points);
      $('#ccRwFormCashback').val(row.cashback_amount);
      $('#ccRwFormExpiry').val(row.expiry_date_label || '');
      $('#ccRwFormReference').val(row.reference_no || '');
      $('#ccRwFormRemarks').val(row.notes || '');
      $('#ccRwFormReason').val('');
      $('#ccRwReasonWrap').removeClass('is-hidden');
      syncTypeFields();
      $('#ccRwFormModal').modal('show');
    });
  }

  $('#ccRwAddBtn').on('click', openAdd);
  $('#ccRwFormType').on('change', syncTypeFields);
  $('#ccRwSearch').on('input', function () { currentPage = 1; applyFilters(); });
  $('#ccRwCard').on('change', function () { currentPage = 1; applyFilters(); });
  $('#ccRwDateFrom, #ccRwDateTo, #ccRwFormDate, #ccRwFormExpiry').on('input', function () {
    this.value = maskDmy(this.value);
    if (this.id === 'ccRwDateFrom' || this.id === 'ccRwDateTo') { currentPage = 1; applyFilters(); }
  });
  $('#ccRwResetBtn').on('click', function () {
    $('#ccRwSearch, #ccRwDateFrom, #ccRwDateTo').val('');
    $('#ccRwCard').val('');
    currentPage = 1;
    applyFilters();
  });
  $('#ccRwPager').on('click', '[data-page]', function () {
    var page = String($(this).attr('data-page') || '');
    var pages = Math.max(1, Math.ceil((filteredRewards().length || 1) / pageSize));
    if (page === 'prev') currentPage = Math.max(1, currentPage - 1);
    else if (page === 'next') currentPage = Math.min(pages, currentPage + 1);
    else currentPage = parseInt(page, 10) || 1;
    applyFilters();
  });
  $('#ccRwExcelBtn').on('click', function () { window.location.href = exportUrl('export_excel'); });
  $('#ccRwPdfBtn').on('click', function () { window.location.href = exportUrl('export_pdf'); });
  $('#ccRwPrintBtn').on('click', function () { window.open(exportUrl('print'), '_blank'); });
  $(document).on('click', '[data-rw-action]', function () {
    var action = String($(this).attr('data-rw-action') || '');
    var id = parseInt($(this).attr('data-id'), 10) || 0;
    if (!id) return;
    if (action === 'view') openView(id);
    if (action === 'correct') openCorrect(id);
  });
  $('#ccRwForm').on('submit', function () {
    if (saving) return;
    var entryDate = dmyToIso($('#ccRwFormDate').val());
    var expiryDate = $('#ccRwFormExpiry').val() ? dmyToIso($('#ccRwFormExpiry').val()) : '';
    if (!entryDate) { notify('warning', 'Check reward details', 'Enter the transaction date as DD/MM/YYYY.'); return; }
    if ($('#ccRwFormExpiry').val() && !expiryDate) { notify('warning', 'Check reward details', 'Enter the expiry date as DD/MM/YYYY.'); return; }
    saving = true;
    $('#ccRwFormSave').prop('disabled', true);
    $.ajax({
      url: endpoint, method: 'POST', dataType: 'json',
      data: {
        action: formMode === 'correct' ? 'correct' : 'save',
        csrf_token: csrf,
        id: $('#ccRwFormId').val(),
        card_id: $('#ccRwFormCard').val(),
        entry_date: entryDate,
        entry_type: $('#ccRwFormType').val(),
        reward_points: $('#ccRwFormPoints').val(),
        cashback_amount: $('#ccRwFormCashback').val(),
        expiry_date: expiryDate,
        reference_no: $('#ccRwFormReference').val(),
        remarks: $('#ccRwFormRemarks').val(),
        correction_reason: $('#ccRwFormReason').val()
      }
    }).done(function (res) {
      if (!res || !res.success) { notify('error', 'Could not save reward', (res && res.message) || 'Could not save the reward entry.'); return; }
      $('#ccRwFormModal').modal('hide');
      refreshRewards(res.rewards || []);
      notify('success', formMode === 'correct' ? 'Reward corrected' : 'Reward saved', res.message || 'Reward entry saved.');
    }).fail(function (xhr) {
      notify('error', 'Could not save reward', (xhr.responseJSON && xhr.responseJSON.message) || 'Could not save the reward entry.');
    }).always(function () {
      saving = false;
      $('#ccRwFormSave').prop('disabled', false);
    });
  });

  if (window.MZ_EMBED && window.parent && window.parent !== window) {
    document.addEventListener('click', function (event) {
      var link = event.target && event.target.closest ? event.target.closest('a[href]') : null;
      if (!link || link.getAttribute('target') === '_blank') return;
      var href = String(link.getAttribute('href') || '');
      if (href.indexOf('credit_cards/') !== 0 || href.indexOf('credit_cards/rewards.php') === 0) return;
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

  if (boot.card_id) $('#ccRwCard').val(String(boot.card_id));
  if (boot.date_from) $('#ccRwDateFrom').val(boot.date_from);
  if (boot.date_to) $('#ccRwDateTo').val(boot.date_to);
  applyFilters();
})(jQuery);
</script>
JS;

$ccPageTitle = 'Rewards';
$ccPageSubtitle = 'Credit Card Management';
$ccBodyClass = 'cc-rewards-page';
include __DIR__ . '/_layout.php';
