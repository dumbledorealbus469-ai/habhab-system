<?php
session_start();
require_once '../includes/helpers.php';
require_once '../config/db_connect.php';

require_login();
require_role(['customer']);

// Get all active franchises
$stmt = $pdo->query("
    SELECT *
    FROM franchises
    WHERE status = 'active'
    ORDER BY name ASC
");

$franchises = $stmt->fetchAll(PDO::FETCH_ASSOC);
$totalStores = count($franchises);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#0e0e0e">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">

    <title>Explore Stores | HABHAB</title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

    <style>
        :root {
            --bg-main: #0e0e0e;
            --bg-card: #151515;
            --bg-card-hover: #1b1b1b;
            --bg-elevated: #1f1f1f;
            --border-subtle: rgba(255, 255, 255, 0.09);
            --border-strong: rgba(216, 190, 138, 0.35);
            --text-primary: #f5f5f4;
            --text-secondary: #a1a1aa;
            --text-muted: #71717a;
            --accent: #d8be8a;
            --accent-hover: #e5cf9f;
            --accent-ink: #121212;
            --accent-soft: rgba(216, 190, 138, 0.12);
        }

        *, *::before, *::after {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            -webkit-tap-highlight-color: transparent;
        }

        html {
            scroll-behavior: smooth;
        }

        body {
            background:
                radial-gradient(circle at 18% 12%, rgba(216, 190, 138, 0.06), transparent 34%),
                radial-gradient(circle at 85% 25%, rgba(255, 255, 255, 0.03), transparent 30%),
                var(--bg-main);
            color: var(--text-primary);
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            min-height: 100dvh;
            line-height: 1.5;
            overflow-x: hidden;
            padding-bottom: env(safe-area-inset-bottom);
        }

        /* TOP BAR / NAVBAR RESPONSIVE & PROGRESSIVE ADJUSTMENT */
        body > header,
        body > nav,
        body > .navbar,
        body > .top-nav,
        header.habhab-topbar,
        nav.habhab-topbar {
            position: sticky !important;
            top: 0 !important;
            z-index: 70 !important;
            width: 100% !important;
            background: rgba(14, 14, 14, 0.92) !important;
            backdrop-filter: blur(14px) !important;
            -webkit-backdrop-filter: blur(14px) !important;
            border-bottom: 1px solid rgba(255, 255, 255, 0.09) !important;
            padding-top: env(safe-area-inset-top) !important;
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.35) !important;
        }

        body > header a,
        body > nav a,
        body > .navbar a,
        body > .top-nav a {
            color: #e4e4e7 !important;
        }

        .topbar-inner {
            width: min(92%, 1240px);
            min-height: 62px;
            margin: 0 auto;
            padding: 8px 0;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
        }

        .topbar-brand {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: clamp(0.95rem, 2vw, 1.15rem);
            font-weight: 800;
            letter-spacing: 0.06em;
            color: #f5f5f4 !important;
            text-decoration: none;
            white-space: nowrap;
        }

        .topbar-nav {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 8px;
            flex-wrap: wrap;
        }

        .topbar-nav a,
        .topbar-nav span.topbar-user {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 7px 12px;
            border-radius: 9px;
            font-size: clamp(0.74rem, 1.3vw, 0.84rem);
            font-weight: 600;
            color: #e4e4e7 !important;
            text-decoration: none;
            white-space: nowrap;
            transition: background 0.2s, color 0.2s, border-color 0.2s;
        }

        .topbar-nav a:hover {
            background: rgba(255, 255, 255, 0.08);
            color: #d8be8a !important;
        }

        .topbar-nav .topbar-user {
            background: rgba(216, 190, 138, 0.1);
            border: 1px solid rgba(216, 190, 138, 0.28);
            color: #d8be8a !important;
        }

        .topbar-nav a.topbar-logout {
            background: rgba(255, 255, 255, 0.06);
            border: 1px solid rgba(255, 255, 255, 0.14);
            color: #ffffff !important;
        }

        .topbar-nav a.topbar-logout:hover {
            background: #d8be8a;
            border-color: #d8be8a;
            color: #121212 !important;
        }

        /* MAIN CONTENT */
        .store-container {
            width: min(92%, 1240px);
            margin: 0 auto;
            padding: clamp(1.25rem, 4vw, 2.75rem) 0 clamp(3rem, 5vw, 4rem);
        }

        /* HERO SECTION */
        .store-hero {
            position: relative;
            display: grid;
            grid-template-columns: 1.25fr 0.75fr;
            align-items: center;
            gap: clamp(1.5rem, 4vw, 3rem);
            padding: clamp(1.75rem, 4.5vw, 3.25rem);
            border: 1px solid var(--border-subtle);
            border-radius: 22px;
            overflow: hidden;
            background:
                linear-gradient(135deg, rgba(255, 255, 255, 0.035) 0%, rgba(216, 190, 138, 0.03) 100%),
                var(--bg-card);
            box-shadow: 0 24px 60px rgba(0, 0, 0, 0.45);
            margin-bottom: clamp(1.5rem, 4vw, 2.5rem);
        }

        .store-hero::before {
            content: "";
            position: absolute;
            width: clamp(220px, 32vw, 360px);
            height: clamp(220px, 32vw, 360px);
            border: 1px solid rgba(216, 190, 138, 0.12);
            border-radius: 50%;
            right: 8%;
            top: 50%;
            transform: translateY(-50%);
            box-shadow:
                0 0 0 36px rgba(255, 255, 255, 0.015),
                0 0 0 74px rgba(255, 255, 255, 0.01);
            pointer-events: none;
        }

        .hero-content {
            position: relative;
            z-index: 2;
            max-width: 620px;
        }

        .hero-tag {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 6px 12px;
            border: 1px solid var(--border-strong);
            border-radius: 999px;
            background: var(--accent-soft);
            color: var(--accent);
            font-size: 0.68rem;
            font-weight: 700;
            letter-spacing: 0.14em;
            text-transform: uppercase;
            margin-bottom: 1.1rem;
        }

        .store-hero h1 {
            font-size: clamp(2rem, 4.5vw, 3.1rem);
            line-height: 1.12;
            font-weight: 800;
            letter-spacing: -0.03em;
            margin-bottom: 0.9rem;
        }

        .store-hero h1 span {
            color: var(--accent);
        }

        .store-hero p {
            color: var(--text-secondary);
            font-size: clamp(0.88rem, 1.4vw, 0.98rem);
            line-height: 1.7;
            max-width: 520px;
        }

        .hero-bottom {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 1.5rem;
        }

        .store-count {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            padding: 10px 16px;
            background: var(--accent);
            color: var(--accent-ink);
            border-radius: 10px;
            font-size: 0.82rem;
            font-weight: 700;
            box-shadow: 0 10px 24px rgba(216, 190, 138, 0.16);
        }

        .hero-subpill {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 10px 14px;
            background: rgba(255, 255, 255, 0.04);
            border: 1px solid var(--border-subtle);
            border-radius: 10px;
            color: var(--text-secondary);
            font-size: 0.8rem;
            font-weight: 600;
        }

        .hero-subpill i {
            color: var(--accent);
        }

        /* RIGHT SIDE SHOWCASE PANEL */
        .hero-side-panel {
            position: relative;
            z-index: 2;
            background: rgba(14, 14, 14, 0.65);
            border: 1px solid var(--border-subtle);
            border-radius: 18px;
            padding: 1.4rem;
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        .hero-side-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 10px 12px;
            border-radius: 12px;
            background: rgba(255, 255, 255, 0.025);
            border: 1px solid rgba(255, 255, 255, 0.05);
        }

        .hero-side-icon {
            width: 38px;
            height: 38px;
            border-radius: 10px;
            background: var(--accent-soft);
            border: 1px solid var(--border-strong);
            color: var(--accent);
            display: grid;
            place-items: center;
            font-size: 0.9rem;
            flex-shrink: 0;
        }

        .hero-side-text strong {
            display: block;
            font-size: 0.84rem;
            font-weight: 700;
            color: var(--text-primary);
        }

        .hero-side-text span {
            display: block;
            font-size: 0.75rem;
            color: var(--text-muted);
        }

        /* SECTION HEADING & SEARCH */
        .section-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 18px;
            flex-wrap: wrap;
            margin-bottom: 1.25rem;
        }

        .section-label {
            color: var(--accent);
            font-size: 0.68rem;
            font-weight: 700;
            letter-spacing: 0.14em;
            text-transform: uppercase;
            margin-bottom: 4px;
        }

        .section-heading h2 {
            font-size: clamp(1.25rem, 2.5vw, 1.55rem);
            font-weight: 800;
            letter-spacing: -0.02em;
        }

        .section-heading p {
            color: var(--text-muted);
            font-size: 0.82rem;
            margin-top: 3px;
        }

        .search-wrapper {
            position: relative;
            width: 100%;
            max-width: 350px;
        }

        .search-wrapper i {
            position: absolute;
            left: 14px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--accent);
            font-size: 0.82rem;
            pointer-events: none;
        }

        .search-wrapper input {
            width: 100%;
            height: 40px;
            background: #171715;
            border: 1px solid rgba(216, 190, 138, 0.24);
            border-radius: 10px;
            padding: 0 14px 0 36px;
            color: var(--text-primary);
            font-family: inherit;
            font-size: 0.84rem;
            outline: none;
            transition: border-color 0.2s, box-shadow 0.2s, background 0.2s;
        }

        .search-wrapper input::placeholder {
            color: var(--text-muted);
        }

        .search-wrapper input:focus {
            background: #201f1c;
            border-color: var(--accent);
            box-shadow: 0 0 0 3px rgba(216, 190, 138, 0.14);
        }

        /* STORE GRID (SHOPEE-INSPIRED COMPACT CARDS) */
        .store-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
            gap: 12px;
        }

        .store-card {
            position: relative;
            display: flex;
            flex-direction: column;
            text-decoration: none;
            color: inherit;
            background: var(--bg-card);
            border: 1px solid var(--border-subtle);
            border-radius: 13px;
            padding: 12px 13px;
            overflow: hidden;
            transition: transform 0.2s ease, border-color 0.2s ease, background 0.2s ease, box-shadow 0.2s ease;
        }

        .store-card:hover {
            transform: translateY(-2px);
            border-color: var(--border-strong);
            background: var(--bg-card-hover);
            box-shadow: 0 12px 24px rgba(0, 0, 0, 0.35);
        }

        .store-card::after {
            content: "";
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 2px;
            background: linear-gradient(90deg, var(--accent), transparent);
            opacity: 0;
            transition: opacity 0.2s ease;
        }

        .store-card:hover::after {
            opacity: 1;
        }

        .store-card-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 8px;
            margin-bottom: 8px;
        }

        .store-icon {
            width: 34px;
            height: 34px;
            border-radius: 9px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, var(--accent) 0%, #bfa167 100%);
            color: var(--accent-ink);
            font-size: 0.88rem;
            box-shadow: 0 6px 14px rgba(216, 190, 138, 0.14);
            flex-shrink: 0;
        }

        .store-meta-right {
            display: flex;
            align-items: center;
            gap: 6px;
            text-align: right;
            flex-wrap: wrap;
            justify-content: flex-end;
        }

        .store-number {
            color: var(--text-muted);
            font-size: 0.62rem;
            font-weight: 700;
            letter-spacing: 0.1em;
        }

        .active-status {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 2px 7px;
            border-radius: 999px;
            background: var(--accent-soft);
            border: 1px solid var(--border-strong);
            color: var(--accent);
            font-size: 0.6rem;
            font-weight: 700;
            letter-spacing: 0.05em;
        }

        .active-status i {
            font-size: 5px;
            color: var(--accent);
        }

        .store-card h3 {
            color: var(--text-primary);
            font-size: 0.94rem;
            font-weight: 800;
            letter-spacing: -0.015em;
            line-height: 1.25;
            margin-bottom: 3px;
            overflow-wrap: anywhere;
        }

        .store-address {
            display: flex;
            align-items: center;
            gap: 5px;
            color: var(--text-secondary);
            font-size: 0.72rem;
            line-height: 1.35;
        }

        .store-address span {
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .store-address i {
            color: var(--accent);
            font-size: 0.7rem;
            flex-shrink: 0;
        }

        .store-description {
            color: var(--text-muted);
            font-size: 0.72rem;
            line-height: 1.4;
            margin-top: 7px;
            padding-top: 7px;
            border-top: 1px solid var(--border-subtle);
            display: -webkit-box;
            -webkit-line-clamp: 1;
            -webkit-box-orient: vertical;
            overflow: hidden;
            flex: 1;
        }

        .store-card-bottom {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 8px;
            padding-top: 7px;
            border-top: 1px solid var(--border-subtle);
        }

        .view-menu {
            color: var(--accent);
            font-size: 0.66rem;
            font-weight: 800;
            letter-spacing: 0.06em;
        }

        .arrow-icon {
            width: 24px;
            height: 24px;
            border-radius: 7px;
            background: var(--bg-elevated);
            border: 1px solid var(--border-subtle);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--text-primary);
            font-size: 0.68rem;
            transition: background 0.2s, color 0.2s, border-color 0.2s;
        }

        .store-card:hover .arrow-icon {
            background: var(--accent);
            border-color: var(--accent);
            color: var(--accent-ink);
        }

        /* EMPTY STATE */
        .empty-state {
            text-align: center;
            padding: clamp(2.5rem, 6vw, 4rem) 1.5rem;
            background: var(--bg-card);
            border: 1px dashed var(--border-strong);
            border-radius: 18px;
        }

        .empty-icon {
            width: 68px;
            height: 68px;
            margin: 0 auto 1.1rem;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 18px;
            background: var(--accent-soft);
            border: 1px solid var(--border-strong);
            color: var(--accent);
            font-size: 1.6rem;
        }

        .empty-state h3 {
            font-size: 1.2rem;
            font-weight: 800;
            margin-bottom: 8px;
        }

        .empty-state p {
            color: var(--text-secondary);
            font-size: 0.86rem;
            line-height: 1.7;
        }

        .no-results {
            display: none;
            text-align: center;
            padding: 2.25rem 1.25rem;
            color: var(--text-secondary);
            background: var(--bg-card);
            border: 1px solid var(--border-subtle);
            border-radius: 16px;
            margin-top: 20px;
            font-size: 0.88rem;
        }

        /* MOBILE PROGRESSIVE BOTTOM BAR */
        .mobile-quick-bar {
            display: none;
        }

        /* FOOTER */
        .store-footer {
            text-align: center;
            padding-top: 1.75rem;
            color: var(--text-muted);
            font-size: 0.7rem;
            letter-spacing: 0.08em;
            text-transform: uppercase;
        }

        /* TABLET & MOBILE RESPONSIVENESS */
        @media (max-width: 900px) {
            .store-hero {
                grid-template-columns: 1fr;
            }

            .hero-side-panel {
                display: none;
            }

            .store-hero::before {
                right: -110px;
                top: -80px;
                transform: none;
            }
        }

        @media (max-width: 768px) {
            .topbar-inner {
                width: 94%;
                min-height: 54px;
                gap: 8px;
            }

            .topbar-nav {
                gap: 6px;
                max-width: 100%;
            }

            .topbar-nav a,
            .topbar-nav span.topbar-user {
                padding: 6px 9px;
                font-size: 0.72rem;
            }
        }

        @media (max-width: 600px) {
            body {
                padding-bottom: calc(62px + env(safe-area-inset-bottom));
            }

            .store-container {
                width: 94%;
                padding: 0.8rem 0 1.25rem;
            }

            .store-hero {
                padding: 1rem 0.95rem;
                border-radius: 14px;
                margin-bottom: 0.95rem;
            }

            .hero-tag {
                padding: 4px 8px;
                font-size: 0.6rem;
                margin-bottom: 0.5rem;
            }

            .store-hero h1 {
                font-size: 1.45rem;
                margin-bottom: 0.4rem;
            }

            .store-hero p {
                font-size: 0.76rem;
                line-height: 1.45;
            }

            .hero-bottom {
                gap: 6px;
                margin-top: 0.75rem;
            }

            .store-count,
            .hero-subpill {
                padding: 5px 9px;
                font-size: 0.7rem;
                border-radius: 7px;
            }

            .section-heading {
                align-items: stretch;
                gap: 7px;
                margin-bottom: 0.75rem;
            }

            .section-heading h2 {
                font-size: 1.08rem;
            }

            .section-heading p {
                font-size: 0.73rem;
                margin-top: 1px;
            }

            .search-wrapper {
                max-width: 100%;
            }

            .search-wrapper input {
                height: 36px;
                font-size: 0.8rem;
                border-radius: 9px;
                background: #171715;
                border-color: rgba(216, 190, 138, 0.24);
            }

            /* Shopee-style compact 2-column grid on mobile */
            .store-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 9px;
            }

            .store-card {
                padding: 9px 10px;
                border-radius: 11px;
            }

            .store-card:hover {
                transform: none;
            }

            .store-card-top {
                margin-bottom: 6px;
                gap: 4px;
            }

            .store-icon {
                width: 28px;
                height: 28px;
                border-radius: 7px;
                font-size: 0.75rem;
            }

            .store-number {
                display: none;
            }

            .active-status {
                padding: 1px 6px;
                font-size: 0.56rem;
            }

            .store-card h3 {
                font-size: 0.84rem;
                margin-bottom: 2px;
                white-space: nowrap;
                overflow: hidden;
                text-overflow: ellipsis;
            }

            .store-address {
                font-size: 0.67rem;
                gap: 4px;
            }

            .store-description {
                font-size: 0.68rem;
                line-height: 1.32;
                margin-top: 5px;
                padding-top: 5px;
                -webkit-line-clamp: 1;
            }

            .store-card-bottom {
                margin-top: 6px;
                padding-top: 6px;
            }

            .view-menu {
                font-size: 0.6rem;
                letter-spacing: 0.04em;
            }

            .arrow-icon {
                width: 20px;
                height: 20px;
                border-radius: 6px;
                font-size: 0.6rem;
            }

            .store-footer {
                padding-top: 1.1rem;
                padding-bottom: 0.35rem;
                font-size: 0.62rem;
            }

            .mobile-quick-bar {
                display: grid !important;
                grid-template-columns: repeat(3, minmax(0, 1fr));
                position: fixed !important;
                bottom: 0 !important;
                top: auto !important;
                left: 0 !important;
                right: 0 !important;
                z-index: 80 !important;
                align-items: center;
                gap: 6px;
                background: #121211 !important;
                border-top: 1px solid rgba(216, 190, 138, 0.25) !important;
                padding: 6px 10px calc(6px + env(safe-area-inset-bottom)) !important;
                box-shadow: 0 -8px 20px rgba(0, 0, 0, 0.45) !important;
            }

            .mobile-quick-link {
                display: flex;
                flex-direction: column;
                align-items: center;
                justify-content: center;
                gap: 2px;
                padding: 5px 4px;
                border-radius: 8px;
                color: var(--text-secondary);
                text-decoration: none;
                font-size: 0.64rem;
                font-weight: 700;
                transition: background 0.2s, color 0.2s;
            }

            .mobile-quick-link.active {
                background: var(--accent-soft);
                color: var(--accent);
            }

            .mobile-quick-link:hover {
                color: var(--accent);
            }

            .mobile-quick-link i {
                font-size: 0.86rem;
            }
        }

        @media (max-width: 360px) {
            .store-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 480px) {
            .topbar-inner {
                flex-wrap: nowrap;
                justify-content: space-between;
            }

            .topbar-nav {
                flex-wrap: nowrap;
                overflow-x: auto;
                scrollbar-width: none;
                -ms-overflow-style: none;
            }

            .topbar-nav::-webkit-scrollbar {
                display: none;
            }

            .topbar-nav span.topbar-user {
                display: none;
            }
        }
    </style>
