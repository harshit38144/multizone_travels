<?php
/**
 * Credit Card Management Dashboard — live limits, dues, payments and rewards.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['role']) || (string) $_SESSION['role'] !== '1') {
    header('Location: ../index.php');
    exit;
}
require_once __DIR__ . '/../connection.php';
require_once __DIR__ . '/includes/credit_card_dashboard_db.php';
require_once __DIR__ . '/includes/credit_card_nav.php';

ccEnsureCreditCardTables($conn);
$filters = ccDashboardFiltersFromRequest($_GET);
$dashboard = ccBuildDashboardData($conn, $filters);
$kpis = $dashboard['kpis'];
$charts = $dashboard['charts'];
$widgets = $dashboard['widgets'];
$totals = $dashboard['totals'];
$years = $dashboard['years'];
if ($filters['fy'] !== '' && !in_array($filters['fy'], $years, true)) {
    $years[] = $filters['fy'];
    rsort($years);
}
$dateFromLabel = $filters['date_from'] !== '' ? ccFormatDateDmy($filters['date_from']) : '';
$dateToLabel = $filters['date_to'] !== '' ? ccFormatDateDmy($filters['date_to']) : '';
$isEmbed = isset($_GET['mz_embed']) && (string) $_GET['mz_embed'] === '1';
$ccNavItems = ccCreditCardNavItems();

function ccDashEmpty($message): string
{
    return '<div class="cc-empty">' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</div>';
}

ob_start();
?>
<div class="cc-dash">
    <div class="cc-dash-head">
        <div>
            <h1 class="cc-dash-title">Credit Card Management</h1>
            <p class="cc-dash-sub">Overview of limits, dues, payments and rewards across all cards</p>
        </div>
        <div class="cc-dash-actions">
            <a href="credit_cards/bill_history.php" class="btn btn-cc-ghost">
                <i class="fas fa-file-invoice mr-1"></i>Bill History
            </a>
            <a href="credit_cards/cards.php" class="btn btn-cc-solid">
                <i class="fas fa-plus mr-1"></i>Add Card
            </a>
        </div>
    </div>

    <?php if ($ccNavItems): ?>
    <nav class="cc-nav-grid" aria-label="Credit Card modules">
        <?php foreach ($ccNavItems as $item): ?>
            <a class="cc-nav-card tone-<?= htmlspecialchars($item['tone'], ENT_QUOTES, 'UTF-8') ?>"
               href="<?= htmlspecialchars($item['href'], ENT_QUOTES, 'UTF-8') ?>"
               data-mz-tab-title="<?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?>">
                <span class="cc-nav-icon"><i class="fas <?= htmlspecialchars($item['icon'], ENT_QUOTES, 'UTF-8') ?>"></i></span>
                <span class="cc-nav-label"><?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?></span>
            </a>
        <?php endforeach; ?>
    </nav>
    <?php endif; ?>

    <form class="cc-dash-filters" method="get" action="credit_cards/dashboard.php">
        <?php if ($isEmbed): ?>
            <input type="hidden" name="mz_embed" value="1">
        <?php endif; ?>
        <div class="cc-dash-select">
            <select name="fy" aria-label="Financial Year Filter">
                <option value="">All Years</option>
                <?php foreach ($years as $year): ?>
                    <option value="<?= htmlspecialchars($year, ENT_QUOTES, 'UTF-8') ?>"<?= $year === $filters['fy'] ? ' selected' : '' ?>><?= htmlspecialchars($year, ENT_QUOTES, 'UTF-8') ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <input type="text" name="date_from" class="cc-dash-date" id="ccDashDateFrom" placeholder="From DD/MM/YYYY" maxlength="10" value="<?= htmlspecialchars($dateFromLabel, ENT_QUOTES, 'UTF-8') ?>">
        <input type="text" name="date_to" class="cc-dash-date" id="ccDashDateTo" placeholder="To DD/MM/YYYY" maxlength="10" value="<?= htmlspecialchars($dateToLabel, ENT_QUOTES, 'UTF-8') ?>">
        <button type="submit" class="btn btn-cc-solid">Apply</button>
        <a href="credit_cards/dashboard.php" class="btn btn-cc-ghost">Reset Filters</a>
    </form>

    <div class="cc-kpi-grid">
        <?php foreach ($kpis as $kpi): ?>
            <a class="cc-kpi tone-<?= htmlspecialchars($kpi['tone'], ENT_QUOTES, 'UTF-8') ?>" href="<?= htmlspecialchars($kpi['href'], ENT_QUOTES, 'UTF-8') ?>">
                <div class="cc-kpi-icon"><i class="fas <?= htmlspecialchars($kpi['icon'], ENT_QUOTES, 'UTF-8') ?>"></i></div>
                <div class="cc-kpi-label"><?= htmlspecialchars($kpi['label'], ENT_QUOTES, 'UTF-8') ?></div>
                <div class="cc-kpi-value"><?= htmlspecialchars($kpi['value'], ENT_QUOTES, 'UTF-8') ?></div>
                <?php if ($kpi['sub'] !== ''): ?>
                    <div class="cc-kpi-sub"><?= htmlspecialchars($kpi['sub'], ENT_QUOTES, 'UTF-8') ?></div>
                <?php endif; ?>
            </a>
        <?php endforeach; ?>
    </div>

    <div class="cc-mid-grid">
        <div class="cc-panel">
            <div class="cc-panel-head">
                <h2>Bank-wise Outstanding Distribution</h2>
                <a href="credit_cards/card_ledger.php" class="cc-link">Card Ledger</a>
            </div>
            <?php if ($charts['bank_outstanding'] && (float) $totals['outstanding'] > 0): ?>
                <div class="cc-donut-wrap">
                    <div class="cc-donut-canvas">
                        <canvas id="ccOutstandingChart" height="220"></canvas>
                        <div class="cc-donut-center">
                            <span class="cc-donut-label">Total</span>
                            <span class="cc-donut-value"><?= htmlspecialchars(ccFormatInr($totals['outstanding']), ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                    </div>
                    <ul class="cc-donut-legend">
                        <?php foreach ($charts['bank_outstanding'] as $row): ?>
                            <li>
                                <span class="dot" style="background:<?= htmlspecialchars($row['color'], ENT_QUOTES, 'UTF-8') ?>"></span>
                                <span class="name"><?= htmlspecialchars($row['name'], ENT_QUOTES, 'UTF-8') ?></span>
                                <span class="amt"><?= htmlspecialchars($row['amount_label'], ENT_QUOTES, 'UTF-8') ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php else: ?>
                <?= ccDashEmpty('No outstanding balances to display.') ?>
            <?php endif; ?>
        </div>

        <div class="cc-panel">
            <div class="cc-panel-head">
                <h2>Monthly Payment Comparison</h2>
            </div>
            <?php if (array_sum($charts['bill_trend']) > 0 || array_sum($charts['payment_trend']) > 0): ?>
                <div class="cc-bar-wrap">
                    <canvas id="ccBillsPaymentsChart" height="220"></canvas>
                </div>
            <?php else: ?>
                <?= ccDashEmpty('No monthly bill or payment totals in this period.') ?>
            <?php endif; ?>
        </div>

        <div class="cc-panel">
            <div class="cc-panel-head">
                <h2>Credit Utilization %</h2>
            </div>
            <?php if ($widgets['card_outstanding']): ?>
            <div class="cc-gauge-wrap">
                <canvas id="ccUtilizationChart" height="160"></canvas>
                <div class="cc-gauge-center">
                    <div class="cc-gauge-pct"><?= htmlspecialchars(number_format((float) $totals['utilization_pct'], 1), ENT_QUOTES, 'UTF-8') ?>%</div>
                    <div class="cc-gauge-caption">Utilization</div>
                </div>
                <div class="cc-gauge-meta">
                    <div>
                        <span class="k">Total Limit</span>
                        <span class="v"><?= htmlspecialchars(ccFormatInr($totals['limit']), ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                    <div>
                        <span class="k">Used Limit</span>
                        <span class="v"><?= htmlspecialchars(ccFormatInr($totals['utilized']), ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                </div>
            </div>
            <?php else: ?>
                <?= ccDashEmpty('No credit utilization data.') ?>
            <?php endif; ?>
        </div>

        <div class="cc-panel">
            <div class="cc-panel-head">
                <h2>Upcoming Payment Due Dates</h2>
                <a href="credit_cards/bill_history.php?status=unpaid" class="cc-link">View All</a>
            </div>
            <div class="cc-alerts">
                <?php if ($widgets['upcoming']): ?>
                    <?php foreach ($widgets['upcoming'] as $bill): ?>
                        <a class="cc-alert-item" href="credit_cards/bill_history.php?card_id=<?= (int) $bill['card_id'] ?>">
                            <div class="cc-alert-ico tone-soon-ico"><i class="fas fa-bell"></i></div>
                            <div class="cc-alert-meta">
                                <div class="name"><?= htmlspecialchars($bill['card_name'], ENT_QUOTES, 'UTF-8') ?></div>
                                <div class="sub">Due <?= htmlspecialchars($bill['due_date_label'], ENT_QUOTES, 'UTF-8') ?></div>
                            </div>
                            <div class="cc-alert-amt"><?= htmlspecialchars($bill['pending_amount_label'], ENT_QUOTES, 'UTF-8') ?></div>
                        </a>
                    <?php endforeach; ?>
                <?php else: ?>
                    <?= ccDashEmpty('No upcoming payment due dates.') ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="cc-chart-grid">
        <div class="cc-panel">
            <div class="cc-panel-head"><h2>Monthly Bill Trends</h2></div>
            <?php if (array_sum($charts['bill_trend']) > 0): ?>
                <div class="cc-bar-wrap"><canvas id="ccBillTrendChart" height="220"></canvas></div>
            <?php else: ?>
                <?= ccDashEmpty('No monthly bill trend data.') ?>
            <?php endif; ?>
        </div>
        <div class="cc-panel">
            <div class="cc-panel-head"><h2>Monthly Payment Trends</h2></div>
            <?php if (array_sum($charts['payment_trend']) > 0): ?>
                <div class="cc-bar-wrap"><canvas id="ccPaymentTrendChart" height="220"></canvas></div>
            <?php else: ?>
                <?= ccDashEmpty('No monthly payment trend data.') ?>
            <?php endif; ?>
        </div>
        <div class="cc-panel">
            <div class="cc-panel-head"><h2>Credit Limit Distribution</h2></div>
            <?php if (array_sum(array_column($charts['limit_distribution'], 'value')) > 0): ?>
                <div class="cc-bar-wrap"><canvas id="ccLimitChart" height="220"></canvas></div>
            <?php else: ?>
                <?= ccDashEmpty('No credit limits to display.') ?>
            <?php endif; ?>
        </div>
        <div class="cc-panel">
            <div class="cc-panel-head"><h2>Card-wise Credit Utilization</h2></div>
            <?php if ($charts['card_utilization']): ?>
                <div class="cc-bar-wrap"><canvas id="ccCardUtilChart" height="220"></canvas></div>
            <?php else: ?>
                <?= ccDashEmpty('No card utilization data.') ?>
            <?php endif; ?>
        </div>
    </div>

    <div class="cc-widget-grid">
        <div class="cc-panel">
            <div class="cc-panel-head">
                <h2>Overdue Bills</h2>
                <a href="credit_cards/bill_history.php?status=overdue" class="cc-link">View All</a>
            </div>
            <div class="cc-alerts">
                <?php if ($widgets['overdue']): ?>
                    <?php foreach ($widgets['overdue'] as $bill): ?>
                        <a class="cc-alert-item" href="credit_cards/bill_history.php?status=overdue&amp;card_id=<?= (int) $bill['card_id'] ?>">
                            <div class="cc-alert-ico tone-overdue-ico"><i class="fas fa-exclamation-triangle"></i></div>
                            <div class="cc-alert-meta">
                                <div class="name"><?= htmlspecialchars($bill['card_name'], ENT_QUOTES, 'UTF-8') ?></div>
                                <div class="sub">Due <?= htmlspecialchars($bill['due_date_label'], ENT_QUOTES, 'UTF-8') ?></div>
                            </div>
                            <div class="cc-alert-amt"><?= htmlspecialchars($bill['pending_amount_label'], ENT_QUOTES, 'UTF-8') ?></div>
                        </a>
                    <?php endforeach; ?>
                <?php else: ?>
                    <?= ccDashEmpty('No overdue bills.') ?>
                <?php endif; ?>
            </div>
        </div>
        <div class="cc-panel">
            <div class="cc-panel-head">
                <h2>Recent Payments</h2>
                <a href="credit_cards/payment_history.php?status=posted" class="cc-link">View All</a>
            </div>
            <div class="cc-alerts">
                <?php if ($widgets['recent_payments']): ?>
                    <?php foreach ($widgets['recent_payments'] as $payment): ?>
                        <a class="cc-alert-item" href="credit_cards/payment_history.php?card_id=<?= (int) $payment['card_id'] ?>&amp;bill_id=<?= (int) $payment['bill_id'] ?>">
                            <div class="cc-alert-ico tone-paid-ico"><i class="fas fa-receipt"></i></div>
                            <div class="cc-alert-meta">
                                <div class="name"><?= htmlspecialchars($payment['card_name'], ENT_QUOTES, 'UTF-8') ?></div>
                                <div class="sub"><?= htmlspecialchars($payment['payment_date_label'] . ' · ' . $payment['payment_method_label'], ENT_QUOTES, 'UTF-8') ?></div>
                            </div>
                            <div class="cc-alert-amt"><?= htmlspecialchars($payment['amount_label'], ENT_QUOTES, 'UTF-8') ?></div>
                        </a>
                    <?php endforeach; ?>
                <?php else: ?>
                    <?= ccDashEmpty('No confirmed payments yet.') ?>
                <?php endif; ?>
            </div>
        </div>
        <div class="cc-panel">
            <div class="cc-panel-head">
                <h2>Recent Monthly Statements</h2>
                <a href="credit_cards/bill_history.php" class="cc-link">View All</a>
            </div>
            <div class="cc-alerts">
                <?php if ($widgets['recent_statements']): ?>
                    <?php foreach ($widgets['recent_statements'] as $bill): ?>
                        <a class="cc-alert-item" href="credit_cards/bill_history.php?card_id=<?= (int) $bill['card_id'] ?>">
                            <div class="cc-alert-ico tone-soon-ico"><i class="fas fa-file-invoice"></i></div>
                            <div class="cc-alert-meta">
                                <div class="name"><?= htmlspecialchars($bill['card_name'], ENT_QUOTES, 'UTF-8') ?></div>
                                <div class="sub"><?= htmlspecialchars($bill['bill_month_label'] . ' · ' . $bill['bill_date_label'], ENT_QUOTES, 'UTF-8') ?></div>
                            </div>
                            <div class="cc-alert-amt"><?= htmlspecialchars($bill['new_charge_label'], ENT_QUOTES, 'UTF-8') ?></div>
                        </a>
                    <?php endforeach; ?>
                <?php else: ?>
                    <?= ccDashEmpty('No monthly statements in this period.') ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="cc-panel cc-table-panel">
        <div class="cc-panel-head">
            <h2>Card-wise Outstanding Balances</h2>
            <a href="credit_cards/cards.php" class="cc-link">Manage Cards</a>
        </div>
        <?php if ($widgets['card_outstanding']): ?>
            <div class="cc-table-wrap">
                <table class="cc-table">
                    <thead>
                        <tr>
                            <th>Card Name</th>
                            <th>Bank</th>
                            <th>Credit Limit</th>
                            <th>Available Limit</th>
                            <th>Utilized Limit</th>
                            <th>Utilization</th>
                            <th>Outstanding</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($widgets['card_outstanding'] as $row): ?>
                            <tr>
                                <td>
                                    <div class="cc-card-name">
                                        <span class="cc-card-avatar"><?= htmlspecialchars(strtoupper(substr($row['name'], 0, 1)), ENT_QUOTES, 'UTF-8') ?></span>
                                        <strong><?= htmlspecialchars($row['name'], ENT_QUOTES, 'UTF-8') ?></strong>
                                    </div>
                                </td>
                                <td><?= htmlspecialchars($row['bank'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars(ccFormatInr($row['limit']), ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars(ccFormatInr($row['available']), ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars(ccFormatInr($row['utilized']), ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars(number_format((float) $row['utilization'], 1), ENT_QUOTES, 'UTF-8') ?>%</td>
                                <td><a class="cc-link" href="credit_cards/card_ledger.php?card_id=<?= (int) $row['id'] ?>"><?= htmlspecialchars($row['amount_label'], ENT_QUOTES, 'UTF-8') ?></a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <?= ccDashEmpty('No card balances to display.') ?>
        <?php endif; ?>
        <div class="cc-table-foot">
            <a href="credit_cards/cards.php" class="btn btn-cc-view-all">
                <i class="fas fa-credit-card mr-1"></i>View All Cards
            </a>
        </div>
    </div>
</div>
<?php
$ccBodyHtml = ob_get_clean();

$ccExtraHead = <<<'CSS'
<style>
.cc-dash {
    --cc-red: #e11d2e;
    --cc-border: #e7ebf1;
    --cc-text: #0f172a;
    --cc-muted: #64748b;
    --cc-bg: #f6f8fb;
    padding: .35rem 0 1.5rem;
}
.cc-dash-head {
    display: flex; align-items: flex-start; justify-content: space-between;
    gap: 1rem; flex-wrap: wrap; margin-bottom: 1rem;
}
.cc-dash-title {
    margin: 0; font-size: 1.35rem; font-weight: 700; color: var(--cc-text);
}
.cc-dash-sub {
    margin: .25rem 0 0; color: var(--cc-muted); font-size: .86rem;
}
.cc-dash-actions, .cc-dash-filters { display: flex; gap: .5rem; flex-wrap: wrap; align-items: center; }
.cc-dash-filters { margin-bottom: .9rem; }

.cc-nav-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(100px, 1fr));
    gap: .5rem;
    margin: 0 0 1rem;
    width: 100%;
    overflow: visible;
}
.cc-nav-card {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: .38rem;
    min-width: 0;
    min-height: 84px;
    padding: .55rem .3rem .5rem;
    background: #fff;
    border: 0;
    border-radius: 12px;
    color: var(--cc-text);
    text-decoration: none;
    box-shadow:
        0 1px 1px rgba(15,23,42,.04),
        0 4px 8px rgba(15,23,42,.05),
        0 10px 18px rgba(15,23,42,.045);
    transition: transform .18s ease, box-shadow .18s ease, background-color .18s ease, color .18s ease;
}
.cc-nav-card:hover,
.cc-nav-card:focus {
    transform: translateY(-3px);
    background: #fff;
    color: var(--cc-text);
    text-decoration: none;
    outline: none;
    box-shadow:
        0 2px 4px rgba(15,23,42,.06),
        0 8px 16px rgba(15,23,42,.08),
        0 16px 28px rgba(225,29,46,.08);
}
.cc-nav-icon {
    width: 32px;
    height: 32px;
    border-radius: 10px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: .86rem;
    box-shadow: inset 0 1px 0 rgba(255,255,255,.7), 0 1px 2px rgba(15,23,42,.06);
}
.cc-nav-card.tone-blue .cc-nav-icon { background: #dbeafe; color: #2563eb; }
.cc-nav-card.tone-indigo .cc-nav-icon { background: #e0e7ff; color: #4f46e5; }
.cc-nav-card.tone-orange .cc-nav-icon { background: #ffedd5; color: #ea580c; }
.cc-nav-card.tone-green .cc-nav-icon { background: #dcfce7; color: #16a34a; }
.cc-nav-card.tone-teal .cc-nav-icon { background: #ccfbf1; color: #0d9488; }
.cc-nav-card.tone-purple .cc-nav-icon { background: #ede9fe; color: #7c3aed; }
.cc-nav-card.tone-rose .cc-nav-icon { background: #ffe4e6; color: #e11d48; }
.cc-nav-card.tone-amber .cc-nav-icon { background: #fef3c7; color: #d97706; }
.cc-nav-card.tone-sky .cc-nav-icon { background: #e0f2fe; color: #0284c7; }
.cc-nav-card.tone-red .cc-nav-icon { background: #fee2e2; color: #dc2626; }
.cc-nav-card.tone-slate .cc-nav-icon { background: #e2e8f0; color: #475569; }
.cc-nav-label {
    display: block;
    width: 100%;
    font-size: .68rem;
    font-weight: 650;
    line-height: 1.2;
    text-align: center;
    color: #1e293b;
    overflow-wrap: break-word;
    word-break: normal;
}
.cc-dash-select select, .cc-dash-date {
    height: 36px; border: 1px solid #cbd5e1; border-radius: 8px; background: #fff;
    padding: 0 .75rem; font-size: .82rem; color: #334155;
}
.btn-cc-ghost {
    border: 1px solid #cbd5e1; background: #fff; color: #475569;
    border-radius: 8px; font-weight: 600; font-size: .82rem; padding: .4rem .85rem;
}
.btn-cc-solid {
    background: var(--cc-red); border: 1px solid var(--cc-red); color: #fff;
    border-radius: 8px; font-weight: 600; font-size: .82rem; padding: .4rem .85rem;
}
.btn-cc-solid:hover { background: #c81a28; border-color: #c81a28; color: #fff; }

.cc-kpi-grid {
    display: grid;
    grid-template-columns: repeat(6, minmax(0, 1fr));
    gap: .65rem;
    margin-bottom: .9rem;
}
.cc-kpi {
    background: #fff; border: 1px solid var(--cc-border); border-radius: 12px;
    padding: .75rem .8rem; box-shadow: 0 1px 2px rgba(15,23,42,.04);
    min-width: 0; text-decoration: none; color: inherit; display: block;
}
.cc-kpi:hover { border-color: #fecdd3; text-decoration: none; color: inherit; }
.cc-kpi-icon {
    width: 30px; height: 30px; border-radius: 8px;
    display: inline-flex; align-items: center; justify-content: center;
    font-size: .85rem; margin-bottom: .45rem;
}
.cc-kpi.tone-blue .cc-kpi-icon { background: #dbeafe; color: #2563eb; }
.cc-kpi.tone-purple .cc-kpi-icon { background: #ede9fe; color: #7c3aed; }
.cc-kpi.tone-orange .cc-kpi-icon { background: #ffedd5; color: #ea580c; }
.cc-kpi.tone-red .cc-kpi-icon { background: #fee2e2; color: #dc2626; }
.cc-kpi.tone-green .cc-kpi-icon { background: #dcfce7; color: #16a34a; }
.cc-kpi.tone-rose .cc-kpi-icon { background: #ffe4e6; color: #e11d48; }
.cc-kpi.tone-teal .cc-kpi-icon { background: #ccfbf1; color: #0d9488; }
.cc-kpi.tone-sky .cc-kpi-icon { background: #e0f2fe; color: #0284c7; }
.cc-kpi-label {
    font-size: .68rem; font-weight: 600; color: var(--cc-muted);
    text-transform: uppercase; letter-spacing: .03em; line-height: 1.25;
    margin-bottom: .2rem;
}
.cc-kpi-value {
    font-size: 1.05rem; font-weight: 750; color: var(--cc-text); line-height: 1.2;
    word-break: break-word;
}
.cc-kpi-sub { font-size: .7rem; color: var(--cc-muted); margin-top: .15rem; }

.cc-mid-grid, .cc-chart-grid, .cc-widget-grid {
    display: grid;
    gap: .75rem;
    margin-bottom: .9rem;
}
.cc-mid-grid { grid-template-columns: 1.15fr 1.15fr .9fr .95fr; }
.cc-chart-grid { grid-template-columns: repeat(4, minmax(0, 1fr)); }
.cc-widget-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
.cc-panel {
    background: #fff; border: 1px solid var(--cc-border); border-radius: 14px;
    padding: .9rem 1rem 1rem; box-shadow: 0 1px 2px rgba(15,23,42,.04);
    min-width: 0;
}
.cc-panel-head {
    display: flex; align-items: center; justify-content: space-between;
    gap: .5rem; margin-bottom: .75rem;
}
.cc-panel-head h2 {
    margin: 0; font-size: .95rem; font-weight: 700; color: var(--cc-text);
}
.cc-link {
    font-size: .78rem; font-weight: 600; color: #2563eb; text-decoration: none;
}
.cc-link:hover { text-decoration: underline; }
.cc-empty {
    min-height: 140px; display: flex; align-items: center; justify-content: center;
    text-align: center; color: var(--cc-muted); font-size: .84rem; padding: 1rem;
    background: #f8fafc; border: 1px dashed #e2e8f0; border-radius: 12px;
}

.cc-donut-wrap { display: grid; grid-template-columns: 1fr 1fr; gap: .75rem; align-items: center; }
.cc-donut-canvas { position: relative; height: 220px; }
.cc-donut-canvas canvas { width: 100% !important; height: 100% !important; }
.cc-donut-center {
    position: absolute; inset: 0; display: flex; flex-direction: column;
    align-items: center; justify-content: center; pointer-events: none;
}
.cc-donut-label { font-size: .68rem; color: var(--cc-muted); font-weight: 600; }
.cc-donut-value { font-size: .92rem; font-weight: 750; color: var(--cc-text); }
.cc-donut-legend { list-style: none; margin: 0; padding: 0; }
.cc-donut-legend li {
    display: grid; grid-template-columns: 10px 1fr auto; gap: .45rem;
    align-items: center; padding: .28rem 0; font-size: .76rem;
}
.cc-donut-legend .dot { width: 8px; height: 8px; border-radius: 50%; }
.cc-donut-legend .name { color: #334155; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.cc-donut-legend .amt { color: var(--cc-text); font-weight: 700; }

.cc-bar-wrap { position: relative; height: 230px; }
.cc-gauge-wrap { position: relative; text-align: center; padding-top: .25rem; }
.cc-gauge-wrap canvas { max-height: 140px; margin: 0 auto; }
.cc-gauge-center {
    position: absolute; left: 0; right: 0; top: 52px;
    display: flex; flex-direction: column; align-items: center;
}
.cc-gauge-pct { font-size: 1.45rem; font-weight: 800; color: var(--cc-text); line-height: 1; }
.cc-gauge-caption { font-size: .72rem; color: var(--cc-muted); font-weight: 600; margin-top: .15rem; }
.cc-gauge-meta {
    display: grid; grid-template-columns: 1fr 1fr; gap: .5rem;
    margin-top: .35rem; text-align: left;
}
.cc-gauge-meta > div {
    background: #f8fafc; border: 1px solid #eef2f7; border-radius: 10px; padding: .55rem .65rem;
}
.cc-gauge-meta .k { display: block; font-size: .68rem; color: var(--cc-muted); font-weight: 600; }
.cc-gauge-meta .v { display: block; font-size: .88rem; font-weight: 750; color: var(--cc-text); margin-top: .1rem; }

.cc-alerts { display: flex; flex-direction: column; gap: .7rem; max-height: 290px; overflow: auto; }
.cc-alert-item {
    display: flex; align-items: center; gap: .55rem;
    padding: .5rem .55rem; border: 1px solid #eef2f7; border-radius: 10px;
    background: #fafbfc; margin-bottom: .35rem; text-decoration: none; color: inherit;
}
.cc-alert-item:hover { text-decoration: none; color: inherit; border-color: #fecdd3; }
.cc-alert-ico {
    width: 28px; height: 28px; border-radius: 8px; flex: 0 0 28px;
    display: inline-flex; align-items: center; justify-content: center; font-size: .75rem;
}
.tone-overdue-ico { background: #fee2e2; color: #dc2626; }
.tone-soon-ico { background: #fef3c7; color: #d97706; }
.tone-paid-ico { background: #dcfce7; color: #16a34a; }
.cc-alert-meta { flex: 1 1 auto; min-width: 0; }
.cc-alert-meta .name { font-size: .8rem; font-weight: 700; color: var(--cc-text); }
.cc-alert-meta .sub { font-size: .7rem; color: var(--cc-muted); margin-top: .1rem; }
.cc-alert-amt { font-size: .8rem; font-weight: 750; color: var(--cc-text); white-space: nowrap; }

.cc-table-panel { padding-bottom: .85rem; }
.cc-table-wrap { overflow: auto; border: 1px solid var(--cc-border); border-radius: 12px; }
.cc-table {
    width: 100%; border-collapse: collapse; min-width: 980px; margin: 0; background: #fff;
}
.cc-table th {
    background: #f8fafc; color: #475569; font-size: .7rem; font-weight: 700;
    text-transform: uppercase; letter-spacing: .04em; padding: .6rem .7rem;
    border-bottom: 1px solid var(--cc-border); white-space: nowrap; text-align: left;
}
.cc-table td {
    padding: .65rem .7rem; font-size: .82rem; color: #1e293b;
    border-bottom: 1px solid #f1f5f9; vertical-align: middle;
}
.cc-table tr:last-child td { border-bottom: 0; }
.cc-card-name { display: flex; align-items: center; gap: .5rem; }
.cc-card-avatar {
    width: 28px; height: 28px; border-radius: 8px; background: #eff6ff; color: #2563eb;
    display: inline-flex; align-items: center; justify-content: center;
    font-size: .72rem; font-weight: 750;
}
.cc-table-foot { display: flex; justify-content: center; padding: .9rem 0 .15rem; }
.btn-cc-view-all {
    background: #2563eb; border: 1px solid #2563eb; color: #fff;
    border-radius: 8px; font-weight: 650; font-size: .82rem; padding: .45rem 1rem;
}
.btn-cc-view-all:hover { background: #1d4ed8; border-color: #1d4ed8; color: #fff; }

@media (max-width: 1399.98px) {
    .cc-kpi-grid { grid-template-columns: repeat(4, minmax(0, 1fr)); }
    .cc-mid-grid, .cc-chart-grid { grid-template-columns: 1fr 1fr; }
    .cc-widget-grid { grid-template-columns: 1fr 1fr; }
}
@media (max-width: 991.98px) {
    .cc-kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .cc-donut-wrap { grid-template-columns: 1fr; }
}
@media (max-width: 767.98px) {
    .cc-nav-grid { grid-template-columns: repeat(auto-fit, minmax(104px, 1fr)); }
    .cc-kpi-grid, .cc-mid-grid, .cc-chart-grid, .cc-widget-grid { grid-template-columns: 1fr; }
    .cc-dash-title { font-size: 1.15rem; }
}
</style>
CSS;

$bankLabels = array_column($charts['bank_outstanding'], 'name');
$bankValues = array_column($charts['bank_outstanding'], 'amount');
$bankColors = array_column($charts['bank_outstanding'], 'color');
$limitLabels = array_column($charts['limit_distribution'], 'name');
$limitValues = array_column($charts['limit_distribution'], 'value');
$limitColors = array_column($charts['limit_distribution'], 'color');
$utilLabels = array_column($charts['card_utilization'], 'name');
$utilValues = array_column($charts['card_utilization'], 'value');

$ccExtraFooter = '<script>
(function () {
  function maskDmy(el) {
    var digits = String(el.value || "").replace(/\\D+/g, "").slice(0, 8);
    if (digits.length >= 5) el.value = digits.slice(0, 2) + "/" + digits.slice(2, 4) + "/" + digits.slice(4);
    else if (digits.length >= 3) el.value = digits.slice(0, 2) + "/" + digits.slice(2);
    else el.value = digits;
  }
  var fromInput = document.getElementById("ccDashDateFrom");
  var toInput = document.getElementById("ccDashDateTo");
  if (fromInput) fromInput.addEventListener("input", function () { maskDmy(fromInput); });
  if (toInput) toInput.addEventListener("input", function () { maskDmy(toInput); });

  if (window.MZ_EMBED && window.parent && window.parent !== window) {
    document.addEventListener("click", function (event) {
      var link = event.target && event.target.closest ? event.target.closest("a[href]") : null;
      if (!link || link.getAttribute("target") === "_blank") return;
      var href = String(link.getAttribute("href") || "");
      if (href.indexOf("credit_cards/") !== 0 || href.indexOf("credit_cards/dashboard.php") === 0) return;
      try {
        var url = new URL(link.href, window.location.href);
        var path = String(url.pathname || "");
        var adminIdx = path.toLowerCase().indexOf("/admin/");
        path = (adminIdx >= 0 ? path.slice(adminIdx + 7) : path.replace(/^\/+/, "")) + String(url.search || "");
        path = path.replace(/([?&])mz_embed=1&?/, "$1").replace(/[?&]$/, "");
        if (!path) return;
        event.preventDefault();
        var tabTitle = String(link.getAttribute("data-mz-tab-title") || link.getAttribute("title") || link.textContent || "").replace(/\s+/g, " ").trim();
        window.parent.postMessage({ type: "mz-tabs-open", path: path, title: tabTitle }, "*");
      } catch (err) {}
    });
  }

  if (typeof Chart === "undefined") { return; }

  var monthLabels = ' . json_encode($charts['months'], JSON_UNESCAPED_UNICODE) . ';
  var monthBills = ' . json_encode($charts['bill_trend']) . ';
  var monthPayments = ' . json_encode($charts['payment_trend']) . ';
  var utilPct = ' . json_encode((float) $totals['utilization_pct']) . ';
  var moneyTick = function (v) {
    if (v >= 100000) return (v / 100000).toFixed(1) + "L";
    if (v >= 1000) return Math.round(v / 1000) + "k";
    return v;
  };
  var moneyTip = function (tip) {
    return " " + (tip.datasetLabel || "") + ": ₹" + Number(tip.yLabel || 0).toLocaleString("en-IN");
  };

  var donut = document.getElementById("ccOutstandingChart");
  if (donut) {
    new Chart(donut.getContext("2d"), {
      type: "doughnut",
      data: {
        labels: ' . json_encode($bankLabels, JSON_UNESCAPED_UNICODE) . ',
        datasets: [{
          data: ' . json_encode($bankValues) . ',
          backgroundColor: ' . json_encode($bankColors) . ',
          borderWidth: 2,
          borderColor: "#fff"
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        cutoutPercentage: 68,
        legend: { display: false },
        tooltips: {
          callbacks: {
            label: function (tip, data) {
              var v = data.datasets[tip.datasetIndex].data[tip.index] || 0;
              return " " + data.labels[tip.index] + ": ₹" + Number(v).toLocaleString("en-IN");
            }
          }
        }
      }
    });
  }

  function barChart(id, label, data, color) {
    var el = document.getElementById(id);
    if (!el) return;
    new Chart(el.getContext("2d"), {
      type: "bar",
      data: { labels: monthLabels, datasets: [{ label: label, backgroundColor: color, data: data, maxBarThickness: 18 }] },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        legend: { display: false },
        scales: {
          xAxes: [{ gridLines: { display: false }, ticks: { fontSize: 11, fontColor: "#64748b" } }],
          yAxes: [{ gridLines: { color: "#f1f5f9", zeroLineColor: "#e2e8f0" }, ticks: { fontSize: 10, fontColor: "#94a3b8", callback: moneyTick } }]
        },
        tooltips: { callbacks: { label: moneyTip } }
      }
    });
  }

  var bars = document.getElementById("ccBillsPaymentsChart");
  if (bars) {
    new Chart(bars.getContext("2d"), {
      type: "bar",
      data: {
        labels: monthLabels,
        datasets: [
          { label: "Bills", backgroundColor: "#f87171", data: monthBills, maxBarThickness: 18 },
          { label: "Payments", backgroundColor: "#4ade80", data: monthPayments, maxBarThickness: 18 }
        ]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        legend: { display: true, position: "top", align: "end", labels: { boxWidth: 10, fontSize: 11, fontStyle: "bold", padding: 12 } },
        scales: {
          xAxes: [{ gridLines: { display: false }, ticks: { fontSize: 11, fontColor: "#64748b" } }],
          yAxes: [{ gridLines: { color: "#f1f5f9", zeroLineColor: "#e2e8f0" }, ticks: { fontSize: 10, fontColor: "#94a3b8", callback: moneyTick } }]
        },
        tooltips: { callbacks: { label: moneyTip } }
      }
    });
  }

  barChart("ccBillTrendChart", "Bills", monthBills, "#f87171");
  barChart("ccPaymentTrendChart", "Payments", monthPayments, "#4ade80");

  var limitChart = document.getElementById("ccLimitChart");
  if (limitChart) {
    new Chart(limitChart.getContext("2d"), {
      type: "doughnut",
      data: {
        labels: ' . json_encode($limitLabels, JSON_UNESCAPED_UNICODE) . ',
        datasets: [{ data: ' . json_encode($limitValues) . ', backgroundColor: ' . json_encode($limitColors) . ', borderWidth: 2, borderColor: "#fff" }]
      },
      options: { responsive: true, maintainAspectRatio: false, legend: { display: true, position: "bottom", labels: { boxWidth: 10, fontSize: 10 } } }
    });
  }

  var utilChart = document.getElementById("ccCardUtilChart");
  if (utilChart) {
    new Chart(utilChart.getContext("2d"), {
      type: "bar",
      data: {
        labels: ' . json_encode($utilLabels, JSON_UNESCAPED_UNICODE) . ',
        datasets: [{ label: "Utilization %", backgroundColor: "#60a5fa", data: ' . json_encode($utilValues) . ', maxBarThickness: 18 }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        legend: { display: false },
        scales: {
          xAxes: [{ gridLines: { display: false }, ticks: { fontSize: 10, fontColor: "#64748b" } }],
          yAxes: [{ gridLines: { color: "#f1f5f9" }, ticks: { beginAtZero: true, max: 100, fontSize: 10, fontColor: "#94a3b8", callback: function (v) { return v + "%"; } } }]
        }
      }
    });
  }

  var gauge = document.getElementById("ccUtilizationChart");
  if (gauge) {
    var used = Math.max(0, Math.min(100, Number(utilPct) || 0));
    var rest = Math.max(0, 100 - used);
    new Chart(gauge.getContext("2d"), {
      type: "doughnut",
      data: {
        labels: ["Used", "Available"],
        datasets: [{ data: [used, rest], backgroundColor: ["#3b82f6", "#e2e8f0"], borderWidth: 0 }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        cutoutPercentage: 78,
        rotation: -Math.PI,
        circumference: Math.PI,
        legend: { display: false },
        tooltips: { enabled: false }
      }
    });
  }
})();
</script>';

$ccPageTitle = 'Dashboard';
$ccPageSubtitle = 'Credit Card Management';
$ccBodyClass = 'cc-dashboard-page';
include __DIR__ . '/_layout.php';
