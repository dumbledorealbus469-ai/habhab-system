<?php
ob_start();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once '../includes/helpers.php';
require_once '../config/db_connect.php';

require_login();
require_role(['franchisee']);
$csrfToken = csrf_token();

$stmt = $pdo->prepare("
    SELECT * FROM franchises
    WHERE owner_id = ?
    LIMIT 1
");
$stmt->execute([$_SESSION['user_id']]);
$franchise = $stmt->fetch();

if (!$franchise) {
    header("Location: application.php");
    exit;
}

// Primary upload directory
$primary_upload_dir = __DIR__ . '/../uploads/menu/';
$primary_upload_url = '../uploads/menu/';

// Fallback writable directory (e.g., /tmp on Render)
$tmp_base = rtrim(sys_get_temp_dir(), '/\\') . '/habhab_uploads/menu/';

$active_upload_dir = $primary_upload_dir;
$using_tmp_dir = false;

if (!is_dir($primary_upload_dir)) {
    @mkdir($primary_upload_dir, 0777, true);
}
if (is_dir($primary_upload_dir) && !is_writable($primary_upload_dir)) {
    @chmod($primary_upload_dir, 0777);
}

if (!is_dir($primary_upload_dir) || !is_writable($primary_upload_dir)) {
    if (!is_dir($tmp_base)) {
        @mkdir($tmp_base, 0777, true);
    }
    if (is_dir($tmp_base) && !is_writable($tmp_base)) {
        @chmod($tmp_base, 0777);
    }
    if (is_dir($tmp_base) && is_writable($tmp_base)) {
        $active_upload_dir = $tmp_base;
        $using_tmp_dir = true;
    }
}

// Helper to resolve image path across primary and fallback directories
$find_image_path = function (?string $filename) use ($primary_upload_dir, $tmp_base): ?string {
    if (empty($filename)) {
        return null;
    }
    if (preg_match('#^data:image/(?:jpeg|png|gif|webp);base64,#i', $filename)) {
        return $filename;
    }
    $clean = basename($filename);
    if ($clean === '') {
        return null;
    }
    $p1 = $primary_upload_dir . $clean;
    if (is_file($p1)) {
        return $p1;
    }
    $p2 = $tmp_base . $clean;
    if (is_file($p2)) {
        return $p2;
    }
    return null;
};

// Helper to build image src URL
$get_image_url = function (string $filename) use ($primary_upload_dir, $primary_upload_url): string {
    if (preg_match('#^data:image/(?:jpeg|png|gif|webp);base64,#i', $filename)) {
        return $filename;
    }
    $clean = basename($filename);
    if (is_file($primary_upload_dir . $clean)) {
        return $primary_upload_url . rawurlencode($clean);
    }
    return 'my_menu.php?serve_img=' . rawurlencode($clean);
};

// Serve image if stored in fallback temp folder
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

$error = '';
$success = '';

$stmt = $pdo->prepare("
    SELECT * FROM categories
    WHERE franchise_id = ?
    ORDER BY name
");
$stmt->execute([$franchise['id']]);
$categories = $stmt->fetchAll();

// DELETE FOOD
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_item') {
    if (!csrf_token_is_valid($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        exit('Invalid request token. Refresh the page and try again.');
    }

    $delete_id = (int) ($_POST['item_id'] ?? 0);
    $stmt = $pdo->prepare("SELECT image FROM menu WHERE id = ? AND franchise_id = ?");
    $stmt->execute([$delete_id, $franchise['id']]);
    $item = $stmt->fetch();

    if ($item) {
        $stmt = $pdo->prepare("DELETE FROM menu WHERE id = ? AND franchise_id = ?");
        $stmt->execute([$delete_id, $franchise['id']]);
        $existing_path = !empty($item['image']) ? $find_image_path($item['image']) : null;
        if ($existing_path && is_file($existing_path)) {
            @unlink($existing_path);
        }
    }

    header("Location: my_menu.php");
    exit;
}
// EDIT FOOD
$edit_item = null;

if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare("
        SELECT * FROM menu
        WHERE id = ? AND franchise_id = ?
        LIMIT 1
    ");
    $stmt->execute([(int)$_GET['edit'], $franchise['id']]);
    $edit_item = $stmt->fetch();
}

// ADD / UPDATE FOOD
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_token_is_valid($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        exit('Invalid request token. Refresh the page and try again.');
    }
    $name = trim($_POST['name'] ?? '');
    $category_id = trim($_POST['category_id'] ?? '');
    $price = trim($_POST['price'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $available = isset($_POST['available']) ? 1 : 0;
    $item_id = trim($_POST['item_id'] ?? '');
    $image_name = '';
    $image_data_uri = '';
    $new_upload = false;
    $saved_path = '';

    $valid_category_ids = array_map('intval', array_column($categories, 'id'));

    if ($name === '' || $price === '') {
        $error = "Punan ang pangalan at presyo ng pagkain.";
    } elseif (!is_numeric($price) || (float)$price < 0) {
        $error = "Maglagay ng valid na presyo.";
    } elseif ($category_id !== '' && !in_array((int)$category_id, $valid_category_ids, true)) {
        $error = "Invalid na kategorya.";
    } else {
        try {
            if (
                isset($_FILES['image']) &&
                $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE
            ) {
                $upload_err = $_FILES['image']['error'];

                if ($upload_err !== UPLOAD_ERR_OK) {
                    $upload_messages = [
                        UPLOAD_ERR_INI_SIZE   => "Lumampas ang larawan sa server upload limit.",
                        UPLOAD_ERR_FORM_SIZE  => "Lumampas ang larawan sa form size limit.",
                        UPLOAD_ERR_PARTIAL    => "Hindi natapos ang pag-upload ng larawan. Subukan ulit.",
                        UPLOAD_ERR_NO_TMP_DIR => "Walang temporary folder sa server.",
                        UPLOAD_ERR_CANT_WRITE => "Hindi maisulat ang larawan sa disk ng server.",
                        UPLOAD_ERR_EXTENSION  => "Pinigilan ng PHP extension ang pag-upload.",
                    ];
                    throw new Exception($upload_messages[$upload_err] ?? "May problema sa pag-upload ng larawan.");
                }

                if ($_FILES['image']['size'] > 5 * 1024 * 1024) {
                    throw new Exception("Maximum file size ay 5MB lamang.");
                }

                $allowed = [
                    'image/jpeg' => 'jpg',
                    'image/png'  => 'png',
                    'image/gif'  => 'gif',
                    'image/webp' => 'webp',
                ];

                $mime = '';
                if (function_exists('finfo_open')) {
                    $fileInfo = finfo_open(FILEINFO_MIME_TYPE);
                    if ($fileInfo) {
                        $mime = finfo_file($fileInfo, $_FILES['image']['tmp_name']) ?: '';
                        finfo_close($fileInfo);
                    }
                }
                if ($mime === '' && function_exists('mime_content_type')) {
                    $mime = mime_content_type($_FILES['image']['tmp_name']) ?: '';
                }

                if (!isset($allowed[$mime])) {
                    throw new Exception("JPG, PNG, GIF, at WebP images lamang.");
                }

                $imageBytes = file_get_contents($_FILES['image']['tmp_name']);
                if ($imageBytes === false || $imageBytes === '') {
                    throw new Exception("Hindi mabasa ang uploaded image. Subukan ulit.");
                }

                $imageColumn = $pdo->query("SHOW COLUMNS FROM `menu` LIKE 'image'")->fetch(PDO::FETCH_ASSOC);
                if (!$imageColumn) {
                    throw new Exception("Walang image column sa menu table.");
                }
                if (strtolower((string)($imageColumn['Type'] ?? '')) !== 'longtext') {
                    $pdo->exec("ALTER TABLE `menu` MODIFY COLUMN `image` LONGTEXT NULL");
                }

                $image_data_uri = 'data:' . $mime . ';base64,' . base64_encode($imageBytes);
                $image_name = 'database-image';

                $new_upload = true;
            }

            $cat_val = ($category_id !== '') ? (int)$category_id : null;
            $price_val = number_format((float)$price, 2, '.', '');
            $img_val = $new_upload ? $image_data_uri : null;

            if ($item_id !== '') {
                $item_id_int = (int)$item_id;

                $stmt = $pdo->prepare("
                    SELECT id, image FROM menu
                    WHERE id = ? AND franchise_id = ?
                    LIMIT 1
                ");
                $stmt->execute([$item_id_int, $franchise['id']]);
                $oldItem = $stmt->fetch();

                if (!$oldItem) {
                    throw new Exception("Hindi makita ang pagkain na ie-edit.");
                }

                if (!$new_upload) {
                    $img_val = $oldItem['image'] ?? null;
                }

                $stmt = $pdo->prepare("
                    UPDATE menu SET
                        name = ?,
                        category_id = ?,
                        price = ?,
                        description = ?,
                        image = ?,
                        available = ?
                    WHERE id = ? AND franchise_id = ?
                ");

                $stmt->execute([
                    $name,
                    $cat_val,
                    $price_val,
                    $description,
                    $img_val,
                    $available,
                    $item_id_int,
                    $franchise['id'],
                ]);

                $old_img = !empty($oldItem['image']) && strpos((string)$oldItem['image'], 'data:image/') !== 0
                    ? basename((string)$oldItem['image'])
                    : '';
                if ($new_upload && $old_img !== '') {
                    $old_file = $find_image_path($old_img);
                    if ($old_file && is_file($old_file)) {
                        @unlink($old_file);
                    }
                }

                header("Location: my_menu.php?saved=updated");
                exit;
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO menu
                    (franchise_id, category_id, name, description, image, price, available)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");

                $stmt->execute([
                    $franchise['id'],
                    $cat_val,
                    $name,
                    $description,
                    $img_val,
                    $price_val,
                    $available,
                ]);

                header("Location: my_menu.php?saved=added");
                exit;
            }
        } catch (PDOException $e) {
            error_log("HABHAB my_menu PDO error: " . $e->getMessage());
            $error = "Database error: Hindi na-save ang pagkain.";

        } catch (Throwable $e) {
            error_log("HABHAB my_menu error: " . $e->getMessage());
            $error = $e->getMessage();

        }
    }
}

// Keep user inputs on failed POST when adding a new item
$form_name = ($_SERVER['REQUEST_METHOD'] === 'POST' && !$edit_item)
    ? ($_POST['name'] ?? '')
    : ($edit_item['name'] ?? '');

$form_category = ($_SERVER['REQUEST_METHOD'] === 'POST' && !$edit_item)
    ? ($_POST['category_id'] ?? '')
    : ($edit_item['category_id'] ?? '');

$form_price = ($_SERVER['REQUEST_METHOD'] === 'POST' && !$edit_item)
    ? ($_POST['price'] ?? '')
    : ($edit_item['price'] ?? '');

$form_description = ($_SERVER['REQUEST_METHOD'] === 'POST' && !$edit_item)
    ? ($_POST['description'] ?? '')
    : ($edit_item['description'] ?? '');

$form_available = ($_SERVER['REQUEST_METHOD'] === 'POST')
    ? isset($_POST['available'])
    : (!$edit_item || !empty($edit_item['available']));

// SUCCESS MESSAGE
if (isset($_GET['saved'])) {
    if ($_GET['saved'] === 'added') {
        $success = "Matagumpay na naidagdag ang pagkain!";
    } elseif ($_GET['saved'] === 'updated') {
        $success = "Matagumpay na na-update ang pagkain!";
    }
}

// MENU ITEMS
$stmt = $pdo->prepare("
    SELECT m.*, c.name AS category_name
    FROM menu m
    LEFT JOIN categories c ON m.category_id = c.id
    WHERE m.franchise_id = ?
    ORDER BY c.name, m.name
");
$stmt->execute([$franchise['id']]);
$menu_items = $stmt->fetchAll();

$totalItems = count($menu_items);
$availableItems = 0;
$totalCategories = count($categories);

foreach ($menu_items as $item) {
    if (!empty($item['available'])) {
        $availableItems++;
    }
}

$unavailableItems = $totalItems - $availableItems;
?>
<!DOCTYPE html>
<html lang="tl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<meta name="theme-color" content="#0e0e0e">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">

<title>Aking Menu | HABHAB</title>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<style>
*, *::before, *::after {
    box-sizing: border-box;
    -webkit-tap-highlight-color: transparent;
}

:root {
    --bg-main: #0e0e0e;
    --bg-card: #151515;
    --bg-card-hover: #1b1b1c;
    --bg-elevated: #1f1f21;
    --border-subtle: rgba(255, 255, 255, 0.09);
    --border-strong: rgba(216, 190, 138, 0.36);
    --text-primary: #f5f5f4;
    --text-secondary: #a1a1aa;
    --text-muted: #71717a;
    --accent: #d8be8a;
    --accent-hover: #e5cf9f;
    --accent-ink: #121212;
    --accent-soft: rgba(216, 190, 138, 0.12);
    --success: #4ade80;
    --success-bg: rgba(74, 222, 128, 0.14);
    --success-border: rgba(74, 222, 128, 0.35);
    --danger: #f87171;
    --danger-bg: rgba(239, 68, 68, 0.14);
    --danger-border: rgba(239, 68, 68, 0.35);
    --warning: #fbbf24;
    --warning-bg: rgba(251, 191, 36, 0.12);
    --warning-border: rgba(251, 191, 36, 0.35);
}

body {
    margin: 0;
    padding: 0 0 env(safe-area-inset-bottom);
    background:
        radial-gradient(circle at 15% 10%, rgba(216, 190, 138, 0.08), transparent 36%),
        radial-gradient(circle at 88% 22%, rgba(216, 190, 138, 0.04), transparent 34%),
        var(--bg-main);
    color: var(--text-primary);
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
    line-height: 1.5;
    min-height: 100dvh;
    overflow-x: clip;
}

a, button, input, select, textarea {
    touch-action: manipulation;
}

a:focus-visible,
button:focus-visible,
input:focus-visible,
select:focus-visible,
textarea:focus-visible {
    outline: 2px solid var(--accent);
    outline-offset: 2px;
}

.page-container {
    width: min(92%, 1250px);
    margin: 0 auto;
    padding: clamp(1.35rem, 3.5vw, 2.4rem) 0 clamp(2.5rem, 5vw, 3.75rem);
}

.page-header {
    position: relative;
    overflow: hidden;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 18px;
    margin-bottom: clamp(1.35rem, 3vw, 2rem);
    padding: clamp(1.3rem, 3vw, 2rem);
    background:
        linear-gradient(135deg, rgba(255, 255, 255, 0.04) 0%, rgba(216, 190, 138, 0.045) 100%),
        var(--bg-card);
    border: 1px solid var(--border-subtle);
    border-radius: 20px;
    box-shadow: 0 20px 50px rgba(0, 0, 0, 0.42);
}

.page-header::before {
    content: "";
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 1px;
    background: linear-gradient(90deg, transparent, rgba(216, 190, 138, 0.45), transparent);
    pointer-events: none;
}

.eyebrow {
    display: inline-flex;
    align-items: center;
    color: var(--accent);
    text-transform: uppercase;
    letter-spacing: 0.12em;
    font-size: 0.66rem;
    font-weight: 700;
    padding: 4px 10px;
    border-radius: 999px;
    background: var(--accent-soft);
    border: 1px solid var(--border-strong);
    margin-bottom: 0.7rem;
}

.page-header h1 {
    font-size: clamp(1.5rem, 3.6vw, 2.2rem);
    margin: 0;
    font-weight: 800;
    letter-spacing: -0.025em;
    line-height: 1.15;
    color: var(--text-primary);
    display: inline-flex;
    align-items: center;
    gap: 10px;
}

.page-header p {
    color: var(--text-secondary);
    margin: 0.45rem 0 0;
    font-size: clamp(0.84rem, 1.35vw, 0.92rem);
    max-width: 58ch;
}

.header-link {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 42px;
    text-decoration: none;
    background: var(--bg-elevated);
    border: 1px solid var(--border-strong);
    color: var(--accent);
    padding: 10px 16px;
    border-radius: 11px;
    font-size: 0.82rem;
    font-weight: 700;
    transition: background 0.2s ease, color 0.2s ease, transform 0.15s ease;
}

.header-link:hover {
    background: var(--accent);
    color: var(--accent-ink);
    transform: translateY(-1px);
}

.stats-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 14px;
    margin-bottom: clamp(1.35rem, 3vw, 2rem);
}

.stat-card {
    background: linear-gradient(180deg, rgba(255, 255, 255, 0.02) 0%, rgba(255, 255, 255, 0) 100%), var(--bg-card);
    border: 1px solid var(--border-subtle);
    padding: clamp(1.15rem, 2.4vw, 1.45rem);
    border-radius: 18px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    box-shadow: 0 16px 36px rgba(0, 0, 0, 0.32);
    transition: transform 0.22s ease, border-color 0.22s ease, background 0.22s ease;
}

.stat-card:hover {
    transform: translateY(-3px);
    border-color: var(--border-strong);
    background: var(--bg-card-hover);
}

.stat-card span {
    display: block;
    color: var(--text-secondary);
    font-size: 0.78rem;
    font-weight: 600;
    margin-bottom: 4px;
}

.stat-card strong {
    font-size: clamp(1.45rem, 2.6vw, 1.85rem);
    font-weight: 800;
    color: var(--accent);
    line-height: 1.1;
    font-variant-numeric: tabular-nums;
}

.stat-icon {
    width: 44px;
    height: 44px;
    background: var(--accent-soft);
    border: 1px solid var(--border-strong);
    color: var(--accent);
    border-radius: 12px;
    display: grid;
    place-items: center;
    font-size: 1.05rem;
    flex-shrink: 0;
}

.card {
    background: linear-gradient(180deg, rgba(255, 255, 255, 0.018) 0%, rgba(255, 255, 255, 0) 100%), var(--bg-card);
    border: 1px solid var(--border-subtle);
    border-radius: 18px;
    padding: clamp(1.2rem, 2.8vw, 1.75rem);
    margin-bottom: 1.35rem;
    box-shadow: 0 16px 36px rgba(0, 0, 0, 0.32);
}

.card-heading {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 1.25rem;
    padding-bottom: 0.85rem;
    border-bottom: 1px solid var(--border-subtle);
}

.card-heading .heading-icon {
    width: 40px;
    height: 40px;
    display: grid;
    place-items: center;
    background: var(--accent-soft);
    border: 1px solid var(--border-strong);
    border-radius: 11px;
    color: var(--accent);
    font-size: 0.96rem;
    flex-shrink: 0;
}

.card-heading h2 {
    font-size: 1.02rem;
    font-weight: 800;
    letter-spacing: -0.015em;
    color: var(--text-primary);
    margin: 0;
}

.card-heading p {
    color: var(--text-secondary);
    font-size: 0.78rem;
    margin: 2px 0 0;
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px;
}

.form-group {
    min-width: 0;
}

.form-group label {
    display: block;
    font-size: 0.72rem;
    color: var(--text-primary);
    font-weight: 700;
    letter-spacing: 0.05em;
    margin-bottom: 7px;
}

.form-group input[type="text"],
.form-group input[type="number"],
.form-group select,
.form-group textarea {
    width: 100%;
    padding: 11px 13px;
    background: var(--bg-elevated);
    color: var(--text-primary);
    border: 1px solid var(--border-subtle);
    border-radius: 10px;
    outline: none;
    font-family: inherit;
    font-size: 0.88rem;
    transition: border-color 0.2s ease, box-shadow 0.2s ease;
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

.form-group select option {
    background: var(--bg-elevated);
    color: var(--text-primary);
}

.form-group textarea {
    resize: vertical;
    min-height: 98px;
}

.upload-box {
    border: 1px dashed var(--border-strong);
    background: rgba(14, 14, 14, 0.65);
    padding: 15px;
    border-radius: 12px;
    text-align: center;
    color: var(--text-secondary);
}

.upload-box i {
    font-size: 1.35rem;
    color: var(--accent);
    margin-bottom: 6px;
}

.upload-box input[type="file"] {
    width: 100%;
    max-width: 100%;
    margin-top: 8px;
    font-size: 0.76rem;
    border: none;
    background: transparent;
    color: var(--text-secondary);
}

.upload-box small {
    color: var(--text-muted);
    font-size: 0.7rem;
    display: block;
    margin-top: 6px;
}

.current-image {
    width: 108px;
    height: 84px;
    object-fit: cover;
    border-radius: 10px;
    margin-top: 10px;
    border: 1px solid var(--border-strong);
}

.checkbox-group {
    display: flex;
    align-items: center;
    gap: 10px;
    margin: 1.2rem 0;
    padding: 10px 12px;
    border-radius: 11px;
    background: rgba(255, 255, 255, 0.02);
    border: 1px solid var(--border-subtle);
    color: var(--text-primary);
    font-size: 0.85rem;
    font-weight: 500;
}

.checkbox-group input {
    accent-color: var(--accent);
    width: 18px;
    height: 18px;
    cursor: pointer;
    flex-shrink: 0;
}

.checkbox-group label {
    cursor: pointer;
}

.form-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
}

.btn-primary,
.btn-cancel {
    min-height: 42px;
    padding: 10px 18px;
    border-radius: 10px;
    font-weight: 700;
    font-size: 0.84rem;
    cursor: pointer;
    text-decoration: none;
    border: 1px solid transparent;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    transition: background 0.2s ease, color 0.2s ease, transform 0.15s ease;
}

.btn-primary {
    background: var(--accent);
    color: var(--accent-ink);
}

.btn-primary:hover {
    background: var(--accent-hover);
    transform: translateY(-1px);
}

.btn-cancel {
    background: var(--bg-elevated);
    color: var(--text-primary);
    border-color: var(--border-subtle);
}

.btn-cancel:hover {
    background: var(--bg-card-hover);
    border-color: var(--border-strong);
}

.error-box,
.success-box,
.warning-box {
    padding: 12px 15px;
    border-radius: 12px;
    margin-bottom: 1.15rem;
    font-size: 0.83rem;
    font-weight: 600;
    display: flex;
    align-items: flex-start;
    gap: 9px;
}

.error-box i,
.success-box i,
.warning-box i {
    margin-top: 2px;
    flex-shrink: 0;
}

.error-box {
    background: var(--danger-bg);
    color: var(--danger);
    border: 1px solid var(--danger-border);
}

.success-box {
    background: var(--success-bg);
    color: var(--success);
    border: 1px solid var(--success-border);
}

.warning-box {
    background: var(--warning-bg);
    color: var(--warning);
    border: 1px solid var(--warning-border);
}

.warning-box a {
    color: var(--accent);
    font-weight: 700;
    text-decoration: underline;
}

.table-wrapper {
    overflow-x: auto;
    border-radius: 12px;
    border: 1px solid var(--border-subtle);
    -webkit-overflow-scrolling: touch;
}

table {
    width: 100%;
    min-width: 720px;
    border-collapse: collapse;
}

th {
    text-align: left;
    padding: 12px 14px;
    font-size: 0.68rem;
    font-weight: 700;
    color: var(--accent);
    text-transform: uppercase;
    letter-spacing: 0.08em;
    background: var(--bg-elevated);
    border-bottom: 1px solid var(--border-subtle);
}

td {
    padding: 13px 14px;
    border-bottom: 1px solid var(--border-subtle);
    font-size: 0.82rem;
    color: var(--text-secondary);
    vertical-align: middle;
}

tbody tr:last-child td {
    border-bottom: none;
}

tbody tr {
    transition: background 0.2s ease;
}

tbody tr:hover {
    background: var(--bg-card-hover);
}

.food-thumb,
.food-thumb-placeholder {
    width: 56px;
    height: 56px;
    border-radius: 10px;
    flex-shrink: 0;
}

.food-thumb {
    object-fit: cover;
    border: 1px solid var(--border-strong);
}

.food-thumb-placeholder {
    background: var(--accent-soft);
    border: 1px solid var(--border-strong);
    display: grid;
    place-items: center;
    font-size: 1.2rem;
    color: var(--accent);
}

.food-name {
    font-weight: 700;
    color: var(--text-primary);
    font-size: 0.88rem;
}

.food-description {
    display: block;
    color: var(--text-muted);
    font-size: 0.75rem;
    margin-top: 3px;
    max-width: 240px;
    line-height: 1.45;
}

.price-tag {
    color: var(--accent);
    font-weight: 800;
    font-size: 0.88rem;
    white-space: nowrap;
    font-variant-numeric: tabular-nums;
}

.status-available,
.status-unavailable {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 5px 10px;
    border-radius: 999px;
    font-size: 0.7rem;
    font-weight: 700;
    white-space: nowrap;
}

.status-available {
    background: var(--success-bg);
    color: var(--success);
    border: 1px solid var(--success-border);
}

.status-unavailable {
    background: rgba(255, 255, 255, 0.05);
    color: var(--text-secondary);
    border: 1px solid var(--border-subtle);
}

.action-links {
    display: inline-flex;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
}

.action-link {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    min-height: 32px;
    text-decoration: none;
    color: var(--accent);
    font-size: 0.78rem;
    font-weight: 700;
    transition: color 0.2s ease;
}

.action-link:hover {
    color: var(--accent-hover);
    text-decoration: underline;
}

.action-link.delete {
    color: var(--danger);
}

.action-link.delete:hover {
    color: #fca5a5;
}

.empty-state {
    text-align: center;
    padding: clamp(2rem, 5vw, 3rem) 1rem;
    color: var(--text-secondary);
    border: 1px dashed var(--border-strong);
    border-radius: 16px;
    background: rgba(14, 14, 14, 0.55);
}

.empty-state i {
    font-size: 2rem;
    color: var(--accent);
    margin-bottom: 12px;
    display: inline-block;
}

.empty-state h3 {
    color: var(--text-primary);
    font-size: 1.04rem;
    font-weight: 800;
    margin-bottom: 5px;
}

.empty-state p {
    font-size: 0.8rem;
    margin: 0;
}

.back-link {
    text-align: center;
    margin: 1.5rem 0 0;
}

.back-link a {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    min-height: 40px;
    color: var(--text-secondary);
    text-decoration: none;
    font-size: 0.83rem;
    font-weight: 600;
    padding: 8px 14px;
    border-radius: 10px;
    background: rgba(255, 255, 255, 0.04);
    border: 1px solid var(--border-subtle);
    transition: color 0.2s ease, background 0.2s ease, border-color 0.2s ease;
}

.back-link a:hover {
    color: var(--accent);
    background: var(--accent-soft);
    border-color: var(--border-strong);
}

@media (max-width: 750px) {
    .page-container {
        width: 94%;
        padding: 0.95rem 0 2.35rem;
    }

    .page-header {
        padding: 1.1rem 1.05rem;
        border-radius: 17px;
        gap: 12px;
        margin-bottom: 1.1rem;
    }

    .page-header h1 {
        font-size: 1.38rem;
    }

    .page-header p {
        font-size: 0.8rem;
        margin-top: 0.3rem;
    }

    .header-link {
        width: 100%;
    }

    .stats-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 8px;
        margin-bottom: 1.1rem;
    }

    .stat-card {
        flex-direction: column-reverse;
        align-items: flex-start;
        justify-content: space-between;
        padding: 0.8rem 0.75rem;
        border-radius: 14px;
        gap: 6px;
    }

    .stat-card span {
        font-size: 0.66rem;
        margin-bottom: 2px;
        line-height: 1.25;
    }

    .stat-card strong {
        font-size: 1.25rem;
    }

    .stat-icon {
        width: 32px;
        height: 32px;
        border-radius: 9px;
        font-size: 0.82rem;
    }

    .form-grid {
        grid-template-columns: 1fr;
        gap: 12px;
    }

    .card {
        padding: 1rem;
        border-radius: 16px;
        margin-bottom: 1.1rem;
    }

    .card-heading {
        margin-bottom: 1rem;
        padding-bottom: 0.75rem;
    }

    .form-actions .btn-primary,
    .form-actions .btn-cancel {
        flex: 1 1 auto;
    }

    table {
        min-width: 600px;
    }

    th, td {
        padding: 10px 10px;
        font-size: 0.78rem;
    }

    .food-thumb,
    .food-thumb-placeholder {
        width: 46px;
        height: 46px;
    }
}
</style>
</head>

<body>

<?php include '../includes/navbar.php'; ?>

<div class="page-container">

    <div class="page-header">
        <div>
            <div class="eyebrow">HABHAB / FRANCHISE MANAGEMENT</div>
            <h1>Aking Menu <i class="fa-solid fa-utensils" style="font-size:1.25rem;color:var(--accent);"></i></h1>
            <p>Pamahalaan ang iyong mga pagkain, presyo, kategorya, at availability.</p>
        </div>

        <a href="manage_categories.php" class="header-link">
            <i class="fa-solid fa-layer-group"></i>
            Mga Kategorya
            <i class="fa-solid fa-arrow-right"></i>
        </a>
    </div>

    <div class="stats-grid">
        <div class="stat-card">
            <div>
                <span>Kabuuang Pagkain</span>
                <strong><?= (int)$totalItems ?></strong>
            </div>
            <div class="stat-icon"><i class="fa-solid fa-burger"></i></div>
        </div>

        <div class="stat-card">
            <div>
                <span>Available Ngayon</span>
                <strong><?= (int)$availableItems ?></strong>
            </div>
            <div class="stat-icon"><i class="fa-solid fa-circle-check"></i></div>
        </div>

        <div class="stat-card">
            <div>
                <span>Mga Kategorya</span>
                <strong><?= (int)$totalCategories ?></strong>
            </div>
            <div class="stat-icon"><i class="fa-solid fa-layer-group"></i></div>
        </div>
    </div>

    <div class="card">

        <div class="card-heading">
            <div class="heading-icon">
                <i class="fa-solid <?= $edit_item ? 'fa-pen-to-square' : 'fa-plus' ?>"></i>
            </div>
            <div>
                <h2><?= $edit_item ? 'I-edit ang Pagkain' : 'Magdagdag ng Pagkain' ?></h2>
                <p><?= $edit_item ? 'I-update ang impormasyon ng iyong pagkain.' : 'Magdagdag ng bagong pagkain sa iyong menu.' ?></p>
            </div>
        </div>

        <?php if ($error !== ''): ?>
            <div class="error-box">
                <i class="fa-solid fa-circle-exclamation"></i>
                <span><?= htmlspecialchars($error) ?></span>
            </div>
        <?php endif; ?>

        <?php if ($success !== ''): ?>
            <div class="success-box">
                <i class="fa-solid fa-circle-check"></i>
                <span><?= htmlspecialchars($success) ?></span>
            </div>
        <?php endif; ?>

        <?php if (empty($categories)): ?>

            <div class="warning-box">
                <i class="fa-solid fa-triangle-exclamation"></i>
                <span>
                    Kailangan mo munang gumawa ng kategorya.
                    <a href="manage_categories.php">Gumawa ngayon</a>
                </span>
            </div>

        <?php else: ?>

        <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

            <?php if ($edit_item): ?>
                <input type="hidden" name="item_id" value="<?= (int)$edit_item['id'] ?>">
            <?php endif; ?>

            <div class="form-grid">

                <div class="form-group">
                    <label for="food-name">PANGALAN NG PAGKAIN *</label>
                    <input type="text" id="food-name" name="name"
                        placeholder="Hal. Signature Chicken Burger"
                        value="<?= htmlspecialchars($form_name) ?>" required>
                </div>

                <div class="form-group">
                    <label for="food-category">KATEGORYA</label>
                    <select id="food-category" name="category_id">
                        <option value="">Pumili ng Kategorya</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= (int)$cat['id'] ?>"
                                <?= ((string)$form_category === (string)$cat['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($cat['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="food-price">PRESYO (₱) *</label>
                    <input type="number" id="food-price" name="price" step="0.01" min="0"
                        placeholder="0.00"
                        value="<?= htmlspecialchars($form_price) ?>" required>
                </div>

                <div class="form-group">
                    <label for="food-description">DESKRIPSYON</label>
                    <textarea id="food-description" name="description"
                        placeholder="Ilarawan ang iyong masarap na pagkain..."><?= htmlspecialchars($form_description) ?></textarea>
                </div>

                <div class="form-group">
                    <label for="food-image">LARAWAN NG PAGKAIN</label>
                    <div class="upload-box">
                        <i class="fa-solid fa-cloud-arrow-up"></i>
                        <div>Pumili ng larawan</div>
                        <input type="file" id="food-image" name="image"
                            accept="image/jpeg,image/png,image/gif,image/webp">
                        <small>JPG, PNG, GIF, WebP · Hanggang 5MB</small>
                    </div>

                    <?php
                    $edit_img_path = ($edit_item && !empty($edit_item['image']))
                        ? $find_image_path($edit_item['image'])
                        : null;
                    if ($edit_img_path): ?>
                        <img src="<?= htmlspecialchars($get_image_url($edit_item['image'])) ?>"
                            class="current-image" alt="Kasalukuyang larawan">
                    <?php endif; ?>
                </div>

            </div>

            <div class="checkbox-group">
                <input type="checkbox" name="available" id="available"
                    <?= $form_available ? 'checked' : '' ?>>
                <label for="available">Gawing available sa mga customer</label>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn-primary">
                    <i class="fa-solid fa-floppy-disk"></i>
                    <?= $edit_item ? ' I-save ang Pagbabago' : ' I-save ang Pagkain' ?>
                </button>

                <?php if ($edit_item): ?>
                    <a href="my_menu.php" class="btn-cancel">
                        Kanselahin
                    </a>
                <?php endif; ?>
            </div>

        </form>

        <?php endif; ?>

    </div>

    <div class="card">

        <div class="card-heading">
            <div class="heading-icon">
                <i class="fa-solid fa-clipboard-list"></i>
            </div>
            <div>
                <h2>Listahan ng Pagkain</h2>
                <p>Lahat ng pagkaing nakalista sa iyong tindahan.</p>
            </div>
        </div>

        <?php if (empty($menu_items)): ?>

            <div class="empty-state">
                <i class="fa-solid fa-bowl-food"></i>
                <h3>Wala pang nakalistang pagkain</h3>
                <p>Gamitin ang form sa itaas para magdagdag ng una mong pagkain.</p>
            </div>

        <?php else: ?>

        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th>Larawan</th>
                        <th>Pagkain</th>
                        <th>Kategorya</th>
                        <th>Presyo</th>
                        <th>Katayuan</th>
                        <th>Aksyon</th>
                    </tr>
                </thead>

                <tbody>
                <?php foreach ($menu_items as $item): ?>
                    <tr>
                        <td>
                            <?php
                            $row_img_path = !empty($item['image']) ? $find_image_path($item['image']) : null;
                            if ($row_img_path): ?>
                                <img src="<?= htmlspecialchars($get_image_url($item['image'])) ?>"
                                    class="food-thumb" alt="Pagkain">
                            <?php else: ?>
                                <div class="food-thumb-placeholder">
                                    <i class="fa-solid fa-utensils"></i>
                                </div>
                            <?php endif; ?>
                        </td>

                        <td>
                            <span class="food-name"><?= htmlspecialchars($item['name']) ?></span>
                            <?php if (!empty($item['description'])): ?>
                                <small class="food-description">
                                    <?= htmlspecialchars($item['description']) ?>
                                </small>
                            <?php endif; ?>
                        </td>

                        <td><?= htmlspecialchars($item['category_name'] ?? 'Walang Kategorya') ?></td>

                        <td class="price-tag">
                            ₱<?= number_format((float)$item['price'], 2) ?>
                        </td>

                        <td>
                            <?php if (!empty($item['available'])): ?>
                                <span class="status-available">
                                    <i class="fa-solid fa-circle-check"></i> Available
                                </span>
                            <?php else: ?>
                                <span class="status-unavailable">
                                    <i class="fa-solid fa-circle-minus"></i> Hindi Available
                                </span>
                            <?php endif; ?>
                        </td>

                        <td>
                            <div class="action-links">
                                <a href="my_menu.php?edit=<?= (int)$item['id'] ?>"
                                    class="action-link">
                                    <i class="fa-solid fa-pen"></i> I-edit
                                </a>

                                <form method="POST" action="my_menu.php" class="inline-delete-form" onsubmit="return confirm('Sigurado ka bang gusto mong tanggalin ang pagkain na ito?');">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="action" value="delete_item">
                                    <input type="hidden" name="item_id" value="<?= (int) $item['id'] ?>">
                                    <button type="submit" class="action-link delete">
                                        <i class="fa-solid fa-trash"></i> Burahin
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php endif; ?>

    </div>

    <div class="back-link">
        <a href="index.php">
            <i class="fa-solid fa-arrow-left"></i>
            Bumalik sa Dashboard
        </a>
    </div>

</div>

</body>
</html>
<?php
ob_end_flush();
?>
