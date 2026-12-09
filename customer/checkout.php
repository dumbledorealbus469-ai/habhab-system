<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!ob_get_level()) {
    ob_start();
}

require_once '../includes/helpers.php';
require_once '../config/db_connect.php';

$pmConfigFile = __DIR__ . '/../config/paymongo_config.php';
if (is_file($pmConfigFile)) {
    require_once $pmConfigFile;
}
require_once __DIR__ . '/../config/paymongo.php';

require_login();
require_role(['customer']);

// Image directories (primary + Render /tmp fallback)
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
    $qs = $_GET;
    $qs['serve_img'] = $clean;
    return '?' . http_build_query($qs);
};

// Serve image if stored in fallback temp folder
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

// PAYMONGO-ONLY checkout
$envSecretNow   = trim((string) (getenv('PAYMONGO_SECRET_KEY') ?: ($_ENV['PAYMONGO_SECRET_KEY'] ?? ($_SERVER['PAYMONGO_SECRET_KEY'] ?? ''))));
$constSecretNow = defined('PAYMONGO_SECRET_KEY') ? trim((string) PAYMONGO_SECRET_KEY) : '';
$paymongoReady  = (defined('PAYMONGO_CONFIGURED') && PAYMONGO_CONFIGURED)
    || ($constSecretNow !== '')
    || ($envSecretNow !== '');

$hostRaw     = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
$isLocalHost = stripos($hostRaw, 'localhost') !== false || stripos($hostRaw, '127.0.0.1') !== false;
$showDebug   = $isLocalHost;

if (empty($_SESSION['checkout_csrf'])) {
    $_SESSION['checkout_csrf'] = bin2hex(random_bytes(16));
}
$csrf_token = $_SESSION['checkout_csrf'];

$franchise_id = filter_input(INPUT_GET, 'franchise_id', FILTER_VALIDATE_INT);
if (!$franchise_id) {
    if (ob_get_level()) {
        ob_end_clean();
    }
    header("Location: cart.php");
    exit;
}

$cart         = is_array($_SESSION['cart'] ?? null) ? $_SESSION['cart'] : [];
$store_items  = [];
$total_amount = 0.0;

foreach ($cart as $cartKey => $item) {
    if (!is_array($item)) {
        continue;
    }
    if ((int) ($item['franchise_id'] ?? 0) === $franchise_id) {
        $itemCopy = $item;
        if (!isset($itemCopy['_cart_key'])) {
            $itemCopy['_cart_key'] = $cartKey;
        }
        $qty   = max(1, (int) ($itemCopy['quantity'] ?? 1));
        $price = (float) ($itemCopy['price'] ?? 0);
        $itemCopy['quantity'] = $qty;
        $itemCopy['price']    = $price;
        $store_items[]        = $itemCopy;
        $total_amount        += $price * $qty;
    }
}

if (empty($store_items)) {
    if (ob_get_level()) {
        ob_end_clean();
    }
    header("Location: cart.php");
    exit;
}

// Fill missing image filenames from menu table if not stored in session cart
$itemIdsToLookup = [];
foreach ($store_items as $it) {
    $existingImg = (string) ($it['image'] ?? ($it['image_url'] ?? ''));
    $iid = (int) ($it['item_id'] ?? ($it['menu_id'] ?? ($it['id'] ?? 0)));
    if ($existingImg === '' && $iid > 0) {
        $itemIdsToLookup[$iid] = $iid;
    }
}

$dbImagesById = [];
if (!empty($itemIdsToLookup)) {
    $ids = array_values($itemIdsToLookup);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT id, image FROM menu WHERE id IN ($placeholders)");
    $stmt->execute($ids);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        if (!empty($row['image'])) {
            $dbImagesById[(int) $row['id']] = (string) $row['image'];
        }
    }
}

