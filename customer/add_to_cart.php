<?php
session_start();
require_once '../config/db_connect.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'customer') {
    header("Location: ../login.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $item_id = isset($_POST['item_id']) ? (int)$_POST['item_id'] : 0;
    $quantity = isset($_POST['quantity']) ? max(1, (int)$_POST['quantity']) : 1;
    $franchise_id = isset($_POST['franchise_id']) ? (int)$_POST['franchise_id'] : 0;
    
    // Kunin ang item mula sa menu table
    $stmt = $pdo->prepare("SELECT * FROM menu WHERE id = ? LIMIT 1");
    $stmt->execute([$item_id]);
    $item = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$item) {
        header("Location: menu.php?id=$franchise_id&error=item_not_found");
        exit;
    }
    
    // Simulan ang cart sa session
    if (!isset($_SESSION['cart'])) {
        $_SESSION['cart'] = [];
    }
    
    // Idagdag o i-update ang item
    if (isset($_SESSION['cart'][$item_id])) {
        $_SESSION['cart'][$item_id]['quantity'] += $quantity;
    } else {
        $_SESSION['cart'][$item_id] = [
            'id' => $item['id'],
            'name' => $item['name'],
            'price' => $item['price'],
            'quantity' => $quantity,
            'image' => $item['image'] ?? '',
            'franchise_id' => $franchise_id,
            'franchise_name' => $store['name'] ?? ''
        ];
    }
    
    header("Location: cart.php");
    exit;
} else {
    header("Location: index.php");
    exit;
}
?>
