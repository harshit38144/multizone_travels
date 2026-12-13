<?php
session_start();
include_once('connection.php');

if ($_SESSION['role'] != '1') {
    header('location:index.php');
    exit;
}

require_once __DIR__ . '/includes/dashboard_data.php';
require_once __DIR__ . '/includes/upcoming_tours_map.php';
if (file_exists(__DIR__ . '/../includes/payment_helpers.php')) {
    require_once __DIR__ . '/../includes/payment_helpers.php';
}

$msg = '';
if (isset($_SESSION['msg'])) {
    $msg = $_SESSION['msg'];
    unset($_SESSION['msg']);
}

$period = $_GET['period'] ?? 'this_month';
if (!in_array($period, ['this_month', 'last_month', 'all_time'], true)) {
    $period = 'this_month';
}

$stats = dashCollectOrganizationStats($conn, $period);
$board = dashCollectCommandCenter($conn, $stats, $period);
$upcomingMap = dashUpcomingToursMap($conn, 5);

$pipelineMax = 1;
foreach ($stats['pipeline'] as $count) {
    $pipelineMax = max($pipelineMax, (int) $count);
}

$serviceLabels = array_keys($stats['service_mix']);
$serviceValues = array_values($stats['service_mix']);
$serviceTotal = array_sum($serviceValues) ?: 1;

$invoice = $stats['invoice_status'];
$invoiceTotal = max(1, (int) $invoice['total']);

$trendLabels = array_column($stats['monthly_trend'], 'label');
$trendTotal = array_column($stats['monthly_trend'], 'total');
$trendWon = array_column($stats['monthly_trend'], 'won');

$chartLabels = array_column($board['monthly_quotations'], 'label');
$chartLeads = array_map('intval', array_column($board['monthly_quotations'], 'leads'));
$chartQuotes = array_map('intval', array_column($board['monthly_quotations'], 'quotations'));
$chartConversion = array_map('floatval', array_column($board['conversion'], 'rate'));
$chartConfirmed = array_map('intval', array_column($board['monthly_confirmed'], 'confirmed'));
$chartRevenue = array_map('floatval', array_column($board['revenue_months'], 'revenue'));
$chartExpenses = array_map('floatval', array_column($board['revenue_months'], 'expenses'));
$destLabels = array_column($stats['top_destinations'], 'name');
$destValues = array_map('intval', array_column($stats['top_destinations'], 'total'));
$sourceLabels = array_column($stats['lead_sources'], 'name');
$sourceValues = array_map('intval', array_column($stats['lead_sources'], 'total'));

