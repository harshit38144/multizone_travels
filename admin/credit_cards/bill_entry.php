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
require_once __DIR__ . '/includes/credit_card_bill_ocr.php';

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
            <a href="credit_cards/dashboard.php" class="cc-bill-back" title="Back to Dashboard" aria-label="Back to Dashboard" data-mz-tab-title="Dashboard">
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
                            <button type="button" class="btn cc-bill-extract-btn" id="ccBillExtractOpenBtn">
                                <i class="fas fa-upload"></i>
                                <span>Upload Bill &amp; Auto Fill</span>
                                <i class="fas fa-magic cc-bill-extract-sparkle" aria-hidden="true"></i>
                            </button>
                        </div>
                        <div class="cc-bill-match-banner d-none" id="ccBillMatchBanner"></div>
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
                                <div class="cc-bill-extract-attach d-none" id="ccBillExtractAttachWrap">
                                    <label class="cc-bill-extract-attach-label">
                                        <input type="checkbox" id="ccBillAttachExtractedPdf" checked>
                                        Attach the extracted PDF as the bill statement
                                    </label>
                                    <div class="cc-bill-extract-attach-name" id="ccBillExtractPdfName"></div>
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

                    <div class="cc-add-bill-section cc-txn-section" id="ccTxnSection">
                        <div class="cc-add-bill-section-head">
                            <i class="fas fa-list"></i>
                            <span>Account Summary <span class="opt">(Optional)</span></span>
                            <button type="button" class="cc-txn-toggle" id="ccTxnToggle" aria-expanded="true">Hide</button>
                        </div>
                        <div class="cc-txn-panel" id="ccTxnPanel">
                            <div class="cc-txn-toolbar">
                                <div class="cc-add-bill-field cc-txn-opening">
                                    <label for="ccOpeningBalance">Opening Balance</label>
                                    <div class="cc-add-bill-input">
                                        <span class="cc-rupee">₹</span>
                                        <input type="text" class="form-control" id="ccOpeningBalance" inputmode="decimal" placeholder="Previous balance">
                                    </div>
                                </div>
                                <button type="button" class="cc-txn-add" id="ccTxnAddBtn"><i class="fas fa-plus"></i> Add Transaction</button>
                            </div>
                            <div class="cc-txn-scroll">
                                <table class="cc-txn-table">
                                    <thead>
                                        <tr>
                                            <th>Transaction Date</th>
                                            <th>Transaction Details</th>
                                            <th>Merchant Category</th>
                                            <th>Transaction Type</th>
                                            <th>DR/CR</th>
                                            <th>Amount (₹)</th>
                                            <th>Reward Points</th>
                                            <th>Cashback</th>
                                            <th></th>
                                        </tr>
                                    </thead>
                                    <tbody id="ccTxnBody"></tbody>
                                </table>
                                <div class="cc-txn-empty" id="ccTxnEmpty">No transactions added. Account Summary is optional.</div>
                            </div>
                            <div class="cc-txn-summary" id="ccTxnSummary">
                                <div class="cc-txn-kpi"><span>Opening Balance</span><strong id="ccTxnOpen">₹0.00</strong></div>
                                <div class="cc-txn-kpi"><span>Total Purchases</span><strong class="is-dr" id="ccTxnPurchases">₹0.00</strong></div>
                                <div class="cc-txn-kpi"><span>Total Payments Received</span><strong class="is-cr" id="ccTxnPayments">₹0.00</strong></div>
                                <div class="cc-txn-kpi"><span>Total Refunds</span><strong class="is-cr" id="ccTxnRefunds">₹0.00</strong></div>
                                <div class="cc-txn-kpi"><span>Total Debits</span><strong class="is-dr" id="ccTxnDebits">₹0.00</strong></div>
                                <div class="cc-txn-kpi"><span>Total Credits</span><strong class="is-cr" id="ccTxnCredits">₹0.00</strong></div>
                                <div class="cc-txn-kpi"><span>Closing Balance</span><strong id="ccTxnClose">₹0.00</strong></div>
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

<div class="modal fade" id="ccBillExtractModal" tabindex="-1" role="dialog" aria-labelledby="ccBillExtractModalTitle" aria-hidden="true" data-backdrop="static">
    <div class="modal-dialog modal-dialog-centered cc-bill-extract-dialog" role="document">
        <div class="modal-content cc-bill-extract-content">
            <div class="cc-bill-extract-header">
                <div>
                    <h5 class="cc-bill-extract-title" id="ccBillExtractModalTitle">Upload Bill &amp; Auto Fill</h5>
                    <p class="cc-bill-extract-sub">Upload or paste your credit card bill to automatically fill billing details.</p>
                </div>
                <button type="button" class="cc-bill-extract-close" data-dismiss="modal" aria-label="Close"><i class="fas fa-times"></i></button>
            </div>
            <div class="cc-bill-extract-body">
                <div class="cc-bill-extract-drop" id="ccBillExtractDrop" tabindex="0" role="button" aria-label="Upload or paste a bill">
                    <div class="cc-bill-extract-drop-icon"><i class="fas fa-cloud-upload-alt"></i></div>
                    <div class="cc-bill-extract-drop-title">Drop file here or click to browse</div>
                    <div class="cc-bill-extract-drop-help">Upload or paste your credit card bill to automatically fill billing details.</div>
                    <div class="cc-bill-extract-drop-meta">PNG, JPG, JPEG, WebP, PDF · Ctrl+V / Cmd+V · up to 5 files</div>
                </div>
                <input type="file" id="ccBillExtractFile" accept=".png,.jpg,.jpeg,.webp,.pdf,image/png,image/jpeg,image/webp,application/pdf" multiple hidden>
                <div class="cc-bill-extract-preview" id="ccBillExtractPreview"></div>
                <div class="cc-bill-extract-password d-none" id="ccBillExtractPasswordWrap">
                    <label for="ccBillExtractPassword">PDF password</label>
                    <input type="password" class="form-control" id="ccBillExtractPassword" maxlength="128" autocomplete="off" placeholder="Enter the statement password">
                    <div class="cc-bill-extract-password-help">Required only when the uploaded PDF asks for a password. The password is used to open the file and is not stored.</div>
                </div>
                <div class="cc-bill-extract-privacy">
                    Bill images are sent to the configured AI document service for extraction only. Full card numbers, CVV, PIN and OTP are never stored.
                </div>
                <label class="cc-bill-extract-consent">
                    <input type="checkbox" id="ccBillExtractConsent">
                    I confirm this statement may be processed by the external AI service to extract billing details.
                </label>
                <div class="alert alert-danger d-none mb-0" id="ccBillExtractError"></div>
                <div class="cc-bill-extract-loading d-none" id="ccBillExtractLoading">
                    <div class="cc-bill-extract-spinner" aria-hidden="true"></div>
                    <div class="cc-bill-extract-loading-text" id="ccBillExtractLoadingText">Reading bill document...</div>
                </div>
            </div>
            <div class="cc-bill-extract-footer">
                <button type="button" class="btn cc-add-bill-cancel" data-dismiss="modal" id="ccBillExtractCancel">Cancel</button>
                <button type="button" class="btn cc-add-bill-save" id="ccBillExtractRunBtn" disabled>
                    <i class="fas fa-magic"></i> Extract Details
                </button>
            </div>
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
    max-width: 1180px; width: calc(100% - 1.5rem); margin: 1rem auto;
}
#ccAddBillModal .cc-add-bill-content {
    border: 0; border-radius: 22px; overflow: hidden;
    box-shadow: 0 24px 60px rgba(15,23,42,.28);
    max-height: calc(100vh - 2rem); display: flex; flex-direction: column;
}
#ccAddBillModal #ccAddBillForm { display: flex; flex-direction: column; min-height: 0; }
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

