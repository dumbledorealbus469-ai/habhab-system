<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!ob_get_level()) {
    ob_start();
}

require_once '../includes/helpers.php';
require_once '../config/db_connect.php';

$primary_upload_dir = __DIR__ . '/../uploads/menu/';
$primary_upload_url = '../uploads/menu/';
$tmp_upload_dir     = rtrim(sys_get_temp_dir(), '/\\') . '/habhab_uploads/menu/';

$find_image_path = function (?string $filename) use ($primary_upload_dir, $tmp_upload_dir): ?string {
    if (empty($filename)) {
        return null;
    }
    if (preg_match('#^data:image/(?:jpeg|png|gif|webp);base64,#i', $filename)) {
        return $filename;
    }
    $clean = basename($filename);
    if ($clean === '' || $clean === '.' || $clean === '..') {
        return null;
    }
    $p1 = $primary_upload_dir . $clean;
    if (is_file($p1)) {
        return $p1;
    }
    $p2 = $tmp_upload_dir . $clean;
    if (is_file($p2)) {
        return $p2;
    }
    return null;
};

$get_image_url = function (string $filename) use ($primary_upload_dir, $primary_upload_url): string {
    if (preg_match('#^data:image/(?:jpeg|png|gif|webp);base64,#i', $filename)) {
        return $filename;
    }
    $clean = basename($filename);
    if (is_file($primary_upload_dir . $clean)) {
        return $primary_upload_url . rawurlencode($clean);
    }
    return '?serve_img=' . rawurlencode($clean);
};

// Serve image if stored in fallback temp directory
if (isset($_GET['serve_img']) && $_GET['serve_img'] !== '') {
    $img_file = $find_image_path((string) $_GET['serve_img']);
    if ($img_file && is_file($img_file)) {
        $mime = 'image/jpeg';
        if (function_exists('finfo_open')) {
            $fi = finfo_open(FILEINFO_MIME_TYPE);
            if ($fi) {
                $detected = finfo_file($fi, $img_file);
                if ($detected) {
                    $mime = $detected;
                }
                finfo_close($fi);
            }
        }
        while (ob_get_level()) {
            ob_end_clean();
        }
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($img_file));
        header('Cache-Control: public, max-age=3600');
        readfile($img_file);
        exit;
    }
    http_response_code(404);
    exit;
}

require_login();
require_role(['customer']);

$cart = is_array($_SESSION['cart'] ?? null) ? $_SESSION['cart'] : [];

// Lookup missing images from menu table if not present in session cart
$missingImageIds = [];
foreach ($cart as $it) {
    if (!is_array($it)) {
        continue;
    }
    $hasImg = !empty($it['image']) || !empty($it['image_url']);
    $mid = (int) ($it['item_id'] ?? ($it['menu_id'] ?? ($it['id'] ?? 0)));
    if (!$hasImg && $mid > 0) {
        $missingImageIds[$mid] = $mid;
    }
}

$dbImagesById = [];
if (!empty($missingImageIds)) {
    $ids = array_values($missingImageIds);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $imgStmt = $pdo->prepare("SELECT id, image FROM menu WHERE id IN ($placeholders)");
    $imgStmt->execute($ids);
    foreach ($imgStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        if (!empty($row['image'])) {
            $dbImagesById[(int) $row['id']] = (string) $row['image'];
        }
    }
}

$total_items = 0;
$grand_total = 0;
$grouped = [];

