<?php
ob_start();
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once '../includes/helpers.php';
require_once '../config/db_connect.php';

require_login();
require_role(['admin']);

// Dashboard Statistics
$total_users = (int)$pdo->query("
    SELECT COUNT(*) FROM users WHERE role != 'admin'
")->fetchColumn();

$total_franchises = (int)$pdo->query("
    SELECT COUNT(*) FROM franchises
")->fetchColumn();

$pending_franchises = (int)$pdo->query("
    SELECT COUNT(*) FROM franchises WHERE status = 'pending'
")->fetchColumn();

$total_orders = (int)$pdo->query("
    SELECT COUNT(*) FROM orders
")->fetchColumn();

$total_revenue = (float)($pdo->query("
    SELECT COALESCE(SUM(total_amount), 0)
    FROM orders
    WHERE status != 'cancelled'
")->fetchColumn() ?? 0);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Admin Dashboard | HABHAB</title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

    <style>
        *, *::before, *::after {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: #0b0b0b;
            color: #f5f5f5;
            font-family: 'Inter', sans-serif;
        }

        a {
            text-decoration: none;
        }

        .admin-container {
            max-width: 1250px;
            margin: auto;
            padding: 40px 22px 70px;
        }

        /* HERO SECTION */

        .admin-hero {
            position: relative;
            overflow: hidden;
            padding: 42px;
            border-radius: 24px;
            border: 1px solid #353535;
            background: linear-gradient(120deg, #252525, #111 60%, #303030);
            margin-bottom: 30px;
        }

        .admin-hero::before {
            content: "";
            position: absolute;
            width: 300px;
            height: 300px;
            border: 1px solid rgba(255,255,255,.09);
            border-radius: 50%;
            right: -75px;
            top: -120px;
            box-shadow:
                0 0 0 35px rgba(255,255,255,.025),
                0 0 0 75px rgba(255,255,255,.018);
        }

        .hero-content {
            position: relative;
            z-index: 1;
        }

        .admin-label {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            padding: 8px 14px;
            border-radius: 30px;
            background: #383838;
            color: #ddd;
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 1.5px;
        }

        .admin-hero h1 {
            font-size: clamp(30px, 5vw, 46px);
            font-weight: 900;
            letter-spacing: -1.8px;
            margin: 20px 0 10px;
        }

        .admin-hero h1 span {
            color: #aaa;
        }

        .admin-hero p {
            color: #aaa;
            max-width: 570px;
            font-size: 14px;
            line-height: 1.8;
            margin: 0;
        }

        .hero-decoration {
            position: absolute;
            right: 45px;
            bottom: 28px;
            font-size: 105px;
            color: rgba(255,255,255,.07);
            transform: rotate(-12deg);
        }

        /* DASHBOARD SECTION TITLE */

        .section-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            margin: 38px 0 19px;
        }

        .section-heading h2 {
            font-size: 19px;
            font-weight: 800;
            margin: 0;
        }

        .section-heading span {
            color: #888;
            font-size: 11px;
        }

        /* STATISTICS */

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(5, minmax(0, 1fr));
            gap: 15px;
        }

        .stat-card {
            position: relative;
            overflow: hidden;
            background: #171717;
            border: 1px solid #303030;
            border-radius: 17px;
            padding: 22px 18px;
            min-height: 155px;
            transition: .25s ease;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            background: #202020;
            border-color: #777;
        }

        .stat-card::after {
            content: "";
            position: absolute;
            width: 90px;
            height: 90px;
            border-radius: 50%;
            border: 1px solid rgba(255,255,255,.06);
            right: -35px;
            bottom: -40px;
        }

        .stat-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 22px;
        }

        .stat-icon {
            width: 43px;
            height: 43px;
            border-radius: 13px;
            background: #292929;
            display: flex;
            justify-content: center;
            align-items: center;
            color: #ddd;
            font-size: 17px;
        }

        .stat-index {
            color: #666;
            font-size: 10px;
            font-weight: 800;
        }

        .stat-card h3 {
            font-size: 27px;
            font-weight: 900;
            margin: 0 0 6px;
            letter-spacing: -1px;
        }

        .stat-card p {
            color: #888;
            font-size: 11px;
            font-weight: 600;
            margin: 0;
        }

        .revenue-card {
            background: linear-gradient(145deg, #252525, #151515);
            border-color: #555;
        }

        .revenue-card h3 {
            font-size: 23px;
        }

        /* PENDING NOTICE */

        .pending-notice {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            padding: 18px 21px;
            margin-top: 20px;
            border: 1px solid #665532;
            border-radius: 14px;
            background: #282319;
        }

        .pending-info {
            display: flex;
            align-items: center;
            gap: 13px;
        }

        .pending-icon {
            width: 42px;
            height: 42px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 12px;
            background: #41351e;
            color: #e7c77f;
        }

        .pending-info strong {
            display: block;
            font-size: 13px;
            margin-bottom: 5px;
        }

        .pending-info small {
            color: #aaa;
            font-size: 11px;
        }

        .pending-link {
            color: #e7c77f;
            font-size: 12px;
            font-weight: 800;
            white-space: nowrap;
        }

        .pending-link:hover {
            color: #fff;
        }

        /* QUICK ACTIONS */

        .actions-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 17px;
        }

        .action-card {
            position: relative;
            overflow: hidden;
            display: block;
            background: #171717;
            border: 1px solid #303030;
            border-radius: 19px;
            padding: 27px;
            color: #fff;
            transition: .25s ease;
        }

        .action-card:hover {
            transform: translateY(-5px);
            border-color: #888;
            background: #222;
            box-shadow: 0 15px 35px rgba(0,0,0,.25);
        }

        .action-icon {
            width: 57px;
            height: 57px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(145deg, #454545, #252525);
            border: 1px solid #505050;
            border-radius: 17px;
            font-size: 22px;
            margin-bottom: 23px;
            color: #eee;
        }

        .action-card h3 {
            font-size: 16px;
            font-weight: 800;
            margin: 0 0 9px;
        }

        .action-card p {
            color: #888;
            font-size: 12px;
            line-height: 1.7;
            margin: 0;
        }

        .action-bottom {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 25px;
            padding-top: 16px;
            border-top: 1px solid #303030;
            color: #aaa;
            font-size: 11px;
            font-weight: 800;
        }

        .action-bottom i {
            transition: .2s;
        }

        .action-card:hover .action-bottom i {
            transform: translateX(5px);
            color: white;
        }

        .action-badge {
            display: inline-block;
            padding: 5px 9px;
            border-radius: 20px;
            background: #44371f;
            color: #e7c77f;
            font-size: 10px;
            font-weight: 800;
            margin-top: 12px;
        }

        /* FOOTER */

        .admin-footer {
            text-align: center;
            padding-top: 40px;
            color: #555;
            font-size: 11px;
        }

        .admin-footer strong {
            color: #aaa;
            letter-spacing: 2px;
        }

        /* RESPONSIVE */

        @media(max-width: 1050px) {
            .stats-grid {
                grid-template-columns: repeat(3, 1fr);
            }
        }

        @media(max-width: 700px) {
            .admin-container {
                padding: 25px 14px 50px;
            }

            .admin-hero {
                padding: 29px 23px;
            }

            .hero-decoration {
                font-size: 75px;
                right: 15px;
                bottom: 10px;
            }

            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
                gap: 10px;
            }

            .stat-card {
                padding: 17px 14px;
                min-height: 140px;
            }

            .stat-card h3 {
                font-size: 23px;
            }

            .actions-grid {
                grid-template-columns: 1fr;
            }

            .action-card {
                padding: 22px;
            }

            .pending-notice {
                align-items: flex-start;
                flex-direction: column;
            }
        }

        @media(max-width: 380px) {
            .stats-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>

<?php include '../includes/navbar.php'; ?>

<main class="admin-container">

    <!-- HERO -->
    <section class="admin-hero">

        <div class="hero-content">

            <div class="admin-label">
                <i class="fa-solid fa-shield-halved"></i>
                HABHAB MANAGEMENT SYSTEM
            </div>

            <h1>Admin <span>Dashboard.</span></h1>

            <p>
                Welcome to the HABHAB administration center.
                Monitor your platform, manage franchise businesses,
                oversee users, and keep track of every order.
            </p>

        </div>

        <div class="hero-decoration">
            <i class="fa-solid fa-chart-pie"></i>
        </div>

    </section>

    <!-- STATISTICS -->
    <div class="section-heading">
        <h2><i class="fa-solid fa-chart-line"></i> Platform Overview</h2>
        <span>LIVE DATABASE STATISTICS</span>
    </div>

    <section class="stats-grid">

        <div class="stat-card">
            <div class="stat-top">
                <div class="stat-icon">
                    <i class="fa-solid fa-users"></i>
                </div>
                <span class="stat-index">01 / USERS</span>
            </div>

            <h3><?= number_format($total_users) ?></h3>
            <p>Total Registered Users</p>
        </div>

        <div class="stat-card">
            <div class="stat-top">
                <div class="stat-icon">
                    <i class="fa-solid fa-store"></i>
                </div>
                <span class="stat-index">02 / STORES</span>
            </div>

            <h3><?= number_format($total_franchises) ?></h3>
            <p>Total Franchises</p>
        </div>

        <div class="stat-card">
            <div class="stat-top">
                <div class="stat-icon">
                    <i class="fa-solid fa-hourglass-half"></i>
                </div>
                <span class="stat-index">03 / REVIEW</span>
            </div>

            <h3><?= number_format($pending_franchises) ?></h3>
            <p>Pending Applications</p>
        </div>

        <div class="stat-card">
            <div class="stat-top">
                <div class="stat-icon">
                    <i class="fa-solid fa-receipt"></i>
                </div>
                <span class="stat-index">04 / ORDERS</span>
            </div>

            <h3><?= number_format($total_orders) ?></h3>
            <p>Total Orders Received</p>
        </div>

        <div class="stat-card revenue-card">
            <div class="stat-top">
                <div class="stat-icon">
                    <i class="fa-solid fa-wallet"></i>
                </div>
                <span class="stat-index">05 / REVENUE</span>
            </div>

            <h3>₱<?= number_format($total_revenue, 2) ?></h3>
            <p>Non-Cancelled Order Value</p>
        </div>

    </section>

    <!-- PENDING APPLICATION NOTICE -->
    <?php if ($pending_franchises > 0): ?>

        <div class="pending-notice">

            <div class="pending-info">
                <div class="pending-icon">
                    <i class="fa-solid fa-bell"></i>
                </div>

                <div>
                    <strong>Franchise Applications Need Attention</strong>
                    <small>
                        You have <?= number_format($pending_franchises) ?>
                        pending franchise application(s) waiting for review.
                    </small>
                </div>
            </div>

            <a href="manage_franchises.php" class="pending-link">
                Review Applications <i class="fa-solid fa-arrow-right"></i>
            </a>

        </div>

    <?php endif; ?>

    <!-- QUICK ACTIONS -->
    <div class="section-heading">
        <h2><i class="fa-solid fa-sliders"></i> Management Center</h2>
        <span>QUICK ACCESS</span>
    </div>

    <section class="actions-grid">

        <a href="manage_franchises.php" class="action-card">

            <div class="action-icon">
                <i class="fa-solid fa-shop"></i>
            </div>

            <h3>Manage Franchises</h3>

            <p>
                Review franchise applications, approve businesses,
                and manage registered stores.
            </p>

            <?php if ($pending_franchises > 0): ?>
                <span class="action-badge">
                    <?= number_format($pending_franchises) ?> Pending Review
                </span>
            <?php endif; ?>

            <div class="action-bottom">
                <span>OPEN FRANCHISE MANAGEMENT</span>
                <i class="fa-solid fa-arrow-right"></i>
            </div>

        </a>

        <a href="manage_users.php" class="action-card">

            <div class="action-icon">
                <i class="fa-solid fa-user-group"></i>
            </div>

            <h3>Manage Users</h3>

            <p>
                View registered accounts and manage the users
                of your HABHAB platform.
            </p>

            <div class="action-bottom">
                <span>OPEN USER MANAGEMENT</span>
                <i class="fa-solid fa-arrow-right"></i>
            </div>

        </a>

        <a href="all_orders.php" class="action-card">

            <div class="action-icon">
                <i class="fa-solid fa-clipboard-list"></i>
            </div>

            <h3>All Orders</h3>

            <p>
                Monitor customer transactions, inspect orders,
                and track order statuses across franchises.
            </p>

            <div class="action-bottom">
                <span>OPEN ORDER MANAGEMENT</span>
                <i class="fa-solid fa-arrow-right"></i>
            </div>

        </a>

    </section>

    <footer class="admin-footer">
        <strong>HABHAB</strong>
        <p>Multi-Franchise Food Ordering & Delivery Platform</p>
        <p>Administration Control Center</p>
    </footer>

</main>

</body>
</html>
