<?php
ob_start();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once '../includes/helpers.php';
require_once '../config/db_connect.php';

// Customer access only
require_login();
//require_role(['customer']);

$primary_upload_dir = __DIR__ . '/../uploads/menu/';
$primary_upload_url = '../uploads/menu/';
$tmp_upload_dir = rtrim(sys_get_temp_dir(), '/\\') . '/habhab_uploads/menu/';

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
    return '?serve_img=' . rawurlencode($clean) . (isset($_GET['id']) ? '&id=' . (int)$_GET['id'] : '');
};

// Serve image if stored in fallback temp directory
if (isset($_GET['serve_img']) && $_GET['serve_img'] !== '') {
    $img_file = $find_image_path((string)$_GET['serve_img']);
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
        ob_end_clean();
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($img_file));
        header('Cache-Control: public, max-age=3600');
        readfile($img_file);
        exit;
    }
    http_response_code(404);
    exit;
}

// Get franchise ID from URL
$franchise_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$franchise_id || $franchise_id < 1) {
    header("Location: index.php");
    exit;
}

// Get active store information
$stmt = $pdo->prepare("
    SELECT *
    FROM franchises
    WHERE id = ? AND status = 'active'
    LIMIT 1
");

$stmt->execute([$franchise_id]);
$store = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$store) {
    http_response_code(404);
    $store_not_found = true;
    $menu_items = [];
} else {
    $store_not_found = false;

    // Get available menu items
    $stmt = $pdo->prepare("
        SELECT
            m.*,
            c.name AS category_name
        FROM menu m
        LEFT JOIN categories c
            ON m.category_id = c.id
            AND c.franchise_id = m.franchise_id
        WHERE m.franchise_id = ?
        AND m.available = 1
        ORDER BY c.name ASC, m.name ASC
    ");

    $stmt->execute([$franchise_id]);
    $menu_items = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Count categories
$categories = [];

foreach ($menu_items as $item) {
    $category = $item['category_name'] ?: 'Other Items';

    if (!in_array($category, $categories, true)) {
        $categories[] = $category;
    }
}

$total_items = count($menu_items);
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

    <title>
        <?php echo $store_not_found
            ? 'Store Not Found'
            : htmlspecialchars($store['name']) . ' | HABHAB Menu'; ?>
    </title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

    <style>
        :root {
            --bg-main: #0e0e0e;
            --bg-card: #151515;
            --bg-card-hover: #1b1b1b;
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
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            -webkit-tap-highlight-color: transparent;
        }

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
            padding-bottom: calc(5.5rem + env(safe-area-inset-bottom));
        }

        .menu-container {
            width: min(92%, 1250px);
            margin: 0 auto;
            padding: clamp(1.15rem, 3vw, 2rem) 0 clamp(2.5rem, 5vw, 4rem);
        }

        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: var(--text-secondary);
            text-decoration: none;
            font-size: 0.8rem;
            font-weight: 600;
            padding: 6px 11px;
            border-radius: 9px;
            background: rgba(255, 255, 255, 0.04);
            border: 1px solid var(--border-subtle);
            margin-bottom: 1rem;
            transition: color 0.2s ease, background 0.2s ease, border-color 0.2s ease, transform 0.2s ease;
        }

        .back-link:hover {
            color: var(--accent);
            background: var(--accent-soft);
            border-color: var(--border-strong);
            transform: translateX(-2px);
        }

        .cart-button {
            position: fixed;
            bottom: calc(20px + env(safe-area-inset-bottom));
            right: 20px;
            background: var(--accent);
            color: var(--accent-ink);
            padding: 11px 18px;
            border-radius: 999px;
            text-decoration: none;
            font-weight: 800;
            font-size: 0.82rem;
            box-shadow: 0 12px 28px rgba(0, 0, 0, 0.45), 0 0 0 1px rgba(216, 190, 138, 0.4);
            z-index: 100;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: transform 0.2s ease, background 0.2s ease;
        }

        .cart-button:hover {
            transform: translateY(-2px);
            background: var(--accent-hover);
        }

        .cart-button.pulse {
            transform: scale(1.06) translateY(-2px);
        }

        .cart-count {
            background: var(--accent-ink);
            color: var(--accent);
            font-size: 0.72rem;
            font-weight: 800;
            padding: 2px 7px;
            border-radius: 999px;
            min-width: 20px;
            text-align: center;
        }

        .cart-toast {
            position: fixed;
            bottom: calc(74px + env(safe-area-inset-bottom));
            right: 20px;
            background: var(--bg-elevated);
            color: var(--text-primary);
            border: 1px solid var(--border-strong);
            padding: 10px 15px;
            border-radius: 12px;
            font-size: 0.78rem;
            font-weight: 700;
            box-shadow: 0 12px 28px rgba(0, 0, 0, 0.5);
            z-index: 101;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            opacity: 0;
            transform: translateY(8px);
            pointer-events: none;
            transition: opacity 0.2s ease, transform 0.2s ease;
        }

        .cart-toast.show {
            opacity: 1;
            transform: translateY(0);
        }

        .cart-toast i {
            color: #4ade80;
        }

        .cart-toast.error i {
            color: #f87171;
        }

        .store-hero {
            position: relative;
            padding: clamp(1.25rem, 3.2vw, 2rem) clamp(1.35rem, 3.5vw, 2.25rem);
            background:
                linear-gradient(135deg, rgba(255, 255, 255, 0.035) 0%, rgba(216, 190, 138, 0.03) 100%),
                var(--bg-card);
            border: 1px solid var(--border-subtle);
            border-radius: 18px;
            overflow: hidden;
            box-shadow: 0 20px 48px rgba(0, 0, 0, 0.4);
            margin-bottom: clamp(1rem, 2.5vw, 1.5rem);
        }

        .store-hero::before {
            content: "";
            position: absolute;
            width: clamp(200px, 26vw, 290px);
            height: clamp(200px, 26vw, 290px);
            right: -60px;
            top: -110px;
            border: 1px solid rgba(216, 190, 138, 0.12);
            border-radius: 50%;
            box-shadow:
                0 0 0 35px rgba(255, 255, 255, 0.015),
                0 0 0 75px rgba(255, 255, 255, 0.01);
            pointer-events: none;
        }

        .hero-content {
            position: relative;
            z-index: 2;
        }

        .hero-label {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 5px 11px;
            border: 1px solid var(--border-strong);
            background: var(--accent-soft);
            border-radius: 999px;
            color: var(--accent);
            font-size: 0.64rem;
            font-weight: 700;
            letter-spacing: 0.14em;
            text-transform: uppercase;
            margin-bottom: 0.8rem;
        }

        .store-hero h1 {
            font-size: clamp(1.55rem, 3.6vw, 2.3rem);
            line-height: 1.12;
            font-weight: 800;
            letter-spacing: -0.03em;
            margin-bottom: 0.45rem;
            color: var(--text-primary);
        }

        .store-hero h1 span {
            color: var(--accent);
        }

        .store-info {
            display: flex;
            flex-wrap: wrap;
            gap: 8px 18px;
            color: var(--text-secondary);
            font-size: 0.8rem;
            margin-top: 0.65rem;
        }

        .store-info span {
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .store-info i {
            color: var(--accent);
        }

        .store-description {
            color: var(--text-secondary);
            font-size: clamp(0.8rem, 1.25vw, 0.88rem);
            line-height: 1.6;
            max-width: 650px;
            margin-top: 0.6rem;
        }

        .menu-stats {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 210px));
            gap: 10px;
            margin-bottom: clamp(1.15rem, 2.5vw, 1.65rem);
        }

        .stat-card {
            background: var(--bg-card);
            border: 1px solid var(--border-subtle);
            border-radius: 13px;
            padding: 12px 15px;
            box-shadow: 0 12px 24px rgba(0, 0, 0, 0.25);
            transition: transform 0.2s ease, border-color 0.2s ease;
        }

        .stat-card:hover {
            transform: translateY(-2px);
            border-color: var(--border-strong);
        }

        .stat-card i {
            color: var(--accent);
            font-size: 0.9rem;
            margin-bottom: 6px;
            display: inline-block;
        }

        .stat-card strong {
            display: block;
            font-size: clamp(1.15rem, 2vw, 1.35rem);
            font-weight: 800;
            color: var(--text-primary);
            line-height: 1.1;
        }

        .stat-card span {
            display: block;
            color: var(--text-muted);
            font-size: 0.62rem;
            font-weight: 700;
            margin-top: 4px;
            letter-spacing: 0.08em;
            text-transform: uppercase;
        }

        .menu-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 14px;
            flex-wrap: wrap;
            margin-bottom: 1rem;
        }

        .menu-heading h2 {
            font-size: clamp(1.15rem, 2vw, 1.38rem);
            font-weight: 800;
            letter-spacing: -0.02em;
            margin-top: 2px;
            color: var(--text-primary);
        }

        .menu-heading p {
            color: var(--text-secondary);
            font-size: 0.78rem;
            margin-top: 2px;
        }

        .section-label {
            color: var(--accent);
            font-size: 0.64rem;
            font-weight: 700;
            letter-spacing: 0.14em;
            text-transform: uppercase;
        }

        .search-wrapper {
            position: relative;
            width: 100%;
            max-width: 300px;
        }

        .search-wrapper i {
            position: absolute;
            left: 13px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--accent);
            font-size: 0.8rem;
        }

        .search-wrapper input {
            width: 100%;
            height: 39px;
            background: var(--bg-elevated);
            border: 1px solid var(--border-subtle);
            border-radius: 10px;
            padding: 0 12px 0 35px;
            color: var(--text-primary);
            font-family: inherit;
            font-size: 0.82rem;
            outline: none;
            transition: border-color 0.2s ease, box-shadow 0.2s ease;
        }

        .search-wrapper input:focus {
            border-color: var(--accent);
            box-shadow: 0 0 0 3px rgba(216, 190, 138, 0.14);
        }

        .search-wrapper input::placeholder {
            color: var(--text-muted);
        }

        .category-filters {
            display: flex;
            gap: 7px;
            flex-wrap: wrap;
            margin-bottom: 1.15rem;
        }

        .category-btn {
            border: 1px solid var(--border-subtle);
            background: var(--bg-card);
            color: var(--text-secondary);
            padding: 6px 13px;
            border-radius: 999px;
            font-family: inherit;
            font-size: 0.73rem;
            font-weight: 700;
            cursor: pointer;
            white-space: nowrap;
            transition: background 0.2s ease, color 0.2s ease, border-color 0.2s ease;
        }

        .category-btn:hover {
            border-color: var(--border-strong);
            color: var(--accent);
        }

        .category-btn.active {
            background: var(--accent);
            color: var(--accent-ink);
            border-color: var(--accent);
        }

        .menu-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(245px, 1fr));
            gap: 14px;
        }

        .menu-card {
            background: var(--bg-card);
            border: 1px solid var(--border-subtle);
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 14px 28px rgba(0, 0, 0, 0.28);
            transition: transform 0.2s ease, border-color 0.2s ease, background 0.2s ease;
            display: flex;
            flex-direction: column;
        }

        .menu-card:hover {
            transform: translateY(-3px);
            border-color: var(--border-strong);
            background: var(--bg-card-hover);
        }

        .menu-image-wrapper {
            position: relative;
            width: 100%;
            height: 150px;
            background: var(--bg-elevated);
            overflow: hidden;
        }

        .menu-image {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
            transition: transform 0.3s ease;
        }

        .menu-card:hover .menu-image {
            transform: scale(1.04);
        }

        .image-placeholder {
            width: 100%;
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--accent);
            font-size: 2rem;
        }

        .category-badge {
            position: absolute;
            left: 9px;
            top: 9px;
            background: rgba(14, 14, 14, 0.88);
            border: 1px solid var(--border-strong);
            color: var(--accent);
            padding: 3px 9px;
            border-radius: 999px;
            font-size: 0.62rem;
            font-weight: 700;
            letter-spacing: 0.04em;
            backdrop-filter: blur(6px);
        }

        .menu-content {
            padding: 13px 14px;
            flex-grow: 1;
            display: flex;
            flex-direction: column;
        }

        .menu-name {
            color: var(--text-primary);
            font-size: 0.92rem;
            font-weight: 800;
            line-height: 1.25;
            margin-bottom: 4px;
            overflow-wrap: anywhere;
        }

        .menu-desc {
            min-height: 30px;
            color: var(--text-secondary);
            font-size: 0.73rem;
            line-height: 1.45;
            margin-bottom: 10px;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
            flex-grow: 1;
        }

        .menu-card-bottom {
            display: flex;
            flex-direction: column;
            gap: 9px;
            border-top: 1px solid var(--border-subtle);
            padding-top: 10px;
        }

        .price-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .menu-price {
            color: var(--accent);
            font-size: 0.98rem;
            font-weight: 800;
            line-height: 1.15;
        }

        .menu-price small {
            display: block;
            color: var(--text-muted);
            font-size: 0.58rem;
            font-weight: 700;
            margin-bottom: 1px;
            letter-spacing: 0.1em;
            text-transform: uppercase;
        }

        .add-to-cart-form {
            display: flex;
            gap: 6px;
            align-items: center;
        }

        .qty-input {
            width: 48px;
            height: 34px;
            padding: 0 5px;
            background: var(--bg-elevated);
            border: 1px solid var(--border-subtle);
            border-radius: 8px;
            color: var(--text-primary);
            font-family: inherit;
            font-size: 0.8rem;
            font-weight: 700;
            text-align: center;
            outline: none;
        }

        .qty-input:focus {
            border-color: var(--accent);
        }

        .add-to-cart-btn {
            flex: 1;
            height: 34px;
            padding: 0 10px;
            background: var(--accent);
            color: var(--accent-ink);
            border: none;
            border-radius: 8px;
            font-family: inherit;
            font-weight: 700;
            font-size: 0.76rem;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 5px;
            white-space: nowrap;
            transition: background 0.2s ease, transform 0.15s ease;
        }

        .add-to-cart-btn:hover:not(:disabled) {
            background: var(--accent-hover);
            transform: translateY(-1px);
        }

        .add-to-cart-btn.added {
            background: #4ade80;
            color: #0e1410;
        }

        .add-to-cart-btn:disabled {
            opacity: 0.7;
            cursor: not-allowed;
        }

        .empty-state {
            text-align: center;
            padding: clamp(2.5rem, 6vw, 3.5rem) 1.5rem;
            background: var(--bg-card);
            border: 1px dashed var(--border-strong);
            border-radius: 18px;
        }

        .empty-icon {
            width: 66px;
            height: 66px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 1rem;
            border-radius: 18px;
            background: var(--accent-soft);
            border: 1px solid var(--border-strong);
            color: var(--accent);
            font-size: 1.5rem;
        }

        .empty-state h3 {
            font-size: 1.2rem;
            font-weight: 800;
            margin-bottom: 8px;
        }

        .empty-state p {
            color: var(--text-secondary);
            font-size: 0.84rem;
            line-height: 1.65;
        }

        .no-results {
            display: none;
            text-align: center;
            padding: 2rem 1.25rem;
            background: var(--bg-card);
            border: 1px solid var(--border-subtle);
            border-radius: 16px;
            color: var(--text-secondary);
            margin-top: 1rem;
        }

        .store-not-found {
            max-width: 600px;
            margin: 3rem auto;
        }

        .store-footer {
            text-align: center;
            padding-top: 2rem;
            color: var(--text-muted);
            font-size: 0.7rem;
            letter-spacing: 0.08em;
        }

        @media (max-width: 650px) {
            .menu-container {
                width: 94%;
                padding: 0.9rem 0 2rem;
            }

            .back-link {
                font-size: 0.75rem;
                padding: 5px 10px;
                margin-bottom: 0.8rem;
            }

            .store-hero {
                padding: 1.1rem 1rem;
                border-radius: 15px;
                margin-bottom: 0.9rem;
            }

            .store-hero h1 {
                font-size: 1.42rem;
            }

            .store-info {
                font-size: 0.74rem;
                gap: 6px 12px;
                margin-top: 0.45rem;
            }

            .store-description {
                font-size: 0.76rem;
                margin-top: 0.45rem;
                display: -webkit-box;
                -webkit-line-clamp: 2;
                -webkit-box-orient: vertical;
                overflow: hidden;
            }

            .menu-stats {
                grid-template-columns: repeat(2, 1fr);
                gap: 8px;
                margin-bottom: 1rem;
            }

            .stat-card {
                padding: 10px 12px;
                border-radius: 12px;
            }

            .menu-heading {
                align-items: stretch;
                gap: 8px;
                margin-bottom: 0.8rem;
            }

            .search-wrapper {
                max-width: 100%;
            }

            .search-wrapper input {
                height: 37px;
                font-size: 0.8rem;
            }

            .category-filters {
                flex-wrap: nowrap;
                overflow-x: auto;
                scrollbar-width: none;
                -ms-overflow-style: none;
                padding-bottom: 2px;
                margin-bottom: 0.9rem;
            }

            .category-filters::-webkit-scrollbar {
                display: none;
            }

            .menu-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 10px;
            }

            .menu-image-wrapper {
                height: 112px;
            }

            .menu-content {
                padding: 10px;
            }

            .menu-name {
                font-size: 0.84rem;
            }

            .menu-desc {
                font-size: 0.68rem;
                min-height: 24px;
                margin-bottom: 8px;
                -webkit-line-clamp: 1;
            }

            .menu-price {
                font-size: 0.88rem;
            }

            .qty-input {
                width: 38px;
                height: 31px;
                font-size: 0.74rem;
            }

            .add-to-cart-btn {
                height: 31px;
                padding: 0 7px;
                font-size: 0.7rem;
            }

            .cart-button {
                bottom: calc(14px + env(safe-area-inset-bottom));
                right: 14px;
                padding: 10px 15px;
                font-size: 0.78rem;
            }

            .cart-toast {
                bottom: calc(64px + env(safe-area-inset-bottom));
                right: 14px;
                font-size: 0.74rem;
            }
        }

        @media (max-width: 360px) {
            .menu-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>

<?php include '../includes/navbar.php'; ?>

<?php
$cart_count = isset($_SESSION['cart']) ? array_sum(array_column($_SESSION['cart'], 'quantity')) : 0;
?>
<a href="cart.php" class="cart-button" id="cartButton">
    <i class="fa-solid fa-cart-shopping"></i>
    Aking Cart
    <span class="cart-count" id="cartCount" style="<?= $cart_count > 0 ? '' : 'display:none;' ?>"><?= (int)$cart_count ?></span>
</a>

<div class="cart-toast" id="cartToast" role="status" aria-live="polite">
    <i class="fa-solid fa-circle-check"></i>
    <span id="cartToastText">Added to cart</span>
</div>

<main class="menu-container">

    <a href="index.php" class="back-link">
        <i class="fa-solid fa-arrow-left"></i>
        Back to All Stores
    </a>

    <?php if ($store_not_found): ?>

        <div class="empty-state store-not-found">
            <div class="empty-icon">
                <i class="fa-solid fa-store-slash"></i>
            </div>

            <h3>Store Not Found</h3>

            <p>
                This store does not exist or is no longer active.
                Please choose another active store.
            </p>
        </div>

    <?php else: ?>

        <section class="store-hero">
            <div class="hero-content">
                <div class="hero-label">
                    <i class="fa-solid fa-shop"></i>
                    HABHAB FRANCHISE MENU
                </div>

                <h1>
                    <?php echo htmlspecialchars($store['name']); ?><br>
                    <span>EXPLORE OUR MENU.</span>
                </h1>

                <div class="store-info">
                    <span>
                        <i class="fa-solid fa-location-dot"></i>
                        <?php echo htmlspecialchars($store['address'] ?? 'Location not provided'); ?>
                    </span>
                    <span>
                        <i class="fa-solid fa-circle-check"></i>
                        Active Store
                    </span>
                </div>

                <?php if (!empty($store['description'])): ?>
                    <p class="store-description">
                        <?php echo htmlspecialchars($store['description']); ?>
                    </p>
                <?php endif; ?>
            </div>
        </section>

        <div class="menu-stats">
            <div class="stat-card">
                <i class="fa-solid fa-utensils"></i>
                <strong><?php echo $total_items; ?></strong>
                <span>AVAILABLE FOOD ITEMS</span>
            </div>
            <div class="stat-card">
                <i class="fa-solid fa-layer-group"></i>
                <strong><?php echo count($categories); ?></strong>
                <span>MENU CATEGORIES</span>
            </div>
        </div>

        <section>
            <div class="menu-heading">
                <div>
                    <div class="section-label">FRESH FROM OUR STORE</div>
                    <h2>Our Food Menu</h2>
                    <p>Discover what's available at this location.</p>
                </div>

                <?php if (!empty($menu_items)): ?>
                    <div class="search-wrapper">
                        <i class="fa-solid fa-magnifying-glass"></i>
                        <input
                            type="search"
                            id="menuSearch"
                            placeholder="Search food or category..."
                            autocomplete="off"
                        >
                    </div>
                <?php endif; ?>
            </div>

            <?php if (empty($menu_items)): ?>
                <div class="empty-state">
                    <div class="empty-icon">
                        <i class="fa-solid fa-utensils"></i>
                    </div>
                    <h3>No Menu Items Available</h3>
                    <p>
                        This store has not added any available food items yet.<br>
                        Please check back later.
                    </p>
                </div>
            <?php else: ?>
                <div class="category-filters">
                    <button class="category-btn active" data-category="all">
                        All Items
                    </button>
                    <?php foreach ($categories as $category): ?>
                        <button
                            class="category-btn"
                            data-category="<?php echo htmlspecialchars($category, ENT_QUOTES, 'UTF-8'); ?>"
                        >
                            <?php echo htmlspecialchars($category); ?>
                        </button>
                    <?php endforeach; ?>
                </div>

                <div class="menu-grid" id="menuGrid">
                    <?php foreach ($menu_items as $item): ?>
                        <?php
                            $category = $item['category_name'] ?: 'Other Items';
                            $image_name = (string)($item['image'] ?? '');
                            $resolved_image = $find_image_path($image_name);
                            $has_image = ($resolved_image !== null);
                        ?>
                        <article
                            class="menu-card"
                            data-name="<?php echo htmlspecialchars(strtolower($item['name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                            data-category="<?php echo htmlspecialchars($category, ENT_QUOTES, 'UTF-8'); ?>"
                        >
                            <div class="menu-image-wrapper">
                                <?php if ($has_image): ?>
                                    <img
                                        src="<?php echo htmlspecialchars($get_image_url($image_name), ENT_QUOTES, 'UTF-8'); ?>"
                                        class="menu-image"
                                        alt="<?php echo htmlspecialchars($item['name']); ?>"
                                        loading="lazy"
                                    >
                                <?php else: ?>
                                    <div class="image-placeholder">
                                        <i class="fa-solid fa-utensils"></i>
                                    </div>
                                <?php endif; ?>
                                <span class="category-badge">
                                    <?php echo htmlspecialchars($category); ?>
                                </span>
                            </div>

                            <div class="menu-content">
                                <h3 class="menu-name">
                                    <?php echo htmlspecialchars($item['name']); ?>
                                </h3>
                                <p class="menu-desc">
                                    <?php
                                        echo !empty($item['description'])
                                            ? htmlspecialchars($item['description'])
                                            : 'Enjoy this delicious item from our store.';
                                    ?>
                                </p>

                                <div class="menu-card-bottom">
                                    <div class="price-row">
                                        <div class="menu-price">
                                            <small>PRICE</small>
                                            ₱<?php echo number_format((float)$item['price'], 2); ?>
                                        </div>
                                    </div>

                                    <form method="POST" action="add_to_cart.php" class="add-to-cart-form" data-item-name="<?php echo htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <input type="hidden" name="item_id" value="<?= (int)$item['id'] ?>">
                                        <input type="hidden" name="price" value="<?= htmlspecialchars($item['price'], ENT_QUOTES, 'UTF-8') ?>">
                                        <input type="hidden" name="franchise_id" value="<?= (int)$franchise_id ?>">
                                        <input type="number" name="quantity" value="1" min="1" class="qty-input">
                                        <button type="submit" class="add-to-cart-btn">
                                            <i class="fa-solid fa-cart-plus"></i> Add
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>

                <div class="no-results" id="noResults">
                    <i class="fa-solid fa-magnifying-glass" style="font-size:1.5rem;margin-bottom:10px;color:var(--accent);"></i>
                    <p>No matching food items found.</p>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <footer class="store-footer">
        © <?php echo date('Y'); ?> HABHAB. ALL RIGHTS RESERVED.
    </footer>
</main>

<script>
    const searchInput = document.getElementById('menuSearch');
    const categoryButtons = document.querySelectorAll('.category-btn');
    const menuCards = document.querySelectorAll('.menu-card');
    const noResults = document.getElementById('noResults');

    let selectedCategory = 'all';

    function filterMenu() {
        const searchValue = searchInput
            ? searchInput.value.toLowerCase().trim()
            : '';

        let visibleCount = 0;

        menuCards.forEach(function(card) {
            const name = card.dataset.name || '';
            const category = card.dataset.category || '';

            const matchesSearch =
                name.includes(searchValue) ||
                category.toLowerCase().includes(searchValue);

            const matchesCategory =
                selectedCategory === 'all' ||
                category === selectedCategory;

            const visible = matchesSearch && matchesCategory;
            card.style.display = visible ? '' : 'none';

            if (visible) visibleCount++;
        });

        if (noResults) {
            noResults.style.display = visibleCount === 0 ? 'block' : 'none';
        }
    }

    if (searchInput) {
        searchInput.addEventListener('input', filterMenu);
    }

    categoryButtons.forEach(function(button) {
        button.addEventListener('click', function() {
            categoryButtons.forEach(function(btn) {
                btn.classList.remove('active');
            });
            this.classList.add('active');
            selectedCategory = this.dataset.category;
            filterMenu();
        });
    });

    const cartButton = document.getElementById('cartButton');
    const cartCountEl = document.getElementById('cartCount');
    const cartToast = document.getElementById('cartToast');
    const cartToastText = document.getElementById('cartToastText');
    let toastTimer = null;

    function showCartToast(message, isError = false) {
        if (!cartToast || !cartToastText) return;
        cartToastText.textContent = message;
        cartToast.classList.toggle('error', isError);
        cartToast.classList.add('show');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(function() {
            cartToast.classList.remove('show');
        }, 2200);
    }

    function updateCartBadge(newCount) {
        if (!cartCountEl) return;
        const countNum = parseInt(newCount, 10);
        if (!Number.isNaN(countNum) && countNum >= 0) {
            cartCountEl.textContent = countNum;
            cartCountEl.style.display = countNum > 0 ? '' : 'none';
        }
        if (cartButton) {
            cartButton.classList.add('pulse');
            setTimeout(function() {
                cartButton.classList.remove('pulse');
            }, 220);
        }
    }

    document.querySelectorAll('.add-to-cart-form').forEach(function(form) {
        form.addEventListener('submit', async function(e) {
            e.preventDefault();

            const btn = form.querySelector('.add-to-cart-btn');
            const qtyInput = form.querySelector('.qty-input');
            const qty = Math.max(1, parseInt(qtyInput ? qtyInput.value : '1', 10) || 1);
            if (qtyInput) qtyInput.value = qty;

            const itemName = form.dataset.itemName || 'Item';
            const originalHtml = btn ? btn.innerHTML : '';

            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Adding';
            }

            try {
                const formData = new FormData(form);
                formData.set('quantity', String(qty));
                formData.set('ajax', '1');

                const response = await fetch(form.action, {
                    method: 'POST',
                    body: formData,
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json, text/plain, */*'
                    }
                });

                const rawText = await response.text();
                let data = null;
                try {
                    data = JSON.parse(rawText);
                } catch (_) {
                    data = null;
                }

                if (!response.ok || (data && data.ok === false)) {
                    throw new Error((data && data.message) || 'Hindi naidagdag sa cart.');
                }

                if (data && typeof data.cart_count !== 'undefined') {
                    updateCartBadge(data.cart_count);
                } else {
                    const currentCount = parseInt(cartCountEl ? cartCountEl.textContent : '0', 10) || 0;
                    updateCartBadge(currentCount + qty);
                }

                showCartToast(`Naidagdag ang ${qty}x ${itemName} sa Aking Cart`);

                if (btn) {
                    btn.classList.add('added');
                    btn.innerHTML = '<i class="fa-solid fa-check"></i> Added';
                    setTimeout(function() {
                        btn.classList.remove('added');
                        btn.innerHTML = originalHtml;
                        btn.disabled = false;
                    }, 900);
                }
            } catch (err) {
                showCartToast(err.message || 'May error sa pagdagdag sa cart.', true);
                if (btn) {
                    btn.innerHTML = originalHtml;
                    btn.disabled = false;
                }
            }
        });
    });
</script>

</body>
</html>
<?php
ob_end_flush();
?>
