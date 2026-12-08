<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once '../includes/helpers.php';
require_once '../config/db_connect.php';

require_login();
if (function_exists('require_role')) {
    @require_role(['driver', 'rider', 'delivery', 'franchisee']);
}

$userId = (int) ($_SESSION['user_id'] ?? 0);
$sessionRole = strtolower(trim((string) ($_SESSION['role'] ?? $_SESSION['user_role'] ?? '')));
$isFranchiseeViewer = ($sessionRole === 'franchisee');

// Resolve current driver record (supports either drivers.user_id = user_id or drivers.id = user_id)
$driverId = 0;
$driverName = $_SESSION['user_name'] ?? $_SESSION['name'] ?? 'Delivery Rider';

try {
    $dStmt = $pdo->prepare("SELECT * FROM drivers WHERE user_id = ? LIMIT 1");
    $dStmt->execute([$userId]);
    $driverRow = $dStmt->fetch(PDO::FETCH_ASSOC);

    if (!$driverRow) {
        $dStmt2 = $pdo->prepare("SELECT * FROM drivers WHERE id = ? LIMIT 1");
        $dStmt2->execute([$userId]);
        $driverRow = $dStmt2->fetch(PDO::FETCH_ASSOC);
    }

    if ($driverRow) {
        $driverId = (int) ($driverRow['id'] ?? 0);
        $driverName = $driverRow['name']
            ?? $driverRow['full_name']
            ?? $driverRow['driver_name']
            ?? $driverName;
    }
} catch (Throwable $e) {
    // Fallback if drivers table structure differs
}

// Get order_id from GET or POST
$orderId = filter_input(INPUT_GET, 'order_id', FILTER_VALIDATE_INT)
    ?: filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT)
    ?: filter_input(INPUT_POST, 'order_id', FILTER_VALIDATE_INT)
    ?: 0;

$backUrl = $isFranchiseeViewer ? '../franchise/orders.php' : 'index.php';
$backLabel = $isFranchiseeViewer ? '← Back to Franchise Orders' : '← Back to Dashboard';

if ($orderId <= 0) {
    header("Location: " . $backUrl);
    exit;
}

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

$error = '';
$success = '';

