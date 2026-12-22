<?php
/**
 * Credit Cards — Card List.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['role']) || (string) $_SESSION['role'] !== '1') {
    header('Location: ../index.php');
    exit;
}
require_once __DIR__ . '/../connection.php';
require_once __DIR__ . '/includes/credit_cards_db.php';

ccEnsureCreditCardTables($conn);
$ccCsrf = ccCsrfToken();
$cards = ccFetchCards($conn);
$banks = ccFetchBanks($conn);
$primaryCards = ccFetchPrimaryCards($conn);
$totalCards = count($cards);

function ccDayLabel($day): string
{
    return $day !== null && $day !== '' ? (string) (int) $day : '—';
}

function ccRenderCardRow(array $card): string
{
    $search = strtolower($card['card_name'] . ' ' . $card['holder_name'] . ' ' . $card['bank_name'] . ' ' . $card['last4'] . ' ' . $card['card_type_label']);
    $statusActive = $card['status'] === 'active';
    ob_start();
    ?>
    <tr data-id="<?= (int) $card['id'] ?>"
        data-search="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>"
        data-status="<?= htmlspecialchars($card['status'], ENT_QUOTES, 'UTF-8') ?>"
        data-bank-id="<?= (int) $card['bank_id'] ?>"
        data-type="<?= htmlspecialchars($card['card_type'], ENT_QUOTES, 'UTF-8') ?>"
        data-name="<?= htmlspecialchars(strtolower($card['card_name']), ENT_QUOTES, 'UTF-8') ?>"
        data-bank="<?= htmlspecialchars(strtolower($card['bank_name']), ENT_QUOTES, 'UTF-8') ?>"
        data-limit="<?= htmlspecialchars((string) $card['credit_limit'], ENT_QUOTES, 'UTF-8') ?>"
        data-available="<?= htmlspecialchars((string) $card['available_limit'], ENT_QUOTES, 'UTF-8') ?>">
        <td>
            <div class="cc-card-cell">
                <span class="cc-mini-card tone-<?= htmlspecialchars($card['card_tone'], ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true">
                    <span class="chip"></span>
                    <span class="chip chip-sm"></span>
                </span>
                <span class="cc-card-label"><?= htmlspecialchars($card['card_name'], ENT_QUOTES, 'UTF-8') ?></span>
            </div>
        </td>
        <td>
            <div class="cc-bank-cell">
                <span class="cc-bank-logo tone-<?= htmlspecialchars($card['bank_tone'], ENT_QUOTES, 'UTF-8') ?>">
                    <?= htmlspecialchars($card['bank_mark'], ENT_QUOTES, 'UTF-8') ?>
                </span>
                <span><?= htmlspecialchars($card['bank_name'], ENT_QUOTES, 'UTF-8') ?></span>
            </div>
        </td>
        <td class="cc-digits"><?= htmlspecialchars($card['last4'], ENT_QUOTES, 'UTF-8') ?></td>
        <td><?= htmlspecialchars($card['card_type_label'], ENT_QUOTES, 'UTF-8') ?></td>
        <td class="cc-money"><?= htmlspecialchars($card['credit_limit_label'], ENT_QUOTES, 'UTF-8') ?></td>
        <td class="cc-money"><?= htmlspecialchars($card['available_limit_label'], ENT_QUOTES, 'UTF-8') ?></td>
        <td class="cc-day"><?= htmlspecialchars(ccDayLabel($card['statement_day']), ENT_QUOTES, 'UTF-8') ?></td>
        <td class="cc-day"><?= htmlspecialchars(ccDayLabel($card['due_day']), ENT_QUOTES, 'UTF-8') ?></td>
        <td>
            <?php if ($statusActive): ?>
                <span class="cc-status-pill is-active"><span class="dot"></span>Active</span>
            <?php else: ?>
                <span class="cc-status-pill is-inactive"><span class="dot"></span>Inactive</span>
            <?php endif; ?>
        </td>
        <td class="cc-col-actions">
            <div class="cc-row-actions">
                <button type="button" class="cc-act-btn is-view" title="View" aria-label="View" data-card-action="view" data-id="<?= (int) $card['id'] ?>">
                    <i class="fas fa-eye"></i>
                </button>
                <button type="button" class="cc-act-btn is-edit" title="Edit" aria-label="Edit" data-card-action="edit" data-id="<?= (int) $card['id'] ?>">
                    <i class="fas fa-pen"></i>
                </button>
                <button type="button" class="cc-act-btn is-delete" title="Delete or deactivate" aria-label="Delete or deactivate" data-card-action="delete" data-id="<?= (int) $card['id'] ?>">
                    <i class="fas fa-trash-alt"></i>
                </button>
            </div>
        </td>
    </tr>
    <?php
    return (string) ob_get_clean();
}

ob_start();
?>
<div class="cc-list-page">
    <div class="cc-list-head">
        <div class="cc-list-head-left">
            <a href="credit_cards/dashboard.php" class="cc-list-back" title="Back to Dashboard" aria-label="Back to Dashboard" data-mz-tab-title="Dashboard">
                <i class="fas fa-arrow-left"></i>
            </a>
            <div>
                <h1 class="cc-list-title">Card List</h1>
                <nav class="cc-list-crumb" aria-label="Breadcrumb">
                    <a href="credit_cards/dashboard.php">Dashboard</a>
                    <span class="sep">›</span>
                    <a href="credit_cards/cards.php">Credit Cards</a>
                    <span class="sep">›</span>
                    <span class="current">Card List</span>
                </nav>
            </div>
        </div>
        <button type="button" class="btn cc-list-add" id="ccAddCardBtn" data-toggle="modal" data-target="#ccAddCardModal">
            <i class="fas fa-plus mr-1"></i>Add New Card
        </button>
    </div>

    <div class="cc-list-toolbar">
        <div class="cc-list-search">
            <i class="fas fa-search"></i>
            <input type="search" id="ccCardSearch" placeholder="Search card..." autocomplete="off" aria-label="Search card">
        </div>
        <div class="cc-list-tools">
            <div class="dropdown">
                <button type="button" class="btn cc-tool-btn dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                    <i class="fas fa-filter"></i> Filter
                </button>
                <div class="dropdown-menu dropdown-menu-right" id="ccFilterMenu">
                    <a class="dropdown-item is-active" href="#" data-filter-status="all">All Status</a>
                    <a class="dropdown-item" href="#" data-filter-status="active">Active</a>
                    <a class="dropdown-item" href="#" data-filter-status="inactive">Inactive</a>
                    <div class="dropdown-divider"></div>
                    <a class="dropdown-item is-active" href="#" data-filter-bank="all">All Banks</a>
                    <?php foreach ($banks as $bank): ?>
                        <a class="dropdown-item" href="#" data-filter-bank="<?= (int) $bank['id'] ?>"><?= htmlspecialchars($bank['name'], ENT_QUOTES, 'UTF-8') ?></a>
                    <?php endforeach; ?>
                    <div class="dropdown-divider"></div>
                    <a class="dropdown-item is-active" href="#" data-filter-type="all">All Types</a>
                    <a class="dropdown-item" href="#" data-filter-type="credit">Credit Card</a>
                    <a class="dropdown-item" href="#" data-filter-type="addon">Add-on Card</a>
                </div>
            </div>
            <div class="dropdown">
                <button type="button" class="btn cc-tool-btn dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                    <i class="fas fa-sort-amount-down"></i> Sort By
                </button>
                <div class="dropdown-menu dropdown-menu-right" id="ccSortMenu">
                    <a class="dropdown-item" href="#" data-sort="name">Card Name (A–Z)</a>
                    <a class="dropdown-item" href="#" data-sort="limit">Credit Limit (High–Low)</a>
                    <a class="dropdown-item" href="#" data-sort="available">Available Limit (High–Low)</a>
                    <a class="dropdown-item" href="#" data-sort="bank">Bank</a>
                </div>
            </div>
            <button type="button" class="btn cc-tool-btn" id="ccExportCardsBtn" title="Export cards">
                <i class="fas fa-download"></i> Export
            </button>
        </div>
    </div>

    <div class="cc-list-panel">
        <div class="cc-list-table-wrap">
            <table class="cc-list-table" id="ccCardTable">
                <thead>
                    <tr>
                        <th>Card Name</th>
                        <th>Bank</th>
                        <th>Last 4 Digits</th>
                        <th>Card Type</th>
                        <th>Credit Limit</th>
                        <th>Available Limit</th>
                        <th>Statement Day</th>
                        <th>Due Day</th>
                        <th>Status</th>
                        <th class="cc-col-actions">Actions</th>
                    </tr>
                </thead>
                <tbody id="ccCardTableBody">
                    <?php foreach ($cards as $card) { echo ccRenderCardRow($card); } ?>
                </tbody>
            </table>
        </div>
        <div class="cc-list-empty<?= $totalCards ? ' is-hidden' : '' ?>" id="ccCardEmpty">
            <div class="cc-list-empty-icon"><i class="fas fa-credit-card"></i></div>
            <h3>No credit cards yet</h3>
            <p>Add a credit card to start tracking limits, bills, and payments.</p>
            <button type="button" class="btn cc-list-add cc-open-add" data-toggle="modal" data-target="#ccAddCardModal">
                <i class="fas fa-plus mr-1"></i>Add New Card
            </button>
        </div>
        <div class="cc-list-foot">
            <span id="ccCardShowing"><?= $totalCards ? ('Showing 1 to ' . (int) $totalCards . ' of ' . (int) $totalCards . ' cards') : 'Showing 0 of 0 cards' ?></span>
            <div class="cc-list-pager" id="ccCardPager"></div>
        </div>
    </div>
</div>

<!-- Add New Credit Card modal -->
<div class="modal fade" id="ccAddCardModal" tabindex="-1" role="dialog" aria-labelledby="ccAddCardModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered cc-add-dialog" role="document">
        <div class="modal-content cc-add-content">
            <div class="cc-add-header">
                <div class="cc-add-header-main">
                    <span class="cc-add-header-icon"><i class="fas fa-credit-card"></i></span>
                    <div>
                        <h5 class="cc-add-title" id="ccAddCardModalTitle">Add New Credit Card</h5>
                        <p class="cc-add-sub">Add a new credit card to manage bills, payments and rewards.</p>
                    </div>
                </div>
                <div class="cc-add-cards-deco" aria-hidden="true">
                    <span class="cc-deco-card is-dark"></span>
                    <span class="cc-deco-card is-red"></span>
                </div>
                <button type="button" class="cc-add-close" data-dismiss="modal" aria-label="Close">
                    <i class="fas fa-times"></i>
                </button>
            </div>

            <form id="ccAddCardForm" autocomplete="off" onsubmit="return false;">
                <input type="hidden" id="ccCardId" name="id" value="">
                <div class="cc-add-body">
                    <div class="cc-add-section">
                        <div class="cc-add-section-head">
                            <i class="fas fa-credit-card"></i>
                            <span>Card Details</span>
                        </div>
                        <div class="cc-add-grid">
                            <div class="cc-add-field">
                                <label for="ccCardName">Card Name <span class="req">*</span></label>
                                <div class="cc-input-wrap">
                                    <i class="fas fa-credit-card"></i>
                                    <input type="text" class="form-control" id="ccCardName" name="card_name" placeholder="e.g. HDFC Regalia">
                                </div>
                            </div>
                            <div class="cc-add-field">
                                <label for="ccCardBank">Bank <span class="req">*</span></label>
                                <div class="cc-bank-combo" id="ccBankCombo">
                                    <div class="cc-input-wrap is-select">
                                        <i class="fas fa-university"></i>
                                        <input type="hidden" id="ccCardBankId" name="bank_id" value="">
                                        <input type="text" class="form-control" id="ccCardBank" name="bank_name" placeholder="Select Bank" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="ccBankMenu">
                                        <i class="fas fa-chevron-down cc-select-caret"></i>
                                    </div>
                                    <div class="cc-bank-menu" id="ccBankMenu" hidden></div>
                                </div>
                            </div>
                            <div class="cc-add-field">
                                <label for="ccCardLast4">Card Number (Last 4 Digits) <span class="req">*</span></label>
                                <div class="cc-input-wrap">
                                    <i class="fas fa-hashtag"></i>
                                    <input type="text" class="form-control" id="ccCardLast4" name="last4" maxlength="4" inputmode="numeric" placeholder="e.g. 1234">
                                </div>
                            </div>
                            <div class="cc-add-field">
                                <label>Card Type <span class="req">*</span></label>
                                <div class="cc-type-pills" role="radiogroup" aria-label="Card Type">
                                    <label class="cc-type-pill is-active">
                                        <input type="radio" name="card_type" value="credit" checked>
                                        <span class="radio" aria-hidden="true"></span>
                                        <span class="cc-type-text">Credit Card</span>
                                    </label>
                                    <label class="cc-type-pill">
                                        <input type="radio" name="card_type" value="addon">
                                        <span class="radio" aria-hidden="true"></span>
                                        <span class="cc-type-text">Add-on Card</span>
                                    </label>
                                </div>
                            </div>
                            <div class="cc-add-field">
                                <label for="ccHolderName">Card Holder Name <span class="req">*</span></label>
                                <div class="cc-input-wrap">
                                    <i class="fas fa-user"></i>
                                    <input type="text" class="form-control" id="ccHolderName" name="holder_name" maxlength="120" placeholder="e.g. Abhay Sharma">
                                </div>
                            </div>
                            <div class="cc-add-field" id="ccPrimaryCardField" hidden>
                                <label for="ccParentCard">Primary Credit Card <span class="req">*</span></label>
                                <div class="cc-input-wrap is-select">
                                    <i class="fas fa-link"></i>
                                    <select class="form-control" id="ccParentCard" name="parent_card_id">
                                        <option value="">Select primary card</option>
                                    </select>
                                    <i class="fas fa-chevron-down cc-select-caret"></i>
                                </div>
                            </div>
                            <div class="cc-add-field">
                                <label for="ccStatementDay">Statement Generation Day <span class="req">*</span></label>
                                <div class="cc-input-wrap">
                                    <i class="fas fa-calendar-day"></i>
                                    <input type="text" class="form-control" id="ccStatementDay" name="statement_day" inputmode="numeric" maxlength="2" placeholder="1–31">
                                </div>
                            </div>
                            <div class="cc-add-field">
                                <label for="ccDueDay">Payment Due Day <span class="req">*</span></label>
                                <div class="cc-input-wrap">
                                    <i class="fas fa-calendar-check"></i>
                                    <input type="text" class="form-control" id="ccDueDay" name="due_day" inputmode="numeric" maxlength="2" placeholder="1–31">
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="cc-add-section">
                        <div class="cc-add-section-head">
                            <i class="fas fa-layer-group"></i>
                            <span>Limit &amp; Status</span>
                        </div>
                        <div class="cc-add-grid">
                            <div class="cc-add-field">
                                <label for="ccCreditLimit">Credit Limit <span class="req">*</span></label>
                                <div class="cc-input-wrap">
                                    <span class="cc-rupee">₹</span>
                                    <input type="text" class="form-control" id="ccCreditLimit" name="credit_limit" inputmode="numeric" placeholder="e.g. 2,00,000">
                                </div>
                            </div>
                            <div class="cc-add-field">
                                <label for="ccAvailableLimit">Available Limit <span class="req">*</span></label>
                                <div class="cc-input-wrap">
                                    <span class="cc-rupee">₹</span>
                                    <input type="text" class="form-control" id="ccAvailableLimit" name="available_limit" inputmode="numeric" placeholder="e.g. 1,31,550">
                                </div>
                            </div>
                            <div class="cc-add-field">
                                <label for="ccCardStatus">Status <span class="req">*</span></label>
                                <div class="cc-input-wrap is-select has-status">
                                    <span class="cc-status-dot is-active" id="ccStatusDot"></span>
                                    <select class="form-control" id="ccCardStatus" name="status">
                                        <option value="active" selected>Active</option>
                                        <option value="inactive">Inactive</option>
                                    </select>
                                    <i class="fas fa-chevron-down cc-select-caret"></i>
                                </div>
                            </div>
                            <div class="cc-add-field">
                                <label for="ccCardRemarks">Remarks <span class="opt">(Optional)</span></label>
                                <div class="cc-input-wrap is-area">
                                    <i class="fas fa-comment-dots"></i>
                                    <textarea class="form-control" id="ccCardRemarks" name="remarks" maxlength="500" rows="2" placeholder="Optional notes"></textarea>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="cc-add-footer">
                    <button type="button" class="btn cc-add-cancel" data-dismiss="modal">
                        <i class="fas fa-times"></i> Cancel
                    </button>
                    <button type="submit" class="btn cc-add-save" id="ccSaveCardBtn">
                        <i class="fas fa-save"></i> <span id="ccSaveCardLabel">Save Card</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="cc-bank-popup" id="ccCreateBankPopup" hidden>
    <div class="cc-bank-popup-card" role="dialog" aria-modal="true" aria-labelledby="ccCreateBankTitle">
        <div class="cc-bank-popup-head">
            <h5 id="ccCreateBankTitle">Create Bank</h5>
            <button type="button" class="cc-bank-popup-close" id="ccCreateBankClose" aria-label="Close">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <form id="ccCreateBankForm" autocomplete="off" onsubmit="return false;">
            <label for="ccCreateBankName">Bank Name <span class="req">*</span></label>
            <div class="cc-input-wrap">
                <i class="fas fa-university"></i>
                <input type="text" class="form-control" id="ccCreateBankName" name="name" maxlength="120" placeholder="e.g. HDFC Bank">
            </div>
            <div class="cc-bank-popup-actions">
                <button type="button" class="btn cc-add-cancel" id="ccCreateBankCancel">Cancel</button>
                <button type="submit" class="btn cc-add-save" id="ccCreateBankSave">Save</button>
            </div>
        </form>
    </div>
</div>
<?php
$ccBodyHtml = ob_get_clean();

$ccExtraHead = '<link rel="stylesheet" href="plugins/sweetalert2/sweetalert2.min.css">' . <<<'CSS'
<style>
.cc-list-page {
    --cc-red: #e11d2e;
    --cc-border: #e7ebf1;
    --cc-text: #0f172a;
    --cc-muted: #64748b;
    padding: .35rem 0 1.5rem;
}
.cc-list-head {
    display: flex; align-items: flex-start; justify-content: space-between;
    gap: 1rem; flex-wrap: wrap; margin-bottom: 1rem;
}
.cc-list-head-left { display: flex; align-items: flex-start; gap: .75rem; min-width: 0; }
.cc-list-back {
    width: 36px; height: 36px; border-radius: 8px; border: 1px solid #e2e8f0;
    background: #fff; color: #475569; display: inline-flex; align-items: center;
    justify-content: center; flex: 0 0 36px; margin-top: .15rem; text-decoration: none;
    box-shadow: 0 1px 2px rgba(15,23,42,.04);
}
.cc-list-back:hover { background: #f8fafc; color: #0f172a; }
.cc-list-title {
    margin: 0; font-size: 1.45rem; font-weight: 750; color: var(--cc-text); line-height: 1.2;
}
.cc-list-crumb {
    margin-top: .3rem; font-size: .8rem; color: var(--cc-muted);
    display: flex; flex-wrap: wrap; align-items: center; gap: .3rem;
}
.cc-list-crumb a { color: var(--cc-muted); text-decoration: none; }
.cc-list-crumb a:hover { color: #2563eb; }
.cc-list-crumb .sep { color: #94a3b8; }
.cc-list-crumb .current { color: #334155; font-weight: 600; }
.cc-list-add {
    background: var(--cc-red); border: 1px solid var(--cc-red); color: #fff;
    border-radius: 8px; font-weight: 650; font-size: .88rem; padding: .5rem 1rem;
    box-shadow: 0 6px 16px rgba(225,29,46,.22);
}
.cc-list-add:hover { background: #c81a28; border-color: #c81a28; color: #fff; }

.cc-list-toolbar {
    display: flex; align-items: center; justify-content: space-between;
    gap: .75rem; flex-wrap: wrap; margin-bottom: .85rem;
}
.cc-list-search {
    position: relative; flex: 1 1 280px; max-width: 420px;
}
.cc-list-search i {
    position: absolute; left: .85rem; top: 50%; transform: translateY(-50%);
    color: #94a3b8; font-size: .85rem; pointer-events: none;
}
.cc-list-search input {
    width: 100%; height: 40px; border: 1px solid #e2e8f0; border-radius: 10px;
    padding: 0 1rem 0 2.35rem; background: #fff; color: var(--cc-text);
    font-size: .9rem; box-shadow: 0 1px 2px rgba(15,23,42,.03);
}
.cc-list-search input:focus {
    outline: 0; border-color: #93c5fd; box-shadow: 0 0 0 3px rgba(59,130,246,.12);
}
.cc-list-tools { display: flex; align-items: center; gap: .5rem; flex-wrap: wrap; }
.cc-tool-btn {
    height: 40px; border: 1px solid #e2e8f0; background: #fff; color: #334155;
    border-radius: 10px; font-size: .84rem; font-weight: 600; padding: 0 .9rem;
    display: inline-flex; align-items: center; gap: .4rem;
    box-shadow: 0 1px 2px rgba(15,23,42,.03);
}
.cc-tool-btn:hover, .cc-tool-btn:focus { background: #f8fafc; color: #0f172a; }
.cc-tool-btn:disabled { opacity: .7; cursor: not-allowed; }
.cc-tool-btn.dropdown-toggle::after { margin-left: .35rem; }

.cc-list-panel {
    background: #fff; border: 1px solid var(--cc-border); border-radius: 14px;
    box-shadow: 0 1px 2px rgba(15,23,42,.04); overflow: hidden;
}
.cc-list-table-wrap { overflow: auto; }
.cc-list-table {
    width: 100%; border-collapse: collapse; min-width: 1180px; margin: 0;
}
.cc-list-table th {
    background: #f8fafc; color: #0f172a; font-size: .78rem; font-weight: 750;
    text-align: left; padding: .85rem 1rem; border-bottom: 1px solid var(--cc-border);
    white-space: nowrap;
}
.cc-list-table td {
    padding: .95rem 1rem; border-bottom: 1px solid #f1f5f9;
    color: #1e293b; font-size: .9rem; vertical-align: middle;
}
.cc-list-table tbody tr:last-child td { border-bottom: 0; }
.cc-list-table tbody tr:hover { background: #fafbfc; }
.cc-list-table tbody tr.is-hidden { display: none; }

.cc-card-cell, .cc-bank-cell {
    display: flex; align-items: center; gap: .7rem; min-width: 0;
}
.cc-card-label { font-weight: 650; color: var(--cc-text); }
.cc-mini-card {
    width: 42px; height: 28px; border-radius: 6px; flex: 0 0 42px;
    position: relative; overflow: hidden;
    box-shadow: 0 2px 6px rgba(15,23,42,.18);
}
.cc-mini-card .chip {
    position: absolute; left: 5px; top: 6px; width: 10px; height: 7px;
    border-radius: 2px; background: rgba(255,255,255,.45);
}
.cc-mini-card .chip-sm {
    left: auto; right: 5px; top: auto; bottom: 5px;
    width: 14px; height: 3px; background: rgba(255,255,255,.55);
}
.cc-mini-card.tone-regalia { background: linear-gradient(135deg, #1f2937, #111827); }
.cc-mini-card.tone-sbi { background: linear-gradient(135deg, #2563eb, #1d4ed8); }
.cc-mini-card.tone-amazon { background: linear-gradient(135deg, #f97316, #ea580c); }
.cc-mini-card.tone-axis { background: linear-gradient(135deg, #7c3aed, #5b21b6); }
.cc-mini-card.tone-indus { background: linear-gradient(135deg, #b45309, #92400e); }
.cc-mini-card.tone-amex { background: linear-gradient(135deg, #0ea5e9, #0369a1); }
.cc-mini-card.tone-yes { background: linear-gradient(135deg, #0d9488, #0f766e); }
.cc-mini-card.tone-kotak { background: linear-gradient(135deg, #dc2626, #991b1b); }
.cc-mini-card.tone-idfc { background: linear-gradient(135deg, #9a3412, #7c2d12); }
.cc-mini-card.tone-sc { background: linear-gradient(135deg, #065f46, #064e3b); }
.cc-mini-card.tone-default { background: linear-gradient(135deg, #e11d2e, #9f1239); }

.cc-bank-logo {
    width: 28px; height: 28px; border-radius: 8px; flex: 0 0 28px;
    display: inline-flex; align-items: center; justify-content: center;
    font-size: .62rem; font-weight: 800; color: #fff; letter-spacing: -.02em;
}
.cc-bank-logo.tone-hdfc { background: #1d4ed8; }
.cc-bank-logo.tone-sbi { background: #2563eb; }
.cc-bank-logo.tone-icici { background: #f97316; }
.cc-bank-logo.tone-axis { background: #7c3aed; }
.cc-bank-logo.tone-indus { background: #b45309; }
.cc-bank-logo.tone-amex { background: #0284c7; }
.cc-bank-logo.tone-yes { background: #0d9488; }
.cc-bank-logo.tone-kotak { background: #dc2626; }
.cc-bank-logo.tone-idfc { background: #9a3412; }
.cc-bank-logo.tone-sc { background: #047857; }
.cc-bank-logo.tone-default { background: #be123c; }

.cc-digits { font-variant-numeric: tabular-nums; letter-spacing: .04em; font-weight: 600; color: #334155; }
.cc-money { font-variant-numeric: tabular-nums; font-weight: 650; color: #0f172a; white-space: nowrap; }
.cc-day { font-variant-numeric: tabular-nums; font-weight: 650; color: #334155; }

.cc-status-pill {
    display: inline-flex; align-items: center; gap: .35rem;
    padding: .28rem .65rem; border-radius: 999px;
    font-size: .75rem; font-weight: 700;
}
.cc-status-pill .dot {
    width: 7px; height: 7px; border-radius: 50%; background: currentColor;
}
.cc-status-pill.is-active { background: #dcfce7; color: #15803d; }
.cc-status-pill.is-inactive { background: #f1f5f9; color: #64748b; }

.cc-col-actions { width: 132px; text-align: right; }
.cc-row-actions { display: inline-flex; align-items: center; gap: .35rem; }
.cc-act-btn {
    width: 32px; height: 32px; border-radius: 8px; border: 1px solid #e2e8f0;
    background: #fff; color: #64748b; display: inline-flex; align-items: center;
    justify-content: center; font-size: .78rem; cursor: pointer;
}
.cc-act-btn.is-view { color: #2563eb; }
.cc-act-btn.is-edit { color: #475569; }
.cc-act-btn.is-delete { color: #e11d48; border-color: #fecaca; background: #fff; }
.cc-act-btn:hover { background: #f8fafc; }
.cc-act-btn:disabled { opacity: .85; cursor: not-allowed; }
.cc-list-empty {
    padding: 2.4rem 1.25rem 2.1rem; text-align: center;
}
.cc-list-empty.is-hidden, .cc-list-table-wrap.is-hidden { display: none; }
.cc-list-empty-icon {
    width: 52px; height: 52px; margin: 0 auto .85rem; border-radius: 14px;
    display: flex; align-items: center; justify-content: center;
    background: #fff1f2; color: #e11d2e; font-size: 1.25rem;
}
.cc-list-empty h3 { margin: 0 0 .35rem; font-size: 1.05rem; font-weight: 750; color: #0f172a; }
.cc-list-empty p { margin: 0 0 1rem; color: #64748b; font-size: .9rem; }
#ccFilterMenu .dropdown-item.is-active, #ccSortMenu .dropdown-item.is-active {
    color: #e11d2e; font-weight: 700;
}

.cc-list-foot {
    display: flex; align-items: center; justify-content: space-between; gap: .75rem; flex-wrap: wrap;
    padding: .85rem 1rem; border-top: 1px solid #f1f5f9;
    color: var(--cc-muted); font-size: .82rem; font-weight: 500;
}
.cc-list-pager { display: inline-flex; align-items: center; gap: .3rem; }
.cc-page-btn {
    min-width: 32px; height: 32px; border: 1px solid #e2e8f0; border-radius: 8px;
    background: #fff; color: #334155; font-size: .8rem; font-weight: 650; padding: 0 .55rem;
}
.cc-page-btn.is-active { background: #fff1f2; border-color: #fda4af; color: #be123c; }
.cc-page-btn:disabled { opacity: .5; cursor: not-allowed; }

@media (max-width: 767.98px) {
    .cc-list-title { font-size: 1.2rem; }
    .cc-list-search { max-width: none; }
    .cc-list-toolbar { align-items: stretch; }
    .cc-list-tools { width: 100%; }
    .cc-tool-btn { flex: 1 1 auto; justify-content: center; }
    .cc-list-foot { flex-direction: column; align-items: flex-start; }
}

/* Add New Credit Card modal */
#ccAddCardModal .cc-add-dialog {
    max-width: 740px; width: calc(100% - 1.5rem); margin: 1rem auto;
}
#ccAddCardModal .cc-add-content {
    border: 0; border-radius: 22px; overflow: hidden;
    box-shadow: 0 24px 60px rgba(15,23,42,.28);
}
#ccAddCardModal .cc-add-header {
    position: relative; display: flex; align-items: center; gap: 1rem;
    padding: 1.25rem 3.2rem 1.25rem 1.25rem;
    background:
        radial-gradient(ellipse 80% 120% at 100% 0%, rgba(255,255,255,.18), transparent 55%),
        linear-gradient(135deg, #e11d2e 0%, #c81a28 48%, #9f1239 100%);
    color: #fff; overflow: hidden;
}
#ccAddCardModal .cc-add-header::before {
    content: ""; position: absolute; inset: auto -10% -55% -10%; height: 120%;
    background: radial-gradient(circle at 20% 40%, rgba(255,255,255,.12), transparent 42%),
                radial-gradient(circle at 70% 60%, rgba(255,255,255,.1), transparent 45%);
    pointer-events: none;
}
#ccAddCardModal .cc-add-header-main {
    position: relative; z-index: 1; display: flex; align-items: flex-start; gap: .85rem; min-width: 0; flex: 1 1 auto;
}
#ccAddCardModal .cc-add-header-icon {
    width: 46px; height: 46px; border-radius: 12px; flex: 0 0 46px;
    display: inline-flex; align-items: center; justify-content: center;
    background: rgba(255,255,255,.18); border: 1px solid rgba(255,255,255,.28);
    font-size: 1.15rem; color: #fff;
}
#ccAddCardModal .cc-add-title {
    margin: 0; font-size: 1.2rem; font-weight: 750; line-height: 1.25; color: #fff;
}
#ccAddCardModal .cc-add-sub {
    margin: .28rem 0 0; font-size: .82rem; color: rgba(255,255,255,.88); line-height: 1.4;
}
#ccAddCardModal .cc-add-cards-deco {
    position: relative; z-index: 1; width: 92px; height: 58px; flex: 0 0 92px;
    display: none;
}
@media (min-width: 576px) {
    #ccAddCardModal .cc-add-cards-deco { display: block; }
}
#ccAddCardModal .cc-deco-card {
    position: absolute; width: 64px; height: 40px; border-radius: 8px;
    box-shadow: 0 8px 18px rgba(0,0,0,.22);
}
#ccAddCardModal .cc-deco-card.is-dark {
    left: 0; top: 10px; background: linear-gradient(135deg, #1f2937, #0f172a);
    transform: rotate(-10deg);
}
#ccAddCardModal .cc-deco-card.is-red {
    right: 0; top: 0; background: linear-gradient(135deg, #fb7185, #e11d2e);
    transform: rotate(12deg);
}
#ccAddCardModal .cc-add-close {
    position: absolute; z-index: 2; top: .85rem; right: .85rem;
    width: 32px; height: 32px; border-radius: 50%; border: 0;
    background: rgba(255,255,255,.18); color: #fff;
    display: inline-flex; align-items: center; justify-content: center;
    font-size: .85rem; cursor: pointer;
}
#ccAddCardModal .cc-add-close:hover { background: rgba(255,255,255,.28); }