function mzCcEsc($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function mzCcWhen($value): string
{
    $value = trim((string) $value);
    if ($value === '') {
        return '';
    }
    $ts = strtotime($value);
    return $ts ? date('d M Y', $ts) : $value;
}

function mzCcHasSeries(array $values): bool
{
    foreach ($values as $value) {
        if ((float) $value > 0) {
            return true;
        }
    }
    return false;
}

function mzCcTrend(?int $trend): string
{
    if ($trend === null) {
        return '';
    }
    $tone = $trend > 0 ? 'up' : ($trend < 0 ? 'down' : 'flat');
    $icon = $trend > 0 ? 'fa-arrow-up' : ($trend < 0 ? 'fa-arrow-down' : 'fa-minus');
    $label = ($trend > 0 ? '+' : '') . $trend . '%';
    return '<span class="mz-cc-trend ' . $tone . '"><i class="fas ' . $icon . '" aria-hidden="true"></i> ' . $label . '</span>';
}

function mzCcStageChip(string $stage): string
{
    $stage = strtolower($stage);
    $map = [
        'new_lead' => ['New lead', 'blue'],
        'quoted' => ['Quoted', 'teal'],
        'confirmed' => ['Confirmed', 'green'],
        'lost' => ['Lost', 'red'],
    ];
    $item = $map[$stage] ?? [ucwords(str_replace('_', ' ', $stage)), 'slate'];
    return '<span class="mz-cc-chip ' . $item[1] . '">' . mzCcEsc($item[0]) . '</span>';
}

function mzCcPayChip(string $status): string
{
    $status = strtolower($status);
    $tone = $status === 'overdue' ? 'red' : ($status === 'partial' ? 'orange' : 'slate');
    return '<span class="mz-cc-chip ' . $tone . '">' . mzCcEsc(ucfirst($status !== '' ? $status : 'pending')) . '</span>';
}

$embed = isset($_GET['mz_embed']) && (string) $_GET['mz_embed'] === '1';
$chartPayload = [
    'labels' => $chartLabels,
    'leads' => $chartLeads,
    'quotations' => $chartQuotes,
    'conversion' => $chartConversion,
    'confirmed' => $chartConfirmed,
    'revenue' => $chartRevenue,
    'expenses' => $chartExpenses,
    'destLabels' => $destLabels,
    'destValues' => $destValues,
    'sourceLabels' => $sourceLabels,
    'sourceValues' => $sourceValues,
    'domestic' => (int) $board['tour_scope']['domestic'],
    'international' => (int) $board['tour_scope']['international'],
    'unspecified' => (int) $board['tour_scope']['unspecified'],
    'serviceLabels' => $serviceLabels,
    'serviceValues' => array_map('intval', $serviceValues),
    'trendLabels' => $trendLabels,
    'trendTotal' => array_map('intval', $trendTotal),
    'trendWon' => array_map('intval', $trendWon),
    'invoice' => [(int) $invoice['paid'], (int) $invoice['unpaid'], (int) $invoice['partial']],
];
?>
<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <title>Organization Dashboard</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <?php include 'includes/header-links.php'; ?>
  <link rel="stylesheet" href="assets/css/mz-command-center.css?v=5">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.css">
  <link rel="stylesheet" href="assets/css/upcoming-tours-map.css?v=8">
</head>
<body class="hold-transition sidebar-mini layout-fixed org-dashboard mz-cc is-loading">
<div class="wrapper">
  <?php include 'includes/top-header.php'; ?>
  <?php include 'includes/sidebar.php'; ?>

  <div class="content-wrapper">
    <section class="content">
      <div class="container-fluid">

        <?php if ($msg !== '') { ?>
          <div class="alert alert-success alert-dismissible fade show mt-2" role="alert">
            <?= mzCcEsc($msg) ?>
            <button type="button" class="close" data-dismiss="alert"><span>&times;</span></button>
          </div>
        <?php } ?>

        <div class="mz-cc-head">
          <div>
            <p class="mz-cc-kicker">Multizone Travels</p>
            <h1>Organization Dashboard</h1>
            <p class="sub">Sales, confirmed tours, collections and daily operations · <?= mzCcEsc($stats['period_label']) ?></p>
          </div>
          <form class="mz-cc-period" method="get">
            <i class="far fa-calendar-alt" aria-hidden="true"></i>
            <?php if ($embed) { ?><input type="hidden" name="mz_embed" value="1"><?php } ?>
            <select name="period" aria-label="Dashboard period" onchange="this.form.submit()">
              <option value="this_month" <?= $period === 'this_month' ? 'selected' : '' ?>>This Month</option>
              <option value="last_month" <?= $period === 'last_month' ? 'selected' : '' ?>>Last Month</option>
              <option value="all_time" <?= $period === 'all_time' ? 'selected' : '' ?>>All Time</option>
            </select>
          </form>
        </div>

        <div class="mz-cc-kpis">
          <?php
          $kpis = [
              ['Total Leads', number_format($board['total_leads']), 'Leads in the selected period', 'far fa-comments', 'blue', 'crm/leads.php', 'Leads', $board['trends']['total_leads'] ?? null],
              ['New Leads', number_format($board['new_leads']), 'Fresh enquiries awaiting action', 'far fa-plus-square', 'teal', 'crm/leads.php?stage=new_lead', 'New Leads', $board['trends']['new_leads'] ?? null],
              ['Quoted Leads', number_format($board['quoted_leads']), 'Quotations shared with travellers', 'far fa-file-alt', 'purple', 'crm/leads.php?stage=quoted', 'Quoted Leads', $board['trends']['quoted_leads'] ?? null],
              ['Confirmed Tours', number_format($board['confirmed_tours']), 'Confirmed in the selected period', 'far fa-check-circle', 'green', 'crm/bookings.php', 'All Bookings', $board['trends']['confirmed_tours'] ?? null],
              ['Upcoming Tours', number_format($board['upcoming_tours']), 'Confirmed departures still ahead', 'fas fa-plane-departure', 'orange', 'crm/bookings.php', 'All Bookings', $board['trends']['upcoming_tours'] ?? null],
              ['Total Revenue', dashFormatInr($board['revenue']), 'Customer collections in this period', 'far fa-money-bill-alt', 'green', 'crm/bookings.php', 'All Bookings', $board['trends']['revenue'] ?? null],
              ['Outstanding Payments', dashFormatInr($board['customer_outstanding']), 'Customer balances still open', 'far fa-credit-card', 'red', 'crm/bookings.php', 'All Bookings', null],
              ['Pending Supplier Payments', dashFormatInr($board['supplier_pending']), 'Unpaid supplier balances', 'fas fa-handshake', 'navy', 'crm/bookings.php', 'All Bookings', null],
          ];
          foreach ($kpis as $kpi) {
          ?>
            <a class="mz-cc-card mz-cc-kpi" href="<?= mzCcEsc($kpi[5]) ?>" data-mz-cc-tab data-mz-cc-title="<?= mzCcEsc($kpi[6]) ?>">
              <span class="mz-cc-skel" aria-hidden="true"></span>
              <div class="mz-cc-kpi-top">
                <span class="mz-cc-icon <?= mzCcEsc($kpi[4]) ?>"><i class="<?= mzCcEsc($kpi[3]) ?>" aria-hidden="true"></i></span>
                <?= mzCcTrend($kpi[7]) ?>
              </div>
              <p class="label"><?= mzCcEsc($kpi[0]) ?></p>
              <p class="value"><?= mzCcEsc($kpi[1]) ?></p>
              <div class="meta"><?= mzCcEsc($kpi[2]) ?></div>
            </a>
          <?php } ?>
        </div>

        <div class="mz-cc-section">
          <div>
            <h2>Quick Actions</h2>
            <p>Open the existing CRM workflow for each task.</p>
          </div>
        </div>
        <div class="mz-cc-actions mb-3">
          <?php
          $actions = [
              ['Create Lead', 'crm/leads.php', 'Leads', 'far fa-user', 'blue'],
              ['Confirmed Tours', 'crm/bookings.php', 'All Bookings', 'far fa-check-circle', 'green'],
              ['Create E-Ticket', 'etickets.php', 'E-Tickets', 'fas fa-ticket-alt', 'orange'],
              ['Create Hotel Voucher', 'crm/hotel_bookings.php', 'Hotel Bookings', 'far fa-building', 'teal'],
              ['Create Visa Application', 'crm/leads.php', 'Leads', 'fas fa-stamp', 'purple'],
              ['Add Customer', 'lead_contacts.php', 'Contacts', 'far fa-address-book', 'navy'],
              ['Add Supplier', 'crm/suppliers.php', 'Suppliers', 'fas fa-handshake', 'red'],
          ];
          foreach ($actions as $action) {
          ?>
            <a class="mz-cc-action" href="<?= mzCcEsc($action[1]) ?>" data-mz-cc-tab data-mz-cc-title="<?= mzCcEsc($action[2]) ?>">
              <span class="mz-cc-icon <?= mzCcEsc($action[4]) ?>"><i class="<?= mzCcEsc($action[3]) ?>" aria-hidden="true"></i></span>
              <span><?= mzCcEsc($action[0]) ?></span>
            </a>
          <?php } ?>
        </div>

        <div class="dash-card mz-tour-map-card" id="mzUpcomingToursMap">
          <div class="card-body-inner">
            <div class="section-head">
              <div>
                <h5 class="mb-0">Confirmed departure routes</h5>
                <p class="mz-map-kicker">Next <?= (int) $upcomingMap['limit'] ?> confirmed departures · live booking data only</p>
              </div>
            </div>
            <div class="mz-tour-map-stage">
              <div class="mz-tour-map" role="img" aria-label="World map of upcoming confirmed tours"></div>
              <aside class="mz-ops-panel" aria-live="polite"></aside>
              <div class="mz-map-overlay">
                <div>
                  <strong>Loading map</strong>
                  <p>Placing the next confirmed departures.</p>
                </div>
              </div>
            </div>
            <?php if ($upcomingMap['total'] > 0 && $upcomingMap['total'] < $upcomingMap['limit']) { ?>
              <p class="mz-map-note">Showing <?= (int) $upcomingMap['total'] ?> upcoming confirmed tour<?= $upcomingMap['total'] === 1 ? '' : 's' ?>. Fewer than <?= (int) $upcomingMap['limit'] ?> are scheduled.</p>
            <?php } ?>
            <?php if (!empty($upcomingMap['unmapped'])) { ?>
              <ul class="mz-map-unmapped">
                <?php foreach ($upcomingMap['unmapped'] as $missed) { ?>
                  <li>
                    <strong><?= mzCcEsc($missed['name']) ?></strong>
                    · <?= mzCcEsc($missed['departure_date']) ?>
                    · <?= mzCcEsc($missed['departure_city'] !== '' ? $missed['departure_city'] : 'Departure pending') ?>
                    → <?= mzCcEsc($missed['destination']) ?>
                    · <?= mzCcEsc($missed['travellers_label']) ?>
                    · <?= mzCcEsc($missed['status']) ?>
                    <br><span><?= mzCcEsc($missed['reason']) ?></span>
                    <?php if (!empty($missed['detail_url'])) { ?>
                      · <a href="<?= mzCcEsc($missed['detail_url']) ?>" data-mz-cc-tab data-mz-cc-title="Tour">View tour</a>
                    <?php } ?>
                  </li>
                <?php } ?>
              </ul>
            <?php } ?>
          </div>
        </div>
        <script>
          window.MZ_UPCOMING_MAP = <?= json_encode($upcomingMap, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        </script>
        <script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.js" defer></script>
        <script src="assets/js/upcoming-tours-map.js?v=13" defer></script>

        <div class="mz-cc-section">
          <div>
            <h2>Business Analytics</h2>
            <p>Charts use recorded leads, quotations, bookings and payments.</p>
          </div>
        </div>
        <div class="mz-cc-grid">
          <div class="mz-cc-span-6">
            <div class="dash-card">
              <div class="card-body-inner">
                <div class="section-head">
                  <div>
                    <h3>Monthly Leads and Quotations</h3>
                    <p>New leads against saved quotations</p>
                  </div>
                </div>
                <?php if (!mzCcHasSeries($chartLeads) && !mzCcHasSeries($chartQuotes)) { ?>
                  <div class="mz-cc-empty"><i class="far fa-chart-bar"></i><strong>No lead or quotation activity</strong><span>Records from the last 12 months will appear here.</span></div>
                <?php } else { ?>
                  <div class="mz-cc-chart"><canvas id="mzCcLeadQuoteChart"></canvas><div class="mz-cc-chart-wait">Preparing chart</div></div>
                <?php } ?>
              </div>
            </div>
          </div>
          <div class="mz-cc-span-6">
            <div class="dash-card">
              <div class="card-body-inner">
                <div class="section-head">
                  <div>
                    <h3>Lead Conversion Rate</h3>
                    <p>Confirmed tours divided by leads created that month</p>
                  </div>
                </div>
                <?php if (!mzCcHasSeries($chartConversion)) { ?>
                  <div class="mz-cc-empty"><i class="fas fa-percentage"></i><strong>No conversion history yet</strong><span>Conversion appears after leads and confirmations are recorded.</span></div>
                <?php } else { ?>
                  <div class="mz-cc-chart"><canvas id="mzCcConversionChart"></canvas><div class="mz-cc-chart-wait">Preparing chart</div></div>
                <?php } ?>
              </div>
            </div>
          </div>
          <div class="mz-cc-span-4">
            <div class="dash-card">
              <div class="card-body-inner">
                <div class="section-head">
                  <div>
                    <h3>Monthly Confirmed Tours</h3>
                    <p>Confirmations over the last 12 months</p>
                  </div>
                </div>
                <?php if (!mzCcHasSeries($chartConfirmed)) { ?>
                  <div class="mz-cc-empty"><i class="far fa-check-circle"></i><strong>No confirmed tours</strong><span>Monthly confirmations will show once tours are confirmed.</span></div>
                <?php } else { ?>
                  <div class="mz-cc-chart"><canvas id="mzCcConfirmedChart"></canvas><div class="mz-cc-chart-wait">Preparing chart</div></div>
                <?php } ?>
              </div>
            </div>
          </div>
          <div class="mz-cc-span-4">
            <div class="dash-card">
              <div class="card-body-inner">
                <div class="section-head">
                  <div>
                    <h3>Revenue and Expenses</h3>
                    <p>Customer receipts and supplier payments</p>
                  </div>
                </div>
                <?php if (!mzCcHasSeries($chartRevenue) && !mzCcHasSeries($chartExpenses)) { ?>
                  <div class="mz-cc-empty"><i class="fas fa-chart-line"></i><strong>No payment movement</strong><span>Customer and supplier payments will plot here.</span></div>
                <?php } else { ?>
                  <div class="mz-cc-chart"><canvas id="mzCcMoneyChart"></canvas><div class="mz-cc-chart-wait">Preparing chart</div></div>
                <?php } ?>
              </div>
            </div>
          </div>
          <div class="mz-cc-span-4">
            <div class="dash-card">
              <div class="card-body-inner">
                <div class="section-head">
                  <div>
                    <h3>Popular Travel Destinations</h3>
                    <p>Top destinations from live queries</p>
                  </div>
                  <a class="mz-cc-view" href="crm/leads.php" data-mz-cc-tab data-mz-cc-title="Leads">View All</a>
                </div>
                <?php if (!mzCcHasSeries($destValues)) { ?>
                  <div class="mz-cc-empty"><i class="fas fa-map-marker-alt"></i><strong>No destination data</strong><span>Destinations appear after leads are captured.</span></div>
                <?php } else { ?>
                  <div class="mz-cc-chart"><canvas id="mzCcDestChart"></canvas><div class="mz-cc-chart-wait">Preparing chart</div></div>
                <?php } ?>
              </div>
            </div>
          </div>
          <div class="mz-cc-span-6">
            <div class="dash-card">
              <div class="card-body-inner">
                <div class="section-head">
                  <div>
                    <h3>Lead Source Distribution</h3>
                    <p>Where current enquiries are coming from</p>
                  </div>
                </div>
                <?php if (!mzCcHasSeries($sourceValues)) { ?>
                  <div class="mz-cc-empty"><i class="fas fa-bullseye"></i><strong>No lead sources</strong><span>Source mix appears when leads include a source.</span></div>
                <?php } else {
                    $sourceTotal = array_sum($sourceValues);
                    $sourceColors = ['#2563eb', '#0f766e', '#c2410c', '#6d28d9', '#c1121f', '#64748b', '#0891b2', '#ca8a04'];
                ?>
                  <div class="mz-cc-source">
                    <div class="mz-cc-source-plot">
                      <canvas id="mzCcSourceChart" width="280" height="280"></canvas>
                      <div class="mz-cc-source-total">
                        <strong><?= (int) $sourceTotal ?></strong>
                        <span>Leads</span>
                      </div>
                    </div>
                    <ul class="mz-cc-source-legend">
                      <?php foreach ($sourceLabels as $sourceIndex => $sourceName) {
                          $sourceCount = (int) ($sourceValues[$sourceIndex] ?? 0);
                          $sourcePct = $sourceTotal > 0 ? number_format(($sourceCount / $sourceTotal) * 100, 1) : '0.0';
                          $sourceColor = $sourceColors[$sourceIndex % count($sourceColors)];
                      ?>
                        <li>
                          <span class="swatch" style="background:<?= mzCcEsc($sourceColor) ?>"></span>
                          <span class="name"><?= mzCcEsc($sourceName) ?></span>
                          <strong><?= $sourceCount ?></strong>
                          <span class="pct"><?= mzCcEsc($sourcePct) ?>%</span>
                        </li>
                      <?php } ?>
                    </ul>
                  </div>
                <?php } ?>
              </div>
            </div>
          </div>
          <div class="mz-cc-span-6">
            <div class="dash-card">
              <div class="card-body-inner">
                <div class="section-head">
                  <div>
                    <h3>Domestic vs International Tours</h3>
                    <p>Classified from destination country on confirmed tours</p>
                  </div>
                </div>
                <?php if (((int) $board['tour_scope']['domestic'] + (int) $board['tour_scope']['international'] + (int) $board['tour_scope']['unspecified']) === 0) { ?>
                  <div class="mz-cc-empty"><i class="fas fa-globe-asia"></i><strong>No confirmed tour scope</strong><span>Domestic and international split uses confirmed tour destinations.</span></div>
                <?php } else {
                    $scopeTotal = (int) $board['tour_scope']['domestic'] + (int) $board['tour_scope']['international'] + (int) $board['tour_scope']['unspecified'];
                    $scopeRows = [
                        ['Domestic', (int) $board['tour_scope']['domestic'], '#2563eb'],
                        ['International', (int) $board['tour_scope']['international'], '#c2410c'],
                        ['Unspecified', (int) $board['tour_scope']['unspecified'], '#64748b'],
                    ];
                ?>
                  <div class="mz-cc-scope">
                    <div class="mz-cc-scope-plot">
                      <canvas id="mzCcScopeChart" width="220" height="220"></canvas>
                      <div class="mz-cc-scope-total">
                        <strong><?= (int) $scopeTotal ?></strong>
                        <span>Tours</span>
                      </div>
                    </div>
                    <ul class="mz-cc-scope-legend">
                      <?php foreach ($scopeRows as $scopeRow) {
                          $scopePct = $scopeTotal > 0 ? number_format(($scopeRow[1] / $scopeTotal) * 100, 1) : '0.0';
                      ?>
                        <li>
                          <span class="swatch" style="background:<?= mzCcEsc($scopeRow[2]) ?>"></span>
                          <span class="name"><?= mzCcEsc($scopeRow[0]) ?></span>
                          <strong><?= (int) $scopeRow[1] ?></strong>
                          <span class="pct"><?= mzCcEsc($scopePct) ?>%</span>
                        </li>
                      <?php } ?>
                    </ul>
                  </div>
                <?php } ?>
              </div>
            </div>
          </div>
        </div>

        <div class="mz-cc-section">
          <div>
            <h2>Operational Overview</h2>
            <p>What needs attention across sales, departures and collections.</p>
          </div>
        </div>
        <div class="mz-cc-grid">
          <div class="mz-cc-span-4">
            <div class="dash-card">
              <div class="card-body-inner">
                <div class="section-head">
                  <div><h3>Recent Leads</h3><p>Latest enquiries in the CRM</p></div>
                  <a class="mz-cc-view" href="crm/leads.php" data-mz-cc-tab data-mz-cc-title="Leads">View All</a>
                </div>
                <?php if (empty($board['recent_leads'])) { ?>
                  <div class="mz-cc-empty"><i class="far fa-comments"></i><strong>No leads yet</strong><span>New enquiries will list here.</span></div>
                <?php } else { ?>
                  <ul class="mz-cc-list">
                    <?php foreach ($board['recent_leads'] as $lead) { ?>
                      <li>
                        <div>
                          <p class="title"><?= mzCcEsc($lead['name']) ?></p>
                          <p class="meta"><?= mzCcEsc($lead['uid'] !== '' ? $lead['uid'] : ('Lead #' . $lead['id'])) ?><?= $lead['when'] !== '' ? ' · ' . mzCcEsc(mzCcWhen($lead['when'])) : '' ?></p>
                        </div>
                        <?= mzCcStageChip($lead['stage']) ?>
                      </li>
                    <?php } ?>
                  </ul>
                <?php } ?>
              </div>
            </div>
          </div>
          <div class="mz-cc-span-4">
            <div class="dash-card">
              <div class="card-body-inner">
                <div class="section-head">
                  <div><h3>Recently Confirmed Tours</h3><p>Latest confirmed bookings</p></div>
                  <a class="mz-cc-view" href="crm/bookings.php" data-mz-cc-tab data-mz-cc-title="All Bookings">View All</a>
                </div>
                <?php if (empty($board['recent_confirmed'])) { ?>
                  <div class="mz-cc-empty"><i class="far fa-check-circle"></i><strong>No confirmed tours</strong><span>Confirmed bookings will appear here.</span></div>
                <?php } else { ?>
                  <ul class="mz-cc-list">
                    <?php foreach ($board['recent_confirmed'] as $tour) { ?>
                      <li>
                        <div>
                          <p class="title"><?= mzCcEsc($tour['name']) ?></p>
                          <p class="meta"><?= mzCcEsc($tour['code']) ?><?= $tour['destination'] !== '' ? ' · ' . mzCcEsc($tour['destination']) : '' ?></p>
                        </div>
                        <span class="mz-cc-chip green"><?= mzCcEsc($tour['status']) ?></span>
                      </li>
                    <?php } ?>
                  </ul>
                <?php } ?>
              </div>
            </div>
          </div>
          <div class="mz-cc-span-4">
            <div class="dash-card">
              <div class="card-body-inner">
                <div class="section-head">
                  <div><h3>Upcoming Departures</h3><p>Next confirmed travel dates</p></div>
                  <a class="mz-cc-view" href="crm/bookings.php" data-mz-cc-tab data-mz-cc-title="All Bookings">View All</a>
                </div>
                <?php if (empty($board['upcoming_departures'])) { ?>
                  <div class="mz-cc-empty"><i class="fas fa-plane-departure"></i><strong>No upcoming departures</strong><span>Future confirmed travel dates will show here.</span></div>
                <?php } else { ?>
                  <ul class="mz-cc-list">
                    <?php foreach ($board['upcoming_departures'] as $tour) { ?>
                      <li>
                        <div>
                          <p class="title"><?= mzCcEsc($tour['name']) ?></p>
                          <p class="meta"><?= mzCcEsc($tour['destination'] !== '' ? $tour['destination'] : 'Destination pending') ?> · <?= mzCcEsc(mzCcWhen($tour['date'])) ?></p>
                        </div>
                        <span class="mz-cc-chip orange">Upcoming</span>
                      </li>
                    <?php } ?>
                  </ul>
                <?php } ?>
              </div>
            </div>
          </div>
          <div class="mz-cc-span-4">
            <div class="dash-card">
              <div class="card-body-inner">
                <div class="section-head">
                  <div><h3>Upcoming Hotel Check-ins</h3><p>Hotels with a future check-in date</p></div>
                  <a class="mz-cc-view" href="crm/hotel_bookings.php" data-mz-cc-tab data-mz-cc-title="Hotel Bookings">View All</a>
                </div>
                <?php if (empty($board['hotel_checkins'])) { ?>
                  <div class="mz-cc-empty"><i class="far fa-building"></i><strong>No upcoming check-ins</strong><span>Confirmed hotel stays with a future check-in will list here.</span></div>
                <?php } else { ?>
                  <ul class="mz-cc-list">
                    <?php foreach ($board['hotel_checkins'] as $stay) { ?>
                      <li>
                        <div>
                          <p class="title"><?= mzCcEsc($stay['hotel']) ?></p>
                          <p class="meta"><?= mzCcEsc($stay['guest']) ?><?= $stay['city'] !== '' ? ' · ' . mzCcEsc($stay['city']) : '' ?> · <?= mzCcEsc(mzCcWhen($stay['checkin'])) ?></p>
                        </div>
                        <span class="mz-cc-chip teal"><?= mzCcEsc($stay['code']) ?></span>
                      </li>
                    <?php } ?>
                  </ul>
                <?php } ?>
              </div>
            </div>
          </div>
          <div class="mz-cc-span-4">
            <div class="dash-card">
              <div class="card-body-inner">
                <div class="section-head">
                  <div><h3>Pending Tasks &amp; Follow-ups</h3><p>Open work items, soonest first</p></div>
                  <a class="mz-cc-view" href="crm/tasks_followups.php" data-mz-cc-tab data-mz-cc-title="Tasks">View All</a>
                </div>
                <?php if (empty($board['pending_tasks'])) { ?>
                  <div class="mz-cc-empty"><i class="far fa-clock"></i><strong>No pending tasks</strong><span>Open follow-ups and tasks will appear here.</span></div>
                <?php } else { ?>
                  <ul class="mz-cc-list">
                    <?php foreach ($board['pending_tasks'] as $task) { ?>
                      <li>
                        <div>
                          <p class="title"><?= mzCcEsc($task['title']) ?></p>
                          <p class="meta"><?= mzCcEsc($task['client'] !== '' ? $task['client'] : ucfirst($task['kind'])) ?><?= $task['when'] !== '' ? ' · ' . mzCcEsc(mzCcWhen($task['when'])) : '' ?></p>
                        </div>
                        <span class="mz-cc-chip orange"><?= mzCcEsc(ucfirst($task['kind'])) ?></span>
                      </li>
                    <?php } ?>
                  </ul>
                <?php } ?>
              </div>
            </div>
          </div>
          <div class="mz-cc-span-4">
            <div class="dash-card">
              <div class="card-body-inner">
                <div class="section-head">
                  <div><h3>Pending Customer Payments</h3><p>Open balances on confirmed tours</p></div>
                  <a class="mz-cc-view" href="crm/bookings.php" data-mz-cc-tab data-mz-cc-title="All Bookings">View All</a>
                </div>
                <?php if (empty($board['customer_payments'])) { ?>
                  <div class="mz-cc-empty"><i class="far fa-credit-card"></i><strong>No customer balances</strong><span>Outstanding customer payments will list here.</span></div>
                <?php } else { ?>
                  <ul class="mz-cc-list">
                    <?php foreach ($board['customer_payments'] as $pay) { ?>
                      <li>
                        <div>
                          <p class="title"><?= mzCcEsc($pay['name']) ?></p>
                          <p class="meta"><?= mzCcEsc($pay['code']) ?></p>
                        </div>
                        <div class="text-right">
                          <div class="amt"><?= mzCcEsc(dashFormatInr($pay['amount'])) ?></div>
                          <?= mzCcPayChip($pay['status']) ?>
                        </div>
                      </li>
                    <?php } ?>
                  </ul>
                <?php } ?>
              </div>
            </div>
          </div>
          <div class="mz-cc-span-4">
            <div class="dash-card">
              <div class="card-body-inner">
                <div class="section-head">
                  <div><h3>Pending Supplier Payments</h3><p>Due and unpaid supplier payables</p></div>
                  <a class="mz-cc-view" href="crm/bookings.php" data-mz-cc-tab data-mz-cc-title="All Bookings">View All</a>
                </div>
                <?php if (empty($stats['pending_supplier_payments'])) { ?>
                  <div class="mz-cc-empty"><i class="fas fa-handshake"></i><strong>No pending supplier payments</strong><span>Unpaid supplier balances will list here.</span></div>
                <?php } else { ?>
                  <ul class="mz-cc-list">
                    <?php foreach ($stats['pending_supplier_payments'] as $pay) { ?>
                      <li>
                        <div>
                          <p class="title"><?= mzCcEsc($pay['supplier']) ?></p>
                          <p class="meta">Due: <?= mzCcEsc($pay['due']) ?></p>
                        </div>
                        <span class="amt"><?= mzCcEsc(dashFormatInr($pay['amount'])) ?></span>
                      </li>
                    <?php } ?>
                  </ul>
                <?php } ?>
              </div>
            </div>
          </div>
          <div class="mz-cc-span-4">
            <div class="dash-card">
              <div class="card-body-inner">
                <div class="section-head">
                  <div><h3>Recent CRM Activities</h3><p>Leads, confirmations and open work</p></div>
                </div>
                <?php if (empty($board['activities'])) { ?>
                  <div class="mz-cc-empty"><i class="fas fa-stream"></i><strong>No recent activity</strong><span>New leads, confirmations and tasks will show here.</span></div>
                <?php } else { ?>
                  <ul class="mz-cc-list">
                    <?php foreach ($board['activities'] as $activity) { ?>
                      <li>
                        <div>
                          <p class="title"><?= mzCcEsc($activity['title']) ?></p>
                          <p class="meta"><?= mzCcEsc($activity['detail']) ?><?= $activity['when'] !== '' ? ' · ' . mzCcEsc(mzCcWhen($activity['when'])) : '' ?></p>
                        </div>
                        <span class="mz-cc-chip <?= mzCcEsc($activity['tone']) ?>">Update</span>
                      </li>
                    <?php } ?>
                  </ul>
                <?php } ?>
              </div>
            </div>
          </div>
          <div class="mz-cc-span-4">
            <div class="dash-card">
              <div class="card-body-inner">
                <div class="section-head">
                  <div><h3>Query Pipeline</h3><p>Stage-wise live query distribution</p></div>
                  <a class="mz-cc-view" href="crm/leads.php" data-mz-cc-tab data-mz-cc-title="Leads">View All</a>
                </div>
                <?php if (empty($stats['pipeline'])) { ?>
                  <div class="mz-cc-empty"><i class="fas fa-filter"></i><strong>No lead data yet</strong><span>Pipeline stages appear after queries are recorded.</span></div>
                <?php } else { ?>
                  <div class="dash-scroll">
                    <ul class="pipeline-list">
                      <?php foreach ($stats['pipeline'] as $stage => $count) {
                          $pct = round(((int) $count / $pipelineMax) * 100);
                      ?>
                        <li>
                          <span><?= mzCcEsc($stage) ?></span>
                          <span class="bar-wrap"><span class="bar" style="width:<?= (int) $pct ?>%"></span></span>
                          <span class="count"><?= (int) $count ?></span>
                        </li>
                      <?php } ?>
                    </ul>
                  </div>
                <?php } ?>
              </div>
            </div>
          </div>
        </div>

        <div class="mz-cc-grid">
          <div class="mz-cc-span-4">
            <div class="dash-card">
              <div class="card-body-inner">
                <div class="section-head">
                  <div><h3>Service Mix</h3><p>Travel service-wise query split</p></div>
                </div>
                <?php if (empty($serviceValues)) { ?>
                  <div class="mz-cc-empty"><i class="fas fa-suitcase"></i><strong>No service data yet</strong><span>Service mix appears after leads are recorded.</span></div>
                <?php } else { ?>
                  <div class="row align-items-center">
                    <div class="col-6">
                      <div class="mz-cc-chart" style="height:180px;">
                        <canvas id="serviceMixChart"></canvas>
                        <div class="mz-cc-chart-wait">Preparing chart</div>
                      </div>
                    </div>
                    <div class="col-6">
                      <ul class="list-unstyled mb-0" style="font-size:0.72rem;">
                        <?php
                        $colors = ['#3b82f6', '#22c55e', '#14b8a6', '#f97316', '#8b5cf6', '#64748b', '#ec4899', '#eab308'];
                        foreach ($serviceLabels as $i => $label) {
                            $val = (int) $serviceValues[$i];
                            $pct = round(($val / $serviceTotal) * 100);
                        ?>
                          <li class="mb-1">
                            <span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:<?= $colors[$i % count($colors)] ?>;margin-right:4px;"></span>
                            <?= mzCcEsc($label) ?> <strong><?= (int) $pct ?>%</strong>
                          </li>
                        <?php } ?>
                      </ul>
                    </div>
                  </div>
                <?php } ?>
              </div>
            </div>
          </div>
          <div class="mz-cc-span-4">
            <div class="dash-card">
              <div class="card-body-inner">
                <div class="section-head">
                  <div><h3>Monthly Query Trend</h3><p>Total queries vs won bookings</p></div>
                </div>
                <?php if (!mzCcHasSeries($trendTotal) && !mzCcHasSeries($trendWon)) { ?>
                  <div class="mz-cc-empty"><i class="far fa-chart-bar"></i><strong>No query trend yet</strong><span>Monthly query totals will appear here.</span></div>
                <?php } else { ?>
                  <div class="mz-cc-chart"><canvas id="monthlyTrendChart"></canvas><div class="mz-cc-chart-wait">Preparing chart</div></div>
                <?php } ?>
              </div>
            </div>
          </div>
          <div class="mz-cc-span-4">
            <div class="dash-card">
              <div class="card-body-inner">
                <div class="section-head">
                  <div><h3>Payment Link Status</h3><p>Paid, unpaid and other payment links</p></div>
                  <a class="mz-cc-view" href="payment_links.php" data-mz-cc-tab data-mz-cc-title="Payments">View All</a>
                </div>
                <?php if (!$stats['tables']['payment_links'] || (int) $invoice['total'] <= 0) { ?>
                  <div class="mz-cc-empty"><i class="fas fa-link"></i><strong>No payment link data yet</strong><span>Paid and unpaid links will summarise here.</span></div>
                <?php } else { ?>
                  <div class="row align-items-center">
                    <div class="col-6">
                      <div class="mz-cc-chart" style="height:180px;">
                        <canvas id="invoiceStatusChart"></canvas>
                        <div class="mz-cc-chart-wait">Preparing chart</div>
                      </div>
                    </div>
                    <div class="col-6">
                      <ul class="list-unstyled mb-0" style="font-size:0.78rem;">
                        <li class="mb-2"><span style="color:#3b82f6;">●</span> Paid <strong><?= round(($invoice['paid'] / $invoiceTotal) * 100) ?>%</strong> (<?= (int) $invoice['paid'] ?>)</li>
                        <li class="mb-2"><span style="color:#22c55e;">●</span> Unpaid <strong><?= round(($invoice['unpaid'] / $invoiceTotal) * 100) ?>%</strong> (<?= (int) $invoice['unpaid'] ?>)</li>
                        <li><span style="color:#14b8a6;">●</span> Other <strong><?= round(($invoice['partial'] / $invoiceTotal) * 100) ?>%</strong> (<?= (int) $invoice['partial'] ?>)</li>
                      </ul>
                    </div>
                  </div>
                <?php } ?>
              </div>
            </div>
          </div>
          <div class="mz-cc-span-6">
            <div class="dash-card">
              <div class="card-body-inner">
                <div class="section-head">
                  <div><h3>Ongoing &amp; Upcoming Tours</h3><p>Current and upcoming confirmed tour schedule</p></div>
                  <a class="mz-cc-view" href="crm/bookings.php" data-mz-cc-tab data-mz-cc-title="All Bookings">View All</a>
                </div>
                <?php if (empty($stats['ongoing_tours'])) { ?>
                  <div class="mz-cc-empty"><i class="fas fa-route"></i><strong>No confirmed tours scheduled</strong><span>Ongoing and upcoming tours will list here.</span></div>
                <?php } else { ?>
                  <ul class="mz-cc-list">
                    <?php foreach ($stats['ongoing_tours'] as $tour) { ?>
                      <li>
                        <div>
                          <p class="title"><?= mzCcEsc($tour['title']) ?></p>
                          <p class="meta"><?= mzCcEsc($tour['destination']) ?> · <?= mzCcEsc($tour['dates']) ?></p>
                        </div>
                        <span class="mz-cc-chip <?= $tour['status'] === 'On Going' ? 'green' : 'blue' ?>"><?= mzCcEsc($tour['status']) ?></span>
                      </li>
                    <?php } ?>
                  </ul>
                <?php } ?>
              </div>
            </div>
          </div>
          <div class="mz-cc-span-6">
            <div class="dash-card">
              <div class="card-body-inner">
                <div class="section-head">
                  <div><h3>Team Performance</h3><p>Total queries and confirmed leads</p></div>
                </div>
                <?php if (empty($stats['team_performance'])) { ?>
                  <div class="mz-cc-empty"><i class="fas fa-users"></i><strong>No team assignment data</strong><span>Assigned queries will summarise here.</span></div>
                <?php } else { ?>
                  <div class="dash-table-scroll">
                    <table class="dash-table">
                      <thead><tr><th>Team Member</th><th>Total</th><th>Confirmed</th></tr></thead>
                      <tbody>
                        <?php foreach ($stats['team_performance'] as $row) { ?>
                          <tr>
                            <td><?= mzCcEsc($row['name']) ?></td>
                            <td><?= (int) $row['total'] ?></td>
                            <td class="confirmed"><?= (int) $row['confirmed'] ?></td>
                          </tr>
                        <?php } ?>
                      </tbody>
                    </table>
                  </div>
                <?php } ?>
              </div>
            </div>
          </div>
          <div class="mz-cc-span-6">
            <div class="dash-card">
              <div class="card-body-inner">
                <div class="section-head">
                  <div><h3>Top Destinations</h3><p>Total queries and confirmed leads</p></div>
                </div>
                <?php if (empty($stats['top_destinations'])) { ?>
                  <div class="mz-cc-empty"><i class="fas fa-map-marker-alt"></i><strong>No destination data</strong><span>Destination totals will list here.</span></div>
                <?php } else { ?>
                  <div class="dash-table-scroll">
                    <table class="dash-table">
                      <thead><tr><th>Destination</th><th>Total</th><th>Confirmed</th></tr></thead>
                      <tbody>
                        <?php foreach ($stats['top_destinations'] as $row) { ?>
                          <tr>
                            <td><?= mzCcEsc($row['name']) ?></td>
                            <td><?= (int) $row['total'] ?></td>
                            <td class="confirmed"><?= (int) $row['confirmed'] ?></td>
                          </tr>
                        <?php } ?>
                      </tbody>
                    </table>
                  </div>
                <?php } ?>
              </div>
            </div>
          </div>
          <div class="mz-cc-span-6">
            <div class="dash-card">
              <div class="card-body-inner">
                <div class="section-head">
                  <div><h3>Lead Source Performance</h3><p>Total queries and confirmed leads</p></div>
                </div>
                <?php if (empty($stats['lead_sources'])) { ?>
                  <div class="mz-cc-empty"><i class="fas fa-bullseye"></i><strong>No lead source data</strong><span>Source performance will list here.</span></div>
                <?php } else { ?>
                  <div class="dash-table-scroll">
                    <table class="dash-table">
                      <thead><tr><th>Lead Source</th><th>Total</th><th>Confirmed</th></tr></thead>
                      <tbody>
                        <?php foreach ($stats['lead_sources'] as $row) { ?>
                          <tr>
                            <td><?= mzCcEsc($row['name']) ?></td>
                            <td><?= (int) $row['total'] ?></td>
                            <td class="confirmed"><?= (int) $row['confirmed'] ?></td>
                          </tr>
                        <?php } ?>
                      </tbody>
                    </table>
                  </div>
                <?php } ?>
              </div>
            </div>
          </div>
        </div>

      </div>
    </section>
  </div>

  <?php include 'includes/footer-links.php'; ?>
  <script>
    window.MZ_CC_CHARTS = <?= json_encode($chartPayload, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  </script>
  <script src="assets/js/mz-command-center.js?v=4"></script>
</div>
</body>
</html>
