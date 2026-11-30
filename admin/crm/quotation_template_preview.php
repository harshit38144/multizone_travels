<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/includes/quotation_db.php';

crmEnsureQuotationTables($conn);

function qtpFormatDate($value): string
{
    $value = trim((string) $value);
    if ($value === '') {
        return '';
    }
    $ts = strtotime($value);
    return $ts ? date('d M Y', $ts) : $value;
}

function qtpMoney($amount): string
{
    return 'INR ' . number_format((float) $amount, 0);
}

function qtpNormalizeFlights(array $rows): array
{
    $out = [];
    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $from = trim((string) ($row['from'] ?? ''));
        $to = trim((string) ($row['to'] ?? ''));
        if ($from === '' && $to === '') {
            continue;
        }
        $out[] = [
            'airline' => trim((string) (($row['name'] ?? '') ?: ($row['airline'] ?? 'Airline'))),
            'flight_no' => trim((string) (($row['fl_tr_no'] ?? '') ?: ($row['pnr'] ?? '') ?: ($row['flight_no'] ?? ''))),
            'from' => $from,
            'to' => $to,
            'dep_date' => trim((string) ($row['dep_date'] ?? '')),
            'dep_time' => trim((string) ($row['dep_time'] ?? '')),
            'arr_date' => trim((string) ($row['arr_date'] ?? '')),
            'arr_time' => trim((string) ($row['arr_time'] ?? '')),
            'layover_time' => trim((string) ($row['layover_time'] ?? '')),
            'layover_at' => trim((string) ($row['layover_at'] ?? '')),
        ];
    }
    return $out;
}

function qtpNormalizeHotelOptions($rawHotels, array $pricingOptions = []): array
{
    $categories = [];
    if (is_array($rawHotels) && isset($rawHotels['categories']) && is_array($rawHotels['categories'])) {
        $categories = $rawHotels['categories'];
    } elseif (is_array($rawHotels)) {
        $categories = [[
            'id' => 'opt_1',
            'label' => 'Option 01',
            'option_star' => '',
            'hotels' => $rawHotels,
        ]];
    }

    $out = [];
    foreach ($categories as $idx => $category) {
        if (!is_array($category)) {
            continue;
        }
        $pricing = [];
        foreach ($pricingOptions as $option) {
            if (is_array($option) && (string) ($option['category_id'] ?? '') === (string) ($category['id'] ?? '')) {
                $pricing = $option;
                break;
            }
        }
        $tourCost = is_array($pricing['tour_cost'] ?? null) ? $pricing['tour_cost'] : [];
        $hotels = [];
        foreach ((array) ($category['hotels'] ?? []) as $hotel) {
            if (!is_array($hotel)) {
                continue;
            }
            $hotels[] = [
                'name' => trim((string) (($hotel['hotel_name'] ?? '') ?: ($hotel['name'] ?? 'Hotel'))),
                'city' => trim((string) ($hotel['city'] ?? '')),
                'room_type' => trim((string) ($hotel['room_type'] ?? '')),
                'meal_plan' => trim((string) (($hotel['meal_plan'] ?? '') ?: ($hotel['meal'] ?? ''))),
                'checkin' => trim((string) (($hotel['checkin'] ?? '') ?: ($hotel['check_in'] ?? ''))),
                'checkout' => trim((string) (($hotel['checkout'] ?? '') ?: ($hotel['check_out'] ?? ''))),
                'image' => trim((string) (($hotel['image'] ?? '') ?: ($hotel['image_url'] ?? ''))),
                'nights' => (int) ($hotel['nights'] ?? 0),
            ];
        }
        $out[] = [
            'label' => trim((string) (($category['label'] ?? '') ?: ('Option ' . str_pad((string) ($idx + 1), 2, '0', STR_PAD_LEFT)))),
            'star' => trim((string) ($category['option_star'] ?? '')),
            'hotels' => $hotels,
            'price_per_adult' => (float) ($pricing['price_per_adult'] ?? 0),
            'package_total' => (float) ($pricing['package_total'] ?? 0),
            'quotation_total' => (float) ($pricing['quotation_total'] ?? 0),
            'grand_total' => (float) ($tourCost['grand_total'] ?? ($pricing['quotation_total'] ?? 0)),
            'gst_amount' => (float) ($tourCost['gst_amount'] ?? 0),
            'tcs_amount' => (float) ($tourCost['tcs_amount'] ?? 0),
        ];
    }
    return $out;
}

function qtpNormalizeItinerary(array $rows): array
{
    $out = [];
    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $title = trim((string) ($row['title'] ?? ''));
        $description = trim((string) ($row['description'] ?? ''));
        if ($title === '' && $description === '') {
            continue;
        }
        $out[] = [
            'title' => $title,
            'description' => $description,
            'image' => trim((string) ($row['image'] ?? '')),
            'overnight' => trim((string) (($row['overnight'] ?? '') ?: ($row['overnight_stay'] ?? ''))),
            'meal' => trim((string) (($row['meal'] ?? '') ?: ($row['meal_plan'] ?? ''))),
        ];
    }
    return $out;
}

function qtpSampleData(): array
{
    return [
        'template_name' => 'Classic Blue',
        'quotation_uid' => 'QTN-2026-0042',
        'quotation_date' => '2026-11-29',
        'guest_name' => 'Mr. Harshit Kumar',
        'reference_name' => 'Eliza',
        'mobile_no' => '+91 9876543210',
        'email' => 'harshit@example.com',
        'destination' => 'Maldives Escape',
        'tentative_date' => '2026-12-18',
        'nights_label' => '5 Nights / 6 Days',
        'travelers_label' => '2 Adults + 1 Child',
        'company' => [
            'name' => 'Multizone Travels',
            'logo' => 'img/icons1.png',
            'phone' => '+91 9709400140',
            'email' => 'info@multizonetravels.com',
            'website' => 'www.multizonetravels.com',
            'address' => 'Bye Pass Road, Dibdih, Doranda, Ranchi - 834002, Jharkhand, India',
        ],
        'hero_image' => 'img/123.jpg',
        'flights' => [
            ['airline' => 'IndiGo', 'flight_no' => '6E 6134', 'from' => 'Ranchi', 'to' => 'Delhi', 'dep_date' => '2026-12-18', 'dep_time' => '08:05', 'arr_date' => '2026-12-18', 'arr_time' => '10:10', 'layover_time' => '2h 10m', 'layover_at' => 'Delhi'],
            ['airline' => 'Vistara', 'flight_no' => 'UK 271', 'from' => 'Delhi', 'to' => 'Male', 'dep_date' => '2026-12-18', 'dep_time' => '12:20', 'arr_date' => '2026-12-18', 'arr_time' => '16:05', 'layover_time' => '', 'layover_at' => ''],
        ],
        'hotel_options' => [
            [
                'label' => 'Option 01',
                'star' => '5 Star Collection',
                'price_per_adult' => 84850,
                'package_total' => 169700,
                'quotation_total' => 182430,
                'grand_total' => 182430,
                'gst_amount' => 8485,
                'tcs_amount' => 4245,
                'hotels' => [
                    ['name' => 'Ocean Pearl Resort', 'city' => 'Male Atoll', 'room_type' => 'Water Villa', 'meal_plan' => 'MAP', 'checkin' => '2026-12-18', 'checkout' => '2026-12-21', 'nights' => 3, 'image' => 'img/travel-inquiry-og-master.jpg'],
                    ['name' => 'Lagoon Sands Retreat', 'city' => 'North Ari Atoll', 'room_type' => 'Beach Suite', 'meal_plan' => 'MAP', 'checkin' => '2026-12-21', 'checkout' => '2026-12-23', 'nights' => 2, 'image' => 'img/travel-inquiry-og.png'],
                ],
            ],
            [
                'label' => 'Option 02',
                'star' => '4 Star Collection',
                'price_per_adult' => 72950,
                'package_total' => 145900,
                'quotation_total' => 156840,
                'grand_total' => 156840,
                'gst_amount' => 7295,
                'tcs_amount' => 3645,
                'hotels' => [
                    ['name' => 'Azure Palm Beach Resort', 'city' => 'Male Atoll', 'room_type' => 'Deluxe Ocean Room', 'meal_plan' => 'CP', 'checkin' => '2026-12-18', 'checkout' => '2026-12-23', 'nights' => 5, 'image' => 'img/travel-inquiry-og.png'],
                ],
            ],
        ],
        'itinerary' => [
            ['title' => 'Arrival in Maldives', 'description' => '<p>Arrive in Maldives, meet our representative, and transfer to your beachfront resort. Spend the day at leisure enjoying the turquoise lagoon, premium hospitality, and sunset ambience before settling into your luxury stay.</p>', 'image' => 'img/travel-inquiry-og-master.jpg', 'overnight' => 'Male Atoll', 'meal' => 'Dinner'],
            ['title' => 'Island Leisure & Water Activities', 'description' => '<p>Enjoy a relaxed morning with resort breakfast followed by optional snorkeling, kayaking, or spa experiences. The rest of the day is ideal for photography, beach walks, and soaking in the iconic island views.</p>', 'image' => 'img/travel-inquiry-og.png', 'overnight' => 'Male Atoll', 'meal' => 'Breakfast & Dinner'],
            ['title' => 'Excursion & Sunset Cruise', 'description' => '<p>Set out for a half-day island excursion featuring scenic viewpoints, local culture, and a memorable sunset cruise. Return to the resort for a curated dinner experience and a peaceful overnight stay.</p>', 'image' => 'img/travel-inquiry-og-master.jpg', 'overnight' => 'Male Atoll', 'meal' => 'Breakfast & Dinner'],
            ['title' => 'Transfer to Second Resort', 'description' => '<p>Check out and transfer to your next resort property. After arrival, unwind with leisure time, explore the property amenities, and experience a different side of Maldivian luxury and island charm.</p>', 'image' => 'img/travel-inquiry-og.png', 'overnight' => 'North Ari Atoll', 'meal' => 'Breakfast & Dinner'],
            ['title' => 'Free Day in Paradise', 'description' => '<p>Spend the day your way with optional marine activities, private moments by the beach, or indulgent resort experiences. This flexible day is designed for relaxation, romance, and uninterrupted tropical comfort.</p>', 'image' => 'img/travel-inquiry-og-master.jpg', 'overnight' => 'North Ari Atoll', 'meal' => 'Breakfast & Dinner'],
            ['title' => 'Departure', 'description' => '<p>After breakfast, check out from the resort and transfer to the airport for your onward journey. Depart with beautiful island memories, premium hospitality moments, and a perfectly curated holiday experience.</p>', 'image' => 'img/travel-inquiry-og.png', 'overnight' => '', 'meal' => 'Breakfast'],
        ],
        'inclusions_html' => '<ul><li>Return flights with taxes</li><li>Resort accommodation</li><li>Daily breakfast and dinner</li><li>Airport and speedboat transfers</li><li>Selected island excursion</li></ul>',
        'exclusions_html' => '<ul><li>Personal expenses</li><li>Travel insurance</li><li>Visa if applicable</li><li>Optional activities not mentioned</li></ul>',
        'terms_html' => '<ul><li>All rates are subject to availability at the time of booking.</li><li>Check-in and check-out timings are as per hotel policy.</li><li>Unused services are non-refundable.</li></ul>',
    ];
}

$quotationId = max(0, (int) ($_GET['quotation_id'] ?? 0));
$preview = qtpSampleData();
if ($quotationId > 0) {
    $stmt = $conn->prepare('SELECT * FROM `crm_quotations` WHERE `id` = ? LIMIT 1');
    if ($stmt) {
        $stmt->bind_param('i', $quotationId);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res ? $res->fetch_assoc() : null;
        $stmt->close();
        if ($row) {
            $flights = qtpNormalizeFlights((array) json_decode((string) ($row['flights_json'] ?? '[]'), true));
            $costSheet = (array) json_decode((string) ($row['cost_sheet_json'] ?? '{}'), true);
            $pricingOptions = is_array($costSheet['options'] ?? null) ? $costSheet['options'] : [];
            $hotelOptions = qtpNormalizeHotelOptions(json_decode((string) ($row['hotels_json'] ?? '[]'), true), $pricingOptions);
            $itinerary = qtpNormalizeItinerary((array) json_decode((string) ($row['itinerary_json'] ?? '[]'), true));
            $nights = max(0, (int) ($row['no_of_nights'] ?? 0));
            $days = $nights + 1;
            $adults = max(0, (int) ($row['no_of_adults'] ?? 0));
            $children = max(0, (int) ($row['no_of_children'] ?? 0));
            $infants = max(0, (int) ($row['no_of_infants'] ?? 0));
            $travellers = [];
            if ($adults > 0) $travellers[] = $adults . ' Adult' . ($adults > 1 ? 's' : '');
            if ($children > 0) $travellers[] = $children . ' Child' . ($children > 1 ? 'ren' : '');
            if ($infants > 0) $travellers[] = $infants . ' Infant' . ($infants > 1 ? 's' : '');
            $heroImage = 'img/travel-inquiry-og-master.jpg';
            if (!empty($itinerary[0]['image'])) {
                $heroImage = (string) $itinerary[0]['image'];
            } elseif (!empty($hotelOptions[0]['hotels'][0]['image'])) {
                $heroImage = (string) $hotelOptions[0]['hotels'][0]['image'];
            }
            $preview = [
                'template_name' => 'Classic Blue',
                'quotation_uid' => (string) ($row['quotation_uid'] ?? ''),
                'quotation_date' => (string) ($row['updated_at'] ?? $row['created_at'] ?? ''),
                'guest_name' => (string) ($row['guest_name'] ?? ''),
                'reference_name' => (string) ($row['reference_name'] ?? ''),
                'mobile_no' => (string) ($row['mobile_no'] ?? ''),
                'email' => (string) ($row['email'] ?? ''),
                'destination' => (string) ($row['destination'] ?? ''),
                'tentative_date' => (string) ($row['tentative_date'] ?? ''),
                'nights_label' => $nights . ' Nights / ' . $days . ' Days',
                'travelers_label' => implode(' + ', $travellers),
                'company' => qtpSampleData()['company'],
                'hero_image' => $heroImage,
                'flights' => $flights,
                'hotel_options' => $hotelOptions,
                'itinerary' => $itinerary,
                'inclusions_html' => (string) ($row['inclusion'] ?? ''),
                'exclusions_html' => (string) ($row['exclusion'] ?? ''),
                'terms_html' => (string) (($row['terms_conditions'] ?? '') ?: ($row['other_details'] ?? '')),
            ];
        }
    }
}