#ccAddBillModal .cc-add-bill-body { padding: 1.1rem 1.25rem .35rem; background: #fff; overflow: auto; max-height: calc(100vh - 210px); }
#ccAddBillModal .cc-txn-toggle { margin-left: auto; border: 0; background: transparent; color: #9f1239; font-size: .78rem; font-weight: 700; }
#ccAddBillModal .cc-txn-section.is-collapsed .cc-txn-panel { display: none; }
#ccAddBillModal .cc-txn-toolbar { display: flex; align-items: end; justify-content: space-between; gap: .75rem; margin-bottom: .7rem; flex-wrap: wrap; }
#ccAddBillModal .cc-txn-opening { min-width: 220px; }
#ccAddBillModal .cc-txn-add { height: 36px; border: 0; border-radius: 9px; background: #e11d2e; color: #fff; font-weight: 700; font-size: .8rem; padding: 0 .8rem; }
#ccAddBillModal .cc-txn-scroll { max-height: 280px; overflow: auto; border: 1px solid #f1d5d8; border-radius: 12px; }
#ccAddBillModal .cc-txn-table { width: 100%; min-width: 980px; border-collapse: separate; border-spacing: 0; }
#ccAddBillModal .cc-txn-table th { position: sticky; top: 0; z-index: 1; background: #fff1f2; color: #9f1239; font-size: .72rem; font-weight: 750; padding: .45rem .4rem; white-space: nowrap; }
#ccAddBillModal .cc-txn-table td { padding: .28rem .3rem; border-top: 1px solid #f8e8ea; vertical-align: middle; }
#ccAddBillModal .cc-txn-table .form-control { height: 32px; border-radius: 8px; border-color: #f1d5d8; font-size: .76rem; padding: .2rem .4rem; }
#ccAddBillModal .cc-txn-table .is-dr { color: #dc2626; font-weight: 700; }
#ccAddBillModal .cc-txn-table .is-cr { color: #059669; font-weight: 700; }
#ccAddBillModal .cc-txn-del { width: 30px; height: 30px; border: 1px solid #fecdd3; border-radius: 8px; background: #fff; color: #e11d2e; }
#ccAddBillModal .cc-txn-summary { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: .45rem; margin-top: .7rem; }
#ccAddBillModal .cc-txn-kpi { background: #fff7f7; border: 1px solid #fde2e4; border-radius: 10px; padding: .45rem .5rem; }
#ccAddBillModal .cc-txn-kpi span { display: block; color: #64748b; font-size: .68rem; font-weight: 650; }
#ccAddBillModal .cc-txn-kpi strong { font-size: .82rem; color: #0f172a; }
#ccAddBillModal .cc-txn-kpi strong.is-dr { color: #dc2626; }
#ccAddBillModal .cc-txn-kpi strong.is-cr { color: #059669; }
#ccAddBillModal .cc-txn-empty { padding: .8rem; color: #64748b; font-size: .8rem; }
#ccAddBillModal.is-view .cc-txn-add, #ccAddBillModal.is-view .cc-txn-del { display: none; }
@media (max-width: 991.98px) {
    #ccAddBillModal .cc-txn-summary { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
#ccAddBillModal .cc-add-bill-section { margin-bottom: 1rem; }
#ccAddBillModal .cc-add-bill-section-head {
    display: flex; align-items: center; gap: .5rem;
    background: #fff1f2; color: #e11d2e; border-radius: 10px;
    padding: .55rem .75rem; font-size: .88rem; font-weight: 750; margin-bottom: .85rem;
}
#ccAddBillModal .cc-bill-extract-btn {
    margin-left: auto; height: 30px; padding: 0 .65rem; border-radius: 8px;
    border: 1px solid #fecdd3; background: #fff; color: #be123c;
    font-size: .72rem; font-weight: 700; display: inline-flex; align-items: center; gap: .35rem;
    white-space: nowrap;
}
#ccAddBillModal .cc-bill-extract-btn:hover { background: #fff1f2; color: #9f1239; }
#ccAddBillModal .cc-bill-extract-sparkle { font-size: .68rem; color: #e11d2e; }
#ccAddBillModal.is-view .cc-bill-extract-btn,
#ccAddBillModal.is-edit .cc-bill-extract-btn { display: none; }
#ccAddBillModal .cc-bill-match-banner {
    margin: -.35rem 0 .85rem; padding: .65rem .75rem; border-radius: 10px;
    background: #fff7ed; border: 1px solid #fed7aa; color: #9a3412; font-size: .8rem;
}
#ccAddBillModal .cc-bill-match-banner.is-warn { background: #fff7ed; }
#ccAddBillModal .cc-bill-match-choice {
    display: block; width: 100%; text-align: left; margin-top: .4rem;
    border: 1px solid #fdba74; background: #fff; border-radius: 8px; padding: .4rem .55rem;
    color: #9a3412; font-weight: 650;
}
#ccAddBillModal .cc-autofill-wrap { position: relative; }
#ccAddBillModal .is-autofilled:not(.is-autofill-settled) .form-control,
#ccAddBillModal .is-autofilled:not(.is-autofill-settled) .cc-add-bill-input,
#ccAddBillModal .cc-bill-card-combo.is-autofilled:not(.is-autofill-settled) .cc-add-bill-input {
    background: #ecfdf5 !important;
    transition: background .35s ease;
}
#ccAddBillModal .cc-autofill-badge {
    display: inline-block; margin-left: .35rem; padding: .05rem .35rem;
    border-radius: 999px; background: #d1fae5; color: #047857;
    font-size: .62rem; font-weight: 750; letter-spacing: .02em;
}
#ccAddBillModal .cc-bill-extract-attach { margin-top: .4rem; font-size: .75rem; color: #047857; }
#ccAddBillModal .cc-bill-extract-attach-label { display: flex; align-items: center; gap: .35rem; margin: 0; font-weight: 650; }
#ccAddBillModal .cc-bill-extract-attach-name { color: #64748b; margin-top: .15rem; }