// I-group ang items ayon sa franchise
foreach ($cart as $item) {
    if (!is_array($item)) {
        continue;
    }
    $fid = (int)($item['franchise_id'] ?? 0);
    if ($fid <= 0) {
        continue;
    }

    if (!isset($grouped[$fid])) {
        // Kunin ang store info
        $stmt = $pdo->prepare("SELECT * FROM franchises WHERE id = ? LIMIT 1");
        $stmt->execute([$fid]);
        $store = $stmt->fetch(PDO::FETCH_ASSOC);

        $grouped[$fid] = [
            'store' => $store,
            'items' => [],
            'total' => 0
        ];
    }

    $imgName = (string) ($item['image'] ?? ($item['image_url'] ?? ''));
    if ($imgName === '') {
        $mid = (int) ($item['item_id'] ?? ($item['menu_id'] ?? ($item['id'] ?? 0)));
        if ($mid > 0 && isset($dbImagesById[$mid])) {
            $imgName = $dbImagesById[$mid];
        }
    }

    $resolvedPath = $find_image_path($imgName);
    $item['_resolved_image_url'] = $resolvedPath ? $get_image_url($imgName) : null;

    $qty = (int)($item['quantity'] ?? 1);
    $price = (float)($item['price'] ?? 0);

    $grouped[$fid]['items'][] = $item;
    $grouped[$fid]['total'] += $price * $qty;
    $total_items += $qty;
    $grand_total += $price * $qty;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<meta name="theme-color" content="#0e0e0e">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<title>My Shopping Cart | HABHAB</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

<style>
:root {
    --bg-main: #0e0e0e;
    --bg-card: #151515;
    --bg-elevated: #1f1f1f;
    --border-subtle: rgba(255, 255, 255, 0.09);
    --border-strong: rgba(216, 190, 138, 0.35);
    --text-primary: #f5f5f4;
    --text-secondary: #a1a1aa;
    --text-muted: #71717a;
    --accent: #d8be8a;
    --accent-hover: #e5cf9f;
    --accent-ink: #121212;
    --accent-soft: rgba(216, 190, 138, 0.12);
    --danger: #f87171;
    --danger-bg: rgba(239, 68, 68, 0.12);
}

*, *::before, *::after { margin: 0; padding: 0; box-sizing: border-box; -webkit-tap-highlight-color: transparent; }

body {
    min-height: 100vh;
    background:
        radial-gradient(circle at 18% 12%, rgba(216, 190, 138, 0.06), transparent 34%),
        radial-gradient(circle at 85% 25%, rgba(255, 255, 255, 0.03), transparent 30%),
        var(--bg-main);
    color: var(--text-primary);
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
    line-height: 1.5;
    overflow-x: hidden;
    padding-bottom: env(safe-area-inset-bottom);
}

a { text-decoration: none; color: inherit; }
button { font-family: inherit; }

.cart-container {
    width: min(92%, 920px);
    margin: 0 auto;
    padding: clamp(1.5rem, 4vw, 2.5rem) 0 clamp(3.5rem, 6vw, 4.5rem);
}

.back-link {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    color: var(--text-secondary);
    font-size: 0.84rem;
    font-weight: 600;
    padding: 7px 12px;
    border-radius: 9px;
    background: rgba(255, 255, 255, 0.04);
    border: 1px solid var(--border-subtle);
    margin-bottom: 1.25rem;
    transition: color 0.2s ease, background 0.2s ease, border-color 0.2s ease;
}

.back-link:hover {
    color: var(--accent);
    background: var(--accent-soft);
    border-color: var(--border-strong);
}

h1 {
    font-size: clamp(1.45rem, 3vw, 1.85rem);
    font-weight: 800;
    letter-spacing: -0.02em;
    margin-bottom: 1.5rem;
    color: var(--text-primary);
}

.empty-cart {
    text-align: center;
    padding: clamp(2.75rem, 6vw, 4.25rem) 1.5rem;
    background: var(--bg-card);
    border: 1px dashed var(--border-strong);
    border-radius: 20px;
    box-shadow: 0 18px 40px rgba(0, 0, 0, 0.35);
}

.empty-cart-icon {
    width: 72px;
    height: 72px;
    margin: 0 auto 1.2rem;
    border-radius: 20px;
    background: var(--accent-soft);
    border: 1px solid var(--border-strong);
    color: var(--accent);
    font-size: 1.75rem;
    display: flex;
    align-items: center;
    justify-content: center;
}

.empty-cart h3 {
    font-size: 1.3rem;
    font-weight: 800;
    margin-bottom: 8px;
}

.empty-cart p {
    color: var(--text-secondary);
    font-size: 0.9rem;
    margin-bottom: 1.5rem;
}

.shop-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 11px 22px;
    background: var(--accent);
    color: var(--accent-ink);
    border-radius: 10px;
    font-size: 0.86rem;
    font-weight: 700;
    transition: background 0.2s ease, transform 0.15s ease;
}

