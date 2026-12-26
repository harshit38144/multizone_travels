<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/includes/confirmed_bookings.php';

function bkSchedIsoDate($raw): string
{
    $raw = trim((string) $raw);
    if ($raw === '' || $raw === '0000-00-00') {
        return '';
    }
    foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'd.m.Y', 'j M Y', 'd M Y'] as $fmt) {
        $d = DateTime::createFromFormat('!' . $fmt, $raw);
        if ($d instanceof DateTime) {
            return $d->format('Y-m-d');
        }
    }
    if (preg_match('/^(\d{4}-\d{2}-\d{2})/', $raw, $m)) {
        return $m[1];
    }
    $ts = strtotime($raw);
    return $ts === false ? '' : date('Y-m-d', $ts);
}

function bkSchedIsoTime($raw): string
{
    $raw = trim((string) $raw);
    if ($raw === '') {
        return '';
    }
    if (preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?\s*([AaPp][Mm])?$/', $raw, $m)) {
        $h = (int) $m[1];
        $min = (int) $m[2];
        $ampm = strtoupper((string) ($m[3] ?? ''));
        if ($ampm === 'PM' && $h < 12) {
            $h += 12;
        }
        if ($ampm === 'AM' && $h === 12) {
            $h = 0;
        }
        if ($h > 23 || $min > 59) {
            return '';
        }
        return sprintf('%02d:%02d', $h, $min);
    }
    return '';
}

function bkSchedAddDays(string $iso, int $days): string
{
    if ($iso === '') {
        return '';
    }
    $ts = strtotime($iso . ' +' . $days . ' days');
    return $ts === false ? '' : date('Y-m-d', $ts);
}

function bkSchedIsTrain(array $row): bool
{
    $type = strtolower(trim((string) ($row['_legacy_type'] ?? $row['mode'] ?? $row['type'] ?? '')));
    if ($type === 'train' || $type === 'rail') {
        return true;
    }
    $blob = strtolower(
        trim((string) ($row['name'] ?? '')) . ' ' .
        trim((string) ($row['fl_tr_no'] ?? '')) . ' ' .
        crmQuotationConfirmSupplierName($row)
    );
    return (bool) preg_match('/\b(train|rail|irctc)\b/', $blob);
}

