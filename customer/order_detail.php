<?php
ob_start();
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../includes/helpers.php';

if (file_exists(__DIR__ . '/../config/db_connect.php')) {
    require_once __DIR__ . '/../config/db_connect.php';
} elseif (file_exists(__DIR__ . '/../config/database.php')) {
    require_once __DIR__ . '/../config/database.php';
} else {
    http_response_code(500);
    exit('Database configuration file not found.');
}

$orderId = (int) ($_GET['id'] ?? $_GET['order_id'] ?? 0);
if ($orderId <= 0) {
    http_response_code(400);
    exit('Invalid order ID.');
}

$order = null;
$items = [];
$franchiseName = '';

try {
    $stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ? LIMIT 1");
    $stmt->execute([$orderId]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$order) {
        http_response_code(404);
        exit('Order not found.');
    }

    $franchiseId = (int) ($order['franchise_id'] ?? $order['store_id'] ?? 0);
    if ($franchiseId > 0) {
        $fCheck = $pdo->query("SHOW TABLES LIKE 'franchises'");
        if ($fCheck && $fCheck->fetch()) {
            $fStmt = $pdo->prepare("SELECT * FROM franchises WHERE id = ? LIMIT 1");
            $fStmt->execute([$franchiseId]);
            $franchiseRow = $fStmt->fetch(PDO::FETCH_ASSOC);
            if ($franchiseRow) {
                $franchiseName = trim((string) (
                    $franchiseRow['name']
                    ?? $franchiseRow['franchise_name']
                    ?? $franchiseRow['store_name']
                    ?? $franchiseRow['title']
                    ?? ''
                ));
            }
        }
    }
    if ($franchiseName === '') {
        $franchiseName = trim((string) ($order['franchise_name'] ?? $order['store_name'] ?? 'HABHAB'));
    }

    $oiCheck = $pdo->query("SHOW TABLES LIKE 'order_items'");
    if ($oiCheck && $oiCheck->fetch()) {
        $oiColsStmt = $pdo->query("SHOW COLUMNS FROM order_items");
        $oiCols = array_column($oiColsStmt->fetchAll(PDO::FETCH_ASSOC), 'Field');

        $orderFk = in_array('order_id', $oiCols, true) ? 'order_id' : null;
        if ($orderFk) {
            $sqlItems = "SELECT oi.*";
            $joins = "";
            if (in_array('food_id', $oiCols, true)) {
                $foodsCheck = $pdo->query("SHOW TABLES LIKE 'foods'");
                if ($foodsCheck && $foodsCheck->fetch()) {
                    $sqlItems .= ", f.name AS food_name, f.price AS food_price";
                    $joins .= " LEFT JOIN foods f ON oi.food_id = f.id";
                }
            } elseif (in_array('menu_id', $oiCols, true)) {
                $menuCheck = $pdo->query("SHOW TABLES LIKE 'menu'");
                if ($menuCheck && $menuCheck->fetch()) {
                    $sqlItems .= ", m.name AS menu_name, m.price AS menu_price";
                    $joins .= " LEFT JOIN menu m ON oi.menu_id = m.id";
                }
            }
            $sqlItems .= " FROM order_items oi {$joins} WHERE oi.{$orderFk} = ?";
            $itemsStmt = $pdo->prepare($sqlItems);
            $itemsStmt->execute([$orderId]);
            $items = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);
        }
    }
} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    exit('Database error loading order details.');
}

$payStatus = strtolower(trim((string) ($order['payment_status'] ?? '')));
$rawStatusInput = trim((string) ($order['status'] ?? ''));
if ($rawStatusInput === '') {
    $rawStatusInput = ($payStatus === 'paid') ? 'paid' : 'pending';
}
$rawStatus = strtolower(str_replace(['_', '-'], ' ', $rawStatusInput));

$statusToStepIndex = [
    'pending' => 0,
    'unpaid' => 0,
    'placed' => 0,
    'order placed' => 0,
    'paid' => 1,
    'confirmed' => 1,
    'order confirmed' => 1,
    'accepted' => 1,
    'preparing' => 2,
    'preparing food' => 2,
    'preparing your food' => 2,
    'ready' => 3,
    'ready for pickup' => 3,
    'ready to pick up' => 3,
    'out for delivery' => 4,
    'in transit' => 4,
    'delivering' => 4,
    'delivered' => 5,
    'completed' => 5,
];

