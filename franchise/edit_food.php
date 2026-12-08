<?php
session_start();
include '../includes/helpers.php';
require '../config/db_connect.php';
require_login();
require_role(['franchisee']);
$franchise_id = $_SESSION['franchise_id'];
$food_id = intval($_GET['id'] ?? 0);

// Get food data
$stmt = $pdo->prepare("SELECT * FROM foods WHERE id = ? AND franchise_id = ? LIMIT 1");
$stmt->execute([$food_id, $franchise_id]);
$food = $stmt->fetch();

if (!$food) {
    header("Location: my_menu.php");
    exit;
}

// Get categories
$stmt = $pdo->prepare("SELECT * FROM categories WHERE franchise_id = ? ORDER BY name");
$stmt->execute([$franchise_id]);
$categories = $stmt->fetchAll();

$error = $success = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $name = trim($_POST['name']);
    $description = trim($_POST['description'] ?? '');
    $price = floatval($_POST['price']);
    $category_id = intval($_POST['category_id']);
    $status = $_POST['status'];

    if (empty($name) || $price <= 0 || !$category_id) {
        $error = "Punan ang lahat ng kailangan at siguraduhing tama ang presyo.";
    } else {
        try {
            $stmt = $pdo->prepare("UPDATE foods SET category_id=?, name=?, description=?, price=?, status=? WHERE id=? AND franchise_id=?");
            $stmt->execute([$category_id, $name, $description, $price, $status, $food_id, $franchise_id]);
            $success = "✅ Matagumpay na na-update ang impormasyon!";
            // Refresh food data
            $stmt = $pdo->prepare("SELECT * FROM foods WHERE id = ? LIMIT 1");
            $stmt->execute([$food_id]);
            $food = $stmt->fetch();
        } catch (PDOException $e) {
            $error = "May naganap na mali: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="tl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>✏️ Baguhin ang Pagkain — Habhab</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
    <?php include '../includes/navbar.php'; ?>

    <div class="form-card">
        <h2>✏️ Baguhin ang Pagkain</h2>
        <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
        <?php if ($success): ?><div class="alert alert-success"><?= $success ?></div><?php endif; ?>

        <form method="POST">
            <label>Pangalan ng Pagkain *</label>
            <input type="text" name="name" value="<?= htmlspecialchars($food['name']) ?>" required>

            <label>Kategorya *</label>
            <select name="category_id" required>
                <?php foreach ($categories as $c): ?>
                    <option value="<?= $c['id'] ?>" <?= $food['category_id'] == $c['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($c['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label>Deskripsyon</label>
            <textarea name="description" rows="3"><?= htmlspecialchars($food['description'] ?? '') ?></textarea>

            <label>Presyo (₱) *</label>
            <input type="number" step="0.01" min="1" name="price" value="<?= $food['price'] ?>" required>

            <label>Status</label>
            <select name="status">
                <option value="available" <?= $food['status'] === 'available' ? 'selected' : '' ?>>✅ Available</option>
                <option value="unavailable" <?= $food['status'] === 'unavailable' ? 'selected' : '' ?>>❌ Hindi Available</option>
            </select>

            <button type="submit" class="btn btn-primary" style="width:100%; margin-top:10px;">💾 I-save ang Pagbabago</button>
        </form>
        <p style="text-align:center; margin-top:15px;"><a href="my_menu.php" class="btn btn-outline">← Balik sa Menu</a></p>
    </div>
</body>
</html>