function bkSchedPlain(string $html): string
{
    return strtolower(trim(html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8')));
}

/**
 * Read-only schedule for Confirm Tour service rows. Does not change quotation data.
 *
 * @return list<array{source_id:string,key:string,label:string,date:string,time:string,seq:int}>
 */
function bkBookingServiceSchedule(mysqli $conn, int $quotationId): array
{
    if ($quotationId <= 0) {
        return [];
    }
    $stmt = $conn->prepare(
        'SELECT `flights_json`, `hotels_json`, `itinerary_json`, `cost_sheet_json`, `tentative_date`
         FROM `crm_quotations` WHERE `id` = ? LIMIT 1'
    );
    if (!$stmt) {
        return [];
    }
    $stmt->bind_param('i', $quotationId);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    if (!$row) {
        return [];
    }

    $travelDate = bkSchedIsoDate($row['tentative_date'] ?? '');
    $items = [];
    $seqFor = static function (string $key): int {
        $ranks = [
            'flight' => 10,
            'train' => 10,
            'transfers' => 20,
            'hotels' => 30,
            'land_package' => 35,
            'tours' => 40,
            'cruise' => 50,
        ];
        return $ranks[$key] ?? 60;
    };

    $hotels = crmQuotationActiveHotelsFromJson($row['hotels_json'] ?? '[]');
    $hotelSeen = [];
    foreach ($hotels as $h) {
        $label = crmQuotationHotelServiceLabel($h);
        $supplier = crmQuotationConfirmSupplierName($h);
        $amt = crmQuotationConfirmMoney($h['rate'] ?? ($h['amount'] ?? 0));
        if ($label === 'Hotel' && $supplier === '' && $amt <= 0) {
            continue;
        }
        $checkin = trim((string) ($h['checkin'] ?? ($h['check_in'] ?? '')));
        $identity = strtolower($label) . '|' . strtolower(trim((string) ($h['city'] ?? '')))
            . '|' . $checkin
            . '|' . trim((string) ($h['checkout'] ?? ($h['check_out'] ?? '')))
            . '|' . strtolower(trim((string) ($h['room_type'] ?? '')));
        $dup = $hotelSeen[$identity] ?? 0;
        $hotelSeen[$identity] = $dup + 1;
        $items[] = [
            'source_id' => crmQuotationConfirmSourceId('h', $identity, $dup),
            'key' => 'hotels',
            'label' => $label,
            'date' => bkSchedIsoDate($checkin),
            'time' => bkSchedIsoTime($h['checkin_time'] ?? ($h['check_in_time'] ?? ($h['arrival_time'] ?? ''))),
            'seq' => $seqFor('hotels'),
        ];
    }

    $flights = json_decode((string) ($row['flights_json'] ?? '[]'), true);
    $flightSeen = [];
    if (is_array($flights)) {
        foreach ($flights as $f) {
            if (!is_array($f)) {
                continue;
            }
            $amt = crmQuotationConfirmMoney($f['fare'] ?? ($f['amount'] ?? 0));
            $supplier = crmQuotationConfirmSupplierName($f);
            $label = crmQuotationFlightServiceLabel($f);
            $key = bkSchedIsTrain($f) ? 'train' : 'flight';
            if ($label === 'Flight' && $supplier === '' && $amt <= 0) {
                continue;
            }
            $identity = $key . '|' . strtolower(trim((string) ($f['name'] ?? '')))
                . '|' . strtolower(trim((string) ($f['fl_tr_no'] ?? ($f['pnr'] ?? ''))))
                . '|' . strtolower(trim((string) ($f['from'] ?? '')))
                . '|' . strtolower(trim((string) ($f['to'] ?? '')))
                . '|' . trim((string) ($f['dep_date'] ?? ($f['date'] ?? '')));
            $dup = $flightSeen[$identity] ?? 0;
            $flightSeen[$identity] = $dup + 1;
            $items[] = [
                'source_id' => crmQuotationConfirmSourceId($key === 'train' ? 't' : 'f', $identity, $dup),
                'key' => $key,
                'label' => $label,
                'date' => bkSchedIsoDate($f['dep_date'] ?? ($f['date'] ?? '')),
                'time' => bkSchedIsoTime($f['dep_time'] ?? ($f['time'] ?? '')),
                'seq' => $seqFor($key),
            ];
        }
    }

    $days = json_decode((string) ($row['itinerary_json'] ?? '[]'), true);
    $transferDays = [];
    $tourDays = [];
    $cruiseDays = [];
    if (is_array($days)) {
        foreach (array_values($days) as $index => $day) {
            if (!is_array($day)) {
                continue;
            }
            $dayDate = bkSchedIsoDate($day['date'] ?? ($day['day_date'] ?? ''));
            if ($dayDate === '') {
                $dayDate = bkSchedAddDays($travelDate, (int) $index);
            }
            $text = bkSchedPlain((string) ($day['title'] ?? '') . ' ' . (string) ($day['description'] ?? ''));
            $transferMode = trim((string) ($day['transfers'] ?? ''));
            $tourMode = trim((string) ($day['tours'] ?? ''));
            $transferTime = bkSchedIsoTime($day['pickup_time'] ?? ($day['transfer_time'] ?? ($day['time'] ?? '')));
            $tourTime = bkSchedIsoTime($day['tour_time'] ?? ($day['activity_time'] ?? ($day['time'] ?? '')));
            if ($transferMode !== '' || preg_match('/\b(transfer|pickup|pick-up|airport)\b/', $text)) {
                $transferDays[] = ['date' => $dayDate, 'time' => $transferTime];
            }
            if ($tourMode !== '' || preg_match('/\b(sightsee|sightseeing|activity|activities|excursion|tour)\b/', $text)) {
                $tourDays[] = ['date' => $dayDate, 'time' => $tourTime];
            }
            if (preg_match('/\bcruise\b/', $text)) {
                $cruiseDays[] = ['date' => $dayDate, 'time' => bkSchedIsoTime($day['dep_time'] ?? ($day['time'] ?? ''))];
            }
        }
    }

    $pushLoose = static function (string $key, string $label, array $slots) use (&$items, $seqFor): void {
        if (!$slots) {
            $items[] = [
                'source_id' => '',
                'key' => $key,
                'label' => $label,
                'date' => '',
                'time' => '',
                'seq' => $seqFor($key),
            ];
            return;
        }
        foreach ($slots as $slot) {
            $items[] = [
                'source_id' => '',
                'key' => $key,
                'label' => $label,
                'date' => (string) ($slot['date'] ?? ''),
                'time' => (string) ($slot['time'] ?? ''),
                'seq' => $seqFor($key),
            ];
        }
    };
    $pushLoose('transfers', 'Transfers', $transferDays);
    $pushLoose('tours', 'Tours', $tourDays);
    $pushLoose('cruise', 'Cruise', $cruiseDays);
    if ($travelDate !== '') {
        $items[] = [
            'source_id' => '',
            'key' => 'land_package',
            'label' => 'Land Package',
            'date' => $travelDate,
            'time' => '',
            'seq' => $seqFor('land_package'),
        ];
    }

    return $items;
}

if (isset($_GET['bk_service_schedule'])) {
    header('Content-Type: application/json; charset=utf-8');
    $scheduleId = (int) $_GET['bk_service_schedule'];
    echo json_encode([
        'success' => $scheduleId > 0,
        'items' => bkBookingServiceSchedule($conn, $scheduleId),
    ]);
    exit;
}

$bookings = array_values(array_filter(cbList($conn), static function (array $row): bool {
    // Confirmed tours only (exclude cancelled).
    return (string) ($row['phase'] ?? '') !== 'cancelled';
}));
$ledgers = cbLedgers($conn, $bookings);
$destinations = [];
$customers = [];
$suppliers = [];
$tourTypes = [];
foreach ($bookings as $row) {
    if ($row['destination'] !== '' && !in_array($row['destination'], $destinations, true)) {
        $destinations[] = $row['destination'];
    }
    if ($row['guest'] !== '' && !in_array($row['guest'], $customers, true)) {
        $customers[] = $row['guest'];
    }
    foreach ($row['suppliers'] as $name) {
        if ($name !== '' && !in_array($name, $suppliers, true)) {
            $suppliers[] = $name;
        }
    }
    if ($row['tour_type'] !== '' && !in_array($row['tour_type'], $tourTypes, true)) {
        $tourTypes[] = $row['tour_type'];
    }
}
sort($destinations);
sort($customers);
sort($suppliers);
sort($tourTypes);
$leadStageOptions = crmLeadStageOptions();
$boot = json_encode([
    'bookings' => $bookings,
    'customer_payments' => $ledgers['customer'],
    'supplier_payments' => $ledgers['supplier'],
    'activity' => $ledgers['activity'],
    'methods' => spPaymentMethods(),
    'today' => date('Y-m-d'),
    'stages' => $leadStageOptions,
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <base href="../">
    <title>All Bookings</title>
    <?php include __DIR__ . '/../includes/header-links.php'; ?>
    <link rel="stylesheet" href="crm/assets/quotation_confirm_tour_page.css?v=2">
    <link rel="stylesheet" href="crm/assets/confirm_tour_guest_modal.css?v=1">
    <link rel="stylesheet" href="assets/mz_orbit_loader.css?v=3">
    <link rel="stylesheet" href="crm/assets/quotation_preview_modal.css?v=5">
    <script>
        try {
            if (localStorage.getItem('mzBookingsSummaryCollapsed') === '1') {
                document.documentElement.classList.add('bk-summary-collapsed');
            }
        } catch (e) {}
    </script>
    <style>
        .bk-page { background: #f4f7fb; }
        .bk-page .content-wrapper, .bk-page .content { background: #f4f7fb; }
        .bk-page .content-header { display: none; }
        .bk-page .content { padding: 1rem 1.1rem 1.4rem; }
        .bk-page button, .bk-page input, .bk-page select { font-family: inherit; }
        .bk-head, .bk-foot { display: flex; justify-content: space-between; gap: 0.7rem; align-items: center; flex-wrap: wrap; }
        .bk-head { min-width: 0; align-items: center; }
        .bk-head > div:first-child {
            flex: 0 0 auto;
            min-width: 0;
            display: flex;
            align-items: center;
        }
        .bk-actions {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 0.4rem;
            flex-wrap: wrap;
            margin-left: auto;
            min-width: 0;
        }
        .bk-head .bk-actions {
            align-items: center;
            gap: 0.45rem;
            flex-wrap: nowrap;
        }
        .bk-head .bk-search {
            flex: 0 0 236px;
            width: 236px;
            min-width: 236px;
            max-width: 236px;
        }
        .bk-head #bkSort {
            min-width: 188px;
            max-width: 210px;
        }
        .bk-head .bk-select,
        .bk-head .bk-dates,
        .bk-head .bk-btn { flex: 0 0 auto; }
        .bk-head .bk-search,
        .bk-head .bk-select,
        .bk-head .bk-dates,
        .bk-head .bk-btn {
            height: 36px;
            min-height: 36px;
            max-height: 36px;
            margin: 0;
            box-sizing: border-box;
            font-weight: 400;
            font-size: 0.8rem;
            line-height: 1;
            align-self: center;
            vertical-align: middle;
        }
        .bk-head .bk-search,
        .bk-head .bk-dates,
        .bk-head .bk-btn {
            display: inline-flex;
            align-items: center;
        }
        .bk-head .bk-search,
        .bk-head .bk-dates { overflow: hidden; }
        .bk-head .bk-search { padding: 0 0.7rem; gap: 0.4rem; }
        .bk-head .bk-search i,
        .bk-head .bk-btn i {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            line-height: 1;
            flex: 0 0 auto;
        }
        .bk-head .bk-search input,
        .bk-head .bk-dates input {
            height: 34px;
            min-height: 0;
            max-height: 34px;
            margin: 0;
            padding: 0;
            border: 0;
            background: transparent;
            box-sizing: border-box;
            font-weight: 400;
            font-size: 0.8rem;
            line-height: 34px;
        }
        .bk-head .bk-select {
            padding: 0 1.7rem 0 0.7rem;
            font-weight: 400;
            line-height: 34px;
            appearance: none;
            -webkit-appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='10' height='6' viewBox='0 0 10 6'%3E%3Cpath fill='%2364748b' d='M1 1l4 4 4-4'/%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 0.6rem center;
            background-size: 10px 6px;
        }
        .bk-head .bk-dates { padding: 0 0.55rem; gap: 0.35rem; }
        .bk-head .bk-dates input { width: 118px; }
        .bk-head .bk-dates input::-webkit-datetime-edit,
        .bk-head .bk-dates input::-webkit-datetime-edit-fields-wrapper {
            padding: 0;
            line-height: 34px;
        }
        .bk-head .bk-dates input::-webkit-calendar-picker-indicator {
            margin: 0;
            padding: 0;
        }
        .bk-head .bk-dates span {
            display: inline-flex;
            align-items: center;
            height: 34px;
            margin: 0;
            font-weight: 400;
            font-size: 0.8rem;
            line-height: 1;
            color: #64748b;
        }
        .bk-head .bk-btn { padding: 0 0.75rem; gap: 0.35rem; }
        .bk-head .bk-summary-toggle {
            width: 36px;
            height: 36px;
            padding: 0;
            justify-content: center;
        }
        .bk-head .bk-summary-toggle i { display: block; line-height: 1; }
        .bk-tabs-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.55rem;
            flex-wrap: wrap;
            margin: 0 0 0.55rem;
        }
        .bk-tabs-row .bk-tabs { flex: 1 1 auto; margin: 0; min-width: 0; }
        .bk-add-booking {
            flex: 0 0 auto;
            margin-left: auto;
            white-space: nowrap;
            text-decoration: none;
        }
        .bk-add-booking:hover { color: #fff; text-decoration: none; }
        .bk-title { margin: 0; font-size: 1.45rem; font-weight: 800; line-height: 36px; color: #0f172a; white-space: nowrap; }
        .bk-sub { margin: 0.2rem 0 0; color: #94a3b8; font-size: 0.86rem; max-width: 720px; }
        .bk-actions { display: flex; gap: 0.4rem; flex-wrap: wrap; align-items: center; }
        .bk-btn, .bk-search, .bk-select, .bk-dates { height: 36px; border-radius: 10px; border: 1px solid #e6ebf2; background: #fff; color: #334155; font-size: 0.8rem; font-weight: 700; }
        .bk-btn { padding: 0 0.75rem; display: inline-flex; align-items: center; gap: 0.35rem; }
        .bk-btn-red { background: #e11d48; border-color: #e11d48; color: #fff; }
        .bk-dates { display: inline-flex; align-items: center; gap: 0.3rem; padding: 0 0.5rem; }
        .bk-dates input { border: 0; outline: none; width: 124px; font-weight: 600; }
        .bk-select { padding: 0 0.5rem; }
        .bk-summary-toggle { width: 36px; padding: 0; justify-content: center; flex: 0 0 36px; }
        .bk-summary-toggle i { transition: transform 300ms ease; }
        .bk-summary-toggle.is-collapsed i,
        html.bk-summary-collapsed .bk-summary-toggle i { transform: rotate(180deg); }
        .bk-summary {
            display: grid;
            grid-template-rows: 1fr;
            transition: grid-template-rows 300ms ease, opacity 300ms ease;
        }
        .bk-summary-inner { overflow: hidden; min-height: 0; }
        .bk-summary.is-collapsed,
        html.bk-summary-collapsed .bk-summary {
            grid-template-rows: 0fr;
            opacity: 0;
            pointer-events: none;
        }
        .bk-search { display: flex; align-items: center; gap: 0.35rem; padding: 0 0.65rem; min-width: 220px; flex: 1; font-weight: 500; }
        .bk-search input { border: 0; outline: none; width: 100%; font-weight: 500; }
        .bk-reset { border: 0; background: transparent; color: #e11d48; font-weight: 800; height: 36px; }
        .bk-stats { display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)); gap: 0.65rem; margin: 0.85rem 0; }
        .bk-stat { background: #fff; border-radius: 14px; padding: 0.75rem 0.8rem; box-shadow: 0 8px 24px rgba(15, 23, 42, 0.04); min-height: 92px; }
        .bk-stat .bk-ico { width: 34px; height: 34px; border-radius: 10px; display: inline-flex; align-items: center; justify-content: center; color: #fff; margin-bottom: 0.35rem; }
        .bk-stat b { display: block; font-size: 1.25rem; color: #0f172a; line-height: 1.15; }
        .bk-stat span, .bk-stat small { display: block; }
        .bk-stat span { color: #64748b; font-size: 0.75rem; font-weight: 700; }
        .bk-stat small { color: #16a34a; font-weight: 800; }
        .bk-stat small.is-down { color: #e11d48; }
        .bk-card { background: #fff; border-radius: 16px; box-shadow: 0 8px 24px rgba(15, 23, 42, 0.04); padding: 0.85rem; }
        .bk-mini { display: flex; gap: 0.5rem; align-items: center; padding: 0.4rem 0; border-bottom: 1px solid #f8fafc; }
        .bk-mini:last-child { border-bottom: 0; }
        .bk-photo { width: 42px; height: 36px; border-radius: 8px; background: linear-gradient(135deg, #fecdd3, #ffe4e6); color: #e11d48; display: inline-flex; align-items: center; justify-content: center; flex: 0 0 auto; }
        .bk-mini b, .bk-guest b, .bk-code b { display: block; color: #0f172a; }
        .bk-muted { color: #94a3b8; font-size: 0.72rem; }
        .bk-layout { display: grid; grid-template-columns: minmax(0, 1fr); gap: 0.75rem; align-items: start; }
        .bk-head { margin-bottom: 0.55rem; }
        .bk-tabs { display: flex; flex-wrap: wrap; align-items: center; gap: 0.4rem; margin: 0; padding: 0; border: 0; }
        .bk-tabs button {
            display: inline-flex; align-items: center; gap: 0.35rem;
            height: 32px; padding: 0 0.55rem 0 0.62rem;
            border: 0; border-radius: 999px;
            background: #f8fafc; color: #475569;
            font-weight: 700; font-size: 0.76rem; line-height: 1;
            white-space: nowrap; box-shadow: none;
            transition: background-color 180ms ease, color 180ms ease, box-shadow 180ms ease;
        }
        .bk-tabs button i { font-size: 0.72rem; }
        .bk-tab-count {
            display: inline-flex; align-items: center; justify-content: center;
            min-width: 1.25rem; height: 1.15rem; padding: 0 0.32rem;
            border-radius: 999px; background: #fff; color: #334155;
            font-size: 0.68rem; font-weight: 800; line-height: 1;
        }
        .bk-tabs button[data-tab="all"] { background: #fff1f2; color: #9f1239; }
        .bk-tabs button[data-tab="upcoming"] { background: #eff6ff; color: #1d4ed8; }
        .bk-tabs button[data-tab="ongoing"] { background: #fff7ed; color: #c2410c; }
        .bk-tabs button[data-tab="completed"] { background: #f0fdf4; color: #15803d; }
        .bk-tabs button[data-tab="customer"] { background: #ecfeff; color: #0e7490; }
        .bk-tabs button[data-tab="supplier"] { background: #faf5ff; color: #7e22ce; }
        .bk-tabs button:hover { filter: brightness(0.97); box-shadow: 0 1px 2px rgba(15, 23, 42, 0.06); }
        .bk-tabs button.is-on,
        .bk-tabs button.is-on:hover {
            background: #e11d48; color: #fff; filter: none;
            box-shadow: 0 4px 10px rgba(225, 29, 72, 0.18);
        }
        .bk-tabs button.is-on .bk-tab-count { background: rgba(255, 255, 255, 0.2); color: #fff; }
        .bk-page .bk-table-wrap {
            overflow: auto;
            background: #fff;
            border-top: 1px solid #e5e7eb;
            scrollbar-width: thin;
            scrollbar-color: #475569 #e5e7eb;
        }
        .bk-page table.bk-table {
            width: 100%;
            min-width: 1120px;
            table-layout: fixed;
            border-collapse: collapse;
            font-family: inherit;
            font-size: calc(0.8125rem + 1px);
            background: #fff;
            border: 1px solid #e5e7eb;
            box-sizing: border-box;
        }
        .bk-page .bk-table th {
            text-align: left;
            color: #6b7280;
            font-size: calc(0.72rem + 1px);
            font-weight: 700;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            padding: 0.85rem 0.75rem;
            border: none;
            border-bottom: 1px solid #e5e7eb;
            white-space: nowrap;
            background: #fff;
            position: sticky;
            top: 0;
            z-index: 2;
            vertical-align: middle;
            box-shadow: inset 0 -1px 0 #e5e7eb;
        }
        .bk-page .bk-table td {
            padding: 0.35rem 0.75rem;
            border-top: 1px solid #f3f4f6;
            vertical-align: middle;
            color: #374151;
            line-height: 1.35;
            overflow: hidden;
            white-space: nowrap;
            text-overflow: ellipsis;
            background: #fff;
            max-width: 0;
            position: relative;
            z-index: 0;
        }
        .bk-page .bk-table tbody tr:hover td { background: #fafafa; }
        .bk-page .bk-table tbody tr:last-child td { border-bottom: 1px solid #e5e7eb; }
        .bk-page .bk-table tr.is-highlight td { background: #fff1f2; }
        .bk-page .bk-table tr.is-highlight td:first-child { box-shadow: inset 3px 0 0 #e11d2e; }
        .bk-page .bk-table tr.is-highlight:hover td { background: #ffe4e6; }
        .bk-page .bk-table tr.is-svc-popup-open { position: relative; z-index: 40; }
        .bk-page .bk-table tr.is-svc-popup-open td.col-bk-svc { overflow: visible; z-index: 41; }
        .bk-page .bk-table td.bk-empty { white-space: normal; overflow: visible; max-width: none; }
        .bk-page .bk-table .col-bk-id { width: 16%; }
        .bk-page .bk-table .col-bk-guest { width: 14%; }
        .bk-page .bk-table .col-bk-dest { width: 15%; }
        .bk-page .bk-table .col-bk-date { width: 9%; text-align: center; }
        .bk-page .bk-table .col-bk-svc { width: 8%; text-align: center; }
        .bk-page .bk-table .col-bk-stage { width: 9%; text-align: center; overflow: visible; max-width: none; }
        .bk-page .bk-table .col-bk-status { width: 8%; text-align: center; }
        .bk-page .bk-table .col-bk-sup-pay { width: 168px; text-align: center; overflow: visible; max-width: none; }
        .bk-page .bk-table .col-bk-actions { width: 118px; text-align: center; overflow: visible; max-width: none; }
        .bk-page .bk-table th.col-bk-sup-pay { white-space: normal; line-height: 1.2; }
        /* Supplier payment status — bookings listing badges only */
        .bk-page .ld-book-status {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-wrap: nowrap;
            gap: 5px;
            max-width: 100%;
            white-space: nowrap;
            vertical-align: middle;
        }
        .bk-page .ld-book-status-empty {
            color: #94a3b8;
            font-weight: 600;
        }
        .bk-page .ld-book-status-icon {
            position: relative;
            width: 28px;
            height: 28px;
            border-radius: 8px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 15px;
            line-height: 1;
            flex: 0 0 28px;
            border: 1px solid transparent;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.08);
            cursor: pointer;
            transition: transform 0.16s ease, box-shadow 0.16s ease, border-color 0.16s ease;
        }
        .bk-page .ld-book-status-icon i {
            font-size: 15px;
            line-height: 1;
        }
        .bk-page .ld-book-status-icon::after {
            content: '';
            position: absolute;
            right: 2px;
            bottom: 2px;
            width: 6px;
            height: 6px;
            border-radius: 50%;
            border: 1.5px solid #fff;
            box-sizing: border-box;
            pointer-events: none;
        }
        .bk-page .ld-book-status-icon:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 14px rgba(15, 23, 42, 0.14);
        }
        .bk-page .ld-book-status-icon:focus { outline: none; }
        .bk-page .ld-book-status-icon:focus-visible {
            outline: 2px solid rgba(37, 99, 235, 0.45);
            outline-offset: 1px;
        }
        .bk-page .ld-book-status-icon.is-unpaid {
            background: #fef2f2;
            border-color: #fecaca;
            color: #b91c1c;
        }
        .bk-page .ld-book-status-icon.is-unpaid::after { background: #b91c1c; }
        .bk-page .ld-book-status-icon.is-partial {
            background: #fffbeb;
            border-color: #fde68a;
            color: #b45309;
        }
        .bk-page .ld-book-status-icon.is-partial::after { background: #b45309; }
        .bk-page .ld-book-status-icon.is-paid {
            background: #f0fdf4;
            border-color: #bbf7d0;
            color: #15803d;
        }
        .bk-page .ld-book-status-icon.is-paid::after { background: #15803d; }
        body.bk-page > .bk-sup-tip {
            display: none;
            position: fixed;
            z-index: 2100;
            min-width: 228px;
            max-width: 300px;
            padding: 0.6rem 0.75rem 0.65rem;
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            box-shadow: 0 12px 28px rgba(15, 23, 42, 0.16);
            color: #334155;
            font-size: 0.75rem;
            line-height: 1.35;
            pointer-events: none;
        }
        body.bk-page > .bk-sup-tip.is-open { display: block; }
        body.bk-page > .bk-sup-tip .bk-sup-tip-name {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.6rem;
            margin-bottom: 0.4rem;
            font-weight: 700;
            color: #0f172a;
        }
        body.bk-page > .bk-sup-tip .bk-sup-tip-status {
            flex: 0 0 auto;
            border-radius: 999px;
            padding: 0.08rem 0.42rem;
            font-size: 0.66rem;
            font-weight: 700;
            letter-spacing: 0.01em;
        }
        body.bk-page > .bk-sup-tip .bk-sup-tip-status.is-paid { background: #dcfce7; color: #15803d; }
        body.bk-page > .bk-sup-tip .bk-sup-tip-status.is-partial { background: #fef3c7; color: #b45309; }
        body.bk-page > .bk-sup-tip .bk-sup-tip-status.is-unpaid { background: #fee2e2; color: #b91c1c; }
        body.bk-page > .bk-sup-tip .bk-sup-tip-row {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 0.85rem;
            padding: 0.16rem 0;
        }
        body.bk-page > .bk-sup-tip .bk-sup-tip-row span {
            flex: 0 0 5.6rem;
            color: #94a3b8;
        }
        body.bk-page > .bk-sup-tip .bk-sup-tip-row b {
            flex: 1 1 auto;
            min-width: 0;
            font-weight: 700;
            color: #1e293b;
            text-align: right;
            overflow-wrap: anywhere;
        }
        .bk-page .bk-table tbody td.col-bk-sup-pay {
            overflow: visible;
            white-space: nowrap !important;
            text-align: center;
            vertical-align: middle;
            max-width: none;
        }
        .bk-table .lead-stage-select {
            font-weight: 700;
            padding: 0.35rem 0.75rem;
            border-radius: 999px;
            font-size: calc(0.68rem + 1px);
            border: 1px solid transparent;
            white-space: nowrap;
            display: inline-block;
            text-align: center;
            line-height: 1.25;
            text-transform: uppercase;
            letter-spacing: 0.02em;
            max-width: 100%;
            cursor: pointer;
            appearance: none;
            -webkit-appearance: none;
            -moz-appearance: none;
            background-image: none;
        }
        .bk-table .lead-stage-select::-ms-expand { display: none; }
        .bk-table .lead-stage-select:focus {
            outline: none;
            box-shadow: 0 0 0 2px rgba(229, 57, 53, 0.16);
        }
        .bk-table .lead-stage-select.stage-new_lead {
            background-color: #e3f2fd;
            border-color: #bbdefb;
            color: #1e88e5;
        }
        .bk-table .lead-stage-select.stage-quoted {
            background-color: #fff3e0;
            border-color: #ffe0b2;
            color: #fb8c00;
        }
        .bk-table .lead-stage-select.stage-confirmed {
            background-color: #e8f5e9;
            border-color: #c8e6c9;
            color: #43a047;
        }
        .bk-table .lead-stage-select.stage-lost {
            background-color: #f5f5f5;
            border-color: #e0e0e0;
            color: #757575;
        }
        .bk-table .lead-stage-select[data-stage-auto="1"] { cursor: default; }
        .bk-id-cell {
            display: block;
            max-width: 100%;
            padding: 0;
            margin: 0;
            border: 0;
            background: transparent;
            text-align: left;
            cursor: pointer;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .bk-id-cell { line-height: 1.35; }
        .bk-id-uid { font-weight: 700; color: #e53935; }
        .bk-id-cell:hover .bk-id-uid,
        .bk-id-cell:focus .bk-id-uid { color: #c62828; text-decoration: underline; }
        .bk-id-cell:focus { outline: none; }
        .bk-id-meta { color: #9ca3af; font-size: calc(0.72rem + 1px); font-weight: 400; }
        .bk-guest-wrap {
            display: flex;
            align-items: center;
            flex-wrap: nowrap;
            gap: 0.35rem;
            min-width: 0;
            max-width: 100%;
            font-weight: 600;
            color: #111827;
        }
        .bk-guest-initials {
            flex: 0 0 auto;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 28px;
            height: 28px;
            border-radius: 50%;
            background: #e0f2fe;
            color: #0369a1;
            font-size: 0.68rem;
            font-weight: 700;
            letter-spacing: 0.02em;
            line-height: 1;
        }
        .bk-guest-name {
            text-transform: capitalize;
            font-weight: 600;
            color: #0f172a;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            min-width: 0;
            cursor: help;
        }
        .bk-pax-badge {
            display: inline-flex;
            align-items: center;
            flex-shrink: 0;
            background: #ecfdf5;
            color: #047857;
            border-radius: 999px;
            padding: 0.2rem 0.5rem;
            font-size: calc(0.72rem + 1px);
            font-weight: 600;
        }
        .bk-route {
            display: block;
            max-width: 100%;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            font-size: calc(0.8125rem + 1px);
            font-weight: 600;
            color: #374151;
            line-height: 1.25;
        }
        .bk-route-nights { color: #e53935; font-weight: 700; }
        .bk-route-sep, .bk-route-extra { font-weight: 400; color: #6b7280; }
        .bk-date-badge {
            display: inline-block;
            color: #e53935;
            font-weight: 700;
            white-space: nowrap;
            max-width: 100%;
            overflow: hidden;
            text-overflow: ellipsis;
            vertical-align: middle;
        }
        .bk-date-badge i { margin-right: 0.2rem; color: #e53935; }
        .bk-table .col-bk-date, .bk-table .col-bk-svc, .bk-table .col-bk-stage, .bk-table .col-bk-status, .bk-table .col-bk-sup-pay, .bk-table .col-bk-actions { text-align: center; }
        .bk-svc-pills {
            display: inline-flex;
            flex-wrap: nowrap;
            align-items: center;
            justify-content: center;
            gap: 0.3rem;
            max-width: 100%;
            min-width: 0;
            overflow: hidden;
            white-space: nowrap;
            vertical-align: middle;
        }
        .bk-svc-pills.svc-pills-collapsible { position: relative; cursor: default; }
        .bk-svc-pills.svc-pills-collapsible.is-open { overflow: visible; z-index: 5; }
        .bk-page .svc-pills-popup { display: none; }
        .bk-svc-pill, body.bk-page > .svc-pills-popup .svc-pill {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 0.22rem 0.55rem;
            border-radius: 999px;
            font-size: calc(0.72rem + 1px);
            font-weight: 600;
            white-space: nowrap;
            line-height: 1.2;
            border: none;
            background: #ede9fe;
            color: #6d28d9;
        }
        .bk-svc-pill i, body.bk-page > .svc-pills-popup .svc-pill i { font-size: calc(0.72rem + 1px); }
        .bk-svc-pill.is-flight, body.bk-page > .svc-pills-popup .svc-pill.is-flight { background: #dbeafe; color: #1d4ed8; }
        .bk-svc-pill.is-hotel, body.bk-page > .svc-pills-popup .svc-pill.is-hotel { background: #ffedd5; color: #c2410c; }
        .bk-svc-pill.is-tour, body.bk-page > .svc-pills-popup .svc-pill.is-tour { background: #ede9fe; color: #6d28d9; }
        .bk-svc-pill.is-vehicle, body.bk-page > .svc-pills-popup .svc-pill.is-vehicle { background: #ccfbf1; color: #0f766e; }
        .bk-svc-pill.is-sight, body.bk-page > .svc-pills-popup .svc-pill.is-sight { background: #fce7f3; color: #be185d; }
        .bk-svc-pill.is-cruise, body.bk-page > .svc-pills-popup .svc-pill.is-cruise { background: #e0e7ff; color: #4338ca; }
        .bk-svc-pill.is-visa, body.bk-page > .svc-pills-popup .svc-pill.is-visa { background: #fef3c7; color: #b45309; }
        .bk-svc-pill.is-passport, body.bk-page > .svc-pills-popup .svc-pill.is-passport { background: #f1f5f9; color: #475569; }
        .bk-svc-pill.is-forex, body.bk-page > .svc-pills-popup .svc-pill.is-forex { background: #ecfccb; color: #3f6212; }
        .bk-svc-pill.is-train, body.bk-page > .svc-pills-popup .svc-pill.is-train { background: #e0f2fe; color: #0369a1; }
        .bk-svc-pill.is-insure, body.bk-page > .svc-pills-popup .svc-pill.is-insure { background: #f1f5f9; color: #334155; }
        body.bk-page > .svc-pills-popup {
            display: none;
            position: fixed;
            z-index: 2050;
            flex-direction: column;
            align-items: flex-start;
            gap: 0.35rem;
            padding: 0.45rem 0.55rem;
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            box-shadow: 0 12px 28px rgba(15, 23, 42, 0.2);
            min-width: 9rem;
            pointer-events: auto;
        }
        body.bk-page > .svc-pills-popup.is-open { display: flex !important; }
        body.bk-page > .svc-pills-popup::before {
            content: '';
            position: absolute;
            left: 0;
            right: 0;
            top: -8px;
            height: 8px;
        }
        .bk-due { color: #e11d48; font-weight: 700; }
        .bk-ok { color: #15803d; font-weight: 800; }
        .bk-pill {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 999px;
            padding: 0.28rem 0.65rem;
            font-weight: 700;
            font-size: calc(0.68rem + 1px);
            text-transform: uppercase;
            letter-spacing: 0.02em;
            line-height: 1.25;
            white-space: nowrap;
        }
        .bk-pill.is-confirmed, .bk-pill.is-paid { background: #dcfce7; color: #15803d; }
        .bk-pill.is-progress, .bk-pill.is-partial { background: #ffedd5; color: #c2410c; }
        .bk-pill.is-completed { background: #dbeafe; color: #1d4ed8; }
        .bk-pill.is-cancelled, .bk-pill.is-pending { background: #f1f5f9; color: #64748b; }
        .bk-pill.is-overdue { background: #ffe4e6; color: #be123c; }
        .bk-page .bk-action-btns {
            display: inline-flex;
            gap: 4px;
            align-items: center;
            justify-content: center;
            flex-wrap: nowrap;
            white-space: nowrap;
        }
        .bk-action-btns .btn-icon {
            width: 28px;
            height: 28px;
            min-width: 28px;
            min-height: 28px;
            padding: 0;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 7px;
            border: 1px solid transparent;
            font-size: calc(0.72rem + 1px);
            line-height: 1;
            text-decoration: none;
            background: #f5f5f5;
            color: #616161;
            cursor: pointer;
            transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease, box-shadow 0.15s ease;
        }
        .bk-action-btns .btn-view {
            background: #e8f5e9;
            border-color: #c8e6c9;
            color: #2e7d32 !important;
        }
        .bk-action-btns .btn-view:hover {
            background: #c8e6c9;
            color: #1b5e20 !important;
            border-color: #a5d6a7;
            box-shadow: 0 1px 3px rgba(46, 125, 50, 0.15);
        }
        .bk-action-btns .btn-book {
            background: #fff7ed;
            border-color: #fed7aa;
            color: #c2410c !important;
        }
        .bk-action-btns .btn-book .btn-book-img,
        .bk-action-btns .btn-confirmed .btn-book-img {
            width: 16px;
            height: 16px;
            object-fit: contain;
            display: block;
            pointer-events: none;
        }
        .bk-action-btns .btn-book:hover {
            background: #ffedd5;
            color: #9a3412 !important;
            border-color: #fdba74;
            box-shadow: 0 1px 3px rgba(194, 65, 12, 0.15);
        }
        .bk-action-btns .btn-more {
            background: #f5f5f5;
            border-color: #e0e0e0;
            color: #616161 !important;
        }
        .bk-action-btns .btn-more:hover,
        .bk-action-btns .btn-more[aria-expanded="true"] {
            background: #eeeeee;
            color: #424242 !important;
            border-color: #bdbdbd;
        }
        .bk-table tr.is-actions-dropdown-open td.col-bk-actions {
            overflow: visible;
            z-index: 5;
            position: relative;
        }
        .bk-actions-more { position: relative; display: inline-block; }
        .bk-actions-menu {
            display: none;
            position: fixed;
            min-width: 11.5rem;
            padding: 0.35rem 0;
            border: 1px solid #e2e8f0;
            border-radius: 0.35rem;
            background: #fff;
            box-shadow: 0 8px 24px rgba(15, 23, 42, 0.12);
            z-index: 2060;
        }
        .bk-actions-menu.is-open { display: block; }
        .bk-actions-menu .dropdown-item {
            display: flex;
            align-items: center;
            width: 100%;
            border: 0;
            background: #fff;
            padding: 0.45rem 0.85rem;
            font-size: 0.82rem;
            color: #334155;
            text-align: left;
            cursor: pointer;
        }
        .bk-actions-menu .dropdown-item i {
            width: 1.1rem;
            text-align: center;
            margin-right: 0.45rem;
        }
        .bk-actions-menu .dropdown-item:hover { background: #f8fafc; }
        .bk-actions-menu .dropdown-item.text-danger { color: #dc2626; }
        .bk-actions-menu .dropdown-item.text-danger:hover { background: #fef2f2; }
        .bk-actions-menu .dropdown-divider {
            height: 0;
            margin: 0.3rem 0;
            border-top: 1px solid #e2e8f0;
        }
        #bkChart .modal-dialog { max-width: 1280px; width: calc(100% - 1.25rem); margin: 0.65rem auto; }
        #bkChart .modal-content {
            border: 0;
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 18px 40px rgba(15, 23, 42, 0.22);
            max-height: calc(100vh - 1.5rem);
        }
        #bkChart .modal-header {
            position: relative;
            overflow: hidden;
            background: linear-gradient(90deg, #c8102e 0%, #d4142a 48%, #be1026 100%);
            border: 0;
            color: #fff;
            align-items: center;
            padding: 0.95rem 1.15rem 0.95rem 1rem;
        }
        #bkChart .modal-header:before,
        #bkChart .modal-header:after {
            content: "";
            position: absolute;
            pointer-events: none;
            background: rgba(255, 255, 255, 0.06);
            transform: skewX(-24deg);
        }
        #bkChart .modal-header:before { right: 78px; top: -28px; width: 92px; height: 140px; }
        #bkChart .modal-header:after { right: 18px; top: -36px; width: 54px; height: 150px; background: rgba(0, 0, 0, 0.08); }
        #bkChart .bk-chart-brand { display: flex; align-items: center; gap: 0.8rem; position: relative; z-index: 1; min-width: 0; }
        #bkChart .bk-chart-logo {
            width: 46px;
            height: 46px;
            border-radius: 12px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: rgba(255, 255, 255, 0.16);
            color: #fff !important;
            font-size: 1.35rem;
            flex: 0 0 auto;
        }
        #bkChart .bk-chart-logo i { color: #fff !important; }
        #bkChart .bk-chart-brand-copy { padding-left: 0.8rem; border-left: 1px solid rgba(255, 255, 255, 0.35); min-width: 0; }
        #bkChart .modal-title { font-size: 1.28rem; font-weight: 800; margin: 0; line-height: 1.15; color: #fff !important; }
        #bkChart .bk-chart-sub { display: block; margin-top: 0.18rem; font-size: 0.78rem; font-weight: 500; color: #fff !important; opacity: 0.95; }
        #bkChart .modal-header .close,
        #bkChart .modal-header .close span {
            position: relative;
            z-index: 1;
            color: #fff !important;
            opacity: 1 !important;
            text-shadow: none;
            font-size: 1.7rem;
            font-weight: 300;
            margin: 0;
            padding: 0 0.15rem;
            line-height: 1;
            background: transparent;
        }
        #bkChart .modal-body {
            background: #fff;
            padding: 0.95rem 1rem 1rem;
            max-height: calc(100vh - 118px);
            overflow-y: auto;
        }
        #bkChart .bk-chart-grid {
            display: grid;
            grid-template-columns: minmax(0, 1.22fr) minmax(0, 0.78fr);
            gap: 0.85rem;
            align-items: stretch;
        }
        #bkChart .bk-chart-panel {
            display: flex;
            flex-direction: column;
            min-width: 0;
            border: 1px solid #f0d7db;
            border-radius: 12px;
            overflow: hidden;
            background: #fff;
        }
        #bkChart .bk-chart-panel-head {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            background: linear-gradient(90deg, #c8102e, #d7192f);
            color: #fff;
            font-size: 0.95rem;
            font-weight: 800;
            padding: 0.62rem 0.85rem;
        }
        #bkChart .bk-chart-panel-body { flex: 1 1 auto; padding: 0.7rem 0.7rem 0.55rem; min-width: 0; }
        #bkChart .bk-chart-history-title {
            display: flex;
            align-items: center;
            gap: 0.4rem;
            margin: 0.1rem 0.15rem 0.45rem;
            color: #d4142a;
            font-size: 0.9rem;
            font-weight: 800;
        }
        #bkChart .bk-chart-table-wrap { overflow-x: auto; }
        #bkChart .bk-chart-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        #bkChart .bk-chart-table th,
        #bkChart .bk-chart-table td {
            padding: 0.5rem 0.28rem;
            border-bottom: 1px solid #eef1f5;
            font-size: 0.74rem;
            vertical-align: middle;
            white-space: nowrap;
        }
        #bkChart .bk-chart-table-supplier th:nth-child(2),
        #bkChart .bk-chart-table-supplier td:nth-child(2) { width: 27%; }
        #bkChart .bk-chart-table-supplier th:nth-child(3),
        #bkChart .bk-chart-table-supplier td:nth-child(3) { width: 18%; }
        #bkChart .bk-chart-table-supplier th:nth-child(7),
        #bkChart .bk-chart-table-supplier td:nth-child(7) { width: 118px; }
        #bkChart .bk-chart-table-supplier td:nth-child(2),
        #bkChart .bk-chart-table-supplier td:nth-child(3) { white-space: normal; }
        #bkChart .bk-chart-table-history th:nth-child(2),
        #bkChart .bk-chart-table-history td:nth-child(2) { width: 24%; }
        #bkChart .bk-chart-table-history th:nth-child(4),
        #bkChart .bk-chart-table-history td:nth-child(4) { width: 24%; white-space: normal; }
        #bkChart .bk-chart-table th {
            color: #334155;
            font-weight: 800;
            background: #f4f5f7;
        }
        #bkChart .bk-chart-table th:first-child,
        #bkChart .bk-chart-table td:first-child { width: 28px; color: #64748b; font-weight: 700; text-align: center; }
        #bkChart .bk-chart-table td { color: #1e293b; font-weight: 600; }
        #bkChart .bk-chart-table td.bk-chart-amt { font-weight: 800; }
        #bkChart .bk-chart-svc { display: inline-flex; align-items: flex-start; gap: 0.35rem; font-weight: 800; color: #0f172a; white-space: normal; line-height: 1.25; }
        #bkChart .bk-chart-svc i { margin-top: 0.12rem; flex: 0 0 auto; }
        #bkChart .bk-chart-svc i { width: 14px; text-align: center; font-size: 0.78rem; }
        #bkChart .bk-chart-svc.is-hotel i, #bkChart .bk-chart-svc.is-flight i, #bkChart .bk-chart-svc.is-land i, #bkChart .bk-chart-svc.is-sight i { color: #e11d48; }
        #bkChart .bk-chart-svc.is-hotel i { color: #f59e0b; }
        #bkChart .bk-chart-svc.is-car i, #bkChart .bk-chart-svc.is-train i, #bkChart .bk-chart-svc.is-other i { color: #e11d48; }
        #bkChart .bk-pay-status {
            display: inline-flex;
            align-items: center;
            gap: 0.28rem;
            border-radius: 999px;
            padding: 0.16rem 0.48rem 0.16rem 0.22rem;
            font-size: 0.68rem;
            font-weight: 800;
        }
        #bkChart .bk-pay-status i {
            width: 14px;
            height: 14px;
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            font-size: 0.52rem;
        }
        #bkChart .bk-pay-status.is-paid { background: #dcfce7; color: #15803d; }
        #bkChart .bk-pay-status.is-paid i { background: #16a34a; }
        #bkChart .bk-pay-status.is-partial { background: #ffedd5; color: #c2410c; }
        #bkChart .bk-pay-status.is-partial i { background: #ea580c; }
        #bkChart .bk-pay-status.is-unpaid { background: #fee2e2; color: #dc2626; }
        #bkChart .bk-pay-status.is-unpaid i { background: #dc2626; }
        #bkChart .bk-chart-method { display: inline-flex; align-items: center; gap: 0.38rem; font-weight: 700; }
        #bkChart .bk-chart-method-ico {
            width: 22px;
            height: 22px;
            border-radius: 6px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.62rem;
            font-weight: 800;
        }
        #bkChart .bk-chart-method.is-upi .bk-chart-method-ico { background: #ede9fe; color: #6d28d9; font-size: 0.52rem; }
        #bkChart .bk-chart-method.is-bank .bk-chart-method-ico { background: #dbeafe; color: #1d4ed8; }
        #bkChart .bk-chart-method.is-cash .bk-chart-method-ico { background: #dcfce7; color: #15803d; }
        #bkChart .bk-chart-method.is-card .bk-chart-method-ico { background: #e0e7ff; color: #4338ca; }
        #bkChart .bk-chart-method.is-cheque .bk-chart-method-ico { background: #fef3c7; color: #b45309; }
        #bkChart .bk-chart-method.is-other .bk-chart-method-ico { background: #f1f5f9; color: #475569; }
        #bkChart .bk-chart-foot {
            display: flex;
            align-items: center;
            gap: 0.7rem;
            margin: 0.15rem 0.7rem 0.7rem;
            padding: 0.62rem 0.75rem;
            border-radius: 10px;
            background: #fdecee;
        }
        #bkChart .bk-chart-foot-title {
            display: flex;
            align-items: center;
            gap: 0.4rem;
            color: #d4142a;
            font-size: 0.84rem;
            font-weight: 800;
            white-space: nowrap;
            padding-right: 0.7rem;
            border-right: 1px solid #f3c5cb;
        }
        #bkChart .bk-chart-foot-metrics {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 0.4rem;
            flex: 1 1 auto;
            min-width: 0;
        }
        #bkChart .bk-chart-foot-metrics span { display: block; color: #94a3b8; font-size: 0.68rem; font-weight: 700; }
        #bkChart .bk-chart-foot-metrics b { display: block; color: #0f172a; font-size: 0.92rem; font-weight: 800; }
        #bkChart .bk-chart-foot-metrics b.is-paid { color: #16a34a; }
        #bkChart .bk-chart-foot-metrics b.is-due { color: #dc2626; }
        #bkChart .bk-chart-empty { color: #94a3b8; font-size: 0.82rem; padding: 0.7rem 0.2rem; }
        @media (max-width: 991.98px) {
            #bkChart .bk-chart-grid { grid-template-columns: 1fr; }
        }
        @media (max-width: 575.98px) {
            #bkChart .bk-chart-foot { flex-direction: column; align-items: stretch; }
            #bkChart .bk-chart-foot-title { border-right: 0; padding-right: 0; }
            #bkChart .modal-title { font-size: 1.05rem; }
        }
        .bk-foot { margin-top: 0.7rem; color: #64748b; font-size: 0.78rem; }
        .bk-pages button { height: 30px; min-width: 30px; border-radius: 8px; border: 1px solid #e6ebf2; background: #fff; font-weight: 700; }
        .bk-pages button.is-on { background: #e11d48; color: #fff; border-color: #e11d48; }
        .bk-empty { color: #94a3b8; padding: 1rem 0.2rem; }
        #bkView .modal-header, #bkPay .modal-header { background: #e11d48; color: #fff; }
        #bkView .modal-header .close, #bkPay .modal-header .close { color: #fff; opacity: 1; text-shadow: none; }
        .bk-kv { display: flex; justify-content: space-between; gap: 0.6rem; padding: 0.28rem 0; font-size: 0.82rem; }
        .bk-kv span { color: #94a3b8; }
        @media (max-width: 1199.98px) {
            .bk-stats { grid-template-columns: repeat(3, minmax(0, 1fr)); }
            .bk-layout { grid-template-columns: 1fr; }
            .bk-head .bk-actions { flex-wrap: wrap; }
            .bk-head .bk-search { width: 236px; flex-basis: 236px; min-width: 236px; max-width: 236px; }
        }
        @media (max-width: 767.98px) {
            .bk-stats { grid-template-columns: 1fr 1fr; }
            .bk-actions { width: 100%; margin-left: 0; justify-content: flex-start; }
            .bk-head .bk-actions { flex-wrap: wrap; }
            .bk-head .bk-search { flex: 1 1 100%; width: 100%; min-width: 0; max-width: none; }
            .bk-tabs-row { align-items: stretch; }
            .bk-add-booking { margin-left: 0; }
        }
        body.bk-page #confirmTourModal #ctDetailRows.bk-svc-chrono {
            display: flex;
            flex-direction: column;
        }
        body.bk-page #confirmTourModal .modal-dialog {
            max-width: min(1140px, calc(100vw - 1.25rem));
        }
        body.bk-page #confirmTourModal .modal-content,
        body.bk-page #confirmTourModal .modal-body {
            overflow-x: hidden;
        }
        body.bk-page #confirmTourModal .modal-body {
            overflow-y: auto;
        }
        body.bk-page #confirmTourModal .ct-svc-table.ct-svc-v2 {
            overflow-x: hidden !important;
            overflow-y: visible;
            max-width: 100%;
        }
        body.bk-page #confirmTourModal .ct-svc-v2 .ct-detail-head,
        body.bk-page #confirmTourModal .ct-svc-v2 .ct-detail-row {
            width: 100%;
            max-width: 100%;
            min-width: 0 !important;
            box-sizing: border-box;
            grid-template-columns: minmax(0, 1.3fr) 92px minmax(0, 1.05fr) 84px 86px 78px 122px 108px !important;
            column-gap: 0.38rem !important;
            align-items: center !important;
            padding-left: 0.65rem !important;
            padding-right: 0.65rem !important;
        }
        body.bk-page #confirmTourModal .ct-svc-v2 .ct-detail-head > *,
        body.bk-page #confirmTourModal .ct-svc-v2 .ct-detail-row > * {
            min-width: 0;
        }
        body.bk-page #confirmTourModal .ct-svc-v2 .ct-detail-field .form-control {
            width: 100%;
            min-width: 0;
        }
        body.bk-page #confirmTourModal .ct-svc-v2 .ct-status-wrap,
        body.bk-page #confirmTourModal .ct-svc-v2 .ct-detail-actions,
        body.bk-page #confirmTourModal .ct-svc-v2 .ct-paid-show {
            white-space: nowrap;
        }
        body.bk-page #confirmTourModal .ct-detail-row.ct-row-highlight {
            animation: none !important;
            transform: none !important;
        }
        body.bk-page #confirmTourModal .ct-svc-v2 .ct-detail-head > div:first-child {
            text-align: left;
        }
        body.bk-page #confirmTourModal .ct-svc-v2 .ct-detail-label {
            min-width: 0;
            align-items: center;
        }
        body.bk-page #confirmTourModal .ct-svc-v2 .ct-detail-label > span:last-child {
            min-width: 0;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        body.bk-page #confirmTourModal .bk-svc-date-head,
        body.bk-page #confirmTourModal .bk-svc-date {
            min-width: 0;
            white-space: nowrap;
        }
        body.bk-page #confirmTourModal .bk-svc-date {
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: flex-start;
            line-height: 1.15;
        }
        body.bk-page #confirmTourModal .bk-svc-date-day {
            font-size: 0.78rem;
            font-weight: 600;
            color: #334155;
        }
        body.bk-page #confirmTourModal .bk-svc-date-time {
            margin-top: 1px;
            font-size: 0.66rem;
            font-weight: 500;
            color: #94a3b8;
        }
        body.bk-page #confirmTourModal .bk-svc-date.is-empty .bk-svc-date-day {
            color: #94a3b8;
            font-weight: 600;
        }
        body.bk-page button:focus:not(:focus-visible),
        body.bk-page .btn:focus:not(:focus-visible),
        body.bk-page a.bk-btn:focus:not(:focus-visible),
        body.bk-page button:active,
        body.bk-page .btn:active,
        body.bk-page a.bk-btn:active {
            outline: none !important;
            box-shadow: none !important;
        }
        body.bk-page .bk-tabs button.is-on:focus:not(:focus-visible),
        body.bk-page .bk-tabs button.is-on:active {
            box-shadow: 0 4px 10px rgba(225, 29, 72, 0.18) !important;
        }
        body.bk-page button:focus-visible,
        body.bk-page .btn:focus-visible,
        body.bk-page a.bk-btn:focus-visible {
            outline: 2px solid #e11d48;
            outline-offset: 2px;
        }
    </style>
</head>
<body class="hold-transition sidebar-mini layout-fixed bk-page">
<div class="wrapper">
    <?php include __DIR__ . '/../includes/top-header.php'; ?>
    <?php include __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="content-wrapper">
        <section class="content">
            <div class="bk-head">
                <div>
                    <h1 class="bk-title">Confirmed Bookings Management</h1>
                </div>
                <div class="bk-actions">
                    <label class="bk-search"><i class="fas fa-search"></i><input type="search" id="bkSearch" placeholder="Search booking ID, customer, destination"></label>
                    <select id="bkPay" class="bk-select" aria-label="Payment status">
                        <option value="">Payment Status</option>
                        <option value="paid">Paid</option>
                        <option value="partial">Partial</option>
                        <option value="pending">Pending</option>
                        <option value="overdue">Overdue</option>
                    </select>
                    <select id="bkSort" class="bk-select" aria-label="Sort by">
                        <option value="nearest">Nearest Tour First</option>
                        <option value="farthest">Farthest Tour First</option>
                        <option value="travel_asc">Travel Date – Oldest First</option>
                        <option value="travel_desc">Travel Date – Newest First</option>
                        <option value="booked_desc">Booking Date – Newest First</option>
                        <option value="booked_asc">Booking Date – Oldest First</option>
                        <option value="guest_asc">Guest Name – A to Z</option>
                        <option value="guest_desc">Guest Name – Z to A</option>
                        <option value="dest_asc">Destination – A to Z</option>
                        <option value="dest_desc">Destination – Z to A</option>
                    </select>
                    <button type="button" class="bk-btn bk-summary-toggle" id="bkSummaryToggle" aria-controls="bkSummary" aria-expanded="true" title="Hide summary">
                        <i class="fas fa-chevron-up" aria-hidden="true"></i>
                    </button>
                    <select id="bkDest" class="bk-select" aria-label="Destination">
                        <option value="">All Tours</option>
                        <?php foreach ($destinations as $name) { ?>
                            <option value="<?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?></option>
                        <?php } ?>
                    </select>
                    <label class="bk-dates"><input type="date" id="bkFrom" aria-label="Travel from"><span>–</span><input type="date" id="bkTo" aria-label="Travel to"></label>
                    <button type="button" class="bk-btn" id="bkExport"><i class="fas fa-download"></i> Export</button>
                    <a class="bk-btn" href="crm/hotel_bookings.php"><i class="fas fa-hotel"></i> Hotels</a>
                </div>
            </div>

            <div class="bk-summary" id="bkSummary">
                <div class="bk-summary-inner">
                    <div class="bk-stats" id="bkStats"></div>
                </div>
            </div>

            <div class="bk-layout">
                <div class="bk-card">
                    <div class="bk-tabs-row">
                    <div class="bk-tabs" id="bkTabs">
                        <button type="button" data-tab="all" class="is-on"><i class="fas fa-clipboard-list" aria-hidden="true"></i><span class="bk-tab-label">All Bookings</span><span class="bk-tab-count">0</span></button>
                        <button type="button" data-tab="upcoming"><i class="fas fa-calendar-alt" aria-hidden="true"></i><span class="bk-tab-label">Upcoming</span><span class="bk-tab-count">0</span></button>
                        <button type="button" data-tab="ongoing"><i class="fas fa-route" aria-hidden="true"></i><span class="bk-tab-label">Ongoing</span><span class="bk-tab-count">0</span></button>
                        <button type="button" data-tab="completed"><i class="fas fa-check-circle" aria-hidden="true"></i><span class="bk-tab-label">Completed</span><span class="bk-tab-count">0</span></button>
                        <button type="button" data-tab="customer"><i class="fas fa-wallet" aria-hidden="true"></i><span class="bk-tab-label">Customer Payments</span><span class="bk-tab-count">0</span></button>
                        <button type="button" data-tab="supplier"><i class="fas fa-hand-holding-usd" aria-hidden="true"></i><span class="bk-tab-label">Supplier Payments</span><span class="bk-tab-count">0</span></button>
                    </div>
                    <a class="bk-btn bk-btn-red bk-add-booking" href="crm/leads.php"><i class="fas fa-plus"></i> Add Booking</a>
                    </div>
                    <div id="bkBody"></div>
                    <div class="bk-foot">
                        <span id="bkCount"></span>
                        <span>
                            <span class="bk-pages" id="bkPages"></span>
                            <select id="bkSize" class="bk-select" aria-label="Rows per page">
                                <option value="10">10 / page</option>
                                <option value="25">25 / page</option>
                                <option value="50">50 / page</option>
                            </select>
                        </span>
                    </div>
                </div>
            </div>
        </section>
    </div>
</div>

<div class="modal fade" id="bkView" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title">Booking</h5><button type="button" class="close" data-dismiss="modal"><span>&times;</span></button></div>
            <div class="modal-body" id="bkViewBody"></div>
        </div>
    </div>
</div>
<div class="modal fade" id="bkChart" tabindex="-1" role="dialog" aria-labelledby="bkChartTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <div class="bk-chart-brand">
                    <span class="bk-chart-logo" aria-hidden="true"><i class="fas fa-coins"></i></span>
                    <div class="bk-chart-brand-copy">
                        <h5 class="modal-title" id="bkChartTitle">Payment Chart</h5>
                        <span class="bk-chart-sub" id="bkChartSub"></span>
                    </div>
                </div>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body" id="bkChartBody"></div>
        </div>
    </div>
</div>
<div class="modal fade" id="bkPay" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title">Record payment</h5><button type="button" class="close" data-dismiss="modal"><span>&times;</span></button></div>
            <form id="bkPayForm" class="modal-body">
                <input type="hidden" id="bkPayId">
                <div class="form-group">
                    <label>Apply to</label>
                    <select class="form-control" id="bkPayTarget"></select>
                </div>
                <div class="form-group"><label>Amount (₹)</label><input class="form-control" id="bkPayAmount" inputmode="decimal" required></div>
                <div class="form-group"><label>Date</label><input type="date" class="form-control" id="bkPayDate" required></div>
                <div class="form-group"><label>Method</label><select class="form-control" id="bkPayMethod"></select></div>
                <div class="form-group"><label>Reference</label><input class="form-control" id="bkPayRef" maxlength="120"></div>
                <button type="submit" class="btn btn-danger">Save payment</button>
            </form>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/confirm_tour_modals.php'; ?>
<?php include __DIR__ . '/includes/quotation_preview_modal.php'; ?>

<?php include __DIR__ . '/../includes/footer-links.php'; ?>
<script>
(function ($) {
    var boot = <?= $boot ?: '{}' ?>;
    var rows = boot.bookings || [];
    var highlightId = 0;
    try {
        highlightId = parseInt(new URLSearchParams(window.location.search).get('highlight') || '0', 10) || 0;
    } catch (err) {
        highlightId = 0;
    }
    var highlightScrolled = false;
    var sortStorageKey = 'mzBookingsSort';
    var sortModes = {
        nearest: 1, farthest: 1, travel_asc: 1, travel_desc: 1, booked_desc: 1, booked_asc: 1,
        guest_asc: 1, guest_desc: 1, dest_asc: 1, dest_desc: 1
    };
    function storedSortMode() {
        var saved = '';
        try { saved = String(localStorage.getItem(sortStorageKey) || ''); } catch (e) { saved = ''; }
        return sortModes[saved] ? saved : 'nearest';
    }
    var state = { page: 1, size: 10, tab: 'all', sort: storedSortMode() };
    var months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];

    function esc(s) { return $('<div>').text(s == null ? '' : String(s)).html(); }
    function money(n) {
        n = Math.round((parseFloat(n) || 0) * 100) / 100;
        return '₹' + n.toLocaleString('en-IN', { maximumFractionDigits: n % 1 ? 2 : 0 });
    }
    function fmt(iso) {
        if (!iso) return '—';
        var d = new Date(iso + (String(iso).length === 10 ? 'T00:00:00' : ''));
        if (isNaN(d.getTime())) return iso;
        return d.getDate() + ' ' + months[d.getMonth()] + ' ' + d.getFullYear();
    }
    function fmtTravelShort(iso) {
        if (!iso) return '';
        var d = new Date(String(iso).slice(0, 10) + 'T00:00:00');
        if (isNaN(d.getTime())) return '';
        var yy = String(d.getFullYear()).slice(-2);
        return pad(d.getDate()) + '-' + months[d.getMonth()] + '-' + yy;
    }
    function fmtCreatedMeta(raw) {
        if (!raw) return '';
        var d = new Date(raw);
        if (isNaN(d.getTime())) return '';
        var h = d.getHours();
        var ampm = h >= 12 ? 'PM' : 'AM';
        h = h % 12;
        if (!h) h = 12;
        return pad(d.getDate()) + ' ' + months[d.getMonth()].toUpperCase() + ', ' +
            pad(h) + ':' + pad(d.getMinutes()) + ' ' + ampm;
    }
    function guestInitials(name) {
        name = String(name || '').replace(/^(Mr|Mrs|Ms|Master|Miss|Mstr)\.?\s+/i, '').trim();
        if (!name) return '';
        var parts = name.split(/\s+/).filter(Boolean);
        if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
        return (parts[0].charAt(0) + parts[parts.length - 1].charAt(0)).toUpperCase();
    }
    function paxBadge(b) {
        var parts = [];
        if (b.adults > 0) parts.push(b.adults + 'A');
        if (b.children > 0) parts.push(b.children + 'C');
        if (b.infants > 0) parts.push(b.infants + 'I');
        if (!parts.length && b.pax > 0) parts.push(b.pax + 'P');
        return parts.join(' + ');
    }
    var bkServiceMap = {
        visa: { cls: 'is-visa', icon: 'fas fa-stamp', label: 'Visa' },
        hotels: { cls: 'is-hotel', icon: 'fas fa-hotel', label: 'Hotel' },
        land_package: { cls: 'is-tour', icon: 'fas fa-suitcase-rolling', label: 'Tour' },
        forex: { cls: 'is-forex', icon: 'fas fa-exchange-alt', label: 'Forex' },
        train: { cls: 'is-train', icon: 'fas fa-train', label: 'Train' },
        flight: { cls: 'is-flight', icon: 'fas fa-plane', label: 'Flight' },
        travel_insurance: { cls: 'is-insure', icon: 'fas fa-shield-alt', label: 'Insurance' },
        transfers: { cls: 'is-vehicle', icon: 'fas fa-car', label: 'Vehicle' },
        tours: { cls: 'is-sight', icon: 'fas fa-binoculars', label: 'Sightseeing' },
        cruise: { cls: 'is-cruise', icon: 'fas fa-ship', label: 'Cruise' }
    };
    function bookingServiceMeta(b) {
        var seen = {};
        var list = [];
        (b.services || []).forEach(function (svc) {
            var key = String((svc && svc.key) || '');
            var meta = bkServiceMap[key];
            if (!meta || seen[key]) return;
            seen[key] = true;
            list.push(meta);
        });
        if (!list.length) {
            if ((b.flight_count || 0) > 0) list.push(bkServiceMap.flight);
            if ((b.hotel_count || 0) > 0) list.push(bkServiceMap.hotels);
        }
        if (!list.length) list.push(bkServiceMap.land_package);
        var order = ['land_package', 'cruise', 'flight', 'hotels', 'transfers', 'tours', 'visa', 'forex', 'train', 'travel_insurance'];
        list.sort(function (a, bMeta) {
            var aKey = '';
            var bKey = '';
            Object.keys(bkServiceMap).forEach(function (key) {
                if (bkServiceMap[key] === a) aKey = key;
                if (bkServiceMap[key] === bMeta) bKey = key;
            });
            return order.indexOf(aKey) - order.indexOf(bKey);
        });
        return list;
    }
    function servicePillHtml(meta) {
        return '<span class="bk-svc-pill svc-pill ' + meta.cls + '"><i class="' + meta.icon + '"></i> ' + esc(meta.label) + '</span>';
    }
    function servicesHtml(b) {
        var list = bookingServiceMeta(b);
        if (!list.length) return '<span class="text-muted">—</span>';
        var extras = list.slice(1);
        var html = '<div class="bk-svc-pills svc-pills' + (extras.length ? ' svc-pills-collapsible' : '') + '"' +
            (extras.length ? ' title="' + extras.length + ' more service' + (extras.length === 1 ? '' : 's') + '"' : '') + '>' +
            servicePillHtml(list[0]);
        if (extras.length) {
            html += '<div class="svc-pills-popup">' + extras.map(servicePillHtml).join('') + '</div>';
        }
        return html + '</div>';
    }
    function destRouteHtml(b) {
        var dest = String(b.destination || '').trim();
        var nights = parseInt(b.nights, 10) || 0;
        var extra = String(b.tour_type || '').trim();
        if (!dest && nights <= 0 && !extra) {
            return '<span class="text-muted">—</span>';
        }
        var titleParts = [];
        var html = '<span class="bk-route">';
        if (dest) {
            html += '<span class="bk-route-name">' + esc(dest.toUpperCase()) + '</span>';
            titleParts.push(dest.toUpperCase());
        }
        if (nights > 0) {
            var nightText = (nights < 10 ? '0' : '') + nights + ' N';
            html += (dest ? '-' : '') + '<span class="bk-route-nights">' + esc(nightText) + '</span>';
            titleParts.push(nightText);
        }
        if (extra) {
            html += ((dest || nights > 0) ? '<span class="bk-route-sep"> | </span>' : '') +
                '<span class="bk-route-extra">' + esc(extra) + '</span>';
            titleParts.push(extra);
        }
        html += '</span>';
        return '<span title="' + esc(titleParts.join(' | ')) + '">' + html + '</span>';
    }
    function payStatusPill(status) {
        status = String(status || 'pending');
        var label = status.charAt(0).toUpperCase() + status.slice(1);
        return '<span class="bk-pill is-' + esc(status) + '">' + esc(label) + '</span>';
    }
    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function monthKey(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1); }
    function addDays(iso, days) {
        var d = new Date(iso + 'T00:00:00');
        d.setDate(d.getDate() + days);
        return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate());
    }
    function byId(id) {
        for (var i = 0; i < rows.length; i++) if (rows[i].id === id) return rows[i];
        return null;
    }
    function inDates(b) {
        var from = $('#bkFrom').val();
        var to = $('#bkTo').val();
        if (!from && !to) return true;
        if (!b.start) return false;
        if (from && b.start < from) return false;
        if (to && b.start > to) return false;
        return true;
    }
    function filtered() {
        var q = $.trim($('#bkSearch').val() || '').toLowerCase();
        var dest = $('#bkDest').val();
        var customer = $('#bkCustomer').val();
        var supplier = $('#bkSupplier').val();
        var pay = $('#bkPay').val();
        var type = $('#bkType').val();
        return rows.filter(function (b) {
            if (!inDates(b)) return false;
            if (dest && b.destination !== dest) return false;
            if (customer && b.guest !== customer) return false;
            if (supplier && (b.suppliers || []).indexOf(supplier) === -1) return false;
            if (pay && b.customer_pay !== pay) return false;
            if (type && b.tour_type !== type) return false;
            if (!q) return true;
            var hay = [b.code, b.guest, b.destination, b.lead_uid, b.phone].join(' ').toLowerCase();
            return hay.indexOf(q) !== -1;
        });
    }
    function tabbed(list) {
        if (state.tab === 'upcoming') {
            return list.filter(function (b) { return b.phase === 'upcoming' || b.phase === 'confirmed'; });
        }
        if (state.tab === 'ongoing') {
            return list.filter(function (b) { return b.phase === 'ongoing'; });
        }
        if (state.tab === 'completed') {
            return list.filter(function (b) { return b.phase === 'completed'; });
        }
        return list;
    }
    function isoDay(value) {
        var day = String(value || '').slice(0, 10);
        return /^\d{4}-\d{2}-\d{2}$/.test(day) ? day : '';
    }
    function bookingStamp(b) {
        return String((b && (b.confirmed_at || b.created_at)) || '');
    }
    function tourSortDay(b, tab) {
        if (tab === 'ongoing' || (tab === 'all' && b.phase === 'ongoing')) {
            return isoDay(b.end) || isoDay(b.start);
        }
        if (tab === 'completed' || (tab === 'all' && b.phase === 'completed')) {
            return isoDay(b.end) || isoDay(b.start);
        }
        return isoDay(b.start);
    }
    function phaseSortRank(b) {
        if (b.phase === 'ongoing') return 1;
        if (b.phase === 'upcoming' || b.phase === 'confirmed') return 2;
        if (b.phase === 'completed') return 3;
        if (b.phase === 'cancelled') return 4;
        return 5;
    }
    function compareText(a, b, dir) {
        var left = String(a || '').trim().toLowerCase();
        var right = String(b || '').trim().toLowerCase();
        if (!left && !right) return 0;
        if (!left) return 1;
        if (!right) return -1;
        if (left < right) return -dir;
        if (left > right) return dir;
        return 0;
    }
    function compareDay(a, b, dir) {
        if (!a && !b) return 0;
        if (!a) return 1;
        if (!b) return -1;
        if (a < b) return -dir;
        if (a > b) return dir;
        return 0;
    }
    function sortBookings(list) {
        var mode = sortModes[state.sort] ? state.sort : 'nearest';
        var tab = state.tab;
        return list.slice().sort(function (a, b) {
            var cmp = 0;
            if (mode === 'nearest' || mode === 'farthest') {
                var farthest = mode === 'farthest';
                var startA = isoDay(a.start);
                var startB = isoDay(b.start);
                if (!startA || !startB) {
                    cmp = compareDay(startA, startB, 1);
                } else if (tab === 'all') {
                    var rankA = phaseSortRank(a);
                    var rankB = phaseSortRank(b);
                    if (rankA !== rankB) {
                        cmp = rankA - rankB;
                    } else {
                        var dir = 1;
                        if (a.phase === 'completed') dir = farthest ? 1 : -1;
                        else dir = farthest ? -1 : 1;
                        cmp = compareDay(tourSortDay(a, 'all'), tourSortDay(b, 'all'), dir);
                    }
                } else if (tab === 'completed') {
                    cmp = compareDay(tourSortDay(a, 'completed'), tourSortDay(b, 'completed'), farthest ? 1 : -1);
                } else if (tab === 'ongoing') {
                    cmp = compareDay(tourSortDay(a, 'ongoing'), tourSortDay(b, 'ongoing'), farthest ? -1 : 1);
                } else {
                    cmp = compareDay(startA, startB, farthest ? -1 : 1);
                }
            } else if (mode === 'travel_asc' || mode === 'travel_desc') {
                cmp = compareDay(isoDay(a.start), isoDay(b.start), mode === 'travel_asc' ? 1 : -1);
            } else if (mode === 'booked_asc' || mode === 'booked_desc') {
                cmp = compareText(bookingStamp(a), bookingStamp(b), mode === 'booked_asc' ? 1 : -1);
            } else if (mode === 'guest_asc' || mode === 'guest_desc') {
                cmp = compareText(a.guest, b.guest, mode === 'guest_asc' ? 1 : -1);
            } else if (mode === 'dest_asc' || mode === 'dest_desc') {
                cmp = compareText(a.destination, b.destination, mode === 'dest_asc' ? 1 : -1);
            }
            if (cmp) return cmp;
            return (parseInt(b.id, 10) || 0) - (parseInt(a.id, 10) || 0);
        });
    }
    function delta(list) {
        var now = new Date();
        var thisKey = monthKey(now);
        var prev = new Date(now.getFullYear(), now.getMonth() - 1, 1);
        var prevKey = monthKey(prev);
        var a = 0, b = 0;
        list.forEach(function (row) {
            var key = String(row.confirmed_at || row.created_at || '').slice(0, 7);
            if (key === thisKey) a++;
            if (key === prevKey) b++;
        });
        if (!b) return '';
        var pct = Math.round(((a - b) / b) * 100);
        return '<small class="' + (pct < 0 ? 'is-down' : '') + '">' + (pct > 0 ? '↑ ' : pct < 0 ? '↓ ' : '') + Math.abs(pct) + '% vs last month</small>';
    }
    function renderStats() {
        var list = filtered().filter(function (b) { return b.phase !== 'cancelled'; });
        var customers = {}, suppliers = {}, upcoming = 0, recv = 0, recvN = 0, pay = 0, payN = 0;
        var today = boot.today;
        var until = addDays(today, 30);
        list.forEach(function (b) {
            if (b.guest) customers[b.guest] = 1;
            (b.suppliers || []).forEach(function (s) { if (s) suppliers[s] = 1; });
            if (b.phase === 'upcoming' && b.start && b.start <= until) upcoming++;
            if (b.customer_balance > 0) { recv += b.customer_balance; recvN++; }
            if (b.supplier_balance > 0) { pay += b.supplier_balance; payN++; }
        });
        var cards = [
            ['#e11d48', 'fa-clipboard-list', list.length, 'Total Confirmed Bookings', delta(list)],
            ['#16a34a', 'fa-user', Object.keys(customers).length, 'Total Customers', ''],
            ['#7c3aed', 'fa-truck', Object.keys(suppliers).length, 'Total Suppliers', ''],
            ['#f59e0b', 'fa-calendar-alt', upcoming, 'Upcoming Tours (Next 30 Days)', ''],
            ['#0ea5e9', 'fa-wallet', money(recv), 'Customer Receivable', recvN + ' pending'],
            ['#e11d48', 'fa-hand-holding-usd', money(pay), 'Supplier Payable', payN + ' pending']
        ];
        $('#bkStats').html(cards.map(function (c) {
            return '<div class="bk-stat"><span class="bk-ico" style="background:' + c[0] + '"><i class="fas ' + c[1] + '"></i></span><b>' + esc(c[2]) + '</b><span>' + esc(c[3]) + '</span>' + (c[4] && c[4].indexOf('<small') === 0 ? c[4] : (c[4] ? '<small>' + esc(c[4]) + '</small>' : '')) + '</div>';
        }).join(''));
    }
    function payCell(paid, balance) {
        if (balance > 0.009) return esc(money(paid)) + '<div class="bk-due">' + esc(money(balance)) + ' due</div>';
        return '<span class="bk-ok">Paid</span><div class="bk-muted">' + esc(money(paid)) + '</div>';
    }
    function statusClass(b) {
        if (b.phase === 'ongoing') return 'is-progress';
        if (b.phase === 'completed') return 'is-completed';
        if (b.phase === 'cancelled') return 'is-cancelled';
        return 'is-confirmed';
    }
    function stageSelectHtml(b) {
        var stage = String(b.stage || 'confirmed');
        if (stage !== 'lost') stage = 'confirmed';
        var stages = boot.stages || {
            new_lead: 'New Lead',
            quoted: 'Quoted',
            confirmed: 'Confirmed',
            lost: 'Lost'
        };
        var opts = Object.keys(stages).map(function (key) {
            var disabled = (stage !== 'lost' && key !== 'lost') ? ' disabled' : '';
            var selected = key === stage ? ' selected' : '';
            return '<option value="' + esc(key) + '"' + selected + disabled + '>' + esc(stages[key]) + '</option>';
        }).join('');
        return '<select class="lead-stage-select js-lead-stage-select stage-' + esc(stage) + '"' +
            ' data-lead-id="' + (b.lead_id || 0) + '"' +
            ' data-booking-id="' + b.id + '"' +
            ' data-stage="' + esc(stage) + '"' +
            ' data-stage-auto="1"' +
            ' title="Stage updates automatically from quotation activity. You can mark as Lost."' +
            ' aria-label="Lead stage">' + opts + '</select>';
    }
    function rowActions(b) {
        // Same as leads.php quoted row: eye (quotation preview) + Book + more
        var editHref = 'crm/quotation_generator.php?id=' + b.id;
        return '' +
            '<div class="bk-action-btns">' +
            '<button type="button" class="btn-icon btn-view js-lead-q-preview" data-quotation-id="' + b.id + '" data-edit-href="' + esc(editHref) + '" title="Preview Quotation" aria-label="Preview Quotation"><i class="far fa-eye"></i></button>' +
            '<button type="button" class="btn-icon js-q-book btn-book btn-confirmed" data-id="' + b.id + '" data-open-confirm="1" title="Confirm Tour" aria-label="Confirm Tour">' +
            '<img src="img/booking.png?v=2" alt="" class="btn-book-img" width="16" height="16">' +
            '</button>' +
            '<div class="bk-actions-more">' +
            '<button type="button" class="btn-icon btn-more bk-more" aria-haspopup="true" aria-expanded="false" title="More actions" aria-label="More actions"><i class="fas fa-ellipsis-v"></i></button>' +
            '<div class="bk-actions-menu" role="menu">' +
            '<button type="button" class="dropdown-item" data-act="chart" data-id="' + b.id + '"><i class="fas fa-chart-pie text-muted"></i> View Chart</button>' +
            '<div class="dropdown-divider"></div>' +
            (b.phase === 'cancelled'
                ? '<button type="button" class="dropdown-item" data-act="restore" data-id="' + b.id + '"><i class="fas fa-undo text-muted"></i> Restore Booking</button>'
                : '<button type="button" class="dropdown-item text-danger" data-act="cancel" data-id="' + b.id + '"><i class="fas fa-trash-alt"></i> Cancel Booking</button>') +
            '</div></div></div>';
    }
    function renderTable() {
        var list = filtered();
        var counts = {
            all: list.length,
            upcoming: list.filter(function (b) { return b.phase === 'upcoming' || b.phase === 'confirmed'; }).length,
            ongoing: list.filter(function (b) { return b.phase === 'ongoing'; }).length,
            completed: list.filter(function (b) { return b.phase === 'completed'; }).length,
            customer: (boot.customer_payments || []).filter(function (p) { return !!byId(p.quotation_id) && inSet(list, p.quotation_id); }).length,
            supplier: (boot.supplier_payments || []).filter(function (p) { return inSet(list, p.quotation_id); }).length
        };
        $('#bkTabs button').each(function () {
            var tab = $(this).data('tab');
            $(this).find('.bk-tab-count').text(counts[tab] || 0);
        });
        var ids = {};
        list.forEach(function (b) { ids[b.id] = true; });
        if (state.tab === 'customer' || state.tab === 'supplier') {
            renderLedger(state.tab, ids);
            return;
        }
        closeBkSvcPopup();
        var view = sortBookings(tabbed(list));
        var pages = Math.max(1, Math.ceil(view.length / state.size));
        if (state.page > pages) state.page = pages;
        var start = (state.page - 1) * state.size;
        var slice = view.slice(start, start + state.size);
        var html = '<div class="bk-table-wrap"><table class="bk-table"><thead><tr>' +
            '<th class="col-bk-id">Booking ID</th>' +
            '<th class="col-bk-guest">Guest</th>' +
            '<th class="col-bk-dest">Destination</th>' +
            '<th class="col-bk-date">Travel Date</th>' +
            '<th class="col-bk-svc">Services</th>' +
            '<th class="col-bk-stage">Stage</th>' +
            '<th class="col-bk-status">Status</th>' +
            '<th class="col-bk-sup-pay">Supplier Payment Status</th>' +
            '<th class="col-bk-actions">Actions</th>' +
            '</tr></thead><tbody>';
        if (!slice.length) {
            html += '<tr><td colspan="9" class="bk-empty">No confirmed tours match these filters. Tours appear here after Confirm Tour.</td></tr>';
        }
        slice.forEach(function (b) {
            var createdMeta = fmtCreatedMeta(b.confirmed_at || b.created_at);
            var travel = fmtTravelShort(b.start);
            var initials = guestInitials(b.guest);
            var pax = paxBadge(b);
            var guestTitle = [b.phone ? ('Phone: ' + b.phone) : '', b.email ? ('Email: ' + b.email) : ''].filter(Boolean).join('\n') || (b.guest || '');
            var supPayHtml = b.booking_status_html || '<span class="ld-book-status-empty">—</span>';
            html += '<tr class="' + (highlightId && b.id === highlightId ? 'is-highlight' : '') + '" data-booking="' + b.id + '">' +
                '<td class="col-bk-id">' +
                '<button type="button" class="bk-id-cell" data-act="view" data-id="' + b.id + '" title="Preview booking">' +
                '<span class="bk-id-uid">' + esc(b.code) + '</span>' +
                (createdMeta ? '<span class="bk-id-meta"> | ' + esc(createdMeta) + '</span>' : '') +
                '</button></td>' +
                '<td class="col-bk-guest"><div class="bk-guest-wrap">' +
                (initials ? '<span class="bk-guest-initials" aria-hidden="true">' + esc(initials) + '</span>' : '') +
                '<span class="bk-guest-name" title="' + esc(guestTitle) + '">' + esc(b.guest || '—') + '</span>' +
                (pax ? '<span class="bk-pax-badge">' + esc(pax) + '</span>' : '') +
                '</div></td>' +
                '<td class="col-bk-dest">' + destRouteHtml(b) + '</td>' +
                '<td class="col-bk-date">' +
                (travel
                    ? '<span class="bk-date-badge"><i class="far fa-calendar"></i> ' + esc(travel) + '</span>'
                    : '<span class="text-muted">—</span>') +
                '</td>' +
                '<td class="col-bk-svc">' + servicesHtml(b) + '</td>' +
                '<td class="col-bk-stage">' + stageSelectHtml(b) + '</td>' +
                '<td class="col-bk-status">' + payStatusPill(b.customer_pay) + '</td>' +
                '<td class="col-bk-sup-pay js-booking-status" data-id="' + b.id + '">' + supPayHtml + '</td>' +
                '<td class="col-bk-actions">' + rowActions(b) + '</td></tr>';
        });
        html += '</tbody></table></div>';
        $('#bkBody').html(html);
        decorateSupplierStatusIcons();
        renderPager(view.length, start, slice.length);
    }
    function inSet(list, id) {
        for (var i = 0; i < list.length; i++) if (list[i].id === id) return true;
        return false;
    }
    function renderLedger(kind, ids) {
        closeBkSvcPopup();
        var source = kind === 'supplier' ? (boot.supplier_payments || []) : (boot.customer_payments || []);
        var view = source.filter(function (p) { return ids[p.quotation_id]; });
        var pages = Math.max(1, Math.ceil(view.length / state.size));
        if (state.page > pages) state.page = pages;
        var start = (state.page - 1) * state.size;
        var slice = view.slice(start, start + state.size);
        var head = kind === 'supplier'
            ? '<th>Date</th><th>Supplier</th><th>Service</th><th>Booking</th><th>Customer</th><th>Amount</th><th>Method</th><th>Reference</th>'
            : '<th>Date</th><th>Customer</th><th>Booking</th><th>Amount</th><th>Method</th><th>Reference</th>';
        var html = '<div class="bk-table-wrap"><table class="bk-table"><thead><tr>' + head + '</tr></thead><tbody>';
        if (!slice.length) html += '<tr><td colspan="8" class="bk-empty">No payments recorded for these bookings.</td></tr>';
        slice.forEach(function (p) {
            if (kind === 'supplier') {
                html += '<tr><td>' + esc(fmt(p.date)) + '</td><td>' + esc(p.supplier || '—') + '</td><td>' + esc(p.label || '') + '</td><td>' + esc(p.code) + '</td><td>' + esc(p.guest) + '</td><td>' + esc(money(p.amount)) + '</td><td>' + esc(p.method) + '</td><td>' + esc(p.reference || '—') + '</td></tr>';
            } else {
                html += '<tr><td>' + esc(fmt(p.date)) + '</td><td>' + esc(p.guest) + '</td><td>' + esc(p.code) + '</td><td>' + esc(money(p.amount)) + '</td><td>' + esc(p.method) + '</td><td>' + esc(p.reference || '—') + '</td></tr>';
            }
        });
        html += '</tbody></table></div>';
        $('#bkBody').html(html);
        renderPager(view.length, start, slice.length);
    }
    function renderPager(total, start, shown) {
        var pages = Math.max(1, Math.ceil(total / state.size));
        var buttons = '';
        for (var p = 1; p <= pages && p <= 8; p++) {
            buttons += '<button type="button" data-page="' + p + '"' + (p === state.page ? ' class="is-on"' : '') + '>' + p + '</button> ';
        }
        $('#bkPages').html(buttons);
        $('#bkCount').text(total ? ('Showing ' + (start + 1) + ' to ' + (start + shown) + ' of ' + total) : 'Showing 0');
    }
    function placeHighlight() {
        if (!highlightId || !byId(highlightId)) return;
        state.tab = 'all';
        $('#bkTabs button').removeClass('is-on');
        $('#bkTabs button[data-tab="all"]').addClass('is-on');
        // Prefer All Bookings with no restrictive filters so the new row is visible
        var idx = 0;
        var list = sortBookings(filtered());
        for (var i = 0; i < list.length; i++) {
            if (list[i].id === highlightId) { idx = i; break; }
        }
        // If filters hide the new booking, clear them once so it can surface
        if (!byId(highlightId)) return;
        if (!list.some(function (b) { return b.id === highlightId; })) {
            $('#bkSearch, #bkFrom, #bkTo').val('');
            $('#bkDest, #bkCustomer, #bkSupplier, #bkPay, #bkType').val('');
            list = sortBookings(filtered());
            for (i = 0; i < list.length; i++) {
                if (list[i].id === highlightId) { idx = i; break; }
            }
        }
        state.page = Math.floor(idx / state.size) + 1;
    }
    function scrollHighlight() {
        if (!highlightId || highlightScrolled) return;
        var el = document.querySelector('#bkBody tr[data-booking="' + highlightId + '"]');
        if (!el) return;
        highlightScrolled = true;
        window.setTimeout(function () {
            try { el.scrollIntoView({ block: 'center' }); } catch (err) { el.scrollIntoView(); }
        }, 60);
    }
    function syncFilterOptions() {
        function fill(sel, values, placeholder) {
            var $sel = $(sel);
            var current = $sel.val() || '';
            var opts = '<option value="">' + placeholder + '</option>';
            values.forEach(function (v) {
                opts += '<option value="' + esc(v) + '"' + (v === current ? ' selected' : '') + '>' + esc(v) + '</option>';
            });
            $sel.html(opts);
            if (current && values.indexOf(current) !== -1) $sel.val(current);
        }
        var dests = [], customers = [], suppliers = [], types = [];
        rows.forEach(function (b) {
            if (b.destination && dests.indexOf(b.destination) === -1) dests.push(b.destination);
            if (b.guest && customers.indexOf(b.guest) === -1) customers.push(b.guest);
            (b.suppliers || []).forEach(function (s) {
                if (s && suppliers.indexOf(s) === -1) suppliers.push(s);
            });
            if (b.tour_type && types.indexOf(b.tour_type) === -1) types.push(b.tour_type);
        });
        dests.sort(); customers.sort(); suppliers.sort(); types.sort();
        fill('#bkDest', dests, 'All Tours');
        fill('#bkCustomer', customers, 'Customer');
        fill('#bkSupplier', suppliers, 'Supplier');
        fill('#bkType', types, 'Tour Type');
    }
    function applyBoot(payload, opts) {
        opts = opts || {};
        if (!payload || typeof payload !== 'object') return;
        boot = payload;
        rows = Array.isArray(payload.bookings) ? payload.bookings : [];
        if (opts.highlightId) {
            highlightId = parseInt(opts.highlightId, 10) || 0;
            highlightScrolled = false;
        }
        syncFilterOptions();
        placeHighlight();
        render();
    }
    var refreshInFlight = null;
    function refreshBookingsData(opts) {
        opts = opts || {};
        if (refreshInFlight) {
            refreshInFlight.abort && refreshInFlight.abort();
        }
        refreshInFlight = $.ajax({
            url: 'crm/ajax/confirmed_bookings.php',
            method: 'POST',
            dataType: 'json',
            data: { action: 'list' }
        }).done(function (res) {
            if (!res || !res.success) return;
            applyBoot({
                bookings: res.bookings || [],
                customer_payments: res.customer_payments || [],
                supplier_payments: res.supplier_payments || [],
                activity: res.activity || [],
                methods: res.methods || boot.methods || [],
                today: res.today || boot.today,
                stages: res.stages || boot.stages || {}
            }, opts);
        }).always(function () {
            refreshInFlight = null;
        });
        return refreshInFlight;
    }
    function render() { renderStats(); renderTable(); scrollHighlight(); }
    window.CrmBookings = {
        refresh: refreshBookingsData,
        highlight: function (id) {
            highlightId = parseInt(id, 10) || 0;
            highlightScrolled = false;
            placeHighlight();
            render();
        }
    };
    window.addEventListener('message', function (ev) {
        var data = ev.data;
        if (!data || typeof data !== 'object') return;
        if (data.type !== 'mz-data-changed') return;
        if (data.resource && data.resource !== 'bookings' && data.resource !== 'all') return;
        refreshBookingsData({ highlightId: data.quotationId || data.id || 0 });
    });
    function chartMoney(n) {
        return money(Math.round((parseFloat(n) || 0) * 100) / 100);
    }
    function chartStatus(total, paid) {
        total = Math.round((parseFloat(total) || 0) * 100) / 100;
        paid = Math.round((parseFloat(paid) || 0) * 100) / 100;
        if (total > 0.009 && paid + 0.009 >= total) return 'paid';
        if (paid > 0.009) return 'partial';
        return 'unpaid';
    }
    function chartStatusLabel(status) {
        if (status === 'paid') return 'Paid';
        if (status === 'partial') return 'Partially Paid';
        return 'Unpaid';
    }
    function chartStatusBadge(status) {
        var icon = status === 'paid' ? 'fa-check' : (status === 'partial' ? 'fa-clock' : 'fa-times');
        return '<span class="bk-pay-status is-' + status + '"><i class="fas ' + icon + '"></i>' + chartStatusLabel(status) + '</span>';
    }
    function chartServiceMeta(svc) {
        var key = String((svc && svc.key) || '');
        var map = {
            hotels: { icon: 'fas fa-crown', cls: 'is-hotel' },
            flight: { icon: 'fas fa-plane', cls: 'is-flight' },
            land_package: { icon: 'fas fa-layer-group', cls: 'is-land' },
            tours: { icon: 'fas fa-map-marker-alt', cls: 'is-sight' },
            transfers: { icon: 'fas fa-car', cls: 'is-car' },
            train: { icon: 'fas fa-train', cls: 'is-train' },
            visa: { icon: 'fas fa-stamp', cls: 'is-other' },
            cruise: { icon: 'fas fa-ship', cls: 'is-other' },
            forex: { icon: 'fas fa-exchange-alt', cls: 'is-other' },
            travel_insurance: { icon: 'fas fa-shield-alt', cls: 'is-other' }
        };
        var meta = map[key] || { icon: 'fas fa-concierge-bell', cls: 'is-other' };
        var label = String((svc && svc.label) || '').toLowerCase();
        if (label.indexOf('landmark') !== -1) return { icon: 'fas fa-map-marker-alt', cls: 'is-sight' };
        if (label.indexOf('maharaja') !== -1) return { icon: 'fas fa-crown', cls: 'is-hotel' };
        return meta;
    }
    function chartMethodMeta(method) {
        var value = String(method || '').toLowerCase();
        if (value.indexOf('upi') !== -1) return { cls: 'is-upi', mark: 'UPI' };
        if (value.indexOf('bank') !== -1) return { cls: 'is-bank', icon: 'fas fa-university' };
        if (value.indexOf('cash') !== -1) return { cls: 'is-cash', icon: 'fas fa-money-bill-wave' };
        if (value.indexOf('card') !== -1) return { cls: 'is-card', icon: 'fas fa-credit-card' };
        if (value.indexOf('cheque') !== -1 || value.indexOf('check') !== -1) return { cls: 'is-cheque', icon: 'fas fa-money-check-alt' };
        return { cls: 'is-other', icon: 'fas fa-wallet' };
    }
    function chartMethodBadge(method) {
        var meta = chartMethodMeta(method);
        var mark = meta.mark ? esc(meta.mark) : '<i class="' + meta.icon + '"></i>';
        return '<span class="bk-chart-method ' + meta.cls + '"><span class="bk-chart-method-ico">' + mark + '</span>' + esc(method || '—') + '</span>';
    }
    function chartFoot(title, labels, values) {
        return '<div class="bk-chart-foot">' +
            '<div class="bk-chart-foot-title"><i class="fas fa-coins"></i><span>' + title + '</span></div>' +
            '<div class="bk-chart-foot-metrics">' +
                '<div><span>' + labels[0] + '</span><b>' + esc(chartMoney(values[0])) + '</b></div>' +
                '<div><span>' + labels[1] + '</span><b class="is-paid">' + esc(chartMoney(values[1])) + '</b></div>' +
                '<div><span>' + labels[2] + '</span><b class="is-due">' + esc(chartMoney(values[2])) + '</b></div>' +
            '</div></div>';
    }
    function renderChart(booking, customerPayments) {
        booking = booking || {};
        var services = Array.isArray(booking.services) ? booking.services : [];
        var seen = {};
        var supplierTotal = 0;
        var supplierPaid = 0;
        var serviceRows = '';
        var serviceNo = 0;
        services.forEach(function (svc) {
            var uid = String(svc.uid || '');
            var key = uid || (String(svc.key || '') + '|' + String(svc.label || '') + '|' + String(svc.supplier || ''));
            if (seen[key]) return;
            seen[key] = true;
            var total = Math.round((parseFloat(svc.total) || 0) * 100) / 100;
            var paid = Math.round((parseFloat(svc.paid) || 0) * 100) / 100;
            var balance = Math.max(0, Math.round((total - paid) * 100) / 100);
            var status = chartStatus(total, paid);
            var meta = chartServiceMeta(svc);
            serviceNo += 1;
            supplierTotal += total;
            supplierPaid += paid;
            serviceRows += '<tr>' +
                '<td>' + serviceNo + '</td>' +
                '<td><span class="bk-chart-svc ' + meta.cls + '"><i class="' + meta.icon + '"></i>' + esc(svc.label || svc.key || 'Service') + '</span></td>' +
                '<td>' + esc(svc.supplier || '—') + '</td>' +
                '<td>' + esc(chartMoney(total)) + '</td>' +
                '<td>' + esc(chartMoney(paid)) + '</td>' +
                '<td>' + esc(chartMoney(balance)) + '</td>' +
                '<td>' + chartStatusBadge(status) + '</td>' +
                '</tr>';
        });
        supplierTotal = Math.round(supplierTotal * 100) / 100;
        supplierPaid = Math.round(supplierPaid * 100) / 100;
        var supplierBalance = Math.max(0, Math.round((supplierTotal - supplierPaid) * 100) / 100);
        var customerTotal = Math.round((parseFloat(booking.total) || 0) * 100) / 100;
        var customerPaid = Math.round((parseFloat(booking.customer_paid) || 0) * 100) / 100;
        var customerBalance = Math.max(0, Math.round((customerTotal - customerPaid) * 100) / 100);
        var history = (customerPayments || []).filter(function (p) {
            return parseInt(p.quotation_id, 10) === parseInt(booking.id, 10);
        }).slice().sort(function (a, b) {
            var dateCmp = String(b.date || '').localeCompare(String(a.date || ''));
            if (dateCmp) return dateCmp;
            return (parseInt(b.id, 10) || 0) - (parseInt(a.id, 10) || 0);
        });
        var historyRows = history.map(function (p, index) {
            return '<tr>' +
                '<td>' + (index + 1) + '</td>' +
                '<td>' + esc(p.date ? fmt(p.date) : '—') + '</td>' +
                '<td>' + chartMethodBadge(p.method) + '</td>' +
                '<td>' + esc(p.reference || '—') + '</td>' +
                '<td class="bk-chart-amt">' + esc(chartMoney(p.amount)) + '</td>' +
                '</tr>';
        }).join('');
        $('#bkChartTitle').text('Payment Chart');
        $('#bkChartSub').text('Booking ID: ' + (booking.code || 'Booking') + '  |  Customer: ' + (booking.guest || '—'));
        $('#bkChartBody').html(
            '<div class="bk-chart-grid">' +
                '<section class="bk-chart-panel">' +
                    '<div class="bk-chart-panel-head"><i class="fas fa-truck"></i> Supplier Payments</div>' +
                    '<div class="bk-chart-panel-body">' +
                        (serviceRows
                            ? '<div class="bk-chart-table-wrap"><table class="bk-chart-table bk-chart-table-supplier"><thead><tr><th>#</th><th>Service</th><th>Supplier</th><th>Total Cost</th><th>Paid</th><th>Outstanding</th><th>Status</th></tr></thead><tbody>' + serviceRows + '</tbody></table></div>'
                            : '<div class="bk-chart-empty">No supplier services on this booking. Totals are ₹0.</div>') +
                    '</div>' +
                    chartFoot('Supplier Total', ['Total Cost', 'Paid', 'Outstanding'], [supplierTotal, supplierPaid, supplierBalance]) +
                '</section>' +
                '<section class="bk-chart-panel">' +
                    '<div class="bk-chart-panel-head"><i class="fas fa-users"></i> Customer Payments</div>' +
                    '<div class="bk-chart-panel-body">' +
                        '<div class="bk-chart-history-title"><i class="fas fa-file-invoice"></i> Payment History</div>' +
                        (historyRows
                            ? '<div class="bk-chart-table-wrap"><table class="bk-chart-table bk-chart-table-history"><thead><tr><th>#</th><th>Payment Date</th><th>Payment Method</th><th>Reference ID</th><th>Amount</th></tr></thead><tbody>' + historyRows + '</tbody></table></div>'
                            : '<div class="bk-chart-empty">No customer payments recorded. Amount received is ₹0.</div>') +
                    '</div>' +
                    chartFoot('Customer Total', ['Total Amount', 'Received', 'Outstanding'], [customerTotal, customerPaid, customerBalance]) +
                '</section>' +
            '</div>'
        );
    }
    function openChart(id) {
        id = parseInt(id, 10) || 0;
        $('#bkChartTitle').text('Payment Chart');
        $('#bkChartSub').text('Loading payment details…');
        $('#bkChartBody').html('<div class="bk-chart-empty">Loading payment details…</div>');
        $('#bkChart').modal('show');
        $.post('crm/ajax/confirmed_bookings.php', { action: 'list' }, function (res) {
            if (!res || !res.success) {
                $('#bkChartBody').html('<div class="bk-chart-empty">Could not load payment details.</div>');
                return;
            }
            var booking = null;
            (res.bookings || []).forEach(function (row) {
                if (parseInt(row.id, 10) === id) booking = row;
            });
            if (!booking) {
                $('#bkChartBody').html('<div class="bk-chart-empty">This booking is no longer available.</div>');
                return;
            }
            renderChart(booking, res.customer_payments || []);
        }, 'json').fail(function () {
            $('#bkChartBody').html('<div class="bk-chart-empty">Could not load payment details.</div>');
        });
    }
    function openView(b) {
        var services = (b.services || []).map(function (s) {
            return '<div class="bk-kv"><span>' + esc(s.label) + (s.supplier ? ' · ' + esc(s.supplier) : '') + '</span><b>' + esc(money(s.paid)) + ' / ' + esc(money(s.total)) + '</b></div>';
        }).join('') || '<div class="bk-empty">No supplier services on this tour.</div>';
        $('#bkView .modal-title').text(b.code);
        $('#bkViewBody').html(
            '<div class="bk-kv"><span>Customer</span><b>' + esc(b.guest || '—') + '</b></div>' +
            '<div class="bk-kv"><span>Lead</span><b>' + esc(b.lead_uid || '—') + '</b></div>' +
            '<div class="bk-kv"><span>Phone</span><b>' + esc(b.phone || '—') + '</b></div>' +
            '<div class="bk-kv"><span>Destination</span><b>' + esc(b.destination || '—') + '</b></div>' +
            '<div class="bk-kv"><span>Travel</span><b>' + esc(b.start ? fmt(b.start) + (b.end ? ' – ' + fmt(b.end) : '') : '—') + '</b></div>' +
            '<div class="bk-kv"><span>Passengers</span><b>' + esc(b.pax) + ' (' + b.adults + 'A ' + b.children + 'C ' + b.infants + 'I)</b></div>' +
            '<div class="bk-kv"><span>Tour type</span><b>' + esc(b.tour_type) + '</b></div>' +
            '<div class="bk-kv"><span>Total value</span><b>' + esc(money(b.total)) + '</b></div>' +
            '<div class="bk-kv"><span>Customer balance</span><b>' + esc(money(b.customer_balance)) + '</b></div>' +
            '<div class="bk-kv"><span>Supplier balance</span><b>' + esc(money(b.supplier_balance)) + '</b></div>' +
            '<h6 class="mt-3">Supplier services</h6>' + services +
            '<div class="mt-3"><a class="btn btn-outline-danger btn-sm" href="crm/quotation_generator.php?id=' + b.id + '">Itinerary</a> ' +
            '<a class="btn btn-outline-secondary btn-sm" href="crm/hotel_bookings.php?q=' + encodeURIComponent(b.code) + '">Hotels (' + b.hotel_count + ')</a> ' +
            '<button type="button" class="btn btn-danger btn-sm" data-act="pay" data-id="' + b.id + '">Record payment</button></div>'
        );
        $('#bkView').modal('show');
    }
    function openPay(b) {
        var options = '<option value="customer">Customer — balance ' + esc(money(b.customer_balance)) + '</option>';
        (b.services || []).forEach(function (s) {
            if (!s.uid) return;
            options += '<option value="' + esc(s.uid) + '" data-key="' + esc(s.key) + '" data-balance="' + s.balance + '">' + esc(s.label) + (s.supplier ? ' · ' + esc(s.supplier) : '') + ' — ' + esc(money(s.balance)) + '</option>';
        });
        $('#bkPayId').val(b.id);
        $('#bkPayTarget').html(options);
        $('#bkPayAmount').val('');
        $('#bkPayRef').val('');
        $('#bkPayDate').val(boot.today);
        var methods = (boot.methods || []).map(function (m) { return '<option>' + esc(m) + '</option>'; }).join('');
        $('#bkPayMethod').html(methods);
        $('#bkPay').modal('show');
    }
    function postStatus(action, id) {
        $.post('crm/ajax/confirmed_bookings.php', { action: action, quotation_id: id }, function (res) {
            if (!res || !res.success) { alert((res && res.message) || 'Could not update.'); return; }
            try { $(document).trigger('crm:tour-updated', [parseInt(id, 10) || 0]); } catch (e) {}
            window.location.reload();
        }, 'json').fail(function () { alert('Could not update.'); });
    }
    $(document).on('click', '[data-act]', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var id = parseInt($(this).data('id'), 10);
        var b = byId(id);
        var act = $(this).data('act');
        closeBkActionsMenus();
        if (!b) return;
        if (act === 'confirm') {
            var $row = $('#bkBody tr[data-booking="' + b.id + '"]');
            if (!$row.length) {
                $row = $(this).closest('tr');
            }
            if (window.CrmConfirmTour && typeof window.CrmConfirmTour.open === 'function') {
                window.CrmConfirmTour.open(b.id, $row);
            } else {
                var $book = $row.find('.js-q-book').first();
                if ($book.length) $book.trigger('click');
            }
            return;
        }
        if (act === 'preview') {
            if (window.CrmQuotationPreview && typeof window.CrmQuotationPreview.open === 'function') {
                window.CrmQuotationPreview.open(b.id, 'crm/quotation_generator.php?id=' + b.id);
            } else {
                $(this).closest('tr').find('.js-lead-q-preview').first().trigger('click');
            }
            return;
        }
        if (act === 'chart') openChart(b.id);
        if (act === 'view') openView(b);
        if (act === 'pay') openPay(b);
        if (act === 'edit' || act === 'itinerary' || act === 'flights') window.location.href = 'crm/quotation_generator.php?id=' + b.id;
        if (act === 'hotels') window.location.href = 'crm/hotel_bookings.php?q=' + encodeURIComponent(b.code);
        if (act === 'cancel' && window.confirm('Mark this booking cancelled? The quotation, hotels, and payments stay as they are.')) postStatus('cancel', b.id);
        if (act === 'restore' && window.confirm('Restore this booking to the active list?')) postStatus('restore', b.id);
    });
    $(document).on('change', '.js-lead-stage-select', function () {
        var $sel = $(this);
        var leadId = Number($sel.attr('data-lead-id') || 0);
        var bookingId = Number($sel.attr('data-booking-id') || 0);
        var stage = String($sel.val() || '');
        var previousStage = String($sel.attr('data-stage') || '');
        if (!leadId || !stage || stage === previousStage) {
            return;
        }
        $sel.prop('disabled', true);
        $.post('crm/ajax/update_lead_stage.php', { lead_id: leadId, stage: stage }, function (res) {
            if (res && res.success) {
                var nextStage = String(res.stage || stage);
                $sel.attr('data-stage', nextStage);
                $sel.removeClass('stage-new_lead stage-quoted stage-confirmed stage-lost');
                $sel.addClass('stage-' + nextStage);
                var isAuto = res.stage_is_auto !== false && nextStage !== 'lost';
                $sel.attr('data-stage-auto', isAuto ? '1' : '0');
                $sel.find('option').each(function () {
                    var val = String($(this).val() || '');
                    $(this).prop('disabled', nextStage !== 'lost' && val !== 'lost');
                });
                var row = byId(bookingId);
                if (row) row.stage = nextStage;
            } else {
                window.alert((res && res.message) ? res.message : 'Could not update stage.');
                $sel.val(previousStage);
            }
        }, 'json').fail(function () {
            window.alert('Could not update stage. Please try again.');
            $sel.val(previousStage);
        }).always(function () {
            $sel.prop('disabled', false);
        });
    });
    var $activeBkSvcPopup = null;
    var $activeBkSvcWrap = null;
    var bkSvcPopupHideTimer = null;
    var bkSupTipLabels = {
        visa: 'Visa',
        hotels: 'Hotels',
        land_package: 'Land Package',
        forex: 'Forex',
        train: 'Train',
        flight: 'Flight',
        travel_insurance: 'Travel Insurance',
        transfers: 'Transfers',
        tours: 'Tours',
        cruise: 'Cruise'
    };
    function decorateSupplierStatusIcons() {
        $('#bkBody .js-booking-status-open').each(function () {
            var title = this.getAttribute('title');
            if (title) {
                this.setAttribute('data-bk-sup-tip', title);
                this.removeAttribute('title');
            }
        });
    }
    function supplierPaySummary(b, key) {
        var total = 0;
        var paid = 0;
        var outstanding = 0;
        var suppliers = [];
        var found = false;
        (b && b.services ? b.services : []).forEach(function (svc) {
            if (String((svc && svc.key) || '') !== key) return;
            found = true;
            var lineTotal = parseFloat(svc.total) || 0;
            var linePaid = parseFloat(svc.paid) || 0;
            var lineBalance = parseFloat(svc.balance);
            total += lineTotal;
            paid += linePaid;
            outstanding += isFinite(lineBalance) ? lineBalance : Math.max(0, lineTotal - linePaid);
            var name = String((svc && svc.supplier) || '').trim();
            if (name && suppliers.indexOf(name) === -1) suppliers.push(name);
        });
        if (!found) outstanding = 0;
        return {
            service: bkSupTipLabels[key] || key || 'Service',
            supplier: suppliers.length ? suppliers.join(', ') : '—',
            total: total,
            paid: paid,
            outstanding: Math.max(0, outstanding)
        };
    }
    function supplierPayStatus(icon) {
        if (icon.classList.contains('is-paid')) return { key: 'paid', label: 'Paid' };
        if (icon.classList.contains('is-partial')) return { key: 'partial', label: 'Partially Paid' };
        return { key: 'unpaid', label: 'Unpaid' };
    }
    function hideSupplierPayTip() {
        $('body.bk-page > .bk-sup-tip').removeClass('is-open').hide();
    }
    function showSupplierPayTip(icon) {
        if (!icon) return;
        var $icon = $(icon);
        var id = parseInt($icon.closest('tr').attr('data-booking') || '0', 10) || 0;
        var booking = byId(id);
        var key = String($icon.attr('data-key') || '').trim();
        var status = supplierPayStatus(icon);
        var info = booking ? supplierPaySummary(booking, key) : null;
        var $tip = $('body.bk-page > .bk-sup-tip');
        if (!$tip.length) {
            $tip = $('<div class="bk-sup-tip" role="tooltip"></div>').appendTo(document.body);
        }
        if (info) {
            $tip.html(
                '<div class="bk-sup-tip-name"><span>' + esc(info.service) + '</span><span class="bk-sup-tip-status is-' + status.key + '">' + esc(status.label) + '</span></div>' +
                '<div class="bk-sup-tip-row"><span>Supplier</span><b>' + esc(info.supplier) + '</b></div>' +
                '<div class="bk-sup-tip-row"><span>Total</span><b>' + esc(money(info.total)) + '</b></div>' +
                '<div class="bk-sup-tip-row"><span>Paid</span><b>' + esc(money(info.paid)) + '</b></div>' +
                '<div class="bk-sup-tip-row"><span>Outstanding</span><b>' + esc(money(info.outstanding)) + '</b></div>' +
                '<div class="bk-sup-tip-row"><span>Status</span><b>' + esc(status.label) + '</b></div>'
            );
        } else {
            $tip.text(icon.getAttribute('data-bk-sup-tip') || status.label);
        }
        $tip.addClass('is-open').css({ display: 'block', visibility: 'hidden', left: '0px', top: '0px' });
        var rect = icon.getBoundingClientRect();
        var tipWidth = $tip.outerWidth() || 196;
        var tipHeight = $tip.outerHeight() || 120;
        var left = rect.left + (rect.width / 2) - (tipWidth / 2);
        left = Math.max(8, Math.min(left, window.innerWidth - tipWidth - 8));
        var top = rect.bottom + 8;
        if (top + tipHeight > window.innerHeight - 8) {
            top = Math.max(8, rect.top - tipHeight - 8);
        }
        $tip.css({ left: left + 'px', top: top + 'px', visibility: 'visible' });
    }
    $(document).on('mouseenter focus', '.bk-page .js-booking-status .js-booking-status-open', function () {
        decorateSupplierStatusIcons();
        showSupplierPayTip(this);
    });
    $(document).on('mouseleave blur', '.bk-page .js-booking-status .js-booking-status-open', function () {
        hideSupplierPayTip();
    });
    $(document).on('click', '.bk-page .js-booking-status .js-booking-status-open', function () {
        hideSupplierPayTip();
    });
    $(window).on('scroll resize', hideSupplierPayTip);
    $(document).on('scroll', '.bk-page .bk-table-wrap', hideSupplierPayTip);
    if (window.MutationObserver) {
        var bkSupStatusObserver = new MutationObserver(function () {
            decorateSupplierStatusIcons();
        });
        var bkBodyEl = document.getElementById('bkBody');
        if (bkBodyEl) bkSupStatusObserver.observe(bkBodyEl, { childList: true, subtree: true });
    }
    function closeBkSvcPopup() {
        if (bkSvcPopupHideTimer) {
            window.clearTimeout(bkSvcPopupHideTimer);
            bkSvcPopupHideTimer = null;
        }
        if ($activeBkSvcPopup && $activeBkSvcPopup.length) {
            $activeBkSvcPopup.removeClass('is-open').hide().css({ visibility: '', left: '', top: '', zIndex: '' });
            if ($activeBkSvcWrap && $activeBkSvcWrap.length) {
                $activeBkSvcWrap.append($activeBkSvcPopup);
            }
        }
        $('.bk-page .bk-table tbody tr.is-svc-popup-open').removeClass('is-svc-popup-open');
        $('.bk-page .svc-pills-collapsible.is-open').removeClass('is-open');
        $activeBkSvcPopup = null;
        $activeBkSvcWrap = null;
    }
    function positionBkSvcPopup($wrap) {
        if (!$wrap || !$wrap.length) return;
        var $popup = $wrap.children('.svc-pills-popup');
        if (!$popup.length && $activeBkSvcWrap && $activeBkSvcWrap[0] === $wrap[0] && $activeBkSvcPopup) {
            $popup = $activeBkSvcPopup;
        }
        if (!$popup.length) return;
        if ($activeBkSvcWrap && $activeBkSvcWrap[0] !== $wrap[0]) {
            closeBkSvcPopup();
            $popup = $wrap.children('.svc-pills-popup');
            if (!$popup.length) return;
        }
        $wrap.closest('tr').addClass('is-svc-popup-open');
        $wrap.addClass('is-open');
        if ($popup.parent()[0] !== document.body) {
            $popup.appendTo(document.body);
        }
        $popup.addClass('is-open').css({
            display: 'flex',
            visibility: 'hidden',
            position: 'fixed',
            zIndex: 2050
        });
        var trigger = $wrap.find('.svc-pill').first()[0] || $wrap[0];
        var rect = trigger.getBoundingClientRect();
        var gap = 6;
        var popupWidth = $popup.outerWidth() || 144;
        var popupHeight = $popup.outerHeight() || 40;
        var left = Math.min(rect.left, window.innerWidth - popupWidth - 8);
        left = Math.max(8, left);
        var top = rect.bottom + gap;
        if (top + popupHeight > window.innerHeight - 8) {
            top = Math.max(8, rect.top - popupHeight - gap);
        }
        $popup.css({
            left: left + 'px',
            top: top + 'px',
            visibility: 'visible'
        });
        $activeBkSvcPopup = $popup;
        $activeBkSvcWrap = $wrap;
    }
    $(document).on('mouseenter', '.bk-page .svc-pills-collapsible', function () {
        if (bkSvcPopupHideTimer) {
            window.clearTimeout(bkSvcPopupHideTimer);
            bkSvcPopupHideTimer = null;
        }
        positionBkSvcPopup($(this));
    });
    $(document).on('mouseleave', '.bk-page .svc-pills-collapsible', function () {
        bkSvcPopupHideTimer = window.setTimeout(closeBkSvcPopup, 140);
    });
    $(document).on('mouseenter', 'body.bk-page > .svc-pills-popup', function () {
        if (bkSvcPopupHideTimer) {
            window.clearTimeout(bkSvcPopupHideTimer);
            bkSvcPopupHideTimer = null;
        }
    });
    $(document).on('mouseleave', 'body.bk-page > .svc-pills-popup', function () {
        bkSvcPopupHideTimer = window.setTimeout(closeBkSvcPopup, 140);
    });
    $(window).on('scroll resize', function () {
        if ($activeBkSvcWrap && $activeBkSvcWrap.length && $activeBkSvcPopup && $activeBkSvcPopup.length) {
            positionBkSvcPopup($activeBkSvcWrap);
        }
    });
    $(document).on('scroll', '.bk-page .bk-table-wrap', function () {
        if ($activeBkSvcWrap && $activeBkSvcWrap.length && $activeBkSvcPopup && $activeBkSvcPopup.length) {
            positionBkSvcPopup($activeBkSvcWrap);
        }
    });
    function closeBkActionsMenus() {
        $('.bk-actions-menu').removeClass('is-open').css({ top: '', left: '' });
        $('.bk-more').attr('aria-expanded', 'false');
        $('#bkBody tr').removeClass('is-actions-dropdown-open');
    }
    $(document).on('click', '.bk-more', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var $btn = $(this);
        var $menu = $btn.siblings('.bk-actions-menu');
        var open = $menu.hasClass('is-open');
        closeBkActionsMenus();
        if (open) {
            return;
        }
        var rect = this.getBoundingClientRect();
        var width = 190;
        var left = Math.min(Math.max(8, rect.right - width), window.innerWidth - width - 8);
        var top = rect.bottom + 4;
        $menu.css({ top: top + 'px', left: left + 'px' }).addClass('is-open');
        $btn.attr('aria-expanded', 'true');
        $btn.closest('tr').addClass('is-actions-dropdown-open');
    });
    $('#bkPayForm').on('submit', function (e) {
        e.preventDefault();
        var id = parseInt($('#bkPayId').val(), 10);
        var b = byId(id);
        var target = $('#bkPayTarget').val();
        var amount = parseFloat(String($('#bkPayAmount').val() || '').replace(/,/g, ''));
        if (!b || !(amount > 0)) { alert('Enter a payment amount greater than 0.'); return; }
        var data = { action: 'add', quotation_id: id, amount: amount, payment_date: $('#bkPayDate').val(), method: $('#bkPayMethod').val(), reference: $('#bkPayRef').val() };
        var url = 'crm/ajax/customer_payments.php';
        if (target !== 'customer') {
            var $opt = $('#bkPayTarget option:selected');
            var balance = parseFloat($opt.data('balance') || 0);
            if (amount - balance > 0.009) { alert('Amount is higher than the supplier balance.'); return; }
            url = 'crm/ajax/service_payments.php';
            data.service_uid = target;
            data.service_key = $opt.data('key') || '';
        } else if (b.total > 0 && amount - b.customer_balance > 0.009) {
            alert('Amount is higher than the customer balance.');
            return;
        }
        $.post(url, data, function (res) {
            if (!res || !res.success) { alert((res && res.message) || 'Could not save payment.'); return; }
            window.location.reload();
        }, 'json').fail(function () { alert('Could not save payment.'); });
    });
    $('#bkSort').val(state.sort);
    $('#bkSort').on('change', function () {
        var next = String(this.value || '');
        state.sort = sortModes[next] ? next : 'nearest';
        this.value = state.sort;
        try { localStorage.setItem(sortStorageKey, state.sort); } catch (e) {}
        state.page = 1;
        renderTable();
    });
    $('#bkSearch, #bkFrom, #bkTo, #bkDest, #bkCustomer, #bkSupplier, #bkPay, #bkType').on('input change', function () { state.page = 1; render(); });
    $('#bkReset').on('click', function () {
        $('#bkSearch, #bkFrom, #bkTo').val('');
        $('#bkDest, #bkCustomer, #bkSupplier, #bkPay, #bkType').val('');
        state.page = 1;
        render();
    });
    $('#bkTabs').on('click', 'button', function () {
        state.tab = $(this).data('tab');
        state.page = 1;
        $('#bkTabs button').removeClass('is-on');
        $(this).addClass('is-on');
        renderTable();
    });
    $('#bkSize').on('change', function () { state.size = parseInt(this.value, 10) || 10; state.page = 1; renderTable(); });
    $(document).on('click', '#bkPages [data-page]', function () { state.page = parseInt($(this).data('page'), 10) || 1; renderTable(); });
    $(document).on('click', function () { closeBkActionsMenus(); });
    $(document).on('keydown', function (e) {
        if (e.key === 'Escape') {
            closeBkActionsMenus();
            closeBkSvcPopup();
        }
    });
    var summaryStorageKey = 'mzBookingsSummaryCollapsed';
    function summaryCollapsed() {
        return $('#bkSummary').hasClass('is-collapsed');
    }
    function setSummaryCollapsed(collapsed, persist) {
        collapsed = !!collapsed;
        $('#bkSummary').toggleClass('is-collapsed', collapsed);
        $('#bkSummaryToggle')
            .toggleClass('is-collapsed', collapsed)
            .attr('aria-expanded', collapsed ? 'false' : 'true')
            .attr('title', collapsed ? 'Show summary' : 'Hide summary');
        document.documentElement.classList.toggle('bk-summary-collapsed', collapsed);
        if (persist) {
            try { localStorage.setItem(summaryStorageKey, collapsed ? '1' : '0'); } catch (e) {}
        }
    }
    var storedCollapsed = false;
    try { storedCollapsed = localStorage.getItem(summaryStorageKey) === '1'; } catch (e) {}
    setSummaryCollapsed(storedCollapsed, false);
    $('#bkSummaryToggle').on('click', function () {
        setSummaryCollapsed(!summaryCollapsed(), true);
    });
    $('#bkExport').on('click', function () {
        var list = state.tab === 'all' || state.tab === 'upcoming' || state.tab === 'ongoing' || state.tab === 'completed' ? sortBookings(tabbed(filtered())) : filtered();
        var head = ['Booking ID', 'Lead', 'Customer', 'Phone', 'Destination', 'Travel start', 'Travel end', 'Pax', 'Tour type', 'Total', 'Customer paid', 'Customer balance', 'Supplier paid', 'Supplier balance', 'Status'];
        var body = list.map(function (b) {
            return [b.code, b.lead_uid, b.guest, b.phone, b.destination, b.start, b.end, b.pax, b.tour_type, b.total, b.customer_paid, b.customer_balance, b.supplier_paid, b.supplier_balance, b.status];
        });
        var csv = [head].concat(body).map(function (line) {
            return line.map(function (cell) { return '"' + String(cell == null ? '' : cell).replace(/"/g, '""') + '"'; }).join(',');
        }).join('\n');
        var blob = new Blob(['\ufeff' + csv], { type: 'text/csv;charset=utf-8' });
        var url = URL.createObjectURL(blob);
        var a = document.createElement('a');
        a.href = url; a.download = 'confirmed-bookings.csv';
        document.body.appendChild(a); a.click(); a.remove();
        URL.revokeObjectURL(url);
    });
    placeHighlight();
    render();
})(jQuery);
</script>
<script src="assets/mz_orbit_loader.js?v=4"></script>
<script src="crm/assets/quotation_confirm_tour.js?v=78"></script>
<script src="crm/assets/quotation_preview_modal.js?v=6"></script>
<script>
(function () {
    function moveConfirmModalsToBody() {
        var ids = [
            'confirmTourModal',
            'askConfirmTourPopup',
            'tourConfirmedPopup',
            'ctTravellerModal',
            'ctPaxDocsModal',
            'leadQuotationPreviewModal'
        ];
        ids.forEach(function (id) {
            var el = document.getElementById(id);
            if (el && el.parentNode !== document.body) {
                document.body.appendChild(el);
            }
        });
    }

    moveConfirmModalsToBody();

    // Capture-phase: open Confirm Tour even after table re-render / iframe jQuery quirks.
    document.addEventListener('click', function (e) {
        var target = e.target;
        if (!target || !target.closest) {
            return;
        }
        var btn = target.closest('.js-q-book');
        if (!btn || !btn.closest('.bk-page, #bkBody')) {
            return;
        }
        e.preventDefault();
        e.stopPropagation();
        if (typeof e.stopImmediatePropagation === 'function') {
            e.stopImmediatePropagation();
        }

        var quotationId = parseInt(btn.getAttribute('data-id') || '0', 10) || 0;
        var row = btn.closest('tr');
        if (!quotationId && row) {
            quotationId = parseInt(row.getAttribute('data-booking') || '0', 10) || 0;
        }
        if (!quotationId) {
            window.alert('No booking found to open Confirm Tour.');
            return;
        }
        if (window.CrmConfirmTour && typeof window.CrmConfirmTour.open === 'function') {
            window.CrmConfirmTour.open(quotationId, window.jQuery ? window.jQuery(row) : null);
        } else {
            window.alert('Confirm Tour is unavailable. Please refresh the page.');
        }
    }, true);

    if (window.jQuery) {
        window.jQuery(function ($) {
            moveConfirmModalsToBody();
            // Shared script also binds .js-q-book — avoid double open from bubble phase.
            $(document).off('click.ctQuickBook', '.js-q-book');
        });
    }
})();
</script>
<script>
(function () {
    var scheduleCache = {};
    var schedulePending = {};
    var sortTimer = null;
    var applying = false;

    function months() {
        return ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    }
    function formatDate(date) {
        if (!date) return '';
        var parts = String(date).split('-');
        if (parts.length !== 3) return '';
        var day = parseInt(parts[2], 10);
        var month = months()[parseInt(parts[1], 10) - 1] || '';
        if (!day || !month || !parts[0]) return '';
        return (day < 10 ? '0' : '') + day + ' ' + month + ' ' + parts[0];
    }
    function formatTime(time) {
        if (!time) return '';
        var bits = String(time).split(':');
        var hour = parseInt(bits[0], 10);
        var minute = bits[1] || '00';
        if (isNaN(hour)) return '';
        var ampm = hour >= 12 ? 'PM' : 'AM';
        var h12 = hour % 12;
        if (!h12) h12 = 12;
        return (h12 < 10 ? '0' : '') + h12 + ':' + minute + ' ' + ampm;
    }
    function ensureDateHeader() {
        var head = document.querySelector('#confirmTourModal .ct-detail-head');
        if (!head || head.querySelector('.bk-svc-date-head')) return;
        var cell = document.createElement('div');
        cell.className = 'bk-svc-date-head';
        cell.textContent = 'Date';
        if (head.children[0] && head.children[0].nextSibling) {
            head.insertBefore(cell, head.children[0].nextSibling);
        } else {
            head.appendChild(cell);
        }
    }
    function restoreServiceName(row) {
        var label = row.querySelector('.ct-detail-label');
        if (!label) return;
        var wrap = label.querySelector('.bk-svc-namewrap');
        if (!wrap) return;
        while (wrap.firstChild) {
            if (wrap.firstChild.classList && wrap.firstChild.classList.contains('bk-svc-when')) {
                wrap.removeChild(wrap.firstChild);
            } else {
                label.appendChild(wrap.firstChild);
            }
        }
        wrap.remove();
    }
    function sortValue(item, index) {
        if (!item || !item.date) {
            return '9-' + String(index).padStart(4, '0');
        }
        var time = item.time || '99:99';
        var seq = String(item.seq || 60).padStart(2, '0');
        return '1-' + item.date + '-' + time + '-' + seq + '-' + String(index).padStart(4, '0');
    }
    function takeMatch(items, used, row) {
        var source = String(row.getAttribute('data-source') || '');
        var key = String(row.getAttribute('data-key') || '');
        var label = String(row.getAttribute('data-label') || '').trim().toLowerCase();
        var i;
        if (source) {
            for (i = 0; i < items.length; i++) {
                if (!used[i] && items[i].source_id && items[i].source_id === source) {
                    used[i] = true;
                    return items[i];
                }
            }
        }
        for (i = 0; i < items.length; i++) {
            if (!used[i] && items[i].key === key && String(items[i].label || '').trim().toLowerCase() === label) {
                used[i] = true;
                return items[i];
            }
        }
        for (i = 0; i < items.length; i++) {
            if (!used[i] && items[i].key === key) {
                used[i] = true;
                return items[i];
            }
        }
        return null;
    }
    function paintRow(row, item) {
        restoreServiceName(row);
        var label = row.querySelector('.ct-detail-label');
        if (!label) return;
        var cell = row.querySelector('.bk-svc-date');
        if (!cell) {
            cell = document.createElement('div');
            cell.className = 'bk-svc-date';
            if (label.nextSibling) row.insertBefore(cell, label.nextSibling);
            else row.appendChild(cell);
        }
        var dateText = item ? formatDate(item.date) : '';
        var timeText = item && dateText ? formatTime(item.time) : '';
        cell.classList.toggle('is-empty', !dateText);
        cell.innerHTML = '<span class="bk-svc-date-day"></span>' + (timeText ? '<span class="bk-svc-date-time"></span>' : '');
        cell.querySelector('.bk-svc-date-day').textContent = dateText || '—';
        if (timeText) cell.querySelector('.bk-svc-date-time').textContent = timeText;
    }
    function ensureDateCells() {
        var box = document.getElementById('ctDetailRows');
        if (!box) return;
        ensureDateHeader();
        box.classList.add('bk-svc-chrono');
        Array.prototype.forEach.call(box.querySelectorAll('.ct-detail-row'), function (row) {
            if (!row.querySelector('.bk-svc-date')) paintRow(row, null);
            else restoreServiceName(row);
        });
    }
    function applySchedule(items) {
        var box = document.getElementById('ctDetailRows');
        if (!box || applying) return;
        applying = true;
        ensureDateHeader();
        box.classList.add('bk-svc-chrono');
        var rows = Array.prototype.slice.call(box.querySelectorAll('.ct-detail-row'));
        var used = {};
        var ranked = rows.map(function (row, index) {
            var item = takeMatch(items || [], used, row);
            paintRow(row, item);
            return { row: row, key: sortValue(item, index) };
        });
        ranked.sort(function (a, b) { return a.key < b.key ? -1 : (a.key > b.key ? 1 : 0); });
        ranked.forEach(function (entry, index) {
            entry.row.style.order = String(index + 1);
        });
        applying = false;
        window.setTimeout(scrollHighlightedServiceRow, 0);
    }
    function lockConfirmTourSideScroll() {
        var modal = document.getElementById('confirmTourModal');
        if (!modal) return;
        var nodes = [modal, modal.querySelector('.modal-dialog'), modal.querySelector('.modal-content'), modal.querySelector('.modal-body'), modal.querySelector('.ct-svc-table')];
        nodes.forEach(function (node) {
            if (node && node.scrollLeft) node.scrollLeft = 0;
        });
    }
    function scrollHighlightedServiceRow() {
        var modal = document.getElementById('confirmTourModal');
        if (!modal || !modal.classList.contains('show')) return;
        var body = modal.querySelector('.modal-body');
        var row = modal.querySelector('#ctDetailRows .ct-detail-row.ct-row-highlight');
        lockConfirmTourSideScroll();
        if (!body || !row) return;
        var bodyRect = body.getBoundingClientRect();
        var rowRect = row.getBoundingClientRect();
        if (rowRect.top < bodyRect.top + 8 || rowRect.bottom > bodyRect.bottom - 8) {
            body.scrollTop += rowRect.top - bodyRect.top - 16;
        }
        lockConfirmTourSideScroll();
    }
    function quotationId() {
        var input = document.getElementById('ctQuotationId');
        return input ? (parseInt(input.value || '0', 10) || 0) : 0;
    }
    function loadAndSort() {
        var id = quotationId();
        var box = document.getElementById('ctDetailRows');
        if (!id || !box || !box.querySelector('.ct-detail-row')) return;
        ensureDateCells();
        if (scheduleCache[id]) {
            applySchedule(scheduleCache[id]);
            return;
        }
        if (schedulePending[id]) return;
        schedulePending[id] = true;
        fetch('crm/bookings.php?bk_service_schedule=' + encodeURIComponent(String(id)), { credentials: 'same-origin' })
            .then(function (res) { return res.json(); })
            .then(function (data) {
                scheduleCache[id] = (data && data.items) ? data.items : [];
                schedulePending[id] = false;
                if (quotationId() === id) applySchedule(scheduleCache[id]);
            })
            .catch(function () {
                schedulePending[id] = false;
                if (quotationId() === id) applySchedule([]);
            });
    }
    function queueSort() {
        if (sortTimer) window.clearTimeout(sortTimer);
        sortTimer = window.setTimeout(loadAndSort, 30);
    }
    function watchRows() {
        var box = document.getElementById('ctDetailRows');
        if (!box || box.getAttribute('data-bk-chrono') === '1') return;
        box.setAttribute('data-bk-chrono', '1');
        ensureDateCells();
        if (window.MutationObserver) {
            new MutationObserver(queueSort).observe(box, { childList: true });
        }
        queueSort();
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', watchRows);
    } else {
        watchRows();
    }
    document.addEventListener('click', function (e) {
        var target = e.target;
        if (target && target.closest && target.closest('.js-q-book, .js-booking-status-open')) {
            window.setTimeout(watchRows, 0);
            queueSort();
        }
    }, true);
    document.addEventListener('scroll', function (e) {
        var target = e.target;
        if (!target || !target.closest || !target.closest('#confirmTourModal')) return;
        if (target.scrollLeft) target.scrollLeft = 0;
    }, true);
    if (window.MutationObserver) {
        var confirmTourModalEl = document.getElementById('confirmTourModal');
        if (confirmTourModalEl) {
            new MutationObserver(function () {
                if (!confirmTourModalEl.classList.contains('show')) return;
                lockConfirmTourSideScroll();
                if (confirmTourModalEl.querySelector('.ct-detail-row.ct-row-highlight')) {
                    scrollHighlightedServiceRow();
                }
            }).observe(confirmTourModalEl, { attributes: true, attributeFilter: ['class'], subtree: true, childList: true });
        }
    }
    if (window.jQuery) {
        window.jQuery(document).on('shown.bs.modal', '#confirmTourModal', function () {
            lockConfirmTourSideScroll();
            window.setTimeout(scrollHighlightedServiceRow, 120);
            window.setTimeout(scrollHighlightedServiceRow, 360);
        });
    }
})();
</script>
</body>
</html>
