<?php
session_start();
include '../includes/helpers.php';
require '../config/db_connect.php';
require_login();
require_role(['franchisee']);
$csrfToken = csrf_token();
$franchise_id = $_SESSION['franchise_id'];
$food_id = intval($_GET['id'] ?? 0);

// Verify ownership
$stmt = $pdo->prepare("SELECT id, name FROM foods WHERE id = ? AND franchise_id = ? LIMIT 1");
$stmt->execute([$food_id, $franchise_id]);
$food = $stmt->fetch();

if (!$food) {
    header("Location: my_menu.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm'])) {
    if (!csrf_token_is_valid($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        exit('Invalid request token. Refresh the page and try again.');
    }
    $stmt = $pdo->prepare("DELETE FROM foods WHERE id = ? AND franchise_id = ?");
    $stmt->execute([$food_id, $franchise_id]);
    header("Location: my_menu.php?deleted=1");
    exit;
}
?>
<!DOCTYPE html>
<html lang="tl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>🗑️ Burahin ang Pagkain — Habhab</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
    <?php include '../includes/navbar.php'; ?>

    <div class="form-card" style="text-align:center;">
        <h2>⚠️ Kumpirmahin ang Pagbura</h2>
        <p>Sigurado ka bang gusto mong burahin ang <strong>"<?= htmlspecialchars($food['name']) ?>"?</strong></p>
        <p style="color:var(--danger); font-size:14px;">Hindi na ito maibabalik kapag nabura na!</p>
        
        <div style="display:flex; gap:10px; justify-content:center; margin-top:20px;">
            <form method="POST" action="delete_food.php?id=<?= $food_id ?>" style="display:inline;">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                <button type="submit" name="confirm" value="1" class="btn btn-danger">✅ Oo, Burahin Ito</button>
            </form>
            <a href="my_menu.php" class="btn btn-outline">❌ Hindi, Huwag</a>
        </div>
    </div>
</body>
</html>
