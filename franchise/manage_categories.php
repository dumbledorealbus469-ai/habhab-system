<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once '../includes/helpers.php';
require_once '../config/db_connect.php';

require_login();
require_role(['franchisee']);

// Get user's franchise
$stmt = $pdo->prepare("
    SELECT *
    FROM franchises
    WHERE owner_id = ?
    LIMIT 1
");
$stmt->execute([$_SESSION['user_id']]);
$franchise = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$franchise) {
    header("Location: application.php");
    exit;
}

$franchise_id = (int)$franchise['id'];

$error = '';
$success = '';

// Add category
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_category'])) {

    $name = trim($_POST['name'] ?? '');

    if ($name === '') {
        $error = "Ilagay ang pangalan ng kategorya.";

    } elseif (mb_strlen($name) > 100) {
        $error = "Hanggang 100 characters lamang ang pangalan ng kategorya.";

    } else {

        try {
            // Check duplicate category
            $stmt = $pdo->prepare("
                SELECT id
                FROM categories
                WHERE franchise_id = ?
                AND LOWER(name) = LOWER(?)
                LIMIT 1
            ");
            $stmt->execute([$franchise_id, $name]);

            if ($stmt->fetch()) {

                $error = "Mayroon nang ganitong kategorya sa iyong tindahan.";

            } else {

                $stmt = $pdo->prepare("
                    INSERT INTO categories (franchise_id, name)
                    VALUES (?, ?)
                ");

                $stmt->execute([$franchise_id, $name]);

                // Redirect to prevent duplicate submission
                header("Location: manage_categories.php?added=1");
                exit;
            }

        } catch (PDOException $e) {
            error_log($e->getMessage());
            $error = "Hindi naidagdag ang kategorya. Pakisubukan ulit.";
        }
    }
}

// Success message
if (isset($_GET['added']) && $_GET['added'] == '1') {
    $success = "Matagumpay na naidagdag ang bagong kategorya!";
}

// Get existing categories
$stmt = $pdo->prepare("
    SELECT *
    FROM categories
    WHERE franchise_id = ?
    ORDER BY name ASC
");
$stmt->execute([$franchise_id]);

$categories = $stmt->fetchAll(PDO::FETCH_ASSOC);

$total_categories = count($categories);

$franchise_name = htmlspecialchars(
    $franchise['name'] ?? 'My Franchise',
    ENT_QUOTES,
    'UTF-8'
);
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

    <title>Categories | <?= $franchise_name ?> - HABHAB</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

    <style>

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            -webkit-tap-highlight-color: transparent;
        }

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
            --success: #4ade80;
            --success-bg: rgba(74, 222, 128, 0.14);
            --success-border: rgba(74, 222, 128, 0.35);
            --danger: #f87171;
            --danger-bg: rgba(239, 68, 68, 0.14);
            --danger-border: rgba(239, 68, 68, 0.35);
        }

        body {
            background:
                radial-gradient(circle at 18% 12%, rgba(216, 190, 138, 0.06), transparent 34%),
                radial-gradient(circle at 85% 25%, rgba(255, 255, 255, 0.03), transparent 30%),
                var(--bg-main);
            color: var(--text-primary);
            min-height: 100vh;
            line-height: 1.5;
            overflow-x: hidden;
            padding-bottom: env(safe-area-inset-bottom);
        }

        /* Main Container */

        .page-container {
            width: min(92%, 1100px);
            margin: 0 auto;
            padding: clamp(1.5rem, 4vw, 2.75rem) 0 clamp(3rem, 6vw, 4.5rem);
        }

        /* Header */

        .page-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
            margin-bottom: clamp(1.5rem, 3.5vw, 2.25rem);
            padding: clamp(1.4rem, 3.5vw, 2rem);
            background:
                linear-gradient(135deg, rgba(255, 255, 255, 0.035) 0%, rgba(216, 190, 138, 0.03) 100%),
                var(--bg-card);
            border: 1px solid var(--border-subtle);
            border-radius: 22px;
            box-shadow: 0 24px 60px rgba(0, 0, 0, 0.45);
        }

        .header-text small {
            display: inline-block;
            color: var(--accent);
            font-size: 0.68rem;
            font-weight: 700;
            letter-spacing: 0.14em;
            text-transform: uppercase;
            padding: 5px 11px;
            border-radius: 999px;
            background: var(--accent-soft);
            border: 1px solid var(--border-strong);
        }

        .header-text h1 {
            font-size: clamp(1.65rem, 3.8vw, 2.25rem);
            font-weight: 800;
            letter-spacing: -0.025em;
            margin-top: 0.85rem;
            color: var(--text-primary);
        }

        .header-text p {
            color: var(--text-secondary);
            font-size: clamp(0.84rem, 1.4vw, 0.92rem);
            margin-top: 0.45rem;
            line-height: 1.6;
        }

        .header-icon {
            width: 58px;
            height: 58px;
            flex-shrink: 0;
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.4rem;
            color: var(--accent-ink);
            background: linear-gradient(135deg, var(--accent) 0%, #bfa167 100%);
            border: 1px solid var(--accent-hover);
            box-shadow: 0 12px 28px rgba(216, 190, 138, 0.18);
        }

        /* Notification */

        .alert {
            padding: 13px 16px;
            border-radius: 12px;
            margin-bottom: 1.25rem;
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 0.86rem;
            font-weight: 600;
        }

        .alert-success {
            background: var(--success-bg);
            color: var(--success);
            border: 1px solid var(--success-border);
        }

        .alert-error {
            background: var(--danger-bg);
            color: var(--danger);
            border: 1px solid var(--danger-border);
        }

        /* Summary */

        .summary-card {
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: var(--bg-card);
            border: 1px solid var(--border-subtle);
            border-radius: 18px;
            padding: clamp(1.15rem, 2.5vw, 1.5rem);
            margin-bottom: 1.4rem;
            box-shadow: 0 18px 40px rgba(0, 0, 0, 0.35);
            transition: border-color 0.25s ease;
        }

        .summary-card:hover {
            border-color: var(--border-strong);
        }

        .summary-info small {
            display: block;
            color: var(--accent);
            font-size: 0.68rem;
            text-transform: uppercase;
            letter-spacing: 0.12em;
            font-weight: 700;
        }

        .summary-info strong {
            display: block;
            font-size: clamp(1.5rem, 2.8vw, 1.9rem);
            font-weight: 800;
            color: var(--text-primary);
            margin-top: 4px;
            line-height: 1.15;
        }

        .summary-icon {
            width: 46px;
            height: 46px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: var(--accent-soft);
            border: 1px solid var(--border-strong);
            border-radius: 13px;
            color: var(--accent);
            font-size: 1.15rem;
            flex-shrink: 0;
        }

        /* Main Card */

        .content-card {
            background: var(--bg-card);
            border: 1px solid var(--border-subtle);
            border-radius: 18px;
            padding: clamp(1.25rem, 3vw, 1.75rem);
            margin-bottom: 1.4rem;
            box-shadow: 0 18px 40px rgba(0, 0, 0, 0.35);
        }

        .card-heading {
            display: flex;
            align-items: center;
            gap: 13px;
            margin-bottom: 1.35rem;
            padding-bottom: 0.95rem;
            border-bottom: 1px solid var(--border-subtle);
        }

        .card-heading-icon {
            width: 42px;
            height: 42px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: var(--accent-soft);
            border: 1px solid var(--border-strong);
            border-radius: 12px;
            color: var(--accent);
            font-size: 1rem;
            flex-shrink: 0;
        }

        .card-heading h2 {
            font-size: 1.05rem;
            font-weight: 800;
            letter-spacing: -0.015em;
            color: var(--text-primary);
        }

        .card-heading p {
            font-size: 0.78rem;
            color: var(--text-secondary);
            margin-top: 2px;
        }

        /* Input */

        .form-label {
            display: block;
            font-size: 0.8rem;
            color: var(--text-primary);
            margin-bottom: 8px;
            font-weight: 700;
        }

        .input-group {
            display: flex;
            gap: 10px;
        }

        .input-wrapper {
            position: relative;
            flex: 1;
        }

        .input-wrapper i {
            position: absolute;
            left: 14px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--text-muted);
            font-size: 0.85rem;
        }

        .category-input {
            width: 100%;
            height: 46px;
            padding: 0 14px 0 40px;
            background: var(--bg-elevated);
            border: 1px solid var(--border-subtle);
            border-radius: 10px;
            color: var(--text-primary);
            font-size: 0.88rem;
            outline: none;
            transition: border-color 0.2s ease, box-shadow 0.2s ease;
        }

        .category-input::placeholder {
            color: var(--text-muted);
        }

        .category-input:focus {
            border-color: var(--accent);
            box-shadow: 0 0 0 3px rgba(216, 190, 138, 0.14);
        }

        .btn-add {
            border: none;
            height: 46px;
            padding: 0 22px;
            border-radius: 10px;
            background: var(--accent);
            color: var(--accent-ink);
            font-size: 0.84rem;
            font-weight: 800;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            transition: background 0.2s ease, transform 0.15s ease;
            white-space: nowrap;
        }

        .btn-add:hover {
            background: var(--accent-hover);
            transform: translateY(-1px);
        }

        .form-note {
            font-size: 0.76rem;
            color: var(--text-secondary);
            margin-top: 10px;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .form-note i {
            color: var(--accent);
        }

        /* Category List */

        .category-list {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px;
        }

        .category-item {
            display: flex;
            align-items: center;
            gap: 13px;
            padding: 15px 16px;
            background: var(--bg-elevated);
            border: 1px solid var(--border-subtle);
            border-radius: 14px;
            transition: background 0.2s ease, border-color 0.2s ease, transform 0.2s ease;
        }

        .category-item:hover {
            background: var(--bg-card-hover);
            border-color: var(--border-strong);
            transform: translateY(-2px);
        }

        .category-icon {
            width: 42px;
            height: 42px;
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            background: var(--accent-soft);
            border: 1px solid var(--border-strong);
            border-radius: 11px;
            color: var(--accent);
            font-size: 1rem;
        }

        .category-details {
            flex: 1;
            min-width: 0;
        }

        .category-name {
            font-size: 0.92rem;
            font-weight: 700;
            color: var(--text-primary);
            overflow-wrap: anywhere;
        }

        .category-subtitle {
            font-size: 0.74rem;
            color: var(--text-secondary);
            margin-top: 2px;
        }

        .category-number {
            font-size: 0.74rem;
            color: var(--accent);
            font-weight: 800;
            padding: 4px 8px;
            border-radius: 8px;
            background: var(--accent-soft);
            border: 1px solid var(--border-strong);
        }

        /* Empty State */

        .empty-state {
            text-align: center;
            padding: clamp(2.5rem, 6vw, 3.5rem) 1.25rem;
            border: 1px dashed var(--border-strong);
            border-radius: 16px;
            background: rgba(14, 14, 14, 0.55);
        }

        .empty-state i {
            font-size: 2.25rem;
            color: var(--accent);
            margin-bottom: 14px;
            display: inline-block;
        }

        .empty-state h3 {
            font-size: 1.1rem;
            font-weight: 800;
            margin-bottom: 6px;
        }

        .empty-state p {
            color: var(--text-secondary);
            font-size: 0.82rem;
            line-height: 1.7;
        }

        /* Back Link */

        .back-link {
            display: flex;
            justify-content: center;
            margin-top: 1.75rem;
        }

        .back-link a {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: var(--text-secondary);
            text-decoration: none;
            font-size: 0.84rem;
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

        /* Responsive */

        @media (max-width: 650px) {

            .page-container {
                width: 94%;
                padding: 1.25rem 0 2.75rem;
            }

            .page-header {
                padding: 1.35rem 1.2rem;
                border-radius: 18px;
                align-items: flex-start;
            }

            .header-icon {
                width: 48px;
                height: 48px;
                font-size: 1.15rem;
                border-radius: 13px;
            }

            .content-card {
                padding: 1.15rem;
                border-radius: 16px;
            }

            .input-group {
                flex-direction: column;
            }

            .btn-add {
                width: 100%;
            }

            .category-list {
                grid-template-columns: 1fr;
            }

        }

    </style>

</head>

<body>

    <?php include '../includes/navbar.php'; ?>

    <main class="page-container">

        <!-- Page Header -->

        <header class="page-header">

            <div class="header-text">

                <small>HABHAB / MENU MANAGEMENT</small>

                <h1>Mga Kategorya</h1>

                <p>
                    Organize your food menu and manage your store categories.
                </p>

            </div>

            <div class="header-icon">
                <i class="fas fa-layer-group"></i>
            </div>

        </header>

        <!-- Notifications -->

        <?php if ($error): ?>

            <div class="alert alert-error">
                <i class="fas fa-circle-exclamation"></i>
                <?= htmlspecialchars($error) ?>
            </div>

        <?php endif; ?>

        <?php if ($success): ?>

            <div class="alert alert-success">
                <i class="fas fa-circle-check"></i>
                <?= htmlspecialchars($success) ?>
            </div>

        <?php endif; ?>

        <!-- Category Summary -->

        <section class="summary-card">

            <div class="summary-info">

                <small>Total Categories</small>

                <strong><?= number_format($total_categories) ?></strong>

            </div>

            <div class="summary-icon">
                <i class="fas fa-folder-open"></i>
            </div>

        </section>

        <!-- Add Category -->

        <section class="content-card">

            <div class="card-heading">

                <div class="card-heading-icon">
                    <i class="fas fa-plus"></i>
                </div>

                <div>
                    <h2>Magdagdag ng Kategorya</h2>
                    <p>Create a new category for your food menu.</p>
                </div>

            </div>

            <form method="POST" action="">

                <label class="form-label" for="category-name">
                    Pangalan ng Kategorya
                </label>

                <div class="input-group">

                    <div class="input-wrapper">

                        <i class="fas fa-tag"></i>

                        <input
                            type="text"
                            id="category-name"
                            name="name"
                            class="category-input"
                            placeholder="Hal: Inumin, Burger, Meals, Desserts..."
                            maxlength="100"
                            required
                        >

                    </div>

                    <button
                        type="submit"
                        name="add_category"
                        class="btn-add"
                    >
                        <i class="fas fa-plus"></i>
                        Idagdag
                    </button>

                </div>

                <p class="form-note">
                    <i class="fas fa-circle-info"></i>
                    Gumamit ng malinaw na pangalan para madaling mahanap ng customers ang iyong pagkain.
                </p>

            </form>

        </section>

        <!-- Existing Categories -->

        <section class="content-card">

            <div class="card-heading">

                <div class="card-heading-icon">
                    <i class="fas fa-list"></i>
                </div>

                <div>
                    <h2>Mga Kasalukuyang Kategorya</h2>
                    <p>All categories registered under your franchise.</p>
                </div>

            </div>

            <?php if (empty($categories)): ?>

                <div class="empty-state">

                    <i class="fas fa-folder-open"></i>

                    <h3>Wala pang kategorya</h3>

                    <p>
                        Hindi pa nakakagawa ng menu category ang iyong tindahan.
                        <br>
                        Magdagdag muna ng kategorya para ma-organize ang iyong pagkain.
                    </p>

                </div>

            <?php else: ?>

                <div class="category-list">

                    <?php foreach ($categories as $index => $cat): ?>

                        <div class="category-item">

                            <div class="category-icon">
                                <i class="fas fa-utensils"></i>
                            </div>

                            <div class="category-details">

                                <div class="category-name">
                                    <?= htmlspecialchars($cat['name']) ?>
                                </div>

                                <div class="category-subtitle">
                                    Food Menu Category
                                </div>

                            </div>

                            <div class="category-number">
                                #<?= str_pad($index + 1, 2, '0', STR_PAD_LEFT) ?>
                            </div>

                        </div>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

        </section>

        <!-- Back to Dashboard -->

        <div class="back-link">

            <a href="index.php">
                <i class="fas fa-arrow-left"></i>
                Bumalik sa Dashboard
            </a>

        </div>

    </main>

</body>

</html>