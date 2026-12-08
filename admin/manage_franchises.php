<?php
session_start();

require_once '../includes/helpers.php';
require_once '../config/db_connect.php';

require_login();
require_role(['admin']);

$msg = '';
$error = '';
$showDebug = (isset($_GET['debug']) && $_GET['debug'] === '1');

function normalizeFranchiseStatus($raw): string {
    $s = strtolower(trim((string) $raw));
    if ($s === '' || $s === 'pending review' || $s === 'pending') {
        return 'pending';
    }
    if ($s === 'active store' || $s === 'active' || $s === 'approved') {
        return 'active';
    }
    if ($s === 'rejected') {
        return 'rejected';
    }
    if ($s === 'blocked') {
        return 'blocked';
    }
    return $s;
}

function execIfPossible(PDO $pdo, string $sql, array $params = []): void {
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
    } catch (Throwable $e) {
        error_log('Optional SQL step notice: ' . $e->getMessage());
    }
}

function ensureBlockedStatusSupported(PDO $pdo): void {
    try {
        $pdo->exec("ALTER TABLE `franchises` MODIFY COLUMN `status` VARCHAR(30) NOT NULL DEFAULT 'pending'");
        $pdo->exec("UPDATE `franchises` SET `status` = LOWER(TRIM(`status`)) WHERE `status` IS NOT NULL");
        $pdo->exec("ALTER TABLE `franchises` MODIFY COLUMN `status` ENUM('pending', 'active', 'rejected', 'blocked') NOT NULL DEFAULT 'pending'");
    } catch (Throwable $e) {
        error_log('Auto-alter franchises.status failed: ' . $e->getMessage());
    }
}

function updateFranchiseStatusWithRetry(PDO $pdo, int $id, string $newStatus): int {
    try {
        $stmt = $pdo->prepare("UPDATE `franchises` SET `status` = ? WHERE `id` = ?");
        $stmt->execute([$newStatus, $id]);
        return $stmt->rowCount();
    } catch (PDOException $e) {
        // Subukang ayusin ang status ENUM/column kapag nag-truncate o nag-reject ng value
        ensureBlockedStatusSupported($pdo);
        $stmt = $pdo->prepare("UPDATE `franchises` SET `status` = ? WHERE `id` = ?");
        $stmt->execute([$newStatus, $id]);
        return $stmt->rowCount();
    }
}

