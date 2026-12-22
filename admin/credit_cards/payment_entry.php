<?php
/**
 * Payment Entry — record external credit card bill payments.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['role']) || (string) $_SESSION['role'] !== '1') {
    header('Location: ../index.php');
    exit;
}
require_once __DIR__ . '/../connection.php';
require_once __DIR__ . '/includes/credit_card_payments_db.php';

ccEnsureCreditCardTables($conn);
$ccCsrf = ccCsrfToken();
$cardOptions = ccPaymentCardOptions($conn);
$modes = ccPaymentModes();
$accounts = ccPaidFromAccountSuggestions($conn);
$preselectBillId = (int) ($_GET['bill_id'] ?? 0);
$preselectCardId = (int) ($_GET['card_id'] ?? 0);
$preselectBill = $preselectBillId > 0 ? ccFindBill($conn, $preselectBillId) : null;
if ($preselectBill && $preselectCardId <= 0) {
    $preselectCardId = (int) $preselectBill['card_id'];
}
if ($preselectBill && $preselectCardId > 0 && !ccBillBelongsToCard($conn, $preselectBill, $preselectCardId)) {
    $preselectBill = null;
    $preselectBillId = 0;
}
$outstandingBills = $preselectCardId > 0 ? ccFetchOutstandingBills($conn, $preselectCardId, $preselectBillId) : [];
$billSnapshot = $preselectBillId > 0 ? ccPaymentBillSnapshot($conn, $preselectBillId) : null;
$billPayments = $preselectBillId > 0 ? ccFetchBillPayments($conn, $preselectBillId) : [];
$todayLabel = date('d/m/Y');

ob_start();
?>
<div class="cc-pay-page">
    <div class="cc-pay-head">
        <div class="cc-pay-head-left">
            <a href="credit_cards/bill_entry.php" class="cc-pay-back" title="Back" aria-label="Back">
                <i class="fas fa-arrow-left"></i>
            </a>
            <div>
                <h1 class="cc-pay-title">Payment Entry</h1>
                <nav class="cc-pay-crumb" aria-label="Breadcrumb">
                    <a href="credit_cards/dashboard.php">Dashboard</a>
                    <span class="sep">›</span>
                    <a href="credit_cards/payments.php">Payments</a>
                    <span class="sep">›</span>
                    <span class="current">Payment Entry</span>
                </nav>
            </div>
        </div>
        <div class="cc-pay-head-actions">
            <a href="credit_cards/dashboard.php" class="btn cc-pay-history-link" data-mz-tab-title="Dashboard">
                <i class="fas fa-tachometer-alt mr-1"></i>Back to Dashboard
            </a>
            <a href="credit_cards/payment_history.php" class="btn cc-pay-history-link">
                <i class="fas fa-history mr-1"></i>Payment History
            </a>
        </div>
    </div>

    <div class="cc-pay-panel">
        <form id="ccPaymentForm" autocomplete="off" onsubmit="return false;" enctype="multipart/form-data">
            <input type="hidden" id="ccPayCardId" name="card_id" value="<?= (int) $preselectCardId ?>">
            <input type="hidden" id="ccPayIdempotency" name="idempotency_key" value="">

            <div class="cc-pay-section">
                <div class="cc-pay-section-head">
                    <i class="fas fa-credit-card"></i>
                    <span>Card &amp; Bill</span>
                </div>
                <div class="cc-pay-grid">
                    <div class="cc-pay-field">
                        <label for="ccPayCardSearch">Select Credit Card <span class="req">*</span></label>
                        <div class="cc-pay-card-combo" id="ccPayCardCombo">
                            <div class="cc-pay-input has-card">
                                <span class="cc-pay-mini-card" id="ccPayCardTone" aria-hidden="true"></span>
                                <input type="text" class="form-control" id="ccPayCardSearch" placeholder="Search card, bank or last 4 digits" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="ccPayCardMenu">
                                <i class="fas fa-chevron-down caret"></i>
                            </div>
                            <div class="cc-pay-card-menu" id="ccPayCardMenu" hidden></div>
                        </div>
                    </div>
                    <div class="cc-pay-field">
                        <label for="ccPayBillId">Select Monthly Bill <span class="req">*</span></label>
                        <div class="cc-pay-input is-select">
                            <i class="far fa-calendar-alt"></i>
                            <select class="form-control" id="ccPayBillId" name="bill_id">
                                <option value="">Select an outstanding bill</option>
                                <?php foreach ($outstandingBills as $billOption): ?>
                                    <option value="<?= (int) $billOption['id'] ?>"<?= (int) $billOption['id'] === $preselectBillId ? ' selected' : '' ?>><?= htmlspecialchars($billOption['label'], ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                            <i class="fas fa-chevron-down caret"></i>
                        </div>
                    </div>
                </div>
            </div>

            <div class="cc-pay-amounts" id="ccPayAmountStrip">
                <div class="cc-pay-amount-card">
                    <span>Total Bill Amount</span>
                    <strong id="ccPayTotalAmount">₹0</strong>
                </div>
                <div class="cc-pay-amount-card">
                    <span>Previously Paid Amount</span>
                    <strong id="ccPayPaidAmount">₹0</strong>
                </div>
                <div class="cc-pay-amount-card is-pending">
                    <span>Pending Amount</span>
                    <strong id="ccPayPendingAmount">₹0</strong>
                </div>
                <div class="cc-pay-amount-card is-remain">
                    <span>Remaining Balance</span>
                    <strong id="ccPayRemainingAmount">₹0</strong>
                </div>
            </div>
            <p class="cc-pay-status-note" id="ccPayStatusNote">Select a card and monthly bill to load the outstanding amounts.</p>

            <div class="cc-pay-section">
                <div class="cc-pay-section-head">
                    <i class="fas fa-rupee-sign"></i>
                    <span>Payment Details</span>
                </div>
                <div class="cc-pay-grid">
                    <div class="cc-pay-field">
                        <label for="ccPayAmount">Payment Amount <span class="req">*</span></label>
                        <div class="cc-pay-input">
                            <span class="cc-rupee is-red">₹</span>
                            <input type="text" class="form-control" id="ccPayAmount" name="payment_amount" inputmode="decimal" placeholder="e.g. 25,000">
                        </div>
                    </div>
                    <div class="cc-pay-field">
                        <label for="ccPayDate">Payment Date <span class="req">*</span></label>
                        <div class="cc-pay-input">
                            <i class="far fa-calendar"></i>
                            <input type="text" class="form-control" id="ccPayDate" name="payment_date" placeholder="DD/MM/YYYY" maxlength="10" value="<?= htmlspecialchars($todayLabel, ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                    </div>
                    <div class="cc-pay-field">
                        <label for="ccPayMode">Payment Mode <span class="req">*</span></label>
                        <div class="cc-pay-input is-select">
                            <i class="fas fa-exchange-alt"></i>
                            <select class="form-control" id="ccPayMode" name="payment_mode">
                                <option value="">Select payment mode</option>
                                <?php foreach ($modes as $modeKey => $modeLabel): ?>
                                    <option value="<?= htmlspecialchars($modeKey, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($modeLabel, ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                            <i class="fas fa-chevron-down caret"></i>
                        </div>
                    </div>
                    <div class="cc-pay-field">
                        <label for="ccPayAccount">Paid From Account <span class="req">*</span></label>
                        <div class="cc-pay-input">
                            <i class="fas fa-university"></i>
                            <input type="text" class="form-control" id="ccPayAccount" name="paid_from_account" list="ccPayAccountList" maxlength="120" placeholder="e.g. HDFC Current 4821">
                            <datalist id="ccPayAccountList">
                                <?php foreach ($accounts as $account): ?>
                                    <option value="<?= htmlspecialchars($account, ENT_QUOTES, 'UTF-8') ?>"></option>
                                <?php endforeach; ?>
                            </datalist>
                        </div>
                    </div>
                    <div class="cc-pay-field">
                        <label for="ccPayReference">Transaction Reference <span class="req">*</span></label>
                        <div class="cc-pay-input">
                            <i class="fas fa-hashtag"></i>
                            <input type="text" class="form-control" id="ccPayReference" name="reference_no" maxlength="80" placeholder="UTR / cheque / reference no.">
                        </div>
                    </div>
                    <div class="cc-pay-field">
                        <label for="ccPayReceipt">Upload Payment Receipt <span class="opt">(Optional)</span></label>
                        <div class="cc-pay-input">
                            <i class="fas fa-paperclip"></i>
                            <input type="file" class="form-control cc-pay-file" id="ccPayReceipt" name="receipt" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png">
                        </div>
                    </div>
                    <div class="cc-pay-field cc-pay-field-full">
                        <label for="ccPayRemarks">Remarks <span class="opt">(Optional)</span></label>
                        <div class="cc-pay-input is-textarea">
                            <i class="far fa-file-alt"></i>
                            <textarea class="form-control" id="ccPayRemarks" name="remarks" rows="3" maxlength="500" placeholder="Add a note for this payment"></textarea>
                        </div>
                    </div>
                </div>
            </div>

            <div class="cc-pay-footer">
                <button type="button" class="btn cc-pay-reset" id="ccPayResetBtn">
                    <i class="fas fa-undo"></i> Reset
                </button>
                <button type="submit" class="btn cc-pay-save" id="ccPaySaveBtn">
                    <i class="fas fa-save"></i> Save Payment
                </button>
            </div>
        </form>
    </div>

    <div class="cc-pay-panel cc-pay-records">
        <div class="cc-pay-records-head">
            <h2>Payment Records</h2>
            <p>Confirmed payments allocated to the selected monthly bill.</p>
        </div>
        <div class="cc-pay-table-wrap" id="ccPayRecordsWrap">
            <table class="cc-pay-table">
                <thead>
                    <tr>
                        <th>Payment Date</th>
                        <th>Amount</th>
                        <th>Mode</th>
                        <th>Paid From</th>
                        <th>Reference</th>
                        <th>Receipt</th>
                    </tr>
                </thead>
                <tbody id="ccPayRecordsBody">
                    <?php if (!$billPayments): ?>
                        <tr class="cc-pay-empty-row"><td colspan="6">No payments recorded for this bill yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($billPayments as $payment): ?>
                            <tr>
                                <td><?= htmlspecialchars($payment['payment_date_label'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($payment['amount_label'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($payment['payment_method_label'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($payment['paid_from_account'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($payment['reference_no'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td>
                                    <?php if (!empty($payment['has_receipt'])): ?>
                                        <a href="credit_cards/ajax/payments.php?action=receipt&amp;id=<?= (int) $payment['id'] ?>">Download</a>
                                    <?php else: ?>
                                        —
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php
$ccBodyHtml = ob_get_clean();

$ccExtraHead = '<link rel="stylesheet" href="plugins/sweetalert2/sweetalert2.min.css">' . <<<'CSS'
<style>
.cc-pay-page { --cc-red:#e11d2e; --cc-border:#e7ebf1; --cc-text:#0f172a; --cc-muted:#64748b; padding:.35rem 0 1.5rem; }
.cc-pay-head { display:flex; align-items:flex-start; justify-content:space-between; gap:1rem; flex-wrap:wrap; margin-bottom:1rem; }
.cc-pay-head-actions { display:flex; align-items:center; gap:.5rem; flex-wrap:wrap; }
.cc-pay-head-left { display:flex; align-items:flex-start; gap:.75rem; min-width:0; }
.cc-pay-back { width:36px; height:36px; border-radius:8px; border:1px solid #e2e8f0; background:#fff; color:#475569; display:inline-flex; align-items:center; justify-content:center; flex:0 0 36px; margin-top:.15rem; text-decoration:none; box-shadow:0 1px 2px rgba(15,23,42,.04); }
.cc-pay-back:hover { background:#f8fafc; color:#0f172a; }
.cc-pay-title { margin:0; font-size:1.45rem; font-weight:750; color:var(--cc-text); line-height:1.2; }
.cc-pay-crumb { margin-top:.3rem; font-size:.8rem; color:var(--cc-muted); display:flex; flex-wrap:wrap; align-items:center; gap:.3rem; }
.cc-pay-crumb a { color:var(--cc-muted); text-decoration:none; }
.cc-pay-crumb a:hover { color:#2563eb; }
.cc-pay-crumb .sep { color:#94a3b8; }
.cc-pay-crumb .current { color:#334155; font-weight:600; }
.cc-pay-history-link { background:#fff; border:1px solid #e2e8f0; color:#334155; border-radius:10px; font-weight:650; font-size:.88rem; padding:.55rem 1.05rem; }
.cc-pay-history-link:hover { background:#f8fafc; color:#0f172a; }
.cc-pay-panel { background:#fff; border:1px solid var(--cc-border); border-radius:14px; box-shadow:0 1px 2px rgba(15,23,42,.04); padding:1.1rem 1.2rem 1.2rem; margin-bottom:1rem; }
.cc-pay-section { margin-bottom:1rem; }
.cc-pay-section-head { display:flex; align-items:center; gap:.5rem; background:#fff1f2; color:#e11d2e; border-radius:10px; padding:.55rem .75rem; font-size:.88rem; font-weight:750; margin-bottom:.85rem; }
.cc-pay-grid { display:grid; grid-template-columns:1fr 1fr; gap:.85rem .9rem; }
.cc-pay-field-full { grid-column:1 / -1; }
.cc-pay-field > label { display:block; margin:0 0 .35rem; color:#334155; font-size:.8rem; font-weight:650; }
.cc-pay-field .req { color:#e11d2e; }
.cc-pay-field .opt { color:#94a3b8; font-weight:550; }
.cc-pay-input { position:relative; display:flex; align-items:center; }
.cc-pay-input > i:first-child, .cc-pay-input .cc-rupee { position:absolute; left:.85rem; top:50%; transform:translateY(-50%); color:#94a3b8; font-size:.85rem; z-index:1; pointer-events:none; }
.cc-pay-input .cc-rupee { font-weight:700; font-style:normal; font-size:.95rem; }
.cc-pay-input .cc-rupee.is-red { color:#e11d2e; }
.cc-pay-input .form-control { height:42px; border:1px solid #e2e8f0; border-radius:10px; padding:0 2.1rem 0 2.35rem; font-size:.9rem; color:#0f172a; background:#fff; box-shadow:none; }
.cc-pay-input .form-control:focus { border-color:#fda4af; box-shadow:0 0 0 3px rgba(225,29,46,.12); }
.cc-pay-input .form-control[readonly], .cc-pay-input .form-control:disabled { background:#f8fafc; }
.cc-pay-input.is-select .form-control { appearance:none; -webkit-appearance:none; cursor:pointer; }
.cc-pay-input .caret { position:absolute; right:.85rem; top:50%; transform:translateY(-50%); color:#94a3b8; font-size:.7rem; pointer-events:none; }
.cc-pay-input.has-card .form-control { padding-left:2.7rem; }
.cc-pay-mini-card { position:absolute; left:.7rem; top:50%; transform:translateY(-50%); width:28px; height:18px; border-radius:4px; z-index:1; background:linear-gradient(135deg,#1f2937,#111827); box-shadow:0 1px 3px rgba(15,23,42,.2); pointer-events:none; }
.cc-pay-mini-card.tone-regalia { background:linear-gradient(135deg,#1f2937,#111827); }
.cc-pay-mini-card.tone-sbi { background:linear-gradient(135deg,#2563eb,#1d4ed8); }
.cc-pay-mini-card.tone-amazon { background:linear-gradient(135deg,#f97316,#ea580c); }
.cc-pay-mini-card.tone-axis { background:linear-gradient(135deg,#7c3aed,#5b21b6); }
.cc-pay-mini-card.tone-default { background:linear-gradient(135deg,#e11d2e,#9f1239); }
.cc-pay-input.is-textarea { align-items:flex-start; }
.cc-pay-input.is-textarea > i { top:.95rem; transform:none; }
.cc-pay-input.is-textarea .form-control { height:auto; min-height:88px; padding:.75rem .95rem .75rem 2.35rem; resize:vertical; line-height:1.45; }
.cc-pay-file { padding-top:.45rem; }
.cc-pay-card-combo { position:relative; }
.cc-pay-card-menu { position:absolute; left:0; right:0; top:calc(100% + 4px); z-index:20; max-height:220px; overflow:auto; background:#fff; border:1px solid #e2e8f0; border-radius:10px; box-shadow:0 12px 28px rgba(15,23,42,.14); }
.cc-pay-card-option, .cc-pay-card-empty { display:block; width:100%; border:0; background:#fff; text-align:left; padding:.55rem .8rem; font-size:.86rem; color:#0f172a; cursor:pointer; }
.cc-pay-card-option:hover, .cc-pay-card-option.is-active { background:#fff1f2; }
.cc-pay-card-empty { color:#64748b; cursor:default; }
.cc-pay-amounts { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:.7rem; margin:0 0 .55rem; }
.cc-pay-amount-card { background:#f8fafc; border:1px solid #e7ebf1; border-radius:12px; padding:.8rem .9rem; }
.cc-pay-amount-card span { display:block; font-size:.72rem; font-weight:650; color:#64748b; text-transform:uppercase; letter-spacing:.03em; margin-bottom:.2rem; }
.cc-pay-amount-card strong { font-size:1.05rem; color:#0f172a; }
.cc-pay-amount-card.is-pending strong { color:#ea580c; }
.cc-pay-amount-card.is-remain strong { color:#0f766e; }
.cc-pay-status-note { margin:0 0 1rem; color:#64748b; font-size:.84rem; }
.cc-pay-footer { display:flex; justify-content:flex-end; gap:.65rem; padding-top:.35rem; }
.cc-pay-reset, .cc-pay-save { min-width:120px; height:42px; border-radius:10px; font-weight:700; font-size:.88rem; display:inline-flex; align-items:center; justify-content:center; gap:.4rem; }
.cc-pay-reset { border:1px solid #e2e8f0; background:#fff; color:#334155; }
.cc-pay-save { border:1px solid #e11d2e; background:#e11d2e; color:#fff; box-shadow:0 8px 18px rgba(225,29,46,.25); }
.cc-pay-save:hover { background:#c81a28; border-color:#c81a28; color:#fff; }
.cc-pay-save:disabled { opacity:.65; cursor:not-allowed; }
.cc-pay-records-head h2 { margin:0; font-size:1.05rem; font-weight:750; color:#0f172a; }
.cc-pay-records-head p { margin:.25rem 0 .85rem; color:#64748b; font-size:.84rem; }
.cc-pay-table-wrap { overflow:auto; }
.cc-pay-table { width:100%; border-collapse:collapse; min-width:720px; }
.cc-pay-table th { background:#fff1f2; color:#0f172a; font-size:.74rem; font-weight:750; text-align:left; padding:.75rem .8rem; border-bottom:1px solid #fecaca; text-transform:uppercase; letter-spacing:.03em; }
.cc-pay-table td { padding:.75rem .8rem; border-bottom:1px solid #f1f5f9; color:#1e293b; font-size:.86rem; }
.cc-pay-empty-row td { text-align:center; color:#64748b; }
@media (max-width:991.98px) { .cc-pay-amounts { grid-template-columns:repeat(2,minmax(0,1fr)); } }
@media (max-width:767.98px) { .cc-pay-grid, .cc-pay-amounts { grid-template-columns:1fr; } .cc-pay-footer { flex-direction:column-reverse; } .cc-pay-reset, .cc-pay-save { width:100%; } }
</style>
CSS;

$ccExtraFooter = '<script src="plugins/sweetalert2/sweetalert2.min.js"></script>' . "\n"
    . '<script>window.CC_PAY_BOOT = ' . json_encode([
        'csrf' => $ccCsrf,
        'cards' => $cardOptions,
        'bills' => $outstandingBills,
        'bill' => $billSnapshot,
        'payments' => $billPayments,
        'accounts' => $accounts,
        'card_id' => $preselectCardId,
        'bill_id' => $preselectBillId,
        'today_label' => $todayLabel,
        'endpoint' => 'credit_cards/ajax/payments.php',
    ], JSON_UNESCAPED_UNICODE) . ';</script>' . "\n" . <<<'JS'
<script>
(function ($) {
  var boot = window.CC_PAY_BOOT || {};
  var cards = Array.isArray(boot.cards) ? boot.cards.slice() : [];
  var bills = Array.isArray(boot.bills) ? boot.bills.slice() : [];
  var csrf = String(boot.csrf || '');
  var endpoint = String(boot.endpoint || 'credit_cards/ajax/payments.php');
  var todayLabel = String(boot.today_label || '');
  var selectedBill = boot.bill || null;
  var saving = false;
  var cardHighlight = -1;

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

  function formatInrInput(value) {
    var raw = String(value || '').replace(/[^\d.]/g, '');
    var parts = raw.split('.');
    var whole = parts[0] || '';
    var dec = parts.length > 1 ? parts.slice(1).join('').slice(0, 2) : '';
    if (!whole && !dec) return '';
    var grouped = whole ? Number(whole).toLocaleString('en-IN') : '0';
    return parts.length > 1 ? grouped + '.' + dec : grouped;
  }

  function formatInrLabel(amount) {
    var value = Number(amount || 0);
    var negative = value < 0;
    value = Math.abs(value);
    var fixed = value.toFixed(2);
    var parts = fixed.split('.');
    var intPart = parts[0];
    var last3 = intPart.slice(-3);
    var rest = intPart.slice(0, -3);
    if (rest) rest = rest.replace(/\B(?=(\d{2})+(?!\d))/g, ',');
    var label = '₹' + (rest ? rest + ',' + last3 : last3);
    if (parts[1] !== '00') label += '.' + parts[1];
    return (negative ? '-' : '') + label;
  }

  function parseMoney(value) {
    var raw = String(value || '').replace(/[₹,\s]/g, '');
    if (!raw || !/^\d+(\.\d{1,2})?$/.test(raw)) return null;
    return Math.round(Number(raw) * 100) / 100;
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

  function newIdempotencyKey() {
    var bytes = new Uint8Array(16);
    if (window.crypto && window.crypto.getRandomValues) window.crypto.getRandomValues(bytes);
    else for (var i = 0; i < bytes.length; i++) bytes[i] = Math.floor(Math.random() * 256);
    return Array.prototype.map.call(bytes, function (b) { return ('0' + b.toString(16)).slice(-2); }).join('');
  }

  function findCard(id) {
    id = Number(id || 0);
    for (var i = 0; i < cards.length; i++) if (Number(cards[i].id) === id) return cards[i];
    return null;
  }

  function findBill(id) {
    id = Number(id || 0);
    for (var i = 0; i < bills.length; i++) if (Number(bills[i].id) === id) return bills[i];
    if (selectedBill && Number(selectedBill.id) === id) return selectedBill;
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

  function closeCardMenu() {
    $('#ccPayCardMenu').attr('hidden', true).empty();
    $('#ccPayCardSearch').attr('aria-expanded', 'false');
    cardHighlight = -1;
  }

  function renderCardMenu() {
    var query = String($('#ccPayCardSearch').val() || '').trim().toLowerCase();
    var matches = cards.filter(function (card) {
      var hay = String((card.label || '') + ' ' + (card.card_name || '') + ' ' + (card.bank_name || '') + ' ' + (card.last4 || '')).toLowerCase();
      return !query || hay.indexOf(query) !== -1;
    });
    var html = '';
    matches.forEach(function (card, index) {
      html += '<button type="button" class="cc-pay-card-option' + (index === cardHighlight ? ' is-active' : '') + '" data-card-id="' + card.id + '">' + escapeHtml(card.label) + '</button>';
    });
    if (!matches.length) html = '<div class="cc-pay-card-empty">No matching cards</div>';
    $('#ccPayCardMenu').html(html).removeAttr('hidden');
    $('#ccPayCardSearch').attr('aria-expanded', 'true');
  }

  function renderBillOptions(selectedId) {
    var html = '<option value="">Select an outstanding bill</option>';
    bills.forEach(function (bill) {
      html += '<option value="' + bill.id + '"' + (Number(selectedId) === Number(bill.id) ? ' selected' : '') + '>' + escapeHtml(bill.label) + '</option>';
    });
    $('#ccPayBillId').html(html);
  }

  function renderPayments(payments) {
    var rows = Array.isArray(payments) ? payments : [];
    if (!rows.length) {
      $('#ccPayRecordsBody').html('<tr class="cc-pay-empty-row"><td colspan="6">No payments recorded for this bill yet.</td></tr>');
      return;
    }
    var html = '';
    rows.forEach(function (payment) {
      var receipt = payment.has_receipt
        ? '<a href="' + endpoint + '?action=receipt&id=' + payment.id + '">Download</a>'
        : '—';
      html += '<tr>' +
        '<td>' + escapeHtml(payment.payment_date_label) + '</td>' +
        '<td>' + escapeHtml(payment.amount_label) + '</td>' +
        '<td>' + escapeHtml(payment.payment_method_label) + '</td>' +
        '<td>' + escapeHtml(payment.paid_from_account) + '</td>' +
        '<td>' + escapeHtml(payment.reference_no) + '</td>' +
        '<td>' + receipt + '</td>' +
      '</tr>';
    });
    $('#ccPayRecordsBody').html(html);
  }

  function updateRemaining() {
    var pending = selectedBill ? Number(selectedBill.pending_amount || 0) : 0;
    var payment = parseMoney($('#ccPayAmount').val());
    var remaining = pending;
    if (payment !== null) remaining = Math.round((pending - payment) * 100) / 100;
    $('#ccPayRemainingAmount').text(formatInrLabel(remaining));
  }

  function applyBill(bill, payments) {
    selectedBill = bill || null;
    if (!selectedBill) {
      $('#ccPayTotalAmount, #ccPayPaidAmount, #ccPayPendingAmount, #ccPayRemainingAmount').text('₹0');
      $('#ccPayStatusNote').text('Select a card and monthly bill to load the outstanding amounts.');
      $('#ccPaySaveBtn').prop('disabled', false);
      renderPayments([]);
      return;
    }
    $('#ccPayTotalAmount').text(selectedBill.statement_amount_label || formatInrLabel(selectedBill.statement_amount));
    $('#ccPayPaidAmount').text(selectedBill.paid_amount_label || formatInrLabel(selectedBill.paid_amount));
    $('#ccPayPendingAmount').text(selectedBill.pending_amount_label || formatInrLabel(selectedBill.pending_amount));
    var note = selectedBill.bill_month_label + ' · Due ' + selectedBill.due_date_label + ' · ' + selectedBill.status_label;
    if (selectedBill.is_overdue) note += ' · Overdue';
    if (Number(selectedBill.pending_amount || 0) <= 0) {
      note += '. This bill is fully settled.';
      $('#ccPaySaveBtn').prop('disabled', true);
    } else {
      $('#ccPaySaveBtn').prop('disabled', false);
    }
    $('#ccPayStatusNote').text(note);
    updateRemaining();
    renderPayments(payments || []);
  }

  function selectCard(card, billId) {
    if (!card) return;
    $('#ccPayCardId').val(card.id);
    $('#ccPayCardSearch').val(card.label);
    $('#ccPayCardTone').attr('class', 'cc-pay-mini-card tone-' + (card.card_tone || 'default'));
    closeCardMenu();
    request('bills', { card_id: card.id }).done(function (res) {
      if (!res || !res.success) {
        notify('error', 'Unable to load bills', (res && res.message) || 'Could not load outstanding bills.');
        return;
      }
      bills = Array.isArray(res.bills) ? res.bills.slice() : [];
      var keepId = billId || 0;
      if (keepId && !findBill(keepId)) {
        request('bill', { bill_id: keepId, card_id: card.id }).done(function (billRes) {
          if (billRes && billRes.success && billRes.bill) {
            bills.unshift(billRes.bill);
            renderBillOptions(keepId);
            applyBill(billRes.bill, billRes.payments || []);
          } else {
            renderBillOptions(0);
            applyBill(null, []);
          }
        });
        return;
      }
      renderBillOptions(keepId);
      if (keepId) loadBill(keepId);
      else applyBill(null, []);
    }).fail(function (xhr) {
      notify('error', 'Unable to load bills', (xhr.responseJSON && xhr.responseJSON.message) || 'Could not load outstanding bills.');
    });
  }

  function loadBill(billId) {
    var cardId = parseInt($('#ccPayCardId').val(), 10) || 0;
    if (!billId) {
      applyBill(null, []);
      return;
    }
    request('bill', { bill_id: billId, card_id: cardId }).done(function (res) {
      if (!res || !res.success || !res.bill) {
        notify('error', 'Unable to load bill', (res && res.message) || 'Bill not found.');
        return;
      }
      selectedBill = res.bill;
      applyBill(res.bill, res.payments || []);
    }).fail(function (xhr) {
      notify('error', 'Unable to load bill', (xhr.responseJSON && xhr.responseJSON.message) || 'Could not load the bill.');
    });
  }

  function resetPaymentFields() {
    $('#ccPayAmount').val('');
    $('#ccPayDate').val(todayLabel);
    $('#ccPayMode').val('');
    $('#ccPayReference').val('');
    $('#ccPayRemarks').val('');
    $('#ccPayReceipt').val('');
    $('#ccPayIdempotency').val(newIdempotencyKey());
    updateRemaining();
  }

  $('#ccPayCardSearch').on('focus input', function () {
    $('#ccPayCardId').val('');
    cardHighlight = -1;
    renderCardMenu();
  });
  $('#ccPayCardMenu').on('mousedown', '.cc-pay-card-option', function (e) {
    e.preventDefault();
    selectCard(findCard($(this).data('card-id')), 0);
  });
  $(document).on('mousedown', function (e) {
    if (!$(e.target).closest('#ccPayCardCombo').length) closeCardMenu();
  });
  $('#ccPayBillId').on('change', function () { loadBill(parseInt(this.value, 10) || 0); });
  $('#ccPayAmount').on('input', function () {
    this.value = formatInrInput(this.value);
    updateRemaining();
  });
  $('#ccPayDate').on('input', function () { this.value = maskDmy(this.value); });
  $('#ccPayResetBtn').on('click', function () {
    resetPaymentFields();
    applyBill(selectedBill, null);
    if (selectedBill) loadBill(selectedBill.id);
  });

  $('#ccPaymentForm').on('submit', function (e) {
    e.preventDefault();
    if (saving) return;
    var cardId = parseInt($('#ccPayCardId').val(), 10) || 0;
    var billId = parseInt($('#ccPayBillId').val(), 10) || 0;
    if (!cardId) { notify('warning', 'Check payment details', 'Please select a credit card.'); return; }
    if (!billId) { notify('warning', 'Check payment details', 'Please select a monthly bill.'); return; }
    var amount = parseMoney($('#ccPayAmount').val());
    if (amount === null || amount <= 0) { notify('warning', 'Check payment details', 'Enter a payment amount greater than zero.'); return; }
    if (selectedBill && amount > Number(selectedBill.pending_amount || 0)) {
      notify('warning', 'Check payment details', 'Payment amount cannot exceed the remaining bill balance.');
      return;
    }
    var paymentDate = dmyToIso($('#ccPayDate').val());
    if (!paymentDate) { notify('warning', 'Check payment details', 'Enter the payment date as DD/MM/YYYY.'); return; }
    if (!$('#ccPayMode').val()) { notify('warning', 'Check payment details', 'Please select a payment mode.'); return; }
    if (!String($('#ccPayAccount').val() || '').trim()) { notify('warning', 'Check payment details', 'Enter the account used for this payment.'); return; }
    if (!String($('#ccPayReference').val() || '').trim()) { notify('warning', 'Check payment details', 'Enter the transaction reference.'); return; }

    var formData = new FormData();
    formData.append('action', 'save');
    formData.append('csrf_token', csrf);
    formData.append('card_id', cardId);
    formData.append('bill_id', billId);
    formData.append('payment_amount', $('#ccPayAmount').val());
    formData.append('payment_date', paymentDate);
    formData.append('payment_mode', $('#ccPayMode').val());
    formData.append('paid_from_account', $('#ccPayAccount').val());
    formData.append('reference_no', $('#ccPayReference').val());
    formData.append('remarks', $('#ccPayRemarks').val() || '');
    formData.append('idempotency_key', $('#ccPayIdempotency').val());
    var file = document.getElementById('ccPayReceipt').files[0];
    if (file) formData.append('receipt', file);

    saving = true;
    $('#ccPaySaveBtn').prop('disabled', true);
    $.ajax({ url: endpoint, method: 'POST', data: formData, processData: false, contentType: false, dataType: 'json' })
      .done(function (res) {
        if (!res || !res.success) {
          notify('error', 'Could not save payment', (res && res.message) || 'Could not save the payment.');
          return;
        }
        bills = Array.isArray(res.bills) ? res.bills.slice() : bills;
        selectedBill = res.bill || selectedBill;
        renderBillOptions(selectedBill ? selectedBill.id : 0);
        applyBill(selectedBill, res.payments || []);
        resetPaymentFields();
        notify(res.duplicate ? 'info' : 'success', res.duplicate ? 'Payment already recorded' : 'Payment saved', res.message || 'Payment recorded successfully.');
      })
      .fail(function (xhr) {
        notify('error', 'Could not save payment', (xhr.responseJSON && xhr.responseJSON.message) || 'Could not save the payment.');
      })
      .always(function () {
        saving = false;
        if (!selectedBill || Number(selectedBill.pending_amount || 0) > 0) $('#ccPaySaveBtn').prop('disabled', false);
      });
  });

  $('#ccPayIdempotency').val(newIdempotencyKey());
  if (boot.card_id) {
    var initialCard = findCard(boot.card_id);
    if (initialCard) {
      $('#ccPayCardId').val(initialCard.id);
      $('#ccPayCardSearch').val(initialCard.label);
      $('#ccPayCardTone').attr('class', 'cc-pay-mini-card tone-' + (initialCard.card_tone || 'default'));
    }
  }
  if (selectedBill) applyBill(selectedBill, boot.payments || []);
  else applyBill(null, []);
})(jQuery);
</script>
JS;

$ccPageTitle = 'Payment Entry';
$ccBodyClass = 'cc-payment-entry-page';
include __DIR__ . '/_layout.php';
