<?php
ob_start();
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once '../includes/helpers.php';
require_once '../config/db_connect.php';

require_login();
require_role(['franchisee']);

$user_id = $_SESSION['user_id'];

// Get franchise information
$stmt = $pdo->prepare("
    SELECT *
    FROM franchises
    WHERE owner_id = ?
    LIMIT 1
");
$stmt->execute([$user_id]);

$franchise = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$franchise) {
    ?>
    <!DOCTYPE html>
    <html lang="tl">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
        <meta name="theme-color" content="#0e0e0e">
        <title>No Franchise | HABHAB</title>
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
        <style>
            *, *::before, *::after {
                box-sizing: border-box;
                margin: 0;
                padding: 0;
            }
            :root {
                --bg-main: #0e0e0e;
                --bg-card: #151515;
                --border-subtle: rgba(255, 255, 255, 0.09);
                --border-strong: rgba(216, 190, 138, 0.35);
                --text-primary: #f5f5f4;
                --text-secondary: #a1a1aa;
                --accent: #d8be8a;
                --accent-hover: #e5cf9f;
                --accent-ink: #121212;
                --accent-soft: rgba(216, 190, 138, 0.12);
            }
            body {
                background:
                    radial-gradient(circle at 18% 12%, rgba(216, 190, 138, 0.07), transparent 36%),
                    var(--bg-main);
                color: var(--text-primary);
                font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
                display: flex;
                justify-content: center;
                align-items: center;
                min-height: 100dvh;
                padding: 1rem;
            }
            .empty-box {
                background: var(--bg-card);
                border: 1px solid var(--border-subtle);
                padding: clamp(1.6rem, 5vw, 2.75rem);
                border-radius: 20px;
                text-align: center;
                max-width: 420px;
                width: 100%;
                box-shadow: 0 24px 60px rgba(0, 0, 0, 0.48);
            }
            .empty-icon-wrap {
                width: 60px;
                height: 60px;
                margin: 0 auto 1rem;
                border-radius: 16px;
                background: var(--accent-soft);
                border: 1px solid var(--border-strong);
                display: flex;
                align-items: center;
                justify-content: center;
                font-size: 1.75rem;
            }
            .empty-box h2 {
                color: var(--text-primary);
                font-size: 1.2rem;
                font-weight: 800;
                margin-bottom: 6px;
            }
            .empty-box p {
                color: var(--text-secondary);
                font-size: 0.85rem;
                line-height: 1.55;
            }
            .btn {
                display: inline-block;
                margin-top: 1.25rem;
                padding: 11px 22px;
                background: var(--accent);
                color: var(--accent-ink);
                text-decoration: none;
                border-radius: 11px;
                font-size: 0.84rem;
                font-weight: 700;
                transition: background 0.2s ease, transform 0.15s ease;
            }
            .btn:hover {
                background: var(--accent-hover);
                transform: translateY(-1px);
            }
        </style>
    </head>
    <body>
        <div class="empty-box">
            <div class="empty-icon-wrap">🏪</div>
            <h2>Wala pang nakarehistrong tindahan</h2>
            <p>Mag-apply muna ng prangkisa bago gamitin ang dashboard.</p>
            <a href="application.php" class="btn">Mag-apply ng Tindahan</a>
        </div>
    </body>
    </html>
    <?php
    exit;
}

$_SESSION['franchise_id'] = $franchise['id'];
$franchise_id = (int)$franchise['id'];

// Total orders
$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM orders
    WHERE franchise_id = ?
");
$stmt->execute([$franchise_id]);
$total_orders = (int)$stmt->fetchColumn();

// Pending orders
$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM orders
    WHERE franchise_id = ?
    AND status = 'pending'
");
$stmt->execute([$franchise_id]);
$pending_orders = (int)$stmt->fetchColumn();