foreach ($store_items as &$it) {
    $img = (string) ($it['image'] ?? ($it['image_url'] ?? ''));
    if ($img === '') {
        $iid = (int) ($it['item_id'] ?? ($it['menu_id'] ?? ($it['id'] ?? 0)));
        if ($iid > 0 && isset($dbImagesById[$iid])) {
            $img = $dbImagesById[$iid];
        }
    }
    $resolvedPath = $find_image_path($img);
    $it['_resolved_image_url'] = $resolvedPath ? $get_image_url($img) : null;
}
unset($it);

$stmt = $pdo->prepare("SELECT * FROM franchises WHERE id = ? LIMIT 1");
$stmt->execute([$franchise_id]);
$store = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

$user_id = (int) ($_SESSION['user_id'] ?? 0);
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
$stmt->execute([$user_id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_POST['csrf']) || !hash_equals($_SESSION['checkout_csrf'], (string) $_POST['csrf'])) {
        $error = "Nawala na ang session. Pindutin ang Refresh sa browser at subukan ulit.";
    } else {
        $province          = trim((string) ($_POST['province'] ?? ''));
        $city_municipality = trim((string) ($_POST['city_municipality'] ?? ''));
        $barangay          = trim((string) ($_POST['barangay'] ?? ''));
        $house_street      = trim((string) ($_POST['house_street'] ?? ''));
        $delivery_address  = trim((string) ($_POST['delivery_address'] ?? ''));

        if ($delivery_address === '') {
            $parts = [];
            if ($house_street !== '') $parts[] = $house_street;
            if ($barangay !== '') $parts[] = 'Brgy. ' . preg_replace('/^Brgy\.\s*/i', '', $barangay);
            if ($city_municipality !== '') $parts[] = $city_municipality;
            if ($province !== '') $parts[] = $province;
            if (!empty($parts)) $parts[] = 'Philippines';
            $delivery_address = implode(', ', $parts);
        }

        $phone          = trim((string) ($_POST['phone'] ?? ''));
        $payment_method = 'paymongo';
        $notes          = trim((string) ($_POST['notes'] ?? ''));

        if (
            $province === '' ||
            $city_municipality === '' ||
            $barangay === '' ||
            $house_street === '' ||
            $delivery_address === '' ||
            $phone === ''
        ) {
            $error = "Punan ang lahat ng kinakailangang impormasyon (Province, City/Municipality, Barangay, House or Lot No., at Contact Number).";
        } elseif (!$paymongoReady || !class_exists('PayMongo')) {
            $error = "Hindi pa naka-setup ang PayMongo online payment. Kontakin ang admin para sa activation ng secret key.";
        } elseif ($total_amount <= 0) {
            $error = "Hindi wasto ang kabuuang halaga ng order.";
        } else {
            try {
                $pdo->beginTransaction();

                $stmt = $pdo->prepare("
                    INSERT INTO orders (user_id, franchise_id, total_amount, delivery_address, contact_number, payment_method, payment_status, notes, status, ordered_at)
                    VALUES (?, ?, ?, ?, ?, ?, 'pending', ?, 'pending', NOW())
                ");
                $stmt->execute([
                    $user_id,
                    $franchise_id,
                    $total_amount,
                    $delivery_address,
                    $phone,
                    $payment_method,
                    $notes
                ]);
                $order_id = (int) $pdo->lastInsertId();

                $lineItems = [];
                foreach ($store_items as $item) {
                    $qty      = (int) $item['quantity'];
                    $price    = (float) $item['price'];
                    $subtotal = $price * $qty;

                    $stmt = $pdo->prepare("
                        INSERT INTO order_items (order_id, item_name, price, quantity, subtotal)
                        VALUES (?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([$order_id, (string) ($item['name'] ?? 'Item'), $price, $qty, $subtotal]);

                    $centavos = (int) round($price * 100);
                    if ($centavos <= 0) {
                        throw new RuntimeException("Invalid item amount for: " . ($item['name'] ?? 'item'));
                    }

                    $lineItems[] = [
                        'name'     => (string) ($item['name'] ?? 'Item'),
                        'amount'   => $centavos,
                        'currency' => 'PHP',
                        'quantity' => $qty,
                    ];
                }

                $baseUrl = defined('APP_BASE_URL') ? rtrim((string) APP_BASE_URL, '/') : '';
                if ($baseUrl === '') {
                    $scheme = (
                        (!empty($_SERVER['HTTPS']) && strcasecmp((string) $_SERVER['HTTPS'], 'off') !== 0) ||
                        (($_SERVER['SERVER_PORT'] ?? null) == 443) ||
                        (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
                    ) ? 'https' : 'http';
                    $prefix  = $isLocalHost ? '/habhab' : '';
                    $baseUrl = $scheme . '://' . $hostRaw . $prefix;
                }

                $successUrl = $baseUrl . '/customer/paymongo_success.php?order_id=' . $order_id;
                $cancelUrl  = $baseUrl . '/customer/paymongo_cancel.php?order_id=' . $order_id . '&franchise_id=' . $franchise_id;

                $paymentMethods = (defined('PAYMONGO_PAYMENT_METHODS') && is_array(PAYMONGO_PAYMENT_METHODS) && !empty(PAYMONGO_PAYMENT_METHODS))
                    ? PAYMONGO_PAYMENT_METHODS
                    : ['gcash', 'paymaya', 'card'];

                $payload = [
                    'line_items'           => $lineItems,
                    'payment_method_types' => $paymentMethods,
                    'reference_number'     => 'HABHAB-' . str_pad((string) $order_id, 6, '0', STR_PAD_LEFT),
                    'description'          => (($store['name'] ?? '') !== '' ? $store['name'] : 'HABHAB') . ' order #' . $order_id,
                    'metadata'             => ['order_id' => (string) $order_id, 'user_id' => (string) $user_id],
                    'success_url'          => $successUrl,
                    'cancel_url'           => $cancelUrl,
                ];

                $session = PayMongo::createCheckoutSession($payload);

                if (!$session || empty($session['attributes']['checkout_url']) || empty($session['id'])) {
                    throw new RuntimeException('Walang nabuong checkout URL mula sa PayMongo.');
                }

                $up = $pdo->prepare("UPDATE orders SET paymongo_session_id = ? WHERE id = ?");
                $up->execute([(string) $session['id'], $order_id]);

                $pdo->commit();

                // Defer removing these cart rows until the payment success return.
                // If payment is cancelled, the customer should keep the items.
                $_SESSION['pending_order_cart_keys'] = $_SESSION['pending_order_cart_keys'] ?? [];
                $_SESSION['pending_order_cart_keys'][$order_id] = array_values(array_map(
                    static fn($item) => (string) ($item['_cart_key'] ?? $item['id'] ?? ''),
                    $store_items
                ));
                unset($_SESSION['checkout_csrf']);

                if (ob_get_level()) {
                    ob_end_clean();
                }
                header("Location: " . $session['attributes']['checkout_url']);
                exit;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('HABHAB checkout error: ' . $e->getMessage());
                $error = "Hindi makapaghanda ang online payment gamit ang PayMongo. Subukan ulit o kontakin ang admin.";
                if ($showDebug) {
                    $error .= " [Debug: " . $e->getMessage() . "]";
                }
            }
        }
    }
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
<title>Checkout | HABHAB</title>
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
    min-height: 100dvh;
    background:
        radial-gradient(circle at 18% 12%, rgba(216, 190, 138, 0.06), transparent 34%),
        radial-gradient(circle at 85% 25%, rgba(255, 255, 255, 0.03), transparent 30%),
        var(--bg-main);
    color: var(--text-primary);
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
    line-height: 1.5;
    overflow-x: clip;
    padding-bottom: env(safe-area-inset-bottom);
}

a { text-decoration: none; color: inherit; }
button, input, select, textarea { font-family: inherit; }

.container {
    width: min(92%, 720px);
    margin: 0 auto;
    padding: clamp(1rem, 3vw, 1.85rem) 0 clamp(2.5rem, 5vw, 3.75rem);
}

.back-link {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    color: var(--text-secondary);
    font-size: 0.78rem;
    font-weight: 600;
    padding: 6px 11px;
    border-radius: 8px;
    background: rgba(255, 255, 255, 0.04);
    border: 1px solid var(--border-subtle);
    margin-bottom: 0.95rem;
    min-height: 34px;
    transition: color 0.2s ease, background 0.2s ease, border-color 0.2s ease;
}

.back-link:hover {
    color: var(--accent);
    background: var(--accent-soft);
    border-color: var(--border-strong);
}

h1 {
    font-size: clamp(1.32rem, 2.7vw, 1.65rem);
    font-weight: 800;
    letter-spacing: -0.02em;
    margin-bottom: 2px;
    color: var(--text-primary);
}

.store-name {
    color: var(--accent);
    font-size: 0.84rem;
    font-weight: 600;
    margin-bottom: 1.1rem;
}

.card {
    background: var(--bg-card);
    border: 1px solid var(--border-subtle);
    border-radius: 15px;
    padding: clamp(0.95rem, 2.4vw, 1.3rem);
    margin-bottom: 1rem;
    box-shadow: 0 14px 30px rgba(0, 0, 0, 0.3);
}

.card h2 {
    font-size: 0.94rem;
    font-weight: 800;
    letter-spacing: -0.015em;
    margin-bottom: 0.8rem;
    padding-bottom: 0.6rem;
    border-bottom: 1px solid var(--border-subtle);
    color: var(--text-primary);
    display: flex;
    align-items: center;
    gap: 8px;
}

.card h2 i {
    color: var(--accent);
    font-size: 0.88rem;
}

.order-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    padding: 8px 0;
    border-bottom: 1px solid var(--border-subtle);
}

.order-item:last-child { border-bottom: none; }

.item-left {
    display: flex;
    align-items: center;
    gap: 10px;
    min-width: 0;
}

.item-thumb,
.item-thumb-placeholder {
    width: 46px;
    height: 46px;
    border-radius: 9px;
    flex-shrink: 0;
}

.item-thumb {
    object-fit: cover;
    border: 1px solid var(--border-strong);
    display: block;
}

.item-thumb-placeholder {
    background: var(--accent-soft);
    border: 1px solid var(--border-strong);
    color: var(--accent);
    display: grid;
    place-items: center;
    font-size: 0.95rem;
}

.item-meta {
    display: flex;
    flex-direction: column;
    min-width: 0;
}

.item-name {
    font-weight: 700;
    font-size: 0.85rem;
    color: var(--text-primary);
    overflow-wrap: anywhere;
}

.item-qty {
    color: var(--text-secondary);
    font-size: 0.73rem;
    margin-top: 1px;
}

.item-right {
    font-weight: 700;
    font-size: 0.85rem;
    color: var(--text-primary);
    white-space: nowrap;
}

.total-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding-top: 11px;
    margin-top: 4px;
    border-top: 1px solid var(--border-subtle);
    font-size: clamp(0.98rem, 1.8vw, 1.12rem);
    font-weight: 800;
    color: var(--text-primary);
}

.total-row span:last-child {
    color: var(--accent);
}

.form-group { margin-bottom: 0.9rem; }
.form-group:last-of-type { margin-bottom: 1.05rem; }

.form-group label {
    display: block;
    font-size: 0.79rem;
    font-weight: 700;
    color: var(--text-primary);
    margin-bottom: 6px;
}

.form-group input,
.form-group select,
.form-group textarea {
    width: 100%;
    min-height: 40px;
    padding: 8px 12px;
    background: var(--bg-elevated);
    border: 1px solid var(--border-subtle);
    border-radius: 9px;
    color: var(--text-primary);
    font-size: 0.84rem;
    outline: none;
    transition: border-color 0.2s ease, box-shadow 0.2s ease;
}

.form-group input:disabled,
.form-group select:disabled {
    opacity: 0.55;
    cursor: not-allowed;
}

.form-group input:focus,
.form-group select:focus,
.form-group textarea:focus {
    border-color: var(--accent);
    box-shadow: 0 0 0 3px rgba(216, 190, 138, 0.14);
}

.form-group input::placeholder,
.form-group textarea::placeholder {
    color: var(--text-muted);
}

.form-group textarea { min-height: 74px; resize: vertical; }

.form-group .hint {
    font-size: 0.72rem;
    color: var(--text-secondary);
    margin-top: 5px;
    line-height: 1.45;
    display: flex;
    align-items: center;
    gap: 5px;
}

.ph-grid-2 {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 10px;
}

.ph-field {
    min-width: 0;
}

.ph-sublabel {
    display: block;
    font-size: 0.72rem !important;
    font-weight: 600 !important;
    color: var(--text-secondary) !important;
    margin-bottom: 4px !important;
}

.ph-grid-2 select,
.ph-grid-2 input {
    margin-bottom: 9px;
}

.ph-preview-box {
    background: rgba(14, 14, 14, 0.75);
    border: 1px dashed var(--border-strong);
    border-radius: 10px;
    padding: 9px 12px;
    font-size: 0.76rem;
    line-height: 1.45;
    margin-top: 2px;
}

.ph-preview-label {
    color: var(--accent);
    font-weight: 700;
}

.ph-preview-text {
    color: var(--text-primary);
    font-weight: 600;
    overflow-wrap: anywhere;
}

.error-box {
    background: var(--danger-bg);
    border: 1px solid rgba(239, 68, 68, 0.45);
    color: var(--danger);
    padding: 10px 14px;
    border-radius: 10px;
    margin-bottom: 1rem;
    font-size: 0.82rem;
    font-weight: 600;
    display: flex;
    align-items: center;
    gap: 8px;
    overflow-wrap: anywhere;
}

.submit-btn {
    width: 100%;
    min-height: 44px;
    padding: 11px 16px;
    background: var(--accent);
    color: var(--accent-ink);
    border: none;
    border-radius: 9px;
    font-size: 0.88rem;
    font-weight: 800;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    transition: background 0.2s ease, transform 0.15s ease;
}

.submit-btn:hover {
    background: var(--accent-hover);
    transform: translateY(-1px);
}

.submit-btn:disabled {
    background: var(--bg-elevated);
    color: var(--text-muted);
    cursor: not-allowed;
    opacity: 0.6;
}

@media (max-width: 600px) {
    .ph-grid-2 {
        grid-template-columns: 1fr;
        gap: 0;
    }
}

@media (max-width: 480px) {
    .container { width: 94%; padding: 0.85rem 0 2.25rem; }
    .card { padding: 13px; border-radius: 13px; }
}
</style>
</head>
<body>
<?php include '../includes/navbar.php'; ?>

<div class="container">
    <a href="cart.php" class="back-link"><i class="fa-solid fa-arrow-left"></i> Balik sa Cart</a>
    <h1>✅ Checkout</h1>
    <p class="store-name"><?= htmlspecialchars((string) ($store['name'] ?? '')) ?></p>

    <?php if (!empty($error)): ?>
        <div class="error-box">
            <i class="fa-solid fa-circle-exclamation"></i> <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <div class="card">
        <h2><i class="fa-solid fa-receipt"></i> Order Summary</h2>
        <?php foreach ($store_items as $item): ?>
            <?php
            $qty      = (int) ($item['quantity'] ?? 1);
            $price    = (float) ($item['price'] ?? 0);
            $subtotal = $price * $qty;
            $imgSrc   = $item['_resolved_image_url'] ?? null;
            ?>
            <div class="order-item">
                <div class="item-left">
                    <?php if ($imgSrc): ?>
                        <img
                            src="<?= htmlspecialchars($imgSrc, ENT_QUOTES, 'UTF-8') ?>"
                            alt="<?= htmlspecialchars((string) ($item['name'] ?? 'Item'), ENT_QUOTES, 'UTF-8') ?>"
                            class="item-thumb"
                            loading="lazy"
                        >
                    <?php else: ?>
                        <div class="item-thumb-placeholder">
                            <i class="fa-solid fa-utensils"></i>
                        </div>
                    <?php endif; ?>
                    <div class="item-meta">
                        <span class="item-name"><?= htmlspecialchars((string) ($item['name'] ?? 'Item')) ?></span>
                        <span class="item-qty">₱<?= number_format($price, 2) ?> × <?= $qty ?></span>
                    </div>
                </div>
                <div class="item-right">₱<?= number_format($subtotal, 2) ?></div>
            </div>
        <?php endforeach; ?>
        <div class="total-row">
            <span>Total</span>
            <span>₱<?= number_format($total_amount, 2) ?></span>
        </div>
    </div>

    <form method="POST" class="card" id="checkoutForm">
        <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf_token) ?>">

        <h2><i class="fa-solid fa-truck"></i> Delivery Information (Philippines)</h2>

        <div class="form-group">
            <label>📍 Delivery Address *</label>

            <div class="ph-grid-2">
                <div class="ph-field">
                    <label for="ph_province" class="ph-sublabel">Province *</label>
                    <select id="ph_province" required disabled>
                        <option value="">Loading provinces...</option>
                    </select>
                    <input type="hidden" name="province" id="province_name" value="<?= htmlspecialchars((string) ($_POST['province'] ?? '')) ?>">
                </div>

                <div class="ph-field">
                    <label for="ph_city_muni" class="ph-sublabel">City / Municipality *</label>
                    <select id="ph_city_muni" required disabled>
                        <option value="">Select Province first</option>
                    </select>
                    <input type="hidden" name="city_municipality" id="city_municipality_name" value="<?= htmlspecialchars((string) ($_POST['city_municipality'] ?? '')) ?>">
                </div>
            </div>

            <div class="ph-grid-2">
                <div class="ph-field">
                    <label for="ph_barangay" class="ph-sublabel">Barangay *</label>
                    <select id="ph_barangay" required disabled>
                        <option value="">Select City / Municipality first</option>
                    </select>
                    <input type="hidden" name="barangay" id="barangay_name" value="<?= htmlspecialchars((string) ($_POST['barangay'] ?? '')) ?>">
                </div>

                <div class="ph-field">
                    <label for="ph_house_street" class="ph-sublabel">House or Lot No., Street, Landmark *</label>
                    <input
                        type="text"
                        id="ph_house_street"
                        name="house_street"
                        placeholder="Hal. House #12 / Lot 5, Street, Landmark"
                        value="<?= htmlspecialchars((string) ($_POST['house_street'] ?? ($user['address'] ?? ''))) ?>"
                        required
                    >
                </div>
            </div>

            <input type="hidden" name="delivery_address" id="delivery_address" value="<?= htmlspecialchars((string) ($_POST['delivery_address'] ?? '')) ?>">

            <div class="ph-preview-box">
                <span class="ph-preview-label">Buong Address: </span>
                <span id="ph_address_preview" class="ph-preview-text">Piliin ang Province, City/Municipality, Barangay, at House or Lot No.</span>
            </div>
            <p class="hint" id="ph_address_status">Naglo-load ng listahan ng mga probinsya sa Pilipinas...</p>
        </div>

        <div class="form-group">
            <label for="phone">📞 Contact Number *</label>
            <input type="tel" id="phone" name="phone" placeholder="Hal. 09123456789" value="<?= htmlspecialchars((string) ($_POST['phone'] ?? ($user['phone'] ?? ''))) ?>" required>
        </div>

        <div class="form-group">
            <label for="payment_method">💳 Payment Method *</label>
            <select id="payment_method" name="payment_method" required <?= $paymongoReady ? '' : 'disabled' ?>>
                <?php if ($paymongoReady): ?>
                    <option value="paymongo" selected>PayMongo</option>
                <?php else: ?>
                    <option value="" selected disabled>— PayMongo ay pansamantalang hindi available —</option>
                <?php endif; ?>
            </select>
            <p class="hint">
                <?php if ($paymongoReady): ?>
                    <i class="fa-solid fa-lock"></i>
                    Direktang magbabayad sa <strong>PayMongo</strong> pagkatapos i-click ang Place Order.
                <?php else: ?>
                    <i class="fa-solid fa-triangle-exclamation"></i>
                    Hindi pa naka-setup ang PayMongo online payment. Makipag-ugnayan sa admin hanggang mailagay ang secret key.
                <?php endif; ?>
            </p>
        </div>

        <div class="form-group">
            <label for="notes">📝 Notes / Special Instructions</label>
            <textarea id="notes" name="notes" placeholder="Hal. Huwag lagyan ng sibuyas... (opsyonal)"><?= htmlspecialchars((string) ($_POST['notes'] ?? '')) ?></textarea>
        </div>

        <button type="submit" class="submit-btn" id="place_order_btn" <?= $paymongoReady ? '' : 'disabled' ?>>
            <i class="fa-solid fa-check-circle"></i> Pay with PayMongo — ₱<?= number_format($total_amount, 2) ?>
        </button>
    </form>
