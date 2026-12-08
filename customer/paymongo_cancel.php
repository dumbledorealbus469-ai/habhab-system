<?php
/**
 * paymongo_cancel.php — bumalik dito kapag kinansela ng customer ang
 * PayMongo hosted page. Ang order ay pinapanatili ngunit minarkahang 'failed'
 * para HINDI mapunta sa kusina. Walang singil sa kinanselang payment.
 */

session_start();
require_once '../includes/helpers.php';
require_once '../config/db_connect.php';

require_login();
require_role(['customer']);

$user_id  = $_SESSION['user_id'];
$order_id = (int)($_GET['order_id'] ?? 0);
$franchise_id = (int)($_GET['franchise_id'] ?? 0);

if ($order_id > 0) {
    $stmt = $pdo->prepare("SELECT id, payment_status FROM orders WHERE id = ? AND user_id = ? LIMIT 1");
    $stmt->execute([$order_id, $user_id]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($order && $order['payment_status'] === 'pending') {
        $up = $pdo->prepare("UPDATE orders SET payment_status = 'failed' WHERE id = ?");
        $up->execute([$order_id]);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Cancelled Payment | HABHAB</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
* { margin: 0; padding: 0; box-sizing: border-box; }
body { min-height: 100vh; background: #0b0b0b; color: #f5f5f5; font-family: 'Inter', sans-serif; display: flex; align-items: center; justify-content: center; padding: 20px; }
.card { background: #171717; border: 1px solid #2a2a2a; border-radius: 14px; max-width: 480px; width: 100%; padding: 36px 28px; text-align: center; }
.icon { font-size: 46px; color: #f87171; margin-bottom: 14px; }
h1 { font-size: 22px; font-weight: 800; margin-bottom: 10px; }
p { color: #aaa; font-size: 14px; line-height: 1.6; }
.btn { display: inline-block; margin-top: 16px; padding: 12px 20px; border-radius: 10px; font-size: 14px; font-weight: 700; text-decoration: none; }
.btn-primary { background: #2563eb; color: #fff; }
.btn-ghost { background: transparent; color: #93c5fd; border: 1px solid #3a3a3a; margin-left: 8px; }
</style>
</head>
<body>
<div class="card">
    <i class="fa-solid fa-circle-xmark icon"></i>
    <h1>Kinansela ang Pagbabayad</h1>
    <p>Wala kang binayaran at hindi ipapahanda ang order na ito. Maaari mong ulitin ang checkout at pumili ng ibang paraan ng pagbabayad.</p>
    <a class="btn btn-primary" href="checkout.php?franchise_id=<?= $franchise_id ?>"><i class="fa-solid fa-rotate-left"></i> Balik sa Checkout</a>
    <a class="btn btn-ghost" href="cart.php"><i class="fa-solid fa-basket-shopping"></i> Balik sa Cart</a>
</div>
<script src="../assets/js/icon-fallback.js" defer></script>
</body>
</html>