#ccBillExtractModal { z-index: 1065; }
#ccBillExtractModal .cc-bill-extract-dialog { max-width: 560px; width: calc(100% - 1.25rem); }
#ccBillExtractModal .cc-bill-extract-content { border: 0; border-radius: 18px; overflow: hidden; }
#ccBillExtractModal .cc-bill-extract-header {
    display: flex; justify-content: space-between; gap: 1rem; align-items: flex-start;
    padding: 1rem 1.1rem; background: linear-gradient(135deg, #e11d2e, #9f1239); color: #fff;
}
#ccBillExtractModal .cc-bill-extract-title { margin: 0; font-size: 1.05rem; font-weight: 750; }
#ccBillExtractModal .cc-bill-extract-sub { margin: .25rem 0 0; font-size: .78rem; opacity: .92; }
#ccBillExtractModal .cc-bill-extract-close {
    width: 32px; height: 32px; border: 0; border-radius: 8px; background: rgba(255,255,255,.16); color: #fff;
}
#ccBillExtractModal .cc-bill-extract-body { position: relative; padding: 1rem 1.1rem; background: #fff; }
#ccBillExtractModal .cc-bill-extract-drop {
    border: 1.5px dashed #fda4af; border-radius: 14px; padding: 1.15rem .9rem; text-align: center;
    background: #fff7f8; cursor: pointer;
}
#ccBillExtractModal .cc-bill-extract-drop.is-drag { background: #ffe4e6; border-color: #e11d2e; }
#ccBillExtractModal .cc-bill-extract-drop-icon { color: #e11d2e; font-size: 1.6rem; margin-bottom: .35rem; }
#ccBillExtractModal .cc-bill-extract-drop-title { font-weight: 750; color: #0f172a; }
#ccBillExtractModal .cc-bill-extract-drop-help { color: #475569; font-size: .82rem; margin-top: .2rem; }
#ccBillExtractModal .cc-bill-extract-drop-meta { color: #94a3b8; font-size: .72rem; margin-top: .35rem; }
#ccBillExtractModal .cc-bill-extract-preview { display: grid; gap: .5rem; margin-top: .75rem; }
#ccBillExtractModal .cc-bill-extract-file {
    display: grid; grid-template-columns: 48px 1fr auto; gap: .6rem; align-items: center;
    border: 1px solid #e7ebf1; border-radius: 10px; padding: .45rem .55rem;
}
#ccBillExtractModal .cc-bill-extract-thumb {
    width: 48px; height: 48px; border-radius: 8px; overflow: hidden; background: #f8fafc;
    display: flex; align-items: center; justify-content: center; color: #e11d2e;
}
#ccBillExtractModal .cc-bill-extract-thumb img { width: 100%; height: 100%; object-fit: cover; }
#ccBillExtractModal .cc-bill-extract-file-name { font-size: .8rem; font-weight: 700; color: #0f172a; word-break: break-word; }
#ccBillExtractModal .cc-bill-extract-file-size { font-size: .72rem; color: #64748b; }
#ccBillExtractModal .cc-bill-extract-file-actions { display: flex; gap: .3rem; }
#ccBillExtractModal .cc-bill-extract-file-actions button {
    border: 1px solid #e2e8f0; background: #fff; border-radius: 7px; width: 30px; height: 30px; color: #475569;
}
#ccBillExtractModal .cc-bill-extract-password { margin-top: .75rem; }
#ccBillExtractModal .cc-bill-extract-password label { display: block; margin: 0 0 .3rem; font-size: .78rem; font-weight: 700; color: #334155; }
#ccBillExtractModal .cc-bill-extract-password .form-control { height: 40px; border-radius: 10px; border-color: #fecdd3; }
#ccBillExtractModal .cc-bill-extract-password-help { margin-top: .3rem; font-size: .72rem; color: #64748b; }
#ccBillExtractModal .cc-bill-extract-privacy { margin-top: .75rem; font-size: .74rem; color: #64748b; }
#ccBillExtractModal .cc-bill-extract-consent { display: flex; gap: .4rem; align-items: flex-start; margin: .55rem 0 0; font-size: .78rem; color: #334155; }
#ccBillExtractModal .cc-bill-extract-loading {
    position: absolute; inset: 0; background: rgba(255,255,255,.92);
    display: flex; flex-direction: column; align-items: center; justify-content: center; gap: .7rem; z-index: 2;
}
#ccBillExtractModal .cc-bill-extract-spinner {
    width: 34px; height: 34px; border-radius: 50%; border: 3px solid #fecdd3; border-top-color: #e11d2e;
    animation: ccBillExtractSpin .8s linear infinite;
}
#ccBillExtractModal .cc-bill-extract-loading-text { font-size: .86rem; font-weight: 700; color: #0f172a; }
#ccBillExtractModal .cc-bill-extract-footer {
    display: flex; justify-content: flex-end; gap: .55rem; padding: .85rem 1.1rem 1rem; border-top: 1px solid #eef2f7;
}
@keyframes ccBillExtractSpin { to { transform: rotate(360deg); } }
@media (max-width: 575.98px) {
    #ccAddBillModal .cc-add-bill-section-head { flex-wrap: wrap; }
    #ccAddBillModal .cc-bill-extract-btn { width: 100%; justify-content: center; margin-left: 0; }
    #ccBillExtractModal .cc-bill-extract-footer { flex-direction: column-reverse; }
    #ccBillExtractModal .cc-add-bill-cancel, #ccBillExtractModal .cc-add-bill-save { width: 100%; }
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
        'extract_endpoint' => 'credit_cards/ajax/bill_extract.php',
        'ocr_available' => ccBillOcrAvailable(),
        'page_size' => 10,
    ], JSON_UNESCAPED_UNICODE) . ';</script>' . "\n" . <<<'JS'
