<?php
session_start();
require_once '../includes/helpers.php';
require_once '../config/db_connect.php';

require_login();
require_role(['driver']);

$user_id = $_SESSION['user_id'];

// Check if already registered
$stmt = $pdo->prepare("SELECT * FROM delivery_drivers WHERE user_id = ? LIMIT 1");
$stmt->execute([$user_id]);
if ($stmt->fetch()) {
    header("Location: index.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name = trim($_POST['full_name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $vehicle_type = trim($_POST['vehicle_type'] ?? '');
    $vehicle_plate = trim($_POST['vehicle_plate'] ?? '');

    if ($full_name && $phone && $vehicle_type && $vehicle_plate) {
        $stmt = $pdo->prepare("
            INSERT INTO delivery_drivers (user_id, full_name, phone, vehicle_type, vehicle_plate, status)
            VALUES (?, ?, ?, ?, ?, 'available')
        ");
        $stmt->execute([$user_id, $full_name, $phone, $vehicle_type, $vehicle_plate]);
        header("Location: index.php");
        exit;
    }
    $error = "Punan ang lahat ng impormasyon.";
}
?>
<!DOCTYPE html>
<html lang="tl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Register as Driver | HABHAB</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
* { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Segoe UI', sans-serif; }
body { background: linear-gradient(135deg, #2563eb, #1d4ed8); min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 20px; }
.card { background: white; border-radius: 16px; padding: 30px; max-width: 420px; width: 100%; box-shadow: 0 10px 40px rgba(0,0,0,0.2); }
h2 { text-align: center; margin-bottom: 24px; color: #1f2937; }
.form-group { margin-bottom: 16px; }
label { display: block; font-size: 14px; font-weight: 500; color: #4b5563; margin-bottom: 6px; }
input, select { width: 100%; padding: 12px; border: 1px solid #d1d5db; border-radius: 8px; font-size: 15px; outline: none; }
input:focus, select:focus { border-color: #2563eb; }
button { width: 100%; padding: 14px; background: #2563eb; color: white; border: none; border-radius: 8px; font-size: 16px; font-weight: 600; cursor: pointer; margin-top: 8px; }
button:hover { background: #1d4ed8; }
.error { background: #fef2f2; color: #dc2626; padding: 12px; border-radius: 8px; margin-bottom: 16px; font-size: 14px; text-align: center; }
</style>
</head>
<body>

<div class="card">
    <h2>🚚 Register as Delivery Driver</h2>
    <?php if (!empty($error)): ?><div class="error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
    
    <form method="POST">
        <div class="form-group">
            <label>Full Name</label>
            <input type="text" name="full_name" placeholder="Juan Dela Cruz" required>
        </div>
        <div class="form-group">
            <label>Contact Number</label>
            <input type="tel" name="phone" placeholder="09171234567" required>
        </div>
        <div class="form-group">
            <label>Vehicle Type</label>
            <select name="vehicle_type" required>
                <option value="">-- Pumili --</option>
                <option value="Motorcycle">🏍️ Motorcycle</option>
                <option value="Bicycle">🚲 Bicycle</option>
                <option value="Car">🚗 Car</option>
                <option value="Van">🚐 Van</option>
            </select>
        </div>
        <div class="form-group">
            <label>Vehicle Plate Number</label>
            <input type="text" name="vehicle_plate" placeholder="ABC-1234" required>
        </div>
        <button type="submit">Register</button>
    </form>
</div>

<script src="../assets/js/icon-fallback.js" defer></script>
</body>
</html>