$currentStepIdx = $statusToStepIndex[$rawStatus] ?? ($payStatus === 'paid' ? 1 : 0);

$progressSteps = [
    ['title' => 'Order Placed', 'done_desc' => 'Your order has been placed.', 'pending_desc' => 'Waiting for previous step'],
    ['title' => 'Order Confirmed', 'done_desc' => 'Order confirmed by store.', 'pending_desc' => 'Waiting for previous step'],
    ['title' => 'Preparing Your Food', 'done_desc' => 'Store is preparing your items.', 'pending_desc' => 'Waiting for previous step'],
    ['title' => 'Ready for Pickup', 'done_desc' => 'Order is ready for rider pickup.', 'pending_desc' => 'Waiting for previous step'],
    ['title' => 'Out for Delivery', 'done_desc' => 'Rider is on the way to your address.', 'pending_desc' => 'Waiting for previous step'],
    ['title' => 'Delivered', 'done_desc' => 'Order has been delivered.', 'pending_desc' => 'Waiting for previous step'],
];

$totalAmount = (float) ($order['total_amount'] ?? $order['total'] ?? 0);
$deliveryAddress = (string) ($order['delivery_address'] ?? $order['address'] ?? '-');
$contactNumber = (string) ($order['contact_number'] ?? $order['phone'] ?? '-');
$txnId = (string) ($order['transaction_id'] ?? $order['paymongo_session_id'] ?? $order['reference_no'] ?? '-');

$rawMethod = trim((string) ($order['payment_method'] ?? $order['method'] ?? ''));
if ($rawMethod === '') {
    $rawMethod = (!empty($order['paymongo_session_id']) || strpos($txnId, 'cs_') === 0) ? 'PAYMONGO' : 'PAYMONGO';
}
$paymentMethod = strtoupper($rawMethod);
$statusDisplay = strtoupper($rawStatus !== '' ? $rawStatus : ($payStatus === 'paid' ? 'PAID' : 'PENDING'));
$createdAt = (string) ($order['created_at'] ?? $order['ordered_at'] ?? date('Y-m-d H:i:s'));

// Kalkulasyon ng Specific Arrival Time (ETA / Delivered Time)
$baseTs = strtotime($createdAt) ?: time();
$deliveredTs = !empty($order['delivered_at']) ? (strtotime((string) $order['delivered_at']) ?: null) : null;

$etaMinutesRemaining = match ($currentStepIdx) {
    0 => 35,
    1 => 30,
    2 => 22,
    3 => 15,
    4 => 10,
    default => 0,
};

$riderLat = isset($order['rider_lat']) && is_numeric($order['rider_lat']) ? (float) $order['rider_lat'] : null;
$riderLng = isset($order['rider_lng']) && is_numeric($order['rider_lng']) ? (float) $order['rider_lng'] : null;
$riderSpeedMps = isset($order['rider_speed']) && is_numeric($order['rider_speed']) && (float) $order['rider_speed'] > 0.5
    ? (float) $order['rider_speed']
    : null;

// Default customer reference coordinate (Baybay City / Leyte fallback kung wala pang geocoded dest)
$destLat = 10.6785;
$destLng = 124.7986;

if ($currentStepIdx < 5 && $riderLat !== null && $riderLng !== null) {
    $earthRadiusKm = 6371.0;
    $dLat = deg2rad($destLat - $riderLat);
    $dLng = deg2rad($destLng - $riderLng);
    $a = sin($dLat / 2) * sin($dLat / 2)
        + cos(deg2rad($riderLat)) * cos(deg2rad($destLat))
        * sin($dLng / 2) * sin($dLng / 2);
    $c = 2 * atan2(sqrt($a), sqrt(max(0.0, 1 - $a)));
    $distKm = $earthRadiusKm * $c;

    $speedKmh = $riderSpeedMps !== null ? ($riderSpeedMps * 3.6) : 25.0;
    $speedKmh = max(12.0, min(60.0, $speedKmh));
    $travelMins = (int) ceil(($distKm / $speedKmh) * 60) + 3;
    $etaMinutesRemaining = max(3, min(60, $travelMins));
}

