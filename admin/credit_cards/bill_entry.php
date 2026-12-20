<?php
/**
 * Monthly Bill Entry.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['role']) || (string) $_SESSION['role'] !== '1') {
    header('Location: ../index.php');
    exit;
}
require_once __DIR__ . '/../connection.php';
require_once __DIR__ . '/includes/credit_card_bills_db.php';

ccEnsureCreditCardTables($conn);
$ccCsrf = ccCsrfToken();
$bills = ccFetchBills($conn);
$summary = ccBillSummary($conn);
$cardOptions = ccBillCardOptions($conn);
$banks = ccFetchBanks($conn);
$monthOptions = ccBillMonthOptions();
$currentMonth = date('Y-m');

function ccRenderBillRow(array $bill, $index): string
{
    ob_start();
    ?>
    <tr data-id="<?= (int) $bill['id'] ?>">
        <td><?= (int) $index ?></td>
        <td>
            <div class="cc-bill-card-cell">
                <span class="cc-bill-mini-card tone-<?= htmlspecialchars($bill['card_tone'], ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true">
                    <span class="chip"></span>
                </span>
                <strong><?= htmlspecialchars($bill['card_label'], ENT_QUOTES, 'UTF-8') ?></strong>
            </div>
        </td>
        <td>
            <div class="cc-bill-bank-cell">
                <span class="cc-bill-bank-logo tone-<?= htmlspecialchars($bill['bank_tone'], ENT_QUOTES, 'UTF-8') ?>">
                    <?= htmlspecialchars($bill['bank_mark'], ENT_QUOTES, 'UTF-8') ?>
                </span>
                <span><?= htmlspecialchars($bill['bank_name'], ENT_QUOTES, 'UTF-8') ?></span>
            </div>
        </td>
        <td>
            <span class="cc-bill-month"><i class="far fa-calendar-alt"></i><?= htmlspecialchars($bill['bill_month_label'], ENT_QUOTES, 'UTF-8') ?></span>
        </td>
        <td><?= htmlspecialchars($bill['bill_date_label'], ENT_QUOTES, 'UTF-8') ?></td>
        <td>
            <span class="cc-bill-due"><i class="far fa-calendar-times"></i><?= htmlspecialchars($bill['due_date_label'], ENT_QUOTES, 'UTF-8') ?></span>
        </td>
        <td class="cc-bill-amt"><?= htmlspecialchars($bill['statement_amount_label'], ENT_QUOTES, 'UTF-8') ?></td>
        <td class="cc-bill-amt"><?= htmlspecialchars($bill['minimum_due_label'], ENT_QUOTES, 'UTF-8') ?></td>
        <td class="cc-bill-paid"><?= htmlspecialchars($bill['paid_amount_label'], ENT_QUOTES, 'UTF-8') ?></td>
        <td class="cc-bill-pending"><?= htmlspecialchars($bill['pending_amount_label'], ENT_QUOTES, 'UTF-8') ?></td>
        <td>
            <div class="cc-bill-status-stack">
                <span class="cc-bill-status <?= htmlspecialchars($bill['status_cls'], ENT_QUOTES, 'UTF-8') ?>">
                    <i class="fas <?= htmlspecialchars($bill['status_icon'], ENT_QUOTES, 'UTF-8') ?>"></i>
                    <?= htmlspecialchars($bill['status_label'], ENT_QUOTES, 'UTF-8') ?>
                </span>
                <?php if (!empty($bill['is_overdue'])): ?>
                    <span class="cc-bill-status is-overdue">
                        <i class="fas fa-exclamation-triangle"></i>
                        Overdue
                    </span>
                <?php endif; ?>
            </div>
        </td>
        <td class="cc-bill-actions-col">
            <div class="cc-bill-actions">
                <button type="button" class="cc-bill-act is-view" title="View Bill" aria-label="View Bill" data-bill-action="view" data-id="<?= (int) $bill['id'] ?>"><i class="far fa-eye"></i></button>
                <button type="button" class="cc-bill-act is-edit" title="Edit Bill" aria-label="Edit Bill" data-bill-action="edit" data-id="<?= (int) $bill['id'] ?>"><i class="fas fa-pen"></i></button>
                <a class="cc-bill-act is-pay" title="Record Payment" aria-label="Record Payment" href="credit_cards/payment_entry.php?bill_id=<?= (int) $bill['id'] ?>&amp;card_id=<?= (int) $bill['card_id'] ?>"><i class="fas fa-rupee-sign"></i></a>
                <a class="cc-bill-act is-history" title="Payment History" aria-label="Payment History" href="credit_cards/payment_history.php?bill_id=<?= (int) $bill['id'] ?>&amp;card_id=<?= (int) $bill['card_id'] ?>"><i class="fas fa-history"></i></a>
                <?php if (!empty($bill['has_statement'])): ?>
                    <a class="cc-bill-act is-download" title="Download Statement" aria-label="Download Statement" href="credit_cards/ajax/bills.php?action=download&amp;id=<?= (int) $bill['id'] ?>"><i class="fas fa-file-pdf"></i></a>
                <?php else: ?>
                    <button type="button" class="cc-bill-act is-download" title="No statement uploaded" aria-label="Download Statement" disabled><i class="fas fa-file-pdf"></i></button>
                <?php endif; ?>
                <button type="button" class="cc-bill-act is-del" title="Delete Bill" aria-label="Delete Bill" data-bill-action="delete" data-id="<?= (int) $bill['id'] ?>"><i class="fas fa-trash-alt"></i></button>
            </div>
        </td>
    </tr>
    <?php
    return (string) ob_get_clean();
}

ob_start();
?>
<div class="cc-bill-page">
    <div class="cc-bill-head">
        <div class="cc-bill-head-left">
            <a href="credit_cards/dashboard.php" class="cc-bill-back" title="Back" aria-label="Back">
                <i class="fas fa-arrow-left"></i>
            </a>
            <div>
                <h1 class="cc-bill-title">Monthly Bill Entry</h1>
                <nav class="cc-bill-crumb" aria-label="Breadcrumb">
                    <a href="credit_cards/dashboard.php">Dashboard</a>
                    <span class="sep">›</span>
                    <a href="credit_cards/cards.php">Credit Cards</a>
                    <span class="sep">›</span>
                    <a href="credit_cards/bills.php">Bills</a>
                    <span class="sep">›</span>
                    <span class="current">Monthly Bill Entry</span>
                </nav>
            </div>
        </div>
        <button type="button" class="btn cc-bill-add" id="ccAddBillBtn" data-toggle="modal" data-target="#ccAddBillModal">
            <i class="fas fa-plus mr-1"></i>Add Monthly Bill
        </button>
    </div>

    <div class="cc-bill-kpis">
        <div class="cc-bill-kpi">
            <span class="cc-bill-kpi-icon tone-red"><i class="fas fa-credit-card"></i></span>
            <div>
                <div class="k">Total Bills</div>
                <div class="v" id="ccKpiTotalBills"><?= (int) $summary['total_bills'] ?></div>
            </div>
        </div>
        <div class="cc-bill-kpi">
            <span class="cc-bill-kpi-icon tone-blue"><i class="fas fa-file-invoice"></i></span>
            <div>
                <div class="k">Total Bill Amount</div>
                <div class="v" id="ccKpiTotalAmount"><?= htmlspecialchars($summary['total_amount_label'], ENT_QUOTES, 'UTF-8') ?></div>
            </div>
        </div>
        <div class="cc-bill-kpi">
            <span class="cc-bill-kpi-icon tone-green"><i class="fas fa-check-circle"></i></span>
            <div>
                <div class="k">Paid Amount</div>
                <div class="v" id="ccKpiPaidAmount"><?= htmlspecialchars($summary['paid_amount_label'], ENT_QUOTES, 'UTF-8') ?></div>
            </div>
        </div>
        <div class="cc-bill-kpi">
            <span class="cc-bill-kpi-icon tone-orange"><i class="fas fa-clock"></i></span>
            <div>
                <div class="k">Pending Amount</div>
                <div class="v" id="ccKpiPendingAmount"><?= htmlspecialchars($summary['pending_amount_label'], ENT_QUOTES, 'UTF-8') ?></div>
            </div>
        </div>
        <div class="cc-bill-kpi">
            <span class="cc-bill-kpi-icon tone-purple"><i class="fas fa-calendar-alt"></i></span>
            <div>
                <div class="k">Due This Month</div>
                <div class="v" id="ccKpiDueMonth"><?= htmlspecialchars($summary['due_this_month_label'], ENT_QUOTES, 'UTF-8') ?> <span class="sub" id="ccKpiDueMonthCount">(<?= (int) $summary['due_this_month_count'] ?> Bills)</span></div>
            </div>
        </div>
    </div>

    <div class="cc-bill-toolbar">
        <div class="cc-bill-search">
            <i class="fas fa-search"></i>
            <input type="search" id="ccBillSearch" placeholder="Search by card name, bank or month..." autocomplete="off" aria-label="Search bills">
        </div>
        <div class="cc-bill-filters">
            <div class="cc-bill-select">
                <i class="far fa-calendar-alt"></i>
                <select id="ccBillMonth" aria-label="Select Month">
                    <option value="">Select Month</option>
                    <?php foreach ($monthOptions as $option): ?>
                        <option value="<?= htmlspecialchars($option['value'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($option['label'], ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="cc-bill-select">
                <i class="fas fa-university"></i>
                <select id="ccBillBank" aria-label="Select Bank">
                    <option value="">Select Bank</option>
                    <?php foreach ($banks as $bank): ?>
                        <option value="<?= htmlspecialchars($bank['name'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($bank['name'], ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="cc-bill-select">
                <i class="fas fa-tag"></i>
                <select id="ccBillStatus" aria-label="Select Status">
                    <option value="">Select Status</option>
                    <option value="paid">Paid</option>
                    <option value="partial">Partially Paid</option>
                    <option value="unpaid">Unpaid</option>
                    <option value="overdue">Overdue</option>
                </select>
            </div>
            <button type="button" class="btn cc-bill-export" id="ccExportBillsBtn" title="Export bills">
                <i class="fas fa-download"></i> Export
            </button>
        </div>
    </div>

    <div class="cc-bill-panel">
        <div class="cc-bill-table-wrap<?= $bills ? '' : ' is-hidden' ?>">
            <table class="cc-bill-table" id="ccBillTable">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Card Name</th>
                        <th>Bank</th>
                        <th>Bill Month</th>
                        <th>Bill Date</th>
                        <th>Due Date</th>
                        <th>Total Bill Amount</th>
                        <th>Minimum Amount Due</th>
                        <th>Paid Amount</th>
                        <th>Pending Amount</th>
                        <th>Status</th>
                        <th class="cc-bill-actions-col">Actions</th>
                    </tr>
                </thead>
                <tbody id="ccBillTableBody">
                    <?php foreach ($bills as $i => $bill) { echo ccRenderBillRow($bill, $i + 1); } ?>
                </tbody>
            </table>
        </div>
        <div class="cc-bill-empty<?= $bills ? ' is-hidden' : '' ?>" id="ccBillEmpty">
            <div class="cc-bill-empty-icon"><i class="far fa-calendar-alt"></i></div>
            <h3>No monthly bills yet</h3>
            <p>Add a monthly bill to start tracking due dates, payments and statements.</p>
        </div>
        <div class="cc-bill-foot">
            <span id="ccBillShowing"><?= $bills ? ('Showing 1 to ' . count($bills) . ' of ' . count($bills) . ' entries') : 'Showing 0 of 0 entries' ?></span>
            <div class="cc-bill-pager" id="ccBillPager" aria-label="Pagination"></div>
        </div>
    </div>
</div>

<div class="modal fade" id="ccAddBillModal" tabindex="-1" role="dialog" aria-labelledby="ccAddBillModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered cc-add-bill-dialog" role="document">
        <div class="modal-content cc-add-bill-content">
            <div class="cc-add-bill-header">
                <div class="cc-add-bill-header-main">
                    <span class="cc-add-bill-header-icon"><i class="far fa-calendar-alt"></i></span>
                    <div>
                        <h5 class="cc-add-bill-title" id="ccAddBillModalTitle">Add Monthly Bill</h5>
                        <p class="cc-add-bill-sub">Create a new monthly bill for a credit card.</p>
                    </div>
                </div>
                <div class="cc-add-bill-deco" aria-hidden="true">
                    <span class="cc-add-bill-deco-card is-dark"></span>
                    <span class="cc-add-bill-deco-card is-red"></span>
                    <span class="cc-add-bill-deco-cal"><i class="fas fa-check"></i></span>
                </div>
                <button type="button" class="cc-add-bill-close" data-dismiss="modal" aria-label="Close">
                    <i class="fas fa-times"></i>
                </button>
            </div>

            <form id="ccAddBillForm" autocomplete="off" onsubmit="return false;" enctype="multipart/form-data">
                <input type="hidden" id="ccBillId" name="id" value="">
                <input type="hidden" id="ccBillCardId" name="card_id" value="">
                <div class="cc-add-bill-body">
                    <div class="cc-add-bill-section">
                        <div class="cc-add-bill-section-head">
                            <i class="fas fa-credit-card"></i>
                            <span>Card &amp; Billing Details</span>
                        </div>
                        <div class="cc-add-bill-grid">
                            <div class="cc-add-bill-field">
                                <label for="ccBillCardSearch">Select Card <span class="req">*</span></label>
                                <div class="cc-bill-card-combo" id="ccBillCardCombo">
                                    <div class="cc-add-bill-input has-card">
                                        <span class="cc-add-bill-mini-card" id="ccBillCardTone" aria-hidden="true"></span>
                                        <input type="text" class="form-control" id="ccBillCardSearch" placeholder="Search card, bank or last 4 digits" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="ccBillCardMenu">
                                        <i class="fas fa-chevron-down caret"></i>
                                    </div>
                                    <div class="cc-bill-card-menu" id="ccBillCardMenu" hidden></div>
                                </div>
                            </div>
                            <div class="cc-add-bill-field">
                                <label for="ccBillMonthModal">Bill Month <span class="req">*</span></label>
                                <div class="cc-add-bill-input is-select">
                                    <i class="far fa-calendar-alt"></i>
                                    <select class="form-control" id="ccBillMonthModal" name="bill_month">
                                        <?php foreach ($monthOptions as $option): ?>
                                            <option value="<?= htmlspecialchars($option['value'], ENT_QUOTES, 'UTF-8') ?>"<?= $option['value'] === $currentMonth ? ' selected' : '' ?>><?= htmlspecialchars($option['label'], ENT_QUOTES, 'UTF-8') ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <i class="fas fa-chevron-down caret"></i>
                                </div>
                            </div>
                            <div class="cc-add-bill-field">
                                <label for="ccBillDate">Bill Date <span class="req">*</span></label>
                                <div class="cc-add-bill-input">
                                    <i class="far fa-calendar"></i>
                                    <input type="text" class="form-control" id="ccBillDate" name="bill_date" placeholder="DD/MM/YYYY" maxlength="10">
                                </div>
                            </div>
                            <div class="cc-add-bill-field">
                                <label for="ccDueDate">Due Date <span class="req">*</span></label>
                                <div class="cc-add-bill-input">
                                    <i class="far fa-calendar-check"></i>
                                    <input type="text" class="form-control" id="ccDueDate" name="due_date" placeholder="DD/MM/YYYY" maxlength="10">
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="cc-add-bill-section">
                        <div class="cc-add-bill-section-head">
                            <i class="fas fa-layer-group"></i>
                            <span>Amount Details</span>
                        </div>
                        <div class="cc-add-bill-grid">
                            <div class="cc-add-bill-field">
                                <label for="ccTotalBillAmt">Total Bill Amount <span class="req">*</span></label>
                                <div class="cc-add-bill-input">
                                    <span class="cc-rupee is-red">₹</span>
                                    <input type="text" class="form-control" id="ccTotalBillAmt" name="total_amount" inputmode="decimal" placeholder="e.g. 68,450">
                                </div>
                            </div>
                            <div class="cc-add-bill-field">
                                <label for="ccMinimumDue">Minimum Amount Due</label>
                                <div class="cc-add-bill-input">
                                    <span class="cc-rupee">₹</span>
                                    <input type="text" class="form-control" id="ccMinimumDue" name="minimum_due" inputmode="decimal" placeholder="e.g. 3,450">
                                </div>
                            </div>
                            <div class="cc-add-bill-field">
                                <label for="ccRewardPoints">Reward Points Earned <span class="opt">(Optional)</span></label>
                                <div class="cc-add-bill-input">
                                    <i class="fas fa-gift"></i>
                                    <input type="text" class="form-control" id="ccRewardPoints" name="reward_points" inputmode="numeric" placeholder="e.g. 250">
                                </div>
                            </div>
                            <div class="cc-add-bill-field">
                                <label for="ccBillStatement">Upload Bill Statement (PDF)</label>
                                <div class="cc-add-bill-input">
                                    <i class="fas fa-file-pdf"></i>
                                    <input type="file" class="form-control cc-bill-file" id="ccBillStatement" name="statement" accept="application/pdf,.pdf">
                                </div>
                            </div>
                            <div class="cc-add-bill-field cc-add-bill-field-full">
                                <label for="ccBillNotes">Notes <span class="opt">(Optional)</span></label>
                                <div class="cc-add-bill-input is-textarea">
                                    <i class="far fa-file-alt"></i>
                                    <textarea class="form-control" id="ccBillNotes" name="notes" rows="3" placeholder="Add note (e.g. payment reference, remark, etc.)"></textarea>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="cc-add-bill-footer">
                    <button type="button" class="btn cc-add-bill-cancel" data-dismiss="modal">
                        <i class="fas fa-times"></i> Cancel
                    </button>
                    <button type="submit" class="btn cc-add-bill-save" id="ccSaveBillBtn">
                        <i class="fas fa-save"></i> <span id="ccSaveBillLabel">Save Bill</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php
$ccBodyHtml = ob_get_clean();

$ccExtraHead = '<link rel="stylesheet" href="plugins/sweetalert2/sweetalert2.min.css">' . <<<'CSS'
<style>
.cc-bill-page {
    --cc-red: #e11d2e;
    --cc-border: #e7ebf1;
    --cc-text: #0f172a;
    --cc-muted: #64748b;
    padding: .35rem 0 1.5rem;
}
.cc-bill-head {
    display: flex; align-items: flex-start; justify-content: space-between;
    gap: 1rem; flex-wrap: wrap; margin-bottom: 1rem;
}
.cc-bill-head-left { display: flex; align-items: flex-start; gap: .75rem; min-width: 0; }
.cc-bill-back {
    width: 36px; height: 36px; border-radius: 8px; border: 1px solid #e2e8f0;
    background: #fff; color: #475569; display: inline-flex; align-items: center;
    justify-content: center; flex: 0 0 36px; margin-top: .15rem; text-decoration: none;
    box-shadow: 0 1px 2px rgba(15,23,42,.04);
}
.cc-bill-back:hover { background: #f8fafc; color: #0f172a; }
.cc-bill-title {
    margin: 0; font-size: 1.45rem; font-weight: 750; color: var(--cc-text); line-height: 1.2;
}
.cc-bill-crumb {
    margin-top: .3rem; font-size: .8rem; color: var(--cc-muted);
    display: flex; flex-wrap: wrap; align-items: center; gap: .3rem;
}
.cc-bill-crumb a { color: var(--cc-muted); text-decoration: none; }
.cc-bill-crumb a:hover { color: #2563eb; }
.cc-bill-crumb .sep { color: #94a3b8; }
.cc-bill-crumb .current { color: #334155; font-weight: 600; }
.cc-bill-add {
    background: var(--cc-red); border: 1px solid var(--cc-red); color: #fff;
    border-radius: 10px; font-weight: 650; font-size: .88rem; padding: .55rem 1.05rem;
    box-shadow: 0 6px 16px rgba(225,29,46,.22);
}
.cc-bill-add:hover { background: #c81a28; border-color: #c81a28; color: #fff; }

.cc-bill-kpis {
    display: grid; grid-template-columns: repeat(5, minmax(0, 1fr));
    gap: .7rem; margin-bottom: .9rem;
}
.cc-bill-kpi {
    background: #fff; border: 1px solid var(--cc-border); border-radius: 14px;
    padding: .85rem .9rem; display: flex; align-items: center; gap: .75rem;
    box-shadow: 0 4px 14px rgba(15,23,42,.04); min-width: 0;
}
.cc-bill-kpi-icon {
    width: 42px; height: 42px; border-radius: 12px; flex: 0 0 42px;
    display: inline-flex; align-items: center; justify-content: center; font-size: 1rem;
}
.cc-bill-kpi-icon.tone-red { background: #fee2e2; color: #dc2626; }
.cc-bill-kpi-icon.tone-blue { background: #dbeafe; color: #2563eb; }
.cc-bill-kpi-icon.tone-green { background: #dcfce7; color: #16a34a; }
.cc-bill-kpi-icon.tone-orange { background: #ffedd5; color: #ea580c; }
.cc-bill-kpi-icon.tone-purple { background: #ede9fe; color: #7c3aed; }
.cc-bill-kpi .k {
    font-size: .72rem; font-weight: 650; color: var(--cc-muted);
    text-transform: uppercase; letter-spacing: .03em; margin-bottom: .15rem;
}
.cc-bill-kpi .v {
    font-size: 1.05rem; font-weight: 750; color: var(--cc-text); line-height: 1.2;
    word-break: break-word;
}
.cc-bill-kpi .sub { font-size: .78rem; font-weight: 600; color: var(--cc-muted); }

.cc-bill-toolbar {
    display: flex; align-items: center; justify-content: space-between;
    gap: .75rem; flex-wrap: wrap; margin-bottom: .85rem;
}
.cc-bill-search {
    position: relative; flex: 1 1 280px; max-width: 420px;
}
.cc-bill-search i {
    position: absolute; left: .85rem; top: 50%; transform: translateY(-50%);
    color: #94a3b8; font-size: .85rem; pointer-events: none;
}
.cc-bill-search input {
    width: 100%; height: 40px; border: 1px solid #e2e8f0; border-radius: 10px;
    padding: 0 1rem 0 2.35rem; background: #fff; color: var(--cc-text);
    font-size: .88rem; box-shadow: 0 1px 2px rgba(15,23,42,.03);
}
.cc-bill-search input:focus {
    outline: 0; border-color: #fda4af; box-shadow: 0 0 0 3px rgba(225,29,46,.1);
}
.cc-bill-filters { display: flex; align-items: center; gap: .5rem; flex-wrap: wrap; }
.cc-bill-select {
    position: relative; min-width: 150px;
}
.cc-bill-select > i {
    position: absolute; left: .75rem; top: 50%; transform: translateY(-50%);
    color: #94a3b8; font-size: .8rem; pointer-events: none; z-index: 1;
}
.cc-bill-select select {
    width: 100%; height: 40px; border: 1px solid #e2e8f0; border-radius: 10px;
    padding: 0 1.8rem 0 2.15rem; background: #fff; color: #334155;
    font-size: .84rem; font-weight: 600; appearance: none; -webkit-appearance: none;
    box-shadow: 0 1px 2px rgba(15,23,42,.03);
}
.cc-bill-select::after {
    content: "\f078"; font-family: "Font Awesome 5 Free"; font-weight: 900;
    position: absolute; right: .75rem; top: 50%; transform: translateY(-50%);
    color: #94a3b8; font-size: .65rem; pointer-events: none;
}
.cc-bill-export {
    height: 40px; border: 1px solid #e2e8f0; background: #fff; color: #334155;
    border-radius: 10px; font-size: .84rem; font-weight: 600; padding: 0 .9rem;
    display: inline-flex; align-items: center; gap: .4rem;
}
.cc-bill-export:hover { background: #f8fafc; color: #0f172a; }

.cc-bill-panel {
    background: #fff; border: 1px solid var(--cc-border); border-radius: 14px;
    box-shadow: 0 1px 2px rgba(15,23,42,.04); overflow: hidden;
}
.cc-bill-table-wrap { overflow: auto; }
.cc-bill-table-wrap.is-hidden, .cc-bill-empty.is-hidden { display: none; }
.cc-bill-table {
    width: 100%; border-collapse: collapse; min-width: 1380px; margin: 0;
}
.cc-bill-table th {
    background: #fff1f2; color: #0f172a; font-size: .74rem; font-weight: 750;
    text-align: left; padding: .8rem .85rem; border-bottom: 1px solid #fecaca;
    white-space: nowrap; text-transform: uppercase; letter-spacing: .03em;
}
.cc-bill-table td {
    padding: .85rem .85rem; border-bottom: 1px solid #f1f5f9;
    color: #1e293b; font-size: .86rem; vertical-align: middle;
}
.cc-bill-table tbody tr:last-child td { border-bottom: 0; }
.cc-bill-table tbody tr:hover { background: #fafbfc; }

.cc-bill-card-cell, .cc-bill-bank-cell {
    display: flex; align-items: center; gap: .65rem; min-width: 0;
}
.cc-bill-mini-card {
    width: 40px; height: 26px; border-radius: 6px; flex: 0 0 40px;
    position: relative; overflow: hidden;
    box-shadow: 0 2px 6px rgba(15,23,42,.16);
}
.cc-bill-mini-card .chip {
    position: absolute; left: 5px; top: 6px; width: 10px; height: 7px;
    border-radius: 2px; background: rgba(255,255,255,.45);
}
.cc-bill-mini-card.tone-regalia, .cc-add-bill-mini-card.tone-regalia { background: linear-gradient(135deg, #1f2937, #111827); }
.cc-bill-mini-card.tone-sbi, .cc-add-bill-mini-card.tone-sbi { background: linear-gradient(135deg, #2563eb, #1d4ed8); }
.cc-bill-mini-card.tone-amazon, .cc-add-bill-mini-card.tone-amazon { background: linear-gradient(135deg, #f97316, #ea580c); }
.cc-bill-mini-card.tone-axis, .cc-add-bill-mini-card.tone-axis { background: linear-gradient(135deg, #7c3aed, #5b21b6); }
.cc-bill-mini-card.tone-indus, .cc-add-bill-mini-card.tone-indus { background: linear-gradient(135deg, #b45309, #92400e); }
.cc-bill-mini-card.tone-amex, .cc-add-bill-mini-card.tone-amex { background: linear-gradient(135deg, #0ea5e9, #0369a1); }
.cc-bill-mini-card.tone-yes, .cc-add-bill-mini-card.tone-yes { background: linear-gradient(135deg, #0d9488, #0f766e); }
.cc-bill-mini-card.tone-kotak, .cc-add-bill-mini-card.tone-kotak { background: linear-gradient(135deg, #dc2626, #991b1b); }
.cc-bill-mini-card.tone-idfc, .cc-add-bill-mini-card.tone-idfc { background: linear-gradient(135deg, #9a3412, #7c2d12); }
.cc-bill-mini-card.tone-sc, .cc-add-bill-mini-card.tone-sc { background: linear-gradient(135deg, #065f46, #064e3b); }
.cc-bill-mini-card.tone-default, .cc-add-bill-mini-card.tone-default { background: linear-gradient(135deg, #e11d2e, #9f1239); }

.cc-bill-bank-logo {
    width: 26px; height: 26px; border-radius: 8px; flex: 0 0 26px;
    display: inline-flex; align-items: center; justify-content: center;
    font-size: .58rem; font-weight: 800; color: #fff;
}
.cc-bill-bank-logo.tone-hdfc { background: #1d4ed8; }
.cc-bill-bank-logo.tone-sbi { background: #2563eb; }
.cc-bill-bank-logo.tone-icici { background: #f97316; }
.cc-bill-bank-logo.tone-axis { background: #7c3aed; }
.cc-bill-bank-logo.tone-indus { background: #b45309; }
.cc-bill-bank-logo.tone-amex { background: #0284c7; }
.cc-bill-bank-logo.tone-yes { background: #0d9488; }
.cc-bill-bank-logo.tone-kotak { background: #dc2626; }
.cc-bill-bank-logo.tone-idfc { background: #9a3412; }
.cc-bill-bank-logo.tone-sc { background: #047857; }
.cc-bill-bank-logo.tone-default { background: #be123c; }

.cc-bill-month, .cc-bill-due {
    display: inline-flex; align-items: center; gap: .35rem; white-space: nowrap;
}
.cc-bill-month i { color: #64748b; }
.cc-bill-due { color: #dc2626; font-weight: 650; }
.cc-bill-due i { color: #ef4444; }
.cc-bill-amt { font-weight: 650; white-space: nowrap; }
.cc-bill-paid { color: #16a34a; font-weight: 750; white-space: nowrap; }
.cc-bill-pending { color: #ea580c; font-weight: 750; white-space: nowrap; }

.cc-bill-status {
    display: inline-flex; align-items: center; gap: .35rem;
    padding: .28rem .6rem; border-radius: 999px;
    font-size: .72rem; font-weight: 750; white-space: nowrap;
}
.cc-bill-status.is-paid { background: #dcfce7; color: #15803d; }
.cc-bill-status.is-partial { background: #ffedd5; color: #c2410c; }
.cc-bill-status.is-unpaid { background: #fee2e2; color: #b91c1c; }
.cc-bill-status.is-overdue { background: #ffe4e6; color: #9f1239; }
.cc-bill-status-stack { display: inline-flex; flex-direction: column; align-items: flex-start; gap: .28rem; }

.cc-bill-actions-col { width: 220px; text-align: right; }
.cc-bill-actions { display: inline-flex; align-items: center; gap: .3rem; flex-wrap: wrap; justify-content: flex-end; }
.cc-bill-act {
    width: 30px; height: 30px; border-radius: 8px; border: 1px solid #e2e8f0;
    background: #fff; display: inline-flex; align-items: center; justify-content: center;
    font-size: .78rem; cursor: pointer; text-decoration: none;
}
.cc-bill-act.is-view, .cc-bill-act.is-edit, .cc-bill-act.is-pay, .cc-bill-act.is-history, .cc-bill-act.is-download { color: #2563eb; }
.cc-bill-act.is-del { color: #e11d48; border-color: #fecaca; }
.cc-bill-act:hover { background: #f8fafc; }
.cc-bill-act:disabled { opacity: .55; cursor: not-allowed; }
.cc-bill-empty { padding: 2.4rem 1.25rem 2.1rem; text-align: center; }
.cc-bill-empty-icon {
    width: 52px; height: 52px; margin: 0 auto .85rem; border-radius: 14px;
    display: flex; align-items: center; justify-content: center;
    background: #fff1f2; color: #e11d2e; font-size: 1.25rem;
}
.cc-bill-empty h3 { margin: 0 0 .35rem; font-size: 1.05rem; font-weight: 750; color: #0f172a; }
.cc-bill-empty p { margin: 0; color: #64748b; font-size: .9rem; }

.cc-bill-foot {
    display: flex; align-items: center; justify-content: space-between;
    gap: .75rem; flex-wrap: wrap; padding: .85rem 1rem;
    border-top: 1px solid #f1f5f9; color: var(--cc-muted); font-size: .82rem; font-weight: 500;
}
.cc-bill-pager { display: inline-flex; align-items: center; gap: .3rem; }
.cc-page-btn {
    min-width: 32px; height: 32px; border-radius: 8px; border: 1px solid #e2e8f0;
    background: #fff; color: #475569; font-size: .8rem; font-weight: 650;
    display: inline-flex; align-items: center; justify-content: center; padding: 0 .45rem;
}
.cc-page-btn.is-active {
    background: var(--cc-red); border-color: var(--cc-red); color: #fff;
}
.cc-page-btn:disabled { opacity: .55; cursor: not-allowed; }

@media (max-width: 1399.98px) {
    .cc-bill-kpis { grid-template-columns: repeat(3, minmax(0, 1fr)); }
}
@media (max-width: 991.98px) {
    .cc-bill-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .cc-bill-search { max-width: none; }
}
@media (max-width: 767.98px) {
    .cc-bill-title { font-size: 1.2rem; }
    .cc-bill-kpis { grid-template-columns: 1fr; }
    .cc-bill-filters { width: 100%; }
    .cc-bill-select { flex: 1 1 140px; }
}

#ccAddBillModal .cc-add-bill-dialog {
    max-width: 720px; width: calc(100% - 1.5rem); margin: 1rem auto;
}
#ccAddBillModal .cc-add-bill-content {
    border: 0; border-radius: 22px; overflow: hidden;
    box-shadow: 0 24px 60px rgba(15,23,42,.28);
}
#ccAddBillModal .cc-add-bill-header {
    position: relative; display: flex; align-items: center; gap: 1rem;
    padding: 1.25rem 3.2rem 1.25rem 1.25rem;
    background:
        radial-gradient(ellipse 80% 120% at 100% 0%, rgba(255,255,255,.18), transparent 55%),
        linear-gradient(135deg, #e11d2e 0%, #c81a28 48%, #9f1239 100%);
    color: #fff; overflow: hidden;
}
#ccAddBillModal .cc-add-bill-header::before {
    content: ""; position: absolute; inset: auto -10% -55% -10%; height: 120%;
    background: radial-gradient(circle at 20% 40%, rgba(255,255,255,.12), transparent 42%),
                radial-gradient(circle at 70% 60%, rgba(255,255,255,.1), transparent 45%);
    pointer-events: none;
}
#ccAddBillModal .cc-add-bill-header-main {
    position: relative; z-index: 1; display: flex; align-items: flex-start; gap: .85rem; min-width: 0; flex: 1 1 auto;
}
#ccAddBillModal .cc-add-bill-header-icon {
    width: 46px; height: 46px; border-radius: 12px; flex: 0 0 46px;
    display: inline-flex; align-items: center; justify-content: center;
    background: rgba(255,255,255,.18); border: 1px solid rgba(255,255,255,.28);
    font-size: 1.15rem; color: #fff;
}
#ccAddBillModal .cc-add-bill-title {
    margin: 0; font-size: 1.2rem; font-weight: 750; line-height: 1.25; color: #fff;
}
#ccAddBillModal .cc-add-bill-sub {
    margin: .28rem 0 0; font-size: .82rem; color: rgba(255,255,255,.88); line-height: 1.4;
}
#ccAddBillModal .cc-add-bill-deco {
    position: relative; z-index: 1; width: 104px; height: 64px; flex: 0 0 104px; display: none;
}
@media (min-width: 576px) {
    #ccAddBillModal .cc-add-bill-deco { display: block; }
}
#ccAddBillModal .cc-add-bill-deco-card {
    position: absolute; width: 58px; height: 36px; border-radius: 8px;
    box-shadow: 0 8px 18px rgba(0,0,0,.22);
}
#ccAddBillModal .cc-add-bill-deco-card.is-dark {
    left: 0; top: 16px; background: linear-gradient(135deg, #1f2937, #0f172a);
    transform: rotate(-12deg);
}
#ccAddBillModal .cc-add-bill-deco-card.is-red {
    left: 22px; top: 4px; background: linear-gradient(135deg, #fb7185, #e11d2e);
    transform: rotate(10deg);
}
#ccAddBillModal .cc-add-bill-deco-cal {
    position: absolute; right: 0; bottom: 2px; width: 34px; height: 34px; border-radius: 10px;
    background: #fff; color: #16a34a; display: inline-flex; align-items: center; justify-content: center;
    box-shadow: 0 8px 16px rgba(0,0,0,.18); font-size: .85rem;
}
#ccAddBillModal .cc-add-bill-close {
    position: absolute; z-index: 2; top: .85rem; right: .85rem;
    width: 32px; height: 32px; border-radius: 50%; border: 0;
    background: rgba(255,255,255,.18); color: #fff;
    display: inline-flex; align-items: center; justify-content: center;
    font-size: .85rem; cursor: pointer;
}
#ccAddBillModal .cc-add-bill-close:hover { background: rgba(255,255,255,.28); }

#ccAddBillModal .cc-add-bill-body { padding: 1.1rem 1.25rem .35rem; background: #fff; }
#ccAddBillModal .cc-add-bill-section { margin-bottom: 1rem; }
#ccAddBillModal .cc-add-bill-section-head {
    display: flex; align-items: center; gap: .5rem;
    background: #fff1f2; color: #e11d2e; border-radius: 10px;
    padding: .55rem .75rem; font-size: .88rem; font-weight: 750; margin-bottom: .85rem;
}
#ccAddBillModal .cc-add-bill-grid {
    display: grid; grid-template-columns: 1fr 1fr; gap: .85rem .9rem;
}
#ccAddBillModal .cc-add-bill-field-full { grid-column: 1 / -1; }
#ccAddBillModal .cc-add-bill-field > label {
    display: block; margin: 0 0 .35rem; color: #334155;
    font-size: .8rem; font-weight: 650;
}
#ccAddBillModal .cc-add-bill-field .req { color: #e11d2e; }
#ccAddBillModal .cc-add-bill-field .opt { color: #94a3b8; font-weight: 550; }

#ccAddBillModal .cc-add-bill-input {
    position: relative; display: flex; align-items: center;
}
#ccAddBillModal .cc-add-bill-input > i:first-child,
#ccAddBillModal .cc-add-bill-input .cc-rupee {
    position: absolute; left: .85rem; top: 50%; transform: translateY(-50%);
    color: #94a3b8; font-size: .85rem; z-index: 1; pointer-events: none;
}
#ccAddBillModal .cc-add-bill-input .cc-rupee {
    font-weight: 700; font-style: normal; font-size: .95rem;
}
#ccAddBillModal .cc-add-bill-input .cc-rupee.is-red { color: #e11d2e; }
#ccAddBillModal .cc-add-bill-input .cc-rupee.is-blue { color: #2563eb; }
#ccAddBillModal .cc-add-bill-input .form-control {
    height: 42px; border: 1px solid #e2e8f0; border-radius: 10px;
    padding: 0 2.1rem 0 2.35rem; font-size: .9rem; color: #0f172a;
    background: #fff; box-shadow: none;
}
#ccAddBillModal .cc-add-bill-input .form-control:focus {
    border-color: #fda4af; box-shadow: 0 0 0 3px rgba(225,29,46,.12);
}
#ccAddBillModal .cc-add-bill-input.is-select .form-control {
    appearance: none; -webkit-appearance: none; cursor: pointer;
}
#ccAddBillModal .cc-add-bill-input .caret {
    position: absolute; right: .85rem; top: 50%; transform: translateY(-50%);
    color: #94a3b8; font-size: .7rem; pointer-events: none;
}
#ccAddBillModal .cc-add-bill-input.has-card .form-control { padding-left: 2.7rem; }
#ccAddBillModal .cc-add-bill-mini-card {
    position: absolute; left: .7rem; top: 50%; transform: translateY(-50%);
    width: 28px; height: 18px; border-radius: 4px; z-index: 1;
    background: linear-gradient(135deg, #1f2937, #111827);
    box-shadow: 0 1px 3px rgba(15,23,42,.2); pointer-events: none;
}
#ccAddBillModal .cc-add-bill-input.is-textarea { align-items: flex-start; }
#ccAddBillModal .cc-add-bill-input.is-textarea > i {
    top: .95rem; transform: none;
}
#ccAddBillModal .cc-add-bill-input.is-textarea .form-control {
    height: auto; min-height: 88px; padding: .75rem .95rem .75rem 2.35rem;
    resize: vertical; line-height: 1.45;
}
#ccAddBillModal .cc-bill-file { padding-top: .45rem; }
#ccAddBillModal .cc-bill-card-combo { position: relative; }
#ccAddBillModal .cc-bill-card-menu {
    position: absolute; left: 0; right: 0; top: calc(100% + 4px); z-index: 20;
    max-height: 220px; overflow: auto; background: #fff; border: 1px solid #e2e8f0;
    border-radius: 10px; box-shadow: 0 12px 28px rgba(15,23,42,.14);
}
#ccAddBillModal .cc-bill-card-option, #ccAddBillModal .cc-bill-card-empty {
    display: block; width: 100%; border: 0; background: #fff; text-align: left;
    padding: .55rem .8rem; font-size: .86rem; color: #0f172a; cursor: pointer;
}
#ccAddBillModal .cc-bill-card-option:hover, #ccAddBillModal .cc-bill-card-option.is-active { background: #fff1f2; }
#ccAddBillModal .cc-bill-card-empty { color: #64748b; cursor: default; }
#ccAddBillModal.is-view .cc-add-bill-save { display: none; }
#ccAddBillModal.is-view .form-control { pointer-events: none; background: #f8fafc; }

#ccAddBillModal .cc-add-bill-footer {
    display: flex; align-items: center; justify-content: flex-end; gap: .65rem;
    padding: .95rem 1.25rem 1.15rem; border-top: 1px solid #eef2f7; background: #fff;
}
#ccAddBillModal .cc-add-bill-cancel {
    min-width: 110px; height: 42px; border-radius: 10px; border: 1px solid #e2e8f0;
    background: #fff; color: #334155; font-weight: 650; font-size: .88rem;
    display: inline-flex; align-items: center; justify-content: center; gap: .4rem;
}
#ccAddBillModal .cc-add-bill-cancel:hover { background: #f8fafc; }
#ccAddBillModal .cc-add-bill-save {
    min-width: 120px; height: 42px; border-radius: 10px; border: 1px solid #e11d2e;
    background: #e11d2e; color: #fff; font-weight: 700; font-size: .88rem;
    display: inline-flex; align-items: center; justify-content: center; gap: .45rem;
    box-shadow: 0 8px 18px rgba(225,29,46,.25);
}
#ccAddBillModal .cc-add-bill-save:hover { background: #c81a28; border-color: #c81a28; color: #fff; }

@media (max-width: 575.98px) {
    #ccAddBillModal .cc-add-bill-grid { grid-template-columns: 1fr; }
    #ccAddBillModal .cc-add-bill-footer { flex-direction: column-reverse; }
    #ccAddBillModal .cc-add-bill-cancel,
    #ccAddBillModal .cc-add-bill-save { width: 100%; }
}
</style>
CSS;

$ccExtraFooter = '<script src="plugins/sweetalert2/sweetalert2.min.js"></script>' . "\n"
    . '<script>window.CC_BILL_BOOT = ' . json_encode([
        'csrf' => $ccCsrf,
        'bills' => $bills,
        'cards' => $cardOptions,
        'summary' => $summary,
        'current_month' => $currentMonth,
        'endpoint' => 'credit_cards/ajax/bills.php',
        'page_size' => 10,
    ], JSON_UNESCAPED_UNICODE) . ';</script>' . "\n" . <<<'JS'
<script>
(function ($) {
  var boot = window.CC_BILL_BOOT || {};
  var bills = Array.isArray(boot.bills) ? boot.bills.slice() : [];
  var cards = Array.isArray(boot.cards) ? boot.cards.slice() : [];
  var csrf = String(boot.csrf || '');
  var endpoint = String(boot.endpoint || 'credit_cards/ajax/bills.php');
  var pageSize = parseInt(boot.page_size, 10) || 10;
  var currentMonth = String(boot.current_month || '');
  var currentPage = 1;
  var modalMode = 'add';
  var saving = false;
  var cardHighlight = -1;

  function notify(type, title, text) {
    if (window.Swal && typeof window.Swal.fire === 'function') {
      return Swal.fire({ icon: type || 'info', title: title || '', text: text || '', width: 352, confirmButtonColor: type === 'error' ? '#dc3545' : '#c4121a' });
    }
    window.alert(text || title);
    return Promise.resolve();
  }

  function confirmAction(title, text, confirmText) {
    if (window.Swal && typeof window.Swal.fire === 'function') {
      return Swal.fire({
        icon: 'warning', title: title, text: text, width: 352, showCancelButton: true,
        reverseButtons: true, confirmButtonColor: '#c4121a', cancelButtonColor: '#6c757d',
        confirmButtonText: confirmText || 'Confirm', cancelButtonText: 'Cancel'
      });
    }
    return Promise.resolve({ isConfirmed: window.confirm(text || title) });
  }

  function escapeHtml(value) {
    return String(value == null ? '' : value).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  }

  function formatInrInput(value) {
    var raw = String(value || '').replace(/[^\d.]/g, '');
    var parts = raw.split('.');
    var whole = parts[0] || '';
    var dec = parts.length > 1 ? parts.slice(1).join('').slice(0, 2) : '';
    if (!whole && !dec) return '';
    var grouped = whole ? Number(whole).toLocaleString('en-IN') : '0';
    return parts.length > 1 ? grouped + '.' + dec : grouped;
  }

  function isoToDmy(value) {
    var parts = String(value || '').split('-');
    return parts.length === 3 ? parts[2] + '/' + parts[1] + '/' + parts[0] : '';
  }

  function dmyToIso(value) {
    var raw = String(value || '').trim();
    var match = raw.match(/^(\d{2})\/(\d{2})\/(\d{4})$/);
    if (!match) return '';
    return match[3] + '-' + match[2] + '-' + match[1];
  }

  function maskDmy(value) {
    var digits = String(value || '').replace(/\D+/g, '').slice(0, 8);
    if (digits.length >= 5) return digits.slice(0, 2) + '/' + digits.slice(2, 4) + '/' + digits.slice(4);
    if (digits.length >= 3) return digits.slice(0, 2) + '/' + digits.slice(2);
    return digits;
  }

  function findCard(id) {
    id = Number(id || 0);
    for (var i = 0; i < cards.length; i++) {
      if (Number(cards[i].id) === id) return cards[i];
    }
    return null;
  }

  function request(action, data) {
    return $.ajax({
      url: endpoint,
      method: 'POST',
      dataType: 'json',
      data: $.extend({ action: action, csrf_token: csrf }, data || {})
    });
  }

  function filteredBills() {
    var q = String($('#ccBillSearch').val() || '').trim().toLowerCase();
    var month = String($('#ccBillMonth').val() || '');
    var bank = String($('#ccBillBank').val() || '');
    var status = String($('#ccBillStatus').val() || '');
    return bills.filter(function (bill) {
      var hay = String((bill.card_name || '') + ' ' + (bill.last4 || '') + ' ' + (bill.bank_name || '') + ' ' + (bill.bill_month_label || '') + ' ' + (bill.status || '') + ' ' + (bill.due_status || '')).toLowerCase();
      var statusMatch = !status || (status === 'overdue' ? bill.due_status === 'overdue' : bill.status === status);
      return (!q || hay.indexOf(q) !== -1)
        && (!month || bill.bill_month === month)
        && (!bank || bill.bank_name === bank)
        && statusMatch;
    });
  }

  function renderPager(total) {
    var pages = Math.max(1, Math.ceil((total || 1) / pageSize));
    if (currentPage > pages) currentPage = pages;
    var html = '<button type="button" class="cc-page-btn" data-page="prev"' + (currentPage <= 1 ? ' disabled' : '') + '>&lsaquo;</button>';
    for (var i = 1; i <= pages; i++) {
      html += '<button type="button" class="cc-page-btn' + (i === currentPage ? ' is-active' : '') + '" data-page="' + i + '">' + i + '</button>';
    }
    html += '<button type="button" class="cc-page-btn" data-page="next"' + (currentPage >= pages ? ' disabled' : '') + '>&rsaquo;</button>';
    $('#ccBillPager').html(total ? html : '');
  }

  function renderRow(bill, index) {
    var download = bill.has_statement
      ? '<a class="cc-bill-act is-download" title="Download Statement" href="' + endpoint + '?action=download&id=' + bill.id + '"><i class="fas fa-file-pdf"></i></a>'
      : '<button type="button" class="cc-bill-act is-download" title="No statement uploaded" disabled><i class="fas fa-file-pdf"></i></button>';
    return '<tr data-id="' + bill.id + '">' +
      '<td>' + index + '</td>' +
      '<td><div class="cc-bill-card-cell"><span class="cc-bill-mini-card tone-' + escapeHtml(bill.card_tone) + '"><span class="chip"></span></span><strong>' + escapeHtml(bill.card_label) + '</strong></div></td>' +
      '<td><div class="cc-bill-bank-cell"><span class="cc-bill-bank-logo tone-' + escapeHtml(bill.bank_tone) + '">' + escapeHtml(bill.bank_mark) + '</span><span>' + escapeHtml(bill.bank_name) + '</span></div></td>' +
      '<td><span class="cc-bill-month"><i class="far fa-calendar-alt"></i>' + escapeHtml(bill.bill_month_label) + '</span></td>' +
      '<td>' + escapeHtml(bill.bill_date_label) + '</td>' +
      '<td><span class="cc-bill-due"><i class="far fa-calendar-times"></i>' + escapeHtml(bill.due_date_label) + '</span></td>' +
      '<td class="cc-bill-amt">' + escapeHtml(bill.statement_amount_label) + '</td>' +
      '<td class="cc-bill-amt">' + escapeHtml(bill.minimum_due_label) + '</td>' +
      '<td class="cc-bill-paid">' + escapeHtml(bill.paid_amount_label) + '</td>' +
      '<td class="cc-bill-pending">' + escapeHtml(bill.pending_amount_label) + '</td>' +
      '<td><div class="cc-bill-status-stack"><span class="cc-bill-status ' + escapeHtml(bill.status_cls) + '"><i class="fas ' + escapeHtml(bill.status_icon) + '"></i> ' + escapeHtml(bill.status_label) + '</span>' + (bill.is_overdue ? '<span class="cc-bill-status is-overdue"><i class="fas fa-exclamation-triangle"></i> Overdue</span>' : '') + '</div></td>' +
      '<td class="cc-bill-actions-col"><div class="cc-bill-actions">' +
        '<button type="button" class="cc-bill-act is-view" title="View Bill" data-bill-action="view" data-id="' + bill.id + '"><i class="far fa-eye"></i></button>' +
        '<button type="button" class="cc-bill-act is-edit" title="Edit Bill" data-bill-action="edit" data-id="' + bill.id + '"><i class="fas fa-pen"></i></button>' +
        '<a class="cc-bill-act is-pay" title="Record Payment" href="credit_cards/payment_entry.php?bill_id=' + bill.id + '&card_id=' + bill.card_id + '"><i class="fas fa-rupee-sign"></i></a>' +
        '<a class="cc-bill-act is-history" title="Payment History" href="credit_cards/payment_history.php?bill_id=' + bill.id + '&card_id=' + bill.card_id + '"><i class="fas fa-history"></i></a>' +
        download +
        '<button type="button" class="cc-bill-act is-del" title="Delete Bill" data-bill-action="delete" data-id="' + bill.id + '"><i class="fas fa-trash-alt"></i></button>' +
      '</div></td></tr>';
  }

  function applySummary(summary) {
    if (!summary) return;
    $('#ccKpiTotalBills').text(summary.total_bills || 0);
    $('#ccKpiTotalAmount').text(summary.total_amount_label || '₹0');
    $('#ccKpiPaidAmount').text(summary.paid_amount_label || '₹0');
    $('#ccKpiPendingAmount').text(summary.pending_amount_label || '₹0');
    $('#ccKpiDueMonth').html((summary.due_this_month_label || '₹0') + ' <span class="sub" id="ccKpiDueMonthCount">(' + (summary.due_this_month_count || 0) + ' Bills)</span>');
  }

  function applyFilters() {
    var matched = filteredBills();
    var total = matched.length;
    var start = total ? ((currentPage - 1) * pageSize) : 0;
    var pageRows = matched.slice(start, start + pageSize);
    var html = '';
    pageRows.forEach(function (bill, idx) { html += renderRow(bill, start + idx + 1); });
    $('#ccBillTableBody').html(html);
    if (!bills.length) $('#ccBillShowing').text('Showing 0 of 0 entries');
    else if (!total) $('#ccBillShowing').text('Showing 0 of ' + bills.length + ' entries');
    else $('#ccBillShowing').text('Showing ' + (start + 1) + ' to ' + (start + pageRows.length) + ' of ' + total + ' entries');
    $('#ccBillEmpty').toggleClass('is-hidden', bills.length > 0);
    $('.cc-bill-table-wrap').toggleClass('is-hidden', bills.length === 0);
    renderPager(total);
  }

  function refreshBills(nextBills, summary, nextCards) {
    if (Array.isArray(nextBills)) bills = nextBills.slice();
    if (Array.isArray(nextCards)) cards = nextCards.slice();
    applySummary(summary);
    currentPage = 1;
    applyFilters();
  }

  function closeCardMenu() {
    $('#ccBillCardMenu').attr('hidden', true).empty();
    $('#ccBillCardSearch').attr('aria-expanded', 'false');
    cardHighlight = -1;
  }

  function renderCardMenu() {
    var query = String($('#ccBillCardSearch').val() || '').trim().toLowerCase();
    var matches = cards.filter(function (card) {
      var hay = String((card.label || '') + ' ' + (card.card_name || '') + ' ' + (card.bank_name || '') + ' ' + (card.last4 || '')).toLowerCase();
      return !query || hay.indexOf(query) !== -1;
    });
    var html = '';
    matches.forEach(function (card, index) {
      html += '<button type="button" class="cc-bill-card-option' + (index === cardHighlight ? ' is-active' : '') + '" data-card-id="' + card.id + '">' + escapeHtml(card.label) + '</button>';
    });
    if (!matches.length) html = '<div class="cc-bill-card-empty">No matching cards</div>';
    $('#ccBillCardMenu').html(html).removeAttr('hidden');
    $('#ccBillCardSearch').attr('aria-expanded', 'true');
  }

  function selectCard(card, suggest) {
    if (!card) return;
    $('#ccBillCardId').val(card.id);
    $('#ccBillCardSearch').val(card.label);
    $('#ccBillCardTone').attr('class', 'cc-add-bill-mini-card tone-' + (card.card_tone || 'default'));
    closeCardMenu();
    if (suggest !== false) suggestDates();
  }

  function suggestDates() {
    var cardId = parseInt($('#ccBillCardId').val(), 10) || 0;
    var month = String($('#ccBillMonthModal').val() || '');
    if (!cardId || !month || modalMode === 'view') return;
    request('suggest_dates', { card_id: cardId, bill_month: month }).done(function (res) {
      if (!res || !res.success) return;
      $('#ccBillDate').val(isoToDmy(res.bill_date));
      $('#ccDueDate').val(isoToDmy(res.due_date));
    });
  }

  function setModalMode(mode) {
    modalMode = mode;
    $('#ccAddBillModal').toggleClass('is-view', mode === 'view');
    $('#ccAddBillModalTitle').text(mode === 'edit' ? 'Edit Monthly Bill' : (mode === 'view' ? 'View Monthly Bill' : 'Add Monthly Bill'));
    $('.cc-add-bill-sub').text(mode === 'view' ? 'Review the saved monthly bill details.' : (mode === 'edit' ? 'Update this monthly bill. Existing payments stay unchanged.' : 'Create a new monthly bill for a credit card.'));
    $('#ccSaveBillLabel').text(mode === 'edit' ? 'Update Bill' : 'Save Bill');
    $('#ccAddBillForm').find('input, select, textarea').prop('disabled', mode === 'view');
    $('#ccBillCardId').prop('disabled', false);
  }

  function resetBillForm() {
    var form = document.getElementById('ccAddBillForm');
    if (form) form.reset();
    $('#ccBillId').val('');
    $('#ccBillCardId').val('');
    $('#ccBillCardSearch').val('');
    $('#ccBillMonthModal').val(currentMonth);
    $('#ccBillDate').val('');
    $('#ccDueDate').val('');
    $('#ccTotalBillAmt').val('');
    $('#ccMinimumDue').val('');
    $('#ccRewardPoints').val('');
    $('#ccBillNotes').val('');
    closeCardMenu();
    setModalMode('add');
  }

  function fillBillForm(bill) {
    $('#ccBillId').val(bill.id || '');
    var selected = findCard(bill.card_id) || { id: bill.card_id, label: bill.card_label + ' · ' + bill.bank_name, card_tone: bill.card_tone };
    selectCard(selected, false);
    $('#ccBillMonthModal').val(bill.bill_month || currentMonth);
    $('#ccBillDate').val(bill.bill_date_label || isoToDmy(bill.bill_date));
    $('#ccDueDate').val(bill.due_date_label || isoToDmy(bill.due_date));
    $('#ccTotalBillAmt').val(formatInrInput(bill.statement_amount));
    $('#ccMinimumDue').val(formatInrInput(bill.minimum_due));
    $('#ccRewardPoints').val(bill.reward_points || '');
    $('#ccBillNotes').val(bill.notes || '');
  }

  function openBillModal(mode, id) {
    if (mode === 'add') {
      resetBillForm();
      $('#ccAddBillModal').modal('show');
      return;
    }
    request('get', { id: id }).done(function (res) {
      if (!res || !res.success || !res.bill) {
        notify('error', 'Unable to load bill', (res && res.message) || 'Bill not found.');
        return;
      }
      if (Array.isArray(res.cards)) cards = res.cards.slice();
      resetBillForm();
      fillBillForm(res.bill);
      setModalMode(mode);
      $('#ccAddBillModal').modal('show');
    }).fail(function (xhr) {
      notify('error', 'Unable to load bill', (xhr.responseJSON && xhr.responseJSON.message) || 'Could not load the bill.');
    });
  }

  $('#ccAddBillBtn').on('click', function () { resetBillForm(); });
  $('#ccAddBillModal').on('hidden.bs.modal', function () { closeCardMenu(); resetBillForm(); });
  $('#ccBillSearch').on('input', function () { currentPage = 1; applyFilters(); });
  $('#ccBillMonth, #ccBillBank, #ccBillStatus').on('change', function () { currentPage = 1; applyFilters(); });
  $('#ccBillPager').on('click', '[data-page]', function () {
    var page = String($(this).attr('data-page') || '');
    var pages = Math.max(1, Math.ceil((filteredBills().length || 1) / pageSize));
    if (page === 'prev') currentPage = Math.max(1, currentPage - 1);
    else if (page === 'next') currentPage = Math.min(pages, currentPage + 1);
    else currentPage = parseInt(page, 10) || 1;
    applyFilters();
  });
  $('#ccExportBillsBtn').on('click', function () {
    window.location.href = endpoint + '?' + $.param({
      action: 'export',
      q: $('#ccBillSearch').val() || '',
      month: $('#ccBillMonth').val() || '',
      bank: $('#ccBillBank').val() || '',
      status: $('#ccBillStatus').val() || ''
    });
  });

  $('#ccBillCardSearch').on('focus input', function () {
    if (modalMode === 'view') return;
    $('#ccBillCardId').val('');
    cardHighlight = -1;
    renderCardMenu();
  });
  $('#ccBillCardMenu').on('mousedown', '.cc-bill-card-option', function (e) {
    e.preventDefault();
    selectCard(findCard($(this).data('card-id')));
  });
  $(document).on('mousedown', function (e) {
    if (!$(e.target).closest('#ccBillCardCombo').length) closeCardMenu();
  });
  $('#ccBillMonthModal').on('change', suggestDates);
  $('#ccBillDate, #ccDueDate').on('input', function () { this.value = maskDmy(this.value); });
  $('#ccTotalBillAmt, #ccMinimumDue').on('input', function () { this.value = formatInrInput(this.value); });
  $('#ccRewardPoints').on('input', function () { this.value = String(this.value || '').replace(/\D+/g, ''); });

  $('#ccAddBillForm').on('submit', function (e) {
    e.preventDefault();
    if (modalMode === 'view' || saving) return;
    var cardId = parseInt($('#ccBillCardId').val(), 10) || 0;
    if (!cardId) { notify('warning', 'Check bill details', 'Please select a credit card.'); return; }
    var billDate = dmyToIso($('#ccBillDate').val());
    var dueDate = dmyToIso($('#ccDueDate').val());
    if (!billDate || !dueDate) { notify('warning', 'Check bill details', 'Enter bill date and due date as DD/MM/YYYY.'); return; }
    var file = document.getElementById('ccBillStatement').files[0];
    if (file && !/\.pdf$/i.test(file.name)) { notify('warning', 'Invalid statement', 'Only PDF statements can be uploaded.'); return; }

    var formData = new FormData();
    formData.append('action', 'save');
    formData.append('csrf_token', csrf);
    formData.append('id', $('#ccBillId').val() || 0);
    formData.append('card_id', cardId);
    formData.append('bill_month', $('#ccBillMonthModal').val());
    formData.append('bill_date', billDate);
    formData.append('due_date', dueDate);
    formData.append('total_amount', $('#ccTotalBillAmt').val());
    formData.append('minimum_due', $('#ccMinimumDue').val() || '0');
    formData.append('reward_points', $('#ccRewardPoints').val() || '0');
    formData.append('notes', $('#ccBillNotes').val() || '');
    if (file) formData.append('statement', file);

    saving = true;
    $('#ccSaveBillBtn').prop('disabled', true);
    $.ajax({ url: endpoint, method: 'POST', data: formData, processData: false, contentType: false, dataType: 'json' })
      .done(function (res) {
        if (!res || !res.success) {
          notify('error', 'Could not save bill', (res && res.message) || 'Could not save the monthly bill.');
          return;
        }
        refreshBills(res.bills || [], res.summary, res.cards);
        $('#ccAddBillModal').modal('hide');
        notify('success', modalMode === 'edit' ? 'Bill updated' : 'Bill saved', res.message || 'Monthly bill saved.');
      })
      .fail(function (xhr) {
        notify('error', 'Could not save bill', (xhr.responseJSON && xhr.responseJSON.message) || 'Could not save the monthly bill.');
      })
      .always(function () {
        saving = false;
        $('#ccSaveBillBtn').prop('disabled', false);
      });
  });

  $(document).on('click', '[data-bill-action]', function () {
    var action = String($(this).attr('data-bill-action') || '');
    var id = parseInt($(this).attr('data-id'), 10) || 0;
    if (!id) return;
    if (action === 'view' || action === 'edit') {
      openBillModal(action, id);
      return;
    }
    if (action !== 'delete') return;
    var bill = null;
    bills.forEach(function (row) { if (Number(row.id) === id) bill = row; });
    if (bill && bill.has_transactions) {
      notify('warning', 'Cannot delete bill', 'This bill has linked payments or adjustments and cannot be deleted until those transactions are reversed.');
      return;
    }
    confirmAction('Delete bill?', 'This monthly bill will be removed.', 'Delete').then(function (result) {
      if (!result || !(result.isConfirmed || result.value === true)) return;
      request('delete', { id: id }).done(function (res) {
        if (!res || !res.success) {
          notify('error', 'Could not delete bill', (res && res.message) || 'Could not delete the bill.');
          return;
        }
        refreshBills(res.bills || [], res.summary, res.cards);
        notify('success', 'Bill deleted', res.message || 'Monthly bill deleted.');
      }).fail(function (xhr) {
        notify('error', 'Could not delete bill', (xhr.responseJSON && xhr.responseJSON.message) || 'Could not delete the bill.');
      });
    });
  });

  applyFilters();
})(jQuery);
</script>
JS;

$ccPageTitle = 'Monthly Bill Entry';
$ccBodyClass = 'cc-bill-entry-page';
include __DIR__ . '/_layout.php';