#ccAddCardModal .cc-add-body { padding: 1.1rem 1.25rem .35rem; background: #fff; }
#ccAddCardModal .cc-add-section { margin-bottom: 1rem; }
#ccAddCardModal .cc-add-section-head {
    display: flex; align-items: center; gap: .5rem;
    background: #fff1f2; color: #e11d2e; border-radius: 10px;
    padding: .55rem .75rem; font-size: .88rem; font-weight: 750; margin-bottom: .85rem;
}
#ccAddCardModal .cc-add-section-head i { font-size: .9rem; }
#ccAddCardModal .cc-add-grid {
    display: grid; grid-template-columns: 1fr 1fr; gap: .85rem .9rem;
}
#ccAddCardModal .cc-add-field-full { grid-column: 1 / -1; }
#ccAddCardModal .cc-add-field > label {
    display: block; margin: 0 0 .35rem; color: #334155;
    font-size: .8rem; font-weight: 650;
}
#ccAddCardModal .cc-add-field .req { color: #e11d2e; }
#ccAddCardModal .cc-add-field .opt { color: #94a3b8; font-weight: 550; }
#ccAddCardModal .cc-input-wrap {
    position: relative; display: flex; align-items: center;
}
#ccAddCardModal .cc-input-wrap > i:first-child,
#ccAddCardModal .cc-input-wrap .cc-rupee {
    position: absolute; left: .85rem; top: 50%; transform: translateY(-50%);
    color: #94a3b8; font-size: .85rem; z-index: 1; pointer-events: none;
}
#ccAddCardModal .cc-input-wrap .cc-rupee {
    font-weight: 700; font-style: normal; font-size: .95rem;
}
#ccAddCardModal .cc-input-wrap .form-control {
    height: 42px; border: 1px solid #e2e8f0; border-radius: 10px;
    padding: 0 2.1rem 0 2.35rem; font-size: .9rem; color: #0f172a;
    background: #fff; box-shadow: none;
}
#ccAddCardModal .cc-input-wrap .form-control:focus {
    border-color: #fda4af; box-shadow: 0 0 0 3px rgba(225,29,46,.12);
}
#ccAddCardModal .cc-input-wrap.is-area { align-items: flex-start; }
#ccAddCardModal .cc-input-wrap.is-area > i:first-child { top: 1rem; transform: none; }
#ccAddCardModal .cc-input-wrap.is-area .form-control {
    height: auto; min-height: 42px; padding-top: .55rem; padding-bottom: .55rem; resize: vertical;
}
#ccAddCardModal .cc-add-field[hidden] { display: none; }
#ccAddCardModal .cc-input-wrap.is-select .form-control {
    appearance: none; -webkit-appearance: none; cursor: pointer;
}
#ccAddCardModal .cc-bank-combo { position: relative; }
#ccAddCardModal .cc-bank-combo .form-control { cursor: text; padding-right: 2.1rem; }
#ccAddCardModal .cc-bank-menu {
    position: absolute; left: 0; right: 0; top: calc(100% + 4px); z-index: 20;
    max-height: 220px; overflow: auto; background: #fff; border: 1px solid #e2e8f0;
    border-radius: 10px; box-shadow: 0 12px 28px rgba(15,23,42,.14);
}
#ccAddCardModal .cc-bank-option, #ccAddCardModal .cc-bank-create, #ccAddCardModal .cc-bank-empty {
    display: block; width: 100%; border: 0; background: #fff; text-align: left;
    padding: .55rem .8rem; font-size: .86rem; color: #0f172a; cursor: pointer;
}
#ccAddCardModal .cc-bank-option:hover, #ccAddCardModal .cc-bank-option.is-active,
#ccAddCardModal .cc-bank-create:hover { background: #fff1f2; }
#ccAddCardModal .cc-bank-create { color: #e11d2e; font-weight: 700; border-top: 1px solid #f1f5f9; }
#ccAddCardModal .cc-bank-empty { color: #64748b; cursor: default; }
#ccAddCardModal.is-view .cc-add-save { display: none; }
#ccAddCardModal.is-view .form-control,
#ccAddCardModal.is-view .cc-type-pill { pointer-events: none; background: #f8fafc; }
#ccAddCardModal .cc-input-wrap .form-control[readonly] { background: #f8fafc; }
#ccAddCardModal .cc-select-caret {
    position: absolute; right: .85rem; top: 50%; transform: translateY(-50%);
    color: #94a3b8; font-size: .7rem; pointer-events: none;
}
#ccAddCardModal .cc-input-wrap.has-status .form-control { padding-left: 2.1rem; }
#ccAddCardModal .cc-status-dot {
    position: absolute; left: .95rem; top: 50%; transform: translateY(-50%);
    width: 9px; height: 9px; border-radius: 50%; z-index: 1;
}
#ccAddCardModal .cc-status-dot.is-active { background: #22c55e; box-shadow: 0 0 0 3px rgba(34,197,94,.18); }
#ccAddCardModal .cc-status-dot.is-inactive { background: #94a3b8; box-shadow: 0 0 0 3px rgba(148,163,184,.18); }