<script>
(function ($) {
  var boot = window.CC_BILL_BOOT || {};
  var bills = Array.isArray(boot.bills) ? boot.bills.slice() : [];
  var cards = Array.isArray(boot.cards) ? boot.cards.slice() : [];
  var csrf = String(boot.csrf || '');
  var endpoint = String(boot.endpoint || 'credit_cards/ajax/bills.php');
  var extractEndpoint = String(boot.extract_endpoint || 'credit_cards/ajax/bill_extract.php');
  var ocrAvailable = !!boot.ocr_available;
  var pageSize = parseInt(boot.page_size, 10) || 10;
  var currentMonth = String(boot.current_month || '');
  var currentPage = 1;
  var modalMode = 'add';
  var saving = false;
  var cardHighlight = -1;
  var extractFiles = [];
  var extractBusy = false;
  var extractToken = '';
  var extractPdfName = '';
  var extractBound = false;
  var extractReplaceIndex = -1;
  var loadingTimer = null;
  var autofillFadeTimer = null;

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
    if ($('#ccBillDate').closest('.cc-add-bill-field').hasClass('is-autofilled')
      || $('#ccDueDate').closest('.cc-add-bill-field').hasClass('is-autofilled')) {
      return;
    }
    request('suggest_dates', { card_id: cardId, bill_month: month }).done(function (res) {
      if (!res || !res.success) return;
      $('#ccBillDate').val(isoToDmy(res.bill_date));
      $('#ccDueDate').val(isoToDmy(res.due_date));
    });
  }

  function setModalMode(mode) {
    modalMode = mode;
    $('#ccAddBillModal').toggleClass('is-view', mode === 'view').toggleClass('is-edit', mode === 'edit');
    $('#ccAddBillModalTitle').text(mode === 'edit' ? 'Edit Monthly Bill' : (mode === 'view' ? 'View Monthly Bill' : 'Add Monthly Bill'));
    $('.cc-add-bill-sub').text(mode === 'view' ? 'Review the saved monthly bill details.' : (mode === 'edit' ? 'Update this monthly bill. Existing payments stay unchanged.' : 'Create a new monthly bill for a credit card.'));
    $('#ccSaveBillLabel').text(mode === 'edit' ? 'Update Bill' : 'Save Bill');
    $('#ccAddBillForm').find('input, select, textarea').prop('disabled', mode === 'view');
    $('#ccBillCardId').prop('disabled', false);
  }

  function txnMoney(value) {
    var amount = Number(String(value || '').replace(/[^\d.]/g, ''));
    return isFinite(amount) ? amount : 0;
  }

  function formatTxnAmount(value) {
    return '₹' + txnMoney(value).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  function txnFingerprint(row) {
    return [row.txn_date || '', String(row.description || '').toLowerCase(), row.direction || '', Number(row.amount || 0).toFixed(2)].join('|');
  }

  function txnTypeOptions(selected) {
    var types = [
      ['purchase', 'Purchase'], ['payment', 'Payment Received'], ['refund', 'Refund'],
      ['cashback', 'Cashback'], ['emi', 'EMI'], ['charges', 'Charges'], ['other', 'Other']
    ];
    return types.map(function (item) {
      return '<option value="' + item[0] + '"' + (item[0] === selected ? ' selected' : '') + '>' + item[1] + '</option>';
    }).join('');
  }

  function collectTransactions() {
    var rows = [];
    $('#ccTxnBody tr').each(function () {
      var $row = $(this);
      rows.push({
        txn_date: dmyToIso($row.find('.cc-txn-date').val()) || $row.find('.cc-txn-date').val(),
        description: $.trim($row.find('.cc-txn-desc').val() || ''),
        merchant_category: $.trim($row.find('.cc-txn-cat').val() || ''),
        txn_type: $row.find('.cc-txn-type').val() || 'other',
        direction: $row.find('.cc-txn-dir').val() || 'DR',
        amount: $row.find('.cc-txn-amt').val() || '',
        reward_points: $row.find('.cc-txn-pts').val() || '',
        cashback: $row.find('.cc-txn-cash').val() || ''
      });
    });
    return rows;
  }

  function refreshTxnSummary() {
    var opening = txnMoney($('#ccOpeningBalance').val());
    var purchases = 0, payments = 0, refunds = 0, debits = 0, credits = 0;
    collectTransactions().forEach(function (row) {
      var amount = txnMoney(row.amount);
      if (row.direction === 'CR') credits += amount; else debits += amount;
      if (row.txn_type === 'purchase') purchases += amount;
      if (row.txn_type === 'payment') payments += amount;
      if (row.txn_type === 'refund') refunds += amount;
    });
    $('#ccTxnOpen').text(formatTxnAmount(opening));
    $('#ccTxnPurchases').text(formatTxnAmount(purchases));
    $('#ccTxnPayments').text(formatTxnAmount(payments));
    $('#ccTxnRefunds').text(formatTxnAmount(refunds));
    $('#ccTxnDebits').text(formatTxnAmount(debits));
    $('#ccTxnCredits').text(formatTxnAmount(credits));
    $('#ccTxnClose').text(formatTxnAmount(opening + debits - credits));
    var count = $('#ccTxnBody tr').length;
    $('#ccTxnEmpty').toggleClass('d-none', count > 0);
  }

  function addTransactionRow(row, autofill) {
    row = row || {};
    var direction = row.direction === 'CR' ? 'CR' : 'DR';
    var html = '<tr>' +
      '<td><input type="text" class="form-control cc-txn-date" maxlength="10" placeholder="DD/MM/YYYY" value="' + escapeHtml(row.txn_date_label || isoToDmy(row.txn_date) || '') + '"></td>' +
      '<td><input type="text" class="form-control cc-txn-desc" maxlength="255" value="' + escapeHtml(row.description || '') + '"></td>' +
      '<td><input type="text" class="form-control cc-txn-cat" maxlength="120" value="' + escapeHtml(row.merchant_category || '') + '"></td>' +
      '<td><select class="form-control cc-txn-type">' + txnTypeOptions(row.txn_type || 'purchase') + '</select></td>' +
      '<td><select class="form-control cc-txn-dir ' + (direction === 'CR' ? 'is-cr' : 'is-dr') + '"><option value="DR">DR</option><option value="CR"' + (direction === 'CR' ? ' selected' : '') + '>CR</option></select></td>' +
      '<td><input type="text" class="form-control cc-txn-amt ' + (direction === 'CR' ? 'is-cr' : 'is-dr') + '" inputmode="decimal" value="' + escapeHtml(row.amount != null && row.amount !== '' ? formatInrInput(row.amount) : '') + '"></td>' +
      '<td><input type="text" class="form-control cc-txn-pts" inputmode="numeric" value="' + escapeHtml(row.reward_points != null ? row.reward_points : '') + '"></td>' +
      '<td><input type="text" class="form-control cc-txn-cash" inputmode="decimal" value="' + escapeHtml(row.cashback != null && row.cashback !== '' ? formatInrInput(row.cashback) : '') + '"></td>' +
      '<td><button type="button" class="cc-txn-del" title="Delete transaction" aria-label="Delete transaction"><i class="fas fa-trash-alt"></i></button></td>' +
      '</tr>';
    var $row = $(html);
    if (autofill) $row.addClass('is-autofilled');
    $('#ccTxnBody').append($row);
    if (modalMode === 'view') $row.find('input, select').prop('disabled', true);
    refreshTxnSummary();
  }

  function renderTransactions(rows) {
    $('#ccTxnBody').empty();
    (rows || []).forEach(function (row) { addTransactionRow(row, false); });
    refreshTxnSummary();
  }

  function importExtractedTransactions(rows) {
    var existing = {};
    collectTransactions().forEach(function (row) {
      existing[txnFingerprint({
        txn_date: row.txn_date,
        description: row.description,
        direction: row.direction,
        amount: txnMoney(row.amount)
      })] = true;
    });
    var added = 0;
    (rows || []).forEach(function (row) {
      var key = txnFingerprint(row);
      if (existing[key]) return;
      existing[key] = true;
      addTransactionRow(row, true);
      added++;
    });
    if (added > 0) {
      $('#ccTxnSection').removeClass('is-collapsed');
      $('#ccTxnToggle').text('Hide').attr('aria-expanded', 'true');
    }
    refreshTxnSummary();
  }

  function resetBillForm() {
    discardExtractToken();
    var form = document.getElementById('ccAddBillForm');
    if (form) form.reset();
    $('#ccOpeningBalance').val('');
    renderTransactions([]);
    $('#ccTxnSection').removeClass('is-collapsed');
    $('#ccTxnToggle').text('Hide').attr('aria-expanded', 'true');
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
    clearExtractUi();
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
    $('#ccOpeningBalance').val(bill.opening_balance != null ? formatInrInput(bill.opening_balance) : '');
    renderTransactions(bill.transactions || []);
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
  $('#ccAddBillModal').on('hidden.bs.modal', function () { closeCardMenu(); discardExtractToken(); resetBillForm(); });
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
  $('#ccOpeningBalance').on('input', function () { this.value = formatInrInput(this.value); refreshTxnSummary(); });
  $('#ccTxnToggle').on('click', function () {
    var collapsed = $('#ccTxnSection').toggleClass('is-collapsed').hasClass('is-collapsed');
    $(this).text(collapsed ? 'Show' : 'Hide').attr('aria-expanded', collapsed ? 'false' : 'true');
  });
  $('#ccTxnAddBtn').on('click', function () {
    if (modalMode === 'view') return;
    addTransactionRow({ txn_type: 'purchase', direction: 'DR' }, false);
  });
  $('#ccTxnBody').on('click', '.cc-txn-del', function () {
    if (modalMode === 'view') return;
    $(this).closest('tr').remove();
    refreshTxnSummary();
  });
  $('#ccTxnBody').on('input change', 'input, select', function () {
    var $row = $(this).closest('tr');
    if ($(this).hasClass('cc-txn-date')) this.value = maskDmy(this.value);
    if ($(this).hasClass('cc-txn-amt') || $(this).hasClass('cc-txn-cash')) this.value = formatInrInput(this.value);
    if ($(this).hasClass('cc-txn-pts')) this.value = String(this.value || '').replace(/\D+/g, '');
    if ($(this).hasClass('cc-txn-type')) {
      var type = $(this).val();
      if (type === 'payment' || type === 'refund' || type === 'cashback') $row.find('.cc-txn-dir').val('CR');
      if (type === 'purchase' || type === 'emi' || type === 'charges') $row.find('.cc-txn-dir').val('DR');
    }
    var direction = $row.find('.cc-txn-dir').val();
    $row.find('.cc-txn-dir, .cc-txn-amt').toggleClass('is-cr', direction === 'CR').toggleClass('is-dr', direction !== 'CR');
    refreshTxnSummary();
  });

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
    var txnRows = collectTransactions();
    for (var t = 0; t < txnRows.length; t++) {
      var txn = txnRows[t];
      var blank = !txn.txn_date && !txn.description && !txn.amount;
      if (blank) continue;
      if ((!dmyToIso(txn.txn_date) && !/^\d{4}-\d{2}-\d{2}$/.test(txn.txn_date || '')) || !txn.description || txnMoney(txn.amount) <= 0) {
        notify('warning', 'Check account summary', 'Each transaction needs a date, description and amount.');
        return;
      }
    }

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
    formData.append('opening_balance', $('#ccOpeningBalance').val() || '');
    formData.append('transactions', JSON.stringify(collectTransactions()));
    if (file) formData.append('statement', file);
    if (!file && extractToken && $('#ccBillAttachExtractedPdf').is(':checked')) {
      formData.append('extract_token', extractToken);
      formData.append('attach_extracted_pdf', '1');
    }

    saving = true;
    $('#ccSaveBillBtn').prop('disabled', true);
    $.ajax({ url: endpoint, method: 'POST', data: formData, processData: false, contentType: false, dataType: 'json' })
      .done(function (res) {
        if (!res || !res.success) {
          notify('error', 'Could not save bill', (res && res.message) || 'Could not save the monthly bill.');
          return;
        }
        refreshBills(res.bills || [], res.summary, res.cards);
        extractToken = '';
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

  function formatFileSize(bytes) {
    var size = Number(bytes || 0);
    if (size < 1024) return size + ' B';
    if (size < 1024 * 1024) return (size / 1024).toFixed(1) + ' KB';
    return (size / (1024 * 1024)).toFixed(1) + ' MB';
  }

  function extractModalOpen() {
    return $('#ccBillExtractModal').hasClass('show');
  }

  function showExtractError(message) {
    var $err = $('#ccBillExtractError');
    if (!message) {
      $err.addClass('d-none').text('');
      return;
    }
    $err.removeClass('d-none').text(message);
  }

  function setExtractLoading(on, text) {
    $('#ccBillExtractLoading').toggleClass('d-none', !on);
    if (text) $('#ccBillExtractLoadingText').text(text);
    $('#ccBillExtractRunBtn, #ccBillExtractCancel, #ccBillExtractDrop, #ccBillExtractPassword').prop('disabled', !!on);
  }

  function startLoadingMessages() {
    var messages = extractHasPdf() ? [
      'Reading PDF...',
      'Verifying document access...',
      'Processing statement pages...',
      'Extracting billing details...',
      'Filling form details...'
    ] : [
      'Reading bill document...',
      'Extracting billing details...',
      'Filling form details...'
    ];
    var idx = 0;
    setExtractLoading(true, messages[0]);
    if (loadingTimer) window.clearInterval(loadingTimer);
    loadingTimer = window.setInterval(function () {
      idx = Math.min(messages.length - 1, idx + 1);
      $('#ccBillExtractLoadingText').text(messages[idx]);
    }, 1800);
  }

  function stopLoadingMessages() {
    if (loadingTimer) {
      window.clearInterval(loadingTimer);
      loadingTimer = null;
    }
    setExtractLoading(false);
  }

  function discardExtractToken() {
    if (!extractToken) return;
    var token = extractToken;
    extractToken = '';
    extractPdfName = '';
    $.ajax({
      url: extractEndpoint,
      method: 'POST',
      dataType: 'json',
      data: { action: 'discard', csrf_token: csrf, extract_token: token }
    });
  }

  function clearExtractUi() {
    extractFiles.forEach(function (item) {
      if (item.url) URL.revokeObjectURL(item.url);
    });
    extractFiles = [];
    extractReplaceIndex = -1;
    extractPdfName = '';
    $('#ccBillExtractPreview').empty();
    $('#ccBillExtractFile').val('');
    $('#ccBillExtractConsent').prop('checked', false);
    $('#ccBillExtractPassword').val('');
    $('#ccBillExtractPasswordWrap').addClass('d-none');
    $('#ccBillExtractRunBtn').prop('disabled', true);
    showExtractError('');
    stopLoadingMessages();
    $('#ccBillMatchBanner').addClass('d-none').empty();
    $('#ccBillExtractAttachWrap').addClass('d-none');
    $('#ccBillExtractPdfName').text('');
    $('#ccBillAttachExtractedPdf').prop('checked', true);
    $('#ccAddBillModal .cc-autofill-badge').remove();
    $('#ccAddBillModal .is-autofilled').removeClass('is-autofilled is-autofill-settled');
    $('#ccBillCardCombo').removeClass('is-autofilled is-autofill-settled');
    if (autofillFadeTimer) {
      window.clearTimeout(autofillFadeTimer);
      autofillFadeTimer = null;
    }
  }

  function renderExtractPreview() {
    var html = '';
    extractFiles.forEach(function (item, index) {
      var isPdf = /\.pdf$/i.test(item.file.name) || item.file.type === 'application/pdf';
      var thumb = isPdf
        ? '<i class="fas fa-file-pdf"></i>'
        : '<img src="' + item.url + '" alt="">';
      html += '<div class="cc-bill-extract-file" data-index="' + index + '">' +
        '<div class="cc-bill-extract-thumb">' + thumb + '</div>' +
        '<div><div class="cc-bill-extract-file-name">' + escapeHtml(item.file.name || 'bill') + '</div>' +
        '<div class="cc-bill-extract-file-size">' + formatFileSize(item.file.size) + '</div></div>' +
        '<div class="cc-bill-extract-file-actions">' +
          '<button type="button" class="cc-bill-extract-replace" title="Replace" data-index="' + index + '"><i class="fas fa-sync-alt"></i></button>' +
          '<button type="button" class="cc-bill-extract-remove" title="Remove" data-index="' + index + '"><i class="fas fa-times"></i></button>' +
        '</div></div>';
    });
    $('#ccBillExtractPreview').html(html);
    $('#ccBillExtractRunBtn').prop('disabled', extractBusy || !extractFiles.length);
    syncExtractPasswordUi();
  }

  function extractHasPdf() {
    return extractFiles.some(function (item) {
      return /\.pdf$/i.test(item.file.name) || item.file.type === 'application/pdf';
    });
  }

  function syncExtractPasswordUi(forceShow) {
    var show = !!forceShow || extractHasPdf();
    $('#ccBillExtractPasswordWrap').toggleClass('d-none', !show);
    if (!show) $('#ccBillExtractPassword').val('');
  }

  function isAllowedExtractFile(file) {
    if (!file) return false;
    var name = String(file.name || '').toLowerCase();
    var type = String(file.type || '').toLowerCase();
    var okExt = /\.(png|jpe?g|webp|pdf)$/.test(name) || name === 'image.png' || name === '';
    var okType = ['image/png', 'image/jpeg', 'image/webp', 'application/pdf', ''].indexOf(type) !== -1;
    return (okExt || okType) && file.size > 0 && file.size <= 8 * 1024 * 1024;
  }

  function addExtractFiles(fileList, replaceIndex) {
    var incoming = Array.prototype.slice.call(fileList || []);
    if (!incoming.length) return;
    if (typeof replaceIndex === 'number' && replaceIndex >= 0) {
      var replacement = incoming[0];
      if (!isAllowedExtractFile(replacement)) {
        showExtractError('Use PNG, JPG, JPEG, WebP or PDF files smaller than 8 MB.');
        return;
      }
      if (extractFiles[replaceIndex] && extractFiles[replaceIndex].url) {
        URL.revokeObjectURL(extractFiles[replaceIndex].url);
      }
      extractFiles[replaceIndex] = {
        file: replacement,
        url: replacement.type.indexOf('image/') === 0 ? URL.createObjectURL(replacement) : ''
      };
      extractReplaceIndex = -1;
      showExtractError('');
      renderExtractPreview();
      return;
    }
    incoming.forEach(function (file) {
      if (extractFiles.length >= 5) return;
      if (!isAllowedExtractFile(file)) {
        showExtractError('Use PNG, JPG, JPEG, WebP or PDF files smaller than 8 MB.');
        return;
      }
      var duplicate = extractFiles.some(function (item) {
        return item.file.name === file.name && item.file.size === file.size && item.file.lastModified === file.lastModified;
      });
      if (duplicate) return;
      extractFiles.push({
        file: file,
        url: String(file.type || '').indexOf('image/') === 0 ? URL.createObjectURL(file) : ''
      });
    });
    if (extractFiles.length) showExtractError('');
    renderExtractPreview();
  }

  function fileFromClipboard(e) {
    var data = (e.originalEvent || e).clipboardData;
    if (!data) return [];
    var files = [];
    if (data.files && data.files.length) {
      files = Array.prototype.slice.call(data.files);
    } else if (data.items) {
      for (var i = 0; i < data.items.length; i++) {
        if (data.items[i].kind === 'file') {
          var pasted = data.items[i].getAsFile();
          if (pasted) files.push(pasted);
        }
      }
    }
    return files;
  }

  function fieldHasManualValue(selector) {
    var value = String($(selector).val() || '').trim();
    if (!value) return false;
    if (selector === '#ccBillMonthModal' && value === currentMonth) return false;
    return true;
  }

  function billFormHasManualValues() {
    return !!(
      String($('#ccBillCardId').val() || '') ||
      fieldHasManualValue('#ccBillMonthModal') ||
      fieldHasManualValue('#ccBillDate') ||
      fieldHasManualValue('#ccDueDate') ||
      fieldHasManualValue('#ccTotalBillAmt') ||
      fieldHasManualValue('#ccMinimumDue') ||
      fieldHasManualValue('#ccRewardPoints')
    );
  }

  function markAutofilled($field) {
    var $wrap = $field.closest('.cc-add-bill-field');
    $wrap.addClass('is-autofilled').removeClass('is-autofill-settled');
    $wrap.find('.cc-autofill-badge').remove();
    $wrap.find('label').first().append('<span class="cc-autofill-badge">Auto-filled</span>');
  }

  function scheduleAutofillFade() {
    if (autofillFadeTimer) window.clearTimeout(autofillFadeTimer);
    autofillFadeTimer = window.setTimeout(function () {
      $('#ccAddBillModal .is-autofilled').addClass('is-autofill-settled');
      $('#ccBillCardCombo.is-autofilled').addClass('is-autofill-settled');
      autofillFadeTimer = null;
    }, 6000);
  }

  function ensureMonthOption(month) {
    if (!month) return;
    if ($('#ccBillMonthModal option[value="' + month + '"]').length) return;
    var parts = String(month).split('-');
    var label = month;
    if (parts.length === 2) {
      var dt = new Date(Number(parts[0]), Number(parts[1]) - 1, 1);
      label = dt.toLocaleString('en-US', { month: 'short', year: 'numeric' });
    }
    $('#ccBillMonthModal').append($('<option></option>').val(month).text(label));
  }

  function applyExtractedCard(card) {
    if (!card) return;
    selectCard(card, false);
    $('#ccBillCardCombo').addClass('is-autofilled').removeClass('is-autofill-settled');
    markAutofilled($('#ccBillCardSearch'));
  }

  function renderMatchBanner(match) {
    var $banner = $('#ccBillMatchBanner');
    $banner.addClass('d-none').empty();
    if (!match || match.status === 'exact') return;
    if (match.status === 'multiple') {
      var html = '<strong>Multiple matching cards found.</strong> Select the correct card.';
      (match.matches || []).forEach(function (card) {
        html += '<button type="button" class="cc-bill-match-choice" data-card-id="' + card.id + '">' + escapeHtml(card.label || card.card_name) + '</button>';
      });
      $banner.removeClass('d-none').html(html);
      return;
    }
    $banner.removeClass('d-none').html('<strong>No matching card was found.</strong> Select the card manually. A new card will not be created.');
  }

  function applyExtractedData(payload) {
    var data = payload.data || {};
    if (Array.isArray(payload.cards)) cards = payload.cards.slice();
    if (data.bill_month) {
      ensureMonthOption(data.bill_month);
      $('#ccBillMonthModal').val(data.bill_month);
      markAutofilled($('#ccBillMonthModal'));
    }
    if (data.bill_date) {
      $('#ccBillDate').val(isoToDmy(data.bill_date));
      markAutofilled($('#ccBillDate'));
    }
    if (data.due_date) {
      $('#ccDueDate').val(isoToDmy(data.due_date));
      markAutofilled($('#ccDueDate'));
    }
    if (data.total_bill_amount != null) {
      $('#ccTotalBillAmt').val(formatInrInput(data.total_bill_amount));
      markAutofilled($('#ccTotalBillAmt'));
    }
    if (data.minimum_amount_due != null) {
      $('#ccMinimumDue').val(formatInrInput(data.minimum_amount_due));
      markAutofilled($('#ccMinimumDue'));
    }
    if (data.reward_points_earned != null) {
      $('#ccRewardPoints').val(String(data.reward_points_earned));
      markAutofilled($('#ccRewardPoints'));
    }
    if (data.opening_balance != null) {
      $('#ccOpeningBalance').val(formatInrInput(data.opening_balance));
      markAutofilled($('#ccOpeningBalance'));
    }
    if (Array.isArray(data.transactions) && data.transactions.length) {
      importExtractedTransactions(data.transactions);
    }
    var match = payload.match || {};
    if (match.status === 'exact' && match.selected) {
      applyExtractedCard(match.selected);
    } else {
      renderMatchBanner(match);
    }
    extractToken = String(payload.extract_token || '');
    extractPdfName = String(payload.pdf_name || '');
    if (extractToken) {
      $('#ccBillExtractAttachWrap').removeClass('d-none');
      $('#ccBillExtractPdfName').text(extractPdfName || 'Extracted statement.pdf');
      $('#ccBillAttachExtractedPdf').prop('checked', true);
    }
    scheduleAutofillFade();
  }

  function runBillExtract() {
    if (extractBusy || !extractFiles.length) return;
    if (!$('#ccBillExtractConsent').is(':checked')) {
      showExtractError('Confirm external AI processing before extracting bill details.');
      return;
    }
    var start = function () {
      extractBusy = true;
      showExtractError('');
      var pdfPassword = $('#ccBillExtractPassword').val() || '';
      startLoadingMessages();
      var fd = new FormData();
      fd.append('action', 'extract');
      fd.append('csrf_token', csrf);
      if (extractHasPdf()) {
        fd.append('pdf_password', pdfPassword);
      }
      extractFiles.forEach(function (item) {
        fd.append('bills[]', item.file, item.file.name || 'bill.png');
      });
      $.ajax({
        url: extractEndpoint,
        method: 'POST',
        data: fd,
        processData: false,
        contentType: false,
        dataType: 'json',
        timeout: 180000
      }).done(function (res) {
        stopLoadingMessages();
        extractBusy = false;
        if (!res || !res.success) {
          if (res && res.needs_password) syncExtractPasswordUi(true);
          showExtractError((res && res.message) || 'The bill could not be read.');
          renderExtractPreview();
          if (res && res.needs_password) $('#ccBillExtractPassword').trigger('focus');
          return;
        }
        applyExtractedData(res);
        $('#ccBillExtractPassword').val('');
        $('#ccBillExtractModal').modal('hide');
        notify(res.partial ? 'warning' : 'success', res.partial ? 'Review extracted details' : 'Bill details extracted', res.message);
      }).fail(function (xhr, textStatus) {
        stopLoadingMessages();
        extractBusy = false;
        var msg = 'The bill could not be read.';
        if (textStatus === 'timeout') msg = 'Document processing timed out.';
        else if (xhr && xhr.responseJSON && xhr.responseJSON.message) msg = xhr.responseJSON.message;
        else if (xhr && xhr.status === 401) msg = 'Session expired. Please sign in again.';
        else if (xhr && xhr.status === 413) msg = 'The file is too large for the server.';
        showExtractError(msg);
        renderExtractPreview();
      });
    };

    if (billFormHasManualValues()) {
      confirmAction('Overwrite entered values?', 'Some bill fields already have values. Extracted details will replace them.', 'Overwrite').then(function (result) {
        if (result && (result.isConfirmed || result.value === true)) start();
      });
      return;
    }
    start();
  }

  function bindExtractUi() {
    if (extractBound) return;
    extractBound = true;

    $('#ccBillExtractOpenBtn').on('click', function () {
      if (modalMode !== 'add') return;
      if (!ocrAvailable) {
        notify('error', 'AI reading unavailable', 'Configure the Gemini key used by quotation document upload.');
        return;
      }
      extractFiles.forEach(function (item) {
        if (item.url) URL.revokeObjectURL(item.url);
      });
      extractFiles = [];
      renderExtractPreview();
      showExtractError('');
      $('#ccBillExtractConsent').prop('checked', false);
      $('#ccBillExtractModal').modal('show');
    });
    $('#ccBillExtractModal').on('shown.bs.modal', function () {
      $('.modal-backdrop').last().css('z-index', 1060);
    }).on('hidden.bs.modal', function () {
      stopLoadingMessages();
      extractBusy = false;
      extractFiles.forEach(function (item) {
        if (item.url) URL.revokeObjectURL(item.url);
      });
      extractFiles = [];
      renderExtractPreview();
      if ($('#ccAddBillModal').hasClass('show')) {
        $('body').addClass('modal-open');
      }
    });
    $('#ccBillExtractDrop').on('click', function () {
      extractReplaceIndex = -1;
      $('#ccBillExtractFile').trigger('click');
    }).on('keydown', function (e) {
      if (e.key === 'Enter' || e.key === ' ') {
        e.preventDefault();
        $('#ccBillExtractFile').trigger('click');
      }
    }).on('dragenter dragover', function (e) {
      e.preventDefault();
      e.stopPropagation();
      $(this).addClass('is-drag');
    }).on('dragleave drop', function (e) {
      e.preventDefault();
      e.stopPropagation();
      $(this).removeClass('is-drag');
      if (e.type === 'drop') {
        var dt = e.originalEvent && e.originalEvent.dataTransfer;
        addExtractFiles(dt && dt.files);
      }
    });
    $('#ccBillExtractFile').on('change', function () {
      addExtractFiles(this.files, extractReplaceIndex);
      this.value = '';
    });
    $('#ccBillExtractPreview').on('click', '.cc-bill-extract-remove', function () {
      var index = parseInt($(this).attr('data-index'), 10);
      if (extractFiles[index] && extractFiles[index].url) URL.revokeObjectURL(extractFiles[index].url);
      extractFiles.splice(index, 1);
      renderExtractPreview();
    }).on('click', '.cc-bill-extract-replace', function () {
      extractReplaceIndex = parseInt($(this).attr('data-index'), 10);
      $('#ccBillExtractFile').trigger('click');
    });
    $('#ccBillExtractRunBtn').on('click', runBillExtract);
    $('#ccBillExtractPassword').on('keydown', function (e) {
      if (e.key === 'Enter') {
        e.preventDefault();
        runBillExtract();
      }
    });
    $(document).on('paste.ccBillExtract', function (e) {
      if (!extractModalOpen()) return;
      var files = fileFromClipboard(e);
      if (!files.length) return;
      e.preventDefault();
      addExtractFiles(files);
    });
    $('#ccBillMatchBanner').on('click', '.cc-bill-match-choice', function () {
      var card = findCard($(this).data('card-id'));
      if (!card) return;
      applyExtractedCard(card);
      $('#ccBillMatchBanner').addClass('d-none').empty();
    });
    $('#ccAddBillForm').on('input change', 'input, select, textarea', function () {
      var $field = $(this);
      $field.closest('.cc-add-bill-field').removeClass('is-autofilled is-autofill-settled').find('.cc-autofill-badge').remove();
      if ($field.is('#ccBillCardSearch')) $('#ccBillCardCombo').removeClass('is-autofilled is-autofill-settled');
    });
    $('#ccBillStatement').on('change', function () {
      if (this.files && this.files[0]) {
        $('#ccBillAttachExtractedPdf').prop('checked', false);
      }
    });
  }

  bindExtractUi();
  applyFilters();
})(jQuery);
</script>
JS;

$ccPageTitle = 'Monthly Bill Entry';
$ccBodyClass = 'cc-bill-entry-page';
include __DIR__ . '/_layout.php';