</head>

<body>

<?php include '../includes/navbar.php'; ?>

<main class="store-container">

    <!-- HERO SECTION -->
    <section class="store-hero">

        <div class="hero-content">

            <div class="hero-tag">
                <i class="fa-solid fa-store"></i>
                HABHAB STORE DIRECTORY
            </div>

            <h1>
                FIND YOUR NEXT<br>
                <span>FAVORITE STORE.</span>
            </h1>

            <p>
                Explore our active HABHAB franchise locations.
                Choose a store, discover its menu, and enjoy
                your favorite meals in just a few clicks.
            </p>

            <div class="hero-bottom">
                <div class="store-count">
                    <i class="fa-solid fa-shop"></i>
                    <?php echo $totalStores; ?>
                    Active Stores
                </div>

                <div class="hero-subpill">
                    <i class="fa-solid fa-shield-halved"></i>
                    Verified HABHAB Franchises
                </div>
            </div>

        </div>

        <aside class="hero-side-panel" aria-label="Store Highlights">
            <div class="hero-side-item">
                <div class="hero-side-icon">
                    <i class="fa-solid fa-utensils"></i>
                </div>
                <div class="hero-side-text">
                    <strong>Curated Menus</strong>
                    <span>Browse active dishes per franchise</span>
                </div>
            </div>

            <div class="hero-side-item">
                <div class="hero-side-icon">
                    <i class="fa-solid fa-location-dot"></i>
                </div>
                <div class="hero-side-text">
                    <strong>Local Branches</strong>
                    <span>Check store locations & details</span>
                </div>
            </div>

            <div class="hero-side-item">
                <div class="hero-side-icon">
                    <i class="fa-solid fa-bolt"></i>
                </div>
                <div class="hero-side-text">
                    <strong>Quick Ordering</strong>
                    <span>Jump straight into any store menu</span>
                </div>
            </div>
        </aside>

    </section>

    <!-- STORE SECTION -->
    <section id="available-stores">

        <div class="section-heading">

            <div>
                <div class="section-label">EXPLORE OUR NETWORK</div>
                <h2>Available Stores</h2>
                <p>Choose a franchise location to view its menu.</p>
            </div>

            <?php if (!empty($franchises)): ?>
                <div class="search-wrapper">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input
                        type="search"
                        id="storeSearch"
                        placeholder="Search store or location..."
                        autocomplete="off"
                    >
                </div>
            <?php endif; ?>

        </div>

        <?php if (empty($franchises)): ?>

            <div class="empty-state">

                <div class="empty-icon">
                    <i class="fa-solid fa-store-slash"></i>
                </div>

                <h3>No Active Stores Yet</h3>

                <p>
                    There are currently no active franchise locations.<br>
                    Please check back later for new stores.
                </p>

            </div>

        <?php else: ?>

            <div class="store-grid" id="storeGrid">

                <?php foreach ($franchises as $index => $f): ?>

                    <a
                        href="menu.php?id=<?php echo (int)$f['id']; ?>"
                        class="store-card"
                        data-search="<?php
                            echo htmlspecialchars(
                                strtolower(
                                    ($f['name'] ?? '') . ' ' .
                                    ($f['address'] ?? '') . ' ' .
                                    ($f['description'] ?? '')
                                ),
                                ENT_QUOTES,
                                'UTF-8'
                            );
                        ?>"
                    >

                        <div class="store-card-top">

                            <div class="store-icon">
                                <i class="fa-solid fa-shop"></i>
                            </div>

                            <div class="store-meta-right">
                                <div class="store-number">
                                    STORE #<?php echo str_pad($index + 1, 2, '0', STR_PAD_LEFT); ?>
                                </div>

                                <div class="active-status">
                                    <i class="fa-solid fa-circle"></i>
                                    ACTIVE
                                </div>
                            </div>

                        </div>

                        <h3><?php echo htmlspecialchars($f['name'] ?? 'Unnamed Store'); ?></h3>

                        <div class="store-address">
                            <i class="fa-solid fa-location-dot"></i>
                            <span>
                                <?php
                                echo htmlspecialchars(
                                    $f['address'] ?? 'Location not provided'
                                );
                                ?>
                            </span>
                        </div>

                        <?php if (!empty($f['description'])): ?>
                            <div class="store-description">
                                <?php echo htmlspecialchars($f['description']); ?>
                            </div>
                        <?php else: ?>
                            <div class="store-description">
                                Discover the menu and available food items
                                from this HABHAB franchise.
                            </div>
                        <?php endif; ?>

                        <div class="store-card-bottom">
                            <span class="view-menu">EXPLORE MENU</span>
                            <span class="arrow-icon">
                                <i class="fa-solid fa-arrow-right"></i>
                            </span>
                        </div>

                    </a>

                <?php endforeach; ?>

            </div>

            <div class="no-results" id="noResults">
                <i class="fa-solid fa-magnifying-glass" style="font-size:24px;color:var(--accent);margin-bottom:10px;display:block;"></i>
                <p>No matching stores found.</p>
            </div>

        <?php endif; ?>

    </section>

    <footer class="store-footer">
        &copy; <?php echo date('Y'); ?> HABHAB. ALL RIGHTS RESERVED.
    </footer>