#ccAddCardModal .cc-type-pills {
    display: grid; grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: .55rem; align-items: stretch; width: 100%;
}
#ccAddCardModal .cc-add-field .cc-type-pill {
    position: relative; box-sizing: border-box;
    display: flex !important; align-items: center; justify-content: flex-start;
    gap: .6rem; width: 100%; min-width: 0; height: 42px; min-height: 42px;
    margin: 0 !important; padding: 0 .9rem;
    border: 1px solid #e2e8f0; border-radius: 10px; background: #fff;
    color: #334155; font-size: .84rem; font-weight: 650; line-height: 1;
    cursor: pointer; user-select: none;
}
#ccAddCardModal .cc-add-field .cc-type-pill input {
    position: absolute; inset: 0; opacity: 0; width: 100%; height: 100%;
    margin: 0; cursor: pointer; z-index: 2;
}
#ccAddCardModal .cc-add-field .cc-type-pill .radio {
    box-sizing: border-box; position: relative; z-index: 1;
    width: 16px; height: 16px; flex: 0 0 16px; margin: 0; padding: 0;
    border: 2px solid #cbd5e1; border-radius: 50%;
    display: grid; place-items: center; line-height: 0;
}
#ccAddCardModal .cc-add-field .cc-type-pill .radio::after {
    content: ""; display: block; width: 8px; height: 8px; border-radius: 50%;
    background: transparent; margin: 0;
}
#ccAddCardModal .cc-add-field .cc-type-pill .cc-type-text {
    position: relative; z-index: 1; display: block; margin: 0; padding: 0;
    font-size: .84rem; font-weight: 650; line-height: 1; white-space: nowrap;
}
#ccAddCardModal .cc-add-field .cc-type-pill.is-active {
    background: #fff1f2; border-color: #fda4af; color: #be123c;
}
#ccAddCardModal .cc-add-field .cc-type-pill.is-active .radio { border-color: #e11d2e; }
#ccAddCardModal .cc-add-field .cc-type-pill.is-active .radio::after { background: #e11d2e; }

