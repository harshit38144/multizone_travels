<?php
require_once __DIR__ . '/bootstrap.php';

$heroImage = 'img/travel-inquiry-og-master.jpg';
$heroImageAlt = 'img/travel-inquiry-og.png';

$templates = [
    [
        'name' => 'Classic Blue',
        'description' => 'Balanced cover-led quotation for premium beach and honeymoon itineraries.',
        'owner' => 'mine',
        'size' => 'A4',
        'layout' => 'Multi-page',
        'accent' => 'classic',
        'destination' => 'Maldives Escape',
        'duration' => '5N / 6D',
        'travelers' => '2 Adults',
        'image' => $heroImage,
        'image_alt' => $heroImageAlt,
        'is_default' => true,
    ],
    [
        'name' => 'Modern Split',
        'description' => 'Contemporary layout with a strong image panel and modular trip highlights.',
        'owner' => 'mine',
        'size' => 'A4',
        'layout' => 'Multi-page',
        'accent' => 'modern',
        'destination' => 'Bali Adventure',
        'duration' => '6N / 7D',
        'travelers' => '4 Adults',
        'image' => $heroImage,
        'image_alt' => $heroImageAlt,
        'is_default' => false,
    ],
    [
        'name' => 'Executive Gold',
        'description' => 'Refined business-class presentation for luxury, curated travel proposals.',
        'owner' => 'mine',
        'size' => 'A4',
        'layout' => 'Multi-page',
        'accent' => 'executive',
        'destination' => 'Dubai Signature',
        'duration' => '4N / 5D',
        'travelers' => '2 Adults',
        'image' => $heroImageAlt,
        'image_alt' => $heroImage,
        'is_default' => false,
    ],
    [
        'name' => 'Minimal Mono',
        'description' => 'Minimal one-page quotation with elegant hierarchy and clear pricing blocks.',
        'owner' => 'system',
        'size' => 'A4',
        'layout' => 'Single-page',
        'accent' => 'minimal',
        'destination' => 'Singapore City',
        'duration' => '3N / 4D',
        'travelers' => '3 Adults',
        'image' => $heroImageAlt,
        'image_alt' => $heroImage,
        'is_default' => false,
    ],
    [
        'name' => 'Travel Journal',
        'description' => 'Warm editorial-style quotation ideal for family vacations and scenic tours.',
        'owner' => 'system',
        'size' => 'A4',
        'layout' => 'Multi-page',
        'accent' => 'journal',
        'destination' => 'Sri Lanka Highlights',
        'duration' => '7N / 8D',
        'travelers' => '2 Adults + 1 Child',
        'image' => $heroImage,
        'image_alt' => $heroImageAlt,
        'is_default' => false,
    ],
];