// ✅ HANDLE APPROVE / REJECT / BLOCK / UNBLOCK (ACTIVATE) / DELETE
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    $action = strtolower(trim((string) ($_POST['action'] ?? '')));

    if (!$id || $id <= 0) {
        $error = "⚠️ Invalid franchise ID.";
    } elseif ($action === 'block') {
        try {
            $affected = updateFranchiseStatusWithRetry($pdo, $id, 'blocked');
            if ($affected >= 0) {
                header("Location: manage_franchises.php?msg=blocked");
                exit;
            }
        } catch (Throwable $e) {
            error_log('Block franchise error: ' . $e->getMessage());
            $error = "❌ Error blocking franchise.";
            if ($showDebug) {
                $error .= " [Error: " . $e->getMessage() . "]";
            }
        }
    } elseif ($action === 'unblock' || $action === 'activate') {
        try {
            updateFranchiseStatusWithRetry($pdo, $id, 'active');
            header("Location: manage_franchises.php?msg=unblocked");
            exit;
        } catch (Throwable $e) {
            error_log('Unblock franchise error: ' . $e->getMessage());
            $error = "❌ Error unblocking franchise.";
            if ($showDebug) {
                $error .= " [Error: " . $e->getMessage() . "]";
            }
        }
    } elseif ($action === 'delete') {
        try {
            $docStmt = $pdo->prepare("SELECT business_permit_path FROM `franchises` WHERE `id` = ? LIMIT 1");
            $docStmt->execute([$id]);
            $oldDoc = $docStmt->fetchColumn();

            $pdo->beginTransaction();

            try {
                $stmt = $pdo->prepare("DELETE FROM `franchises` WHERE `id` = ?");
                $stmt->execute([$id]);
            } catch (PDOException $fkErr) {
                // Linisin ang mga child tables na maaaring may foreign key sa orders, carts, o franchises
                execIfPossible(
                    $pdo,
                    "DELETE FROM `order_items` WHERE `order_id` IN (SELECT `id` FROM `orders` WHERE `franchise_id` = ?)",
                    [$id]
                );
                execIfPossible(
                    $pdo,
                    "DELETE FROM `delivery_receipt_reports` WHERE `order_id` IN (SELECT `id` FROM `orders` WHERE `franchise_id` = ?)",
                    [$id]
                );
                execIfPossible($pdo, "DELETE FROM `delivery_receipt_reports` WHERE `franchise_id` = ?", [$id]);
                execIfPossible($pdo, "DELETE FROM `orders` WHERE `franchise_id` = ?", [$id]);

                execIfPossible(
                    $pdo,
                    "DELETE FROM `cart_items` WHERE `cart_id` IN (SELECT `id` FROM `carts` WHERE `franchise_id` = ?)",
                    [$id]
                );
                execIfPossible($pdo, "DELETE FROM `carts` WHERE `franchise_id` = ?", [$id]);

                execIfPossible($pdo, "DELETE FROM `menu` WHERE `franchise_id` = ?", [$id]);
                execIfPossible($pdo, "DELETE FROM `foods` WHERE `franchise_id` = ?", [$id]);
                execIfPossible($pdo, "DELETE FROM `driver_notifications` WHERE `franchise_id` = ?", [$id]);
                execIfPossible($pdo, "DELETE FROM `delivery_drivers` WHERE `franchise_id` = ?", [$id]);

                $stmt = $pdo->prepare("DELETE FROM `franchises` WHERE `id` = ?");
                $stmt->execute([$id]);
            }

            $pdo->commit();

            if ($oldDoc) {
                $cleanOld = ltrim((string) $oldDoc, '/');
                if (strpos($cleanOld, '../') === 0) {
                    $cleanOld = substr($cleanOld, 3);
                }
                $fullOldPath = (strpos($cleanOld, '/') === false)
                    ? (__DIR__ . '/../uploads/franchise_docs/' . $cleanOld)
                    : (__DIR__ . '/../' . $cleanOld);

                if (is_file($fullOldPath)) {
                    @unlink($fullOldPath);
                }
            }

            header("Location: manage_franchises.php?msg=deleted");
            exit;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Delete franchise error: ' . $e->getMessage());
            $error = "❌ Error deleting franchise.";
            if ($showDebug) {
                $error .= " [Error: " . $e->getMessage() . "]";
            }
        }
    } elseif (in_array($action, ['approve', 'reject'], true)) {
        $newStatus = ($action === 'approve') ? 'active' : 'rejected';
        try {
            $rowCount = updateFranchiseStatusWithRetry($pdo, $id, $newStatus);
            if ($rowCount > 0) {
                $msg = ($action === 'approve')
                    ? "✅ Franchise application successfully approved and active!"
                    : "❌ Franchise application has been rejected!";
            } else {
                $error = "⚠️ Franchise could not be found.";
            }
        } catch (Throwable $e) {
            error_log('Update franchise status error: ' . $e->getMessage());
            $error = "⚠️ Unable to update the franchise status. Please try again.";
            if ($showDebug) {
                $error .= " [Error: " . $e->getMessage() . "]";
            }
        }
    }
}

// ✅ SHOW SUCCESS MESSAGES
if (isset($_GET['msg'])) {
    $msgs = [
        'blocked'   => '🚫 Store has been blocked.',
        'unblocked' => '🔓 Store has been unblocked and is now active.',
        'activated' => '✅ Store is now active.',
        'deleted'   => '🗑️ Store has been deleted.'
    ];
    $msg = $msgs[$_GET['msg']] ?? '';
}

