<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once '../includes/helpers.php';
require_once '../config/db_connect.php';
require_login();
require_role(['franchisee']);

// Get franchise info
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

// Fix: More reliable paths
$root_path = dirname(__DIR__);
$upload_dir = $root_path . '/uploads/menu/';
$upload_url = '../uploads/menu/';

if (!is_dir($upload_dir)) {
    mkdir($upload_dir, 0775, true);
}

$error = '';
$success = '';

// Get categories
$stmt = $pdo->prepare("
    SELECT * FROM categories
    WHERE franchise_id = ?
    ORDER BY name
");
$stmt->execute([$franchise['id']]);
$categories = $stmt->fetchAll();
$category_ids = array_map(function($c) { return (int)$c['id']; }, $categories);

// DELETE FOOD
if (isset($_GET['delete'])) {
    $delete_id = (int)$_GET['delete'];
    $stmt = $pdo->prepare("
        SELECT image FROM menu
        WHERE id = ? AND franchise_id = ?
    ");
    $stmt->execute([$delete_id, $franchise['id']]);
    $item = $stmt->fetch();
    if ($item) {
        $stmt = $pdo->prepare("
            DELETE FROM menu
            WHERE id = ? AND franchise_id = ?
        ");
        $stmt->execute([$delete_id, $franchise['id']]);
        if (!empty($item['image']) && is_file($upload_dir . basename($item['image']))) {
            unlink($upload_dir . basename($item['image']));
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
    $name = trim($_POST['name'] ?? '');
    $category_id = trim($_POST['category_id'] ?? '');
    $price = trim($_POST['price'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $available = isset($_POST['available']) ? 1 : 0;
    $item_id = !empty($_POST['item_id']) ? (int)$_POST['item_id'] : null;
    $keep_image = $_POST['keep_image'] ?? '';
    $image_name = $keep_image;
    $new_upload = false;

    // ✅ VALIDATION IMPROVED
    if (empty($name)) {
        $error = "Punan ang pangalan ng pagkain.";
    } elseif (empty($price)) {
        $error = "Punan ang presyo ng pagkain.";
    } elseif (!is_numeric($price) || (float)$price < 0) {
        $error = "Maglagay ng valid na presyo.";
    } elseif ($category_id !== '' && !in_array((int)$category_id, $category_ids, true)) {
        $error = "Invalid na kategorya.";
    } else {
        try {
            // Handle image upload
            if (isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
                if ($_FILES['image']['error'] !== UPLOAD_ERR_OK) {
                    throw new Exception("May problema sa pag-upload ng larawan. Error code: " . $_FILES['image']['error']);
                }
                if ($_FILES['image']['size'] > 5 * 1024 * 1024) {
                    throw new Exception("Maximum file size ay 5MB lamang.");
                }
                $allowed = [
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png',
                    'image/gif' => 'gif',
                    'image/webp' => 'webp'
                ];
                $fileInfo = finfo_open(FILEINFO_MIME_TYPE);
                $mime = finfo_file($fileInfo, $_FILES['image']['tmp_name']);
                finfo_close($fileInfo);
                if (!isset($allowed[$mime])) {
                    throw new Exception("JPG, PNG, GIF, at WebP images lamang.");
                }
                $ext = $allowed[$mime];
                $image_name = 'menu_' . $franchise['id'] . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
                
                if (!move_uploaded_file($_FILES['image']['tmp_name'], $upload_dir . $image_name)) {
                    throw new Exception("Hindi mai-save ang uploaded image. Check folder permissions.");
                }
                $new_upload = true;
            }

            // ✅ UPDATE EXISTING ITEM
            if ($item_id) {
                $stmt = $pdo->prepare("SELECT id, image FROM menu WHERE id = ? AND franchise_id = ? LIMIT 1");
                $stmt->execute([$item_id, $franchise['id']]);
                $oldItem = $stmt->fetch();
                if (!$oldItem) {
                    throw new Exception("Hindi makita ang pagkain na ie-edit.");
                }

                $cat_value = $category_id !== '' ? (int)$category_id : null;
                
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
                    $cat_value,
                    $price,
                    $description,
                    $image_name,
                    $available,
                    $item_id,
                    $franchise['id']
                ]);

                // Delete old image if new one uploaded
                if ($image_name !== $oldItem['image'] && !empty($oldItem['image']) && is_file($upload_dir . basename($oldItem['image']))) {
                    unlink($upload_dir . basename($oldItem['image']));
                }

                header("Location: my_menu.php?saved=updated");
                exit;
            }
            // ✅ ADD NEW ITEM
            else {
                $cat_value = $category_id !== '' ? (int)$category_id : null;
                
                $stmt = $pdo->prepare("
                    INSERT INTO menu
                    (franchise_id, category_id, name, description, image, price, available)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $franchise['id'],
                    $cat_value,
                    $name,
                    $description,
                    $image_name,
                    $price,
                    $available
                ]);

                header("Location: my_menu.php?saved=added");
                exit;
            }
        } catch (PDOException $e) {
            error_log("MENU ERROR: " . $e->getMessage());
            $error = "Database error: " . $e->getMessage(); // Temporary — palitan mo ulit ng generic pag maayos na
            if ($new_upload && is_file($upload_dir . $image_name)) {
                unlink($upload_dir . $image_name);
            }
        } catch (Exception $e) {
            $error = $e->getMessage();
            if ($new_upload && is_file($upload_dir . $image_name)) {
                unlink($upload_dir . $image_name);
            }
        }
    }
}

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
    if ($item['available']) $availableItems++;
}
$unavailableItems = $totalItems - $availableItems;
?>
