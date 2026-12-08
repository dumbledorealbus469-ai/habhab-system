<?php
session_start();
require_once '../config/db_connect.php';

if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

$item_id = isset($_POST['item_id']) ? (int)$_POST['item_id'] : 0;
$action = $_POST['action'] ?? '';

if ($item_id > 0 && isset($_SESSION['cart'][$item_id])) {
    if ($action === 'plus') {
        $_SESSION['cart'][$item_id]['quantity']++;
    } elseif ($action === 'minus') {
        $_SESSION['cart'][$item_id]['quantity']--;
        if ($_SESSION['cart'][$item_id]['quantity'] <= 0) {
            unset($_SESSION['cart'][$item_id]);
        }
    }
}

header("Location: cart.php");
exit;
?>
