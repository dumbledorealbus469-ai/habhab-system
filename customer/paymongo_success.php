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

$orderId = (int) ($_GET['order_id'] ?? $_GET['id'] ?? $_SESSION['pending_paymongo_order_id'] ?? 0);

if ($orderId <= 0 && !empty($_GET['ref'])) {
    $refRaw = strtoupper(trim((string) $_GET['ref']));
    if (preg_match('/HABHAB-0*(\d+)/', $refRaw, $m)) {
        $orderId = (int) ($m[1] ?? 0);
    }
}

if (isset($_SESSION['pending_paymongo_order_id'])) {
    unset($_SESSION['pending_paymongo_order_id']);
}

$order = null;

if ($orderId > 0 && isset($pdo)) {
    try {
        $colsStmt = $pdo->query("SHOW COLUMNS FROM orders");
        $orderCols = $colsStmt->fetchAll(PDO::FETCH_ASSOC);
        $colNames = array_column($orderCols, 'Field');

        $statusColType = '';
        foreach ($orderCols as $c) {
            if (($c['Field'] ?? '') === 'status') {
                $statusColType = strtolower((string) ($c['Type'] ?? ''));
                break;
            }
        }

        $sets = [];

        if (in_array('payment_status', $colNames, true)) {
            $sets[] = "payment_status = 'paid'";
        }

        if (in_array('status', $colNames, true)) {
            $chk = $pdo->prepare("SELECT status FROM orders WHERE id = ? LIMIT 1");
            $chk->execute([$orderId]);
            $curStatus = strtolower(trim((string) ($chk->fetchColumn() ?? '')));

            if ($curStatus === '' || $curStatus === 'pending' || $curStatus === 'unpaid') {
                if (strpos($statusColType, 'enum(') === 0) {
                    if (strpos($statusColType, "'confirmed'") !== false) {
                        $sets[] = "status = 'confirmed'";
                    } elseif (strpos($statusColType, "'paid'") !== false) {
                        $sets[] = "status = 'paid'";
                    }
                } else {
                    $sets[] = "status = 'Order Confirmed'";
                }
            }
        }

        if (!empty($sets)) {
            $upd = $pdo->prepare("UPDATE orders SET " . implode(', ', $sets) . " WHERE id = ?");
            $upd->execute([$orderId]);
        }

        $stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ? LIMIT 1");
        $stmt->execute([$orderId]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);

        // A customer may have items from multiple stores in the cart. Remove
        // only the exact cart rows included in this paid order.
        $paidOrderBelongsToUser = $order
            && (int) ($order['user_id'] ?? 0) === (int) ($_SESSION['user_id'] ?? 0);
        if ($paidOrderBelongsToUser && isset($_SESSION['cart'], $_SESSION['pending_order_cart_keys'][$orderId])) {
            foreach ($_SESSION['pending_order_cart_keys'][$orderId] as $cartKey) {
                if (array_key_exists($cartKey, $_SESSION['cart'])) {
                    unset($_SESSION['cart'][$cartKey]);
                } elseif (ctype_digit((string) $cartKey) && array_key_exists((int) $cartKey, $_SESSION['cart'])) {
                    unset($_SESSION['cart'][(int) $cartKey]);
                }
            }
        }
        if ($paidOrderBelongsToUser && isset($_SESSION['pending_order_cart_keys'][$orderId])) {
            unset($_SESSION['pending_order_cart_keys'][$orderId]);
        }
    } catch (PDOException $e) {
        error_log('HABHAB paymongo_success error: ' . $e->getMessage());
    }
}

$displayTotal = $order['total_amount'] ?? $order['total'] ?? null;
$returnToMerchantUrl = file_exists(__DIR__ . '/index.php') ? 'index.php' : '../index.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Payment Received | HABHAB</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}
body {
    min-height: 100vh;
    background: #f5f5f5;
    color: #111827;
    font-family: 'Inter', sans-serif;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 24px;
}
.success-card {
    width: 100%;
    max-width: 440px;
    background: #ffffff;
    border-radius: 16px;
    padding: 36px 28px;
    text-align: center;
    box-shadow: 0 12px 32px rgba(0, 0, 0, 0.08);
}
.check-icon {
    font-size: 46px;
    color: #16a34a;
    margin-bottom: 14px;
}
h1 {
    font-size: 24px;
    font-weight: 800;
    margin-bottom: 8px;
}
p {
    font-size: 14px;
    color: #4b5563;
    line-height: 1.6;
}
.order-meta {
    margin: 18px 0 22px;
    padding: 12px 14px;
    background: #f9fafb;
    border: 1px solid #e5e7eb;
    border-radius: 10px;
    font-size: 13px;
    color: #374151;
    display: grid;
    gap: 4px;
}
.btn-group {
    display: flex;
    flex-direction: column;
    gap: 10px;
}
.btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 12px 18px;
    border-radius: 10px;
    font-size: 14px;
    font-weight: 700;
    text-decoration: none;
    transition: .2s;
}
.btn-green {
    background: #16a34a;
    color: #ffffff;
}
.btn-green:hover {
    background: #15803d;
}
.btn-dark {
    background: #111827;
    color: #ffffff;
}
.btn-dark:hover {
    background: #1f2937;
}
</style>
</head>
<body>
<div class="success-card">
    <div class="check-icon"><i class="fa-solid fa-circle-check"></i></div>
    <h1>Payment Received!</h1>
    <p>Thank you for your order.<br>Your payment has been completed successfully.</p>

    <?php if ($orderId > 0): ?>
        <div class="order-meta">
            <div><strong>Reference:</strong> HABHAB-<?= str_pad((string) $orderId, 6, '0', STR_PAD_LEFT) ?></div>
            <div><strong>Order ID:</strong> #<?= (int) $orderId ?></div>
            <?php if ($displayTotal !== null): ?>
                <div><strong>Total Paid:</strong> ₱<?= number_format((float) $displayTotal, 2) ?></div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="btn-group">
        <a href="<?= htmlspecialchars($returnToMerchantUrl, ENT_QUOTES, 'UTF-8') ?>" class="btn btn-green">
            <i class="fa-solid fa-store"></i> Return to Merchant
        </a>
        <?php if ($orderId > 0): ?>
            <a href="order_detail.php?id=<?= (int) $orderId ?>" class="btn btn-dark">
                <i class="fa-solid fa-route"></i> Track Order Progress
            </a>
        <?php endif; ?>
    </div>
</div>
<script src="../assets/js/icon-fallback.js" defer></script>
</body>
</html>
<?php ob_end_flush(); ?>