// Total earnings excluding cancelled orders
$stmt = $pdo->prepare("
    SELECT COALESCE(SUM(total_amount), 0)
    FROM orders
    WHERE franchise_id = ?
    AND status != 'cancelled'
");
$stmt->execute([$franchise_id]);
$earnings = (float)$stmt->fetchColumn();

$franchise_name = htmlspecialchars(
    $franchise['name'] ?? 'My Franchise',
    ENT_QUOTES,
    'UTF-8'
);
$franchise_status = strtolower(trim((string)($franchise['status'] ?? 'active')));
$franchise_address = trim((string)($franchise['address'] ?? $franchise['location'] ?? ''));
?>

<!DOCTYPE html>
<html lang="tl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#0e0e0e">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">

    <title>Dashboard | <?= $franchise_name ?> - HABHAB</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

    <style>
        *, *::before, *::after {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            -webkit-tap-highlight-color: transparent;
        }

        :root {
            --bg-main: #0e0e0e;
            --bg-card: #151515;
            --bg-card-hover: #1b1b1c;
            --bg-elevated: #1f1f21;
            --border-subtle: rgba(255, 255, 255, 0.09);
            --border-strong: rgba(216, 190, 138, 0.36);
            --text-primary: #f5f5f4;
            --text-secondary: #a1a1aa;
            --text-muted: #71717a;
            --accent: #d8be8a;
            --accent-hover: #e5cf9f;
            --accent-ink: #121212;
            --accent-soft: rgba(216, 190, 138, 0.12);
            --success: #4ade80;
            --success-soft: rgba(74, 222, 128, 0.12);
            --success-border: rgba(74, 222, 128, 0.32);
        }

        body {
            background:
                radial-gradient(circle at 15% 10%, rgba(216, 190, 138, 0.08), transparent 36%),
                radial-gradient(circle at 88% 22%, rgba(216, 190, 138, 0.04), transparent 34%),
                var(--bg-main);
            color: var(--text-primary);
            min-height: 100dvh;
            line-height: 1.5;
            overflow-x: clip;
            padding-bottom: env(safe-area-inset-bottom);
        }

        a, button {
            touch-action: manipulation;
        }

        .dashboard-icon {
            display: block;
            width: 1em;
            height: 1em;
            fill: none;
            stroke: currentColor;
            stroke-width: 1.8;
            stroke-linecap: round;
            stroke-linejoin: round;
            flex: 0 0 auto;
        }

        a:focus-visible,
        button:focus-visible {
            outline: 2px solid var(--accent);
            outline-offset: 2px;
        }

        /* Main Layout */
        .dashboard-wrapper {
            width: min(92%, 1350px);
            margin: 0 auto;
            padding: clamp(1.35rem, 3.5vw, 2.4rem) 0 clamp(2.5rem, 5vw, 3.75rem);
        }

        /* Welcome Header */
        .welcome-section {
            position: relative;
            overflow: hidden;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 18px;
            margin-bottom: clamp(1.35rem, 3vw, 2rem);
            padding: clamp(1.3rem, 3vw, 2rem);
            background:
                linear-gradient(135deg, rgba(255, 255, 255, 0.04) 0%, rgba(216, 190, 138, 0.045) 100%),
                var(--bg-card);
            border: 1px solid var(--border-subtle);
            border-radius: 20px;
            box-shadow: 0 20px 50px rgba(0, 0, 0, 0.42);
        }

        .welcome-section::before {
            content: "";
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 1px;
            background: linear-gradient(90deg, transparent, rgba(216, 190, 138, 0.45), transparent);
            pointer-events: none;
        }

        .welcome-text {
            min-width: 0;
            flex: 1;
        }

        .welcome-meta-row {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        .welcome-text small {
            display: inline-flex;
            align-items: center;
            color: var(--accent);
            text-transform: uppercase;
            letter-spacing: 0.12em;
            font-size: 0.66rem;
            font-weight: 700;
            padding: 4px 10px;
            border-radius: 999px;
            background: var(--accent-soft);
            border: 1px solid var(--border-strong);
        }

        .store-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            font-size: 0.68rem;
            font-weight: 700;
            padding: 4px 10px;
            border-radius: 999px;
            text-transform: capitalize;
        }

        .store-badge.is-approved {
            background: var(--success-soft);
            border: 1px solid var(--success-border);
            color: var(--success);
        }

        .store-badge.is-pending {
            background: var(--accent-soft);
            border: 1px solid var(--border-strong);
            color: var(--accent);
        }

        .welcome-text h1 {
            font-size: clamp(1.5rem, 3.6vw, 2.25rem);
            margin-top: 0.7rem;
            font-weight: 800;
            letter-spacing: -0.025em;
            line-height: 1.16;
            color: var(--text-primary);
            overflow-wrap: anywhere;
        }

        .welcome-text h1 span {
            color: var(--accent);
        }

        .welcome-text p {
            color: var(--text-secondary);
            margin-top: 0.45rem;
            font-size: clamp(0.84rem, 1.35vw, 0.93rem);
            max-width: 58ch;
        }

        .welcome-address {
            display: inline-flex;
            align-items: flex-start;
            gap: 6px;
            margin-top: 0.65rem;
            padding: 5px 10px;
            border-radius: 9px;
            background: rgba(255, 255, 255, 0.025);
            border: 1px solid var(--border-subtle);
            color: var(--text-secondary);
            font-size: 0.75rem;
            line-height: 1.4;
            overflow-wrap: anywhere;
        }

        .welcome-address i {
            color: var(--accent);
            margin-top: 2px;
            flex-shrink: 0;
        }

        .brand-mark {
            width: 56px;
            height: 56px;
            border-radius: 16px;
            background: linear-gradient(135deg, var(--accent) 0%, #bfa167 100%);
            border: 1px solid var(--accent-hover);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.4rem;
            color: var(--accent-ink);
            box-shadow: 0 12px 28px rgba(216, 190, 138, 0.18);
            flex-shrink: 0;
        }

        /* Status Alert */
        .status-alert {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            background: var(--accent-soft);
            border: 1px solid var(--border-strong);
            border-radius: 14px;
            padding: 13px 16px;
            margin-bottom: 1.5rem;
            color: var(--text-primary);
        }

        .status-alert i {
            font-size: 1.15rem;
            color: var(--accent);
            margin-top: 2px;
            flex-shrink: 0;
        }

        .status-alert strong {
            display: block;
            font-size: 0.86rem;
            color: var(--accent);
            margin-bottom: 2px;
        }

        .status-alert p {
            font-size: 0.8rem;
            color: var(--text-secondary);
        }

        /* Section Heading */
        .section-heading {
            display: flex;
            justify-content: space-between;
            align-items: baseline;
            margin-bottom: 0.85rem;
            gap: 8px;
            flex-wrap: wrap;
        }

        .section-heading h2 {
            font-size: clamp(1rem, 1.9vw, 1.2rem);
            font-weight: 800;
            letter-spacing: -0.015em;
            color: var(--text-primary);
        }

        .section-heading span {
            font-size: 0.64rem;
            font-weight: 700;
            letter-spacing: 0.11em;
            text-transform: uppercase;
            color: var(--text-muted);
        }

        /* Statistics */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 14px;
            margin-bottom: clamp(1.75rem, 3.5vw, 2.4rem);
        }

        .stat-card {
            position: relative;
            overflow: hidden;
            background: linear-gradient(180deg, rgba(255, 255, 255, 0.02) 0%, rgba(255, 255, 255, 0) 100%), var(--bg-card);
            border: 1px solid var(--border-subtle);
            border-radius: 18px;
            padding: clamp(1.15rem, 2.4vw, 1.5rem);
            box-shadow: 0 16px 36px rgba(0, 0, 0, 0.32);
            transition: transform 0.22s ease, border-color 0.22s ease, background 0.22s ease;
        }

        .stat-card:hover {
            transform: translateY(-3px);
            border-color: var(--border-strong);
            background: var(--bg-card-hover);
        }

        .stat-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .stat-icon {
            width: 42px;
            height: 42px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 12px;
            background: var(--accent-soft);
            border: 1px solid var(--border-strong);
            color: var(--accent);
            font-size: 1rem;
        }

        .stat-label {
            margin-top: 1rem;
            font-size: 0.78rem;
            color: var(--text-secondary);
            font-weight: 600;
        }

        .stat-number {
            font-size: clamp(1.45rem, 2.7vw, 2rem);
            font-weight: 800;
            margin-top: 4px;
            letter-spacing: -0.02em;
            color: var(--accent);
            line-height: 1.15;
            font-variant-numeric: tabular-nums;
        }

        .stat-description {
            color: var(--text-muted);
            font-size: 0.73rem;
            margin-top: 6px;
        }

        .stat-decoration {
            position: absolute;
            right: -16px;
            bottom: -22px;
            font-size: 5.75rem;
            color: rgba(216, 190, 138, 0.035);
            transform: rotate(-15deg);
            pointer-events: none;
        }

        /* Quick Actions */
        .actions-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 14px;
            margin-bottom: clamp(1.75rem, 3.5vw, 2.4rem);
        }

        .action-card {
            position: relative;
            display: flex;
            flex-direction: column;
            min-height: 48px;
            padding: clamp(1.2rem, 2.5vw, 1.55rem);
            background: linear-gradient(180deg, rgba(255, 255, 255, 0.02) 0%, rgba(255, 255, 255, 0) 100%), var(--bg-card);
            border: 1px solid var(--border-subtle);
            border-radius: 18px;
            text-decoration: none;
            color: var(--text-primary);
            box-shadow: 0 16px 36px rgba(0, 0, 0, 0.32);
            transition: transform 0.22s ease, border-color 0.22s ease, background 0.22s ease;
        }

        .action-card:hover {
            background: var(--bg-card-hover);
            border-color: var(--border-strong);
            transform: translateY(-3px);
        }

        .action-card:active {
            transform: scale(0.99);
        }

        .action-icon {
            width: 46px;
            height: 46px;
            border-radius: 13px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: var(--accent-soft);
            border: 1px solid var(--border-strong);
            font-size: 1.1rem;
            color: var(--accent);
            margin-bottom: 1rem;
            flex-shrink: 0;
        }

        .action-card h3 {
            font-size: 0.98rem;
            font-weight: 800;
            margin-bottom: 4px;
            color: var(--text-primary);
        }

        .action-card p {
            color: var(--text-secondary);
            font-size: 0.78rem;
            line-height: 1.52;
            padding-right: 24px;
        }

        .action-arrow {
            position: absolute;
            right: 18px;
            bottom: 20px;
            color: var(--text-muted);
            font-size: 0.86rem;
            transition: transform 0.2s ease, color 0.2s ease;
            pointer-events: none;
        }

        .action-card:hover .action-arrow {
            color: var(--accent);
            transform: translateX(3px);
        }

        /* Footer */
        .dashboard-footer {
            border-top: 1px solid var(--border-subtle);
            margin-top: 2rem;
            padding-top: 1.15rem;
            display: flex;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 8px;
            color: var(--text-muted);
            font-size: 0.74rem;
        }

        .dashboard-footer strong {
            color: var(--accent);
            letter-spacing: 0.06em;
        }

        /* Tablet */
        @media (max-width: 850px) {
            .stats-grid,
            .actions-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        /* Mobile Phone: Clean, uncluttered & easy to scan */
        @media (max-width: 600px) {
            .dashboard-wrapper {
                width: 94%;
                padding: 0.9rem 0 2.25rem;
            }

            .welcome-section {
                padding: 1rem 1.05rem;
                border-radius: 17px;
                gap: 12px;
                margin-bottom: 1.1rem;
            }

            .brand-mark {
                width: 42px;
                height: 42px;
                font-size: 1.05rem;
                border-radius: 12px;
            }

            .welcome-text h1 {
                font-size: 1.38rem;
                margin-top: 0.55rem;
            }

            .welcome-text p {
                font-size: 0.8rem;
                margin-top: 0.3rem;
            }

            .welcome-address {
                margin-top: 0.5rem;
                padding: 4px 8px;
                font-size: 0.72rem;
            }

            .section-heading {
                margin-bottom: 0.65rem;
            }

            .section-heading h2 {
                font-size: 0.98rem;
            }

            /* Compact horizontal stat row on phone so it doesn't feel long/cluttered */
            .stats-grid {
                grid-template-columns: 1fr;
                gap: 9px;
                margin-bottom: 1.35rem;
            }

            .stat-card {
                display: grid;
                grid-template-columns: 40px minmax(0, 1fr) auto;
                grid-template-areas:
                    "icon label num"
                    "icon desc num";
                align-items: center;
                column-gap: 11px;
                row-gap: 1px;
                padding: 0.85rem 0.95rem;
                border-radius: 15px;
            }

            .stat-top {
                grid-area: icon;
            }

            .stat-icon {
                width: 40px;
                height: 40px;
                border-radius: 11px;
                font-size: 0.92rem;
            }

            .stat-label {
                grid-area: label;
                margin-top: 0;
                font-size: 0.76rem;
                align-self: end;
            }

            .stat-description {
                grid-area: desc;
                margin-top: 0;
                font-size: 0.68rem;
                align-self: start;
                white-space: nowrap;
                overflow: hidden;
                text-overflow: ellipsis;
            }

            .stat-number {
                grid-area: num;
                margin-top: 0;
                font-size: 1.15rem;
                text-align: right;
            }

            .stat-decoration {
                display: none;
            }

            /* Clean tappable action rows on mobile */
            .actions-grid {
                grid-template-columns: 1fr;
                gap: 9px;
                margin-bottom: 1.35rem;
            }

            .action-card {
                display: grid;
                grid-template-columns: 42px minmax(0, 1fr) 16px;
                grid-template-areas:
                    "icon title arrow"
                    "icon desc arrow";
                align-items: center;
                column-gap: 11px;
                row-gap: 2px;
                padding: 0.9rem 0.95rem;
                border-radius: 15px;
            }

            .action-icon {
                grid-area: icon;
                width: 42px;
                height: 42px;
                margin-bottom: 0;
                border-radius: 11px;
                font-size: 1rem;
            }

            .action-card h3 {
                grid-area: title;
                margin-bottom: 0;
                font-size: 0.92rem;
                align-self: end;
            }

            .action-card p {
                grid-area: desc;
                padding-right: 0;
                font-size: 0.73rem;
                line-height: 1.38;
                align-self: start;
            }

            .action-arrow {
                grid-area: arrow;
                position: static;
                font-size: 0.82rem;
                align-self: center;
            }

            .dashboard-footer {
                margin-top: 1.25rem;
                padding-top: 0.95rem;
                font-size: 0.7rem;
                flex-direction: column;
                gap: 3px;
            }
        }
    </style>
</head>

<body>

    <?php include '../includes/navbar.php'; ?>

    <main class="dashboard-wrapper">

        <!-- Welcome Section -->
        <section class="welcome-section">

            <div class="welcome-text">
                <div class="welcome-meta-row">
                    <small>HABHAB / FRANCHISE</small>
                    <?php if ($franchise_status === 'pending'): ?>
                        <span class="store-badge is-pending">
                            <svg class="dashboard-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3h12M6 21h12M7 3c0 4 2 6 5 9-3 3-5 5-5 9m10-18c0 4-2 6-5 9 3 3 5 5 5 9"/></svg> Pending
                        </span>
                    <?php else: ?>
                        <span class="store-badge is-approved">
                            <svg class="dashboard-icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="m8 12 2.5 2.5L16 9"/></svg> <?= htmlspecialchars($franchise_status !== '' ? $franchise_status : 'Active', ENT_QUOTES, 'UTF-8') ?>
                        </span>
                    <?php endif; ?>
                </div>

                <h1>
                    Welcome back,
                    <span><?= $franchise_name ?></span>
                </h1>

                <p>
                    Manage your store, monitor orders, and track your business performance.
                </p>

                <?php if ($franchise_address !== ''): ?>
                    <div class="welcome-address">
                        <svg class="dashboard-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 10c0 5-8 11-8 11S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/></svg>
                        <span><?= htmlspecialchars($franchise_address, ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                <?php endif; ?>
            </div>

            <div class="brand-mark">
                <svg class="dashboard-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 10h18l-1.5-6h-15L3 10Z"/><path d="M5 10v10h14V10M9 20v-6h6v6M3 10a3 3 0 0 0 6 0 3 3 0 0 0 6 0 3 3 0 0 0 6 0"/></svg>
            </div>

        </section>

        <!-- Pending Approval Notice -->
        <?php if ($franchise_status === 'pending'): ?>

            <div class="status-alert">
                <svg class="dashboard-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3h12M6 21h12M7 3c0 4 2 6 5 9-3 3-5 5-5 9m10-18c0 4-2 6-5 9 3 3 5 5 5 9"/></svg>

                <div>
                    <strong>Application Under Review</strong>
                    <p>
                        Ang iyong tindahan ay hinihintay pa ang pag-apruba ng administrator.
                    </p>
                </div>
            </div>

        <?php endif; ?>

        <!-- Statistics -->
        <div class="section-heading">
            <h2>Business Overview</h2>
            <span>STORE PERFORMANCE</span>
        </div>

        <section class="stats-grid">

            <!-- Total Orders -->
            <div class="stat-card">

                <div class="stat-top">
                    <div class="stat-icon">
                        <svg class="dashboard-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 3h14v18l-3-2-4 2-4-2-3 2V3Z"/><path d="M8 8h8M8 12h8M8 16h4"/></svg>
                    </div>
                </div>

                <div class="stat-label">Kabuhoang Order</div>

                <div class="stat-number">
                    <?= number_format($total_orders) ?>
                </div>

                <div class="stat-description">
                    Total orders received
                </div>

                <svg class="dashboard-icon stat-decoration" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 3h14v18l-3-2-4 2-4-2-3 2V3Z"/><path d="M8 8h8M8 12h8M8 16h4"/></svg>

            </div>

            <!-- Pending Orders -->
            <div class="stat-card">

                <div class="stat-top">
                    <div class="stat-icon">
                        <svg class="dashboard-icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                    </div>
                </div>

                <div class="stat-label">Nakabinbing Order</div>

                <div class="stat-number">
                    <?= number_format($pending_orders) ?>
                </div>

                <div class="stat-description">
                    Waiting for confirmation
                </div>

                <svg class="dashboard-icon stat-decoration" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>

            </div>

            <!-- Earnings -->
            <div class="stat-card">

                <div class="stat-top">
                    <div class="stat-icon">
                        <svg class="dashboard-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6.5A2.5 2.5 0 0 1 6.5 4H20v16H6.5A2.5 2.5 0 0 1 4 17.5v-11Z"/><path d="M4 7h16M15 13h5"/><circle cx="15" cy="13" r=".7"/></svg>
                    </div>
                </div>

                <div class="stat-label">Kabuhoang Kita</div>

                <div class="stat-number">
                    ₱<?= number_format($earnings, 2) ?>
                </div>

                <div class="stat-description">
                    Excludes cancelled orders
                </div>

                <svg class="dashboard-icon stat-decoration" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6.5A2.5 2.5 0 0 1 6.5 4H20v16H6.5A2.5 2.5 0 0 1 4 17.5v-11Z"/><path d="M4 7h16M15 13h5"/><circle cx="15" cy="13" r=".7"/></svg>

            </div>

        </section>

        <!-- Quick Actions -->
        <div class="section-heading">
            <h2>Manage Your Store</h2>
            <span>QUICK ACCESS</span>
        </div>

        <section class="actions-grid">

            <!-- Categories -->
            <a href="manage_categories.php" class="action-card">
                <div class="action-icon">
                    <svg class="dashboard-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="m12 3 9 5-9 5-9-5 9-5Z"/><path d="m3 12 9 5 9-5M3 16l9 5 9-5"/></svg>
                </div>
                <h3>Mga Kategorya</h3>
                <p>Organize your food categories to keep your menu neat.</p>
                <svg class="dashboard-icon action-arrow" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6"/></svg>
            </a>

            <!-- Menu -->
            <a href="my_menu.php" class="action-card">
                <div class="action-icon">
                    <svg class="dashboard-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3v7M9 3v7M6 7h3M7.5 10v11M16 3v18M16 3c2 2 3 5 3 8v1h-3"/></svg>
                </div>
                <h3>Aking Menu</h3>
                <p>Add food items, update prices, and manage availability.</p>
                <svg class="dashboard-icon action-arrow" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6"/></svg>
            </a>

            <!-- Orders -->
            <a href="orders.php" class="action-card">
                <div class="action-icon">
                    <svg class="dashboard-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="m3 7 9-4 9 4v10l-9 4-9-4V7Z"/><path d="m3 7 9 4 9-4M12 11v10M8 5l9 4"/></svg>
                </div>
                <h3>Mga Order</h3>
                <p>View incoming customer orders and update status.</p>
                <svg class="dashboard-icon action-arrow" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6"/></svg>
            </a>

        </section>

        <footer class="dashboard-footer">
            <div><strong>HABHAB</strong> — Multi-Franchise Platform</div>
            <div>Franchise Management Dashboard</div>
        </footer>

    </main>

</body>
</html>
<?php ob_end_flush(); ?>