// ✅ Get all franchises
$stmt = $pdo->query("
    SELECT f.*, u.name AS owner_name, u.email AS owner_email
    FROM franchises f
    LEFT JOIN users u ON f.owner_id = u.id
    ORDER BY f.created_at DESC
");

$franchises = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ✅ Calculate statistics using normalized status
$totalFranchises = count($franchises);
$pendingCount = 0;
$activeCount = 0;
$rejectedCount = 0;
$blockedCount = 0;

foreach ($franchises as $f) {
    $st = normalizeFranchiseStatus($f['status'] ?? 'pending');
    if ($st === 'pending') $pendingCount++;
    elseif ($st === 'active') $activeCount++;
    elseif ($st === 'rejected') $rejectedCount++;
    elseif ($st === 'blocked') $blockedCount++;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Franchises | HABHAB Admin</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body {
            margin: 0;
            background: #0b0b0b;
            color: #f5f5f5;
            font-family: 'Inter', sans-serif;
        }
        .management-container {
            max-width: 1200px;
            margin: auto;
            padding: 40px 22px 70px;
        }
        .management-hero {
            position: relative;
            overflow: hidden;
            padding: 40px;
            border-radius: 23px;
            border: 1px solid #353535;
            background: linear-gradient(120deg, #252525, #111 65%, #303030);
            margin-bottom: 28px;
        }
        .management-hero::before {
            content: "";
            position: absolute;
            width: 270px;
            height: 270px;
            border: 1px solid rgba(255,255,255,.08);
            border-radius: 50%;
            right: -65px;
            top: -105px;
            box-shadow:
                0 0 0 35px rgba(255,255,255,.025),
                0 0 0 70px rgba(255,255,255,.018);
        }
        .hero-content { position: relative; z-index: 1; }
        .hero-tag {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            padding: 8px 14px;
            border-radius: 30px;
            background: #383838;
            color: #ddd;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 1.5px;
        }
        .management-hero h1 {
            font-size: clamp(29px, 5vw, 43px);
            font-weight: 900;
            letter-spacing: -1.5px;
            margin: 20px 0 10px;
        }
        .management-hero h1 span { color: #aaa; }
        .management-hero p {
            color: #aaa;
            max-width: 560px;
            font-size: 13px;
            line-height: 1.8;
            margin: 0;
        }
        .hero-icon {
            position: absolute;
            right: 45px;
            bottom: 20px;
            font-size: 100px;
            color: rgba(255,255,255,.07);
            transform: rotate(-10deg);
        }
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(5, 1fr);
            gap: 15px;
            margin-bottom: 35px;
        }
        .stat-card {
            background: #171717;
            border: 1px solid #303030;
            border-radius: 17px;
            padding: 21px;
            transition: .25s ease;
        }
        .stat-card:hover {
            transform: translateY(-4px);
            background: #202020;
            border-color: #777;
        }
        .stat-icon {
            width: 43px;
            height: 43px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 13px;
            background: #292929;
            color: #ddd;
            font-size: 17px;
            margin-bottom: 17px;
        }
        .stat-card strong {
            display: block;
            font-size: 28px;
            font-weight: 900;
            margin-bottom: 5px;
        }
        .stat-card small {
            color: #888;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .8px;
        }
        .section-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 18px;
        }
        .section-heading h2 {
            margin: 0;
            font-size: 19px;
            font-weight: 800;
        }
        .section-heading span {
            color: #888;
            font-size: 11px;
        }
        .alert-message {
            padding: 15px 18px;
            border-radius: 12px;
            margin-bottom: 20px;
            font-size: 13px;
            font-weight: 600;
            overflow-wrap: anywhere;
        }
        .alert-success {
            background: #1d3024;
            border: 1px solid #466b53;
            color: #b6e5c0;
        }
        .alert-error {
            background: #351f1f;
            border: 1px solid #754444;
            color: #e6aaaa;
        }
        .franchise-list { display: grid; gap: 17px; }
        .franchise-card {
            background: #171717;
            border: 1px solid #303030;
            border-radius: 19px;
            padding: 25px;
            transition: .25s ease;
        }
        .franchise-card:hover {
            transform: translateY(-3px);
            background: #1d1d1d;
            border-color: #777;
            box-shadow: 0 12px 30px rgba(0,0,0,.22);
        }
        .franchise-top {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 16px;
            flex-wrap: wrap;
            padding-bottom: 20px;
            border-bottom: 1px solid #303030;
        }
        .franchise-identity {
            display: flex;
            gap: 15px;
            align-items: center;
        }
        .franchise-icon {
            width: 57px;
            height: 57px;
            flex-shrink: 0;
            display: flex;
            justify-content: center;
            align-items: center;
            background: linear-gradient(145deg, #444, #222);
            border: 1px solid #505050;
            border-radius: 16px;
            font-size: 23px;
            color: #eee;
        }
        .franchise-identity h3 {
            margin: 0 0 7px;
            font-size: 17px;
            font-weight: 800;
        }
        .owner-email {
            color: #888;
            font-size: 11px;
            overflow-wrap: anywhere;
        }
        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 9px 14px;
            border-radius: 30px;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: .5px;
            text-transform: uppercase;
            white-space: nowrap;
        }
        .status-pending {
            background: #332b1c;
            border: 1px solid #76633c;
            color: #e8d29c;
        }
        .status-active {
            background: #1d3024;
            border: 1px solid #466b53;
            color: #a8dfb5;
        }
        .status-rejected {
            background: #351f1f;
            border: 1px solid #754444;
            color: #e6aaaa;
        }
        .status-blocked {
            background: #3b2e1f;
            border: 1px solid #856438;
            color: #fcd38d;
        }
        .franchise-info {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 17px;
            padding: 20px 0;
        }
        .info-item {
            display: flex;
            gap: 11px;
            align-items: flex-start;
        }
        .info-item i {
            color: #888;
            margin-top: 3px;
            width: 16px;
        }
        .info-item small {
            display: block;
            color: #777;
            font-size: 10px;
            text-transform: uppercase;
            letter-spacing: .8px;
            font-weight: 700;
            margin-bottom: 6px;
        }
        .info-item strong {
            display: block;
            color: #ddd;
            font-size: 12px;
            font-weight: 600;
            overflow-wrap: anywhere;
        }
        .doc-preview-box {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }
        .doc-btn {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 8px 13px;
            border-radius: 9px;
            background: #262626;
            border: 1px solid #4a4a4a;
            color: #f3d28f;
            font-size: 11px;
            font-weight: 700;
            text-decoration: none;
            transition: .2s ease;
        }
        .doc-btn:hover {
            background: #333;
            border-color: #f3d28f;
            color: #fff;
            transform: translateY(-2px);
        }
        .doc-thumb {
            width: 46px;
            height: 36px;
            border-radius: 7px;
            object-fit: cover;
            border: 1px solid #444;
            display: block;
        }
        .doc-missing {
            color: #777;
            font-size: 12px;
            font-style: italic;
        }
        .franchise-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            padding-top: 17px;
            border-top: 1px solid #303030;
        }
        .action-btn {
            border: none;
            border-radius: 10px;
            padding: 12px 18px;
            font-family: inherit;
            font-size: 11px;
            font-weight: 800;
            cursor: pointer;
            display: inline-flex;
            justify-content: center;
            align-items: center;
            gap: 8px;
            transition: .2s ease;
        }
        .approve-btn {
            background: linear-gradient(135deg, #eee, #aaa);
            color: #111;
        }
        .approve-btn:hover { background: #fff; transform: translateY(-2px); }
        .reject-btn {
            background: #292020;
            border: 1px solid #704343;
            color: #e5aaaa;
        }
        .reject-btn:hover { background: #422626; transform: translateY(-2px); }
        .block-btn {
            background: #2e2618;
            border: 1px solid #6b5430;
            color: #f8c569;
        }
        .block-btn:hover { background: #47361c; transform: translateY(-2px); }
        .unblock-btn {
            background: #1a2e1f;
            border: 1px solid #3f6b4c;
            color: #86efac;
        }
        .unblock-btn:hover { background: #23412c; transform: translateY(-2px); }
        .delete-btn {
            background: #3b1f1f;
            border: 1px solid #7a3838;
            color: #f8a8a8;
        }
        .delete-btn:hover { background: #572626; transform: translateY(-2px); }
        .empty-state {
            text-align: center;
            padding: 65px 20px;
            background: #171717;
            border: 1px solid #303030;
            border-radius: 20px;
        }
        .empty-icon {
            width: 85px;
            height: 85px;
            border-radius: 24px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #252525;
            color: #aaa;
            font-size: 34px;
            margin: 0 auto 20px;
        }
        .empty-state h3 {
            font-size: 20px;
            margin: 0 0 9px;
        }
        .empty-state p {
            color: #888;
            font-size: 12px;
        }
        .back-link {
            display: flex;
            justify-content: center;
            margin-top: 30px;
        }
        .back-link a {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            padding: 13px 21px;
            border: 1px solid #454545;
            border-radius: 10px;
            color: #ddd;
            font-size: 12px;
            font-weight: 800;
            text-decoration: none;
            transition: .2s;
        }
        .back-link a:hover {
            background: #252525;
            border-color: #888;
            color: #fff;
        }
        @media(max-width: 900px) {
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
            .franchise-info { grid-template-columns: 1fr 1fr; }
        }
        @media(max-width: 600px) {
            .management-container { padding: 25px 14px 50px; }
            .management-hero { padding: 28px 22px; }
            .hero-icon { right: 12px; font-size: 70px; }
            .stats-grid { gap: 10px; grid-template-columns: repeat(2, 1fr); }
            .stat-card { padding: 16px; }
            .stat-card strong { font-size: 24px; }
            .franchise-card { padding: 18px; }
            .franchise-top { flex-direction: column; }
            .franchise-info { grid-template-columns: 1fr; gap: 15px; }
            .franchise-actions { flex-direction: column; }
            .action-btn { width: 100%; }
        }
    </style>
</head>

<body>

<?php include '../includes/navbar.php'; ?>

<main class="management-container">

    <!-- HERO -->
    <section class="management-hero">
        <div class="hero-content">
            <div class="hero-tag">
                <i class="fa-solid fa-building"></i>
                HABHAB ADMIN CONTROL
            </div>
            <h1>Franchise <span>Management.</span></h1>
            <p>
                Manage franchise businesses across your platform.
                Review applications, verify submitted business proofs,
                and monitor their registration status.
            </p>
        </div>
        <div class="hero-icon">
            <i class="fa-solid fa-shop"></i>
        </div>
    </section>

    <!-- ALERTS -->
    <?php if ($msg): ?>
        <div class="alert-message alert-success">
            <i class="fa-solid fa-circle-check"></i>
            <?= htmlspecialchars($msg) ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert-message alert-error">
            <i class="fa-solid fa-circle-exclamation"></i>
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <!-- STATISTICS -->
    <div class="section-heading">
        <h2><i class="fa-solid fa-chart-simple"></i> Franchise Overview</h2>
        <span>REGISTRATION SUMMARY</span>
    </div>

    <section class="stats-grid">
        <div class="stat-card">
            <div class="stat-icon"><i class="fa-solid fa-store"></i></div>
            <strong><?= number_format($totalFranchises) ?></strong>
            <small>Total Franchises</small>
        </div>
        <div class="stat-card">
            <div class="stat-icon"><i class="fa-solid fa-hourglass-half"></i></div>
            <strong><?= number_format($pendingCount) ?></strong>
            <small>Pending Review</small>
        </div>
        <div class="stat-card">
            <div class="stat-icon"><i class="fa-solid fa-circle-check"></i></div>
            <strong><?= number_format($activeCount) ?></strong>
            <small>Active Stores</small>
        </div>
        <div class="stat-card">
            <div class="stat-icon"><i class="fa-solid fa-circle-xmark"></i></div>
            <strong><?= number_format($rejectedCount) ?></strong>
            <small>Rejected</small>
        </div>
        <div class="stat-card">
            <div class="stat-icon"><i class="fa-solid fa-ban"></i></div>
            <strong><?= number_format($blockedCount) ?></strong>
            <small>Blocked</small>
        </div>
    </section>

    <!-- FRANCHISE LIST -->
    <div class="section-heading">
        <h2><i class="fa-solid fa-list-check"></i> Registered Franchises</h2>
        <span><?= number_format($totalFranchises) ?> RECORD(S)</span>
    </div>

    <?php if (empty($franchises)): ?>
        <section class="empty-state">
            <div class="empty-icon"><i class="fa-solid fa-store-slash"></i></div>
            <h3>No Franchise Applications Yet</h3>
            <p>There are currently no registered franchise businesses in your HABHAB platform.</p>
        </section>
    <?php else: ?>
        <section class="franchise-list">
            <?php foreach ($franchises as $f): ?>
                <?php
                    $status = normalizeFranchiseStatus($f['status'] ?? 'pending');
                    $statusLabels = [
                        'pending'  => 'Pending Review',
                        'active'   => 'Active Store',
                        'rejected' => 'Rejected',
                        'blocked'  => 'Blocked'
                    ];
                    $statusIcons = [
                        'pending'  => 'fa-clock',
                        'active'   => 'fa-circle-check',
                        'rejected' => 'fa-circle-xmark',
                        'blocked'  => 'fa-ban'
                    ];
                    $statusLabel = $statusLabels[$status] ?? ucfirst($status);
                    $statusIcon = $statusIcons[$status] ?? 'fa-circle-info';

                    $rawDoc = trim((string) (
                        ($f['business_permit_path'] ?? '')
                        ?: ($f['business_document'] ?? '')
                        ?: ($f['proof_document'] ?? '')
                        ?: ($f['document'] ?? '')
                        ?: ($f['permit_file'] ?? '')
                        ?: ($f['document_path'] ?? '')
                    ));

                    $docUrl = '';
                    $docExt = '';
                    if ($rawDoc !== '') {
                        $docUrl = 'view_franchise_proof.php?id=' . (int) ($f['id'] ?? 0);

                        if (preg_match('/^data:(application\/pdf|image\/(?:jpeg|png|webp));base64,/i', $rawDoc, $mimeMatch)) {
                            $docExt = strtolower($mimeMatch[1]) === 'application/pdf'
                                ? 'pdf'
                                : (strtolower(substr($mimeMatch[1], 6)) === 'jpeg' ? 'jpg' : strtolower(substr($mimeMatch[1], 6)));
                        } else {
                            $docExt = strtolower(pathinfo(parse_url($rawDoc, PHP_URL_PATH) ?: $rawDoc, PATHINFO_EXTENSION));
                        }
                    }
                ?>
                <article class="franchise-card">
                    <div class="franchise-top">
                        <div class="franchise-identity">
                            <div class="franchise-icon"><i class="fa-solid fa-store"></i></div>
                            <div>
                                <h3><?= htmlspecialchars($f['name'] ?? 'Unnamed Franchise') ?></h3>
                                <div class="owner-email">
                                    <i class="fa-solid fa-user"></i>
                                    <?= htmlspecialchars($f['owner_name'] ?? 'Unknown Owner') ?>
                                    &nbsp;•&nbsp;
                                    <?= htmlspecialchars($f['owner_email'] ?? '') ?>
                                </div>
                            </div>
                        </div>
                        <span class="status-badge status-<?= htmlspecialchars($status) ?>">
                            <i class="fa-solid <?= htmlspecialchars($statusIcon) ?>"></i>
                            <?= htmlspecialchars($statusLabel) ?>
                        </span>
                    </div>

                    <div class="franchise-info">
                        <div class="info-item">
                            <i class="fa-solid fa-location-dot"></i>
                            <div>
                                <small>Business Address</small>
                                <strong><?= htmlspecialchars($f['address'] ?? 'No address provided') ?></strong>
                            </div>
                        </div>
                        <div class="info-item">
                            <i class="fa-solid fa-user-tie"></i>
                            <div>
                                <small>Franchise Owner</small>
                                <strong><?= htmlspecialchars($f['owner_name'] ?? 'Unknown') ?></strong>
                            </div>
                        </div>
                        <div class="info-item">
                            <i class="fa-solid fa-file-shield"></i>
                            <div>
                                <small>Business Proof / Document</small>
                                <?php if ($docUrl !== ''): ?>
                                    <div class="doc-preview-box">
                                        <?php if (in_array($docExt, ['jpg', 'jpeg', 'png', 'webp'], true)): ?>
                                            <a href="<?= htmlspecialchars($docUrl) ?>" target="_blank" title="Click to view full image">
                                                <img src="<?= htmlspecialchars($docUrl) ?>" alt="Proof" class="doc-thumb">
                                            </a>
                                        <?php endif; ?>
                                        <a href="<?= htmlspecialchars($docUrl) ?>" target="_blank" class="doc-btn">
                                            <i class="fa-solid <?= $docExt === 'pdf' ? 'fa-file-pdf' : 'fa-eye' ?>"></i>
                                            View Proof (<?= strtoupper($docExt ?: 'FILE') ?>)
                                        </a>
                                    </div>
                                <?php else: ?>
                                    <span class="doc-missing">No document uploaded</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <div class="franchise-actions">
                        <?php if ($status === 'pending'): ?>
                            <form method="POST" onsubmit="return confirm('✅ Approve this franchise?');">
                                <input type="hidden" name="id" value="<?= (int)$f['id'] ?>">
                                <button type="submit" name="action" value="approve" class="action-btn approve-btn">
                                    <i class="fa-solid fa-check"></i> Approve
                                </button>
                            </form>
                            <form method="POST" onsubmit="return confirm('❌ Reject this application?');">
                                <input type="hidden" name="id" value="<?= (int)$f['id'] ?>">
                                <button type="submit" name="action" value="reject" class="action-btn reject-btn">
                                    <i class="fa-solid fa-xmark"></i> Reject
                                </button>
                            </form>
                        <?php elseif ($status === 'active'): ?>
                            <form method="POST" onsubmit="return confirm('🚫 Block this store? Customers will no longer see it.');">
                                <input type="hidden" name="id" value="<?= (int)$f['id'] ?>">
                                <button type="submit" name="action" value="block" class="action-btn block-btn">
                                    <i class="fa-solid fa-ban"></i> Block
                                </button>
                            </form>
                        <?php elseif ($status === 'blocked'): ?>
                            <form method="POST" onsubmit="return confirm('🔓 Unblock this store and set it back to Active?');">
                                <input type="hidden" name="id" value="<?= (int)$f['id'] ?>">
                                <button type="submit" name="action" value="unblock" class="action-btn unblock-btn">
                                    <i class="fa-solid fa-unlock"></i> Unblock
                                </button>
                            </form>
                        <?php endif; ?>

                        <form method="POST" onsubmit="return confirm('⚠️ WARNING: This will PERMANENTLY delete this store. Cannot be undone! Continue?');">
                            <input type="hidden" name="id" value="<?= (int)$f['id'] ?>">
                            <button type="submit" name="action" value="delete" class="action-btn delete-btn">
                                <i class="fa-solid fa-trash"></i> Delete
                            </button>
                        </form>
                    </div>
                </article>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>

    <div class="back-link">
        <a href="index.php"><i class="fa-solid fa-arrow-left"></i> Back to Admin Dashboard</a>
    </div>

</main>

</body>
</html>