function e($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function peso($amount): string {
    return '₱' . number_format((float) $amount, 2);
}

function normalizeStatusForCheck($rawStatus): string {
    $s = strtolower(trim(str_replace(['_', '-'], ' ', (string) $rawStatus)));
    if ($s === 'out for delivery' || $s === 'out of delivery' || $s === 'in transit' || $s === 'delivering') {
        return 'out_for_delivery';
    }
    if ($s === 'delivered' || $s === 'completed') {
        return 'delivered';
    }
    return str_replace(' ', '_', $s);
}

// Fetch order details (with safe fallback if optional joined tables/columns differ)
$order = null;
try {
    $stmt = $pdo->prepare("
        SELECT o.*,
               u.name AS user_full_name,
               f.name AS franchise_name
        FROM orders o
        LEFT JOIN users u ON u.id = o.user_id
        LEFT JOIN franchises f ON f.id = o.franchise_id
        WHERE o.id = ?
        LIMIT 1
    ");
    $stmt->execute([$orderId]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
} catch (Throwable $e) {
    $stmtFallback = $pdo->prepare("SELECT * FROM orders WHERE id = ? LIMIT 1");
    $stmtFallback->execute([$orderId]);
    $order = $stmtFallback->fetch(PDO::FETCH_ASSOC) ?: null;
}

if (!$order) {
    header("Location: " . $backUrl);
    exit;
}

$orderDriverId = (int) ($order['driver_id'] ?? 0);
$franchiseId   = (int) ($order['franchise_id'] ?? 0);
$effectiveDriverId = $driverId > 0 ? $driverId : ($orderDriverId > 0 ? $orderDriverId : $userId);

// Verify franchise ownership when viewed by franchisee
if ($isFranchiseeViewer && $franchiseId > 0) {
    try {
        $fCheck = $pdo->prepare("SELECT id FROM franchises WHERE id = ? AND owner_id = ? LIMIT 1");
        $fCheck->execute([$franchiseId, $userId]);
        if (!$fCheck->fetch(PDO::FETCH_ASSOC)) {
            $error = "This order receipt belongs to another franchise.";
        }
    } catch (Throwable $e) {
        // Ignore if franchises check is not applicable
    }
}

// Ensure order belongs to this driver when viewed/sent by a rider
if (!$isFranchiseeViewer && $driverId > 0 && $orderDriverId > 0 && $orderDriverId !== $driverId) {
    $error = "This order is assigned to another rider.";
}

$rawStatus = normalizeStatusForCheck($order['status'] ?? '');
$isDelivered = ($rawStatus === 'delivered');

$customerName = $order['customer_name']
    ?? $order['recipient_name']
    ?? $order['user_full_name']
    ?? 'Customer';

$deliveryAddress = $order['delivery_address']
    ?? $order['shipping_address']
    ?? $order['address']
    ?? 'Address not specified';

$paymentMethod = $order['payment_method']
    ?? $order['payment_type']
    ?? 'COD / Standard';

$totalAmount = (float) ($order['total_amount'] ?? 0);
$orderDateRaw = $order['delivered_at'] ?? $order['updated_at'] ?? $order['created_at'] ?? '';
$formattedDate = $orderDateRaw ? date('Y-m-d H:i:s', strtotime($orderDateRaw)) : date('Y-m-d H:i:s');

// Fetch order items
$displayItems = [];
try {
    $itemsStmt = $pdo->prepare("SELECT * FROM order_items WHERE order_id = ? ORDER BY id ASC");
    $itemsStmt->execute([$orderId]);
    $rows = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rows as $row) {
        $qty = (int) ($row['quantity'] ?? 1);
        $name = $row['item_name'] ?? $row['name'] ?? $row['food_name'] ?? 'Food Item';
        $price = isset($row['subtotal']) && $qty > 0
            ? ((float) $row['subtotal'] / $qty)
            : (float) ($row['price'] ?? $row['unit_price'] ?? 0);

        $displayItems[] = [
            'name'  => $name,
            'qty'   => $qty,
            'price' => $price,
        ];
    }
} catch (Throwable $e) {
    // Fallback below
}

if (empty($displayItems) && !empty($order['items'])) {
    $decoded = json_decode($order['items'], true);
    if (is_array($decoded)) {
        foreach ($decoded as $item) {
            $qty = (int) ($item['quantity'] ?? 1);
            $name = $item['item_name'] ?? $item['name'] ?? $item['food_name'] ?? 'Food Item';
            $price = (float) ($item['price'] ?? $item['unit_price'] ?? 0);
            $displayItems[] = [
                'name'  => $name,
                'qty'   => $qty,
                'price' => $price,
            ];
        }
    }
}

// Check existing sent receipt in order_receipts
$existingReceipt = null;
try {
    $rStmt = $pdo->prepare("SELECT * FROM order_receipts WHERE order_id = ? LIMIT 1");
    $rStmt->execute([$orderId]);
    $existingReceipt = $rStmt->fetch(PDO::FETCH_ASSOC) ?: null;
} catch (Throwable $e) {
    $error = "Table `order_receipts` is missing. Please run the SQL query in phpMyAdmin first.";
}

// Use rider info from sent receipt when viewed by franchisee
if ($existingReceipt) {
    if (!empty($existingReceipt['driver_name'])) {
        $driverName = $existingReceipt['driver_name'];
    }
    if (!empty($existingReceipt['driver_id'])) {
        $effectiveDriverId = (int) $existingReceipt['driver_id'];
    }
    if (!empty($existingReceipt['sent_at'])) {
        $formattedDate = $existingReceipt['sent_at'];
    }
}

// Handle "Send Receipt to Franchise" POST submission (rider action only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_receipt_to_franchise'])) {
    $submittedToken = $_POST['csrf_token'] ?? '';

    if ($isFranchiseeViewer) {
        $error = "Only the assigned delivery rider can send receipts to the franchise.";
    } elseif (!hash_equals($csrfToken, $submittedToken)) {
        $error = "Invalid security token. Please refresh the page.";
    } elseif (!$isDelivered) {
        $error = "You can only send the receipt to the franchise after the order is marked as DELIVERED.";
    } elseif ($driverId > 0 && $orderDriverId > 0 && $orderDriverId !== $driverId) {
        $error = "You are not assigned to this order.";
    } elseif ($franchiseId <= 0) {
        $error = "Franchise information is missing for this order.";
    } else {
        try {
            $receiptCode = $existingReceipt['receipt_code']
                ?? ('RCPT-' . str_pad((string) $orderId, 6, '0', STR_PAD_LEFT) . '-' . date('YmdHis'));

            $insertReceipt = $pdo->prepare("
                INSERT INTO order_receipts (
                    order_id,
                    franchise_id,
                    driver_id,
                    driver_name,
                    customer_name,
                    delivery_address,
                    payment_method,
                    total_amount,
                    receipt_code,
                    sent_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                ON DUPLICATE KEY UPDATE
                    franchise_id = VALUES(franchise_id),
                    driver_id = VALUES(driver_id),
                    driver_name = VALUES(driver_name),
                    customer_name = VALUES(customer_name),
                    delivery_address = VALUES(delivery_address),
                    payment_method = VALUES(payment_method),
                    total_amount = VALUES(total_amount),
                    sent_at = NOW()
            ");

            $insertReceipt->execute([
                $orderId,
                $franchiseId,
                $effectiveDriverId,
                $driverName,
                $customerName,
                $deliveryAddress,
                $paymentMethod,
                $totalAmount,
                $receiptCode
            ]);

            $rStmt = $pdo->prepare("SELECT * FROM order_receipts WHERE order_id = ? LIMIT 1");
            $rStmt->execute([$orderId]);
            $existingReceipt = $rStmt->fetch(PDO::FETCH_ASSOC) ?: null;

            $success = "Receipt ({$receiptCode}) has been sent to the franchise!";
        } catch (Throwable $e) {
            $error = "Failed to send receipt: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Delivery Receipt #<?= e($orderId) ?> | HABHAB</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Outfit:wght@500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg: #090a0c;
            --card: #121418;
            --card-inner: #16191e;
            --border: #262b33;
            --text: #f3f5f8;
            --muted: #98a0ab;
            --gold: #e6b85c;
            --green: #43c58a;
            --red: #f07878;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'DM Sans', sans-serif;
            background: var(--bg);
            color: var(--text);
            min-height: 100vh;
            padding: 28px 18px 60px;
        }

        .wrapper {
            max-width: 980px;
            margin: 0 auto;
        }

        .top-actions {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            margin-bottom: 22px;
            flex-wrap: wrap;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 16px;
            border-radius: 10px;
            font-family: inherit;
            font-size: 13px;
            font-weight: 700;
            text-decoration: none;
            border: 1px solid var(--border);
            background: var(--card);
            color: var(--text);
            cursor: pointer;
            transition: 0.2s ease;
        }

        .btn:hover {
            border-color: #4b5463;
            transform: translateY(-1px);
        }

        .btn-primary {
            background: #e6b85c;
            color: #0b0c0e;
            border-color: #e6b85c;
        }

        .btn-primary:hover {
            background: #f2c66d;
            border-color: #f2c66d;
        }

        .btn-sent {
            background: rgba(67, 197, 138, 0.14);
            color: #7ee2b3;
            border-color: rgba(67, 197, 138, 0.35);
        }

        .alert {
            padding: 13px 16px;
            border-radius: 12px;
            margin-bottom: 18px;
            font-size: 13px;
            font-weight: 600;
        }

        .alert-success {
            background: rgba(67, 197, 138, 0.12);
            border: 1px solid rgba(67, 197, 138, 0.3);
            color: #8be3b8;
        }

        .alert-error {
            background: rgba(240, 120, 120, 0.12);
            border: 1px solid rgba(240, 120, 120, 0.3);
            color: #ffaaaa;
        }

        .receipt-card {
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 18px;
            padding: 28px;
        }

        .receipt-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 16px;
            padding-bottom: 20px;
            border-bottom: 1px solid var(--border);
            flex-wrap: wrap;
        }

        .receipt-title {
            font-family: 'Outfit', sans-serif;
            font-size: 22px;
            font-weight: 800;
            letter-spacing: 0.4px;
        }

        .receipt-meta {
            color: var(--muted);
            font-size: 13px;
            margin-top: 6px;
            line-height: 1.6;
        }

        .badge {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 0.6px;
            text-transform: uppercase;
        }

        .badge-delivered {
            background: rgba(230, 184, 92, 0.16);
            color: var(--gold);
            border: 1px solid rgba(230, 184, 92, 0.35);
        }

        .badge-other {
            background: rgba(152, 160, 171, 0.14);
            color: var(--muted);
            border: 1px solid var(--border);
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
            padding: 22px 0;
            border-bottom: 1px solid var(--border);
        }

        .info-label {
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.7px;
            text-transform: uppercase;
            color: var(--muted);
            margin-bottom: 6px;
        }

        .info-value {
            font-size: 14px;
            font-weight: 700;
            color: var(--text);
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 12px;
        }

        th, td {
            text-align: left;
            padding: 14px 8px;
            border-bottom: 1px solid #1e232b;
            font-size: 14px;
        }

        th {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.7px;
            color: var(--muted);
        }

        .total-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding-top: 22px;
            margin-top: 6px;
        }

        .total-label {
            font-family: 'Outfit', sans-serif;
            font-size: 15px;
            font-weight: 800;
            letter-spacing: 0.5px;
        }

        .total-value {
            font-family: 'Outfit', sans-serif;
            font-size: 20px;
            font-weight: 800;
        }

        .franchise-box {
            margin-top: 22px;
            padding: 18px 20px;
            border-radius: 14px;
            background: var(--card-inner);
            border: 1px solid var(--border);
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
            flex-wrap: wrap;
        }

        .franchise-box-title {
            font-size: 14px;
            font-weight: 700;
        }

        .franchise-box-sub {
            font-size: 12px;
            color: var(--muted);
            margin-top: 4px;
        }

        @media (max-width: 720px) {
            .info-grid {
                grid-template-columns: 1fr;
            }
        }

        @media print {
            body {
                background: #ffffff;
                color: #000000;
                padding: 0;
            }
            .top-actions,
            .franchise-box,
            .alert {
                display: none !important;
            }
            .receipt-card {
                border: 1px solid #ccc;
                background: #fff;
                color: #000;
            }
            .receipt-meta,
            .info-label,
            th,
            .franchise-box-sub {
                color: #444;
            }
        }
    </style>
</head>
<body>
<div class="wrapper">

    <div class="top-actions">
        <a href="<?= e($backUrl) ?>" class="btn"><?= e($backLabel) ?></a>

        <div style="display:flex; gap:10px; flex-wrap:wrap;">
            <?php if (!$isFranchiseeViewer && $isDelivered): ?>
                <form method="POST" action="delivery_receipt.php?id=<?= e($orderId) ?>&order_id=<?= e($orderId) ?>" style="display:inline;">
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <input type="hidden" name="order_id" value="<?= e($orderId) ?>">
                    <button type="submit" name="send_receipt_to_franchise" class="btn <?= $existingReceipt ? 'btn-sent' : 'btn-primary' ?>">
                        <?= $existingReceipt ? '✓ Receipt Sent to Franchise (Resend)' : '✉ Send Receipt to Franchise' ?>
                    </button>
                </form>
            <?php endif; ?>

            <button type="button" onclick="window.print()" class="btn">🖨 Print Receipt</button>
        </div>
    </div>

    <?php if ($success): ?>
        <div class="alert alert-success"><?= e($success) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif; ?>

    <div class="receipt-card">
        <div class="receipt-header">
            <div>
                <div class="receipt-title">HABHAB DELIVERY RECEIPT — #<?= e($orderId) ?></div>
                <div class="receipt-meta">
                    Assigned Rider: <strong><?= e($driverName) ?></strong> (Driver #<?= e($effectiveDriverId) ?>)<br>
                    Date: <?= e($formattedDate) ?>
                    <?php if ($existingReceipt && !empty($existingReceipt['receipt_code'])): ?>
                        <br>Receipt Code: <strong><?= e($existingReceipt['receipt_code']) ?></strong>
                    <?php endif; ?>
                </div>
            </div>

            <span class="badge <?= $isDelivered ? 'badge-delivered' : 'badge-other' ?>">
                <?= e(strtoupper(str_replace('_', ' ', (string) ($order['status'] ?? 'PENDING')))) ?>
            </span>
        </div>

        <div class="info-grid">
            <div>
                <div class="info-label">Customer</div>
                <div class="info-value"><?= e($customerName) ?></div>
            </div>

            <div>
                <div class="info-label">Delivery Address</div>
                <div class="info-value"><?= e($deliveryAddress) ?></div>
            </div>

            <div>
                <div class="info-label">Payment Method</div>
                <div class="info-value"><?= e($paymentMethod) ?></div>
            </div>
        </div>

        <table>
            <thead>
                <tr>
                    <th>Item</th>
                    <th>Qty</th>
                    <th>Price</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($displayItems)): ?>
                    <?php foreach ($displayItems as $item): ?>
                        <tr>
                            <td><?= e($item['name']) ?></td>
                            <td><?= e($item['qty']) ?></td>
                            <td><?= peso($item['price']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="3">No items found for this order.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <div class="total-row">
            <div class="total-label">TOTAL AMOUNT</div>
            <div class="total-value"><?= peso($totalAmount) ?></div>
        </div>

        <div class="franchise-box">
            <div>
                <?php if ($existingReceipt): ?>
                    <div class="franchise-box-title">
                        Sent to Franchise — Code: <strong><?= e($existingReceipt['receipt_code']) ?></strong>
                    </div>
                    <div class="franchise-box-sub">
                        Sent at <?= e($existingReceipt['sent_at']) ?> by <?= e($existingReceipt['driver_name']) ?>
                    </div>
                <?php elseif ($isFranchiseeViewer): ?>
                    <div class="franchise-box-title">No Receipt Sent Yet</div>
                    <div class="franchise-box-sub">
                        The delivery rider has not submitted a receipt record for this order yet.
                    </div>
                <?php elseif ($isDelivered): ?>
                    <div class="franchise-box-title">Ready to Send Proof to Franchise</div>
                    <div class="franchise-box-sub">
                        Send this delivery receipt so the franchise can verify and record the completed order.
                    </div>
                <?php else: ?>
                    <div class="franchise-box-title">Order Not Yet Delivered</div>
                    <div class="franchise-box-sub">
                        Complete the delivery first before sending the receipt to the franchise.
                    </div>
                <?php endif; ?>
            </div>

            <?php if (!$isFranchiseeViewer && $isDelivered): ?>
                <form method="POST" action="delivery_receipt.php?id=<?= e($orderId) ?>&order_id=<?= e($orderId) ?>">
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <input type="hidden" name="order_id" value="<?= e($orderId) ?>">
                    <button type="submit" name="send_receipt_to_franchise" class="btn <?= $existingReceipt ? 'btn-sent' : 'btn-primary' ?>">
                        <?= $existingReceipt ? '✓ Sent to Franchise' : 'Send Receipt to Franchise' ?>
                    </button>
                </form>
            <?php endif; ?>
        </div>
    </div>

</div>
<script src="../assets/js/icon-fallback.js" defer></script>
</body>
</html>
