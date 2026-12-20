<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/includes/quote_cover_db.php';
require_once __DIR__ . '/includes/quote_service_icons_db.php';

crmEnsureQuoteCoverPagesTable($conn);
crmEnsureQuoteServiceIconsTable($conn);
$coverPages = crmQuoteCoverPagesList($conn);
$serviceIcons = crmQuoteServiceIconsList($conn);
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <base href="../">
    <title>Quote Cover Pages</title>
    <?php include __DIR__ . '/../includes/header-links.php'; ?>
    <link rel="stylesheet" href="plugins/sweetalert2/sweetalert2.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@600;700&family=Cormorant+Garamond:wght@600;700&family=Dancing+Script:wght@600;700&family=Great+Vibes&family=Lora:wght@600;700&family=Merriweather:wght@700&family=Montserrat:wght@500;600;700&family=Oswald:wght@500;600&family=Pacifico&family=Playfair+Display:wght@600;700&family=Poppins:wght@500;600;700&family=Roboto:wght@500;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="crm/assets/quotation_cover_design.css?v=3">
    <link rel="stylesheet" href="crm/assets/quote_cover_designer.css?v=3">
    <style>
        .crm-quote-cover-pages .content-wrapper > .content {
            background: #f6f7f9;
            min-height: calc(100vh - 57px);
            padding: 1.15rem 1rem 1.4rem;
        }

        .crm-quote-cover-pages .qcp-page {
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }

        .crm-quote-cover-pages .qcp-topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 1rem;
        }

        .crm-quote-cover-pages .qcp-title {
            margin: 0;
            font-size: 1.7rem;
            line-height: 1.15;
            font-weight: 700;
            color: #111827;
            letter-spacing: -0.02em;
        }

        .crm-quote-cover-pages .qcp-add-btn {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            height: 42px;
            padding: 0 1rem;
            border: 0;
            border-radius: 10px;
            background: #c4121a;
            color: #fff;
            font-weight: 600;
            box-shadow: 0 10px 18px rgba(196, 18, 26, 0.22);
            transition: transform 0.16s ease, box-shadow 0.16s ease, background 0.16s ease;
        }

        .crm-quote-cover-pages .qcp-add-btn:hover,
        .crm-quote-cover-pages .qcp-add-btn:focus {
            background: #a50f16;
            color: #fff;
            transform: translateY(-1px);
            box-shadow: 0 14px 22px rgba(196, 18, 26, 0.28);
        }

        .crm-quote-cover-pages .qcp-top-actions {
            display: flex;
            align-items: center;
            gap: 0.55rem;
            flex-wrap: wrap;
            justify-content: flex-end;
        }

        .crm-quote-cover-pages .qcp-icons-btn {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            height: 42px;
            padding: 0 0.95rem;
            border: 1px solid #f0c2c5;
            border-radius: 10px;
            background: #fff;
            color: #c4121a;
            font-weight: 600;
            box-shadow: 0 6px 14px rgba(15, 23, 42, 0.05);
        }

        .crm-quote-cover-pages .qcp-icons-btn:hover,
        .crm-quote-cover-pages .qcp-icons-btn:focus {
            background: #fff1f2;
            color: #a50f16;
            border-color: #e7a0a4;
        }

        .crm-quote-cover-pages .qsi-hint {
            margin: 0 0 0.85rem;
            color: #6b7280;
            font-size: 0.84rem;
        }

        .crm-quote-cover-pages .qsi-providers {
            margin: 0 0 0.9rem;
            padding: 0.7rem 0.75rem 0.65rem;
            border: 1px solid #f3d5d7;
            border-radius: 12px;
            background: #fff7f7;
        }

        .crm-quote-cover-pages .qsi-providers-title {
            margin: 0 0 0.5rem;
            color: #111827;
            font-size: 0.82rem;
            font-weight: 700;
        }

        .crm-quote-cover-pages .qsi-provider-row {
            display: flex;
            flex-wrap: nowrap;
            align-items: center;
            gap: 0.45rem;
        }

        .crm-quote-cover-pages .qsi-provider-link {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            height: 32px;
            padding: 0 0.65rem;
            border: 1px solid #f0c2c5;
            border-radius: 999px;
            background: #fff;
            color: #9f1239;
            font-size: 0.78rem;
            font-weight: 600;
            text-decoration: none;
            white-space: nowrap;
            transition: background 0.16s ease, border-color 0.16s ease, color 0.16s ease, box-shadow 0.16s ease;
        }

        .crm-quote-cover-pages .qsi-provider-link:hover,
        .crm-quote-cover-pages .qsi-provider-link:focus {
            background: #fff1f2;
            border-color: #c4121a;
            color: #c4121a;
            text-decoration: none;
            box-shadow: 0 4px 10px rgba(196, 18, 26, 0.12);
        }

        .crm-quote-cover-pages .qsi-provider-link img {
            width: 16px;
            height: 16px;
            object-fit: contain;
            display: block;
        }

        .crm-quote-cover-pages .qsi-provider-link .fa-external-link-alt {
            font-size: 0.62rem;
            opacity: 0.75;
        }

        @media (max-width: 575.98px) {
            .crm-quote-cover-pages .qsi-provider-row {
                flex-wrap: wrap;
            }
        }

        .crm-quote-cover-pages .qsi-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 0.7rem;
        }

        .crm-quote-cover-pages .qsi-card {
            border: 1px solid #f1d4d6;
            border-radius: 12px;
            background: #fff;
            padding: 0.7rem;
            display: flex;
            flex-direction: column;
            gap: 0.55rem;
            min-width: 0;
        }

        .crm-quote-cover-pages .qsi-name {
            margin: 0;
            font-size: 0.88rem;
            font-weight: 700;
            color: #111827;
        }

        .crm-quote-cover-pages .qsi-preview {
            width: 64px;
            height: 64px;
            margin: 0 auto;
            border-radius: 10px;
            background: #fff;
            border: 1px solid #f3f4f6;
            box-shadow: 0 6px 12px rgba(15, 23, 42, 0.08);
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
        }

        .crm-quote-cover-pages .qsi-preview img {
            display: block;
            max-width: 48px;
            max-height: 48px;
            width: auto;
            height: auto;
            object-fit: contain;
        }

        .crm-quote-cover-pages .qsi-preview .qsi-fallback {
            color: #c4121a;
            font-size: 1.15rem;
        }

        .crm-quote-cover-pages .qsi-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 0.3rem;
            justify-content: center;
        }

        .crm-quote-cover-pages .qsi-actions .btn {
            font-size: 0.72rem;
            padding: 0.18rem 0.42rem;
            border-radius: 7px;
        }

        .crm-quote-cover-pages #qsiModal .modal-dialog {
            max-width: 760px;
        }

        @media (max-width: 767.98px) {
            .crm-quote-cover-pages .qsi-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        .crm-quote-cover-pages .qcp-toolbar {
            display: flex;
            align-items: center;
            gap: 0.65rem;
        }

        .crm-quote-cover-pages .qcp-search {
            position: relative;
            width: min(280px, 100%);
            margin: 0;
        }

        .crm-quote-cover-pages .qcp-search i {
            position: absolute;
            left: 13px;
            top: 50%;
            transform: translateY(-50%);
            color: #9ca3af;
            font-size: 0.86rem;
        }

        .crm-quote-cover-pages .qcp-search input {
            width: 100%;
            height: 42px;
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            background: #fff;
            padding: 0 0.9rem 0 2.25rem;
            font-size: 0.92rem;
            color: #111827;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.03);
        }

        .crm-quote-cover-pages .qcp-search input:focus {
            outline: 0;
            border-color: #f0b4b7;
            box-shadow: 0 0 0 0.16rem rgba(196, 18, 26, 0.12);
        }

        .crm-quote-cover-pages .qcp-view-toggle {
            display: inline-flex;
            align-items: center;
            gap: 0.3rem;
        }

        .crm-quote-cover-pages .qcp-view-btn {
            width: 42px;
            height: 42px;
            border: 1px solid transparent;
            border-radius: 10px;
            background: transparent;
            color: #6b7280;
            transition: all 0.16s ease;
        }

        .crm-quote-cover-pages .qcp-view-btn.active {
            color: #c4121a;
            background: #fff1f2;
            border-color: #fecdd3;
        }

        .crm-quote-cover-pages .qcp-view-btn:hover {
            color: #c4121a;
            background: #fff;
        }

        .crm-quote-cover-pages .qcp-grid {
            display: grid;
            grid-template-columns: repeat(6, minmax(0, 1fr));
            gap: 0.75rem;
            align-items: stretch;
        }

        .crm-quote-cover-pages .qcp-card {
            display: flex;
            flex-direction: column;
            min-width: 0;
            background: #fff;
            border: 0;
            border-radius: 14px;
            overflow: hidden;
            box-shadow:
                0 1px 1px rgba(15, 23, 42, 0.03),
                0 8px 18px rgba(15, 23, 42, 0.06),
                0 18px 36px rgba(15, 23, 42, 0.05);
            transition: transform 0.18s ease, box-shadow 0.18s ease;
        }

        .crm-quote-cover-pages .qcp-card:hover {
            transform: translateY(-3px);
            box-shadow:
                0 2px 4px rgba(15, 23, 42, 0.04),
                0 14px 26px rgba(15, 23, 42, 0.08),
                0 28px 46px rgba(15, 23, 42, 0.08);
        }

        .crm-quote-cover-pages .qcp-preview {
            position: relative;
            aspect-ratio: 210 / 297;
            background: #f3f4f6;
            overflow: hidden;
        }

        .crm-quote-cover-pages .qcp-preview img.qcp-art {
            width: 100%;
            height: 100%;
            object-fit: contain;
            object-position: center;
            display: block;
            background: #f8fafc;
        }

        .crm-quote-cover-pages .qcp-preview.has-overlay::after {
            content: "";
            position: absolute;
            inset: 0;
            background: linear-gradient(180deg, rgba(255,255,255,0.78) 0%, rgba(255,255,255,0.42) 28%, rgba(255,255,255,0.08) 48%, rgba(255,255,255,0) 64%);
            pointer-events: none;
        }

        .crm-quote-cover-pages .qcp-preview.has-overlay img.qcp-art {
            object-fit: contain;
        }

        .crm-quote-cover-pages .qcp-cover-copy {
            position: absolute;
            inset: 0;
            display: flex;
            flex-direction: column;
            align-items: center;
            padding: 0.55rem 0.35rem 0;
            text-align: center;
            pointer-events: none;
            z-index: 1;
        }

        .crm-quote-cover-pages .qcp-brand {
            position: relative;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 78px;
            padding: 0.08rem 0.4rem 0.02rem;
            color: #1f2937;
            font-size: 0.46rem;
            font-weight: 700;
        }

        .crm-quote-cover-pages .qcp-brand::before,
        .crm-quote-cover-pages .qcp-brand::after {
            content: "";
            position: absolute;
            width: 16px;
            height: 10px;
            border: 1.5px solid #c4121a;
        }

        .crm-quote-cover-pages .qcp-brand::before {
            left: 0;
            top: 0;
            border-right: 0;
            border-bottom: 0;
            border-radius: 6px 0 0 0;
        }

        .crm-quote-cover-pages .qcp-brand::after {
            right: 0;
            bottom: 0;
            border-left: 0;
            border-top: 0;
            border-radius: 0 0 6px 0;
        }

        .crm-quote-cover-pages .qcp-kicker {
            margin-top: 0.55rem;
            color: #334155;
            font-size: 0.46rem;
            font-weight: 700;
            letter-spacing: 0.18em;
        }

        .crm-quote-cover-pages .qcp-kicker::before,
        .crm-quote-cover-pages .qcp-kicker::after {
            content: "";
            display: inline-block;
            width: 10px;
            height: 1px;
            margin: 0 0.25rem 0.12rem;
            background: #94a3b8;
            vertical-align: middle;
        }

        .crm-quote-cover-pages .qcp-doc-title {
            margin: 0.08rem 0 0;
            color: #0f172a;
            font-family: "Playfair Display", Georgia, serif;
            font-size: 0.78rem;
            font-weight: 700;
            letter-spacing: 0.03em;
            line-height: 1;
        }

        .crm-quote-cover-pages .qcp-script {
            margin-top: 0.08rem;
            font-family: "Great Vibes", "Segoe Script", cursive;
            font-size: 1.05rem;
            line-height: 1;
        }

        .crm-quote-cover-pages .qcp-theme-maldives .qcp-script { color: #1d4f91; }
        .crm-quote-cover-pages .qcp-theme-dubai .qcp-script { color: #9a6230; }
        .crm-quote-cover-pages .qcp-theme-switzerland .qcp-script { color: #1e3a5f; }
        .crm-quote-cover-pages .qcp-theme-bali .qcp-script { color: #1f6b45; }
        .crm-quote-cover-pages .qcp-theme-classic .qcp-script { color: #9f1239; }

        .crm-quote-cover-pages .qcp-card-body {
            display: flex;
            flex-direction: column;
            gap: 0.05rem;
            padding: 0.48rem 0.55rem 0.15rem;
        }

        .crm-quote-cover-pages .qcp-name-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.3rem;
        }

        .crm-quote-cover-pages .qcp-card-title {
            margin: 0;
            color: #111827;
            font-size: 0.78rem;
            font-weight: 700;
            line-height: 1.25;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .crm-quote-cover-pages .qcp-default-badge {
            flex-shrink: 0;
            padding: 0.08rem 0.34rem;
            border-radius: 999px;
            background: #fff1f2;
            color: #c4121a;
            font-size: 0.62rem;
            font-weight: 700;
        }

        .crm-quote-cover-pages .qcp-destination {
            margin: 0;
            color: #6b7280;
            font-size: 0.7rem;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .crm-quote-cover-pages .qcp-actions {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-top: auto;
            padding: 0.2rem 0.28rem 0.38rem;
        }

        .crm-quote-cover-pages .qcp-action {
            width: 26px;
            height: 26px;
            border: 0;
            border-radius: 7px;
            background: transparent;
            color: #4b5563;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.78rem;
            transition: background 0.15s ease, color 0.15s ease;
        }

        .crm-quote-cover-pages .qcp-action:hover,
        .crm-quote-cover-pages .qcp-action:focus {
            background: #f8fafc;
            color: #c4121a;
            outline: 0;
        }

        .crm-quote-cover-pages .qcp-action.is-default,
        .crm-quote-cover-pages .qcp-action.is-default:hover {
            color: #c4121a;
        }

        .crm-quote-cover-pages .qcp-action.delete:hover {
            background: #fff1f2;
            color: #be123c;
        }

        .crm-quote-cover-pages .qcp-empty {
            display: none;
            padding: 2.4rem 1rem;
            text-align: center;
            color: #6b7280;
            background: #fff;
            border-radius: 16px;
            box-shadow: 0 10px 24px rgba(15, 23, 42, 0.05);
        }

        .crm-quote-cover-pages .qcp-empty-library {
            padding: 3rem 1.2rem;
        }

        .crm-quote-cover-pages .qcp-empty-icon {
            width: 58px;
            height: 58px;
            margin: 0 auto 0.9rem;
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #fff1f2;
            color: #c4121a;
            font-size: 1.35rem;
        }

        .crm-quote-cover-pages .qcp-empty-title {
            margin: 0;
            color: #111827;
            font-size: 1.15rem;
            font-weight: 700;
        }

        .crm-quote-cover-pages .qcp-empty-text {
            margin: 0.4rem 0 1rem;
            color: #6b7280;
            font-size: 0.92rem;
        }

        .crm-quote-cover-pages .qcp-grid.list-view {
            grid-template-columns: 1fr;
            gap: 0.65rem;
        }

        .crm-quote-cover-pages .qcp-grid.list-view .qcp-card {
            display: grid;
            grid-template-columns: 78px minmax(0, 1fr) auto;
            align-items: center;
        }

        .crm-quote-cover-pages .qcp-grid.list-view .qcp-preview {
            width: 78px;
            aspect-ratio: 210 / 297;
        }

        .crm-quote-cover-pages .qcp-grid.list-view .qcp-cover-copy,
        .crm-quote-cover-pages .qcp-grid.list-view .qcp-preview.has-overlay::after {
            display: none;
        }

        .crm-quote-cover-pages .qcp-grid.list-view .qcp-card-body {
            padding: 0.55rem 0.75rem;
        }

        .crm-quote-cover-pages .qcp-grid.list-view .qcp-card-title {
            font-size: 0.92rem;
        }

        .crm-quote-cover-pages .qcp-grid.list-view .qcp-actions {
            padding: 0.45rem 0.7rem;
            gap: 0.15rem;
            justify-content: flex-end;
        }

        .crm-quote-cover-pages .qcp-modal .modal-content {
            border: 0;
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 24px 50px rgba(15, 23, 42, 0.18);
        }

        .crm-quote-cover-pages .qcp-modal .modal-dialog-scrollable .modal-body {
            overflow: visible;
        }

        .crm-quote-cover-pages .qcp-modal .modal-dialog-scrollable .modal-content {
            max-height: calc(100vh - 2rem);
        }

        .crm-quote-cover-pages .qcp-modal .modal-dialog-scrollable .modal-body {
            overflow-y: auto;
        }

        .crm-quote-cover-pages .qcp-modal .modal-header {
            border-bottom: 1px solid #f1f5f9;
        }

        .crm-quote-cover-pages .qcp-modal .modal-title {
            font-weight: 700;
            color: #111827;
        }

        .crm-quote-cover-pages .qcp-modal .form-control:focus {
            border-color: #f0b4b7;
            box-shadow: 0 0 0 0.14rem rgba(196, 18, 26, 0.12);
        }

        .crm-quote-cover-pages .qcp-modal .btn-qcp {
            background: #c4121a;
            border-color: #c4121a;
            color: #fff;
            font-weight: 600;
        }

        .crm-quote-cover-pages .qcp-modal .btn-qcp:hover {
            background: #a50f16;
            border-color: #a50f16;
            color: #fff;
        }

        .crm-quote-cover-pages .qcp-dest-combobox {
            position: relative;
        }

        .crm-quote-cover-pages .qcp-dest-menu {
            position: absolute;
            left: 0;
            right: 0;
            top: calc(100% + 4px);
            z-index: 20;
            max-height: 220px;
            overflow: auto;
            background: #fff;
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            box-shadow: 0 12px 24px rgba(15, 23, 42, 0.12);
        }

        .crm-quote-cover-pages .qcp-dest-item,
        .crm-quote-cover-pages .qcp-dest-empty {
            display: block;
            width: 100%;
            border: 0;
            background: transparent;
            text-align: left;
            padding: 0.55rem 0.75rem;
            color: #111827;
            font-size: 0.88rem;
        }

        .crm-quote-cover-pages .qcp-dest-item:hover,
        .crm-quote-cover-pages .qcp-dest-item:focus {
            background: #fff1f2;
            outline: 0;
        }

        .crm-quote-cover-pages .qcp-dest-item small {
            display: block;
            color: #6b7280;
            font-size: 0.74rem;
        }

        .crm-quote-cover-pages .qcp-dest-empty {
            color: #6b7280;
        }

        .crm-quote-cover-pages .qcp-dropzone {
            border: 1.5px dashed #f0b4b7;
            border-radius: 12px;
            background: #fffafa;
            padding: 0.9rem;
            text-align: center;
            transition: border-color 0.15s ease, background 0.15s ease;
        }

        .crm-quote-cover-pages .qcp-dropzone.is-dragover {
            border-color: #c4121a;
            background: #fff1f2;
        }

        .crm-quote-cover-pages .qcp-dropzone-copy {
            margin: 0.35rem 0 0.55rem;
            color: #6b7280;
            font-size: 0.82rem;
        }

        .crm-quote-cover-pages .qcp-dropzone-hint {
            margin: 0.45rem 0 0;
            color: #9ca3af;
            font-size: 0.75rem;
        }

        .crm-quote-cover-pages .qcp-browse-btn {
            border: 1px solid #c4121a;
            background: #fff;
            color: #c4121a;
            border-radius: 8px;
            padding: 0.32rem 0.8rem;
            font-weight: 600;
        }

        .crm-quote-cover-pages .qcp-image-preview {
            display: none;
            margin-top: 0.75rem;
        }

        .crm-quote-cover-pages .qcp-image-preview.is-visible {
            display: block;
        }

        .crm-quote-cover-pages .qcp-image-preview-frame {
            width: 112px;
            aspect-ratio: 210 / 297;
            margin: 0 auto;
            border-radius: 8px;
            overflow: hidden;
            background: #f3f4f6;
            box-shadow: 0 8px 18px rgba(15, 23, 42, 0.08);
        }

        .crm-quote-cover-pages .qcp-image-preview-frame img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            display: block;
        }

        .crm-quote-cover-pages .qcp-image-actions {
            display: flex;
            justify-content: center;
            gap: 0.45rem;
            margin-top: 0.55rem;
        }

        .crm-quote-cover-pages .qcp-preview-stage {
            display: flex;
            justify-content: center;
            padding: 0.4rem 0 0.8rem;
        }

        .crm-quote-cover-pages .qcp-preview-stage .qcp-preview {
            width: min(280px, 100%);
            border-radius: 12px;
            box-shadow: 0 16px 32px rgba(15, 23, 42, 0.14);
        }

        .crm-quote-cover-pages .qcp-preview-stage .qcp-doc-title { font-size: 1.15rem; }
        .crm-quote-cover-pages .qcp-preview-stage .qcp-script { font-size: 1.7rem; }
        .crm-quote-cover-pages .qcp-preview-stage .qcp-brand { font-size: 0.62rem; min-width: 110px; }
        .crm-quote-cover-pages .qcp-preview-stage .qcp-kicker { font-size: 0.62rem; margin-top: 1rem; }

        .swal2-container {
            z-index: 2000;
        }

        [data-theme="dark"] .crm-quote-cover-pages .content-wrapper > .content {
            background: #0f172a;
        }

        [data-theme="dark"] .crm-quote-cover-pages .qcp-title,
        [data-theme="dark"] .crm-quote-cover-pages .qcp-card-title,
        [data-theme="dark"] .crm-quote-cover-pages .qcp-modal .modal-title {
            color: #f8fafc;
        }

        [data-theme="dark"] .crm-quote-cover-pages .qcp-card,
        [data-theme="dark"] .crm-quote-cover-pages .qcp-empty,
        [data-theme="dark"] .crm-quote-cover-pages .qcp-search input,
        [data-theme="dark"] .crm-quote-cover-pages .qcp-modal .modal-content,
        [data-theme="dark"] .crm-quote-cover-pages .qcp-dest-menu {
            background: #111827;
            color: #e5e7eb;
        }

        [data-theme="dark"] .crm-quote-cover-pages .qcp-destination,
        [data-theme="dark"] .crm-quote-cover-pages .qcp-action {
            color: #cbd5e1;
        }

        [data-theme="dark"] .crm-quote-cover-pages .qcp-search input,
        [data-theme="dark"] .crm-quote-cover-pages .qcp-dest-menu {
            border-color: #334155;
        }

        @media (max-width: 1099.98px) {
            .crm-quote-cover-pages .qcp-grid {
                grid-template-columns: repeat(4, minmax(0, 1fr));
            }
        }

        @media (max-width: 991.98px) {
            .crm-quote-cover-pages .qcp-grid {
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }
        }

        @media (max-width: 767.98px) {
            .crm-quote-cover-pages .qcp-topbar,
            .crm-quote-cover-pages .qcp-toolbar {
                flex-wrap: wrap;
            }

            .crm-quote-cover-pages .qcp-search {
                width: 100%;
            }

            .crm-quote-cover-pages .qcp-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .crm-quote-cover-pages .qcp-grid.list-view,
            .crm-quote-cover-pages .qcp-grid.list-view .qcp-card {
                grid-template-columns: 1fr;
            }

            .crm-quote-cover-pages .qcp-grid.list-view .qcp-card {
                display: flex;
            }

            .crm-quote-cover-pages .qcp-grid.list-view .qcp-preview {
                width: 100%;
            }

            .crm-quote-cover-pages .qcp-grid.list-view .qcp-cover-copy,
            .crm-quote-cover-pages .qcp-grid.list-view .qcp-preview.has-overlay::after {
                display: flex;
            }

            .crm-quote-cover-pages .qcp-grid.list-view .qcp-preview.has-overlay::after {
                display: block;
            }
        }

        @media (max-width: 480px) {
            .crm-quote-cover-pages .qcp-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body class="hold-transition sidebar-mini layout-fixed page-bg crm-quote-cover-pages">
<div class="wrapper">
    <?php include __DIR__ . '/../includes/top-header.php'; ?>
    <?php include __DIR__ . '/../includes/sidebar.php'; ?>

    <div class="content-wrapper">
        <section class="content">
            <div class="container-fluid">
                <div class="qcp-page">
                    <div class="qcp-topbar">
                        <h1 class="qcp-title">Quote Cover Pages</h1>
                        <div class="qcp-top-actions">
                            <button type="button" class="btn qcp-icons-btn" id="qsiManageBtn">
                                <i class="fas fa-images"></i>
                                Manage Service Icons
                            </button>
                            <button type="button" class="btn qcp-add-btn" id="qcpAddBtn">
                                <i class="fas fa-plus"></i>
                                Add Cover Page
                            </button>
                        </div>
                    </div>

                    <div class="qcp-toolbar">
                        <label class="qcp-search" for="qcpSearch">
                            <i class="fas fa-search"></i>
                            <input type="text" id="qcpSearch" placeholder="Search cover pages..." autocomplete="off">
                        </label>
                        <div class="qcp-view-toggle" role="group" aria-label="Cover page view toggle">
                            <button type="button" class="qcp-view-btn active" data-view="grid" title="Grid view" aria-pressed="true">
                                <i class="fas fa-th"></i>
                            </button>
                            <button type="button" class="qcp-view-btn" data-view="list" title="List view" aria-pressed="false">
                                <i class="fas fa-bars"></i>
                            </button>
                        </div>
                    </div>

                    <div class="qcp-grid" id="qcpGrid">
                        <?php foreach ($coverPages as $cover) {
                            $destination = (string) ($cover['destination'] ?? '');
                            $theme = strtolower(preg_replace('/[^a-z]/', '', $destination));
                            if (!in_array($theme, ['maldives', 'dubai', 'switzerland', 'bali'], true)) {
                                $theme = 'classic';
                            }
                            $searchText = strtolower(($cover['name'] ?? '') . ' ' . $destination);
                            $overlay = !empty($cover['overlay']);
                            ?>
                            <article class="qcp-card"
                                     data-id="<?= (int) $cover['id'] ?>"
                                     data-theme="<?= htmlspecialchars($theme) ?>"
                                     data-name="<?= htmlspecialchars((string) $cover['name']) ?>"
                                     data-destination="<?= htmlspecialchars($destination) ?>"
                                     data-destination-id="<?= (int) $cover['destination_id'] ?>"
                                     data-image="<?= htmlspecialchars((string) $cover['image']) ?>"
                                     data-overlay="<?= $overlay ? '1' : '0' ?>"
                                     data-script="<?= htmlspecialchars($destination) ?>"
                                     data-default="<?= !empty($cover['is_default']) ? '1' : '0' ?>"
                                     data-search="<?= htmlspecialchars($searchText) ?>">
                                <div class="qcp-preview qcp-theme-<?= htmlspecialchars($theme) ?><?= $overlay ? ' has-overlay' : '' ?>">
                                    <img class="qcp-art" src="<?= htmlspecialchars((string) $cover['image']) ?>" alt="<?= htmlspecialchars($destination !== '' ? $destination : (string) $cover['name']) ?> cover preview">
                                    <?php if ($overlay) { ?>
                                        <div class="qcp-cover-copy">
                                            <div class="qcp-brand">Multi Zone Travels</div>
                                            <div class="qcp-kicker">TRAVEL</div>
                                            <div class="qcp-doc-title">QUOTATION</div>
                                            <div class="qcp-script"><?= htmlspecialchars($destination) ?></div>
                                        </div>
                                    <?php } ?>
                                </div>
                                <div class="qcp-card-body">
                                    <div class="qcp-name-row">
                                        <h2 class="qcp-card-title"><?= htmlspecialchars((string) $cover['name']) ?></h2>
                                        <?php if (!empty($cover['is_default'])) { ?>
                                            <span class="qcp-default-badge">Default</span>
                                        <?php } ?>
                                    </div>
                                    <p class="qcp-destination"><?= htmlspecialchars($destination) ?></p>
                                </div>
                                <div class="qcp-actions">
                                    <button type="button" class="qcp-action" data-action="preview" title="Preview"><i class="far fa-eye"></i></button>
                                    <button type="button" class="qcp-action design" data-action="design" title="Customize Design"><i class="fas fa-paint-brush"></i></button>
                                    <button type="button" class="qcp-action" data-action="edit" title="Edit"><i class="far fa-edit"></i></button>
                                    <button type="button" class="qcp-action" data-action="duplicate" title="Duplicate"><i class="far fa-copy"></i></button>
                                    <button type="button" class="qcp-action delete" data-action="delete" title="Delete"><i class="far fa-trash-alt"></i></button>
                                    <button type="button" class="qcp-action<?= !empty($cover['is_default']) ? ' is-default' : '' ?>" data-action="default" title="Set as Default">
                                        <i class="<?= !empty($cover['is_default']) ? 'fas' : 'far' ?> fa-star"></i>
                                    </button>
                                </div>
                            </article>
                        <?php } ?>
                    </div>

                    <div class="qcp-empty" id="qcpEmpty">
                        <i class="fas fa-search mb-2" style="font-size: 1.2rem;"></i>
                        <div>No cover pages matched your search.</div>
                    </div>

                    <div class="qcp-empty qcp-empty-library" id="qcpLibraryEmpty"<?= empty($coverPages) ? ' style="display:block;"' : '' ?>>
                        <div class="qcp-empty-icon"><i class="far fa-file-alt"></i></div>
                        <h2 class="qcp-empty-title">No Cover Pages Found</h2>
                        <p class="qcp-empty-text">Create your first quotation cover page.</p>
                        <button type="button" class="btn qcp-add-btn" id="qcpEmptyAddBtn">
                            <i class="fas fa-plus"></i>
                            Add Cover Page
                        </button>
                    </div>
                </div>
            </div>
        </section>
    </div>
</div>

<div class="modal fade qcp-modal" id="qcpPreviewModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="qcpPreviewTitle">Cover Preview</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body">
                <div class="qcp-preview-stage" id="qcpPreviewStage"></div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade qcp-modal" id="qcpFormModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable" role="document">
        <div class="modal-content">
            <form id="qcpForm" enctype="multipart/form-data">
                <div class="modal-header">
                    <h5 class="modal-title" id="qcpFormTitle">Add Cover Page</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="qcpFormId" value="">
                    <input type="hidden" id="qcpDestinationId" value="">
                    <input type="hidden" id="qcpRemoveImage" value="0">
                    <div class="form-group">
                        <label for="qcpFormName">Cover page name</label>
                        <input type="text" class="form-control" id="qcpFormName" maxlength="120" required>
                    </div>
                    <div class="form-group">
                        <label for="qcpDestinationInput">Destination</label>
                        <div class="qcp-dest-combobox">
                            <input type="text" class="form-control" id="qcpDestinationInput" placeholder="Search destination" autocomplete="off">
                            <div class="qcp-dest-menu" id="qcpDestMenu" style="display:none;"></div>
                        </div>
                    </div>
                    <div class="form-group mb-0">
                        <label>Cover Image</label>
                        <div class="qcp-dropzone" id="qcpDropzone">
                            <i class="fas fa-cloud-upload-alt" style="color:#c4121a;font-size:1.2rem;"></i>
                            <p class="qcp-dropzone-copy">Drag and drop a cover image here</p>
                            <button type="button" class="qcp-browse-btn" id="qcpBrowseBtn">Browse</button>
                            <p class="qcp-dropzone-hint">JPG, JPEG, PNG, or WebP. Recommended A4 portrait ratio 210:297.</p>
                            <input type="file" id="qcpImageInput" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" hidden>
                        </div>
                        <div class="qcp-image-preview" id="qcpImagePreview">
                            <div class="qcp-image-preview-frame">
                                <img id="qcpImagePreviewImg" alt="Cover image preview">
                            </div>
                            <div class="qcp-image-actions">
                                <button type="button" class="btn btn-sm btn-light" id="qcpReplaceImageBtn">Replace</button>
                                <button type="button" class="btn btn-sm btn-light" id="qcpRemoveImageBtn">Remove</button>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-qcp" id="qcpSaveBtn">Save</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade qcp-modal" id="qsiModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Service Icons Master</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body">
                <p class="qsi-hint">Upload one icon per service. Square images of 128 × 128 px or higher work best. PNG, JPG, JPEG, and WebP are supported, including transparent PNG. Icons keep their original aspect ratio.</p>
                <div class="qsi-providers">
                    <h6 class="qsi-providers-title">Download Icons From</h6>
                    <div class="qsi-provider-row">
                        <a class="qsi-provider-link" href="https://www.flaticon.com/" target="_blank" rel="noopener noreferrer">
                            <img src="https://www.flaticon.com/favicon.ico" alt="">
                            Flaticon
                            <i class="fas fa-external-link-alt" aria-hidden="true"></i>
                        </a>
                        <a class="qsi-provider-link" href="https://icons8.com/" target="_blank" rel="noopener noreferrer">
                            <img src="https://icons8.com/favicon.ico" alt="">
                            Icons8
                            <i class="fas fa-external-link-alt" aria-hidden="true"></i>
                        </a>
                        <a class="qsi-provider-link" href="https://www.iconfinder.com/" target="_blank" rel="noopener noreferrer">
                            <img src="https://cdn.iconfinder.com/favicon.ico" alt="">
                            Iconfinder
                            <i class="fas fa-external-link-alt" aria-hidden="true"></i>
                        </a>
                    </div>
                </div>
                <div class="qsi-grid" id="qsiGrid"></div>
                <input type="file" id="qsiFileInput" accept=".png,.jpg,.jpeg,.webp,image/png,image/jpeg,image/webp" hidden>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<div class="qcd-app" id="qcdApp" aria-hidden="true">
    <div class="qcd-top">
        <button type="button" class="qcd-btn" id="qcdBack"><i class="fas fa-arrow-left"></i> Back</button>
        <h2 id="qcdTitle">Cover Designer</h2>
        <button type="button" class="qcd-btn" id="qcdUndo">Undo</button>
        <button type="button" class="qcd-btn" id="qcdRedo">Redo</button>
        <button type="button" class="qcd-btn" id="qcdZoomOut">−</button>
        <span class="qcd-status" id="qcdZoomLabel">62%</span>
        <button type="button" class="qcd-btn" id="qcdZoomIn">+</button>
        <button type="button" class="qcd-btn" id="qcdFit">Fit</button>
        <div class="qcd-spacer"></div>
        <select id="qcdDataSource" class="qcd-btn" style="color:#111;background:#fff;"></select>
        <span class="qcd-status" id="qcdDirty">Saved</span>
        <button type="button" class="qcd-btn" id="qcdReset">Reset Design</button>
        <button type="button" class="qcd-btn" id="qcdPreview">Live Preview</button>
        <button type="button" class="qcd-btn is-primary" id="qcdSave">Save Design</button>
    </div>
    <div class="qcd-body">
        <aside class="qcd-side">
            <h3>Elements</h3>
            <div id="qcdElements">
                <button type="button" class="qcd-el-btn" data-add="logo">Company Logo</button>
                <button type="button" class="qcd-el-btn" data-add="header">Header Text</button>
                <button type="button" class="qcd-el-btn" data-add="destination">Destination Name</button>
                <button type="button" class="qcd-el-btn" data-add="duration">Tour Duration</button>
                <button type="button" class="qcd-el-btn" data-add="guestbar">Prepared For</button>
                <button type="button" class="qcd-el-btn" data-add="guestbar">Guest Name</button>
                <button type="button" class="qcd-el-btn" data-add="guestbar">Travel Date</button>
                <button type="button" class="qcd-el-btn" data-add="guestbar">Travellers</button>
                <button type="button" class="qcd-el-btn" data-add="services">Included Services</button>
                <button type="button" class="qcd-el-btn" data-add="quote_ref">Quotation Reference</button>
                <button type="button" class="qcd-el-btn" data-add="quote_ref">Quotation Date</button>
                <button type="button" class="qcd-el-btn" data-add="text">Custom Text</button>
                <button type="button" class="qcd-el-btn" data-add="image">Additional Images</button>
                <button type="button" class="qcd-el-btn" data-add="shape">Shapes</button>
                <button type="button" class="qcd-el-btn" data-add="divider">Dividers</button>
                <button type="button" class="qcd-el-btn" data-add="overlay">Background Overlay</button>
            </div>
            <h3 style="margin-top:14px;">Layers</h3>
            <div id="qcdLayers"></div>
        </aside>
        <div class="qcd-stage-wrap" id="qcdStageWrap">
            <div class="qcd-stage" id="qcdStage"></div>
        </div>
        <aside class="qcd-side right" id="qcdProps"></aside>
    </div>
    <input type="file" id="qcdFile" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" hidden>
</div>
<div class="qcd-preview-mask" id="qcdPreviewMask"><div class="qcd-preview-card" id="qcdPreviewCard"></div></div>
<?php
$qcpDesignMap = [];
foreach ($coverPages as $coverRow) {
    if (!empty($coverRow['design'])) {
        $qcpDesignMap[(string) $coverRow['id']] = $coverRow['design'];
    }
}
?>
<script>
window.QCP_COVER_DESIGNS = <?= json_encode($qcpDesignMap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}' ?>;
window.QCP_DESIGNER_META = <?= json_encode([
    'logo' => 'img/awer.png',
    'service_icons' => crmQuoteServiceIconMap($conn),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}' ?>;
</script>
<?php include __DIR__ . '/../includes/footer-links.php'; ?>
<script src="plugins/sweetalert2/sweetalert2.min.js"></script>
<script src="crm/assets/quotation_cover_design.js?v=8" charset="utf-8"></script>
<script src="crm/assets/quote_cover_designer.js?v=6" charset="utf-8"></script>
<script>
(function () {
    var grid = document.getElementById('qcpGrid');
    var search = document.getElementById('qcpSearch');
    var empty = document.getElementById('qcpEmpty');
    var libraryEmpty = document.getElementById('qcpLibraryEmpty');
    var destInput = document.getElementById('qcpDestinationInput');
    var destIdInput = document.getElementById('qcpDestinationId');
    var destMenu = document.getElementById('qcpDestMenu');
    var dropzone = document.getElementById('qcpDropzone');
    var imageInput = document.getElementById('qcpImageInput');
    var previewWrap = document.getElementById('qcpImagePreview');
    var previewImg = document.getElementById('qcpImagePreviewImg');
    var selectedFile = null;
    var existingImage = '';
    var destTimer = null;
    var destSeq = 0;
    var saving = false;

    function swalAvailable() {
        return typeof window.Swal === 'function' || (window.Swal && typeof window.Swal.fire === 'function');
    }

    function notify(type, title, text) {
        if (!swalAvailable()) {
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
            return Promise.resolve({ isConfirmed: false });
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

    function cards() {
        return Array.prototype.slice.call(grid.querySelectorAll('.qcp-card'));
    }

    function applyFilters() {
        var term = String(search.value || '').toLowerCase().trim();
        var visible = 0;
        cards().forEach(function (card) {
            var haystack = String(card.getAttribute('data-search') || '');
            var show = term === '' || haystack.indexOf(term) !== -1;
            card.style.display = show ? '' : 'none';
            if (show) {
                visible += 1;
            }
        });
        var hasCards = cards().length > 0;
        libraryEmpty.style.display = hasCards ? 'none' : 'block';
        grid.style.display = hasCards ? '' : 'none';
        empty.style.display = (hasCards && visible === 0) ? 'block' : 'none';
    }

    function markDefaultCard(defaultId) {
        cards().forEach(function (card) {
            var isDefault = String(card.getAttribute('data-id')) === String(defaultId);
            card.setAttribute('data-default', isDefault ? '1' : '0');
            var badge = card.querySelector('.qcp-default-badge');
            var nameRow = card.querySelector('.qcp-name-row');
            if (isDefault && !badge && nameRow) {
                badge = document.createElement('span');
                badge.className = 'qcp-default-badge';
                badge.textContent = 'Default';
                nameRow.appendChild(badge);
            } else if (!isDefault && badge) {
                badge.parentNode.removeChild(badge);
            }
            var starBtn = card.querySelector('.qcp-action[data-action="default"]');
            if (starBtn) {
                starBtn.classList.toggle('is-default', isDefault);
                var star = starBtn.querySelector('i');
                if (star) {
                    star.className = (isDefault ? 'fas' : 'far') + ' fa-star';
                }
            }
        });
    }

    function postAction(data) {
        return $.ajax({
            url: 'crm/ajax/quote_cover_action.php',
            type: 'POST',
            dataType: 'json',
            data: data
        });
    }

    function hideDestMenu() {
        destMenu.style.display = 'none';
        destMenu.innerHTML = '';
    }

    function renderDestMenu(items, query) {
        destMenu.innerHTML = '';
        if (!items.length) {
            destMenu.innerHTML = '<div class="qcp-dest-empty">No destinations found' + (query ? ' for "' + $('<div>').text(query).html() + '"' : '') + '</div>';
        } else {
            items.forEach(function (item) {
                var btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'qcp-dest-item';
                btn.setAttribute('data-id', item.id);
                btn.setAttribute('data-name', item.name);
                var country = String(item.country || '').trim();
                btn.innerHTML = '<span></span>' + (country && country.toLowerCase() !== String(item.name || '').toLowerCase() ? '<small></small>' : '');
                btn.querySelector('span').textContent = item.name;
                if (btn.querySelector('small')) {
                    btn.querySelector('small').textContent = country;
                }
                destMenu.appendChild(btn);
            });
        }
        destMenu.style.display = 'block';
    }

    function fetchDestinations(query) {
        var seq = ++destSeq;
        destMenu.innerHTML = '<div class="qcp-dest-empty">Searching...</div>';
        destMenu.style.display = 'block';
        $.ajax({
            url: 'crm/ajax/search_places.php',
            type: 'GET',
            dataType: 'json',
            cache: false,
            data: { q: query || '', limit: 30 }
        }).done(function (res) {
            if (seq !== destSeq) {
                return;
            }
            renderDestMenu((res && Array.isArray(res.data)) ? res.data : [], query || '');
        }).fail(function () {
            if (seq !== destSeq) {
                return;
            }
            destMenu.innerHTML = '<div class="qcp-dest-empty">Could not load destinations</div>';
        });
    }

    function setImagePreview(src) {
        if (!src) {
            previewWrap.classList.remove('is-visible');
            previewImg.removeAttribute('src');
            dropzone.style.display = '';
            return;
        }
        previewImg.src = src;
        previewWrap.classList.add('is-visible');
        dropzone.style.display = 'none';
    }

    function clearSelectedImage(markRemoved) {
        selectedFile = null;
        imageInput.value = '';
        if (markRemoved) {
            document.getElementById('qcpRemoveImage').value = '1';
            existingImage = '';
        }
        setImagePreview('');
    }

    function acceptImage(file) {
        if (!file) {
            return;
        }
        var name = String(file.name || '').toLowerCase();
        var type = String(file.type || '').toLowerCase();
        var okType = ['image/jpeg', 'image/png', 'image/webp'].indexOf(type) !== -1 || /\.(jpe?g|png|webp)$/.test(name);
        if (!okType) {
            notify('warning', 'Invalid image', 'Only JPG, JPEG, PNG, and WebP images are allowed.');
            return;
        }
        selectedFile = file;
        document.getElementById('qcpRemoveImage').value = '0';
        var reader = new FileReader();
        reader.onload = function () {
            setImagePreview(String(reader.result || ''));
        };
        reader.readAsDataURL(file);
    }

    function resetForm() {
        document.getElementById('qcpFormId').value = '';
        document.getElementById('qcpFormName').value = '';
        destIdInput.value = '';
        destInput.value = '';
        document.getElementById('qcpRemoveImage').value = '0';
        existingImage = '';
        selectedFile = null;
        imageInput.value = '';
        hideDestMenu();
        setImagePreview('');
    }

    document.querySelectorAll('.qcp-view-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var view = btn.getAttribute('data-view') || 'grid';
            document.querySelectorAll('.qcp-view-btn').forEach(function (other) {
                other.classList.toggle('active', other === btn);
                other.setAttribute('aria-pressed', other === btn ? 'true' : 'false');
            });
            grid.classList.toggle('list-view', view === 'list');
        });
    });

    search.addEventListener('input', applyFilters);

    function openAddModal() {
        resetForm();
        document.getElementById('qcpFormTitle').textContent = 'Add Cover Page';
        $('#qcpFormModal').modal('show');
    }

    document.getElementById('qcpAddBtn').addEventListener('click', openAddModal);
    document.getElementById('qcpEmptyAddBtn').addEventListener('click', openAddModal);

    destInput.addEventListener('focus', function () {
        fetchDestinations(destInput.value.trim());
    });
    destInput.addEventListener('input', function () {
        destIdInput.value = '';
        window.clearTimeout(destTimer);
        destTimer = window.setTimeout(function () {
            fetchDestinations(destInput.value.trim());
        }, 200);
    });
    destInput.addEventListener('blur', function () {
        window.setTimeout(hideDestMenu, 150);
    });
    destMenu.addEventListener('mousedown', function (event) {
        var item = event.target.closest('.qcp-dest-item');
        if (!item) {
            return;
        }
        event.preventDefault();
        destIdInput.value = item.getAttribute('data-id') || '';
        destInput.value = item.getAttribute('data-name') || '';
        hideDestMenu();
    });

    document.getElementById('qcpBrowseBtn').addEventListener('click', function () {
        imageInput.click();
    });
    document.getElementById('qcpReplaceImageBtn').addEventListener('click', function () {
        imageInput.click();
    });
    document.getElementById('qcpRemoveImageBtn').addEventListener('click', function () {
        clearSelectedImage(true);
    });
    imageInput.addEventListener('change', function () {
        acceptImage(imageInput.files && imageInput.files[0]);
    });
    ['dragenter', 'dragover'].forEach(function (name) {
        dropzone.addEventListener(name, function (event) {
            event.preventDefault();
            dropzone.classList.add('is-dragover');
        });
    });
    ['dragleave', 'drop'].forEach(function (name) {
        dropzone.addEventListener(name, function (event) {
            event.preventDefault();
            dropzone.classList.remove('is-dragover');
        });
    });
    dropzone.addEventListener('drop', function (event) {
        var file = event.dataTransfer && event.dataTransfer.files && event.dataTransfer.files[0];
        acceptImage(file);
    });

    document.getElementById('qcpForm').addEventListener('submit', function (event) {
        event.preventDefault();
        if (saving) {
            return;
        }
        var name = String(document.getElementById('qcpFormName').value || '').trim();
        var destinationId = parseInt(destIdInput.value, 10) || 0;
        if (!name) {
            notify('warning', 'Name required', 'Please enter a cover page name.');
            return;
        }
        if (!destinationId) {
            notify('warning', 'Destination required', 'Please select a destination from the list.');
            return;
        }
        if (!selectedFile && !existingImage) {
            notify('warning', 'Cover image required', 'Please upload a cover image.');
            return;
        }

        var formData = new FormData();
        formData.append('action', 'save');
        formData.append('id', document.getElementById('qcpFormId').value || '0');
        formData.append('name', name);
        formData.append('destination_id', String(destinationId));
        formData.append('remove_image', document.getElementById('qcpRemoveImage').value || '0');
        if (selectedFile) {
            formData.append('image', selectedFile);
        }

        saving = true;
        document.getElementById('qcpSaveBtn').disabled = true;
        $.ajax({
            url: 'crm/ajax/quote_cover_action.php',
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            dataType: 'json'
        }).done(function (res) {
            if (res && res.success) {
                $('#qcpFormModal').modal('hide');
                notify('success', 'Saved', res.message || 'Cover page saved.').then(function () {
                    window.location.reload();
                });
                return;
            }
            notify('error', 'Could not save', (res && res.message) ? res.message : 'Could not save the cover page.');
        }).fail(function () {
            notify('error', 'Could not save', 'Could not save the cover page. Please try again.');
        }).always(function () {
            saving = false;
            document.getElementById('qcpSaveBtn').disabled = false;
        });
    });

    grid.addEventListener('click', function (event) {
        var btn = event.target.closest('.qcp-action');
        if (!btn) {
            return;
        }
        var card = btn.closest('.qcp-card');
        if (!card) {
            return;
        }
        var action = btn.getAttribute('data-action');
        var id = parseInt(card.getAttribute('data-id'), 10) || 0;
        var name = card.getAttribute('data-name') || '';

        if (action === 'preview') {
            document.getElementById('qcpPreviewTitle').textContent = name;
            document.getElementById('qcpPreviewStage').innerHTML = '<div class="qcp-preview qcp-theme-' + (card.getAttribute('data-theme') || 'classic') + (card.getAttribute('data-overlay') === '1' ? ' has-overlay' : '') + '">' + card.querySelector('.qcp-preview').innerHTML + '</div>';
            var fitPreviewModal = function () {
                var stage = document.querySelector('#qcpPreviewStage .qcp-preview');
                if (stage && window.CrmCoverDesign && stage.querySelector('.qcd-canvas')) {
                    CrmCoverDesign.fitCanvas(stage);
                }
            };
            $('#qcpPreviewModal').one('shown.bs.modal', fitPreviewModal);
            $('#qcpPreviewModal').modal('show');
            fitPreviewModal();
            window.requestAnimationFrame(fitPreviewModal);
            return;
        }

        if (action === 'design') {
            if (window.QcpDesigner) {
                QcpDesigner.open(card);
            }
            return;
        }

        if (action === 'edit') {
            resetForm();
            document.getElementById('qcpFormTitle').textContent = 'Edit Cover Page';
            document.getElementById('qcpFormId').value = String(id);
            document.getElementById('qcpFormName').value = name;
            destIdInput.value = card.getAttribute('data-destination-id') || '';
            destInput.value = card.getAttribute('data-destination') || '';
            existingImage = card.getAttribute('data-image') || '';
            setImagePreview(existingImage);
            $('#qcpFormModal').modal('show');
            return;
        }

        if (action === 'duplicate') {
            postAction({ action: 'duplicate', id: id }).done(function (res) {
                if (res && res.success) {
                    notify('success', 'Duplicated', res.message || 'Cover page duplicated.').then(function () {
                        window.location.reload();
                    });
                    return;
                }
                notify('error', 'Could not duplicate', (res && res.message) ? res.message : 'Could not duplicate the cover page.');
            }).fail(function () {
                notify('error', 'Could not duplicate', 'Could not duplicate the cover page. Please try again.');
            });
            return;
        }

        if (action === 'delete') {
            confirmAction('Delete cover page?', 'Delete "' + name + '"? This cannot be undone.', 'Delete').then(function (result) {
                if (!result || !(result.isConfirmed || result.value === true)) {
                    return;
                }
                postAction({ action: 'delete', id: id }).done(function (res) {
                    if (res && res.success) {
                        if (card.parentNode) {
                            card.parentNode.removeChild(card);
                        }
                        if (res.default_id) {
                            markDefaultCard(res.default_id);
                        }
                        applyFilters();
                        notify('success', 'Deleted', res.message || 'Cover page deleted.');
                        return;
                    }
                    notify('error', 'Could not delete', (res && res.message) ? res.message : 'Could not delete the cover page.');
                }).fail(function () {
                    notify('error', 'Could not delete', 'Could not delete the cover page. Please try again.');
                });
            });
            return;
        }

        if (action === 'default') {
            postAction({ action: 'default', id: id }).done(function (res) {
                if (res && res.success) {
                    notify('success', 'Default updated', res.message || 'Default cover page updated.').then(function () {
                        window.location.reload();
                    });
                    return;
                }
                notify('error', 'Could not update', (res && res.message) ? res.message : 'Could not update the default cover page.');
            }).fail(function () {
                notify('error', 'Could not update', 'Could not update the default cover page. Please try again.');
            });
        }
    });

    applyFilters();

    var serviceIcons = <?= json_encode($serviceIcons, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?: '[]' ?>;
    var qsiGrid = document.getElementById('qsiGrid');
    var qsiFileInput = document.getElementById('qsiFileInput');
    var qsiPendingKey = '';
    var qsiFallbackIcons = {
        flight: 'fa-plane',
        train: 'fa-train',
        hotel: 'fa-hotel',
        visa: 'fa-passport',
        meals: 'fa-utensils',
        sightseeing: 'fa-map-marker-alt',
        transfers: 'fa-car',
        insurance: 'fa-shield-alt',
        cruise: 'fa-ship',
        activities: 'fa-hiking',
        itinerary: 'fa-route'
    };

    function qsiFind(key) {
        for (var i = 0; i < serviceIcons.length; i++) {
            if (serviceIcons[i].key === key) {
                return serviceIcons[i];
            }
        }
        return null;
    }

    function qsiRender() {
        if (!qsiGrid) {
            return;
        }
        qsiGrid.innerHTML = serviceIcons.map(function (icon) {
            var hasImage = !!icon.image;
            var preview = hasImage
                ? '<img src="' + String(icon.image).replace(/"/g, '&quot;') + '" alt="">'
                : '<i class="fas ' + (qsiFallbackIcons[icon.key] || 'fa-image') + ' qsi-fallback" aria-hidden="true"></i>';
            var actions = hasImage
                ? '<button type="button" class="btn btn-light" data-qsi="replace" data-key="' + icon.key + '">Replace Image</button>' +
                  '<button type="button" class="btn btn-light" data-qsi="remove" data-key="' + icon.key + '">Remove Image</button>'
                : '<button type="button" class="btn btn-light" data-qsi="upload" data-key="' + icon.key + '">Upload Image</button>';
            return '<article class="qsi-card" data-key="' + icon.key + '">' +
                '<h3 class="qsi-name">' + icon.label + '</h3>' +
                '<div class="qsi-preview">' + preview + '</div>' +
                '<div class="qsi-actions">' + actions + '</div>' +
                '</article>';
        }).join('');
    }

    function qsiUpdate(icon) {
        if (!icon || !icon.key) {
            return;
        }
        var current = qsiFind(icon.key);
        if (!current) {
            serviceIcons.push(icon);
        } else {
            current.image = icon.image || '';
            current.path = icon.path || '';
        }
        qsiRender();
    }

    $('#qsiManageBtn').on('click', function () {
        qsiRender();
        $('#qsiModal').modal('show');
    });

    $(qsiGrid).on('click', '[data-qsi]', function () {
        var key = this.getAttribute('data-key') || '';
        var action = this.getAttribute('data-qsi') || '';
        if (!key) {
            return;
        }
        if (action === 'remove') {
            var current = qsiFind(key);
            confirmAction('Remove service icon?', 'Remove the uploaded icon for ' + ((current && current.label) || 'this service') + '? The quotation cover will use the default icon.', 'Remove').then(function (result) {
                if (!result || !(result.isConfirmed || result.value === true)) {
                    return;
                }
                $.post('crm/ajax/quote_service_icons.php', { action: 'remove', service_key: key }, null, 'json').done(function (res) {
                    if (res && res.success) {
                        qsiUpdate(res.icon || { key: key, image: '', path: '' });
                        notify('success', 'Icon removed', res.message || 'Service icon removed.');
                        return;
                    }
                    notify('error', 'Could not remove', (res && res.message) ? res.message : 'Could not remove the service icon.');
                }).fail(function () {
                    notify('error', 'Could not remove', 'Could not remove the service icon. Please try again.');
                });
            });
            return;
        }
        qsiPendingKey = key;
        qsiFileInput.value = '';
        qsiFileInput.click();
    });

    $(qsiFileInput).on('change', function () {
        var file = this.files && this.files[0];
        var key = qsiPendingKey;
        if (!file || !key) {
            return;
        }
        var card = qsiGrid.querySelector('.qsi-card[data-key="' + key + '"] .qsi-preview');
        if (card && window.FileReader) {
            var reader = new FileReader();
            reader.onload = function (event) {
                card.innerHTML = '<img src="' + event.target.result + '" alt="">';
            };
            reader.readAsDataURL(file);
        }
        var data = new FormData();
        data.append('action', 'upload');
        data.append('service_key', key);
        data.append('image', file);
        $.ajax({
            url: 'crm/ajax/quote_service_icons.php',
            method: 'POST',
            data: data,
            processData: false,
            contentType: false,
            dataType: 'json'
        }).done(function (res) {
            if (res && res.success && res.icon) {
                if (res.icon.image) {
                    res.icon.image += (res.icon.image.indexOf('?') >= 0 ? '&' : '?') + 't=' + Date.now();
                }
                qsiUpdate(res.icon);
                notify('success', 'Icon saved', res.message || 'Service icon saved.');
                return;
            }
            qsiRender();
            notify('error', 'Could not upload', (res && res.message) ? res.message : 'Could not upload the service icon.');
        }).fail(function () {
            qsiRender();
            notify('error', 'Could not upload', 'Could not upload the service icon. Please try again.');
        });
    });
})();
</script>
<script>
(function () {
    function renderThumb(card, design) {
        var preview = card.querySelector('.qcp-preview');
        if (!preview || !window.CrmCoverDesign) {
            return;
        }
        if (!design) {
            return;
        }
        var data = CrmCoverDesign.sampleData(card.getAttribute('data-destination') || 'Dubai');
        data.service_icons = (window.QCP_DESIGNER_META && QCP_DESIGNER_META.service_icons) || {};
        data.logo = CrmCoverDesign.absUrl((window.QCP_DESIGNER_META && QCP_DESIGNER_META.logo) || 'img/awer.png');
        preview.innerHTML = '<div class="qcp-designed-thumb">' + CrmCoverDesign.renderCanvas(design, data, { image: card.getAttribute('data-image') || '' }) + '</div>';
        CrmCoverDesign.fitCanvas(preview);
    }

    function renderAllThumbs() {
        document.querySelectorAll('.qcp-card').forEach(function (card) {
            var design = window.QCP_COVER_DESIGNS && QCP_COVER_DESIGNS[card.getAttribute('data-id')];
            if (design) {
                renderThumb(card, design);
            }
        });
    }

    window.QcpDesigner = window.QcpDesigner || {};
    var previous = window.QcpDesigner.onSaved;
    window.QcpDesigner.onSaved = function (id, design) {
        if (design) {
            window.QCP_COVER_DESIGNS[String(id)] = design;
        } else if (window.QCP_COVER_DESIGNS) {
            delete window.QCP_COVER_DESIGNS[String(id)];
        }
        var card = document.querySelector('.qcp-card[data-id="' + id + '"]');
        if (card && design) {
            renderThumb(card, design);
        } else if (card && !design) {
            window.location.reload();
        }
        if (typeof previous === 'function') {
            previous(id, design);
        }
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', renderAllThumbs);
    } else {
        renderAllThumbs();
    }
    window.addEventListener('resize', function () {
        if (window.CrmCoverDesign) {
            CrmCoverDesign.fitAll(document);
        }
    });
})();
</script>
</body>
</html>
