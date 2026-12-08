<?php
session_start();
include '../includes/helpers.php';
require '../config/db_connect.php';
require_login();
require_role(['franchisee']);
$franchise_id = $_SESSION['franchise_id'];

$error = $success = "";

// Handle form submission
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
            $stmt = $pdo->prepare("INSERT INTO foods (franchise_id, category_id, name, description, price, status) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([$franchise_id, $category_id, $name, $description, $price, $status]);
            $success = "✅ Matagumpay na naidagdag ang pagkain sa menu!";
        } catch (PDOException $e) {
            $error = "May naganap na mali: " . $e->getMessage();
        }
    }
}

// Get categories for this franchise
$stmt = $pdo->prepare("SELECT * FROM categories WHERE franchise_id = ? ORDER BY name");
$stmt->execute([$franchise_id]);
$categories = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="tl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>+ Magdagdag ng Pagkain — Habhab</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
    <?php include '../includes/navbar.php'; ?>

    <div class="form-card">
        <h2>🍽️ Magdagdag ng Pagkain</h2>
        <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
        <?php if ($success): ?><div class="alert alert-success"><?= $success ?><br><a href="my_menu.php" style="color:blue;">← Tingnan ang Menu</a></div><?php endif; ?>

        <form method="POST">
            <label>Pangalan ng Pagkain *</label>
            <input type="text" name="name" required placeholder="Hal. Chicken Burger">

            <label>Kategorya *</label>
            <select name="category_id" required>
                <option value="">— Pumili ng Kategorya —</option>
                <?php foreach ($categories as $c): ?>
                    <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option>
                <?php endforeach; ?>
            </select>

            <label>Deskripsyon</label>
            <textarea name="description" rows="3" placeholder="Maikling paglalarawan..."></textarea>

            <label>Presyo (₱) *</label>
            <input type="number" step="0.01" min="1" name="price" required placeholder="99.00">

            <label>Status</label>
            <select name="status">
                <option value="available">✅ Available</option>
                <option value="unavailable">❌ Hindi Available</option>
            </select>

            <button type="submit" class="btn btn-primary" style="width:100%; margin-top:10px;">✅ I-save ang Pagkain</button>
        </form>
        <p style="text-align:center; margin-top:15px;"><a href="my_menu.php" class="btn btn-outline">← Balik sa Menu</a></p>
    </div>
</body>
</html>
