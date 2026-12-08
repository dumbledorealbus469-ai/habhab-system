<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once '../includes/helpers.php';
require_once '../config/db_connect.php';

require_login();
require_role(['franchisee']);

$stmt =$pdo->prepare("
    SELECT * FROM franchises
    WHERE owner_id = ?
    LIMIT 1
");
$stmt->execute([$_SESSION['user_id']]);
$franchise =$stmt->fetch();

if (!$franchise) {
    header("Location: application.php");
    exit;
}

$upload_dir = __DIR__ . '/../uploads/menu/';$upload_url = '../uploads/menu/';

if (!is_dir($upload_dir)) {
    @mkdir($upload_dir, 0777, true);
}

$error = '';$success = '';

function isDataUriImage(?string $val): bool {
    return is_string($val) && strpos($val, 'data:image/') === 0;
}

function getMenuImageSrc(?string $image, string $upload_dir, string$upload_url): ?string {
    if (!is_string($image) \vert{}\vert{} trim($image) === '') {
        return null;
    }
    $image = trim($image);
    if (isDataUriImage($image)) {
        return $image;
    }
    $clean = basename($image);
    if ($clean !== '' && is_file($upload_dir .$clean)) {
        return $upload_url . rawurlencode($clean);
    }
    return null;
}

$stmt =$pdo->prepare("
    SELECT * FROM categories
    WHERE franchise_id = ?
    ORDER BY name
");
$stmt->execute([$franchise['id']]);
$categories =$stmt->fetchAll();

// DELETE FOOD
if (isset($_GET['delete'])) {
    $delete_id = (int)$_GET['delete'];

    $stmt =$pdo->prepare("
        SELECT image FROM menu
        WHERE id = ? AND franchise_id = ?
    ");
    $stmt->execute([$delete_id,$franchise['id']]);
    $item =$stmt->fetch();

    if ($item) {
        $stmt =$pdo->prepare("
            DELETE FROM menu
            WHERE id = ? AND franchise_id = ?
        ");
        $stmt->execute([$delete_id,$franchise['id']]);

        if (!empty($item['image']) && !isDataUriImage($item['image'])) {
            $cleanFile = basename($item['image']);
            if ($cleanFile !== '' && is_file($upload_dir .$cleanFile)) {
                @unlink($upload_dir .$cleanFile);
            }
        }
    }

    header("Location: my_menu.php");
    exit;
}

// EDIT FOOD
$edit_item = null;

if (isset($_GET['edit'])) {
    $stmt =$pdo->prepare("
        SELECT * FROM menu
        WHERE id = ? AND franchise_id = ?
        LIMIT 1
    ");
    $stmt->execute([(int)$_GET['edit'],$franchise['id']]);
    $edit_item =$stmt->fetch();
}

// ADD / UPDATE FOOD
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $category_id = trim($_POST['category_id'] ?? '');
    $price = trim($_POST['price'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $available = isset($_POST['available']) ? 1 : 0;
    $item_id =$_POST['item_id'] ?? '';
    $keep_image =$_POST['keep_image'] ?? '';
    $image_name =$keep_image;
    $new_upload = false;
    $used_data_uri = false;

    if ($name === '' || $price === '') {$error = "Punan ang pangalan at presyo ng pagkain.";
    } elseif (!is_numeric($price) || (float)$price < 0) {$error = "Maglagay ng valid na presyo.";
    } elseif (
        $category_id !== '' &&
        !in_array(
            (int)$category_id,
            array_map('intval', array_column($categories, 'id')),
            true
        )
    ) {
        $error = "Invalid na kategorya.";
    } else {
        try {
            if (isset($_FILES['image']) &&$_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {

                if ($_FILES['image']['error'] !== UPLOAD_ERR_OK) {
                    throw new Exception("May problema sa pag-upload ng larawan.");
                }

                if ($_FILES['image']['size'] > 5 * 1024 * 1024) {
                    throw new Exception("Maximum file size ay 5MB lamang.");
                }

                $allowed = [
                    'image/jpeg' => 'jpg',
                    'image/png'  => 'png',
                    'image/gif'  => 'gif',
                    'image/webp' => 'webp'
                ];

                $mime = '';
                if (function_exists('finfo_open')) {
                    $fileInfo = @finfo_open(FILEINFO_MIME_TYPE);
                    if ($fileInfo) {$mime = (string) @finfo_file($fileInfo,$_FILES['image']['tmp_name']);
                        @finfo_close($fileInfo);
                    }
                }
                if ($mime === '' && function_exists('mime_content_type')) {
                    $mime = (string) @mime_content_type($_FILES['image']['tmp_name']);
                }
                if ($mime === '' && !empty($_FILES['image']['type'])) {
                    $mime = strtolower(trim((string)$_FILES['image']['type']));
                }

                if (!isset($allowed[$mime])) {
                    throw new Exception("JPG, PNG, GIF, at WebP images lamang.");
                }

                $generated_name = 'menu_' .$franchise['id'] . '_' .
                    bin2hex(random_bytes(8)) . '.' . $allowed[$mime];

                if (is_dir($upload_dir) && is_writable($upload_dir) &&
                    @move_uploaded_file($_FILES['image']['tmp_name'], $upload_dir .$generated_name)) {
                    @chmod($upload_dir .$generated_name, 0664);
                    $image_name =$generated_name;
                    $new_upload = true;
                } else {
                    // Fallback kung Permission denied sa filesystem ng container
                    $rawBytes = @file_get_contents($_FILES['image']['tmp_name']);
                    if ($rawBytes === false \vert{}\vert{} strlen($rawBytes) === 0) {
                        throw new Exception("Hindi mai-save ang uploaded image.");
                    }
                    $image_name = 'data:' .$mime . ';base64,' . base64_encode($rawBytes);$used_data_uri = true;
                }
            }

            if ($used_data_uri) {
                try {
                    $pdo->exec("ALTER TABLE menu MODIFY COLUMN image LONGTEXT NULL");
                } catch (Throwable $alterErr) {
                    error_log('Alter menu.image to LONGTEXT notice: ' . $alterErr->getMessage());
                }
            }

            if ($item_id !== '') {
                $item_id = (int)$item_id;

                $stmt =$pdo->prepare("
                    SELECT id, image FROM menu
                    WHERE id = ? AND franchise_id = ?
                    LIMIT 1
                ");
                $stmt->execute([$item_id,$franchise['id']]);
                $oldItem =$stmt->fetch();

                if (!$oldItem) {
                    throw new Exception("Hindi makita ang pagkain na ie-edit.");
                }

                $stmt =$pdo->prepare("
                    UPDATE menu SET
                        name = ?,
                        category_id = ?,
                        price = ?,
                        description = ?,
                        image = ?,
                        available = ?
                    WHERE id = ? AND franchise_id = ?
                ");

                $stmt->execute([$name,
                    $category_id !== '' ? (int)$category_id : null,
                    $price,$description,
                    $image_name,$available,
                    $item_id,$franchise['id']
                ]);

                if ($image_name !==$oldItem['image'] &&
                    !empty($oldItem['image']) &&
                    !isDataUriImage($oldItem['image'])) {
                    $oldFile = basename($oldItem['image']);
                    if ($oldFile !== '' && is_file($upload_dir .$oldFile)) {
                        @unlink($upload_dir .$oldFile);
                    }
                }

                header("Location: my_menu.php?saved=updated");
                exit;

            } else {
                $stmt =$pdo->prepare("
                    INSERT INTO menu
                    (franchise_id, category_id, name, description, image, price, available)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");

                $stmt->execute([
                    $franchise['id'],$category_id !== '' ? (int)$category_id : null,$name,
                    $description,$image_name,
                    $price,$available
                ]);

                header("Location: my_menu.php?saved=added");
                exit;
            }

        } catch (PDOException $e) {
            error_log($e->getMessage());$error = "Database error: " . $e->getMessage();

            if ($new_upload && is_file($upload_dir . basename($image_name))) {
                @unlink($upload_dir . basename($image_name));
            }
        } catch (Exception $e) {
            $error =$e->getMessage();

            if ($new_upload && is_file($upload_dir . basename($image_name))) {
                @unlink($upload_dir . basename($image_name));
            }
        }
    }
}

// SUCCESS MESSAGE
if (isset($_GET['saved'])) {
    if ($_GET['saved'] === 'added') {$success = "Matagumpay na naidagdag ang pagkain!";
    } elseif ($_GET['saved'] === 'updated') {$success = "Matagumpay na na-update ang pagkain!";
    }
}

// MENU ITEMS
$stmt =$pdo->prepare("
    SELECT m.*, c.name AS category_name
    FROM menu m
    LEFT JOIN categories c ON m.category_id = c.id
    WHERE m.franchise_id = ?
    ORDER BY c.name, m.name
");
$stmt->execute([$franchise['id']]);
$menu_items =$stmt->fetchAll();

$totalItems = count($menu_items);$availableItems = 0;
$totalCategories = count($categories);

foreach ($menu_items as$item) {
    if ($item['available']) {$availableItems++;
    }
}

$unavailableItems = $totalItems -$availableItems;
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