$heroOption = !empty($preview['hotel_options'][0]) && is_array($preview['hotel_options'][0]) ? $preview['hotel_options'][0] : [];
$heroHotels = !empty($heroOption['hotels']) && is_array($heroOption['hotels']) ? $heroOption['hotels'] : [];
$heroRoomsLabel = count($heroHotels) > 0 ? (count($heroHotels) . ' Room' . (count($heroHotels) > 1 ? 's' : '')) : 'Custom Stay';
$heroPreparedBy = trim((string) ($preview['reference_name'] ?? ''));
if ($heroPreparedBy === '') {
    $heroPreparedBy = 'Holiday Expert';
}
$heroRoute = trim((string) ($preview['destination'] ?? ''));
$heroTotal = (float) ($heroOption['grand_total'] ?? 0);
if ($heroTotal <= 0) {
    $heroTotal = (float) ($heroOption['quotation_total'] ?? 0);
}
if ($heroTotal <= 0) {
    $heroTotal = (float) ($heroOption['package_total'] ?? 0);
}
$serviceTiles = [];
if (!empty($preview['flights'])) {
    $serviceTiles[] = ['icon' => 'fas fa-plane', 'label' => 'Flights'];
}
if (!empty($preview['hotel_options'])) {
    $serviceTiles[] = ['icon' => 'far fa-building', 'label' => 'Hotels'];
}
if (!empty($preview['itinerary'])) {
    $serviceTiles[] = ['icon' => 'far fa-camera', 'label' => 'Sightseeing'];
}
if (!empty($preview['flights']) || !empty($preview['hotel_options'])) {
    $serviceTiles[] = ['icon' => 'fas fa-car-side', 'label' => 'Transport'];
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <base href="../">
    <title>Classic Blue Preview</title>
    <?php include __DIR__ . '/../includes/header-links.php'; ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Source+Sans+3:ital,wght@0,400;0,500;0,600;0,700;0,800;1,400&family=Source+Serif+4:opsz,wght@8..60,600;8..60,700;8..60,800&display=swap" rel="stylesheet">
    <style>
        :root {
            --qtp-primary: #142D4E;
            --qtp-secondary: #2563EB;
            --qtp-accent: #0D9488;
            --qtp-gold: #D4A853;
            --qtp-bg: #F8FAFC;
            --qtp-text: #1E293B;
            --qtp-muted: #64748B;
            --qtp-border: #D9E2EC;
            --qtp-shadow: 0 12px 30px rgba(20, 45, 78, 0.08);
            --qtp-font: 'Source Sans 3', 'NotoGujarati', 'NotoDevanagari', system-ui, -apple-system, 'Segoe UI', sans-serif;
            --qtp-font-display: 'Source Serif 4', Georgia, 'Times New Roman', serif;
            --qtp-card-radius: 18px;
            --qtp-card-shadow:
                0 1px 2px rgba(20, 45, 78, 0.04),
                0 8px 18px rgba(20, 45, 78, 0.05),
                0 18px 40px rgba(20, 45, 78, 0.07);
            --qtp-card-shadow-hover:
                0 2px 4px rgba(20, 45, 78, 0.05),
                0 12px 28px rgba(20, 45, 78, 0.08),
                0 28px 56px rgba(20, 45, 78, 0.1);
            --qtp-card-ease: cubic-bezier(0.22, 1, 0.36, 1);
        }
        body.qtp-body .qtp-elev-card {
            border: 0 !important;
            border-radius: var(--qtp-card-radius);
            background: #fff;
            box-shadow: var(--qtp-card-shadow);
            transition:
                box-shadow 0.35s var(--qtp-card-ease),
                transform 0.35s var(--qtp-card-ease);
        }
        body.qtp-body .qtp-elev-card:hover {
            box-shadow: var(--qtp-card-shadow-hover);
            transform: translateY(-3px);
        }
        @media (prefers-reduced-motion: reduce) {
            body.qtp-body .qtp-elev-card,
            body.qtp-body .qtp-elev-card:hover {
                transition: none;
                transform: none;
            }
        }
        @media print {
            body.qtp-body .qtp-elev-card,
            body.qtp-body .qtp-elev-card:hover {
                box-shadow: none !important;
                transform: none !important;
            }
        }
        html {
            font-size: 18px;
        }
        body.qtp-body {
            background: var(--qtp-bg);
            color: var(--qtp-text);
            font-family: var(--qtp-font);
            font-size: 1.05rem;
            line-height: 1.55;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
        }
        body.qtp-body .qtp-cover h1,
        body.qtp-body .qtp-sh-title,
        body.qtp-body .qt-itinerary-title,
        body.qtp-body .qtp-stay-caption h3,
        body.qtp-body .qtp-ride-card h3 {
            font-family: var(--qtp-font-display);
        }
        .qtp-toolbar {
            position: sticky;
            top: 0;
            z-index: 1100;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            padding: 0.8rem 1rem;
            background: rgba(248, 250, 252, 0.95);
            backdrop-filter: blur(10px);
            border-bottom: 1px solid rgba(217, 226, 236, 0.95);
        }
        .qtp-toolbar-left,
        .qtp-toolbar-right {
            display: flex;
            align-items: center;
            gap: 0.55rem;
            flex-wrap: wrap;
        }
        .qtp-toolbar-title {
            font-size: 0.95rem;
            font-weight: 700;
            color: var(--qtp-primary);
        }
        .qtp-btn {
            border: 1px solid var(--qtp-border);
            background: #fff;
            color: var(--qtp-text);
            border-radius: 10px;
            padding: 0.5rem 0.8rem;
            font-size: 0.82rem;
            font-weight: 600;
            box-shadow: none;
        }
        .qtp-btn:hover,
        .qtp-btn.active {
            background: #eaf1ff;
            color: var(--qtp-secondary);
            border-color: #bfdbfe;
            text-decoration: none;
        }
        .qtp-btn-primary {
            background: var(--qtp-primary);
            border-color: var(--qtp-primary);
            color: #fff;
        }
        .qtp-btn-primary:hover {
            background: #0f2441;
            color: #fff;
        }
        .qtp-page-wrap {
            padding: 0;
        }
        .qtp-preview-shell {
            width: 100%;
            max-width: none;
            margin: 0;
            transition: width 0.2s ease;
        }
        body.qtp-mode-mobile .qtp-page-wrap,
        body.qtp-mode-a4 .qtp-page-wrap {
            padding: 1.15rem;
        }
        body.qtp-mode-mobile .qtp-preview-shell {
            width: min(420px, 100%);
            margin: 0 auto;
        }
        body.qtp-mode-a4 .qtp-preview-shell {
            width: 794px;
            max-width: 100%;
            margin: 0 auto;
        }
        .qtp-doc {
            background: #fff;
            border: 0;
            box-shadow: none;
            overflow: hidden;
        }
        body.qtp-mode-mobile .qtp-doc,
        body.qtp-mode-a4 .qtp-doc {
            border: 1px solid var(--qtp-border);
            box-shadow: var(--qtp-shadow);
        }
        .qtp-cover {
            position: relative;
            min-height: min(72vh, 680px);
            display: grid;
            align-items: center;
            padding: clamp(1.5rem, 4vw, 3rem) clamp(1.5rem, 5vw, 4.5rem) 7.5rem;
            overflow: hidden;
            background: #0c1522;
            color: #fff;
        }
        .qtp-hero-kenburns {
            position: absolute;
            inset: -8%;
            z-index: 0;
            pointer-events: none;
            background:
                url("<?= htmlspecialchars((string) $preview['hero_image']) ?>") center/cover no-repeat;
            transform: scale(1.05);
            will-change: transform;
        }
        @media (prefers-reduced-motion: no-preference) {
            .qtp-hero-kenburns {
                animation: qtp-hero-kenburns-zoom 28s ease-in-out infinite alternate;
            }
        }
        @keyframes qtp-hero-kenburns-zoom {
            0% {
                transform: scale(1.05) translate3d(0, 0, 0);
            }
            100% {
                transform: scale(1.16) translate3d(-1.2%, -0.8%, 0);
            }
        }
        .qtp-cover::before {
            content: "";
            position: absolute;
            left: 0;
            right: 0;
            top: 0;
            height: 42%;
            z-index: 1;
            pointer-events: none;
            background: linear-gradient(
                180deg,
                rgba(0, 0, 0, 0.58) 0%,
                rgba(0, 0, 0, 0.32) 42%,
                rgba(0, 0, 0, 0) 100%
            );
        }
        .qtp-cover::after {
            content: "";
            position: absolute;
            inset: 0;
            z-index: 1;
            pointer-events: none;
            background: linear-gradient(
                180deg,
                rgba(12, 21, 34, 0.06) 0%,
                rgba(12, 21, 34, 0.18) 48%,
                rgba(12, 21, 34, 0.72) 100%
            );
        }
        .qtp-cover-top {
            position: absolute;
            left: clamp(1.5rem, 5vw, 4.5rem);
            right: clamp(1.5rem, 5vw, 4.5rem);
            top: 1.4rem;
            display: flex;
            justify-content: space-between;
            gap: 1rem;
            align-items: flex-start;
            z-index: 2;
        }
        .qtp-logo {
            display: flex;
            align-items: center;
            gap: 0.8rem;
        }
        .qtp-logo img {
            width: 42px;
            height: 42px;
            object-fit: cover;
            border-radius: 11px;
            background: rgba(255,255,255,0.98);
            padding: 0.24rem;
            box-shadow: 0 10px 24px rgba(0,0,0,0.18);
        }
        .qtp-logo-copy strong {
            display: block;
            font-size: 0.94rem;
            letter-spacing: 0.02em;
            text-shadow: 0 2px 10px rgba(0, 0, 0, 0.45);
        }
        .qtp-logo-copy span {
            display: block;
            margin-top: 0.14rem;
            text-shadow: 0 2px 10px rgba(0, 0, 0, 0.4);
            color: rgba(255,255,255,0.85);
            font-size: 0.76rem;
        }
        .qtp-ref-chip {
            padding: 0.42rem 0.82rem;
            border-radius: 999px;
            background: rgba(0, 0, 0, 0.35);
            border: 1px solid rgba(255,255,255,0.18);
            font-size: 0.72rem;
            font-weight: 700;
            backdrop-filter: blur(8px);
            text-transform: uppercase;
            letter-spacing: 0.08em;
            text-shadow: 0 1px 6px rgba(0, 0, 0, 0.35);
        }
        .qtp-cover-copy {
            position: relative;
            z-index: 2;
            max-width: min(820px, 100%);
            margin: 4.25rem 0 0;
        }
        .qtp-kicker {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            padding: 0.34rem 0;
            border-radius: 999px;
            color: #f7f2d5;
            font-size: 0.68rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.08em;
        }
        .qtp-cover h1 {
            margin: 0.55rem 0 0.65rem;
            font-size: clamp(2.4rem, 4.4vw, 4.15rem);
            line-height: 1;
            font-weight: 800;
            letter-spacing: -0.04em;
            text-shadow: 0 12px 26px rgba(0,0,0,0.18);
        }
        .qtp-cover p {
            margin: 0;
            font-size: 0.98rem;
            color: rgba(255,255,255,0.9);
            max-width: 580px;
        }
        .qtp-cover-meta {
            margin-top: 0.95rem;
            display: flex;
            flex-wrap: wrap;
            gap: 0.45rem;
        }
        .qtp-cover-meta span {
            padding: 0.46rem 0.72rem;
            border-radius: 12px;
            background: rgba(255,255,255,0.16);
            border: 1px solid rgba(255,255,255,0.12);
            font-size: 0.76rem;
            font-weight: 700;
            backdrop-filter: blur(6px);
        }
        .qtp-cover-cta {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            margin-top: 1rem;
            color: #fff;
            font-size: 0.84rem;
            font-weight: 700;
            text-decoration: none;
            border-bottom: 1px solid rgba(255,255,255,0.6);
            padding-bottom: 0.18rem;
        }
        .qtp-overview-hero {
            position: relative;
            z-index: 3;
            margin: -4rem auto 0;
            width: min(1280px, calc(100% - clamp(2rem, 6vw, 5rem)));
            display: grid;
            grid-template-columns: minmax(0, 1.8fr) minmax(260px, 0.82fr);
            border-radius: 24px;
            overflow: hidden;
            background: #fff;
            border: 0;
            box-shadow: var(--qtp-card-shadow);
            transition:
                box-shadow 0.35s var(--qtp-card-ease),
                transform 0.35s var(--qtp-card-ease);
        }
        .qtp-overview-hero:hover {
            box-shadow: var(--qtp-card-shadow-hover);
            transform: translateY(-3px);
        }
        .qtp-overview-card {
            padding: 1.15rem 1.35rem 1.25rem;
            background: #fff;
        }
        .qtp-overview-title {
            display: flex;
            align-items: center;
            gap: 0.55rem;
            margin-bottom: 0.9rem;
            color: var(--qtp-primary);
            font-size: 0.84rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.11em;
        }
        .qtp-overview-title i {
            color: var(--qtp-secondary);
        }
        .qtp-overview-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 1rem 1.15rem;
        }
        .qtp-overview-item span {
            display: block;
            margin-bottom: 0.2rem;
            color: var(--qtp-muted);
            font-size: 0.66rem;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            font-weight: 800;
        }
        .qtp-overview-item strong {
            display: block;
            color: var(--qtp-text);
            font-size: 0.92rem;
            line-height: 1.35;
            font-weight: 700;
        }
        .qtp-overview-price {
            position: relative;
            padding: 1.15rem 1.2rem 1.1rem;
            background:
                radial-gradient(circle at top right, rgba(255,255,255,0.16) 0%, rgba(255,255,255,0) 38%),
                linear-gradient(135deg, #1d4ed8 0%, #0ea5e9 100%);
            color: #fff;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }
        .qtp-overview-price::after {
            content: "";
            position: absolute;
            right: -42px;
            top: -30px;
            width: 180px;
            height: 180px;
            border-radius: 50%;
            background: rgba(255,255,255,0.08);
        }
        .qtp-overview-price > * {
            position: relative;
            z-index: 1;
        }
        .qtp-overview-price small {
            display: block;
            font-size: 0.72rem;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            font-weight: 800;
            opacity: 0.92;
        }
        .qtp-overview-price strong {
            display: block;
            margin-top: 0.3rem;
            font-size: 2.45rem;
            line-height: 1;
            letter-spacing: -0.04em;
        }
        .qtp-overview-price p {
            margin: 0.4rem 0 0;
            color: rgba(255,255,255,0.9);
            font-size: 0.78rem;
            line-height: 1.5;
        }
        .qtp-overview-price .qtp-price-note {
            margin-top: 0.55rem;
            font-size: 0.82rem;
            font-weight: 700;
        }
        .qtp-overview-contact {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            min-height: 44px;
            border-radius: 999px;
            background: #fff;
            color: var(--qtp-primary);
            text-decoration: none;
            font-size: 0.82rem;
            font-weight: 800;
        }
        .qtp-body-wrap {
            width: min(1280px, 100%);
            margin: 0 auto;
            padding: 1.5rem clamp(1.25rem, 4vw, 3.5rem) 2.25rem;
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }
        .qtp-section {
            background: transparent;
            border: 0;
            border-radius: 0;
            box-shadow: none;
            padding: 0.85rem 0 1.05rem;
        }
        .qtp-section h2 {
            margin: 0;
            color: var(--qtp-primary);
        }
        /* ===== Unified section headings (qtp-sh-*) ===== */
        .qtp-sh {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin: 0 0 1.35rem;
            padding: 0 0 1.05rem;
            border-bottom: 1px solid rgba(20, 45, 78, 0.06);
        }
        .qtp-sh-icon {
            width: 52px;
            height: 52px;
            border-radius: 16px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            font-size: 1.15rem;
            color: #fff;
            box-shadow:
                0 1px 2px rgba(20, 45, 78, 0.06),
                0 10px 22px rgba(37, 99, 235, 0.16);
            position: relative;
        }
        .qtp-sh-icon::after {
            content: "";
            position: absolute;
            inset: 0;
            border-radius: inherit;
            background: linear-gradient(145deg, rgba(255,255,255,0.28), rgba(255,255,255,0));
            pointer-events: none;
        }
        .qtp-sh-icon--sky {
            background: linear-gradient(145deg, #38bdf8 0%, #0284c7 100%);
            box-shadow: 0 1px 2px rgba(2,132,199,0.08), 0 12px 24px rgba(2,132,199,0.22);
        }
        .qtp-sh-icon--indigo {
            background: linear-gradient(145deg, #6366f1 0%, #2563eb 100%);
            box-shadow: 0 1px 2px rgba(37,99,235,0.08), 0 12px 24px rgba(37,99,235,0.22);
        }
        .qtp-sh-icon--teal {
            background: linear-gradient(145deg, #2dd4bf 0%, #0d9488 100%);
            box-shadow: 0 1px 2px rgba(13,148,136,0.08), 0 12px 24px rgba(13,148,136,0.2);
        }
        .qtp-sh-icon--amber {
            background: linear-gradient(145deg, #fbbf24 0%, #d97706 100%);
            box-shadow: 0 1px 2px rgba(217,119,6,0.08), 0 12px 24px rgba(217,119,6,0.2);
        }
        .qtp-sh-icon--navy {
            background: linear-gradient(145deg, #1e3a5f 0%, #142d4e 100%);
            box-shadow: 0 1px 2px rgba(20,45,78,0.1), 0 12px 24px rgba(20,45,78,0.22);
        }
        .qtp-sh-copy {
            min-width: 0;
            display: flex;
            flex-direction: column;
            gap: 0.28rem;
        }
        .qtp-sh-eyebrow {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            margin: 0;
            color: #d97706;
            font-size: 0.7rem;
            font-weight: 800;
            letter-spacing: 0.16em;
            text-transform: uppercase;
            line-height: 1.2;
        }
        .qtp-sh-eyebrow::before {
            content: "";
            width: 18px;
            height: 2px;
            border-radius: 999px;
            background: linear-gradient(90deg, #f59e0b, rgba(245,158,11,0.15));
            flex-shrink: 0;
        }
        .qtp-sh-title {
            margin: 0;
            color: var(--qtp-primary);
            font-size: clamp(1.55rem, 2.5vw, 1.95rem);
            line-height: 1.15;
            font-weight: 800;
            letter-spacing: -0.035em;
        }
        .qtp-sh-sub {
            margin: 0.1rem 0 0;
            color: var(--qtp-muted);
            font-size: 1rem;
            line-height: 1.45;
            font-weight: 500;
            max-width: 42rem;
        }
        @media (max-width: 767.98px) {
            .qtp-sh {
                gap: 0.85rem;
                margin-bottom: 1.1rem;
                padding-bottom: 0.9rem;
            }
            .qtp-sh-icon {
                width: 44px;
                height: 44px;
                border-radius: 14px;
                font-size: 1rem;
            }
            .qtp-sh-eyebrow {
                font-size: 0.64rem;
                letter-spacing: 0.14em;
            }
            .qtp-sh-title {
                font-size: 1.42rem;
            }
            .qtp-sh-sub {
                font-size: 0.92rem;
            }
        }
        .qtp-jumpnav {
            display: flex;
            align-items: center;
            justify-content: center;
            flex-wrap: wrap;
            gap: 0.35rem 1.15rem;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
            scrollbar-width: thin;
            margin: 0.35rem 0 0.15rem;
            padding: 0.7rem 0;
            border-radius: 0;
            background: transparent;
            border: 0;
            box-shadow: none;
        }
        .qtp-jumpnav a {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            flex: 0 0 auto;
            padding: 0.35rem 0.15rem;
            border-radius: 10px;
            color: #64748b;
            text-decoration: none;
            font-size: 0.78rem;
            font-weight: 600;
            white-space: nowrap;
            transition: background 0.2s ease, color 0.2s ease;
        }
        .qtp-jumpnav a i {
            font-size: 0.78rem;
            opacity: 0.9;
        }
        .qtp-jumpnav a:hover {
            background: #fff;
            color: var(--qtp-secondary);
            text-decoration: none;
        }
        .qtp-services-block {
            padding: 0.35rem 0 0.55rem;
            background: transparent;
            border: 0;
            box-shadow: none;
        }
        .qtp-services-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 0.95rem;
            max-width: 560px;
        }
        .qtp-service-box {
            position: relative;
            min-height: 108px;
            padding: 1rem 0.75rem 0.85rem;
            border-radius: var(--qtp-card-radius);
            border: 0;
            background: #fff;
            box-shadow: var(--qtp-card-shadow);
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            text-align: center;
            gap: 0.7rem;
            transition:
                box-shadow 0.35s var(--qtp-card-ease),
                transform 0.35s var(--qtp-card-ease);
        }
        .qtp-service-box:hover {
            box-shadow: var(--qtp-card-shadow-hover);
            transform: translateY(-3px);
        }
        .qtp-service-icon {
            position: relative;
            width: 52px;
            height: 52px;
            border-radius: 14px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: #e8f4fc;
            overflow: visible;
        }
        .qtp-service-icon img {
            width: 28px;
            height: 28px;
            object-fit: contain;
            display: block;
        }
        .qtp-service-icon::after {
            content: "\f00c";
            font-family: "Font Awesome 5 Free";
            font-weight: 900;
            position: absolute;
            top: -5px;
            right: -5px;
            width: 16px;
            height: 16px;
            border-radius: 50%;
            background: #10b981;
            color: #fff;
            font-size: 0.48rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 0 0 2px #fff;
            line-height: 1;
        }
        .qtp-service-box > span:last-child {
            font-size: 0.84rem;
            font-weight: 800;
            color: var(--qtp-primary);
            letter-spacing: -0.01em;
        }
        @media (max-width: 767.98px) {
            .qtp-services-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                max-width: none;
            }
        }
        @media print {
            .qtp-jumpnav {
                display: none !important;
            }
        }
        .qtp-section-tag {
            padding: 0.38rem 0.7rem;
            border-radius: 999px;
            background: #eef4ff;
            color: var(--qtp-secondary);
            font-size: 0.74rem;
            font-weight: 700;
        }
        /* ===== Your Hotels (qtp-stay-*) ===== */
        .qtp-stay-list {
            display: flex;
            flex-direction: column;
            gap: 1.1rem;
        }
        .qtp-stay-card {
            display: grid;
            grid-template-columns: minmax(240px, 1.05fr) minmax(0, 1.2fr);
            border-radius: 22px;
            overflow: hidden;
            background: #fff;
            border: 0;
            box-shadow: var(--qtp-card-shadow);
            transition:
                box-shadow 0.35s var(--qtp-card-ease),
                transform 0.35s var(--qtp-card-ease);
        }
        .qtp-stay-card:hover {
            box-shadow: var(--qtp-card-shadow-hover);
            transform: translateY(-3px);
        }
        .qtp-stay-media {
            position: relative;
            min-height: 260px;
            background: #0c1522;
        }
        .qtp-stay-media img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
            position: absolute;
            inset: 0;
        }
        .qtp-stay-media::after {
            content: "";
            position: absolute;
            inset: 0;
            background: linear-gradient(180deg, rgba(12,21,34,0.08) 20%, rgba(12,21,34,0.78) 100%);
            z-index: 1;
        }
        .qtp-stay-nights {
            position: absolute;
            top: 1rem;
            left: 1rem;
            z-index: 2;
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            padding: 0.38rem 0.7rem;
            border-radius: 10px;
            background: #ea580c;
            color: #fff;
            font-size: 0.74rem;
            font-weight: 800;
            box-shadow: 0 8px 18px rgba(234, 88, 12, 0.28);
        }
        .qtp-stay-caption {
            position: absolute;
            left: 1rem;
            right: 1rem;
            bottom: 1rem;
            z-index: 2;
            color: #fff;
        }
        .qtp-stay-stars {
            display: flex;
            gap: 0.18rem;
            margin-bottom: 0.35rem;
            color: #fbbf24;
            font-size: 0.78rem;
        }
        .qtp-stay-caption h3 {
            margin: 0;
            font-size: 1.35rem;
            font-weight: 800;
            letter-spacing: -0.02em;
            line-height: 1.15;
        }
        .qtp-stay-caption p {
            margin: 0.35rem 0 0;
            font-size: 0.84rem;
            color: rgba(255,255,255,0.9);
            font-weight: 600;
        }
        .qtp-stay-body {
            padding: 1.25rem 1.3rem 1.3rem;
            display: flex;
            flex-direction: column;
            gap: 1rem;
            justify-content: center;
        }
        .qtp-stay-review {
            display: flex;
            align-items: center;
            gap: 0.55rem;
            color: #38bdf8;
            font-size: 0.9rem;
            font-weight: 700;
        }
        .qtp-stay-score {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 2.2rem;
            padding: 0.22rem 0.5rem;
            border-radius: 8px;
            background: #ea580c;
            color: #fff;
            font-size: 0.8rem;
            font-weight: 800;
        }
        .qtp-stay-meta {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0.75rem;
        }
        .qtp-stay-chip {
            display: flex;
            align-items: center;
            gap: 0.65rem;
            padding: 0.8rem 0.85rem;
            border-radius: 14px;
            background: #eef7fc;
            border: 0;
            box-shadow:
                0 1px 2px rgba(2, 132, 199, 0.05),
                0 6px 14px rgba(2, 132, 199, 0.06);
        }
        .qtp-stay-chip i {
            width: 34px;
            height: 34px;
            border-radius: 10px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: #fff;
            color: #0284c7;
            font-size: 0.9rem;
            flex-shrink: 0;
            box-shadow: 0 4px 12px rgba(2, 132, 199, 0.12);
        }
        .qtp-stay-chip span {
            display: block;
            font-size: 0.66rem;
            font-weight: 800;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: #64748b;
        }
        .qtp-stay-chip strong {
            display: block;
            margin-top: 0.12rem;
            font-size: 0.9rem;
            color: var(--qtp-primary);
            font-weight: 800;
        }
        .qtp-stay-dates {
            display: grid;
            grid-template-columns: 1fr auto 1fr;
            gap: 0.7rem;
            align-items: center;
            padding: 0.95rem 1rem;
            border-radius: 16px;
            background: #fff7ed;
            border: 1.5px dashed #fdba74;
        }
        .qtp-stay-dates small {
            display: block;
            font-size: 0.66rem;
            font-weight: 800;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: #ea580c;
            margin-bottom: 0.2rem;
        }
        .qtp-stay-dates strong {
            display: block;
            font-size: 0.96rem;
            color: var(--qtp-primary);
            font-weight: 800;
        }
        .qtp-stay-dates span {
            display: block;
            margin-top: 0.12rem;
            font-size: 0.78rem;
            color: #64748b;
            font-weight: 600;
        }
        .qtp-stay-dates-end {
            text-align: right;
        }
        .qtp-stay-duration {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 0.35rem;
            min-width: 5.5rem;
        }
        .qtp-stay-duration::before,
        .qtp-stay-duration::after {
            content: "";
            width: 100%;
            height: 1px;
            background: repeating-linear-gradient(to right, #fb923c 0 5px, transparent 5px 9px);
        }
        .qtp-stay-duration b {
            padding: 0.28rem 0.65rem;
            border-radius: 999px;
            background: #ea580c;
            color: #fff;
            font-size: 0.72rem;
            font-weight: 800;
            white-space: nowrap;
        }
        /* ===== Flight Details (qtp-air-*) ===== */
        .qtp-air-list {
            display: flex;
            flex-direction: column;
            gap: 1.35rem;
        }
        .qtp-air-group-label {
            display: flex;
            align-items: center;
            gap: 0.55rem;
            margin-bottom: 0.7rem;
            flex-wrap: wrap;
        }
        .qtp-air-group-label > i {
            width: 30px;
            height: 30px;
            border-radius: 9px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.78rem;
            color: #fff;
            flex-shrink: 0;
        }
        .qtp-air-group-label.is-out > i { background: #2563eb; }
        .qtp-air-group-label.is-ret > i { background: #059669; }
        .qtp-air-group-label strong {
            font-size: 0.98rem;
            font-weight: 800;
        }
        .qtp-air-group-label.is-out strong { color: #2563eb; }
        .qtp-air-group-label.is-ret strong { color: #059669; }
        .qtp-air-group-label .qtp-air-sep {
            width: 1px;
            height: 14px;
            background: #cbd5e1;
            display: inline-block;
        }
        .qtp-air-group-label span {
            color: #94a3b8;
            font-size: 0.84rem;
            font-weight: 600;
        }
        .qtp-air-card {
            background: #fff;
            border: 0;
            border-radius: 20px;
            padding: 1.15rem 1.25rem 1.05rem;
            box-shadow: var(--qtp-card-shadow);
            transition:
                box-shadow 0.35s var(--qtp-card-ease),
                transform 0.35s var(--qtp-card-ease);
        }
        .qtp-air-card:hover {
            box-shadow: var(--qtp-card-shadow-hover);
            transform: translateY(-3px);
        }
        .qtp-air-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.8rem;
            flex-wrap: wrap;
            margin-bottom: 1.15rem;
        }
        .qtp-air-airline {
            display: inline-flex;
            align-items: center;
            gap: 0.6rem;
            flex-wrap: wrap;
        }
        .qtp-air-seg {
            display: inline-flex;
            align-items: center;
            padding: 0.32rem 0.72rem;
            border-radius: 999px;
            background: #2563eb;
            color: #fff;
            font-size: 0.7rem;
            font-weight: 800;
            letter-spacing: 0.02em;
        }
        .qtp-air-airline strong {
            color: var(--qtp-primary);
            font-size: 0.98rem;
            font-weight: 800;
        }
        .qtp-air-class {
            display: inline-flex;
            align-items: center;
            gap: 0.38rem;
            padding: 0.34rem 0.78rem;
            border-radius: 999px;
            background: #e8f3ff;
            color: #1d4ed8;
            font-size: 0.74rem;
            font-weight: 700;
        }
        .qtp-air-class i {
            font-size: 0.72rem;
        }
        .qtp-air-route {
            display: grid;
            grid-template-columns: 1fr minmax(140px, 1.15fr) 1fr;
            gap: 0.85rem;
            align-items: center;
        }
        .qtp-air-point strong {
            display: block;
            font-size: 1.9rem;
            line-height: 1;
            color: var(--qtp-primary);
            font-weight: 800;
            letter-spacing: -0.04em;
        }
        .qtp-air-point b {
            display: block;
            margin-top: 0.4rem;
            font-size: 1.08rem;
            color: var(--qtp-text);
            font-weight: 700;
        }
        .qtp-air-point span {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            margin-top: 0.3rem;
            font-size: 0.88rem;
            color: #94a3b8;
            font-weight: 600;
        }
        .qtp-air-point span i {
            font-size: 0.72rem;
            color: #94a3b8;
        }
        .qtp-air-point.is-end {
            text-align: right;
        }
        .qtp-air-point.is-end span {
            justify-content: flex-end;
        }
        .qtp-air-mid {
            text-align: center;
            padding: 0 0.35rem;
        }
        .qtp-air-line {
            position: relative;
            height: 2px;
            margin: 0.15rem 0 0.65rem;
            background: repeating-linear-gradient(to right, #93c5fd 0 7px, transparent 7px 13px);
        }
        .qtp-air-line i {
            position: absolute;
            left: 50%;
            top: 50%;
            translate: -50% -50%;
            width: 32px;
            height: 32px;
            border-radius: 50%;
            background: #2563eb;
            color: #fff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.72rem;
            border: 0;
            box-shadow: 0 6px 14px rgba(37, 99, 235, 0.28);
        }
        .qtp-air-duration {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            color: #64748b;
            font-size: 0.8rem;
            font-weight: 700;
        }
        .qtp-air-bags {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 0.55rem;
            margin-top: 1.15rem;
            padding: 0.75rem 0.85rem;
            border-radius: 14px;
            background: #f3f6fa;
            color: var(--qtp-primary);
            font-size: 0.84rem;
            font-weight: 800;
        }
        .qtp-air-bags > i {
            color: #2563eb;
        }
        .qtp-air-bag-chip {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            padding: 0.34rem 0.72rem;
            border-radius: 999px;
            background: #fff;
            border: 1px solid #bfdbfe;
            color: #1e40af;
            font-size: 0.74rem;
            font-weight: 700;
            font-style: normal;
        }
        .qtp-air-bag-chip i {
            color: #2563eb;
            font-size: 0.72rem;
        }
        @media (max-width: 860px) {
            .qtp-stay-card {
                grid-template-columns: 1fr;
            }
            .qtp-stay-media {
                min-height: 220px;
            }
            .qtp-air-route {
                grid-template-columns: 1fr;
                gap: 0.85rem;
            }
            .qtp-air-point.is-end {
                text-align: left;
            }
            .qtp-air-point.is-end span {
                justify-content: flex-start;
            }
            .qtp-air-mid {
                order: 2;
            }
        }
        /* ===== Transportation (qtp-ride-*) ===== */
        .qtp-ride-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(320px, 420px));
            gap: 1.25rem;
        }
        .qtp-ride-card {
            background: #fff;
            border: 0;
            border-radius: 24px;
            padding: 1.85rem 1.6rem 1.55rem;
            box-shadow: var(--qtp-card-shadow);
            text-align: center;
            transition:
                box-shadow 0.35s var(--qtp-card-ease),
                transform 0.35s var(--qtp-card-ease);
        }
        .qtp-ride-card:hover {
            box-shadow: var(--qtp-card-shadow-hover);
            transform: translateY(-3px);
        }
        .qtp-ride-media {
            width: 100%;
            height: 210px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 1.15rem;
        }
        .qtp-ride-media img {
            max-width: 100%;
            max-height: 200px;
            width: auto;
            object-fit: contain;
            display: block;
        }
        .qtp-ride-card h3 {
            margin: 0 0 0.85rem;
            color: var(--qtp-primary);
            font-size: 1.28rem;
            font-weight: 800;
            letter-spacing: -0.02em;
        }
        .qtp-ride-tags {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 0.55rem;
            margin-bottom: 1rem;
        }
        .qtp-ride-tags span {
            display: inline-flex;
            align-items: center;
            padding: 0.4rem 0.85rem;
            border-radius: 999px;
            background: #eef3f8;
            color: #64748b;
            font-size: 0.82rem;
            font-weight: 600;
        }
        .qtp-ride-tags strong {
            color: var(--qtp-primary);
            font-weight: 800;
            margin-left: 0.2rem;
        }
        .qtp-ride-note {
            margin: 0;
            color: #94a3b8;
            font-size: 0.86rem;
            line-height: 1.5;
            font-weight: 500;
        }
        .qtp-flights {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 0.9rem;
        }
        .qtp-flight-card {
            border: 0;
            border-radius: var(--qtp-card-radius);
            padding: 1rem;
            background: #fff;
            box-shadow: var(--qtp-card-shadow);
        }
        .qtp-flight-top {
            display: flex;
            justify-content: space-between;
            gap: 0.8rem;
            margin-bottom: 0.85rem;
        }
        .qtp-flight-top strong { font-size: 0.95rem; color: var(--qtp-primary); }
        .qtp-flight-top span { font-size: 0.8rem; color: var(--qtp-muted); }
        .qtp-flight-route {
            display: grid;
            grid-template-columns: 1fr auto 1fr;
            gap: 0.6rem;
            align-items: center;
        }
        .qtp-flight-node strong {
            display: block;
            font-size: 1rem;
            color: var(--qtp-text);
        }
        .qtp-flight-node span {
            display: block;
            font-size: 0.78rem;
            color: var(--qtp-muted);
        }
        .qtp-flight-arrow {
            color: var(--qtp-secondary);
            font-size: 1rem;
            font-weight: 800;
        }
        .qtp-flight-layover {
            margin-top: 0.8rem;
            padding-top: 0.8rem;
            border-top: 1px dashed #dbe4ee;
            font-size: 0.78rem;
            color: var(--qtp-muted);
        }
        .qtp-hotel-options {
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }
        .qtp-option-card {
            border: 0;
            border-radius: 0;
            overflow: hidden;
            background: transparent;
        }
        .qtp-option-head {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 1rem;
            padding: 0.9rem 1rem;
            background: #f9fbfe;
            border-bottom: 1px solid #e7eef6;
        }
        .qtp-option-head strong {
            color: var(--qtp-primary);
            font-size: 0.96rem;
        }
        .qtp-option-head span {
            color: var(--qtp-muted);
            font-size: 0.8rem;
            font-weight: 700;
        }
        .qtp-hotel-grid {
            padding: 1rem;
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
            gap: 0.9rem;
        }
        .qtp-hotel-card {
            border: 0;
            border-radius: 0;
            overflow: hidden;
            background: transparent;
        }
        .qtp-hotel-card img {
            width: 100%;
            height: 180px;
            object-fit: cover;
            display: block;
        }
        .qtp-hotel-body {
            padding: 0.9rem;
        }
        .qtp-hotel-body h4 {
            margin: 0 0 0.3rem;
            font-size: 1rem;
            color: var(--qtp-primary);
            font-weight: 800;
        }
        .qtp-hotel-city {
            color: var(--qtp-muted);
            font-size: 0.82rem;
            margin-bottom: 0.7rem;
        }
        .qtp-hotel-meta {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0.55rem;
        }
        .qtp-hotel-meta div {
            padding: 0.55rem 0.6rem;
            border-radius: 12px;
            background: #f8fafc;
            border: 1px solid #e8eef5;
        }
        .qtp-hotel-meta span {
            display: block;
            font-size: 0.68rem;
            color: var(--qtp-muted);
            text-transform: uppercase;
            letter-spacing: 0.05em;
            font-weight: 700;
            margin-bottom: 0.16rem;
        }
        .qtp-hotel-meta strong {
            display: block;
            font-size: 0.84rem;
            color: var(--qtp-text);
        }
        /* ===== Isolated glowing itinerary (qt-itinerary-*) ===== */
        .qt-itinerary-wrapper {
            --qt-itinerary-bg: #f4f7fb;
            --qt-itinerary-card: #ffffff;
            --qt-itinerary-card-hover: #ffffff;
            --qt-itinerary-card-border: rgba(20, 45, 78, 0.12);
            --qt-itinerary-text: #1e293b;
            --qt-itinerary-text-muted: #64748b;
            --qt-itinerary-glow-warm: #d4a853;
            --qt-itinerary-glow-cool: #2563eb;
            --qt-itinerary-glow-soft: rgba(37, 99, 235, 0.28);
            --qt-itinerary-accent: #0d9488;
            --qt-itinerary-primary: #142d4e;
            --qt-itinerary-line-width: 2px;
            --qt-itinerary-dot-size: 14px;
            --qt-itinerary-rail-gap: 2.75rem;
            --qt-itinerary-card-radius: 18px;
            --qt-itinerary-ease-out: cubic-bezier(0.22, 1, 0.36, 1);
            --qt-itinerary-pulse-speed: 6s;
            width: 100%;
            margin: 0;
            padding: 0.25rem 0 0.15rem;
            color: var(--qt-itinerary-text);
            background: transparent;
            border: 0;
            border-radius: 0;
            box-sizing: border-box;
        }
        .qt-itinerary-wrapper *,
        .qt-itinerary-wrapper *::before,
        .qt-itinerary-wrapper *::after {
            box-sizing: border-box;
        }
        .qt-itinerary-wrapper ol.qt-itinerary-timeline,
        .qt-itinerary-wrapper ul.qt-itinerary-meta {
            list-style: none;
            margin: 0;
            padding: 0;
        }
        .qt-itinerary-timeline {
            position: relative;
            display: grid;
            gap: 1.65rem;
        }
        .qt-itinerary-timeline::before {
            content: "";
            position: absolute;
            top: 0;
            bottom: 0;
            left: 50%;
            width: var(--qt-itinerary-line-width);
            translate: -50% 0;
            background: linear-gradient(
                to bottom,
                transparent,
                var(--qt-itinerary-glow-cool) 8%,
                var(--qt-itinerary-glow-warm) 92%,
                transparent
            );
            box-shadow: 0 0 12px rgba(37, 99, 235, 0.45);
            opacity: 0.85;
        }
        .qt-itinerary-timeline::after {
            content: "";
            position: absolute;
            top: 0;
            left: 50%;
            width: 6px;
            height: 7rem;
            translate: -50% 0;
            border-radius: 999px;
            background: linear-gradient(to bottom, transparent, #fff, transparent);
            filter: blur(1px);
            box-shadow: 0 0 18px rgba(212, 168, 83, 0.65);
            animation: qt-itinerary-pulse-travel var(--qt-itinerary-pulse-speed) linear infinite;
            z-index: 1;
            pointer-events: none;
        }
        @keyframes qt-itinerary-pulse-travel {
            from { top: 0; opacity: 0; }
            10% { opacity: 1; }
            90% { opacity: 1; }
            to { top: calc(100% - 7rem); opacity: 0; }
        }
        .qt-itinerary-day {
            position: relative;
            display: grid;
            grid-template-columns: 1fr 1fr;
            column-gap: calc(var(--qt-itinerary-rail-gap) * 2);
        }
        .qt-itinerary-card {
            grid-column: 1;
            text-align: right;
            position: relative;
            padding: 0;
            border-radius: var(--qt-itinerary-card-radius);
            background: var(--qt-itinerary-card);
            border: 0;
            box-shadow: var(--qtp-card-shadow);
            overflow: hidden;
            transition:
                background 0.35s var(--qt-itinerary-ease-out),
                box-shadow 0.35s var(--qt-itinerary-ease-out),
                translate 0.35s var(--qt-itinerary-ease-out);
        }
        .qt-itinerary-day:nth-child(even) .qt-itinerary-card {
            grid-column: 2;
            text-align: left;
        }
        .qt-itinerary-day::before {
            content: "";
            position: absolute;
            top: 1.6rem;
            left: 50%;
            width: var(--qt-itinerary-dot-size);
            height: var(--qt-itinerary-dot-size);
            translate: -50% 0;
            border-radius: 50%;
            background: #fff;
            border: 2px solid var(--qt-itinerary-glow-cool);
            box-shadow: 0 0 0 5px rgba(37, 99, 235, 0.12), 0 0 16px rgba(37, 99, 235, 0.45);
            z-index: 2;
            transition:
                background 0.35s var(--qt-itinerary-ease-out),
                border-color 0.35s var(--qt-itinerary-ease-out),
                box-shadow 0.35s var(--qt-itinerary-ease-out),
                scale 0.35s var(--qt-itinerary-ease-out);
        }
        .qt-itinerary-day:hover::before {
            background: var(--qt-itinerary-glow-warm);
            border-color: var(--qt-itinerary-glow-warm);
            box-shadow: 0 0 0 7px rgba(212, 168, 83, 0.18), 0 0 26px rgba(212, 168, 83, 0.55);
            scale: 1.25;
        }
        .qt-itinerary-day:hover .qt-itinerary-card {
            box-shadow: var(--qtp-card-shadow-hover);
            translate: 0 -3px;
        }
        .qt-itinerary-card::after {
            content: "";
            position: absolute;
            top: 1.95rem;
            right: calc(var(--qt-itinerary-rail-gap) * -1);
            width: calc(var(--qt-itinerary-rail-gap) - 0.6rem);
            height: 1px;
            background: linear-gradient(to left, var(--qt-itinerary-glow-cool), transparent);
            opacity: 0.7;
        }
        .qt-itinerary-day:nth-child(even) .qt-itinerary-card::after {
            right: auto;
            left: calc(var(--qt-itinerary-rail-gap) * -1);
            background: linear-gradient(to right, var(--qt-itinerary-glow-cool), transparent);
        }
        .qt-itinerary-media {
            width: 100%;
            height: 148px;
            object-fit: cover;
            display: block;
        }
        .qt-itinerary-body {
            padding: 1rem 1.15rem 1.1rem;
        }
        .qt-itinerary-day-label {
            display: inline-block;
            font-size: 0.72rem;
            font-weight: 800;
            letter-spacing: 0.14em;
            text-transform: uppercase;
            color: var(--qt-itinerary-glow-warm);
        }
        .qt-itinerary-title {
            margin: 0.35rem 0 0;
            font-size: 1.22rem;
            font-weight: 800;
            line-height: 1.3;
            color: var(--qt-itinerary-primary);
        }
        .qt-itinerary-text {
            margin: 0.45rem 0 0;
            font-size: 0.95rem;
            line-height: 1.65;
            color: var(--qt-itinerary-text-muted);
        }
        .qt-itinerary-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 0.4rem;
            margin-top: 0.85rem;
        }
        .qt-itinerary-day:nth-child(odd) .qt-itinerary-meta {
            justify-content: flex-end;
        }
        .qt-itinerary-meta li {
            padding: 0.28rem 0.62rem;
            font-size: 0.7rem;
            font-weight: 700;
            border-radius: 999px;
            background: rgba(37, 99, 235, 0.08);
            color: var(--qt-itinerary-glow-cool);
            border: 0;
            box-shadow: 0 4px 10px rgba(37, 99, 235, 0.08);
        }
        .qt-itinerary-meta li.is-overnight {
            background: rgba(13, 148, 136, 0.1);
            color: var(--qt-itinerary-accent);
            box-shadow: 0 4px 10px rgba(13, 148, 136, 0.1);
        }
        .qt-itinerary-day.is-final::before {
            background: var(--qt-itinerary-glow-warm);
            border-color: var(--qt-itinerary-glow-warm);
            box-shadow: 0 0 0 7px rgba(212, 168, 83, 0.2), 0 0 30px rgba(212, 168, 83, 0.55);
            animation: qt-itinerary-beacon 2.4s ease-in-out infinite;
        }
        .qt-itinerary-day.is-final .qt-itinerary-card {
            background: linear-gradient(135deg, rgba(212, 168, 83, 0.1), rgba(37, 99, 235, 0.04));
            box-shadow: var(--qtp-card-shadow);
        }
        .qt-itinerary-badge {
            display: inline-block;
            margin-left: 0.45rem;
            padding: 0.12rem 0.5rem;
            font-size: 0.62rem;
            font-weight: 800;
            letter-spacing: 0.1em;
            text-transform: uppercase;
            border-radius: 999px;
            color: #fff;
            background: var(--qt-itinerary-glow-warm);
            vertical-align: 0.12em;
        }
        @keyframes qt-itinerary-beacon {
            50% {
                box-shadow: 0 0 0 12px rgba(212, 168, 83, 0.06), 0 0 36px rgba(212, 168, 83, 0.55);
            }
        }
        @media (prefers-reduced-motion: no-preference) {
            @supports (animation-timeline: view()) {
                .qt-itinerary-wrapper .qt-itinerary-card {
                    animation: qt-itinerary-reveal linear both;
                    animation-timeline: view();
                    animation-range: entry 0% cover 25%;
                }
            }
        }
        @keyframes qt-itinerary-reveal {
            from {
                opacity: 0;
                translate: 0 32px;
            }
        }
        @media (prefers-reduced-motion: reduce) {
            .qt-itinerary-wrapper .qt-itinerary-timeline::after {
                display: none;
            }
            .qt-itinerary-wrapper .qt-itinerary-day.is-final::before {
                animation: none;
            }
            .qt-itinerary-wrapper .qt-itinerary-day::before,
            .qt-itinerary-wrapper .qt-itinerary-card {
                transition: none;
            }
        }
        @media (max-width: 720px) {
            .qt-itinerary-wrapper {
                --qt-itinerary-rail-gap: 1.5rem;
                padding: 0.15rem 0;
            }
            .qt-itinerary-wrapper .qt-itinerary-timeline::before,
            .qt-itinerary-wrapper .qt-itinerary-timeline::after,
            .qt-itinerary-wrapper .qt-itinerary-day::before {
                left: 0.75rem;
            }
            .qt-itinerary-wrapper .qt-itinerary-day {
                grid-template-columns: 1fr;
                padding-left: calc(0.75rem + var(--qt-itinerary-rail-gap));
            }
            .qt-itinerary-wrapper .qt-itinerary-card,
            .qt-itinerary-wrapper .qt-itinerary-day:nth-child(even) .qt-itinerary-card {
                grid-column: 1;
                text-align: left;
            }
            .qt-itinerary-wrapper .qt-itinerary-day:nth-child(odd) .qt-itinerary-meta {
                justify-content: flex-start;
            }
            .qt-itinerary-wrapper .qt-itinerary-card::after,
            .qt-itinerary-wrapper .qt-itinerary-day:nth-child(even) .qt-itinerary-card::after {
                right: auto;
                left: calc(var(--qt-itinerary-rail-gap) * -1);
                width: calc(var(--qt-itinerary-rail-gap) - 0.5rem);
                background: linear-gradient(to right, var(--qt-itinerary-glow-cool), transparent);
            }
        }
        @media print {
            .qt-itinerary-wrapper {
                background: transparent !important;
                border: 0 !important;
                box-shadow: none !important;
                break-inside: avoid;
            }
            .qt-itinerary-wrapper .qt-itinerary-timeline::after,
            .qt-itinerary-wrapper .qt-itinerary-card::after {
                display: none !important;
                animation: none !important;
            }
            .qt-itinerary-wrapper .qt-itinerary-day::before,
            .qt-itinerary-wrapper .qt-itinerary-day.is-final::before {
                animation: none !important;
                box-shadow: none !important;
            }
            .qt-itinerary-wrapper .qt-itinerary-card {
                opacity: 1 !important;
                translate: none !important;
                animation: none !important;
                transition: none !important;
                box-shadow: none !important;
                break-inside: avoid;
            }
            .qt-itinerary-wrapper .qt-itinerary-media {
                max-height: 120px;
            }
        }
        .qtp-list-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 1rem;
        }
        .qtp-list-card {
            border: 0;
            border-radius: var(--qtp-card-radius);
            padding: 1rem;
            background: #fff;
            box-shadow: var(--qtp-card-shadow);
            transition:
                box-shadow 0.35s var(--qtp-card-ease),
                transform 0.35s var(--qtp-card-ease);
        }
        .qtp-list-card:hover {
            box-shadow: var(--qtp-card-shadow-hover);
            transform: translateY(-3px);
        }
        .qtp-list-card h3 {
            margin: 0 0 0.7rem;
            color: var(--qtp-primary);
            font-size: 1rem;
            font-weight: 800;
        }
        /* ===== Policies accordion (qtp-pol-*) ===== */
        .qtp-pol-list {
            display: flex;
            flex-direction: column;
            gap: 0.9rem;
        }
        .qtp-pol-item {
            background: #fff;
            border: 0;
            border-radius: 18px;
            overflow: hidden;
            box-shadow: var(--qtp-card-shadow);
            transition:
                box-shadow 0.35s var(--qtp-card-ease),
                transform 0.35s var(--qtp-card-ease);
        }
        .qtp-pol-item:hover {
            box-shadow: var(--qtp-card-shadow-hover);
        }
        .qtp-pol-item.is-open {
            box-shadow: var(--qtp-card-shadow-hover);
        }
        .qtp-pol-trigger {
            width: 100%;
            display: flex;
            align-items: center;
            gap: 0.9rem;
            padding: 1.05rem 1.15rem;
            border: 0;
            outline: none;
            box-shadow: none;
            background: #fff;
            text-align: left;
            cursor: pointer;
            color: var(--qtp-primary);
            font-family: inherit;
            -webkit-tap-highlight-color: transparent;
            transition: background 0.3s var(--qtp-card-ease);
        }
        .qtp-pol-trigger:focus,
        .qtp-pol-trigger:active {
            outline: none;
            border: 0;
            box-shadow: none;
        }
        .qtp-pol-trigger:focus-visible {
            outline: none;
            box-shadow: inset 0 0 0 3px rgba(37, 99, 235, 0.28);
        }
        .qtp-pol-item.is-open .qtp-pol-trigger {
            background: linear-gradient(180deg, #f5f9ff 0%, #eef5ff 100%);
        }
        .qtp-pol-ico {
            width: 42px;
            height: 42px;
            border-radius: 12px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            font-size: 1.05rem;
            box-shadow: 0 4px 12px rgba(20, 45, 78, 0.06);
        }
        .qtp-pol-ico--in {
            background: #e7f8ef;
            color: #15803d;
        }
        .qtp-pol-ico--ex {
            background: #fdeceb;
            color: #dc2626;
        }
        .qtp-pol-ico--pay {
            background: #fff4df;
            color: #d97706;
        }
        .qtp-pol-ico--can {
            background: #fde8ea;
            color: #be123c;
        }
        .qtp-pol-label {
            flex: 1;
            min-width: 0;
            font-size: 1.1rem;
            font-weight: 800;
            letter-spacing: -0.025em;
            color: var(--qtp-primary);
            font-family: var(--qtp-font-display);
        }
        .qtp-pol-chevron {
            width: 32px;
            height: 32px;
            border-radius: 999px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            color: #94a3b8;
            background: #f1f5f9;
            font-size: 0.78rem;
            transition:
                transform 0.35s var(--qtp-card-ease),
                color 0.3s ease,
                background 0.3s ease;
            flex-shrink: 0;
        }
        .qtp-pol-item.is-open .qtp-pol-chevron {
            transform: rotate(180deg);
            color: #fff;
            background: var(--qtp-secondary);
        }
        .qtp-pol-panel {
            display: grid;
            grid-template-rows: 0fr;
            transition: grid-template-rows 0.38s var(--qtp-card-ease);
        }
        .qtp-pol-item.is-open .qtp-pol-panel {
            grid-template-rows: 1fr;
        }
        .qtp-pol-body {
            overflow: hidden;
            min-height: 0;
            padding: 0 1.15rem 0 1.15rem;
            color: var(--qtp-text);
            font-size: 0.98rem;
            line-height: 1.7;
            opacity: 0;
            transform: translateY(-4px);
            transition:
                opacity 0.28s ease,
                transform 0.28s ease,
                padding 0.38s var(--qtp-card-ease);
        }
        .qtp-pol-item.is-open .qtp-pol-body {
            padding: 0.15rem 1.15rem 1.2rem 1.15rem;
            opacity: 1;
            transform: translateY(0);
        }
        .qtp-pol-body ul {
            margin: 0;
            padding: 0.35rem 0 0 1.15rem;
            list-style: disc;
        }
        .qtp-pol-body li {
            padding: 0.38rem 0;
            color: #475569;
        }
        .qtp-pol-body li::marker {
            color: #94a3b8;
        }
        .qtp-pol-body strong {
            color: var(--qtp-primary);
            font-weight: 700;
        }
        @media (max-width: 767.98px) {
            .qtp-pol-trigger {
                padding: 0.95rem 1rem;
                gap: 0.75rem;
            }
            .qtp-pol-ico {
                width: 38px;
                height: 38px;
                border-radius: 11px;
            }
            .qtp-pol-label {
                font-size: 1.02rem;
            }
            .qtp-pol-body,
            .qtp-pol-item.is-open .qtp-pol-body {
                padding-left: 1rem;
                padding-right: 1rem;
            }
            .qtp-pol-body ul {
                padding-left: 1.05rem;
            }
        }
        @media (prefers-reduced-motion: reduce) {
            .qtp-pol-item,
            .qtp-pol-trigger,
            .qtp-pol-chevron,
            .qtp-pol-panel,
            .qtp-pol-body {
                transition: none !important;
            }
        }
        @media print {
            .qtp-pol-item {
                box-shadow: none !important;
                break-inside: avoid;
            }
            .qtp-pol-panel {
                grid-template-rows: 1fr !important;
            }
            .qtp-pol-body {
                opacity: 1 !important;
                transform: none !important;
                padding: 0.2rem 1rem 1rem !important;
                overflow: visible !important;
            }
            .qtp-pol-chevron {
                display: none !important;
            }
        }
        .qtp-rich ul {
            margin: 0;
            padding-left: 1.15rem;
        }
        .qtp-rich li {
            margin-bottom: 0.5rem;
            line-height: 1.65;
            color: var(--qtp-text);
        }
        .qtp-pricing-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
            gap: 1rem;
        }
        .qtp-price-card {
            border: 0;
            border-radius: var(--qtp-card-radius);
            overflow: hidden;
            background: #fff;
            box-shadow: var(--qtp-card-shadow);
            transition:
                box-shadow 0.35s var(--qtp-card-ease),
                transform 0.35s var(--qtp-card-ease);
        }
        .qtp-price-card:hover {
            box-shadow: var(--qtp-card-shadow-hover);
            transform: translateY(-3px);
        }
        .qtp-price-head {
            padding: 1rem;
            background: linear-gradient(135deg, var(--qtp-primary) 0%, var(--qtp-secondary) 100%);
            color: #fff;
        }
        .qtp-price-head strong {
            display: block;
            font-size: 1rem;
            font-weight: 800;
        }
        .qtp-price-head span {
            display: block;
            margin-top: 0.2rem;
            font-size: 0.8rem;
            opacity: 0.9;
        }
        .qtp-price-body {
            padding: 1rem;
        }
        .qtp-price-kv {
            display: flex;
            justify-content: space-between;
            gap: 0.6rem;
            padding: 0.45rem 0;
            border-bottom: 1px dashed #e2e8f0;
            font-size: 0.88rem;
            color: var(--qtp-text);
        }
        .qtp-price-kv:last-child { border-bottom: 0; }
        .qtp-grand {
            margin-top: 0.8rem;
            padding: 0.9rem;
            border-radius: 14px;
            background: #f8fbff;
            border: 0;
            box-shadow:
                0 1px 2px rgba(37, 99, 235, 0.04),
                0 8px 18px rgba(37, 99, 235, 0.06);
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 0.8rem;
        }
        .qtp-grand span {
            display: block;
            font-size: 0.74rem;
            color: var(--qtp-muted);
            text-transform: uppercase;
            letter-spacing: 0.06em;
            font-weight: 700;
        }
        .qtp-grand strong {
            display: block;
            font-size: 1.25rem;
            color: var(--qtp-primary);
            font-weight: 800;
        }
        /* ===== Follow / Contact / End bar (qtp-connect-*) ===== */
        .qtp-connect {
            display: flex;
            flex-direction: column;
            gap: 1.35rem;
            margin-top: 0.85rem;
            padding-bottom: 0.4rem;
        }
        .qtp-connect-social-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 0.95rem;
        }
        .qtp-connect-social-card {
            display: flex;
            align-items: center;
            gap: 0.85rem;
            padding: 1rem 1.1rem;
            border-radius: 18px;
            background: #fff;
            border: 0;
            box-shadow: var(--qtp-card-shadow);
            text-decoration: none;
            color: inherit;
            transition:
                box-shadow 0.35s var(--qtp-card-ease),
                transform 0.35s var(--qtp-card-ease);
        }
        .qtp-connect-social-card:hover {
            box-shadow: var(--qtp-card-shadow-hover);
            transform: translateY(-3px);
            text-decoration: none;
            color: inherit;
        }
        .qtp-connect-social-ico {
            width: 46px;
            height: 46px;
            border-radius: 14px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            font-size: 1.15rem;
            flex-shrink: 0;
        }
        .qtp-connect-social-ico.is-fb { background: #1877f2; }
        .qtp-connect-social-ico.is-ig {
            background: linear-gradient(135deg, #f58529 0%, #dd2a7b 45%, #8134af 75%, #515bd4 100%);
        }
        .qtp-connect-social-ico.is-x { background: #111827; }
        .qtp-connect-social-card small {
            display: block;
            color: #94a3b8;
            font-size: 0.78rem;
            font-weight: 600;
            margin-bottom: 0.12rem;
        }
        .qtp-connect-social-card strong {
            display: block;
            color: var(--qtp-primary);
            font-size: 0.98rem;
            font-weight: 800;
        }
        .qtp-connect-card {
            position: relative;
            overflow: hidden;
            border-radius: 28px;
            background: #fff;
            box-shadow: var(--qtp-card-shadow);
            padding: 1.55rem 1.55rem 1.45rem;
        }
        .qtp-connect-card::before {
            content: "";
            position: absolute;
            right: -8%;
            top: -20%;
            width: 48%;
            height: 140%;
            background:
                radial-gradient(circle at 30% 40%, rgba(56, 189, 248, 0.35), transparent 55%),
                linear-gradient(160deg, #2563eb 0%, #38bdf8 55%, #7dd3fc 100%);
            border-radius: 40% 60% 55% 45%;
            opacity: 0.95;
            pointer-events: none;
        }
        .qtp-connect-card-inner {
            position: relative;
            z-index: 1;
            display: grid;
            grid-template-columns: minmax(0, 1.35fr) minmax(180px, 0.7fr);
            gap: 1.2rem;
            align-items: stretch;
        }
        .qtp-connect-lead {
            margin: 0.35rem 0 1.05rem;
            color: #64748b;
            font-size: 0.95rem;
            line-height: 1.55;
            max-width: 36rem;
        }
        .qtp-connect-meta {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0.85rem 1.2rem;
            margin-bottom: 1.2rem;
        }
        .qtp-connect-meta-item {
            display: flex;
            align-items: flex-start;
            gap: 0.65rem;
            color: var(--qtp-primary);
            font-size: 0.95rem;
            font-weight: 700;
            line-height: 1.4;
        }
        .qtp-connect-meta-item i {
            width: 34px;
            height: 34px;
            border-radius: 10px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: #eef5ff;
            color: #2563eb;
            flex-shrink: 0;
            font-size: 0.88rem;
        }
        .qtp-connect-meta-item span {
            padding-top: 0.35rem;
            word-break: break-word;
        }
        .qtp-connect-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 0.65rem;
        }
        .qtp-connect-btn {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            min-height: 44px;
            padding: 0.55rem 1.05rem;
            border-radius: 999px;
            font-size: 0.88rem;
            font-weight: 800;
            text-decoration: none;
            border: 0;
            transition: transform 0.25s ease, box-shadow 0.25s ease;
        }
        .qtp-connect-btn:hover {
            transform: translateY(-2px);
            text-decoration: none;
        }
        .qtp-connect-btn.is-call {
            background: #2563eb;
            color: #fff;
            box-shadow: 0 10px 22px rgba(37, 99, 235, 0.28);
        }
        .qtp-connect-btn.is-call:hover { color: #fff; }
        .qtp-connect-btn.is-wa {
            background: #22c55e;
            color: #fff;
            box-shadow: 0 10px 22px rgba(34, 197, 94, 0.28);
        }
        .qtp-connect-btn.is-wa:hover { color: #fff; }
        .qtp-connect-btn.is-mail {
            background: #fff;
            color: #2563eb;
            box-shadow: var(--qtp-card-shadow);
        }
        .qtp-connect-btn.is-mail:hover { color: #1d4ed8; }
        .qtp-connect-art {
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 220px;
        }
        .qtp-connect-art-badge {
            width: 148px;
            height: 148px;
            border-radius: 28px;
            background: #fff;
            box-shadow:
                0 1px 2px rgba(20, 45, 78, 0.05),
                0 18px 40px rgba(20, 45, 78, 0.16);
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
            overflow: hidden;
            padding: 1rem;
            box-sizing: border-box;
        }
        .qtp-connect-art-badge img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            display: block;
        }
        .qtp-connect-art-badge::after {
            content: "";
            position: absolute;
            width: 70px;
            height: 70px;
            border-radius: 50%;
            border: 3px solid rgba(37, 99, 235, 0.18);
            right: -10px;
            bottom: -8px;
            pointer-events: none;
        }
        .qtp-endbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            flex-wrap: wrap;
            width: 100%;
            max-width: none;
            margin: 1.25rem 0 0;
            padding: 1.15rem clamp(1.25rem, 4vw, 3.5rem);
            border-radius: 0;
            background: linear-gradient(135deg, #0f2744 0%, #142d4e 55%, #1e3a5f 100%);
            color: #fff;
            box-shadow: none;
            box-sizing: border-box;
        }
        .qtp-endbar-brand {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            min-width: 180px;
        }
        .qtp-endbar-brand img {
            width: 42px;
            height: 42px;
            border-radius: 12px;
            object-fit: cover;
            background: #fff;
            padding: 0.2rem;
        }
        .qtp-endbar-brand strong {
            display: block;
            font-size: 0.98rem;
            font-weight: 800;
        }
        .qtp-endbar-brand span {
            display: block;
            margin-top: 0.12rem;
            font-size: 0.74rem;
            color: rgba(255,255,255,0.7);
            font-weight: 600;
        }
        .qtp-endbar-copy {
            flex: 1;
            min-width: 220px;
            text-align: center;
            font-size: 0.78rem;
            color: rgba(255,255,255,0.72);
            line-height: 1.55;
        }
        .qtp-endbar-copy strong {
            color: rgba(255,255,255,0.92);
            font-weight: 700;
        }
        .qtp-endbar-chip {
            display: inline-flex;
            flex-direction: column;
            gap: 0.18rem;
            padding: 0.55rem 0.9rem;
            border-radius: 999px;
            background: rgba(255,255,255,0.1);
            border: 1px solid rgba(255,255,255,0.12);
            font-size: 0.74rem;
            font-weight: 700;
            color: rgba(255,255,255,0.92);
            white-space: nowrap;
        }
        .qtp-endbar-chip span {
            color: rgba(255,255,255,0.65);
            font-weight: 600;
        }
        @media (max-width: 991.98px) {
            .qtp-connect-card-inner {
                grid-template-columns: 1fr;
            }
            .qtp-connect-card::before {
                width: 100%;
                height: 180px;
                right: 0;
                top: auto;
                bottom: 0;
                border-radius: 40% 40% 0 0;
                opacity: 0.85;
            }
            .qtp-connect-art {
                min-height: 160px;
                order: 2;
            }
            .qtp-connect-card-main {
                order: 1;
            }
        }
        @media (max-width: 767.98px) {
            .qtp-connect-social-grid {
                grid-template-columns: 1fr;
            }
            .qtp-connect-meta {
                grid-template-columns: 1fr;
            }
            .qtp-endbar {
                flex-direction: column;
                align-items: flex-start;
            }
            .qtp-endbar-copy {
                text-align: left;
            }
        }
        @media print {
            .qtp-connect-card::before {
                print-color-adjust: exact;
                -webkit-print-color-adjust: exact;
            }
            .qtp-connect-social-card,
            .qtp-connect-card,
            .qtp-endbar {
                box-shadow: none !important;
                break-inside: avoid;
            }
        }
        @media (max-width: 991.98px) {
            .qtp-overview-hero,
            .qtp-list-grid {
                grid-template-columns: 1fr;
            }
            .qtp-overview-hero {
                width: calc(100% - 2.2rem);
            }
            .qtp-overview-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }
        @media (max-width: 767.98px) {
            .qtp-toolbar {
                padding: 0.75rem;
            }
            .qtp-cover,
            .qtp-body-wrap,
            .qtp-section {
                padding-left: 0.9rem;
                padding-right: 0.9rem;
            }
            .qtp-cover {
                min-height: 420px;
                padding: 1rem 1rem 6.2rem;
            }
            .qtp-cover-top {
                left: 1rem;
                right: 1rem;
                top: 1rem;
                flex-direction: column;
                align-items: flex-start;
            }
            .qtp-cover-copy {
                margin: 4.8rem 0 0;
                max-width: none;
            }
            .qtp-cover h1 {
                font-size: 2.2rem;
            }
            .qtp-overview-hero {
                width: calc(100% - 1.2rem);
                margin-top: -3rem;
            }
            .qtp-overview-card,
            .qtp-overview-price {
                padding: 1rem;
            }
            .qtp-overview-grid {
                grid-template-columns: 1fr 1fr;
                gap: 0.8rem;
            }
            .qtp-services-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }
        @page {
            size: A4;
            margin: 12mm;
        }
        @media print {
            body.qtp-body {
                background: #fff !important;
            }
            .qtp-toolbar {
                display: none !important;
            }
            .qtp-page-wrap {
                padding: 0 !important;
            }
            .qtp-preview-shell,
            .qtp-doc {
                width: 100% !important;
                max-width: none !important;
                border: 0 !important;
                box-shadow: none !important;
            }
            .qtp-section,
            .qtp-card,
            .qtp-option-card,
            .qt-itinerary-card,
            .qtp-price-card,
            .qtp-list-card,
            .qtp-hotel-card,
            .qtp-stay-card,
            .qtp-air-card,
            .qtp-ride-card,
            .qtp-service-box,
            .qtp-overview-hero {
                break-inside: avoid;
                page-break-inside: avoid;
                box-shadow: none !important;
                transform: none !important;
            }
            .qtp-cover {
                min-height: 240mm;
                overflow: hidden !important;
            }
            .qtp-hero-kenburns {
                animation: none !important;
                transform: none !important;
                inset: 0 !important;
                will-change: auto !important;
            }
            * {
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
        }
    </style>
</head>
<body class="qtp-body qtp-mode-desktop">
<div class="qtp-toolbar">
    <div class="qtp-toolbar-left">
        <a href="crm/quotation_templates.php" class="qtp-btn"><i class="fas fa-arrow-left mr-1"></i>Back to Templates</a>
        <div class="qtp-toolbar-title"><?= htmlspecialchars((string) $preview['template_name']) ?></div>
    </div>
    <div class="qtp-toolbar-right">
        <button type="button" class="qtp-btn active js-qtp-mode" data-mode="desktop">Desktop Preview</button>
        <button type="button" class="qtp-btn js-qtp-mode" data-mode="mobile">Mobile Preview</button>
        <button type="button" class="qtp-btn js-qtp-mode" data-mode="a4">A4 Preview</button>
        <button type="button" class="qtp-btn" id="qtpPrintBtn"><i class="fas fa-print mr-1"></i>Print</button>
        <button type="button" class="qtp-btn qtp-btn-primary" id="qtpPdfBtn"><i class="fas fa-file-pdf mr-1"></i>Download PDF</button>
    </div>
</div>

<div class="qtp-page-wrap">
    <div class="qtp-preview-shell" id="qtpPreviewShell">
        <article class="qtp-doc" id="qtpPrintArea">
            <section class="qtp-cover">
                <div class="qtp-hero-kenburns" aria-hidden="true"></div>
                <div class="qtp-cover-top">
                    <div class="qtp-logo">
                        <img src="<?= htmlspecialchars((string) $preview['company']['logo']) ?>" alt="Company Logo">
                        <div class="qtp-logo-copy">
                            <strong><?= htmlspecialchars((string) $preview['company']['name']) ?></strong>
                            <!-- <span>Signature Travel Proposal</span> -->
                        </div>
                    </div>
                    <div class="qtp-ref-chip">Quotation #<?= htmlspecialchars((string) $preview['quotation_uid']) ?></div>
                </div>
                <div class="qtp-cover-copy">
                    <span class="qtp-kicker"><i class="fas fa-map-marker-alt"></i> <?= htmlspecialchars(strtoupper((string) $preview['destination'])) ?></span>
                    <h1><?= htmlspecialchars((string) $preview['destination']) ?> Package for <?= htmlspecialchars((string) $preview['guest_name']) ?></h1>
                    <div class="qtp-cover-meta">
                        <span><?= htmlspecialchars((string) $preview['nights_label']) ?></span>
                        <span><?= htmlspecialchars(qtpFormatDate((string) $preview['tentative_date'])) ?></span>
                        <span><?= htmlspecialchars((string) $preview['travelers_label']) ?></span>
                    </div>
                    <a href="#qtpJourneySection" class="qtp-cover-cta">Explore your journey <i class="fas fa-arrow-down"></i></a>
                </div>
            </section>

            <div class="qtp-body-wrap">
                <section class="qtp-overview-hero" id="qtpJourneySection">
                    <div class="qtp-overview-card">
                        <div class="qtp-overview-title"><i class="far fa-compass"></i> Trip Overview</div>
                        <div class="qtp-overview-grid">
                            <div class="qtp-overview-item">
                                <span>Traveler Name</span>
                                <strong><?= htmlspecialchars((string) $preview['guest_name']) ?></strong>
                            </div>
                            <div class="qtp-overview-item">
                                <span>Travel Date</span>
                                <strong><?= htmlspecialchars(qtpFormatDate((string) $preview['tentative_date'])) ?></strong>
                            </div>
                            <div class="qtp-overview-item">
                                <span>Duration</span>
                                <strong><?= htmlspecialchars((string) $preview['nights_label']) ?></strong>
                            </div>
                            <div class="qtp-overview-item">
                                <span>Travelers</span>
                                <strong><?= htmlspecialchars((string) $preview['travelers_label']) ?></strong>
                            </div>
                            <div class="qtp-overview-item">
                                <span>Rooms</span>
                                <strong><?= htmlspecialchars($heroRoomsLabel) ?></strong>
                            </div>
                            <div class="qtp-overview-item">
                                <span>Route</span>
                                <strong><?= htmlspecialchars($heroRoute) ?></strong>
                            </div>
                            <div class="qtp-overview-item">
                                <span>Prepared By</span>
                                <strong><?= htmlspecialchars($heroPreparedBy) ?></strong>
                            </div>
                            <div class="qtp-overview-item">
                                <span>Quotation Date</span>
                                <strong><?= htmlspecialchars(qtpFormatDate((string) $preview['quotation_date'])) ?></strong>
                            </div>
                        </div>
                    </div>
                    <div class="qtp-overview-price">
                        <div>
                            <small>Total Package Price</small>
                            <strong><?= qtpMoney($heroTotal) ?></strong>
                            <p>Inclusive of all listed taxes</p>
                            <div class="qtp-price-note"><?= htmlspecialchars((string) $preview['travelers_label']) ?></div>
                        </div>
                        <a href="tel:<?= htmlspecialchars((string) preg_replace('/\s+/', '', (string) ($preview['company']['phone'] ?? ''))) ?>" class="qtp-overview-contact">
                            <i class="fas fa-phone-alt"></i> Contact Now
                        </a>
                    </div>
                </section>

                <nav class="qtp-jumpnav" aria-label="Quotation sections">
                    <a href="#qtpJourneySection"><i class="far fa-compass"></i> Overview</a>
                    <a href="#qtpItinerarySection"><i class="fas fa-route"></i> Itinerary</a>
                    <a href="#qtpHotelsSection"><i class="far fa-building"></i> Hotels</a>
                    <a href="#qtpFlightsSection"><i class="fas fa-plane"></i> Flights</a>
                    <a href="#qtpTransportSection"><i class="fas fa-car-side"></i> Transport</a>
                    <a href="#qtpPoliciesSection"><i class="far fa-star"></i> Reviews</a>
                    <a href="#qtpPoliciesSection"><i class="fas fa-file-alt"></i> Policies</a>
                    <a href="#qtpContactSection"><i class="fas fa-reply"></i> Respond</a>
                    <a href="#qtpContactSection"><i class="fas fa-share-alt"></i> Follow Us</a>
                    <a href="#qtpContactSection"><i class="fas fa-phone-alt"></i> Contact</a>
                </nav>

                <section class="qtp-services-block" id="qtpServicesSection">
                    <div class="qtp-sh">
                        <div class="qtp-sh-icon qtp-sh-icon--sky"><i class="fas fa-check"></i></div>
                        <div class="qtp-sh-copy">
                            <span class="qtp-sh-eyebrow">Everything taken care of</span>
                            <h2 class="qtp-sh-title">Services Include</h2>
                        </div>
                    </div>
                    <div class="qtp-services-grid">
                        <div class="qtp-service-box">
                            <span class="qtp-service-icon"><img src="../images/services_icon_img/airplane.png" alt=""></span>
                            <span>Flights</span>
                        </div>
                        <div class="qtp-service-box">
                            <span class="qtp-service-icon"><img src="../images/services_icon_img/5-stars.png" alt=""></span>
                            <span>Hotels</span>
                        </div>
                        <div class="qtp-service-box">
                            <span class="qtp-service-icon"><img src="../images/services_icon_img/itinerary.png" alt=""></span>
                            <span>Sightseeing</span>
                        </div>
                        <div class="qtp-service-box">
                            <span class="qtp-service-icon"><img src="../images/services_icon_img/taxi.png" alt=""></span>
                            <span>Transport</span>
                        </div>
                    </div>
                </section>

                <section class="qtp-section" id="qtpItinerarySection">
                    <div class="qtp-sh">
                        <div class="qtp-sh-icon qtp-sh-icon--indigo"><i class="fas fa-route"></i></div>
                        <div class="qtp-sh-copy">
                            <span class="qtp-sh-eyebrow">5 Nights · 6 Days</span>
                            <h2 class="qtp-sh-title">Your Itinerary</h2>
                        </div>
                    </div>
                    <div class="qt-itinerary-wrapper">
                        <ol class="qt-itinerary-timeline">
                            <li class="qt-itinerary-day">
                                <article class="qt-itinerary-card">
                                    <img class="qt-itinerary-media" src="img/travel-inquiry-og-master.jpg" alt="Arrival in Maldives">
                                    <div class="qt-itinerary-body">
                                        <time class="qt-itinerary-day-label">Day 1</time>
                                        <h3 class="qt-itinerary-title">Arrival in Maldives</h3>
                                        <p class="qt-itinerary-text">Arrive in Male and meet our representative for a seamless speedboat transfer to your beachfront resort. Settle into your villa, enjoy turquoise lagoon views, and unwind with a welcome dinner as the island evening settles in.</p>
                                        <ul class="qt-itinerary-meta" aria-label="Day details">
                                            <li class="is-overnight">Overnight: Male Atoll</li>
                                            <li>Meals: Dinner</li>
                                        </ul>
                                    </div>
                                </article>
                            </li>
                            <li class="qt-itinerary-day">
                                <article class="qt-itinerary-card">
                                    <img class="qt-itinerary-media" src="img/travel-inquiry-og.png" alt="Island leisure and water activities">
                                    <div class="qt-itinerary-body">
                                        <time class="qt-itinerary-day-label">Day 2</time>
                                        <h3 class="qt-itinerary-title">Island Leisure &amp; Water Activities</h3>
                                        <p class="qt-itinerary-text">Begin with a relaxed resort breakfast, then choose snorkeling, kayaking, or a spa session. Spend the afternoon on soft sands, capture lagoon photography moments, and return for a curated dinner under the stars.</p>
                                        <ul class="qt-itinerary-meta" aria-label="Day details">
                                            <li class="is-overnight">Overnight: Male Atoll</li>
                                            <li>Meals: Breakfast &amp; Dinner</li>
                                        </ul>
                                    </div>
                                </article>
                            </li>
                            <li class="qt-itinerary-day">
                                <article class="qt-itinerary-card">
                                    <img class="qt-itinerary-media" src="img/travel-inquiry-og-master.jpg" alt="Excursion and sunset cruise">
                                    <div class="qt-itinerary-body">
                                        <time class="qt-itinerary-day-label">Day 3</time>
                                        <h3 class="qt-itinerary-title">Excursion &amp; Sunset Cruise</h3>
                                        <p class="qt-itinerary-text">Join a half-day island excursion with scenic viewpoints and local island culture, followed by a memorable sunset cruise. Return to the resort for dinner and a peaceful overnight stay by the lagoon.</p>
                                        <ul class="qt-itinerary-meta" aria-label="Day details">
                                            <li class="is-overnight">Overnight: Male Atoll</li>
                                            <li>Meals: Breakfast &amp; Dinner</li>
                                        </ul>
                                    </div>
                                </article>
                            </li>
                            <li class="qt-itinerary-day">
                                <article class="qt-itinerary-card">
                                    <img class="qt-itinerary-media" src="img/travel-inquiry-og.png" alt="Transfer to second resort">
                                    <div class="qt-itinerary-body">
                                        <time class="qt-itinerary-day-label">Day 4</time>
                                        <h3 class="qt-itinerary-title">Transfer to Second Resort</h3>
                                        <p class="qt-itinerary-text">Check out and transfer to your next resort in North Ari Atoll. After arrival, explore property amenities, enjoy leisure time by the beach, and experience a fresh side of Maldivian luxury and island charm.</p>
                                        <ul class="qt-itinerary-meta" aria-label="Day details">
                                            <li class="is-overnight">Overnight: North Ari Atoll</li>
                                            <li>Meals: Breakfast &amp; Dinner</li>
                                        </ul>
                                    </div>
                                </article>
                            </li>
                            <li class="qt-itinerary-day">
                                <article class="qt-itinerary-card">
                                    <img class="qt-itinerary-media" src="img/travel-inquiry-og-master.jpg" alt="Free day in paradise">
                                    <div class="qt-itinerary-body">
                                        <time class="qt-itinerary-day-label">Day 5</time>
                                        <h3 class="qt-itinerary-title">Free Day in Paradise</h3>
                                        <p class="qt-itinerary-text">Spend the day your way with optional marine activities, private beach moments, or indulgent resort experiences. This flexible day is designed for relaxation, romance, and uninterrupted tropical comfort.</p>
                                        <ul class="qt-itinerary-meta" aria-label="Day details">
                                            <li class="is-overnight">Overnight: North Ari Atoll</li>
                                            <li>Meals: Breakfast &amp; Dinner</li>
                                        </ul>
                                    </div>
                                </article>
                            </li>
                            <li class="qt-itinerary-day is-final" aria-current="step">
                                <article class="qt-itinerary-card">
                                    <img class="qt-itinerary-media" src="img/travel-inquiry-og.png" alt="Departure from Maldives">
                                    <div class="qt-itinerary-body">
                                        <time class="qt-itinerary-day-label">Day 6</time>
                                        <span class="qt-itinerary-badge">Final</span>
                                        <h3 class="qt-itinerary-title">Departure</h3>
                                        <p class="qt-itinerary-text">After breakfast, check out from the resort and transfer to the airport for your onward journey. Depart with island memories, premium hospitality moments, and a perfectly curated holiday experience.</p>
                                        <ul class="qt-itinerary-meta" aria-label="Day details">
                                            <li>Meals: Breakfast</li>
                                            <li>Airport Transfer</li>
                                        </ul>
                                    </div>
                                </article>
                            </li>
                        </ol>
                    </div>
                </section>

                <section class="qtp-section" id="qtpHotelsSection">
                    <div class="qtp-sh">
                        <div class="qtp-sh-icon qtp-sh-icon--teal"><i class="fas fa-hotel"></i></div>
                        <div class="qtp-sh-copy">
                            <span class="qtp-sh-eyebrow">Where you'll stay</span>
                            <h2 class="qtp-sh-title">Your Hotels</h2>
                        </div>
                    </div>
                    <div class="qtp-stay-list">
                        <article class="qtp-stay-card">
                            <div class="qtp-stay-media">
                                <img src="../images/hotel1.jpeg" alt="Ocean Pearl Resort">
                                <div class="qtp-stay-nights"><i class="fas fa-bed"></i> 3 Nights</div>
                                <div class="qtp-stay-caption">
                                    <div class="qtp-stay-stars" aria-hidden="true">
                                        <i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i>
                                    </div>
                                    <h3>Ocean Pearl Resort</h3>
                                    <p><i class="fas fa-map-marker-alt"></i> Male Atoll, Maldives</p>
                                </div>
                            </div>
                            <div class="qtp-stay-body">
                                <div class="qtp-stay-review">Hotel Review <span class="qtp-stay-score">4.8</span></div>
                                <div class="qtp-stay-meta">
                                    <div class="qtp-stay-chip">
                                        <i class="fas fa-bed"></i>
                                        <div>
                                            <span>Room Type</span>
                                            <strong>Water Villa</strong>
                                        </div>
                                    </div>
                                    <div class="qtp-stay-chip">
                                        <i class="fas fa-utensils"></i>
                                        <div>
                                            <span>Meal Plan</span>
                                            <strong>Breakfast &amp; Dinner (MAP)</strong>
                                        </div>
                                    </div>
                                </div>
                                <div class="qtp-stay-dates">
                                    <div>
                                        <small>Check-In</small>
                                        <strong>18 Dec 2026</strong>
                                        <span>14:00</span>
                                    </div>
                                    <div class="qtp-stay-duration"><b>3 Nights</b></div>
                                    <div class="qtp-stay-dates-end">
                                        <small>Check-Out</small>
                                        <strong>21 Dec 2026</strong>
                                        <span>12:00</span>
                                    </div>
                                </div>
                            </div>
                        </article>
                        <article class="qtp-stay-card">
                            <div class="qtp-stay-media">
                                <img src="../images/hotel2.jpg" alt="Lagoon Sands Retreat">
                                <div class="qtp-stay-nights"><i class="fas fa-bed"></i> 2 Nights</div>
                                <div class="qtp-stay-caption">
                                    <div class="qtp-stay-stars" aria-hidden="true">
                                        <i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i>
                                    </div>
                                    <h3>Lagoon Sands Retreat</h3>
                                    <p><i class="fas fa-map-marker-alt"></i> North Ari Atoll, Maldives</p>
                                </div>
                            </div>
                            <div class="qtp-stay-body">
                                <div class="qtp-stay-review">Hotel Review <span class="qtp-stay-score">4.6</span></div>
                                <div class="qtp-stay-meta">
                                    <div class="qtp-stay-chip">
                                        <i class="fas fa-bed"></i>
                                        <div>
                                            <span>Room Type</span>
                                            <strong>Beach Suite</strong>
                                        </div>
                                    </div>
                                    <div class="qtp-stay-chip">
                                        <i class="fas fa-utensils"></i>
                                        <div>
                                            <span>Meal Plan</span>
                                            <strong>Breakfast &amp; Dinner (MAP)</strong>
                                        </div>
                                    </div>
                                </div>
                                <div class="qtp-stay-dates">
                                    <div>
                                        <small>Check-In</small>
                                        <strong>21 Dec 2026</strong>
                                        <span>14:00</span>
                                    </div>
                                    <div class="qtp-stay-duration"><b>2 Nights</b></div>
                                    <div class="qtp-stay-dates-end">
                                        <small>Check-Out</small>
                                        <strong>23 Dec 2026</strong>
                                        <span>12:00</span>
                                    </div>
                                </div>
                            </div>
                        </article>
                    </div>
                </section>

                <section class="qtp-section" id="qtpFlightsSection">
                    <div class="qtp-sh">
                        <div class="qtp-sh-icon qtp-sh-icon--sky"><i class="fas fa-plane"></i></div>
                        <div class="qtp-sh-copy">
                            <span class="qtp-sh-eyebrow">Up in the air</span>
                            <h2 class="qtp-sh-title">Flight Details</h2>
                        </div>
                    </div>
                    <div class="qtp-air-list">
                        <div>
                            <div class="qtp-air-group-label is-out">
                                <i class="fas fa-plane-departure"></i>
                                <strong>Outbound Journey</strong>
                                <span class="qtp-air-sep" aria-hidden="true"></span>
                                <span>Delhi → Male</span>
                            </div>
                            <article class="qtp-air-card">
                                <div class="qtp-air-top">
                                    <div class="qtp-air-airline">
                                        <span class="qtp-air-seg">Segment 1</span>
                                        <strong>Vistara · UK 271</strong>
                                    </div>
                                    <span class="qtp-air-class"><i class="fas fa-chair"></i> Economy Class</span>
                                </div>
                                <div class="qtp-air-route">
                                    <div class="qtp-air-point">
                                        <strong>12:20</strong>
                                        <b>Delhi</b>
                                        <span><i class="far fa-calendar-alt"></i> 18 Dec 2026</span>
                                    </div>
                                    <div class="qtp-air-mid">
                                        <div class="qtp-air-line"><i class="fas fa-plane"></i></div>
                                        <div class="qtp-air-duration"><i class="far fa-clock"></i> 4h 15m</div>
                                    </div>
                                    <div class="qtp-air-point is-end">
                                        <strong>16:05</strong>
                                        <b>Male</b>
                                        <span><i class="far fa-calendar-alt"></i> 18 Dec 2026</span>
                                    </div>
                                </div>
                                <div class="qtp-air-bags">
                                    <i class="fas fa-suitcase-rolling"></i> Baggage:
                                    <span class="qtp-air-bag-chip"><i class="fas fa-briefcase"></i> Cabin: 7kg</span>
                                    <span class="qtp-air-bag-chip"><i class="fas fa-suitcase"></i> Check-in: 20kg</span>
                                </div>
                            </article>
                        </div>
                        <div>
                            <div class="qtp-air-group-label is-ret">
                                <i class="fas fa-plane-arrival"></i>
                                <strong>Return Journey</strong>
                                <span class="qtp-air-sep" aria-hidden="true"></span>
                                <span>Male → Delhi</span>
                            </div>
                            <article class="qtp-air-card">
                                <div class="qtp-air-top">
                                    <div class="qtp-air-airline">
                                        <span class="qtp-air-seg">Segment 1</span>
                                        <strong>IndiGo · 6E 1018</strong>
                                    </div>
                                    <span class="qtp-air-class"><i class="fas fa-chair"></i> Economy Class</span>
                                </div>
                                <div class="qtp-air-route">
                                    <div class="qtp-air-point">
                                        <strong>09:40</strong>
                                        <b>Male</b>
                                        <span><i class="far fa-calendar-alt"></i> 23 Dec 2026</span>
                                    </div>
                                    <div class="qtp-air-mid">
                                        <div class="qtp-air-line"><i class="fas fa-plane"></i></div>
                                        <div class="qtp-air-duration"><i class="far fa-clock"></i> 4h 20m</div>
                                    </div>
                                    <div class="qtp-air-point is-end">
                                        <strong>14:00</strong>
                                        <b>Delhi</b>
                                        <span><i class="far fa-calendar-alt"></i> 23 Dec 2026</span>
                                    </div>
                                </div>
                                <div class="qtp-air-bags">
                                    <i class="fas fa-suitcase-rolling"></i> Baggage:
                                    <span class="qtp-air-bag-chip"><i class="fas fa-briefcase"></i> Cabin: 7kg</span>
                                    <span class="qtp-air-bag-chip"><i class="fas fa-suitcase"></i> Check-in: 20kg</span>
                                </div>
                            </article>
                        </div>
                    </div>
                </section>

                <section class="qtp-section" id="qtpTransportSection">
                    <div class="qtp-sh">
                        <div class="qtp-sh-icon qtp-sh-icon--sky"><i class="fas fa-car-side"></i></div>
                        <div class="qtp-sh-copy">
                            <span class="qtp-sh-eyebrow">Getting around</span>
                            <h2 class="qtp-sh-title">Transportation</h2>
                        </div>
                    </div>
                    <div class="qtp-ride-grid">
                        <article class="qtp-ride-card">
                            <div class="qtp-ride-media">
                                <img src="../images/car.png" alt="Maruti Swift / Etios">
                            </div>
                            <h3>Maruti Swift / Etios</h3>
                            <div class="qtp-ride-tags">
                                <span>Type: <strong>Car</strong></span>
                                <span>Usage: <strong>6</strong></span>
                            </div>
                            <p class="qtp-ride-note">Vehicle details will be provided upon booking confirmation.</p>
                        </article>
                    </div>
                </section>

                <section class="qtp-section" id="qtpPoliciesSection">
                    <div class="qtp-sh">
                        <div class="qtp-sh-icon qtp-sh-icon--sky"><i class="fas fa-file-alt"></i></div>
                        <div class="qtp-sh-copy">
                            <span class="qtp-sh-eyebrow">Good to know</span>
                            <h2 class="qtp-sh-title">Policies</h2>
                        </div>
                    </div>
                    <div class="qtp-pol-list" id="qtpPolAccordion">
                        <div class="qtp-pol-item is-open">
                            <button type="button" class="qtp-pol-trigger" aria-expanded="true">
                                <span class="qtp-pol-ico qtp-pol-ico--in"><i class="fas fa-check-circle"></i></span>
                                <span class="qtp-pol-label">Inclusions</span>
                                <span class="qtp-pol-chevron"><i class="fas fa-chevron-down"></i></span>
                            </button>
                            <div class="qtp-pol-panel">
                                <div class="qtp-pol-body">
                                    <ul>
                                        <li>Accommodation in selected hotels/resorts on a <strong>twin/double-sharing basis</strong>.</li>
                                        <li>Daily <strong>breakfast</strong> at the hotel.</li>
                                        <li>All sightseeing and transfers by <strong>private vehicle</strong> as mentioned in the itinerary.</li>
                                        <li>Driver charges, fuel costs, tolls, parking fees, and applicable interstate taxes.</li>
                                        <li>Sightseeing as mentioned in the tour itinerary.</li>
                                        <li>Assistance from the tour coordinator/driver during the trip.</li>
                                        <li>Applicable government taxes on included services.</li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                        <div class="qtp-pol-item">
                            <button type="button" class="qtp-pol-trigger" aria-expanded="false">
                                <span class="qtp-pol-ico qtp-pol-ico--ex"><i class="fas fa-times-circle"></i></span>
                                <span class="qtp-pol-label">Exclusions</span>
                                <span class="qtp-pol-chevron"><i class="fas fa-chevron-down"></i></span>
                            </button>
                            <div class="qtp-pol-panel">
                                <div class="qtp-pol-body">
                                    <ul>
                                        <li>Personal expenses such as laundry, tips, telephone calls, and minibar.</li>
                                        <li>Travel insurance and medical expenses.</li>
                                        <li>Visa fees, if applicable.</li>
                                        <li>Optional activities and experiences not mentioned in the itinerary.</li>
                                        <li>Meals other than those specifically mentioned as included.</li>
                                        <li>Any cost arising due to unforeseen circumstances or force majeure.</li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                        <div class="qtp-pol-item">
                            <button type="button" class="qtp-pol-trigger" aria-expanded="false">
                                <span class="qtp-pol-ico qtp-pol-ico--pay"><i class="far fa-credit-card"></i></span>
                                <span class="qtp-pol-label">Payment Policies</span>
                                <span class="qtp-pol-chevron"><i class="fas fa-chevron-down"></i></span>
                            </button>
                            <div class="qtp-pol-panel">
                                <div class="qtp-pol-body">
                                    <ul>
                                        <li><strong>30%</strong> of the package cost is payable at the time of booking confirmation.</li>
                                        <li>Balance payment is due <strong>21 days</strong> before the travel start date.</li>
                                        <li>Payments can be made via bank transfer, UPI, or approved online payment links.</li>
                                        <li>GST and applicable taxes will be charged as per prevailing government norms.</li>
                                        <li>Booking is considered confirmed only after receipt of the advance payment.</li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                        <div class="qtp-pol-item">
                            <button type="button" class="qtp-pol-trigger" aria-expanded="false">
                                <span class="qtp-pol-ico qtp-pol-ico--can"><i class="fas fa-ban"></i></span>
                                <span class="qtp-pol-label">Cancellation Policies</span>
                                <span class="qtp-pol-chevron"><i class="fas fa-chevron-down"></i></span>
                            </button>
                            <div class="qtp-pol-panel">
                                <div class="qtp-pol-body">
                                    <ul>
                                        <li>Cancellation <strong>30+ days</strong> before travel: 10% of the package cost.</li>
                                        <li>Cancellation <strong>15–29 days</strong> before travel: 40% of the package cost.</li>
                                        <li>Cancellation <strong>7–14 days</strong> before travel: 70% of the package cost.</li>
                                        <li>Cancellation within <strong>7 days</strong> of travel or no-show: 100% of the package cost.</li>
                                        <li>Airline and hotel cancellation rules may apply separately and are non-negotiable.</li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                <?php if (!empty($preview['hotel_options'])) { ?>
                <section class="qtp-section" id="qtpPricingSection">
                    <div class="qtp-sh">
                        <div class="qtp-sh-icon qtp-sh-icon--amber"><i class="fas fa-tags"></i></div>
                        <div class="qtp-sh-copy">
                            <span class="qtp-sh-eyebrow">Transparent rates</span>
                            <h2 class="qtp-sh-title">Package Pricing</h2>
                            <p class="qtp-sh-sub">Attractive pricing cards for each available hotel option.</p>
                        </div>
                    </div>
                    <div class="qtp-pricing-grid">
                        <?php foreach ($preview['hotel_options'] as $option) { ?>
                            <div class="qtp-price-card">
                                <div class="qtp-price-head">
                                    <strong><?= htmlspecialchars((string) $option['label']) ?></strong>
                                    <span><?= htmlspecialchars((string) $option['star']) ?></span>
                                </div>
                                <div class="qtp-price-body">
                                    <div class="qtp-price-kv"><span>Price Per Adult</span><strong><?= qtpMoney((float) $option['price_per_adult']) ?></strong></div>
                                    <div class="qtp-price-kv"><span>Package Total</span><strong><?= qtpMoney((float) $option['package_total']) ?></strong></div>
                                    <div class="qtp-price-kv"><span>GST</span><strong><?= qtpMoney((float) $option['gst_amount']) ?></strong></div>
                                    <div class="qtp-price-kv"><span>TCS</span><strong><?= qtpMoney((float) $option['tcs_amount']) ?></strong></div>
                                    <div class="qtp-grand">
                                        <div><span>Grand Total</span><strong><?= qtpMoney((float) $option['grand_total']) ?></strong></div>
                                        <div style="font-size:0.78rem;color:var(--qtp-gold);font-weight:700;">Premium Offer</div>
                                    </div>
                                </div>
                            </div>
                        <?php } ?>
                    </div>
                </section>
                <?php } ?>

                <?php if (!empty($preview['terms_html'])) { ?>
                <section class="qtp-section">
                    <div class="qtp-sh">
                        <div class="qtp-sh-icon qtp-sh-icon--navy"><i class="fas fa-file-contract"></i></div>
                        <div class="qtp-sh-copy">
                            <span class="qtp-sh-eyebrow">Please note</span>
                            <h2 class="qtp-sh-title">Terms &amp; Conditions</h2>
                            <p class="qtp-sh-sub">Clean and readable terms presented for easy client reference.</p>
                        </div>
                    </div>
                    <div class="qtp-rich"><?= $preview['terms_html'] ?></div>
                </section>
                <?php } ?>

                <?php
                $qtpPhoneDisplay = (string) ($preview['company']['phone'] ?? '');
                $qtpPhoneDigits = preg_replace('/\D+/', '', $qtpPhoneDisplay);
                $qtpEmail = (string) ($preview['company']['email'] ?? '');
                $qtpAddress = (string) ($preview['company']['address'] ?? '');
                $qtpCompany = (string) ($preview['company']['name'] ?? 'Multizone Travels');
                $qtpWebsite = (string) ($preview['company']['website'] ?? 'www.multizonetravels.com');
                ?>
                <div class="qtp-connect" id="qtpContactSection">
                    <section class="qtp-section">
                        <div class="qtp-sh">
                            <div class="qtp-sh-icon qtp-sh-icon--sky"><i class="fas fa-share-alt"></i></div>
                            <div class="qtp-sh-copy">
                                <span class="qtp-sh-eyebrow">Stay connected</span>
                                <h2 class="qtp-sh-title">Follow Us</h2>
                            </div>
                        </div>
                        <div class="qtp-connect-social-grid">
                            <a class="qtp-connect-social-card" href="https://facebook.com" target="_blank" rel="noopener noreferrer">
                                <span class="qtp-connect-social-ico is-fb"><i class="fab fa-facebook-f"></i></span>
                                <span>
                                    <small>Facebook</small>
                                    <strong>facebook.com/multizonetravels</strong>
                                </span>
                            </a>
                            <a class="qtp-connect-social-card" href="https://instagram.com" target="_blank" rel="noopener noreferrer">
                                <span class="qtp-connect-social-ico is-ig"><i class="fab fa-instagram"></i></span>
                                <span>
                                    <small>Instagram</small>
                                    <strong>@multizonetravels</strong>
                                </span>
                            </a>
                            <a class="qtp-connect-social-card" href="https://x.com" target="_blank" rel="noopener noreferrer">
                                <span class="qtp-connect-social-ico is-x"><i class="fab fa-twitter"></i></span>
                                <span>
                                    <small>X (Twitter)</small>
                                    <strong>@multizonetravels</strong>
                                </span>
                            </a>
                        </div>
                    </section>

                    <section class="qtp-connect-card">
                        <div class="qtp-connect-card-inner">
                            <div class="qtp-connect-card-main">
                                <div class="qtp-sh" style="border-bottom:0;margin-bottom:0.35rem;padding-bottom:0;">
                                    <div class="qtp-sh-icon qtp-sh-icon--sky"><i class="fas fa-headset"></i></div>
                                    <div class="qtp-sh-copy">
                                        <span class="qtp-sh-eyebrow">Let's plan it together</span>
                                        <h2 class="qtp-sh-title">Contact Us</h2>
                                    </div>
                                </div>
                                <p class="qtp-connect-lead">Ready to book this amazing journey or have questions? Get in touch with us for more information.</p>
                                <div class="qtp-connect-meta">
                                    <div class="qtp-connect-meta-item">
                                        <i class="fas fa-building"></i>
                                        <span><?= htmlspecialchars($qtpCompany) ?></span>
                                    </div>
                                    <div class="qtp-connect-meta-item">
                                        <i class="fas fa-phone-alt"></i>
                                        <span><?= htmlspecialchars($qtpPhoneDisplay) ?></span>
                                    </div>
                                    <div class="qtp-connect-meta-item">
                                        <i class="fas fa-user"></i>
                                        <span><?= htmlspecialchars($heroPreparedBy) ?></span>
                                    </div>
                                    <div class="qtp-connect-meta-item">
                                        <i class="fas fa-envelope"></i>
                                        <span><?= htmlspecialchars($qtpEmail) ?></span>
                                    </div>
                                    <div class="qtp-connect-meta-item" style="grid-column: 1 / -1;">
                                        <i class="fas fa-map-marker-alt"></i>
                                        <span><?= htmlspecialchars($qtpAddress) ?></span>
                                    </div>
                                </div>
                                <div class="qtp-connect-actions">
                                    <a class="qtp-connect-btn is-call" href="tel:<?= htmlspecialchars((string) $qtpPhoneDigits) ?>"><i class="fas fa-phone-alt"></i> Call Now</a>
                                    <a class="qtp-connect-btn is-wa" href="https://wa.me/<?= htmlspecialchars((string) $qtpPhoneDigits) ?>" target="_blank" rel="noopener noreferrer"><i class="fab fa-whatsapp"></i> WhatsApp</a>
                                    <a class="qtp-connect-btn is-mail" href="mailto:<?= htmlspecialchars($qtpEmail) ?>"><i class="fas fa-envelope"></i> Email</a>
                                </div>
                            </div>
                            <div class="qtp-connect-art" aria-hidden="true">
                                <div class="qtp-connect-art-badge">
                                    <img src="img/icons1.png" alt="">
                                </div>
                            </div>
                        </div>
                    </section>
                </div>
            </div>

            <div class="qtp-endbar">
                <div class="qtp-endbar-brand">
                    <img src="<?= htmlspecialchars((string) $preview['company']['logo']) ?>" alt="">
                    <div>
                        <strong><?= htmlspecialchars($qtpCompany) ?></strong>
                        <span>Travel Solutions</span>
                    </div>
                </div>
                <div class="qtp-endbar-copy">
                    © <?= date('Y') ?> <?= htmlspecialchars($qtpCompany) ?>. All rights reserved.<br>
                    <strong>Since 2012</strong> · <?= htmlspecialchars($qtpWebsite) ?>
                </div>
                <div class="qtp-endbar-chip">
                    <span>Quotation #<?= htmlspecialchars((string) $preview['quotation_uid']) ?></span>
                    <strong><?= htmlspecialchars(qtpFormatDate((string) $preview['quotation_date'])) ?></strong>
                </div>
            </div>
        </article>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer-links.php'; ?>
<script src="crm/assets/vendor/html2pdf.bundle.min.js"></script>
<script>
$(function () {
    $('.js-qtp-mode').on('click', function () {
        var mode = String($(this).data('mode') || 'desktop');
        $('.js-qtp-mode').removeClass('active');
        $(this).addClass('active');
        document.body.classList.remove('qtp-mode-desktop', 'qtp-mode-mobile', 'qtp-mode-a4');
        document.body.classList.add('qtp-mode-' + mode);
    });

    $('#qtpPolAccordion').on('click', '.qtp-pol-trigger', function () {
        var $item = $(this).closest('.qtp-pol-item');
        var willOpen = !$item.hasClass('is-open');
        $('#qtpPolAccordion .qtp-pol-item').removeClass('is-open');
        $('#qtpPolAccordion .qtp-pol-trigger').attr('aria-expanded', 'false');
        if (willOpen) {
            $item.addClass('is-open');
            $(this).attr('aria-expanded', 'true');
        }
    });

    $('#qtpPrintBtn').on('click', function () {
        window.print();
    });

    $('#qtpPdfBtn').on('click', function () {
        var $btn = $(this);
        var element = document.getElementById('qtpPrintArea');
        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin mr-1"></i>Generating...');
        html2pdf().set({
            margin: [8, 8, 8, 8],
            filename: 'Classic-Blue-Quotation.pdf',
            image: { type: 'jpeg', quality: 0.98 },
            html2canvas: { scale: 2, useCORS: true, backgroundColor: '#ffffff' },
            jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait' },
            pagebreak: { mode: ['css', 'legacy'] }
        }).from(element).save().finally(function () {
            $btn.prop('disabled', false).html('<i class="fas fa-file-pdf mr-1"></i>Download PDF');
        });
    });
});
</script>
</body>
</html>
