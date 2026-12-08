<?php
session_start();
require_once '../includes/helpers.php';
require_once '../config/db_connect.php';

require_login();
require_role(['customer']);

$order_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$order_id) {
    header("Location: index.php");
    exit;
}

// Kunin ang order info
$stmt = $pdo->prepare("
    SELECT o.*, f.name as store_name 
    FROM orders o
    LEFT JOIN franchises f ON o.franchise_id = f.id
    WHERE o.id = ? AND o.user_id = ?
    LIMIT 1
");
$stmt->execute([$order_id, $_SESSION['user_id']]);
$order = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$order) {
    header("Location: index.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Order Successful | HABHAB</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

<style>
* { margin: 0; padding: 0; box-sizing: border-box; }
body {
    min-height: 100vh;
    background: #0b0b0b;
    color: #f5f5f5;
    font-family: 'Inter', sans-serif;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 40px 20px;
}
a { text-decoration: none; color: inherit; }
.success-card {
    max-width: 480px;
    width: 100%;
    background: #171717;
    border: 1px solid #2a2a2a;
    border-radius: 18px;
    padding: 40px 30px;
    text-align: center;
}
.success-icon {
    width: 90px;
    height: 90px;
    background: rgba(34, 197, 94, 0.1);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 25px;
    font-size: 42px;
    color: #22c55e;
}
h1 { font-size: 24px; font-weight: 800; margin-bottom: 10px; }
.subtitle { color: #999; font-size: 14px; margin-bottom: 30px; line-height: 1.6; }
.order-id {
    background: #222;
    padding: 12px 20px;
    border-radius: 8px;
    font-family: monospace;
    font-size: 18px;
    font-weight: 700;
    color: #22c55e;
    margin-bottom: 15px;
}
.order-store { color: #ccc; font-size: 14px; margin-bottom: 30px; }
.btn-group { display: flex; flex-direction: column; gap: 12px; margin-top: 30px; }
.btn-primary {
    padding: 14px 24px;
    background: #2563eb;
    color: white;
    border-radius: 8px;
    font-weight: 700;
    font-size: 15px;
}
.btn-primary:hover { background: #1d4ed8; }
.btn-secondary {
    padding: 12px 24px;
    background: transparent;
    border: 1px solid #444;
    color: #ccc;
    border-radius: 8px;
    font-weight: 600;
    font-size: 14px;
}
.btn-secondary:hover { border-color: #666; color: white; }
</style>
</head>
<body>

<div class="success-card">
    <div class="success-icon"><i class="fa-solid fa-check"></i></div>
    <h1>🎉 Order Submitted!</h1>
    <p class="subtitle">Matagumpay na naipadala ang iyong order sa tindahan. Maghihintay lang ng kumpirmasyon mula sa kanila.</p>
    
    <div class="order-id">Order #<?= str_pad($order['id'], 6, '0', STR_PAD_LEFT) ?></div>
    <p class="order-store"><i class="fa-solid fa-store"></i> <?= htmlspecialchars($order['store_name']) ?></p>
    
    <div class="btn-group">
        <a href="orders.php" class="btn-primary"><i class="fa-solid fa-list-check"></i> Tingnan ang Aking Mga Order</a>
        <a href="index.php" class="btn-secondary"><i class="fa-solid fa-store"></i> Mag-browse ng Ibang Tindahan</a>
    </div>
</div>

<script src="../assets/js/icon-fallback.js" defer></script>
</body>
</html>