if ($currentStepIdx >= 5) {
    $actualDoneTs = $deliveredTs ?? (strtotime((string) ($order['updated_at'] ?? '')) ?: time());
    $arrivalTimeLabel = date('g:i A', $actualDoneTs);
    $arrivalSubLabel = 'Delivered at ' . date('M d, Y • g:i A', $actualDoneTs);
} else {
    $nowTs = time();
    $anchorTs = max($nowTs, $baseTs + 600);
    $etaTs = $anchorTs + ($etaMinutesRemaining * 60);
    $arrivalTimeLabel = date('g:i A', $etaTs);
    $arrivalSubLabel = 'Est. in ~' . $etaMinutesRemaining . ' mins (' . date('M d, Y', $etaTs) . ')';
}

$normalizedItems = [];
if (!empty($items)) {
    foreach ($items as $item) {
        $name = (string) ($item['food_name'] ?? $item['menu_name'] ?? $item['item_name'] ?? ('Item #' . (int) ($item['id'] ?? 0)));
        $qty = (int) ($item['quantity'] ?? $item['qty'] ?? 1);
        $price = (float) ($item['price'] ?? $item['food_price'] ?? $item['menu_price'] ?? 0);
        $normalizedItems[] = [
            'name' => $name,
            'qty' => $qty,
            'price' => $price,
            'subtotal' => $price * $qty,
        ];
    }
} else {
    $normalizedItems[] = [
        'name' => 'Order #' . $orderId,
        'qty' => 1,
        'price' => $totalAmount,
        'subtotal' => $totalAmount,
    ];
}