</main>

<nav class="mobile-quick-bar" aria-label="Quick Store Actions">
    <a href="#" class="mobile-quick-link active">
        <i class="fa-solid fa-store"></i>
        <span>Directory</span>
    </a>
    <a href="#available-stores" class="mobile-quick-link" onclick="const s = document.getElementById('storeSearch'); if(s) setTimeout(() => s.focus(), 200);">
        <i class="fa-solid fa-magnifying-glass"></i>
        <span>Search</span>
    </a>
    <a href="#available-stores" class="mobile-quick-link">
        <i class="fa-solid fa-utensils"></i>
        <span>Stores</span>
    </a>
</nav>

<script>
    const searchInput = document.getElementById('storeSearch');

    if (searchInput) {
        searchInput.addEventListener('input', function() {
            const searchValue = this.value.toLowerCase().trim();
            const cards = document.querySelectorAll('.store-card');
            let visibleCount = 0;

            cards.forEach(function(card) {
                const searchData = card.dataset.search || '';
                const matched = searchData.includes(searchValue);
                card.style.display = matched ? 'flex' : 'none';
                if (matched) visibleCount++;
            });

            const noResults = document.getElementById('noResults');
            noResults.style.display = visibleCount === 0 ? 'block' : 'none';
        });
    }
</script>

</body>
</html>