.shop-btn:hover {
    background: var(--accent-hover);
    transform: translateY(-1px);
}

.store-section {
    background: var(--bg-card);
    border: 1px solid var(--border-subtle);
    border-radius: 18px;
    padding: clamp(1.15rem, 3vw, 1.5rem);
    margin-bottom: 1.25rem;
    box-shadow: 0 18px 40px rgba(0, 0, 0, 0.35);
}

.store-name {
    font-size: clamp(1.05rem, 2vw, 1.2rem);
    font-weight: 800;
    letter-spacing: -0.015em;
    margin-bottom: 0.75rem;
    padding-bottom: 0.75rem;
    border-bottom: 1px solid var(--border-subtle);
    display: flex;
    align-items: center;
    gap: 9px;
    color: var(--text-primary);
}

.store-name i {
    color: var(--accent);
}

.cart-item {
    display: flex;
    align-items: center;
    gap: 15px;
    padding: 15px 0;
    border-bottom: 1px solid var(--border-subtle);
}

.cart-item:last-child { border-bottom: none; }

.item-img {
    width: 68px;
    height: 68px;
    border-radius: 12px;
    background: var(--bg-elevated);
    border: 1px solid var(--border-subtle);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.35rem;
    color: var(--accent);
    flex-shrink: 0;
    overflow: hidden;
}

.item-img img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}

.item-info {
    flex: 1;
    min-width: 0;
}

.item-name {
    font-weight: 700;
    font-size: 0.94rem;
    color: var(--text-primary);
    margin-bottom: 3px;
    overflow-wrap: anywhere;
}

.item-price {
    color: var(--text-secondary);
    font-size: 0.82rem;
}

.qty-wrap {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-shrink: 0;
}

.qty-wrap > span {
    min-width: 24px;
    text-align: center;
    font-size: 0.88rem;
    font-weight: 700;
    color: var(--text-primary);
}

.qty-btn {
    width: 32px;
    height: 32px;
    border: 1px solid var(--border-subtle);
    background: var(--bg-elevated);
    color: var(--text-primary);
    border-radius: 8px;
    cursor: pointer;
    font-size: 0.95rem;
    font-weight: 700;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    transition: background 0.2s ease, border-color 0.2s ease, color 0.2s ease;
}

.qty-btn:hover {
    background: var(--accent-soft);
    border-color: var(--border-strong);
    color: var(--accent);
}

.subtotal {
    min-width: 105px;
    text-align: right;
    font-weight: 800;
    font-size: 0.95rem;
    color: var(--accent);
    white-space: nowrap;
}

.remove-btn {
    width: 32px;
    height: 32px;
    color: var(--danger);
    background: var(--danger-bg);
    border: 1px solid rgba(239, 68, 68, 0.25);
    border-radius: 8px;
    cursor: pointer;
    font-size: 0.82rem;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    transition: background 0.2s ease, border-color 0.2s ease;
}

.remove-btn:hover {
    background: rgba(239, 68, 68, 0.22);
    border-color: rgba(239, 68, 68, 0.45);
}

.store-total {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding-top: 15px;
    margin-top: 6px;
    border-top: 1px solid var(--border-subtle);
    font-size: clamp(1rem, 2vw, 1.15rem);
    font-weight: 800;
    color: var(--text-primary);
}

.store-total span:last-child {
    color: var(--accent);
}

.cart-actions {
    display: flex;
    gap: 12px;
    margin-top: 18px;
}

.back-menu-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 13px 18px;
    background: var(--bg-elevated);
    color: var(--text-primary);
    border: 1px solid var(--border-subtle);
    border-radius: 10px;
    font-size: 0.86rem;
    font-weight: 700;
    white-space: nowrap;
    transition: background 0.2s ease, border-color 0.2s ease, color 0.2s ease;
}

.back-menu-btn:hover {
    background: rgba(255, 255, 255, 0.08);
    border-color: var(--border-strong);
    color: var(--accent);
}

.checkout-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    flex: 1;
    padding: 13px 18px;
    background: var(--accent);
    color: var(--accent-ink);
    border: none;
    border-radius: 10px;
    font-size: 0.9rem;
    font-weight: 700;
    cursor: pointer;
    transition: background 0.2s ease, transform 0.15s ease;
}