</div>

<script>
(function () {
    const PSGC_BASE = 'https://psgc.cloud/api';

    const provSelect   = document.getElementById('ph_province');
    const citySelect   = document.getElementById('ph_city_muni');
    const brgySelect   = document.getElementById('ph_barangay');
    const houseInput   = document.getElementById('ph_house_street');

    const provHidden   = document.getElementById('province_name');
    const cityHidden   = document.getElementById('city_municipality_name');
    const brgyHidden   = document.getElementById('barangay_name');
    const fullAddrIn   = document.getElementById('delivery_address');
    const previewSpan  = document.getElementById('ph_address_preview');
    const statusHint   = document.getElementById('ph_address_status');
    const checkoutForm = document.getElementById('checkoutForm');

    if (!provSelect || !citySelect || !brgySelect || !houseInput || !fullAddrIn) {
        return;
    }

    const cityCache = new Map();
    const brgyCache = new Map();

    function sortAsc(list) {
        return [...list].sort((a, b) =>
            String(a.name || '').localeCompare(String(b.name || ''), 'en', { sensitivity: 'base' })
        );
    }

    function populateSelect(selectEl, items, placeholder) {
        selectEl.innerHTML = '';
        const ph = document.createElement('option');
        ph.value = '';
        ph.textContent = placeholder;
        selectEl.appendChild(ph);

        items.forEach((item) => {
            const opt = document.createElement('option');
            opt.value = String(item.code || '');
            opt.textContent = String(item.name || '');
            opt.dataset.name = String(item.name || '');
            selectEl.appendChild(opt);
        });
    }

    function selectedLabel(selectEl) {
        const opt = selectEl.options[selectEl.selectedIndex];
        if (!opt || !opt.value) return '';
        return opt.dataset.name || opt.textContent.trim();
    }

    function syncAddress() {
        const prov  = selectedLabel(provSelect);
        const city  = selectedLabel(citySelect);
        const brgy  = selectedLabel(brgySelect);
        const house = houseInput.value.trim();

        if (provHidden) provHidden.value = prov;
        if (cityHidden) cityHidden.value = city;
        if (brgyHidden) brgyHidden.value = brgy;

        const parts = [];
        if (house) parts.push(house);
        if (brgy)  parts.push('Brgy. ' + brgy.replace(/^Brgy\.\s*/i, ''));
        if (city)  parts.push(city);
        if (prov)  parts.push(prov);
        if (parts.length > 0) parts.push('Philippines');

        const combined = parts.join(', ');
        fullAddrIn.value = combined;

        if (previewSpan) {
            previewSpan.textContent = combined || 'Piliin ang Province, City/Municipality, Barangay, at House or Lot No.';
        }
    }

    async function fetchJson(url) {
        const controller = new AbortController();
        const timer = setTimeout(() => controller.abort(), 12000);
        try {
            const res = await fetch(url, {
                headers: { Accept: 'application/json' },
                signal: controller.signal
            });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            return await res.json();
        } finally {
            clearTimeout(timer);
        }
    }

    async function initProvinces() {
        try {
            if (statusHint) statusHint.textContent = 'Naglo-load ng listahan ng mga probinsya sa Pilipinas...';
            const raw = await fetchJson(`${PSGC_BASE}/provinces`);
            const provinces = sortAsc(Array.isArray(raw) ? raw : (raw.data || []));
            populateSelect(provSelect, provinces, '-- Select Province --');
            provSelect.disabled = false;
            if (statusHint) statusHint.textContent = 'Piliin ang Province upang lumabas ang City / Municipality at Barangay.';
        } catch (err) {
            populateSelect(provSelect, [], 'Hindi na-load ang provinces');
            if (statusHint) statusHint.textContent = 'Hindi ma-load ang address list mula sa PSGC. Pakisuri ang internet connection.';
        }
    }

    provSelect.addEventListener('change', async function () {
        const provCode = provSelect.value;
        populateSelect(citySelect, [], 'Select Province first');
        citySelect.disabled = true;
        populateSelect(brgySelect, [], 'Select City / Municipality first');
        brgySelect.disabled = true;
        syncAddress();

        if (!provCode) return;

        try {
            citySelect.innerHTML = '<option value="">Loading cities & municipalities...</option>';
            if (statusHint) statusHint.textContent = 'Naglo-load ng City / Municipality...';

            let cities = cityCache.get(provCode);
            if (!cities) {
                const raw = await fetchJson(`${PSGC_BASE}/provinces/${encodeURIComponent(provCode)}/cities-municipalities`);
                cities = sortAsc(Array.isArray(raw) ? raw : (raw.data || []));
                cityCache.set(provCode, cities);
            }

            populateSelect(citySelect, cities, '-- Select City / Municipality --');
            citySelect.disabled = false;
            if (statusHint) statusHint.textContent = `Piliin ang City / Municipality sa ${selectedLabel(provSelect)}.`;
        } catch (err) {
            populateSelect(citySelect, [], 'Hindi na-load ang City / Municipality');
            if (statusHint) statusHint.textContent = 'May error sa pag-load ng City / Municipality.';
        }
    });

    citySelect.addEventListener('change', async function () {
        const cityCode = citySelect.value;
        populateSelect(brgySelect, [], 'Select City / Municipality first');
        brgySelect.disabled = true;
        syncAddress();

        if (!cityCode) return;

        try {
            brgySelect.innerHTML = '<option value="">Loading barangays...</option>';
            if (statusHint) statusHint.textContent = 'Naglo-load ng mga Barangay...';

            let brgys = brgyCache.get(cityCode);
            if (!brgys) {
                const raw = await fetchJson(`${PSGC_BASE}/cities-municipalities/${encodeURIComponent(cityCode)}/barangays`);
                brgys = sortAsc(Array.isArray(raw) ? raw : (raw.data || []));
                brgyCache.set(cityCode, brgys);
            }

            populateSelect(brgySelect, brgys, '-- Select Barangay --');
            brgySelect.disabled = false;
            if (statusHint) statusHint.textContent = `Piliin ang Barangay sa ${selectedLabel(citySelect)}.`;
        } catch (err) {
            populateSelect(brgySelect, [], 'Hindi na-load ang Barangay');
            if (statusHint) statusHint.textContent = 'May error sa pag-load ng Barangay.';
        }
    });

    brgySelect.addEventListener('change', syncAddress);
    houseInput.addEventListener('input', syncAddress);

    if (checkoutForm) {
        checkoutForm.addEventListener('submit', function (e) {
            syncAddress();
            if (!provSelect.value || !citySelect.value || !brgySelect.value || !houseInput.value.trim() || !fullAddrIn.value.trim()) {
                e.preventDefault();
                if (statusHint) {
                    statusHint.textContent = 'Pakikumpleto ang Province, City/Municipality, Barangay, at House or Lot No. bago magpatuloy.';
                }
                if (!provSelect.value) provSelect.focus();
                else if (!citySelect.value) citySelect.focus();
                else if (!brgySelect.value) brgySelect.focus();
                else houseInput.focus();
            }
        });
    }

    initProvinces();
})();
</script>
</body>
</html>
<?php
if (ob_get_level()) {
    ob_end_flush();
}