#ccAddCardModal .cc-add-footer {
    display: flex; align-items: center; justify-content: space-between; gap: .75rem;
    padding: .95rem 1.25rem 1.15rem; border-top: 1px solid #eef2f7; background: #fff;
}
#ccAddCardModal .cc-add-cancel {
    min-width: 110px; height: 42px; border-radius: 10px; border: 1px solid #e2e8f0;
    background: #fff; color: #334155; font-weight: 650; font-size: .88rem;
    display: inline-flex; align-items: center; justify-content: center; gap: .4rem;
}
#ccAddCardModal .cc-add-cancel:hover { background: #f8fafc; }
#ccAddCardModal .cc-add-save {
    min-width: 130px; height: 42px; border-radius: 10px; border: 1px solid #e11d2e;
    background: #e11d2e; color: #fff; font-weight: 700; font-size: .88rem;
    display: inline-flex; align-items: center; justify-content: center; gap: .45rem;
    box-shadow: 0 8px 18px rgba(225,29,46,.25);
}
#ccAddCardModal .cc-add-save:hover { background: #c81a28; border-color: #c81a28; color: #fff; }

@media (max-width: 575.98px) {
    #ccAddCardModal .cc-add-grid { grid-template-columns: 1fr; }
    #ccAddCardModal .cc-type-pills { grid-template-columns: 1fr; }
    #ccAddCardModal .cc-add-footer { flex-direction: column-reverse; }
    #ccAddCardModal .cc-add-cancel,
    #ccAddCardModal .cc-add-save { width: 100%; }
}

