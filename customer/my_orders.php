<?php
session_start();

require_once '../includes/helpers.php';
require_once '../config/db_connect.php';

require_login();

$user_id = $_SESSION['user_id'];

// Get all user orders
$stmt = $pdo->prepare("
    SELECT o.*, f.name AS franchise_name
    FROM orders o
    JOIN franchises f ON o.franchise_id = f.id
    WHERE o.user_id = ?
    ORDER BY o.ordered_at DESC
");
$stmt->execute([$user_id]);
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totalOrders = count($orders);
$activeOrders = 0;
$completedOrders = 0;

foreach ($orders as $order) {
    if (in_array($order['status'], ['pending', 'confirmed', 'preparing', 'ready_for_pickup', 'out_for_delivery'])) {
        $activeOrders++;
    }

    if ($order['status'] === 'delivered') {
        $completedOrders++;
    }
}

$statusText = [
    'pending' => 'Pending',
    'confirmed' => 'Confirmed',
    'preparing' => 'Preparing',
    'ready_for_pickup' => 'Ready for Pickup',
    'out_for_delivery' => 'Out for Delivery',
    'delivered' => 'Delivered',
    'cancelled' => 'Cancelled'
];

$statusIcons = [
    'pending' => 'fa-clock',
    'confirmed' => 'fa-circle-check',
    'preparing' => 'fa-fire-burner',
    'ready_for_pickup' => 'fa-bell',
    'out_for_delivery' => 'fa-motorcycle',
    'delivered' => 'fa-check-double',
    'cancelled' => 'fa-circle-xmark'
];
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

    <title>My Orders | HABHAB</title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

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
            --success: #4ade80;
            --success-bg: rgba(74, 222, 128, 0.14);
            --success-border: rgba(74, 222, 128, 0.35);
        }

        *, *::before, *::after {
            box-sizing: border-box;
            -webkit-tap-highlight-color: transparent;
        }

        body {
            margin: 0;
            background:
                radial-gradient(circle at 18% 12%, rgba(216, 190, 138, 0.06), transparent 34%),
                radial-gradient(circle at 85% 25%, rgba(255, 255, 255, 0.03), transparent 30%),
                var(--bg-main);
            color: var(--text-primary);
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            min-height: 100vh;
            line-height: 1.5;
            overflow-x: hidden;
            padding-bottom: env(safe-area-inset-bottom);
        }

        .orders-page {
            width: min(92%, 1150px);
            margin: 0 auto;
            padding: clamp(1.15rem, 3vw, 2rem) 0 clamp(2.5rem, 5vw, 3.75rem);
        }

        .orders-hero {
            position: relative;
            overflow: hidden;
            padding: clamp(1.25rem, 3.2vw, 2rem) clamp(1.35rem, 3.5vw, 2.25rem);
            border: 1px solid var(--border-subtle);
            border-radius: 18px;
            background:
                linear-gradient(135deg, rgba(255, 255, 255, 0.035) 0%, rgba(216, 190, 138, 0.03) 100%),
                var(--bg-card);
            box-shadow: 0 20px 48px rgba(0, 0, 0, 0.4);
            margin-bottom: clamp(1rem, 2.5vw, 1.4rem);
        }

        .orders-hero::before {
            content: "";
            position: absolute;
            width: clamp(200px, 26vw, 280px);
            height: clamp(200px, 26vw, 280px);
            border: 1px solid rgba(216, 190, 138, 0.12);
            border-radius: 50%;
            right: -50px;
            top: -90px;
            box-shadow:
                0 0 0 35px rgba(255, 255, 255, 0.015),
                0 0 0 70px rgba(255, 255, 255, 0.01);
            pointer-events: none;
        }

        .hero-content {
            position: relative;
            z-index: 2;
        }

        .hero-tag {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 5px 11px;
            border-radius: 999px;
            background: var(--accent-soft);
            border: 1px solid var(--border-strong);
            color: var(--accent);
            font-size: 0.64rem;
            font-weight: 700;
            letter-spacing: 0.14em;
            text-transform: uppercase;
        }

        .orders-hero h1 {
            font-size: clamp(1.55rem, 3.6vw, 2.3rem);
            font-weight: 800;
            margin: 0.7rem 0 0.35rem;
            letter-spacing: -0.03em;
            line-height: 1.12;
        }

        .orders-hero h1 span {
            color: var(--accent);
        }

        .orders-hero p {
            color: var(--text-secondary);
            font-size: clamp(0.8rem, 1.25vw, 0.88rem);
            line-height: 1.6;
            max-width: 550px;
            margin: 0;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
            margin-bottom: clamp(1.15rem, 2.5vw, 1.6rem);
        }

        .stat-card {
            background: var(--bg-card);
            border: 1px solid var(--border-subtle);
            border-radius: 14px;
            padding: 13px 16px;
            display: flex;
            align-items: center;
            gap: 12px;
            box-shadow: 0 12px 24px rgba(0, 0, 0, 0.25);
            transition: transform 0.2s ease, border-color 0.2s ease, background 0.2s ease;
        }

        .stat-card:hover {
            transform: translateY(-2px);
            border-color: var(--border-strong);
            background: var(--bg-card-hover);
        }

        .stat-icon {
            width: 38px;
            height: 38px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 11px;
            background: var(--accent-soft);
            border: 1px solid var(--border-strong);
            color: var(--accent);
            font-size: 0.92rem;
            flex-shrink: 0;
        }

        .stat-card small {
            display: block;
            color: var(--text-muted);
            font-size: 0.62rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            margin-bottom: 2px;
        }

        .stat-card strong {
            font-size: clamp(1.15rem, 2vw, 1.4rem);
            font-weight: 800;
            color: var(--text-primary);
            line-height: 1.1;
        }

        .section-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
            margin: 1.1rem 0 0.85rem;
        }

        .section-heading h2 {
            font-size: clamp(1.08rem, 1.9vw, 1.28rem);
            font-weight: 800;
            letter-spacing: -0.02em;
            margin: 0;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .section-heading h2 i {
            color: var(--accent);
        }

        .section-heading span {
            color: var(--text-muted);
            font-size: 0.76rem;
            font-weight: 600;
        }

        .order-list {
            display: grid;
            gap: 12px;
        }

        .order-card {
            background: var(--bg-card);
            border: 1px solid var(--border-subtle);
            border-radius: 15px;
            padding: clamp(0.95rem, 2.2vw, 1.2rem) clamp(1rem, 2.4vw, 1.35rem);
            box-shadow: 0 14px 30px rgba(0, 0, 0, 0.3);
            transition: transform 0.2s ease, border-color 0.2s ease, background 0.2s ease;
        }

        .order-card:hover {
            border-color: var(--border-strong);
            background: var(--bg-card-hover);
            transform: translateY(-2px);
        }

        .order-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
            padding-bottom: 11px;
            border-bottom: 1px solid var(--border-subtle);
        }

        .store-info {
            display: flex;
            align-items: center;
            gap: 11px;
        }

        .store-icon {
            width: 38px;
            height: 38px;
            border-radius: 10px;
            background: linear-gradient(135deg, var(--accent) 0%, #bfa167 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--accent-ink);
            font-size: 0.9rem;
            box-shadow: 0 6px 14px rgba(216, 190, 138, 0.14);
            flex-shrink: 0;
        }

        .store-info h3 {
            font-size: 0.92rem;
            margin: 0 0 2px;
            font-weight: 800;
            color: var(--text-primary);
        }

        .order-date {
            color: var(--text-muted);
            font-size: 0.72rem;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }

        .order-status {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            border: 1px solid var(--border-strong);
            background: var(--accent-soft);
            color: var(--accent);
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 0.64rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.06em;
        }

        .status-delivered {
            border-color: var(--success-border);
            background: var(--success-bg);
            color: var(--success);
        }

        .status-cancelled {
            border-color: rgba(239, 68, 68, 0.35);
            background: rgba(239, 68, 68, 0.14);
            color: #f87171;
        }

        .status-preparing,
        .status-out_for_delivery,
        .status-ready_for_pickup {
            border-color: var(--border-strong);
            background: var(--accent-soft);
            color: var(--accent);
        }

        .order-details {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
            padding: 12px 0;
        }

        .detail-box small {
            display: block;
            color: var(--accent);
            font-size: 0.62rem;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            font-weight: 700;
            margin-bottom: 3px;
        }

        .detail-box strong {
            display: block;
            font-size: 0.8rem;
            font-weight: 700;
            color: var(--text-primary);
            overflow-wrap: anywhere;
        }

        .detail-box .amount {
            font-size: clamp(0.96rem, 1.7vw, 1.12rem);
            font-weight: 800;
            color: var(--accent);
        }

        .order-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
            border-top: 1px solid var(--border-subtle);
            padding-top: 11px;
        }

        .order-number {
            color: var(--text-muted);
            font-size: 0.73rem;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }

        .btn-detail {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            padding: 7px 14px;
            border-radius: 9px;
            background: var(--accent);
            color: var(--accent-ink);
            text-decoration: none;
            font-size: 0.75rem;
            font-weight: 700;
            transition: background 0.2s ease, transform 0.15s ease;
        }

        .btn-detail:hover {
            background: var(--accent-hover);
            transform: translateY(-1px);
        }

        .empty-state {
            text-align: center;
            background: var(--bg-card);
            border: 1px dashed var(--border-strong);
            border-radius: 18px;
            padding: clamp(2.25rem, 5vw, 3.25rem) 1.5rem;
        }

        .empty-icon {
            width: 64px;
            height: 64px;
            border-radius: 18px;
            background: var(--accent-soft);
            border: 1px solid var(--border-strong);
            color: var(--accent);
            font-size: 1.5rem;
            display: flex;
            justify-content: center;
            align-items: center;
            margin: 0 auto 1rem;
        }

        .empty-state h2 {
            font-size: 1.25rem;
            font-weight: 800;
            margin: 0 0 6px;
        }

        .empty-state p {
            color: var(--text-secondary);
            font-size: 0.84rem;
            margin-bottom: 1.25rem;
        }

        .btn-shop {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 18px;
            background: var(--accent);
            color: var(--accent-ink);
            text-decoration: none;
            border-radius: 10px;
            font-size: 0.8rem;
            font-weight: 700;
            transition: background 0.2s ease, transform 0.15s ease;
        }

        .btn-shop:hover {
            background: var(--accent-hover);
            transform: translateY(-1px);
        }

        .success-message {
            background: var(--success-bg);
            border: 1px solid var(--success-border);
            color: var(--success);
            padding: 11px 14px;
            border-radius: 11px;
            margin-bottom: 1rem;
            font-size: 0.82rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        @media (max-width: 650px) {
            .orders-page {
                width: 94%;
                padding: 0.95rem 0 2.25rem;
            }

            .orders-hero {
                padding: 1.1rem 1rem;
                border-radius: 15px;
                margin-bottom: 0.9rem;
            }

            .orders-hero h1 {
                font-size: 1.42rem;
                margin: 0.5rem 0 0.25rem;
            }

            .stats-grid {
                grid-template-columns: repeat(3, minmax(0, 1fr));
                gap: 7px;
                margin-bottom: 1rem;
            }

            .stat-card {
                padding: 9px 10px;
                gap: 8px;
                border-radius: 12px;
            }

            .stat-icon {
                width: 30px;
                height: 30px;
                font-size: 0.78rem;
                border-radius: 8px;
            }

            .stat-card small {
                font-size: 0.54rem;
            }

            .stat-card strong {
                font-size: 1rem;
            }

            .order-card {
                padding: 12px;
                border-radius: 13px;
            }

            .order-details {
                grid-template-columns: 1fr 1fr;
                gap: 10px;
                padding: 10px 0;
            }

            .order-top {
                flex-direction: row;
                align-items: flex-start;
            }

            .btn-detail {
                width: 100%;
                padding: 8px 12px;
            }
        }

        @media (max-width: 380px) {
            .stats-grid,
            .order-details {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>

<?php include '../includes/navbar.php'; ?>

<main class="orders-page">

    <section class="orders-hero">
        <div class="hero-content">
            <div class="hero-tag">
                <i class="fa-solid fa-receipt"></i>
                HABHAB ORDER CENTER
            </div>

            <h1>My <span>Orders.</span></h1>

            <p>
                Track your food orders, check their current status,
                and view your order details all in one place.
            </p>
        </div>
    </section>

    <?php if (isset($_GET['success'])): ?>
        <div class="success-message">
            <i class="fa-solid fa-circle-check"></i>
            Your order has been placed successfully! Please wait for the store confirmation.
        </div>
    <?php endif; ?>

    <section class="stats-grid">

        <div class="stat-card">
            <div class="stat-icon">
                <i class="fa-solid fa-receipt"></i>
            </div>
            <div>
                <small>Total Orders</small>
                <strong><?= $totalOrders ?></strong>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon">
                <i class="fa-solid fa-truck-fast"></i>
            </div>
            <div>
                <small>Active Orders</small>
                <strong><?= $activeOrders ?></strong>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon">
                <i class="fa-solid fa-circle-check"></i>
            </div>
            <div>
                <small>Completed Orders</small>
                <strong><?= $completedOrders ?></strong>
            </div>
        </div>

    </section>

    <div class="section-heading">
        <h2><i class="fa-solid fa-clock-rotate-left"></i> Order History</h2>
        <span><?= $totalOrders ?> order(s) found</span>
    </div>

    <?php if (empty($orders)): ?>

        <section class="empty-state">
            <div class="empty-icon">
                <i class="fa-solid fa-bag-shopping"></i>
            </div>

            <h2>No Orders Yet</h2>

            <p>
                You haven't placed any orders yet.
                Explore our stores and find something delicious!
            </p>

            <a href="index.php" class="btn-shop">
                <i class="fa-solid fa-store"></i>
                Explore Stores
            </a>
        </section>

    <?php else: ?>

        <section class="order-list">

            <?php foreach ($orders as $o): ?>

                <?php
                    $status = $o['status'] ?? 'pending';
                    $statusLabel = $statusText[$status] ?? ucfirst(str_replace('_', ' ', $status));
                    $statusIcon = $statusIcons[$status] ?? 'fa-circle-info';
                ?>

                <article class="order-card">

                    <div class="order-top">

                        <div class="store-info">
                            <div class="store-icon">
                                <i class="fa-solid fa-store"></i>
                            </div>

                            <div>
                                <h3><?= htmlspecialchars($o['franchise_name'] ?? 'HABHAB Store') ?></h3>

                                <div class="order-date">
                                    <i class="fa-regular fa-calendar"></i>
                                    <?= !empty($o['ordered_at']) ? date('F j, Y • g:i A', strtotime($o['ordered_at'])) : 'Date unavailable' ?>
                                </div>
                            </div>
                        </div>

                        <span class="order-status status-<?= htmlspecialchars($status) ?>">
                            <i class="fa-solid <?= htmlspecialchars($statusIcon) ?>"></i>
                            <?= htmlspecialchars($statusLabel) ?>
                        </span>

                    </div>

                    <div class="order-details">

                        <div class="detail-box">
                            <small>Total Amount</small>
                            <strong class="amount">
                                ₱<?= number_format((float)($o['total_amount'] ?? 0), 2) ?>
                            </strong>
                        </div>

                        <div class="detail-box">
                            <small>Payment Method</small>
                            <strong>
                                <?= htmlspecialchars(strtoupper($o['payment_method'] ?? 'Not specified')) ?>
                            </strong>
                        </div>

                        <div class="detail-box">
                            <small>Delivery Address</small>
                            <strong>
                                <?= htmlspecialchars($o['delivery_address'] ?? 'Not specified') ?>
                            </strong>
                        </div>

                    </div>

                    <div class="order-footer">

                        <span class="order-number">
                            <i class="fa-solid fa-hashtag"></i>
                            Order Reference: <?= (int)$o['id'] ?>
                        </span>

                        <a href="order_detail.php?id=<?= (int)$o['id'] ?>" class="btn-detail">
                            View Order Details
                            <i class="fa-solid fa-arrow-right"></i>
                        </a>

                    </div>

                </article>

            <?php endforeach; ?>

        </section>

    <?php endif; ?>

</main>

</body>
</html>