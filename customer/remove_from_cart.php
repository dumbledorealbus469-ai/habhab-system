<?php
session_start();
$item_id = isset($_POST['item_id']) ? (int)$_POST['item_id'] : 0;

if ($item_id > 0 && isset($_SESSION['cart'][$item_id])) {
    unset($_SESSION['cart'][$item_id]);
}

header("Location: cart.php");
exit;
?>