.cc-bank-popup {
    position: fixed; inset: 0; z-index: 2000; display: flex; align-items: center; justify-content: center;
    background: rgba(15,23,42,.45); padding: 1rem;
}
.cc-bank-popup[hidden] { display: none; }
.cc-bank-popup-card {
    width: min(420px, 100%); background: #fff; border-radius: 16px;
    box-shadow: 0 24px 60px rgba(15,23,42,.28); padding: 1.1rem 1.15rem 1.15rem;
}
.cc-bank-popup-head {
    display: flex; align-items: center; justify-content: space-between; gap: .75rem; margin-bottom: .85rem;
}
.cc-bank-popup-head h5 { margin: 0; font-size: 1.05rem; font-weight: 750; color: #0f172a; }
.cc-bank-popup-close {
    width: 32px; height: 32px; border: 0; border-radius: 50%; background: #f8fafc; color: #475569;
}
.cc-bank-popup label { display: block; margin: 0 0 .35rem; color: #334155; font-size: .8rem; font-weight: 650; }
.cc-bank-popup .req { color: #e11d2e; }
.cc-bank-popup .cc-input-wrap { position: relative; display: flex; align-items: center; }
.cc-bank-popup .cc-input-wrap > i {
    position: absolute; left: .85rem; top: 50%; transform: translateY(-50%);
    color: #94a3b8; font-size: .85rem; z-index: 1; pointer-events: none;
}
.cc-bank-popup .form-control {
    height: 42px; border: 1px solid #e2e8f0; border-radius: 10px;
    padding: 0 1rem 0 2.35rem; font-size: .9rem; color: #0f172a; box-shadow: none;
}
.cc-bank-popup .form-control:focus {
    border-color: #fda4af; box-shadow: 0 0 0 3px rgba(225,29,46,.12);
}
.cc-bank-popup-actions {
    display: flex; justify-content: flex-end; gap: .6rem; margin-top: 1rem;
}
.cc-bank-popup .cc-add-cancel, .cc-bank-popup .cc-add-save {
    min-width: 96px; height: 40px; border-radius: 10px; font-weight: 700; font-size: .86rem;
}
.cc-bank-popup .cc-add-cancel { border: 1px solid #e2e8f0; background: #fff; color: #334155; }
.cc-bank-popup .cc-add-save { border: 1px solid #e11d2e; background: #e11d2e; color: #fff; }
</style>
CSS;

$ccExtraFooter = '<script src="plugins/sweetalert2/sweetalert2.min.js"></script>' . "\n"
    . '<script>window.CC_CARD_BOOT = ' . json_encode([
        'csrf' => $ccCsrf,
        'banks' => $banks,
        'cards' => $cards,
        'primary_cards' => $primaryCards,
        'endpoint' => 'credit_cards/ajax/cards.php',
        'page_size' => 10,
        'status' => in_array((string) ($_GET['status'] ?? ''), ['active', 'inactive'], true) ? (string) $_GET['status'] : 'all',
    ], JSON_UNESCAPED_UNICODE) . ';</script>' . "\n" . <<<'JS'
<script>
(function ($) {
  var boot = window.CC_CARD_BOOT || {};
  var banks = Array.isArray(boot.banks) ? boot.banks.slice() : [];
  var cards = Array.isArray(boot.cards) ? boot.cards.slice() : [];
  var primaryCards = Array.isArray(boot.primary_cards) ? boot.primary_cards.slice() : [];
  var csrf = String(boot.csrf || '');
  var endpoint = String(boot.endpoint || 'credit_cards/ajax/cards.php');
  var pageSize = parseInt(boot.page_size, 10) || 10;
  var saving = false;
  var bankSaving = false;
  var modalMode = 'add';
  var filterStatus = String(boot.status || 'all');
  var filterBank = 'all';
  var filterType = 'all';
  var sortKey = '';
  var currentPage = 1;
  var bankHighlight = -1;

  function swalAvailable() {
    return typeof window.Swal === 'function' || (window.Swal && typeof window.Swal.fire === 'function');
  }

  function notify(type, title, text) {
    if (!swalAvailable()) {
      window.alert(text || title);
      return Promise.resolve();
    }
    return Swal.fire({
      icon: type || 'info',
      title: title || '',
      text: text || '',
      width: 352,
      confirmButtonColor: type === 'error' ? '#dc3545' : '#c4121a',
      confirmButtonText: 'OK'
    });
  }

  function confirmAction(title, text, confirmText) {
    if (!swalAvailable()) {
      return Promise.resolve({ isConfirmed: window.confirm(text || title) });
    }
    return Swal.fire({
      icon: 'warning',
      title: title,
      text: text,
      width: 352,
      showCancelButton: true,
      focusCancel: true,
      reverseButtons: true,
      confirmButtonColor: '#c4121a',
      cancelButtonColor: '#6c757d',
      confirmButtonText: confirmText || 'Confirm',
      cancelButtonText: 'Cancel'
    });
  }

  function escapeHtml(value) {
    return String(value == null ? '' : value)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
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

  function parseMoney(value) {
    var raw = String(value || '').replace(/[₹,\s]/g, '');
    if (!raw || !/^\d+(\.\d{1,2})?$/.test(raw)) return null;
    return Number(raw);
  }

  function request(action, data) {
    var payload = $.extend({ action: action, csrf_token: csrf }, data || {});
    return $.ajax({
      url: endpoint,
      method: 'POST',
      dataType: 'json',
      data: payload
    });
  }

  function dayLabel(day) {
    return day === null || day === undefined || day === '' ? '—' : String(day);
  }

  function filteredCards() {
    var q = String($('#ccCardSearch').val() || '').trim().toLowerCase();
    return cards.filter(function (card) {
      var hay = String((card.card_name || '') + ' ' + (card.holder_name || '') + ' ' + (card.bank_name || '') + ' ' + (card.last4 || '') + ' ' + (card.card_type_label || '')).toLowerCase();
      var statusOk = filterStatus === 'all' || String(card.status) === filterStatus;
      var bankOk = filterBank === 'all' || String(card.bank_id) === String(filterBank);
      var typeOk = filterType === 'all' || String(card.card_type) === filterType;
      return statusOk && bankOk && typeOk && (!q || hay.indexOf(q) !== -1);
    });
  }

  function sortedCards(list) {
    var rows = list.slice();
    rows.sort(function (a, b) {
      if (sortKey === 'limit') return Number(b.credit_limit || 0) - Number(a.credit_limit || 0);
      if (sortKey === 'available') return Number(b.available_limit || 0) - Number(a.available_limit || 0);
      if (sortKey === 'bank') return String(a.bank_name || '').localeCompare(String(b.bank_name || ''));
      if (sortKey === 'name') return String(a.card_name || '').localeCompare(String(b.card_name || ''));
      return Number(b.id || 0) - Number(a.id || 0);
    });
    return rows;
  }

  function renderPager(total) {
    var pages = Math.max(1, Math.ceil(total / pageSize));
    if (currentPage > pages) currentPage = pages;
    var html = '';
    html += '<button type="button" class="cc-page-btn" data-page="prev"' + (currentPage <= 1 ? ' disabled' : '') + '>&lsaquo;</button>';
    for (var i = 1; i <= pages; i++) {
      html += '<button type="button" class="cc-page-btn' + (i === currentPage ? ' is-active' : '') + '" data-page="' + i + '">' + i + '</button>';
    }
    html += '<button type="button" class="cc-page-btn" data-page="next"' + (currentPage >= pages ? ' disabled' : '') + '>&rsaquo;</button>';
    $('#ccCardPager').html(total ? html : '');
  }

  function applyFilters() {
    var matched = sortedCards(filteredCards());
    var total = matched.length;
    var pages = Math.max(1, Math.ceil((total || 1) / pageSize));
    if (currentPage > pages) currentPage = pages;
    var start = total ? ((currentPage - 1) * pageSize) : 0;
    var pageRows = matched.slice(start, start + pageSize);
    var html = '';
    pageRows.forEach(function (card) { html += renderRow(card); });
    $('#ccCardTableBody').html(html);
    if (!cards.length) {
      $('#ccCardShowing').text('Showing 0 of 0 cards');
    } else if (!total) {
      $('#ccCardShowing').text('Showing 0 of ' + cards.length + ' cards');
    } else {
      $('#ccCardShowing').text('Showing ' + (start + 1) + ' to ' + (start + pageRows.length) + ' of ' + total + ' cards');
    }
    $('#ccCardEmpty').toggleClass('is-hidden', cards.length > 0);
    $('.cc-list-table-wrap').toggleClass('is-hidden', cards.length === 0);
    renderPager(total);
  }

  function renderRow(card) {
    var active = card.status === 'active';
    return '<tr data-id="' + card.id + '">' +
      '<td><div class="cc-card-cell"><span class="cc-mini-card tone-' + escapeHtml(card.card_tone) + '" aria-hidden="true"><span class="chip"></span><span class="chip chip-sm"></span></span><span class="cc-card-label">' + escapeHtml(card.card_name) + '</span></div></td>' +
      '<td><div class="cc-bank-cell"><span class="cc-bank-logo tone-' + escapeHtml(card.bank_tone) + '">' + escapeHtml(card.bank_mark) + '</span><span>' + escapeHtml(card.bank_name) + '</span></div></td>' +
      '<td class="cc-digits">' + escapeHtml(card.last4) + '</td>' +
      '<td>' + escapeHtml(card.card_type_label || (card.card_type === 'addon' ? 'Add-on Card' : 'Credit Card')) + '</td>' +
      '<td class="cc-money">' + escapeHtml(card.credit_limit_label) + '</td>' +
      '<td class="cc-money">' + escapeHtml(card.available_limit_label) + '</td>' +
      '<td class="cc-day">' + escapeHtml(dayLabel(card.statement_day)) + '</td>' +
      '<td class="cc-day">' + escapeHtml(dayLabel(card.due_day)) + '</td>' +
      '<td>' + (active ? '<span class="cc-status-pill is-active"><span class="dot"></span>Active</span>' : '<span class="cc-status-pill is-inactive"><span class="dot"></span>Inactive</span>') + '</td>' +
      '<td class="cc-col-actions"><div class="cc-row-actions">' +
        '<button type="button" class="cc-act-btn is-view" title="View" aria-label="View" data-card-action="view" data-id="' + card.id + '"><i class="fas fa-eye"></i></button>' +
        '<button type="button" class="cc-act-btn is-edit" title="Edit" aria-label="Edit" data-card-action="edit" data-id="' + card.id + '"><i class="fas fa-pen"></i></button>' +
        '<button type="button" class="cc-act-btn is-delete" title="Delete or deactivate" aria-label="Delete or deactivate" data-card-action="delete" data-id="' + card.id + '"><i class="fas fa-trash-alt"></i></button>' +
      '</div></td></tr>';
  }

  function renderCards(nextCards, nextPrimary) {
    cards = Array.isArray(nextCards) ? nextCards.slice() : cards;
    if (Array.isArray(nextPrimary)) primaryCards = nextPrimary.slice();
    currentPage = 1;
    applyFilters();
  }

  function refreshBankFilters() {
    var $menu = $('#ccFilterMenu');
    $menu.find('[data-filter-bank]').not('[data-filter-bank="all"]').remove();
    banks.forEach(function (bank) {
      $menu.append('<a class="dropdown-item" href="#" data-filter-bank="' + bank.id + '">' + escapeHtml(bank.name) + '</a>');
    });
    $menu.find('[data-filter-bank]').removeClass('is-active');
    $menu.find('[data-filter-bank="' + filterBank + '"]').addClass('is-active');
    $menu.find('[data-filter-status]').removeClass('is-active');
    $menu.find('[data-filter-status="' + filterStatus + '"]').addClass('is-active');
    $menu.find('[data-filter-type]').removeClass('is-active');
    $menu.find('[data-filter-type="' + filterType + '"]').addClass('is-active');
  }

  function fillPrimaryCards(selectedId) {
    var html = '<option value="">Select primary card</option>';
    primaryCards.forEach(function (card) {
      html += '<option value="' + card.id + '">' + escapeHtml(card.label || card.card_name) + '</option>';
    });
    $('#ccParentCard').html(html);
    if (selectedId) $('#ccParentCard').val(String(selectedId));
  }

  function currentCardType() {
    return String($('#ccAddCardForm input[name="card_type"]:checked').val() || 'credit');
  }

  function syncAddonFields() {
    var isAddon = currentCardType() === 'addon';
    $('#ccPrimaryCardField').prop('hidden', !isAddon);
    $('#ccCreditLimit, #ccAvailableLimit').prop('readonly', isAddon && modalMode !== 'view');
    if (!isAddon) {
      $('#ccParentCard').val('');
      return;
    }
    var parentId = parseInt($('#ccParentCard').val(), 10) || 0;
    var parent = null;
    primaryCards.forEach(function (card) {
      if (Number(card.id) === parentId) parent = card;
    });
    if (parent && modalMode !== 'view') {
      $('#ccCreditLimit').val(formatInrInput(parent.credit_limit));
      if (!$('#ccAvailableLimit').val()) {
        $('#ccAvailableLimit').val(formatInrInput(parent.available_limit));
      }
      if (parent.statement_day && !$('#ccStatementDay').val()) $('#ccStatementDay').val(parent.statement_day);
      if (parent.due_day && !$('#ccDueDay').val()) $('#ccDueDay').val(parent.due_day);
    }
  }

  function findBankByName(name) {
    var key = String(name || '').trim().replace(/\s+/g, ' ').toLowerCase();
    if (!key) return null;
    for (var i = 0; i < banks.length; i++) {
      if (String(banks[i].name || '').trim().replace(/\s+/g, ' ').toLowerCase() === key) return banks[i];
    }
    return null;
  }

  function closeBankMenu() {
    $('#ccBankMenu').attr('hidden', true).empty();
    $('#ccCardBank').attr('aria-expanded', 'false');
    bankHighlight = -1;
  }

  function renderBankMenu() {
    var query = String($('#ccCardBank').val() || '').trim();
    var key = query.toLowerCase();
    var matches = banks.filter(function (bank) {
      return !key || String(bank.name || '').toLowerCase().indexOf(key) !== -1;
    });
    var html = '';
    matches.forEach(function (bank, index) {
      html += '<button type="button" class="cc-bank-option' + (index === bankHighlight ? ' is-active' : '') + '" data-bank-id="' + bank.id + '">' + escapeHtml(bank.name) + '</button>';
    });
    if (!matches.length) {
      html += '<div class="cc-bank-empty">No matching banks</div>';
    }
    if (query && !findBankByName(query)) {
      html += '<button type="button" class="cc-bank-create" data-create-bank="1">+ Create "' + escapeHtml(query) + '"</button>';
    }
    $('#ccBankMenu').html(html).removeAttr('hidden');
    $('#ccCardBank').attr('aria-expanded', 'true');
  }

  function selectBank(bank) {
    if (!bank) return;
    $('#ccCardBankId').val(bank.id);
    $('#ccCardBank').val(bank.name);
    closeBankMenu();
  }

  function setCardType(type) {
    $('#ccAddCardForm .cc-type-pill').removeClass('is-active');
    $('#ccAddCardForm input[name="card_type"][value="' + type + '"]').prop('checked', true)
      .closest('.cc-type-pill').addClass('is-active');
    syncAddonFields();
  }

  function setStatus(status) {
    var active = status !== 'inactive';
    $('#ccCardStatus').val(active ? 'active' : 'inactive');
    $('#ccStatusDot').toggleClass('is-active', active).toggleClass('is-inactive', !active);
  }

  function setModalMode(mode) {
    modalMode = mode;
    $('#ccAddCardModal').toggleClass('is-view', mode === 'view');
    $('#ccAddCardModalTitle').text(mode === 'edit' ? 'Edit Credit Card' : (mode === 'view' ? 'View Credit Card' : 'Add New Credit Card'));
    $('.cc-add-sub').text(mode === 'view' ? 'Review the saved credit card details.' : (mode === 'edit' ? 'Update this credit card and keep bills, payments and rewards in sync.' : 'Add a new credit card to manage bills, payments and rewards.'));
    $('#ccSaveCardLabel').text(mode === 'edit' ? 'Update Card' : 'Save Card');
    $('#ccAddCardForm').find('input, select, textarea').prop('disabled', mode === 'view');
    $('#ccCardBankId').prop('disabled', false);
    syncAddonFields();
  }

  function resetAddCardForm() {
    var form = document.getElementById('ccAddCardForm');
    if (form) form.reset();
    $('#ccCardId').val('');
    $('#ccCardBankId').val('');
    $('#ccHolderName').val('');
    $('#ccStatementDay').val('');
    $('#ccDueDay').val('');
    $('#ccCardRemarks').val('');
    fillPrimaryCards('');
    setCardType('credit');
    setStatus('active');
    closeBankMenu();
    setModalMode('add');
  }

  function fillCardForm(card) {
    $('#ccCardId').val(card.id || '');
    $('#ccCardName').val(card.card_name || '');
    $('#ccCardBankId').val(card.bank_id || '');
    $('#ccCardBank').val(card.bank_name || '');
    $('#ccCardLast4').val(String(card.last4 || ''));
    $('#ccHolderName').val(card.holder_name || '');
    $('#ccStatementDay').val(card.statement_day || '');
    $('#ccDueDay').val(card.due_day || '');
    $('#ccCardRemarks').val(card.remarks || '');
    fillPrimaryCards(card.parent_card_id || '');
    setCardType(card.card_type === 'addon' ? 'addon' : 'credit');
    $('#ccCreditLimit').val(formatInrInput(card.credit_limit));
    $('#ccAvailableLimit').val(formatInrInput(card.available_limit));
    setStatus(card.status);
    syncAddonFields();
  }

  function openCardModal(mode, id) {
    if (mode === 'add') {
      resetAddCardForm();
      $('#ccAddCardModal').modal('show');
      return;
    }
    request('get', { id: id }).done(function (res) {
      if (!res || !res.success || !res.card) {
        notify('error', 'Unable to load card', (res && res.message) || 'Credit card not found.');
        return;
      }
      if (Array.isArray(res.primary_cards)) primaryCards = res.primary_cards.slice();
      resetAddCardForm();
      fillCardForm(res.card);
      setModalMode(mode);
      $('#ccAddCardModal').modal('show');
    }).fail(function (xhr) {
      var message = (xhr && xhr.responseJSON && xhr.responseJSON.message) || 'Could not load the credit card.';
      notify('error', 'Unable to load card', message);
    });
  }

  function validateCardForm() {
    var cardName = String($('#ccCardName').val() || '').trim();
    var bankId = parseInt($('#ccCardBankId').val(), 10) || 0;
    var typedBank = String($('#ccCardBank').val() || '').trim();
    var last4 = String($('#ccCardLast4').val() || '').trim();
    var holder = String($('#ccHolderName').val() || '').trim();
    var statementDay = String($('#ccStatementDay').val() || '').trim();
    var dueDay = String($('#ccDueDay').val() || '').trim();
    var cardType = currentCardType();
    var parentId = parseInt($('#ccParentCard').val(), 10) || 0;
    var credit = parseMoney($('#ccCreditLimit').val());
    var available = parseMoney($('#ccAvailableLimit').val());
    if (!cardName) return 'Card name is required.';
    if (!holder) return 'Card holder name is required.';
    if (!bankId || !findBankByName(typedBank) || Number(findBankByName(typedBank).id) !== bankId) {
      return 'Please select a bank from the list, or create a new bank.';
    }
    if (!/^\d{4}$/.test(last4)) return 'Enter exactly four digits for the card number.';
    if (!/^\d{1,2}$/.test(statementDay) || Number(statementDay) < 1 || Number(statementDay) > 31) {
      return 'Enter a valid statement generation day between 1 and 31.';
    }
    if (!/^\d{1,2}$/.test(dueDay) || Number(dueDay) < 1 || Number(dueDay) > 31) {
      return 'Enter a valid payment due day between 1 and 31.';
    }
    if (cardType === 'addon' && !parentId) return 'Select the primary credit card for this add-on card.';
    if (credit == null) return 'Enter a valid credit limit.';
    if (credit < 0) return 'Credit limit cannot be negative.';
    if (credit <= 0) return 'Credit limit must be greater than zero.';
    if (available == null) return 'Enter a valid available limit.';
    if (available < 0) return 'Available limit cannot be negative.';
    if (available > credit) return 'Available limit cannot be greater than the credit limit.';
    return '';
  }

  function openCreateBank(name) {
    $('#ccCreateBankName').val(String(name || '').trim());
    $('#ccCreateBankPopup').removeAttr('hidden');
    setTimeout(function () { $('#ccCreateBankName').trigger('focus'); }, 30);
  }

  function closeCreateBank() {
    $('#ccCreateBankPopup').attr('hidden', true);
    bankSaving = false;
    $('#ccCreateBankSave').prop('disabled', false);
  }

  function refreshBanksFromServer() {
    request('banks', {}).done(function (res) {
      if (res && Array.isArray(res.banks)) {
        banks = res.banks.slice();
        refreshBankFilters();
      }
    });
  }

  $('#ccAddCardBtn, .cc-open-add').on('click', function () {
    resetAddCardForm();
    refreshBanksFromServer();
  });

  $('#ccAddCardModal').on('hidden.bs.modal', function () {
    closeBankMenu();
    closeCreateBank();
    resetAddCardForm();
  });

  $('#ccCardSearch').on('input', function () {
    currentPage = 1;
    applyFilters();
  });

  $('#ccFilterMenu').on('click', '[data-filter-status], [data-filter-bank], [data-filter-type]', function (e) {
    e.preventDefault();
    var status = $(this).attr('data-filter-status');
    var bank = $(this).attr('data-filter-bank');
    var type = $(this).attr('data-filter-type');
    if (status) {
      filterStatus = status;
      $('#ccFilterMenu [data-filter-status]').removeClass('is-active');
      $(this).addClass('is-active');
    }
    if (bank) {
      filterBank = bank;
      $('#ccFilterMenu [data-filter-bank]').removeClass('is-active');
      $(this).addClass('is-active');
    }
    if (type) {
      filterType = type;
      $('#ccFilterMenu [data-filter-type]').removeClass('is-active');
      $(this).addClass('is-active');
    }
    currentPage = 1;
    applyFilters();
  });

  $('#ccCardPager').on('click', '[data-page]', function () {
    var page = String($(this).attr('data-page') || '');
    var total = filteredCards().length;
    var pages = Math.max(1, Math.ceil((total || 1) / pageSize));
    if (page === 'prev') currentPage = Math.max(1, currentPage - 1);
    else if (page === 'next') currentPage = Math.min(pages, currentPage + 1);
    else currentPage = parseInt(page, 10) || 1;
    applyFilters();
  });

  $('#ccExportCardsBtn').on('click', function () {
    var params = $.param({
      action: 'export',
      q: $('#ccCardSearch').val() || '',
      status: filterStatus,
      bank_id: filterBank,
      card_type: filterType,
      sort: sortKey
    });
    window.location.href = endpoint + '?' + params;
  });

  $('#ccSortMenu').on('click', '[data-sort]', function (e) {
    e.preventDefault();
    sortKey = String($(this).attr('data-sort') || '');
    $('#ccSortMenu [data-sort]').removeClass('is-active');
    $(this).addClass('is-active');
    currentPage = 1;
    applyFilters();
  });

  $(document).on('change', '#ccAddCardForm input[name="card_type"]', function () {
    setCardType(String($(this).val() || 'credit'));
  });

  $('#ccParentCard').on('change', function () {
    $('#ccAvailableLimit').val('');
    syncAddonFields();
  });

  $('#ccStatementDay, #ccDueDay').on('input', function () {
    this.value = String(this.value || '').replace(/\D+/g, '').slice(0, 2);
  });

  $('#ccCardStatus').on('change', function () {
    setStatus(String($(this).val() || 'active'));
  });

  $('#ccCardLast4').on('input', function () {
    this.value = String(this.value || '').replace(/\D+/g, '').slice(0, 4);
  });

  $('#ccCreditLimit, #ccAvailableLimit').on('input', function () {
    this.value = formatInrInput(this.value);
  });

  $('#ccCardBank').on('focus input', function () {
    if (modalMode === 'view') return;
    var typed = String($(this).val() || '');
    var selected = findBankByName(typed);
    $('#ccCardBankId').val(selected ? selected.id : '');
    bankHighlight = -1;
    renderBankMenu();
  });

  $('#ccCardBank').on('keydown', function (e) {
    var $options = $('#ccBankMenu .cc-bank-option, #ccBankMenu .cc-bank-create');
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      e.preventDefault();
      if ($('#ccBankMenu').attr('hidden')) renderBankMenu();
      $options = $('#ccBankMenu .cc-bank-option, #ccBankMenu .cc-bank-create');
      if (!$options.length) return;
      bankHighlight += e.key === 'ArrowDown' ? 1 : -1;
      if (bankHighlight < 0) bankHighlight = $options.length - 1;
      if (bankHighlight >= $options.length) bankHighlight = 0;
      $options.removeClass('is-active').eq(bankHighlight).addClass('is-active');
    } else if (e.key === 'Enter') {
      if (!$('#ccBankMenu').attr('hidden')) {
        e.preventDefault();
        var $active = $options.filter('.is-active').first();
        if (!$active.length) $active = $options.first();
        if ($active.hasClass('cc-bank-create')) openCreateBank($('#ccCardBank').val());
        else if ($active.data('bank-id')) selectBank({ id: $active.data('bank-id'), name: $active.text() });
      }
    } else if (e.key === 'Escape') {
      closeBankMenu();
    }
  });

  $('#ccBankMenu').on('mousedown', '.cc-bank-option', function (e) {
    e.preventDefault();
    selectBank({ id: $(this).data('bank-id'), name: $(this).text() });
  });

  $('#ccBankMenu').on('mousedown', '.cc-bank-create', function (e) {
    e.preventDefault();
    openCreateBank($('#ccCardBank').val());
  });

  $(document).on('mousedown', function (e) {
    if (!$(e.target).closest('#ccBankCombo').length) closeBankMenu();
  });

  $('#ccCreateBankClose, #ccCreateBankCancel').on('click', closeCreateBank);

  $('#ccCreateBankForm').on('submit', function (e) {
    e.preventDefault();
    if (bankSaving) return;
    var name = String($('#ccCreateBankName').val() || '').trim();
    if (!name) {
      notify('warning', 'Bank name required', 'Enter a bank name to continue.');
      return;
    }
    bankSaving = true;
    $('#ccCreateBankSave').prop('disabled', true);
    request('create_bank', { name: name }).done(function (res) {
      if (!res || !res.success || !res.bank) {
        if (res && res.bank) {
          banks = Array.isArray(res.banks) ? res.banks : banks;
          if (!findBankByName(res.bank.name)) banks.push(res.bank);
          selectBank(res.bank);
          refreshBankFilters();
        }
        notify('error', 'Could not create bank', (res && res.message) || 'Could not create the bank.');
        return;
      }
      banks = Array.isArray(res.banks) ? res.banks : banks.concat([res.bank]);
      selectBank(res.bank);
      refreshBankFilters();
      closeCreateBank();
      notify('success', 'Bank created', res.bank.name + ' is ready to use.');
    }).fail(function (xhr) {
      var message = (xhr && xhr.responseJSON && xhr.responseJSON.message) || 'Could not create the bank.';
      notify('error', 'Could not create bank', message);
    }).always(function () {
      bankSaving = false;
      $('#ccCreateBankSave').prop('disabled', false);
    });
  });

  $('#ccAddCardForm').on('submit', function (e) {
    e.preventDefault();
    if (modalMode === 'view' || saving) return;
    var error = validateCardForm();
    if (error) {
      notify('warning', 'Check card details', error);
      return;
    }
    saving = true;
    $('#ccSaveCardBtn').prop('disabled', true);
    request('save', {
      id: $('#ccCardId').val() || 0,
      card_name: $('#ccCardName').val(),
      bank_id: $('#ccCardBankId').val(),
      last4: $('#ccCardLast4').val(),
      holder_name: $('#ccHolderName').val(),
      card_type: currentCardType(),
      parent_card_id: currentCardType() === 'addon' ? ($('#ccParentCard').val() || 0) : 0,
      credit_limit: $('#ccCreditLimit').val(),
      available_limit: $('#ccAvailableLimit').val(),
      statement_day: $('#ccStatementDay').val(),
      due_day: $('#ccDueDay').val(),
      remarks: $('#ccCardRemarks').val(),
      status: $('#ccCardStatus').val()
    }).done(function (res) {
      if (!res || !res.success) {
        notify('error', 'Could not save card', (res && res.message) || 'Could not save the credit card.');
        return;
      }
      renderCards(res.cards || [], res.primary_cards || primaryCards);
      $('#ccAddCardModal').modal('hide');
      notify('success', modalMode === 'edit' ? 'Card updated' : 'Card saved', res.message || 'Credit card saved.');
    }).fail(function (xhr) {
      var message = (xhr && xhr.responseJSON && xhr.responseJSON.message) || 'Could not save the credit card.';
      notify('error', 'Could not save card', message);
    }).always(function () {
      saving = false;
      $('#ccSaveCardBtn').prop('disabled', false);
    });
  });

  $(document).on('click', '[data-card-action]', function () {
    var action = String($(this).attr('data-card-action') || '');
    var id = parseInt($(this).attr('data-id'), 10) || 0;
    if (!id) return;
    if (action === 'view' || action === 'edit') {
      openCardModal(action, id);
      return;
    }
    if (action !== 'delete') return;
    var card = null;
    cards.forEach(function (row) { if (Number(row.id) === id) card = row; });
    var blocked = card && (card.has_ledger || card.has_addons);
    if (blocked) {
      confirmAction('Deactivate card?', 'This card has financial records or linked add-on cards, so it cannot be deleted. Deactivate it instead?', 'Deactivate').then(function (result) {
        if (!result || !(result.isConfirmed || result.value === true)) return;
        request('deactivate', { id: id }).done(function (res) {
          if (!res || !res.success) {
            notify('error', 'Could not deactivate card', (res && res.message) || 'Could not deactivate the credit card.');
            return;
          }
          renderCards(res.cards || [], res.primary_cards || primaryCards);
          notify('success', 'Card deactivated', res.message || 'Credit card deactivated.');
        }).fail(function (xhr) {
          var message = (xhr && xhr.responseJSON && xhr.responseJSON.message) || 'Could not deactivate the credit card.';
          notify('error', 'Could not deactivate card', message);
        });
      });
      return;
    }
    confirmAction('Delete card?', 'This credit card will be removed from the register.', 'Delete').then(function (result) {
      if (!result || !(result.isConfirmed || result.value === true)) return;
      request('delete', { id: id }).done(function (res) {
        if (!res || !res.success) {
          if (res && res.can_deactivate) {
            confirmAction('Deactivate card?', res.message || 'This card cannot be deleted. Deactivate it instead?', 'Deactivate').then(function (again) {
              if (!again || !(again.isConfirmed || again.value === true)) return;
              request('deactivate', { id: id }).done(function (done) {
                if (!done || !done.success) {
                  notify('error', 'Could not deactivate card', (done && done.message) || 'Could not deactivate the credit card.');
                  return;
                }
                renderCards(done.cards || [], done.primary_cards || primaryCards);
                notify('success', 'Card deactivated', done.message || 'Credit card deactivated.');
              });
            });
            return;
          }
          notify('error', 'Could not delete card', (res && res.message) || 'Could not delete the credit card.');
          return;
        }
        renderCards(res.cards || [], res.primary_cards || primaryCards);
        notify('success', 'Card deleted', res.message || 'Credit card deleted.');
      }).fail(function (xhr) {
        var payload = xhr && xhr.responseJSON ? xhr.responseJSON : null;
        if (payload && payload.can_deactivate) {
          confirmAction('Deactivate card?', payload.message || 'This card cannot be deleted. Deactivate it instead?', 'Deactivate').then(function (again) {
            if (!again || !(again.isConfirmed || again.value === true)) return;
            request('deactivate', { id: id }).done(function (done) {
              if (!done || !done.success) {
                notify('error', 'Could not deactivate card', (done && done.message) || 'Could not deactivate the credit card.');
                return;
              }
              renderCards(done.cards || [], done.primary_cards || primaryCards);
              notify('success', 'Card deactivated', done.message || 'Credit card deactivated.');
            });
          });
          return;
        }
        var message = (payload && payload.message) || 'Could not delete the credit card.';
        notify('error', 'Could not delete card', message);
      });
    });
  });

  $('#ccFilterMenu [data-filter-status]').removeClass('is-active');
  $('#ccFilterMenu [data-filter-status="' + filterStatus + '"]').addClass('is-active');
  applyFilters();
})(jQuery);
</script>
JS;

$ccPageTitle = 'Card List';
$ccBodyClass = 'cc-cards-list-page';
include __DIR__ . '/_layout.php';