$receiptPayload = [
    'order_id' => $orderId,
    'franchise' => $franchiseName,
    'date' => $createdAt,
    'arrival_time' => $arrivalTimeLabel,
    'status' => $statusDisplay,
    'method' => $paymentMethod,
    'txn_id' => $txnId,
    'address' => $deliveryAddress,
    'contact' => $contactNumber,
    'total' => number_format($totalAmount, 2, '.', ''),
    'items' => $normalizedItems,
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
<title>Order #<?= $orderId ?> | HABHAB</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
<style>
:root {
    --bg-main: #0e0e0e;
    --bg-card: #151515;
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
    --success-bg: rgba(74, 222, 128, 0.12);
    --success-border: rgba(74, 222, 128, 0.35);
}

*, *::before, *::after {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    -webkit-tap-highlight-color: transparent;
}

body {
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

.topnav {
    position: sticky;
    top: 0;
    z-index: 70;
    background: rgba(14, 14, 14, 0.92);
    backdrop-filter: blur(14px);
    -webkit-backdrop-filter: blur(14px);
    color: var(--text-primary);
    padding: calc(10px + env(safe-area-inset-top)) 0 10px;
    border-bottom: 1px solid var(--border-subtle);
    box-shadow: 0 8px 24px rgba(0, 0, 0, 0.35);
}

.topnav-inner {
    width: min(92%, 1240px);
    margin: 0 auto;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
}

.brand {
    font-weight: 900;
    font-size: clamp(0.98rem, 1.9vw, 1.12rem);
    letter-spacing: 0.06em;
    color: var(--text-primary);
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 8px;
}

.brand i {
    color: var(--accent);
}

.nav-links {
    display: flex;
    gap: 8px;
    align-items: center;
    flex-wrap: wrap;
}

.nav-link {
    color: var(--text-primary);
    text-decoration: none;
    font-size: 0.78rem;
    font-weight: 600;
    padding: 6px 11px;
    border-radius: 8px;
    background: rgba(255, 255, 255, 0.05);
    border: 1px solid var(--border-subtle);
    display: inline-flex;
    align-items: center;
    gap: 6px;
    transition: background 0.2s ease, border-color 0.2s ease, color 0.2s ease;
}

.nav-link:hover {
    background: var(--accent-soft);
    border-color: var(--border-strong);
    color: var(--accent);
}

.container {
    width: min(92%, 1240px);
    margin: clamp(1rem, 2.5vw, 1.5rem) auto clamp(2rem, 4vw, 3rem);
}

.grid-main {
    display: grid;
    grid-template-columns: 1.3fr 1fr;
    gap: clamp(0.9rem, 2vw, 1.15rem);
    align-items: start;
}

.col-stack {
    display: flex;
    flex-direction: column;
    gap: clamp(0.9rem, 2vw, 1.15rem);
}

.card {
    background: var(--bg-card);
    border: 1px solid var(--border-subtle);
    border-radius: 15px;
    padding: clamp(0.95rem, 2vw, 1.25rem);
    box-shadow: 0 14px 30px rgba(0, 0, 0, 0.3);
}

.card-title {
    font-size: clamp(0.95rem, 1.6vw, 1.05rem);
    font-weight: 800;
    letter-spacing: -0.015em;
    display: flex;
    align-items: center;
    gap: 8px;
    color: var(--text-primary);
}

.card-title i {
    color: var(--accent);
    font-size: 0.9rem;
}

.card-sub {
    font-size: 0.73rem;
    color: var(--text-muted);
    margin-top: 2px;
}

.eta-banner {
    margin-top: 10px;
    padding: 10px 13px;
    border-radius: 11px;
    background: var(--accent-soft);
    border: 1px solid var(--border-strong);
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}

.eta-banner.is-delivered {
    background: var(--success-bg);
    border-color: var(--success-border);
}

.eta-label {
    font-size: 0.62rem;
    text-transform: uppercase;
    letter-spacing: 0.1em;
    color: var(--accent);
    font-weight: 700;
    display: inline-flex;
    align-items: center;
    gap: 5px;
}

.eta-banner.is-delivered .eta-label {
    color: var(--success);
}

.eta-time {
    font-size: clamp(0.98rem, 1.8vw, 1.14rem);
    font-weight: 900;
    color: var(--text-primary);
    margin-top: 1px;
}

.eta-sub {
    font-size: 0.72rem;
    color: var(--text-secondary);
}

.item-row {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 10px;
    padding: 10px 0;
    border-bottom: 1px solid var(--border-subtle);
}

.item-name {
    font-size: 0.85rem;
    font-weight: 700;
    color: var(--text-primary);
    overflow-wrap: anywhere;
}

.item-qty {
    font-size: 0.72rem;
    color: var(--text-secondary);
    margin-top: 1px;
}

.item-price {
    font-size: 0.85rem;
    font-weight: 700;
    color: var(--accent);
    white-space: nowrap;
}

.total-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding-top: 11px;
    font-size: 0.92rem;
    font-weight: 800;
    color: var(--text-primary);
}

.total-row span:last-child {
    color: var(--accent);
    font-size: 1rem;
}

.order-progress-list {
    display: flex;
    flex-direction: column;
    gap: 11px;
    margin-top: 12px;
}

.progress-step {
    display: flex;
    align-items: flex-start;
    gap: 10px;
}

.step-dot {
    width: 24px;
    height: 24px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 0.68rem;
    font-weight: 700;
    background: var(--bg-elevated);
    color: var(--text-muted);
    border: 1px solid var(--border-subtle);
    flex-shrink: 0;
}

.progress-step.is-completed .step-dot {
    background: var(--success-bg);
    color: var(--success);
    border-color: var(--success-border);
}

.progress-step.is-current .step-dot {
    background: var(--accent);
    color: var(--accent-ink);
    border-color: var(--accent-hover);
    box-shadow: 0 4px 12px rgba(216, 190, 138, 0.22);
}

.progress-step.is-pending .step-title {
    color: var(--text-muted);
}

.progress-step.is-completed .step-title,
.progress-step.is-current .step-title {
    color: var(--text-primary);
    font-weight: 700;
}

.step-title {
    font-size: 0.82rem;
    font-weight: 600;
    line-height: 1.3;
}

.step-sub {
    font-size: 0.71rem;
    color: var(--text-secondary);
    margin-top: 1px;
}

.receipt-toolbar {
    display: flex;
    gap: 6px;
    flex-wrap: wrap;
    margin: 10px 0 14px;
}

.btn-mini {
    padding: 6px 10px;
    border-radius: 7px;
    border: 1px solid var(--border-subtle);
    background: var(--bg-elevated);
    color: var(--text-primary);
    font-family: inherit;
    font-size: 0.72rem;
    font-weight: 700;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 5px;
    transition: background 0.15s ease, color 0.15s ease, border-color 0.15s ease;
}

.btn-mini:hover {
    background: rgba(255, 255, 255, 0.08);
    border-color: var(--border-strong);
}

.btn-mini.active {
    background: var(--accent);
    color: var(--accent-ink);
    border-color: var(--accent);
}

.paper-receipt {
    background: #ffffff;
    color: #111827;
    border-radius: 10px;
    padding: 16px 15px;
    max-width: 360px;
    margin: 0 auto;
    font-size: 11px;
    box-shadow: 0 10px 24px rgba(0, 0, 0, 0.3);
}

.paper-title {
    text-align: center;
    font-size: 16px;
    font-weight: 900;
    letter-spacing: 0.5px;
}

.paper-sub {
    text-align: center;
    color: #4b5563;
    font-size: 10px;
    margin-top: 2px;
}

.paper-meta {
    margin-top: 12px;
    padding-top: 10px;
    border-top: 1px dashed #d1d5db;
    display: grid;
    gap: 5px;
}

.paper-items {
    margin-top: 10px;
    padding-top: 10px;
    border-top: 1px dashed #d1d5db;
    display: grid;
    gap: 5px;
}

.paper-row {
    display: flex;
    justify-content: space-between;
    gap: 8px;
}

.paper-row span:last-child,
.paper-row strong:last-child {
    overflow-wrap: anywhere;
    text-align: right;
}

.receipt-status-msg {
    text-align: center;
    font-size: 0.72rem;
    color: var(--accent);
    margin-top: 8px;
    min-height: 15px;
}

.info-block {
    margin-top: 10px;
    display: grid;
    gap: 10px;
    font-size: 0.8rem;
}

.info-block > div > div:last-child {
    color: var(--text-primary);
    overflow-wrap: anywhere;
}

.info-label {
    font-size: 0.62rem;
    color: var(--accent);
    text-transform: uppercase;
    letter-spacing: 0.08em;
    font-weight: 700;
    margin-bottom: 2px;
}

@media (max-width: 900px) {
    .grid-main {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 600px) {
    .topnav-inner {
        width: 94%;
    }

    .container {
        width: 94%;
        margin: 0.85rem auto 2rem;
    }

    .card {
        padding: 0.85rem;
        border-radius: 13px;
    }

    .paper-receipt {
        padding: 14px 12px;
        max-width: 100%;
    }
}

@media print {
    body {
        background: #fff !important;
        color: #111 !important;
    }
    .topnav, .grid-main > .col-stack:last-child, .card:first-child, .receipt-toolbar, .card-title, .card-sub, .receipt-status-msg {
        display: none !important;
    }
    .grid-main, .col-stack, .card {
        display: block !important;
        background: #fff !important;
        border: none !important;
        box-shadow: none !important;
        padding: 0 !important;
        margin: 0 !important;
    }
    .paper-receipt {
        max-width: 100% !important;
        box-shadow: none !important;
    }
}
</style>
</head>
<body>
<nav class="topnav">
    <div class="topnav-inner">
        <a href="index.php" class="brand"><i class="fa-solid fa-house"></i> HABHAB</a>
        <div class="nav-links">
            <a href="index.php" class="nav-link"><i class="fa-solid fa-store"></i> Mga Tindahan</a>
            <a href="my_orders.php" class="nav-link"><i class="fa-solid fa-bag-shopping"></i> Aking Order</a>
        </div>
    </div>
</nav>

<div class="container">
    <div class="grid-main">
        <div class="col-stack">
            <div class="card">
                <div class="card-title"><i class="fa-solid fa-basket-shopping"></i> Order Summary</div>
                <div class="card-sub">Items included in this order</div>

                <?php foreach ($normalizedItems as $item): ?>
                    <div class="item-row">
                        <div>
                            <div class="item-name"><?= htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8') ?></div>
                            <div class="item-qty">Quantity: <?= (int) $item['qty'] ?></div>
                        </div>
                        <div class="item-price">₱<?= number_format((float) $item['subtotal'], 2) ?></div>
                    </div>
                <?php endforeach; ?>

                <div class="total-row">
                    <span>Total Amount</span>
                    <span>₱<?= number_format($totalAmount, 2) ?></span>
                </div>
            </div>

            <div class="card" id="receiptCard">
                <div class="card-title"><i class="fa-solid fa-receipt"></i> Official Receipt</div>
                <div class="card-sub">Download or print receipt in any format</div>

                <div class="receipt-toolbar" id="receiptToolbar">
                    <button type="button" class="btn-mini active" data-format="pdf"><i class="fa-solid fa-file-pdf"></i> PDF</button>
                    <button type="button" class="btn-mini" data-format="png"><i class="fa-solid fa-image"></i> PNG</button>
                    <button type="button" class="btn-mini" data-format="csv"><i class="fa-solid fa-file-csv"></i> CSV</button>
                    <button type="button" class="btn-mini" data-format="txt"><i class="fa-solid fa-file-lines"></i> TXT</button>
                    <button type="button" class="btn-mini" data-format="print"><i class="fa-solid fa-print"></i> Print</button>
                </div>

                <div class="paper-receipt" id="paperReceipt">
                    <div class="paper-title">HABHAB.</div>
                    <div class="paper-sub">ELECTRONIC OFFICIAL RECEIPT</div>
                    <div class="paper-meta">
                        <div class="paper-row"><span>FRANCHISE</span><strong><?= htmlspecialchars($franchiseName, ENT_QUOTES, 'UTF-8') ?></strong></div>
                        <div class="paper-row"><span>ORDER #</span><strong><?= $orderId ?></strong></div>
                        <div class="paper-row"><span>DATE</span><span><?= htmlspecialchars($createdAt, ENT_QUOTES, 'UTF-8') ?></span></div>
                        <div class="paper-row"><span><?= $currentStepIdx >= 5 ? 'DELIVERED TIME' : 'EST. ARRIVAL' ?></span><strong><?= htmlspecialchars($arrivalTimeLabel, ENT_QUOTES, 'UTF-8') ?></strong></div>
                        <div class="paper-row"><span>STATUS</span><span><?= htmlspecialchars($statusDisplay, ENT_QUOTES, 'UTF-8') ?></span></div>
                        <div class="paper-row"><span>METHOD</span><strong><?= htmlspecialchars($paymentMethod, ENT_QUOTES, 'UTF-8') ?></strong></div>
                        <?php if ($txnId !== '-'): ?>
                            <div class="paper-row"><span>TXN ID</span><span><?= htmlspecialchars($txnId, ENT_QUOTES, 'UTF-8') ?></span></div>
                        <?php endif; ?>
                    </div>
                    <div class="paper-items">
                        <?php foreach ($normalizedItems as $item): ?>
                            <div class="paper-row">
                                <span><?= htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8') ?> x<?= (int) $item['qty'] ?></span>
                                <span>₱<?= number_format((float) $item['subtotal'], 2) ?></span>
                            </div>
                        <?php endforeach; ?>
                        <div class="paper-row" style="margin-top:6px;padding-top:6px;border-top:1px solid #e5e7eb;">
                            <strong>TOTAL</strong>
                            <strong>₱<?= number_format($totalAmount, 2) ?></strong>
                        </div>
                    </div>
                </div>
                <div class="receipt-status-msg" id="receiptStatusMsg"></div>
            </div>
        </div>

        <div class="col-stack">
            <div class="card">
                <div class="card-title"><i class="fa-solid fa-diagram-project"></i> Order Progress</div>
                <div class="card-sub">Your order status has been updated.</div>

                <div class="eta-banner <?= $currentStepIdx >= 5 ? 'is-delivered' : '' ?>">
                    <div>
                        <div class="eta-label">
                            <i class="fa-regular fa-clock"></i>
                            <?= $currentStepIdx >= 5 ? 'Actual Arrival Time' : 'Estimated Rider Arrival' ?>
                        </div>
                        <div class="eta-time"><?= htmlspecialchars($arrivalTimeLabel, ENT_QUOTES, 'UTF-8') ?></div>
                    </div>
                    <div class="eta-sub"><?= htmlspecialchars($arrivalSubLabel, ENT_QUOTES, 'UTF-8') ?></div>
                </div>

                <div class="order-progress-list">
                    <?php foreach ($progressSteps as $idx => $step): ?>
                        <?php
                        $isCompleted = $idx < $currentStepIdx;
                        $isCurrent = $idx === $currentStepIdx;
                        $stateClass = $isCompleted ? 'is-completed' : ($isCurrent ? 'is-current' : 'is-pending');
                        $subText = ($isCompleted || $isCurrent) ? $step['done_desc'] : $step['pending_desc'];
                        ?>
                        <div class="progress-step <?= $stateClass ?>">
                            <div class="step-dot">
                                <?php if ($isCompleted): ?>
                                    <i class="fa-solid fa-check"></i>
                                <?php elseif ($isCurrent): ?>
                                    <i class="fa-solid fa-motorcycle"></i>
                                <?php else: ?>
                                    <span><?= $idx + 1 ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="step-body">
                                <div class="step-title"><?= htmlspecialchars($step['title'], ENT_QUOTES, 'UTF-8') ?></div>
                                <div class="step-sub"><?= htmlspecialchars($subText, ENT_QUOTES, 'UTF-8') ?></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="card">
                <div class="card-title"><i class="fa-solid fa-circle-info"></i> Order Information</div>
                <div class="card-sub">Payment and delivery details</div>

                <div class="info-block">
                    <div>
                        <div class="info-label">Franchise</div>
                        <div><?= htmlspecialchars($franchiseName, ENT_QUOTES, 'UTF-8') ?></div>
                    </div>
                    <div>
                        <div class="info-label"><?= $currentStepIdx >= 5 ? 'Delivered Time' : 'Estimated Arrival Time' ?></div>
                        <div><strong><?= htmlspecialchars($arrivalTimeLabel, ENT_QUOTES, 'UTF-8') ?></strong> <span style="color:#a1a1aa;">(<?= htmlspecialchars($arrivalSubLabel, ENT_QUOTES, 'UTF-8') ?>)</span></div>
                    </div>
                    <div>
                        <div class="info-label">Delivery Address</div>
                        <div><?= htmlspecialchars($deliveryAddress, ENT_QUOTES, 'UTF-8') ?></div>
                    </div>
                    <div>
                        <div class="info-label">Contact Number</div>
                        <div><?= htmlspecialchars($contactNumber, ENT_QUOTES, 'UTF-8') ?></div>
                    </div>
                    <div>
                        <div class="info-label">Payment Method</div>
                        <div><?= htmlspecialchars($paymentMethod, ENT_QUOTES, 'UTF-8') ?></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    var receiptData = <?= json_encode($receiptPayload, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    var statusEl = document.getElementById('receiptStatusMsg');

    function setStatus(msg) {
        if (statusEl) statusEl.textContent = msg || '';
    }

    function setActive(btn) {
        var btns = document.querySelectorAll('#receiptToolbar .btn-mini');
        for (var i = 0; i < btns.length; i++) {
            btns[i].classList.remove('active');
        }
        if (btn) btn.classList.add('active');
    }

    function downloadDataUri(dataUri, filename) {
        var a = document.createElement('a');
        a.href = dataUri;
        a.download = filename;
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
    }

    function csvCell(val) {
        return '"' + String(val == null ? '' : val).replace(/"/g, '""') + '"';
    }

    function doTxt() {
        var lines = [
            '====================================',
            '              HABHAB.',
            '    ELECTRONIC OFFICIAL RECEIPT',
            '====================================',
            'Franchise: ' + (receiptData.franchise || '-'),
            'Order #  : ' + receiptData.order_id,
            'Date     : ' + receiptData.date,
            'Arrival  : ' + (receiptData.arrival_time || '-'),
            'Status   : ' + (receiptData.status || '-'),
            'Method   : ' + (receiptData.method || '-'),
            'Txn ID   : ' + (receiptData.txn_id || '-'),
            '------------------------------------'
        ];
        var items = receiptData.items || [];
        for (var i = 0; i < items.length; i++) {
            lines.push(items[i].name + ' x' + items[i].qty + ' - PHP ' + Number(items[i].subtotal || 0).toFixed(2));
        }
        lines.push('------------------------------------');
        lines.push('TOTAL    : PHP ' + Number(receiptData.total || 0).toFixed(2));
        lines.push('====================================');

        var uri = 'data:text/plain;charset=utf-8,' + encodeURIComponent(lines.join('\r\n'));
        downloadDataUri(uri, 'receipt-order-' + receiptData.order_id + '.txt');
        setStatus('Na-download ang TXT receipt.');
    }

    function doCsv() {
        var rows = [
            ['Order ID', 'Franchise', 'Date', 'Arrival Time', 'Status', 'Method', 'Txn ID', 'Item', 'Qty', 'Price', 'Subtotal', 'Total']
        ];
        var items = receiptData.items || [];
        for (var i = 0; i < items.length; i++) {
            rows.push([
                receiptData.order_id,
                receiptData.franchise,
                receiptData.date,
                receiptData.arrival_time,
                receiptData.status,
                receiptData.method,
                receiptData.txn_id,
                items[i].name,
                items[i].qty,
                Number(items[i].price || 0).toFixed(2),
                Number(items[i].subtotal || 0).toFixed(2),
                Number(receiptData.total || 0).toFixed(2)
            ]);
        }
        var csvLines = [];
        for (var r = 0; r < rows.length; r++) {
            var escapedRow = [];
            for (var c = 0; c < rows[r].length; c++) {
                escapedRow.push(csvCell(rows[r][c]));
            }
            csvLines.push(escapedRow.join(','));
        }
        var uri = 'data:text/csv;charset=utf-8,' + encodeURIComponent('\uFEFF' + csvLines.join('\r\n'));
        downloadDataUri(uri, 'receipt-order-' + receiptData.order_id + '.csv');
        setStatus('Na-download ang CSV receipt.');
    }

    function doPng() {
        var items = receiptData.items || [];
        var width = 440;
        var height = 318 + (items.length * 24);
        var canvas = document.createElement('canvas');
        canvas.width = width;
        canvas.height = height;
        var ctx = canvas.getContext('2d');

        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, width, height);

        ctx.fillStyle = '#111827';
        ctx.font = 'bold 22px Arial, sans-serif';
        ctx.textAlign = 'center';
        ctx.fillText('HABHAB.', width / 2, 42);

        ctx.fillStyle = '#4b5563';
        ctx.font = '11px Arial, sans-serif';
        ctx.fillText('ELECTRONIC OFFICIAL RECEIPT', width / 2, 62);

        var y = 100;
        var meta = [
            ['FRANCHISE', String(receiptData.franchise || '-')],
            ['ORDER #', '#' + receiptData.order_id],
            ['DATE', String(receiptData.date || '-')],
            ['ARRIVAL', String(receiptData.arrival_time || '-')],
            ['STATUS', String(receiptData.status || '-')],
            ['METHOD', String(receiptData.method || '-')],
            ['TXN ID', String(receiptData.txn_id || '-')]
        ];

        for (var m = 0; m < meta.length; m++) {
            ctx.textAlign = 'left';
            ctx.fillStyle = '#374151';
            ctx.font = '12px Arial, sans-serif';
            ctx.fillText(meta[m][0], 28, y);

            ctx.textAlign = 'right';
            ctx.fillStyle = '#111827';
            ctx.font = 'bold 12px Arial, sans-serif';
            ctx.fillText(meta[m][1], width - 28, y);
            y += 22;
        }

        y += 10;
        for (var i = 0; i < items.length; i++) {
            ctx.textAlign = 'left';
            ctx.fillStyle = '#111827';
            ctx.font = '12px Arial, sans-serif';
            ctx.fillText(items[i].name + ' x' + items[i].qty, 28, y);

            ctx.textAlign = 'right';
            ctx.fillText('PHP ' + Number(items[i].subtotal || 0).toFixed(2), width - 28, y);
            y += 24;
        }

        y += 8;
        ctx.textAlign = 'left';
        ctx.fillStyle = '#111827';
        ctx.font = 'bold 13px Arial, sans-serif';
        ctx.fillText('TOTAL', 28, y);

        ctx.textAlign = 'right';
        ctx.fillText('PHP ' + Number(receiptData.total || 0).toFixed(2), width - 28, y);

        var dataUrl = canvas.toDataURL('image/png');
        downloadDataUri(dataUrl, 'receipt-order-' + receiptData.order_id + '.png');
        setStatus('Na-download ang PNG receipt.');
    }

    function doPrint(modeLabel) {
        setStatus('Binubuksan ang ' + modeLabel + ' dialog...');
        window.print();
    }

    var toolbarBtns = document.querySelectorAll('#receiptToolbar .btn-mini');
    for (var i = 0; i < toolbarBtns.length; i++) {
        toolbarBtns[i].addEventListener('click', function () {
            var fmt = this.getAttribute('data-format');
            setActive(this);
            if (fmt === 'png') {
                doPng();
            } else if (fmt === 'csv') {
                doCsv();
            } else if (fmt === 'txt') {
                doTxt();
            } else if (fmt === 'pdf') {
                doPrint('Save as PDF');
            } else {
                doPrint('Print');
            }
        });
    }
})();
</script>
<script src="../assets/js/icon-fallback.js" defer></script>
</body>
</html>
<?php ob_end_flush(); ?>