.checkout-btn:hover {
    background: var(--accent-hover);
    transform: translateY(-1px);
}

.checkout-btn:disabled {
    background: var(--bg-elevated);
    color: var(--text-muted);
    cursor: not-allowed;
    opacity: 0.5;
}

@media (max-width: 640px) {
    .cart-container { width: 94%; }
    .cart-item { flex-wrap: wrap; }
    .subtotal { text-align: left; width: 100%; margin-top: 6px; }
    .cart-actions { flex-direction: column; }
}
</style>
</head>
<body>
<?php include '../includes/navbar.php'; ?>

<div class="cart-container">
    <a href="index.php" class="back-link"><i class="fa-solid fa-arrow-left"></i> Back to Stores</a>
    <h1>🛒 My Shopping Cart</h1>

    <?php if (empty($grouped)): ?>
        <div class="empty-cart">
            <div class="empty-cart-icon"><i class="fa-solid fa-cart-shopping"></i></div>
            <h3>Your Cart is Empty</h3>
            <p>Wala ka pang napipiling pagkain. Mag-explore muna ng tindahan!</p>
            <a href="index.php" class="shop-btn"><i class="fa-solid fa-store"></i> Explore Stores</a>
        </div>
    <?php else: ?>
        <?php foreach ($grouped as $fid => $data): ?>
            <div class="store-section">
                <h3 class="store-name">
                    <i class="fa-solid fa-store"></i>
                    <?= htmlspecialchars($data['store']['name'] ?? 'Unknown Store') ?>
                </h3>

                <?php foreach ($data['items'] as $idx => $item): ?>
                    <div class="cart-item">
                        <div class="item-img">
                            <?php if (!empty($item['_resolved_image_url'])): ?>
                                <img src="<?= htmlspecialchars($item['_resolved_image_url'], ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars((string)($item['name'] ?? 'Food'), ENT_QUOTES, 'UTF-8') ?>">
                            <?php else: ?>
                                <i class="fa-solid fa-utensils"></i>
                            <?php endif; ?>
                        </div>
                        <div class="item-info">
                            <div class="item-name"><?= htmlspecialchars($item['name']) ?></div>
                            <div class="item-price">₱<?= number_format((float)$item['price'], 2) ?> each</div>
                        </div>
                        <div class="qty-wrap">
                            <form action="update_cart_qty.php" method="POST">
                                <input type="hidden" name="item_id" value="<?= htmlspecialchars((string)$item['id'], ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="action" value="minus">
                                <button type="submit" class="qty-btn">−</button>
                            </form>
                            <span><?= (int)$item['quantity'] ?></span>
                            <form action="update_cart_qty.php" method="POST">
                                <input type="hidden" name="item_id" value="<?= htmlspecialchars((string)$item['id'], ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="action" value="plus">
                                <button type="submit" class="qty-btn">+</button>
                            </form>
                            <form action="remove_from_cart.php" method="POST" onsubmit="return confirm('Remove this item?');">
                                <input type="hidden" name="item_id" value="<?= htmlspecialchars((string)$item['id'], ENT_QUOTES, 'UTF-8') ?>">
                                <button type="submit" class="remove-btn" title="Remove"><i class="fa-solid fa-trash"></i></button>
                            </form>
                        </div>
                        <div class="subtotal">₱<?= number_format((float)$item['price'] * (int)$item['quantity'], 2) ?></div>
                    </div>
                <?php endforeach; ?>

                <div class="store-total">
                    <span>Total:</span>
                    <span>₱<?= number_format((float)$data['total'], 2) ?></span>
                </div>

                <div class="cart-actions">
                    <a href="menu.php?id=<?= (int)$fid ?>" class="back-menu-btn">
                        <i class="fa-solid fa-utensils"></i> Back to Menu
                    </a>
                    <a href="checkout.php?franchise_id=<?= (int)$fid ?>" class="checkout-btn">
                        <i class="fa-solid fa-credit-card"></i> Proceed to Checkout
                    </a>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
</body>
</html>
<?php
if (ob_get_level()) {
    ob_end_flush();
}
?>