$allCount = count($templates);
$myCount = count(array_filter($templates, static function ($item) {
    return ($item['owner'] ?? '') === 'mine';
}));
$systemCount = count(array_filter($templates, static function ($item) {
    return ($item['owner'] ?? '') === 'system';
}));
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <base href="../">
    <title>Quotation Templates</title>
    <?php include __DIR__ . '/../includes/header-links.php'; ?>
    <style>
        .crm-quotation-templates .content-wrapper > .content {
            background: #f5f7fb;
            min-height: calc(100vh - 57px);
            padding: 0.95rem 0.75rem 1.1rem;
        }

        .crm-quotation-templates .qt-page {
            display: flex;
            flex-direction: column;
            gap: 0.85rem;
        }

        .crm-quotation-templates .qt-topbar,
        .crm-quotation-templates .qt-toolbar,
        .crm-quotation-templates .qt-board {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            box-shadow: 0 6px 20px rgba(15, 23, 42, 0.04);
        }

        .crm-quotation-templates .qt-topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 1rem;
            padding: 0.9rem 1rem;
        }

        .crm-quotation-templates .qt-head {
            display: flex;
            align-items: center;
            gap: 0.8rem;
            min-width: 0;
        }

        .crm-quotation-templates .qt-icon {
            width: 40px;
            height: 40px;
            border-radius: 12px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1rem;
            color: #fff;
            background: #4f46e5;
            box-shadow: 0 8px 18px rgba(79, 70, 229, 0.2);
            flex-shrink: 0;
        }

        .crm-quotation-templates .qt-title {
            margin: 0;
            font-size: 1.34rem;
            line-height: 1.15;
            font-weight: 700;
            color: #0f172a;
        }

        .crm-quotation-templates .qt-subtitle {
            margin: 0.18rem 0 0;
            font-size: 0.88rem;
            color: #64748b;
        }

        .crm-quotation-templates .qt-create-btn {
            padding: 0.62rem 1rem;
            border: 1px solid #4f46e5;
            border-radius: 10px;
            background: #4f46e5;
            color: #fff;
            font-weight: 600;
            box-shadow: none;
        }

        .crm-quotation-templates .qt-create-btn:hover,
        .crm-quotation-templates .qt-create-btn:focus {
            background: #4338ca;
            border-color: #4338ca;
            color: #fff;
        }

        .crm-quotation-templates .qt-toolbar {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 0.9rem;
            padding: 0.75rem 1rem;
        }

        .crm-quotation-templates .qt-toolbar-right {
            display: flex;
            align-items: center;
            gap: 0.55rem;
            margin-left: auto;
        }

        .crm-quotation-templates .qt-search {
            position: relative;
            min-width: 250px;
            max-width: 300px;
            width: 100%;
            margin: 0;
        }

        .crm-quotation-templates .qt-search i {
            position: absolute;
            left: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: #94a3b8;
            font-size: 0.84rem;
        }

        .crm-quotation-templates .qt-search input {
            width: 100%;
            height: 38px;
            border: 1px solid #d7dee8;
            border-radius: 10px;
            background: #fff;
            padding: 0 0.9rem 0 2.2rem;
            font-size: 0.88rem;
            color: #0f172a;
        }

        .crm-quotation-templates .qt-search input:focus {
            outline: 0;
            border-color: #a5b4fc;
            box-shadow: 0 0 0 0.14rem rgba(99, 102, 241, 0.12);
        }

        .crm-quotation-templates .qt-view-toggle {
            display: inline-flex;
            align-items: center;
            border: 1px solid #d7dee8;
            border-radius: 10px;
            overflow: hidden;
            background: #fff;
        }

        .crm-quotation-templates .qt-view-btn {
            width: 38px;
            height: 38px;
            border: 0;
            background: transparent;
            color: #64748b;
            transition: all 0.16s ease;
        }

        .crm-quotation-templates .qt-view-btn.active {
            color: #fff;
            background: #4f46e5;
        }

        .crm-quotation-templates .qt-board {
            padding: 0.95rem;
        }

        .crm-quotation-templates .qt-grid {
            display: grid;
            grid-template-columns: repeat(5, minmax(0, 1fr));
            gap: 0.85rem;
        }

        .crm-quotation-templates .qt-card {
            display: flex;
            flex-direction: column;
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            overflow: hidden;
            box-shadow: 0 8px 22px rgba(15, 23, 42, 0.05);
            transition: transform 0.18s ease, box-shadow 0.18s ease, border-color 0.18s ease;
        }

        .crm-quotation-templates .qt-card:hover {
            transform: translateY(-3px);
            border-color: #d5ddef;
            box-shadow: 0 16px 30px rgba(15, 23, 42, 0.09);
        }

        .crm-quotation-templates .qt-preview-wrap {
            position: relative;
            padding: 0.68rem;
            background: #f8fafc;
            border-bottom: 1px solid #edf2f7;
        }

        .crm-quotation-templates .qt-default-badge {
            position: absolute;
            top: 0.98rem;
            left: 0.98rem;
            z-index: 3;
            display: inline-flex;
            align-items: center;
            gap: 0.28rem;
            padding: 0.28rem 0.52rem;
            border-radius: 999px;
            font-size: 0.65rem;
            font-weight: 700;
            color: #fff;
            background: rgba(79, 70, 229, 0.96);
            box-shadow: 0 6px 14px rgba(79, 70, 229, 0.16);
        }

        .crm-quotation-templates .qt-preview {
            position: relative;
            aspect-ratio: 210 / 297;
            width: 100%;
            background: #fff;
            border: 1px solid #dbe5ef;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 10px 22px rgba(15, 23, 42, 0.08);
        }

        .crm-quotation-templates .qt-preview::after {
            content: "";
            position: absolute;
            inset: 0;
            pointer-events: none;
            box-shadow: inset 0 0 0 1px rgba(255, 255, 255, 0.18);
        }

        .crm-quotation-templates .qt-doc {
            position: absolute;
            inset: 0;
            display: flex;
            flex-direction: column;
            background: #fff;
        }

        .crm-quotation-templates .qt-doc-topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.4rem;
            padding: 0.5rem 0.62rem 0.42rem;
        }

        .crm-quotation-templates .qt-brand-mark {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 18px;
            height: 18px;
            border-radius: 5px;
            color: #fff;
            font-size: 0.52rem;
            font-weight: 700;
            flex-shrink: 0;
        }

        .crm-quotation-templates .qt-brand-name {
            margin-left: 0.28rem;
            font-size: 0.48rem;
            font-weight: 700;
            color: #334155;
            letter-spacing: 0.01em;
        }

        .crm-quotation-templates .qt-brand {
            display: flex;
            align-items: center;
            min-width: 0;
        }

        .crm-quotation-templates .qt-doc-tag {
            padding: 0.16rem 0.34rem;
            border-radius: 999px;
            font-size: 0.38rem;
            font-weight: 700;
            color: #64748b;
            background: #f1f5f9;
            letter-spacing: 0.06em;
            text-transform: uppercase;
        }

        .crm-quotation-templates .qt-hero,
        .crm-quotation-templates .qt-side-photo,
        .crm-quotation-templates .qt-mini-photo,
        .crm-quotation-templates .qt-round-photo {
            overflow: hidden;
            background: #cbd5e1;
        }

        .crm-quotation-templates .qt-hero img,
        .crm-quotation-templates .qt-side-photo img,
        .crm-quotation-templates .qt-mini-photo img,
        .crm-quotation-templates .qt-round-photo img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }

        .crm-quotation-templates .qt-doc-body {
            flex: 1 1 auto;
            display: flex;
            flex-direction: column;
            min-height: 0;
        }

        .crm-quotation-templates .qt-doc-title {
            margin: 0;
            font-weight: 800;
            color: #0f172a;
            letter-spacing: -0.02em;
        }

        .crm-quotation-templates .qt-doc-subtitle {
            margin-top: 0.12rem;
            color: #64748b;
            font-size: 0.46rem;
            line-height: 1.35;
        }

        .crm-quotation-templates .qt-chip-row {
            display: flex;
            align-items: center;
            gap: 0.24rem;
            flex-wrap: wrap;
        }

        .crm-quotation-templates .qt-doc-chip {
            padding: 0.14rem 0.26rem;
            border-radius: 999px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            font-size: 0.37rem;
            line-height: 1;
            color: #475569;
            font-weight: 700;
        }

        .crm-quotation-templates .qt-meta-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 0.24rem;
            margin-top: 0.42rem;
        }

        .crm-quotation-templates .qt-meta-item {
            background: #f8fafc;
            border: 1px solid #edf2f7;
            border-radius: 7px;
            padding: 0.28rem 0.22rem;
            text-align: center;
        }

        .crm-quotation-templates .qt-meta-label {
            display: block;
            font-size: 0.34rem;
            line-height: 1.1;
            font-weight: 700;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }

        .crm-quotation-templates .qt-meta-value {
            display: block;
            margin-top: 0.11rem;
            font-size: 0.38rem;
            color: #0f172a;
            font-weight: 700;
            line-height: 1.2;
        }

        .crm-quotation-templates .qt-section-title {
            margin: 0 0 0.18rem;
            font-size: 0.4rem;
            line-height: 1.2;
            color: #475569;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        .crm-quotation-templates .qt-list-lines {
            display: flex;
            flex-direction: column;
            gap: 0.18rem;
        }

        .crm-quotation-templates .qt-line {
            height: 4px;
            background: #e2e8f0;
            border-radius: 999px;
        }

        .crm-quotation-templates .qt-line.short {
            width: 68%;
        }

        .crm-quotation-templates .qt-line.mid {
            width: 84%;
        }

        .crm-quotation-templates .qt-line.soft {
            background: #d6deea;
        }

        .crm-quotation-templates .qt-price-bar {
            margin-top: auto;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.35rem;
            padding-top: 0.34rem;
            border-top: 1px solid #edf2f7;
        }

        .crm-quotation-templates .qt-price-label {
            font-size: 0.36rem;
            color: #64748b;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.06em;
        }

        .crm-quotation-templates .qt-price-value {
            font-size: 0.66rem;
            color: #0f172a;
            font-weight: 800;
            letter-spacing: -0.03em;
        }

        .crm-quotation-templates .qt-doc-footer {
            margin-top: auto;
            padding: 0.3rem 0.62rem 0.38rem;
            border-top: 1px solid #edf2f7;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 0.3rem;
        }

        .crm-quotation-templates .qt-doc-footer .qt-line {
            height: 3px;
        }

        .crm-quotation-templates .qt-doc-footer-left {
            flex: 1 1 auto;
        }

        .crm-quotation-templates .qt-doc-footer-badge {
            flex-shrink: 0;
            padding: 0.13rem 0.26rem;
            font-size: 0.34rem;
            font-weight: 700;
            border-radius: 999px;
            background: #f8fafc;
            color: #475569;
            border: 1px solid #e2e8f0;
        }

        .crm-quotation-templates .qt-doc.classic .qt-brand-mark,
        .crm-quotation-templates .qt-doc.classic .qt-doc-footer-badge {
            background-color: #2563eb;
            color: #fff;
            border-color: #2563eb;
        }

        .crm-quotation-templates .qt-doc.modern .qt-brand-mark,
        .crm-quotation-templates .qt-doc.modern .qt-doc-footer-badge {
            background-color: #0f766e;
            color: #fff;
            border-color: #0f766e;
        }

        .crm-quotation-templates .qt-doc.executive .qt-brand-mark,
        .crm-quotation-templates .qt-doc.executive .qt-doc-footer-badge {
            background-color: #b45309;
            color: #fff;
            border-color: #b45309;
        }

        .crm-quotation-templates .qt-doc.minimal .qt-brand-mark,
        .crm-quotation-templates .qt-doc.minimal .qt-doc-footer-badge {
            background-color: #334155;
            color: #fff;
            border-color: #334155;
        }

        .crm-quotation-templates .qt-doc.journal .qt-brand-mark,
        .crm-quotation-templates .qt-doc.journal .qt-doc-footer-badge {
            background-color: #7c3aed;
            color: #fff;
            border-color: #7c3aed;
        }

        .crm-quotation-templates .qt-doc.classic .qt-hero {
            position: relative;
            height: 36%;
        }

        .crm-quotation-templates .qt-doc.classic .qt-hero::after {
            content: "";
            position: absolute;
            inset: 0;
            background: linear-gradient(180deg, rgba(15, 23, 42, 0.08), rgba(15, 23, 42, 0.36));
        }

        .crm-quotation-templates .qt-doc.classic .qt-hero-copy {
            position: absolute;
            left: 0.62rem;
            right: 0.62rem;
            bottom: 0.58rem;
            z-index: 2;
            color: #fff;
        }

        .crm-quotation-templates .qt-doc.classic .qt-doc-title {
            font-size: 0.95rem;
            color: #fff;
        }

        .crm-quotation-templates .qt-doc.classic .qt-doc-subtitle {
            color: rgba(255, 255, 255, 0.9);
            font-size: 0.44rem;
        }

        .crm-quotation-templates .qt-doc.classic .qt-doc-content {
            flex: 1 1 auto;
            padding: 0.54rem 0.62rem 0.55rem;
            display: flex;
            flex-direction: column;
        }

        .crm-quotation-templates .qt-doc.modern .qt-doc-body {
            flex-direction: row;
        }

        .crm-quotation-templates .qt-doc.modern .qt-left-panel {
            width: 42%;
            min-width: 42%;
            display: flex;
            flex-direction: column;
            background: linear-gradient(180deg, #eff6ff 0%, #f8fafc 100%);
            border-right: 1px solid #edf2f7;
        }

        .crm-quotation-templates .qt-doc.modern .qt-side-photo {
            height: 44%;
        }

        .crm-quotation-templates .qt-doc.modern .qt-left-copy {
            padding: 0.48rem 0.45rem 0.42rem;
        }

        .crm-quotation-templates .qt-doc.modern .qt-doc-title {
            font-size: 0.78rem;
        }

        .crm-quotation-templates .qt-doc.modern .qt-right-panel {
            flex: 1 1 auto;
            display: flex;
            flex-direction: column;
            padding: 0.5rem 0.56rem 0.48rem;
        }

        .crm-quotation-templates .qt-doc.modern .qt-mini-photos {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0.22rem;
            margin-top: 0.3rem;
        }

        .crm-quotation-templates .qt-doc.modern .qt-mini-photo {
            height: 1.65rem;
            border-radius: 8px;
        }

        .crm-quotation-templates .qt-doc.executive .qt-hero {
            height: 31%;
            position: relative;
            background: linear-gradient(135deg, #10213f 0%, #1d4ed8 68%, #f59e0b 100%);
        }

        .crm-quotation-templates .qt-doc.executive .qt-hero::before {
            content: "";
            position: absolute;
            top: -0.35rem;
            right: 0.6rem;
            width: 0.24rem;
            height: calc(100% + 0.7rem);
            border-radius: 999px;
            background: rgba(245, 158, 11, 0.88);
        }

        .crm-quotation-templates .qt-doc.executive .qt-hero-grid {
            position: relative;
            z-index: 1;
            display: flex;
            align-items: stretch;
            gap: 0.4rem;
            padding: 0.56rem 0.62rem 0.52rem;
            height: 100%;
        }

        .crm-quotation-templates .qt-doc.executive .qt-hero-copy {
            flex: 1 1 auto;
            color: #fff;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }

        .crm-quotation-templates .qt-doc.executive .qt-doc-title {
            font-size: 0.82rem;
            color: #fff;
        }

        .crm-quotation-templates .qt-doc.executive .qt-doc-subtitle {
            color: rgba(255, 255, 255, 0.88);
            font-size: 0.42rem;
        }

        .crm-quotation-templates .qt-doc.executive .qt-side-photo {
            width: 33%;
            border-radius: 10px;
        }

        .crm-quotation-templates .qt-doc.executive .qt-doc-content {
            flex: 1 1 auto;
            display: flex;
            flex-direction: column;
            padding: 0.54rem 0.62rem 0.54rem;
        }

        .crm-quotation-templates .qt-doc.minimal .qt-hero {
            height: 28%;
            padding: 0.54rem 0.62rem 0.2rem;
            background: #fff;
            border-bottom: 1px solid #edf2f7;
        }

        .crm-quotation-templates .qt-doc.minimal .qt-doc-title {
            font-size: 0.82rem;
        }

        .crm-quotation-templates .qt-doc.minimal .qt-round-photo {
            width: 2.6rem;
            height: 2.6rem;
            border-radius: 50%;
            margin: 0.38rem auto 0.32rem;
            border: 4px solid #fff;
            box-shadow: 0 6px 14px rgba(15, 23, 42, 0.08);
        }

        .crm-quotation-templates .qt-doc.minimal .qt-doc-content {
            flex: 1 1 auto;
            display: flex;
            flex-direction: column;
            padding: 0.42rem 0.62rem 0.54rem;
        }

        .crm-quotation-templates .qt-doc.minimal .qt-doc-card {
            border: 1px solid #edf2f7;
            background: #f8fafc;
            border-radius: 9px;
            padding: 0.32rem 0.34rem;
            margin-bottom: 0.3rem;
        }

        .crm-quotation-templates .qt-doc.journal .qt-hero {
            position: relative;
            height: 35%;
        }

        .crm-quotation-templates .qt-doc.journal .qt-hero img {
            object-position: center center;
            filter: saturate(1.06);
        }

        .crm-quotation-templates .qt-doc.journal .qt-hero::after {
            content: "";
            position: absolute;
            inset: 0;
            background: linear-gradient(180deg, rgba(124, 58, 237, 0.08), rgba(15, 23, 42, 0.3));
        }

        .crm-quotation-templates .qt-doc.journal .qt-hero-copy {
            position: absolute;
            left: 0.56rem;
            right: 0.56rem;
            top: 0.58rem;
            z-index: 1;
            background: rgba(255, 255, 255, 0.84);
            border-radius: 10px;
            padding: 0.42rem 0.45rem;
            backdrop-filter: blur(4px);
        }

        .crm-quotation-templates .qt-doc.journal .qt-doc-title {
            font-size: 0.8rem;
        }

        .crm-quotation-templates .qt-doc.journal .qt-doc-content {
            flex: 1 1 auto;
            display: flex;
            flex-direction: column;
            padding: 0.5rem 0.58rem 0.54rem;
        }

        .crm-quotation-templates .qt-doc.journal .qt-story-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0.26rem;
            margin-top: 0.32rem;
            margin-bottom: 0.3rem;
        }

        .crm-quotation-templates .qt-doc.journal .qt-mini-photo {
            height: 1.55rem;
            border-radius: 8px;
        }

        .crm-quotation-templates .qt-card-body {
            display: flex;
            flex-direction: column;
            flex: 1 1 auto;
            gap: 0.42rem;
            padding: 0.8rem 0.84rem 0.68rem;
        }

        .crm-quotation-templates .qt-card-title {
            margin: 0;
            font-size: 1rem;
            line-height: 1.2;
            font-weight: 700;
            color: #0f172a;
        }

        .crm-quotation-templates .qt-card-desc {
            margin: 0;
            min-height: 2.7rem;
            font-size: 0.86rem;
            line-height: 1.45;
            color: #64748b;
        }

        .crm-quotation-templates .qt-badges {
            display: flex;
            flex-wrap: wrap;
            gap: 0.38rem;
            margin-top: auto;
        }

        .crm-quotation-templates .qt-pill {
            display: inline-flex;
            align-items: center;
            padding: 0.24rem 0.5rem;
            border-radius: 999px;
            border: 1px solid #e2e8f0;
            background: #f8fafc;
            color: #475569;
            font-size: 0.7rem;
            line-height: 1;
            font-weight: 700;
        }

        .crm-quotation-templates .qt-card-footer {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 0.35rem;
            padding: 0.72rem 0.72rem 0.78rem;
            border-top: 1px solid #edf2f7;
        }

        .crm-quotation-templates .qt-action {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.34rem;
            min-height: 36px;
            border: 1px solid transparent;
            border-radius: 9px;
            background: #f8fafc;
            color: #4f46e5;
            font-size: 0.77rem;
            font-weight: 600;
            text-decoration: none;
            transition: all 0.16s ease;
        }

        .crm-quotation-templates .qt-action i {
            font-size: 0.82rem;
        }

        .crm-quotation-templates .qt-action:hover {
            color: #4338ca;
            background: #eef2ff;
            border-color: #c7d2fe;
            text-decoration: none;
        }

        .crm-quotation-templates .qt-action.delete {
            color: #dc2626;
        }

        .crm-quotation-templates .qt-action.delete:hover {
            background: #fef2f2;
            border-color: #fecaca;
            color: #b91c1c;
        }

        .crm-quotation-templates .qt-empty {
            display: none;
            padding: 2rem 1rem 2.2rem;
            text-align: center;
            color: #64748b;
        }

        .crm-quotation-templates .qt-grid.list-view {
            grid-template-columns: 1fr;
        }

        .crm-quotation-templates .qt-grid.list-view .qt-card {
            display: grid;
            grid-template-columns: 245px minmax(0, 1fr) 280px;
            align-items: stretch;
        }

        .crm-quotation-templates .qt-grid.list-view .qt-preview-wrap,
        .crm-quotation-templates .qt-grid.list-view .qt-card-body,
        .crm-quotation-templates .qt-grid.list-view .qt-card-footer {
            border-top: 0;
        }

        .crm-quotation-templates .qt-grid.list-view .qt-preview-wrap {
            border-right: 1px solid #edf2f7;
            border-bottom: 0;
        }

        .crm-quotation-templates .qt-grid.list-view .qt-card-footer {
            align-content: center;
            border-left: 1px solid #edf2f7;
            padding: 0.8rem;
        }

        @media (max-width: 1599.98px) {
            .crm-quotation-templates .qt-grid {
                grid-template-columns: repeat(4, minmax(0, 1fr));
            }
        }

        @media (max-width: 1299.98px) {
            .crm-quotation-templates .qt-grid {
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }
        }

        @media (max-width: 991.98px) {
            .crm-quotation-templates .qt-topbar,
            .crm-quotation-templates .qt-toolbar {
                flex-direction: column;
                align-items: stretch;
            }

            .crm-quotation-templates .qt-toolbar-right {
                margin-left: 0;
                width: 100%;
            }

            .crm-quotation-templates .qt-search {
                max-width: none;
            }

            .crm-quotation-templates .qt-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .crm-quotation-templates .qt-grid.list-view .qt-card {
                grid-template-columns: 220px minmax(0, 1fr);
            }

            .crm-quotation-templates .qt-grid.list-view .qt-card-footer {
                grid-column: 1 / -1;
                border-left: 0;
                border-top: 1px solid #edf2f7;
            }
        }

        @media (max-width: 767.98px) {
            .crm-quotation-templates .content-wrapper > .content {
                padding-left: 0.55rem;
                padding-right: 0.55rem;
            }

            .crm-quotation-templates .qt-topbar,
            .crm-quotation-templates .qt-toolbar,
            .crm-quotation-templates .qt-board {
                border-radius: 12px;
            }

            .crm-quotation-templates .qt-title {
                font-size: 1.18rem;
            }

            .crm-quotation-templates .qt-grid {
                grid-template-columns: 1fr;
            }

            .crm-quotation-templates .qt-grid.list-view .qt-card {
                display: flex;
                flex-direction: column;
            }

            .crm-quotation-templates .qt-grid.list-view .qt-preview-wrap {
                border-right: 0;
                border-bottom: 1px solid #edf2f7;
            }

            .crm-quotation-templates .qt-card-footer {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }
    </style>
</head>
<body class="hold-transition sidebar-mini layout-fixed page-bg crm-quotation-templates">
<div class="wrapper">
    <?php include __DIR__ . '/../includes/top-header.php'; ?>
    <?php include __DIR__ . '/../includes/sidebar.php'; ?>

    <div class="content-wrapper">
        <section class="content pt-3">
            <div class="container-fluid">
                <div class="qt-page">
                    <div class="qt-topbar">
                        <div class="qt-head">
                            <span class="qt-icon"><i class="fas fa-layer-group"></i></span>
                            <div>
                                <h1 class="qt-title">Quotation Templates</h1>
                                <p class="qt-subtitle">Professional quotation layouts for travel proposals, package presentations, and customer-ready offers.</p>
                            </div>
                        </div>
                        <button type="button" class="btn qt-create-btn">
                            <i class="fas fa-plus mr-2"></i>Create Template
                        </button>
                    </div>

                    <div class="qt-toolbar">
                        <div class="qt-toolbar-right">
                            <label class="qt-search" for="qtTemplateSearch">
                                <i class="fas fa-search"></i>
                                <input type="text" id="qtTemplateSearch" placeholder="Search templates...">
                            </label>
                            <div class="qt-view-toggle" role="group" aria-label="Template view toggle">
                                <button type="button" class="qt-view-btn active" data-view="grid" title="Grid view">
                                    <i class="fas fa-th-large"></i>
                                </button>
                                <button type="button" class="qt-view-btn" data-view="list" title="List view">
                                    <i class="fas fa-list"></i>
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="qt-board">
                        <div class="qt-grid" id="qtTemplateGrid">
                            <?php foreach ($templates as $template) {
                                $searchText = strtolower(
                                    ($template['name'] ?? '') . ' ' .
                                    ($template['description'] ?? '') . ' ' .
                                    ($template['destination'] ?? '') . ' ' .
                                    ($template['layout'] ?? '')
                                );
                                $docClass = (string) ($template['accent'] ?? 'classic');
                                ?>
                                <article class="qt-card"
                                         data-owner="<?= htmlspecialchars((string) $template['owner']) ?>"
                                         data-search="<?= htmlspecialchars($searchText) ?>">
                                    <div class="qt-preview-wrap">
                                        <?php if (!empty($template['is_default'])) { ?>
                                            <span class="qt-default-badge"><i class="fas fa-star"></i> Default</span>
                                        <?php } ?>

                                        <div class="qt-preview">
                                            <div class="qt-doc <?= htmlspecialchars($docClass) ?>">
                                                <div class="qt-doc-topbar">
                                                    <div class="qt-brand">
                                                        <span class="qt-brand-mark">MZ</span>
                                                        <span class="qt-brand-name">Multizone Travels</span>
                                                    </div>
                                                    <span class="qt-doc-tag">Quotation</span>
                                                </div>

                                                <?php if ($docClass === 'modern') { ?>
                                                    <div class="qt-doc-body">
                                                        <div class="qt-left-panel">
                                                            <div class="qt-side-photo">
                                                                <img src="<?= htmlspecialchars((string) $template['image']) ?>" alt="<?= htmlspecialchars((string) $template['destination']) ?>">
                                                            </div>
                                                            <div class="qt-left-copy">
                                                                <h3 class="qt-doc-title"><?= htmlspecialchars((string) $template['destination']) ?></h3>
                                                                <div class="qt-doc-subtitle">Clean modular proposal with a strong visual entry point.</div>
                                                            </div>
                                                        </div>
                                                        <div class="qt-right-panel">
                                                            <div class="qt-chip-row">
                                                                <span class="qt-doc-chip"><?= htmlspecialchars((string) $template['duration']) ?></span>
                                                                <span class="qt-doc-chip"><?= htmlspecialchars((string) $template['travelers']) ?></span>
                                                            </div>
                                                            <div class="qt-meta-grid">
                                                                <div class="qt-meta-item">
                                                                    <span class="qt-meta-label">Stay</span>
                                                                    <span class="qt-meta-value">4 Star</span>
                                                                </div>
                                                                <div class="qt-meta-item">
                                                                    <span class="qt-meta-label">Meals</span>
                                                                    <span class="qt-meta-value">Breakfast</span>
                                                                </div>
                                                                <div class="qt-meta-item">
                                                                    <span class="qt-meta-label">Transfers</span>
                                                                    <span class="qt-meta-value">Private</span>
                                                                </div>
                                                            </div>
                                                            <div style="margin-top:0.34rem;">
                                                                <div class="qt-section-title">Highlights</div>
                                                                <div class="qt-list-lines">
                                                                    <span class="qt-line mid"></span>
                                                                    <span class="qt-line short soft"></span>
                                                                    <span class="qt-line"></span>
                                                                </div>
                                                            </div>
                                                            <div class="qt-mini-photos">
                                                                <div class="qt-mini-photo"><img src="<?= htmlspecialchars((string) $template['image_alt']) ?>" alt=""></div>
                                                                <div class="qt-mini-photo"><img src="<?= htmlspecialchars((string) $template['image']) ?>" alt=""></div>
                                                            </div>
                                                            <div class="qt-price-bar">
                                                                <div>
                                                                    <div class="qt-price-label">Starting From</div>
                                                                    <div class="qt-price-value">$1,450</div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                <?php } elseif ($docClass === 'executive') { ?>
                                                    <div class="qt-hero">
                                                        <div class="qt-hero-grid">
                                                            <div class="qt-hero-copy">
                                                                <h3 class="qt-doc-title">Executive Travel Quotation</h3>
                                                                <div class="qt-doc-subtitle"><?= htmlspecialchars((string) $template['destination']) ?> curated with premium stay and concierge-style pacing.</div>
                                                            </div>
                                                            <div class="qt-side-photo">
                                                                <img src="<?= htmlspecialchars((string) $template['image']) ?>" alt="<?= htmlspecialchars((string) $template['destination']) ?>">
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="qt-doc-content">
                                                        <div class="qt-chip-row">
                                                            <span class="qt-doc-chip"><?= htmlspecialchars((string) $template['duration']) ?></span>
                                                            <span class="qt-doc-chip"><?= htmlspecialchars((string) $template['travelers']) ?></span>
                                                        </div>
                                                        <div class="qt-meta-grid">
                                                            <div class="qt-meta-item">
                                                                <span class="qt-meta-label">Theme</span>
                                                                <span class="qt-meta-value">Luxury</span>
                                                            </div>
                                                            <div class="qt-meta-item">
                                                                <span class="qt-meta-label">Hotel</span>
                                                                <span class="qt-meta-value">5 Star</span>
                                                            </div>
                                                            <div class="qt-meta-item">
                                                                <span class="qt-meta-label">Support</span>
                                                                <span class="qt-meta-value">24/7</span>
                                                            </div>
                                                        </div>
                                                        <div style="margin-top:0.36rem;">
                                                            <div class="qt-section-title">Included</div>
                                                            <div class="qt-list-lines">
                                                                <span class="qt-line"></span>
                                                                <span class="qt-line short"></span>
                                                                <span class="qt-line mid soft"></span>
                                                                <span class="qt-line short soft"></span>
                                                            </div>
                                                        </div>
                                                        <div class="qt-price-bar">
                                                            <div>
                                                                <div class="qt-price-label">Estimated Budget</div>
                                                                <div class="qt-price-value">$2,980</div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                <?php } elseif ($docClass === 'minimal') { ?>
                                                    <div class="qt-hero">
                                                        <h3 class="qt-doc-title">Minimal Proposal</h3>
                                                        <div class="qt-doc-subtitle">A concise layout focused on essentials, clarity, and approval speed.</div>
                                                    </div>
                                                    <div class="qt-round-photo">
                                                        <img src="<?= htmlspecialchars((string) $template['image']) ?>" alt="<?= htmlspecialchars((string) $template['destination']) ?>">
                                                    </div>
                                                    <div class="qt-doc-content">
                                                        <div class="qt-doc-card">
                                                            <div class="qt-section-title">Destination</div>
                                                            <div class="qt-price-value" style="font-size:0.58rem; color:#0f172a;"><?= htmlspecialchars((string) $template['destination']) ?></div>
                                                        </div>
                                                        <div class="qt-chip-row" style="margin-bottom:0.3rem;">
                                                            <span class="qt-doc-chip"><?= htmlspecialchars((string) $template['duration']) ?></span>
                                                            <span class="qt-doc-chip"><?= htmlspecialchars((string) $template['travelers']) ?></span>
                                                        </div>
                                                        <div class="qt-section-title">Overview</div>
                                                        <div class="qt-list-lines">
                                                            <span class="qt-line mid"></span>
                                                            <span class="qt-line short soft"></span>
                                                            <span class="qt-line"></span>
                                                        </div>
                                                        <div class="qt-price-bar">
                                                            <div>
                                                                <div class="qt-price-label">Total Estimate</div>
                                                                <div class="qt-price-value">$1,120</div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                <?php } elseif ($docClass === 'journal') { ?>
                                                    <div class="qt-hero">
                                                        <img src="<?= htmlspecialchars((string) $template['image']) ?>" alt="<?= htmlspecialchars((string) $template['destination']) ?>">
                                                        <div class="qt-hero-copy">
                                                            <h3 class="qt-doc-title"><?= htmlspecialchars((string) $template['destination']) ?></h3>
                                                            <div class="qt-doc-subtitle">Editorial-inspired quotation with strong story flow and visual stops.</div>
                                                        </div>
                                                    </div>
                                                    <div class="qt-doc-content">
                                                        <div class="qt-chip-row">
                                                            <span class="qt-doc-chip"><?= htmlspecialchars((string) $template['duration']) ?></span>
                                                            <span class="qt-doc-chip"><?= htmlspecialchars((string) $template['travelers']) ?></span>
                                                        </div>
                                                        <div class="qt-story-grid">
                                                            <div class="qt-mini-photo"><img src="<?= htmlspecialchars((string) $template['image_alt']) ?>" alt=""></div>
                                                            <div class="qt-mini-photo"><img src="<?= htmlspecialchars((string) $template['image']) ?>" alt=""></div>
                                                        </div>
                                                        <div class="qt-section-title">Trip Story</div>
                                                        <div class="qt-list-lines">
                                                            <span class="qt-line"></span>
                                                            <span class="qt-line mid soft"></span>
                                                            <span class="qt-line short"></span>
                                                        </div>
                                                        <div class="qt-price-bar">
                                                            <div>
                                                                <div class="qt-price-label">Package Value</div>
                                                                <div class="qt-price-value">$2,240</div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                <?php } else { ?>
                                                    <div class="qt-hero">
                                                        <img src="<?= htmlspecialchars((string) $template['image']) ?>" alt="<?= htmlspecialchars((string) $template['destination']) ?>">
                                                        <div class="qt-hero-copy">
                                                            <h3 class="qt-doc-title"><?= htmlspecialchars((string) $template['destination']) ?></h3>
                                                            <div class="qt-doc-subtitle">Elegant cover page with hero photography and structured proposal content.</div>
                                                        </div>
                                                    </div>
                                                    <div class="qt-doc-content">
                                                        <div class="qt-chip-row">
                                                            <span class="qt-doc-chip"><?= htmlspecialchars((string) $template['duration']) ?></span>
                                                            <span class="qt-doc-chip"><?= htmlspecialchars((string) $template['travelers']) ?></span>
                                                        </div>
                                                        <div class="qt-meta-grid">
                                                            <div class="qt-meta-item">
                                                                <span class="qt-meta-label">Stay</span>
                                                                <span class="qt-meta-value">Resort</span>
                                                            </div>
                                                            <div class="qt-meta-item">
                                                                <span class="qt-meta-label">Meals</span>
                                                                <span class="qt-meta-value">MAP</span>
                                                            </div>
                                                            <div class="qt-meta-item">
                                                                <span class="qt-meta-label">Transfers</span>
                                                                <span class="qt-meta-value">Shared</span>
                                                            </div>
                                                        </div>
                                                        <div style="margin-top:0.34rem;">
                                                            <div class="qt-section-title">Inclusions</div>
                                                            <div class="qt-list-lines">
                                                                <span class="qt-line"></span>
                                                                <span class="qt-line short"></span>
                                                                <span class="qt-line mid soft"></span>
                                                            </div>
                                                        </div>
                                                        <div class="qt-price-bar">
                                                            <div>
                                                                <div class="qt-price-label">From</div>
                                                                <div class="qt-price-value">$1,680</div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                <?php } ?>

                                                <div class="qt-doc-footer">
                                                    <div class="qt-doc-footer-left">
                                                        <div class="qt-list-lines">
                                                            <span class="qt-line short soft"></span>
                                                            <span class="qt-line mid"></span>
                                                        </div>
                                                    </div>
                                                    <span class="qt-doc-footer-badge"><?= htmlspecialchars((string) $template['layout']) ?></span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="qt-card-body">
                                        <h2 class="qt-card-title"><?= htmlspecialchars((string) $template['name']) ?></h2>
                                        <p class="qt-card-desc"><?= htmlspecialchars((string) $template['description']) ?></p>
                                        <div class="qt-badges">
                                            <span class="qt-pill"><?= htmlspecialchars((string) $template['size']) ?></span>
                                            <span class="qt-pill"><?= htmlspecialchars((string) $template['layout']) ?></span>
                                        </div>
                                    </div>

                                    <div class="qt-card-footer">
                                        <?php $isClassicBlue = strtolower(trim((string) ($template['name'] ?? ''))) === 'classic blue'; ?>
                                        <a href="<?= $isClassicBlue ? 'crm/quotation_template_preview.php' : 'javascript:void(0)' ?>" class="qt-action" title="Preview template">
                                            <i class="far fa-eye"></i>
                                            <span>Preview</span>
                                        </a>
                                        <a href="javascript:void(0)" class="qt-action" title="Edit template">
                                            <i class="far fa-pen-to-square"></i>
                                            <span>Edit</span>
                                        </a>
                                        <a href="javascript:void(0)" class="qt-action" title="Copy template">
                                            <i class="far fa-copy"></i>
                                            <span>Copy</span>
                                        </a>
                                        <a href="javascript:void(0)" class="qt-action delete" title="Delete template">
                                            <i class="far fa-trash-can"></i>
                                            <span>Delete</span>
                                        </a>
                                    </div>
                                </article>
                            <?php } ?>
                        </div>

                        <div class="qt-empty" id="qtEmptyState">
                            <i class="fas fa-search-minus mb-2" style="font-size: 1.3rem;"></i>
                            <div>No quotation templates matched your search.</div>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer-links.php'; ?>
<script>
$(function () {
    var csrfToken = <?= json_encode($csrfToken) ?>;
    var $grid = $('#qtTemplateGrid');
    var $cards = $grid.find('.qt-card');
    var $search = $('#qtTemplateSearch');
    var $empty = $('#qtEmptyState');

    function applyTemplateFilters() {
        var term = String($search.val() || '').toLowerCase().trim();
        var visibleCount = 0;

        $cards.each(function () {
            var $card = $(this);
            var haystack = String($card.data('search') || '');
            var searchMatch = term === '' || haystack.indexOf(term) !== -1;
            var show = searchMatch;

            $card.toggle(show);
            if (show) {
                visibleCount++;
            }
        });

        $empty.toggle(visibleCount === 0);
    }

    $search.on('input', applyTemplateFilters);

    $('.qt-view-btn').on('click', function () {
        var view = String($(this).data('view') || 'grid');
        $('.qt-view-btn').removeClass('active');
        $(this).addClass('active');
        $grid.toggleClass('list-view', view === 'list');
    });

    $(document).on('click', '.js-qt-action', function (e) {
        e.preventDefault();
        var $btn = $(this);
        var action = String($btn.data('action') || '');
        var id = parseInt($btn.data('id'), 10) || 0;
        if (!action || !id) {
            return;
        }
        if (action === 'delete' && !window.confirm('Delete this quotation template?')) {
            return;
        }
        $.ajax({
            url: 'crm/ajax/quotation_template_action.php',
            type: 'POST',
            dataType: 'json',
            data: {
                csrf_token: csrfToken,
                action: action,
                id: id
            }
        }).done(function (res) {
            if (res && res.success) {
                window.location.reload();
                return;
            }
            window.alert((res && res.message) ? res.message : 'Action failed.');
        }).fail(function () {
            window.alert('Action failed.');
        });
    });

    applyTemplateFilters();
});
</script>
</body>
</html>
