<?php
ob_start();
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once '../includes/helpers.php';
require_once '../config/db_connect.php';

if (isset($_GET['action']) && $_GET['action'] === 'logout') {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    session_destroy();

    $target = file_exists('../login.php') ? '../login.php' : '../index.php';
    header('Location: ' . $target);
    exit;
}

require_login();
require_role(['franchisee']);

$user_id = (int) ($_SESSION['user_id'] ?? 0);
$owner_name = (string) ($_SESSION['name'] ?? $_SESSION['full_name'] ?? 'Franchise Owner');

$stmt = $pdo->prepare("SELECT * FROM franchises WHERE owner_id = ? LIMIT 1");
$stmt->execute([$user_id]);
$franchise = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$franchise) {
    header('Location: index.php');
    exit;
}

$franchise_id = (int) ($franchise['id'] ?? 0);
$franchise_name = (string) ($franchise['name'] ?? 'My Franchise');

$flashSuccess = '';
$flashError = '';

try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS delivery_receipt_reports (
            id INT AUTO_INCREMENT PRIMARY KEY,
            order_id INT NOT NULL,
            franchise_id INT NOT NULL DEFAULT 0,
            driver_id INT NOT NULL DEFAULT 0,
            rider_user_id INT NULL,
            rider_name VARCHAR(150) NOT NULL,
            customer_name VARCHAR(150) NOT NULL,
            customer_phone VARCHAR(60) NULL,
            delivery_address TEXT NOT NULL,
            payment_method VARCHAR(100) NULL,
            total_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            receipt_note TEXT NULL,
            sent_to_franchise TINYINT(1) NOT NULL DEFAULT 0,
            sent_at DATETIME NULL,
            UNIQUE KEY uq_order_receipt (order_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $repColsStmt = $pdo->query("SHOW COLUMNS FROM delivery_receipt_reports");
    $repCols = array_column($repColsStmt->fetchAll(PDO::FETCH_ASSOC), 'Field');
    if (!in_array('sent_to_franchise', $repCols, true)) {
        $pdo->exec("ALTER TABLE delivery_receipt_reports ADD COLUMN sent_to_franchise TINYINT(1) NOT NULL DEFAULT 0");
    }
    if (!in_array('sent_at', $repCols, true)) {
        $pdo->exec("ALTER TABLE delivery_receipt_reports ADD COLUMN sent_at DATETIME NULL");
    }
} catch (Throwable $e) {
    error_log('delivery_receipt_reports init error: ' . $e->getMessage());
}

$orderColsStmt = $pdo->query("SHOW COLUMNS FROM orders");
$orderColsRows = $orderColsStmt->fetchAll(PDO::FETCH_ASSOC);
$orderCols = array_column($orderColsRows, 'Field');
$hasDriverId = in_array('driver_id', $orderCols, true);
$hasRiderId = in_array('rider_id', $orderCols, true);
$hasRiderMessage = in_array('rider_message', $orderCols, true);

$statusColumnType = '';
$statusEnumOptions = [];
foreach ($orderColsRows as $colRow) {
    if (($colRow['Field'] ?? '') === 'status') {
        $statusColumnType = (string) ($colRow['Type'] ?? '');
        if (preg_match('/^enum\((.+)\)$/i', trim($statusColumnType), $mEnum)) {
            preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'/", $mEnum[1], $mVals);
            foreach ($mVals[1] ?? [] as $ev) {
                $statusEnumOptions[] = stripcslashes($ev);
            }
        }
        break;
    }
}

$allowedFranchiseStatuses = [
    'Confirm Order',
    'Prepairing Order',
    'Ready to pick up',
];

function normalizeFranchiseStage(string $raw): string
{
    $norm = strtolower(trim(str_replace(['_', '-'], ' ', $raw)));
    if (in_array($norm, ['confirm order', 'confirmed', 'confirm', 'accepted'], true)) {
        return 'confirm';
    }
    if (in_array($norm, ['prepairing order', 'preparing order', 'preparing', 'prepairing', 'cooking'], true)) {
        return 'preparing';
    }
    if (in_array($norm, ['ready to pick up', 'ready for pickup', 'ready', 'for pickup'], true)) {
        return 'ready';
    }
    return '';
}

function resolveDbStatusValue(string $requestedStatus, array $enumOptions): string
{
    $req = trim($requestedStatus);
    $stage = normalizeFranchiseStage($req);

    if (empty($enumOptions)) {
        return $req;
    }

    foreach ($enumOptions as $opt) {
        if (strcasecmp($opt, $req) === 0) {
            return $opt;
        }
        if ($stage !== '' && normalizeFranchiseStage($opt) === $stage) {
            return $opt;
        }
    }

    $candidatesByStage = [
        'confirm' => ['Confirm Order', 'Confirmed', 'confirmed', 'accepted'],
        'preparing' => ['Prepairing Order', 'Preparing Order', 'Preparing', 'Prepairing', 'preparing', 'cooking'],
        'ready' => ['Ready to pick up', 'ready_to_pickup', 'Ready for Pickup', 'ready_for_pickup', 'ready', 'for_pickup'],
    ];

    foreach ($candidatesByStage[$stage] ?? [] as $cand) {
        foreach ($enumOptions as $opt) {
            if (strcasecmp($opt, $cand) === 0) {
                return $opt;
            }
        }
    }

    return $req;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postAction = (string) ($_POST['action'] ?? '');
    $targetOrderId = (int) ($_POST['order_id'] ?? 0);
    $newStatusInput = trim((string) ($_POST['status'] ?? ''));

    if ($postAction === 'update_status' && $targetOrderId > 0 && $newStatusInput !== '') {
        $stage = normalizeFranchiseStage($newStatusInput);
        if ($stage === '') {
            $flashError = "Hindi pinapayagan ang napiling status para sa Franchise.";
        } else {
            $chkOrder = $pdo->prepare("SELECT id FROM orders WHERE id = ? AND franchise_id = ? LIMIT 1");
            $chkOrder->execute([$targetOrderId, $franchise_id]);
            if ($chkOrder->fetch()) {
                $dbStatusToSave = resolveDbStatusValue($newStatusInput, $statusEnumOptions);
                $upd = $pdo->prepare("UPDATE orders SET status = ? WHERE id = ? AND franchise_id = ?");
                $upd->execute([$dbStatusToSave, $targetOrderId, $franchise_id]);
                $flashSuccess = "Na-update ang status ng Order #{$targetOrderId} sa: " . strtoupper(str_replace('_', ' ', $dbStatusToSave)) . ".";
            } else {
                $flashError = "Hindi nahanap ang Order #{$targetOrderId} sa tindahan mo.";
            }
        }
    }
}

$filterStatus = strtolower(trim((string) ($_GET['status'] ?? 'all')));
$selectedOrderId = isset($_GET['order_id']) ? (int) $_GET['order_id'] : 0;

$countStmt = $pdo->prepare("SELECT status, COUNT(*) AS cnt FROM orders WHERE franchise_id = ? GROUP BY status");
$countStmt->execute([$franchise_id]);
$statusCounts = [
    'all' => 0,
    'pending' => 0,
    'confirmed' => 0,
    'preparing' => 0,
    'ready' => 0,
    'delivered' => 0,
];
foreach ($countStmt->fetchAll(PDO::FETCH_ASSOC) as $cRow) {
    $stRawRow = (string) ($cRow['status'] ?? '');
    $stNorm = strtolower(trim(str_replace(['_', '-'], ' ', $stRawRow)));
    $stageRow = normalizeFranchiseStage($stRawRow);
    $cntVal = (int) ($cRow['cnt'] ?? 0);
    $statusCounts['all'] += $cntVal;

    if ($stNorm === 'pending' || $stNorm === 'waiting') {
        $statusCounts['pending'] += $cntVal;
    } elseif ($stageRow === 'confirm') {
        $statusCounts['confirmed'] += $cntVal;
    } elseif ($stageRow === 'preparing') {
        $statusCounts['preparing'] += $cntVal;
    } elseif ($stageRow === 'ready') {
        $statusCounts['ready'] += $cntVal;
    } elseif (in_array($stNorm, ['delivered', 'completed'], true)) {
        $statusCounts['delivered'] += $cntVal;
    }
}

$whereSql = "o.franchise_id = ?";
$params = [$franchise_id];

if ($filterStatus === 'pending') {
    $whereSql .= " AND LOWER(TRIM(REPLACE(REPLACE(o.status, '_', ' '), '-', ' '))) IN ('pending', 'waiting')";
} elseif ($filterStatus === 'confirmed') {
    $whereSql .= " AND LOWER(TRIM(REPLACE(REPLACE(o.status, '_', ' '), '-', ' '))) IN ('confirm order', 'confirmed', 'confirm', 'accepted')";
} elseif ($filterStatus === 'preparing') {
    $whereSql .= " AND LOWER(TRIM(REPLACE(REPLACE(o.status, '_', ' '), '-', ' '))) IN ('prepairing order', 'preparing order', 'preparing', 'prepairing', 'cooking')";
} elseif ($filterStatus === 'ready') {
    $whereSql .= " AND LOWER(TRIM(REPLACE(REPLACE(o.status, '_', ' '), '-', ' '))) IN ('ready to pick up', 'ready for pickup', 'ready', 'for pickup')";
} elseif ($filterStatus === 'delivered') {
    $whereSql .= " AND LOWER(TRIM(REPLACE(REPLACE(o.status, '_', ' '), '-', ' '))) IN ('delivered', 'completed')";
}

$extraJoins = "";
$extraSelects = [];

$driverIdExpr = "COALESCE(NULLIF(r.driver_id, 0), 0)";
$driverNameExpr = "NULLIF(TRIM(r.rider_name), '')";

if ($hasDriverId) {
    $driverIdExpr = "COALESCE(NULLIF(r.driver_id, 0), NULLIF(o.driver_id, 0), 0)";
    $ddCheck = $pdo->query("SHOW TABLES LIKE 'delivery_drivers'");
    if ($ddCheck && $ddCheck->fetch()) {
        $ddColsStmt = $pdo->query("SHOW COLUMNS FROM delivery_drivers");
        $ddCols = array_column($ddColsStmt->fetchAll(PDO::FETCH_ASSOC), 'Field');
        $ddCandidates = ["NULLIF(TRIM(r.rider_name), '')"];
        if (in_array('full_name', $ddCols, true)) {
            $ddCandidates[] = "NULLIF(TRIM(dd.full_name), '')";
        }
        if (in_array('name', $ddCols, true)) {
            $ddCandidates[] = "NULLIF(TRIM(dd.name), '')";
        }
        $extraJoins .= " LEFT JOIN delivery_drivers dd ON dd.id = COALESCE(NULLIF(r.driver_id, 0), NULLIF(o.driver_id, 0))";
        $driverNameExpr = "COALESCE(" . implode(', ', $ddCandidates) . ")";
    }
}

$custFk = in_array('user_id', $orderCols, true) ? 'user_id' : (in_array('customer_id', $orderCols, true) ? 'customer_id' : null);
if ($custFk) {
    $uCheck = $pdo->query("SHOW TABLES LIKE 'users'");
    if ($uCheck && $uCheck->fetch()) {
        $uColsStmt = $pdo->query("SHOW COLUMNS FROM users");
        $uCols = array_column($uColsStmt->fetchAll(PDO::FETCH_ASSOC), 'Field');
        $uNameCols = [];
        foreach (['full_name', 'name', 'username'] as $uc) {
            if (in_array($uc, $uCols, true)) {
                $uNameCols[] = "NULLIF(TRIM(u.{$uc}), '')";
            }
        }
        if (!empty($uNameCols)) {
            $extraJoins .= " LEFT JOIN users u ON u.id = o.{$custFk}";
            $extraSelects[] = "COALESCE(" . implode(', ', $uNameCols) . ") AS joined_customer_name";
        }
        if (in_array('phone', $uCols, true)) {
            $extraSelects[] = "NULLIF(TRIM(u.phone), '') AS joined_customer_phone";
        }
    }
}

$extraSelectSql = !empty($extraSelects) ? (', ' . implode(', ', $extraSelects)) : '';

$ordersSql = "
    SELECT
        o.*,
        r.id AS receipt_report_id,
        {$driverIdExpr} AS resolved_driver_id,
        {$driverNameExpr} AS resolved_rider_name,
        r.customer_name AS report_customer_name,
        r.customer_phone AS report_customer_phone,
        r.delivery_address AS report_delivery_address,
        r.payment_method AS report_payment_method,
        r.total_amount AS report_total_amount,
        r.receipt_note AS report_receipt_note,
        COALESCE(r.sent_to_franchise, 0) AS receipt_sent_to_franchise,
        r.sent_at AS receipt_sent_at
        {$extraSelectSql}
    FROM orders o
    LEFT JOIN delivery_receipt_reports r ON r.order_id = o.id
    {$extraJoins}
    WHERE {$whereSql}
    ORDER BY o.id DESC
    LIMIT 60
";

$ordStmt = $pdo->prepare($ordersSql);
$ordStmt->execute($params);
$orders = $ordStmt->fetchAll(PDO::FETCH_ASSOC);

$itemsByOrderId = [];
$orderIds = [];
foreach ($orders as $ordRow) {
    $oid = (int) ($ordRow['id'] ?? 0);
    if ($oid > 0) {
        $orderIds[$oid] = $oid;
    }
}

if (!empty($orderIds)) {
    $oiCheck = $pdo->query("SHOW TABLES LIKE 'order_items'");
    if ($oiCheck && $oiCheck->fetch()) {
        $oiColsStmt = $pdo->query("SHOW COLUMNS FROM order_items");
        $oiCols = array_column($oiColsStmt->fetchAll(PDO::FETCH_ASSOC), 'Field');

        if (in_array('order_id', $oiCols, true)) {
            $sqlItems = "SELECT oi.*";
            $joins = "";
            if (in_array('food_id', $oiCols, true)) {
                $foodsCheck = $pdo->query("SHOW TABLES LIKE 'foods'");
                if ($foodsCheck && $foodsCheck->fetch()) {
                    $sqlItems .= ", f.name AS food_name, f.price AS food_price";
                    $joins .= " LEFT JOIN foods f ON oi.food_id = f.id";
                }
            } elseif (in_array('menu_id', $oiCols, true)) {
                $menuCheck = $pdo->query("SHOW TABLES LIKE 'menu'");
                if ($menuCheck && $menuCheck->fetch()) {
                    $sqlItems .= ", m.name AS menu_name, m.price AS menu_price";
                    $joins .= " LEFT JOIN menu m ON oi.menu_id = m.id";
                }
            }
            $idList = array_values($orderIds);
            $placeholders = implode(',', array_fill(0, count($idList), '?'));
            $sqlItems .= " FROM order_items oi {$joins} WHERE oi.order_id IN ({$placeholders})";
            $itStmt = $pdo->prepare($sqlItems);
            $itStmt->execute($idList);
            foreach ($itStmt->fetchAll(PDO::FETCH_ASSOC) as $itRow) {
                $pid = (int) ($itRow['order_id'] ?? 0);
                $itemsByOrderId[$pid][] = $itRow;
            }
        }
    }
}

function isGenericCustomerLabel(string $val): bool
{
    $low = strtolower(trim($val));
    return $low === '' || in_array($low, ['customer', 'guest', 'n/a', 'none', 'null'], true);
}

function getOrderCustomerName(array $ord): string
{
    foreach (['customer_name', 'recipient_name', 'full_name', 'buyer_name', 'name', 'joined_customer_name', 'report_customer_name'] as $k) {
        $cand = trim((string) ($ord[$k] ?? ''));
        if (!isGenericCustomerLabel($cand)) {
            return $cand;
        }
    }
    return 'Customer';
}

function getOrderCustomerPhone(array $ord): string
{
    foreach (['customer_phone', 'contact_number', 'phone', 'mobile', 'contact_no', 'joined_customer_phone', 'report_customer_phone'] as $k) {
        $val = trim((string) ($ord[$k] ?? ''));
        if ($val !== '') {
            return $val;
        }
    }
    return '';
}

function getOrderAddressText(array $ord): string
{
    foreach (['delivery_address', 'address', 'customer_address', 'shipping_address', 'report_delivery_address'] as $k) {
        $val = trim((string) ($ord[$k] ?? ''));
        if ($val !== '') {
            return $val;
        }
    }
    return '-';
}

function getOrderSpecificRider(array $ord): array
{
    $driverId = (int) ($ord['resolved_driver_id'] ?? 0);
    $riderName = '';
    if (!empty($ord['resolved_rider_name']) && trim((string) $ord['resolved_rider_name']) !== '') {
        $riderName = trim((string) $ord['resolved_rider_name']);
    } elseif ($driverId > 0) {
        $riderName = "Driver #{$driverId}";
    }

    return [
        'driver_id' => $driverId,
        'rider_name' => $riderName,
        'has_rider' => ($riderName !== '' || $driverId > 0),
    ];
}

// Ipakita lamang ang receipt sa Franchise kapag aktwal na sine-send ng rider (sent_to_franchise = 1)
function isOrderReceiptSent(array $ord): bool
{
    return !empty($ord['receipt_sent_to_franchise']) && (int) $ord['receipt_sent_to_franchise'] === 1;
}

$receiptPayloads = [];
foreach ($orders as $ord) {
    $oid = (int) ($ord['id'] ?? 0);
    if ($oid <= 0 || !isOrderReceiptSent($ord)) {
        continue;
    }
    $riderInfo = getOrderSpecificRider($ord);
    $rawItems = $itemsByOrderId[$oid] ?? [];
    $formattedItems = [];
    $sumItems = 0.0;
    foreach ($rawItems as $ri) {
        $iName = (string) ($ri['item_name'] ?? $ri['food_name'] ?? $ri['menu_name'] ?? $ri['name'] ?? 'Order Item');
        $iQty = (int) ($ri['quantity'] ?? $ri['qty'] ?? 1);
        $iUnit = (float) ($ri['price'] ?? $ri['food_price'] ?? $ri['menu_price'] ?? 0);
        $iSub = isset($ri['subtotal']) ? (float) $ri['subtotal'] : ($iUnit * $iQty);
        $sumItems += $iSub;
        $formattedItems[] = [
            'name' => $iName,
            'qty' => $iQty,
            'subtotal' => $iSub,
        ];
    }
    $ordTotal = (float) ($ord['report_total_amount'] ?? $ord['total_amount'] ?? 0);
    if ($ordTotal <= 0) {
        $ordTotal = $sumItems;
    }

    $receiptPayloads[$oid] = [
        'order_id' => $oid,
        'ref_code' => 'HABHAB-' . str_pad((string) $oid, 6, '0', STR_PAD_LEFT),
        'status' => (string) ($ord['status'] ?? 'Pending'),
        'rider_name' => $riderInfo['rider_name'] !== '' ? $riderInfo['rider_name'] : 'Unassigned Rider',
        'driver_id' => $riderInfo['driver_id'],
        'customer_name' => getOrderCustomerName($ord),
        'customer_phone' => getOrderCustomerPhone($ord),
        'delivery_address' => getOrderAddressText($ord),
        'payment_method' => (string) ($ord['report_payment_method'] ?? $ord['payment_method'] ?? 'COD / Standard'),
        'total_amount' => $ordTotal,
        'sent_to_franchise' => true,
        'sent_at' => (string) ($ord['receipt_sent_at'] ?? ''),
        'receipt_note' => (string) ($ord['report_receipt_note'] ?? ''),
        'items' => $formattedItems,
    ];
}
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
    <meta name="format-detection" content="telephone=no">
    <title>Order Management | <?= htmlspecialchars($franchise_name, ENT_QUOTES, 'UTF-8') ?> - HABHAB</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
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
            --touch-min: 42px;
        }

        *, *::before, *::after {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            -webkit-tap-highlight-color: transparent;
        }

        html {
            scroll-behavior: smooth;
        }

        body {
            background:
                radial-gradient(circle at 15% 10%, rgba(216, 190, 138, 0.08), transparent 36%),
                radial-gradient(circle at 88% 22%, rgba(216, 190, 138, 0.04), transparent 34%),
                var(--bg-main);
            color: var(--text-primary);
            min-height: 100dvh;
            line-height: 1.5;
            overflow-x: clip;
            padding-bottom: calc(1.5rem + env(safe-area-inset-bottom));
        }

        a, button, select {
            touch-action: manipulation;
        }

        a:focus-visible, button:focus-visible, select:focus-visible {
            outline: 2px solid var(--accent);
            outline-offset: 2px;
        }

        /* TOP BAR */
        .top-bar {
            position: sticky;
            top: 0;
            z-index: 90;
            background: rgba(14, 14, 14, 0.9);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            border-bottom: 1px solid var(--border-subtle);
            padding: calc(10px + env(safe-area-inset-top)) clamp(14px, 4vw, 32px) 10px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        .brand-link {
            color: var(--text-primary);
            text-decoration: none;
            font-weight: 900;
            font-size: clamp(0.96rem, 2.2vw, 1.08rem);
            letter-spacing: 0.06em;
            min-height: var(--touch-min);
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .brand-link i {
            color: var(--accent);
        }

        .brand-link::after {
            content: "";
            width: 5px;
            height: 5px;
            border-radius: 50%;
            background: var(--accent);
            display: inline-block;
            margin-left: 2px;
        }

        .top-actions {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
            font-size: 0.82rem;
            color: var(--text-secondary);
        }

        .owner-chip {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            min-height: var(--touch-min);
            padding: 6px 12px;
            border-radius: 10px;
            background: rgba(255, 255, 255, 0.04);
            border: 1px solid var(--border-subtle);
            color: var(--text-primary);
            font-weight: 600;
            font-size: 0.78rem;
            max-width: 220px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .owner-chip i {
            color: var(--accent);
            flex-shrink: 0;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            min-height: var(--touch-min);
            padding: 8px 14px;
            border-radius: 10px;
            border: 1px solid var(--border-subtle);
            background: var(--bg-elevated);
            color: var(--text-primary);
            font-size: 0.78rem;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
            white-space: nowrap;
            transition: background 0.2s ease, border-color 0.2s ease, color 0.2s ease, transform 0.15s ease;
        }

        .btn:hover {
            background: var(--bg-card-hover);
            border-color: var(--border-strong);
            color: var(--accent);
        }

        .btn-primary {
            background: var(--accent);
            color: var(--accent-ink);
            border-color: var(--accent);
        }

        .btn-primary:hover {
            background: var(--accent-hover);
            border-color: var(--accent-hover);
            color: var(--accent-ink);
            transform: translateY(-1px);
        }

        .btn-success {
            background: var(--success-bg);
            color: var(--success);
            border-color: var(--success-border);
        }

        .btn-success:hover {
            background: rgba(74, 222, 128, 0.22);
            border-color: var(--success);
            color: #bbf7d0;
        }

        /* MAIN WRAPPER */
        .wrapper {
            width: min(92%, 1320px);
            margin: 0 auto;
            padding: clamp(1.25rem, 3.5vw, 2.4rem) 0 clamp(2.75rem, 5.5vw, 4rem);
        }

        .alert {
            padding: 12px 16px;
            border-radius: 12px;
            margin-bottom: 1.2rem;
            font-size: 0.84rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 9px;
            overflow-wrap: anywhere;
        }

        .alert-success {
            background: var(--success-bg);
            border: 1px solid var(--success-border);
            color: var(--success);
        }

        .alert-error {
            background: var(--danger-bg);
            border: 1px solid var(--danger-border);
            color: var(--danger);
        }

        /* SUMMARY STRIP */
        .summary-strip {
            display: grid;
            grid-template-columns: repeat(5, minmax(0, 1fr));
            gap: 12px;
            margin-bottom: clamp(1.35rem, 3vw, 2rem);
        }

        .sum-card {
            position: relative;
            overflow: hidden;
            background: linear-gradient(180deg, rgba(255, 255, 255, 0.02) 0%, rgba(255, 255, 255, 0) 100%), var(--bg-card);
            border: 1px solid var(--border-subtle);
            border-radius: 16px;
            padding: clamp(14px, 2.2vw, 18px);
            box-shadow: 0 16px 36px rgba(0, 0, 0, 0.3);
            transition: transform 0.22s ease, border-color 0.22s ease, background 0.22s ease;
        }

        .sum-card:hover {
            transform: translateY(-3px);
            border-color: var(--border-strong);
            background: var(--bg-card-hover);
        }

        .sum-num {
            font-size: clamp(1.35rem, 2.4vw, 1.8rem);
            font-weight: 800;
            color: var(--accent);
            line-height: 1.15;
            font-variant-numeric: tabular-nums;
        }

        .sum-lbl {
            font-size: 0.68rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: var(--text-secondary);
            margin-top: 5px;
        }

        /* SECTION HEADER */
        .section-head {
            position: relative;
            overflow: hidden;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 14px;
            margin-bottom: 1.1rem;
            padding: clamp(1.1rem, 2.5vw, 1.45rem);
            background:
                linear-gradient(135deg, rgba(255, 255, 255, 0.035) 0%, rgba(216, 190, 138, 0.04) 100%),
                var(--bg-card);
            border: 1px solid var(--border-subtle);
            border-radius: 18px;
            flex-wrap: wrap;
        }

        .section-head::before {
            content: "";
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 1px;
            background: linear-gradient(90deg, transparent, rgba(216, 190, 138, 0.45), transparent);
            pointer-events: none;
        }

        .section-head h1 {
            font-size: clamp(1.2rem, 2.4vw, 1.55rem);
            font-weight: 800;
            letter-spacing: -0.02em;
            color: var(--text-primary);
        }

        .section-head p {
            font-size: 0.82rem;
            color: var(--text-secondary);
            margin-top: 3px;
        }

        .count-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            min-height: 36px;
            padding: 6px 14px;
            border-radius: 999px;
            background: var(--accent-soft);
            border: 1px solid var(--border-strong);
            color: var(--accent);
            font-size: 0.75rem;
            font-weight: 700;
            white-space: nowrap;
        }

        /* FILTER TABS */
        .filter-tabs {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            margin-bottom: 1.3rem;
        }

        .tab-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 38px;
            padding: 7px 15px;
            border-radius: 999px;
            font-size: 0.78rem;
            font-weight: 700;
            text-decoration: none;
            background: var(--bg-card);
            color: var(--text-secondary);
            border: 1px solid var(--border-subtle);
            white-space: nowrap;
            transition: background 0.2s ease, color 0.2s ease, border-color 0.2s ease;
        }

        .tab-btn:hover {
            border-color: var(--border-strong);
            color: var(--accent);
        }

        .tab-btn.active {
            background: var(--accent);
            color: var(--accent-ink);
            border-color: var(--accent);
        }

        /* ORDER CARDS */
        .order-card {
            background: linear-gradient(180deg, rgba(255, 255, 255, 0.018) 0%, rgba(255, 255, 255, 0) 100%), var(--bg-card);
            border: 1px solid var(--border-subtle);
            border-radius: 18px;
            padding: clamp(1.05rem, 2.6vw, 1.5rem);
            margin-bottom: 1.1rem;
            box-shadow: 0 16px 36px rgba(0, 0, 0, 0.32);
            transition: border-color 0.22s ease, background 0.22s ease;
        }

        .order-card:hover {
            border-color: var(--border-strong);
            background: var(--bg-card-hover);
        }

        .order-card.highlighted {
            border-color: var(--success);
            box-shadow: 0 0 0 2px rgba(74, 222, 128, 0.22);
        }

        .order-top {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 1rem;
            padding-bottom: 0.85rem;
            border-bottom: 1px solid var(--border-subtle);
        }

        .order-title {
            font-size: clamp(1rem, 2vw, 1.12rem);
            font-weight: 800;
            color: var(--text-primary);
        }

        .order-date {
            font-size: 0.75rem;
            color: var(--text-muted);
            margin-top: 2px;
            font-variant-numeric: tabular-nums;
        }

        .badge-delivered {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 12px;
            border-radius: 999px;
            font-size: 0.7rem;
            font-weight: 800;
            letter-spacing: 0.04em;
            background: var(--success-bg);
            color: var(--success);
            border: 1px solid var(--success-border);
            white-space: nowrap;
        }

        .badge-status {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 12px;
            border-radius: 999px;
            font-size: 0.7rem;
            font-weight: 800;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            background: var(--accent-soft);
            color: var(--accent);
            border: 1px solid var(--border-strong);
            white-space: nowrap;
        }

        .order-cols {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 14px;
            font-size: 0.84rem;
            margin-bottom: 1rem;
        }

        .order-cols > div {
            min-width: 0;
            padding: 10px 12px;
            border-radius: 12px;
            background: rgba(255, 255, 255, 0.018);
            border: 1px solid rgba(255, 255, 255, 0.05);
        }

        .col-title {
            font-size: 0.65rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.1em;
            color: var(--text-muted);
            margin-bottom: 4px;
        }

        .col-primary {
            font-weight: 700;
            color: var(--text-primary);
            overflow-wrap: anywhere;
        }

        .col-sub {
            color: var(--text-secondary);
            font-size: 0.77rem;
            margin-top: 4px;
            display: flex;
            align-items: flex-start;
            gap: 6px;
            overflow-wrap: anywhere;
        }

        .col-sub i {
            margin-top: 3px;
            color: var(--text-muted);
            flex-shrink: 0;
        }

        .col-rider {
            color: var(--accent);
            font-size: 0.77rem;
            margin-top: 4px;
            display: flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
            overflow-wrap: anywhere;
        }

        .col-pay {
            color: var(--success);
            font-size: 0.73rem;
            font-weight: 600;
            margin-top: 4px;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .items-box {
            background: rgba(14, 14, 14, 0.75);
            border: 1px solid var(--border-subtle);
            border-radius: 12px;
            padding: clamp(11px, 2.2vw, 15px);
            margin-bottom: 0.95rem;
            font-size: 0.84rem;
        }

        .item-line {
            display: flex;
            justify-content: space-between;
            align-items: baseline;
            gap: 12px;
            padding: 5px 0;
            color: var(--text-primary);
        }

        .item-line + .item-line {
            border-top: 1px dashed rgba(255, 255, 255, 0.06);
        }

        .item-line span {
            overflow-wrap: anywhere;
        }

        .item-line strong {
            color: var(--accent);
            font-weight: 700;
            white-space: nowrap;
            font-variant-numeric: tabular-nums;
        }

        .receipt-sent-banner {
            background: var(--success-bg);
            border: 1px solid var(--success-border);
            border-radius: 12px;
            padding: 11px 14px;
            margin-bottom: 0.95rem;
            font-size: 0.79rem;
            color: #dcfce7;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
        }

        .receipt-sent-banner > div {
            flex: 1 1 260px;
            min-width: 0;
            overflow-wrap: anywhere;
        }

        .receipt-awaiting-banner {
            background: var(--accent-soft);
            border: 1px solid var(--border-strong);
            border-radius: 12px;
            padding: 11px 14px;
            margin-bottom: 0.95rem;
            font-size: 0.79rem;
            color: var(--accent);
            display: flex;
            align-items: center;
            gap: 8px;
            overflow-wrap: anywhere;
        }

        .order-foot {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
            padding-top: 10px;
            border-top: 1px solid var(--border-subtle);
        }

        .total-amt {
            font-size: clamp(1.15rem, 2.2vw, 1.35rem);
            font-weight: 800;
            color: var(--accent);
            margin-top: 2px;
            font-variant-numeric: tabular-nums;
        }

        .foot-actions {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            align-items: center;
        }

        .status-form {
            display: flex;
            gap: 8px;
            align-items: center;
            flex-wrap: wrap;
        }

        .status-select {
            min-height: var(--touch-min);
            background: var(--bg-elevated);
            color: var(--text-primary);
            border: 1px solid var(--border-subtle);
            border-radius: 10px;
            padding: 8px 12px;
            font-size: 0.8rem;
            font-weight: 600;
            outline: none;
            transition: border-color 0.2s ease;
        }

        .status-select:focus {
            border-color: var(--accent);
        }

        .delivered-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            min-height: var(--touch-min);
            padding: 8px 13px;
            border-radius: 10px;
            background: var(--bg-elevated);
            border: 1px solid var(--border-subtle);
            color: var(--text-secondary);
            font-size: 0.78rem;
            font-weight: 700;
        }

        /* MODAL */
        .modal-bg {
            display: none;
            position: fixed;
            inset: 0;
            z-index: 9999;
            background: rgba(0, 0, 0, 0.82);
            backdrop-filter: blur(6px);
            -webkit-backdrop-filter: blur(6px);
            padding: calc(14px + env(safe-area-inset-top)) calc(14px + env(safe-area-inset-right)) calc(14px + env(safe-area-inset-bottom)) calc(14px + env(safe-area-inset-left));
            align-items: center;
            justify-content: center;
            overflow-y: auto;
        }

        .modal-bg.open {
            display: flex;
        }

        .modal-box {
            width: 100%;
            max-width: 680px;
            max-height: 90dvh;
            overflow-y: auto;
            -webkit-overflow-scrolling: touch;
            background: var(--bg-card);
            border: 1px solid var(--border-strong);
            border-radius: 18px;
            padding: clamp(1.1rem, 3vw, 1.65rem);
            box-shadow: 0 28px 70px rgba(0, 0, 0, 0.65);
        }

        .modal-head {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            margin-bottom: 14px;
            padding-bottom: 12px;
            border-bottom: 1px solid var(--border-subtle);
        }

        .modal-head h2 {
            font-size: clamp(0.98rem, 2vw, 1.1rem);
            font-weight: 800;
            color: var(--text-primary);
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .modal-head h2 i {
            color: var(--accent);
        }

        .modal-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px;
            font-size: 0.84rem;
            margin-bottom: 14px;
        }

        .modal-grid > div {
            min-width: 0;
            overflow-wrap: anywhere;
        }

        @media (max-width: 900px) {
            .summary-strip {
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }
        }

        @media (max-width: 640px) {
            .wrapper {
                width: 94%;
                padding: 0.95rem 0 2.35rem;
            }
            .top-bar {
                padding: calc(8px + env(safe-area-inset-top)) 14px 8px;
            }
            .summary-strip {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 8px;
                margin-bottom: 1rem;
            }
            .sum-card {
                padding: 11px 13px;
                border-radius: 14px;
            }
            .section-head {
                padding: 0.95rem 1rem;
                border-radius: 16px;
                margin-bottom: 0.9rem;
            }
            .filter-tabs {
                flex-wrap: nowrap;
                overflow-x: auto;
                -webkit-overflow-scrolling: touch;
                scrollbar-width: none;
                padding-bottom: 4px;
                margin-bottom: 1rem;
            }
            .filter-tabs::-webkit-scrollbar {
                display: none;
            }
            .modal-grid {
                grid-template-columns: 1fr;
            }
            .owner-chip {
                max-width: 145px;
            }
        }

        @media (max-width: 480px) {
            .order-card {
                padding: 0.95rem;
                border-radius: 16px;
                margin-bottom: 0.9rem;
            }
            .order-cols {
                gap: 9px;
            }
            .order-cols > div {
                padding: 8px 10px;
                border-radius: 10px;
            }
            .foot-actions,
            .status-form,
            .status-select,
            .status-form .btn,
            .receipt-sent-banner .btn {
                width: 100%;
            }
            .order-foot > div:first-child {
                width: 100%;
                display: flex;
                justify-content: space-between;
                align-items: center;
            }
        }
    </style>
</head>
<body>

<header class="top-bar">
    <a href="index.php" class="brand-link">
        <i class="fas fa-store"></i> HABHAB
    </a>
    <div class="top-actions">
        <a href="index.php" class="btn"><i class="fas fa-gauge"></i> Dashboard</a>
        <span class="owner-chip" title="<?= htmlspecialchars($owner_name, ENT_QUOTES, 'UTF-8') ?>"><i class="fas fa-user"></i> <?= htmlspecialchars($owner_name, ENT_QUOTES, 'UTF-8') ?></span>
        <a href="orders.php?action=logout" class="btn btn-primary"><i class="fas fa-right-from-bracket"></i> Logout</a>
    </div>
</header>

<main class="wrapper">
    <?php if ($flashSuccess !== ''): ?>
        <div class="alert alert-success"><i class="fas fa-circle-check"></i> <?= htmlspecialchars($flashSuccess, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>
    <?php if ($flashError !== ''): ?>
        <div class="alert alert-error"><i class="fas fa-circle-exclamation"></i> <?= htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <section class="summary-strip">
        <div class="sum-card">
            <div class="sum-num"><?= (int) $statusCounts['all'] ?></div>
            <div class="sum-lbl">All orders</div>
        </div>
        <div class="sum-card">
            <div class="sum-num"><?= (int) $statusCounts['pending'] ?></div>
            <div class="sum-lbl">Waiting</div>
        </div>
        <div class="sum-card">
            <div class="sum-num"><?= (int) $statusCounts['confirmed'] ?></div>
            <div class="sum-lbl">Accepted</div>
        </div>
        <div class="sum-card">
            <div class="sum-num"><?= (int) $statusCounts['ready'] ?></div>
            <div class="sum-lbl">For pickup</div>
        </div>
        <div class="sum-card">
            <div class="sum-num"><?= (int) $statusCounts['delivered'] ?></div>
            <div class="sum-lbl">Completed</div>
        </div>
    </section>

    <div class="section-head">
        <div>
            <h1>Recent Orders</h1>
            <p>Review customer orders, rider receipts, and delivery progress.</p>
        </div>
        <span class="count-pill"><?= count($orders) ?> Orders Shown</span>
    </div>

    <div class="filter-tabs" role="navigation" aria-label="Order status filter">
        <?php
            $tabs = [
                'all' => 'All Orders',
                'pending' => 'Pending',
                'confirmed' => 'Confirmed',
                'preparing' => 'Preparing',
                'ready' => 'Ready for Pickup',
                'delivered' => 'Delivered',
            ];
            foreach ($tabs as $tKey => $tLabel):
        ?>
            <a href="orders.php?status=<?= urlencode($tKey) ?>" class="tab-btn <?= $filterStatus === $tKey ? 'active' : '' ?>">
                <?= htmlspecialchars($tLabel, ENT_QUOTES, 'UTF-8') ?>
            </a>
        <?php endforeach; ?>
    </div>

    <?php if (empty($orders)): ?>
        <div class="order-card">
            <p style="color:var(--text-secondary);font-size:0.86rem;">Walang order na tumugma sa filter na ito.</p>
        </div>
    <?php else: ?>
        <?php foreach ($orders as $ord): ?>
            <?php
                $oid = (int) ($ord['id'] ?? 0);
                $refCode = 'HABHAB-' . str_pad((string) $oid, 6, '0', STR_PAD_LEFT);
                $custName = getOrderCustomerName($ord);
                $custPhone = getOrderCustomerPhone($ord);
                $delivAddr = getOrderAddressText($ord);
                $noteText = trim((string) ($ord['notes'] ?? $ord['order_note'] ?? $ord['special_instructions'] ?? 'N/A'));
                if ($noteText === '') {
                    $noteText = 'N/A';
                }
                $payMethod = strtoupper((string) ($ord['report_payment_method'] ?? $ord['payment_method'] ?? 'COD'));
                $payStatus = strtoupper((string) ($ord['payment_status'] ?? 'PAID'));
                $stRaw = (string) ($ord['status'] ?? 'Pending');
                $stNorm = strtolower(trim(str_replace(['_', '-'], ' ', $stRaw)));
                $stageCurrent = normalizeFranchiseStage($stRaw);
                $isDelivered = in_array($stNorm, ['delivered', 'completed'], true);

                $riderInfo = getOrderSpecificRider($ord);
                $receiptSent = isOrderReceiptSent($ord);
                $receiptSentAt = (string) ($ord['receipt_sent_at'] ?? '');

                $ordItems = $itemsByOrderId[$oid] ?? [];
                $ordTotal = (float) ($ord['report_total_amount'] ?? $ord['total_amount'] ?? 0);
                $itemSum = 0.0;
                foreach ($ordItems as $tmpIt) {
                    $tQty = (int) ($tmpIt['quantity'] ?? $tmpIt['qty'] ?? 1);
                    $tUnit = (float) ($tmpIt['price'] ?? $tmpIt['food_price'] ?? $tmpIt['menu_price'] ?? 0);
                    $itemSum += isset($tmpIt['subtotal']) ? (float) $tmpIt['subtotal'] : ($tUnit * $tQty);
                }
                if ($ordTotal <= 0) {
                    $ordTotal = $itemSum;
                }
            ?>
            <article class="order-card <?= ($selectedOrderId === $oid) ? 'highlighted' : '' ?>" id="order-<?= $oid ?>">
                <div class="order-top">
                    <div>
                        <h2 class="order-title">Order #<?= $oid ?></h2>
                        <?php if (!empty($ord['created_at'])): ?>
                            <div class="order-date">
                                <?= htmlspecialchars((string) $ord['created_at'], ENT_QUOTES, 'UTF-8') ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    <?php if ($isDelivered): ?>
                        <span class="badge-delivered"><i class="fas fa-check"></i> DELIVERED</span>
                    <?php else: ?>
                        <span class="badge-status"><?= htmlspecialchars(str_replace('_', ' ', $stRaw), ENT_QUOTES, 'UTF-8') ?></span>
                    <?php endif; ?>
                </div>

                <div class="order-cols">
                    <div>
                        <div class="col-title">Customer</div>
                        <div class="col-primary"><?= htmlspecialchars($custName, ENT_QUOTES, 'UTF-8') ?></div>
                        <?php if ($custPhone !== ''): ?>
                            <div class="col-sub">
                                <i class="fas fa-phone"></i> <?= htmlspecialchars($custPhone, ENT_QUOTES, 'UTF-8') ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div>
                        <div class="col-title">Delivery Address</div>
                        <div class="col-primary"><?= htmlspecialchars($delivAddr, ENT_QUOTES, 'UTF-8') ?></div>
                        <div class="col-sub">
                            <i class="fas fa-note-sticky"></i> Note: <?= htmlspecialchars($noteText, ENT_QUOTES, 'UTF-8') ?>
                        </div>
                    </div>

                    <div>
                        <div class="col-title">Order Reference & Specific Rider</div>
                        <div class="col-primary"><?= htmlspecialchars($refCode, ENT_QUOTES, 'UTF-8') ?></div>
                        <div class="col-rider">
                            <i class="fas fa-motorcycle"></i>
                            <?php if ($riderInfo['has_rider']): ?>
                                Rider: <strong><?= htmlspecialchars($riderInfo['rider_name'], ENT_QUOTES, 'UTF-8') ?></strong>
                                <?php if ($riderInfo['driver_id'] > 0): ?>
                                    (Driver #<?= (int) $riderInfo['driver_id'] ?>)
                                <?php endif; ?>
                            <?php else: ?>
                                Rider: <em>Not yet assigned to a specific rider</em>
                            <?php endif; ?>
                        </div>
                        <div class="col-pay">
                            <i class="fas fa-credit-card"></i> <?= htmlspecialchars($payMethod . ' • ' . $payStatus, ENT_QUOTES, 'UTF-8') ?>
                        </div>
                    </div>
                </div>

                <div class="items-box">
                    <div class="col-title">Order Items</div>
                    <?php if (empty($ordItems)): ?>
                        <div style="color:var(--text-muted);font-size:0.78rem;">Walang item rows na nakita para sa order na ito.</div>
                    <?php else: ?>
                        <?php foreach ($ordItems as $it): ?>
                            <?php
                                $iName = (string) ($it['item_name'] ?? $it['food_name'] ?? $it['menu_name'] ?? $it['name'] ?? 'Order Item');
                                $iQty = (int) ($it['quantity'] ?? $it['qty'] ?? 1);
                                $iUnit = (float) ($it['price'] ?? $it['food_price'] ?? $it['menu_price'] ?? 0);
                                $iSub = isset($it['subtotal']) ? (float) $it['subtotal'] : ($iUnit * $iQty);
                            ?>
                            <div class="item-line">
                                <span><?= htmlspecialchars($iName, ENT_QUOTES, 'UTF-8') ?> × <?= $iQty ?></span>
                                <strong>₱<?= number_format($iSub, 2) ?></strong>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <?php if ($receiptSent): ?>
                    <div class="receipt-sent-banner">
                        <div>
                            <strong><i class="fas fa-file-invoice-dollar"></i> Rider Receipt Received</strong> —
                            Sent by <strong><?= htmlspecialchars($riderInfo['rider_name'] !== '' ? $riderInfo['rider_name'] : 'Rider', ENT_QUOTES, 'UTF-8') ?></strong>
                            <?php if ($riderInfo['driver_id'] > 0): ?>(Driver #<?= (int) $riderInfo['driver_id'] ?>)<?php endif; ?>
                            • Customer: <strong><?= htmlspecialchars($custName, ENT_QUOTES, 'UTF-8') ?></strong>
                            • Delivered to: <strong><?= htmlspecialchars($delivAddr, ENT_QUOTES, 'UTF-8') ?></strong>
                            <?php if ($receiptSentAt !== ''): ?>
                                <span style="color:var(--success);">(<?= htmlspecialchars($receiptSentAt, ENT_QUOTES, 'UTF-8') ?>)</span>
                            <?php endif; ?>
                        </div>
                        <button type="button" class="btn btn-success js-open-receipt" data-order-id="<?= $oid ?>">
                            <i class="fas fa-receipt"></i> View Rider Receipt
                        </button>
                    </div>
                <?php elseif ($isDelivered): ?>
                    <div class="receipt-awaiting-banner">
                        <i class="fas fa-triangle-exclamation"></i>
                        Awaiting Rider Receipt — Order is marked as delivered, and the rider has not sent the delivery receipt yet.
                    </div>
                <?php endif; ?>

                <div class="order-foot">
                    <div>
                        <div class="col-title" style="margin-bottom:2px;">Total Amount</div>
                        <div class="total-amt">₱<?= number_format($ordTotal, 2) ?></div>
                    </div>

                    <div class="foot-actions">
                        <?php if ($receiptSent): ?>
                            <button type="button" class="btn btn-primary js-open-receipt" data-order-id="<?= $oid ?>">
                                <i class="fas fa-receipt"></i> Open Receipt
                            </button>
                        <?php endif; ?>

                        <?php if (!$isDelivered): ?>
                            <form method="POST" action="orders.php<?= $filterStatus !== 'all' ? '?status=' . urlencode($filterStatus) : '' ?>" class="status-form">
                                <input type="hidden" name="action" value="update_status">
                                <input type="hidden" name="order_id" value="<?= $oid ?>">
                                <select name="status" class="status-select" aria-label="Order status for Order #<?= $oid ?>">
                                    <option value="Confirm Order" <?= $stageCurrent === 'confirm' ? 'selected' : '' ?>>Confirm Order</option>
                                    <option value="Prepairing Order" <?= $stageCurrent === 'preparing' ? 'selected' : '' ?>>Prepairing Order</option>
                                    <option value="Ready to pick up" <?= $stageCurrent === 'ready' ? 'selected' : '' ?>>Ready to pick up</option>
                                </select>
                                <button type="submit" class="btn btn-primary">Update</button>
                            </form>
                        <?php else: ?>
                            <span class="delivered-pill">Order Delivered</span>
                        <?php endif; ?>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    <?php endif; ?>
</main>

<div class="modal-bg" id="franchiseReceiptModal" role="dialog" aria-modal="true" aria-labelledby="fModalTitle">
    <div class="modal-box">
        <div class="modal-head">
            <h2 id="fModalTitle">
                <i class="fas fa-receipt"></i> Rider Delivery Receipt
            </h2>
            <button type="button" id="fCloseModalBtn" class="btn">
                <i class="fas fa-xmark"></i> Close
            </button>
        </div>

        <div class="items-box" style="margin-bottom:0;">
            <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;padding-bottom:12px;margin-bottom:12px;border-bottom:1px solid var(--border-subtle);flex-wrap:wrap;">
                <div>
                    <div id="fModalOrderTitle" style="font-weight:800;font-size:0.96rem;color:var(--text-primary);">Order #</div>
                    <div id="fModalRiderLine" style="color:var(--accent);font-size:0.8rem;margin-top:3px;"></div>
                </div>
                <span id="fModalSentBadge" class="badge-delivered">Sent to Franchise</span>
            </div>

            <div class="modal-grid">
                <div>
                    <div class="col-title">Customer (Nag-order)</div>
                    <div id="fModalCustomer" style="font-weight:700;color:var(--text-primary);"></div>
                </div>
                <div>
                    <div class="col-title">Delivery Address (Saan Na-deliver)</div>
                    <div id="fModalAddress" style="font-weight:700;color:var(--text-primary);"></div>
                </div>
                <div>
                    <div class="col-title">Payment Method</div>
                    <div id="fModalPayment" style="font-weight:700;color:var(--text-primary);"></div>
                </div>
                <div>
                    <div class="col-title">Sent Timestamp</div>
                    <div id="fModalSentAt" style="font-weight:700;color:var(--text-primary);"></div>
                </div>
            </div>

            <div class="col-title">Items Delivered</div>
            <div id="fModalItemsList" style="margin-bottom:12px;"></div>

            <div style="display:flex;justify-content:space-between;align-items:center;padding-top:12px;border-top:1px solid var(--border-subtle);font-size:0.98rem;font-weight:800;">
                <span style="color:var(--text-primary);">TOTAL AMOUNT</span>
                <span id="fModalTotal" style="color:var(--accent);">₱0.00</span>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    var receiptMap = <?= json_encode($receiptPayloads, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    var modal = document.getElementById('franchiseReceiptModal');
    var closeBtn = document.getElementById('fCloseModalBtn');
    var lastTrigger = null;

    function peso(n) {
        var val = Number(n || 0);
        return '₱' + val.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function openModal(oid, triggerEl) {
        var d = receiptMap[String(oid)];
        if (!d || !modal) return;

        lastTrigger = triggerEl || null;
        document.getElementById('fModalOrderTitle').textContent = 'Order #' + d.order_id + ' (' + d.ref_code + ')';
        var drvTag = d.driver_id > 0 ? ' (Driver #' + d.driver_id + ')' : '';
        document.getElementById('fModalRiderLine').textContent = 'Rider na nag-send: ' + d.rider_name + drvTag;
        document.getElementById('fModalCustomer').textContent =
            d.customer_name + (d.customer_phone ? ' (' + d.customer_phone + ')' : '');
        document.getElementById('fModalAddress').textContent = d.delivery_address;
        document.getElementById('fModalPayment').textContent = d.payment_method;
        document.getElementById('fModalSentAt').textContent = d.sent_at || '-';
        document.getElementById('fModalTotal').textContent = peso(d.total_amount);

        var itemsEl = document.getElementById('fModalItemsList');
        itemsEl.innerHTML = '';
        if (Array.isArray(d.items) && d.items.length > 0) {
            d.items.forEach(function (it) {
                var row = document.createElement('div');
                row.className = 'item-line';
                var left = document.createElement('span');
                left.textContent = it.name + ' × ' + it.qty;
                var right = document.createElement('strong');
                right.textContent = peso(it.subtotal);
                row.appendChild(left);
                row.appendChild(right);
                itemsEl.appendChild(row);
            });
        } else {
            var emptyEl = document.createElement('div');
            emptyEl.style.color = '#8e8e8e';
            emptyEl.style.fontSize = '12px';
            emptyEl.textContent = 'Walang nakalistang item rows.';
            itemsEl.appendChild(emptyEl);
        }

        modal.classList.add('open');
        document.body.style.overflow = 'hidden';
        if (closeBtn) closeBtn.focus();
    }

    function closeModal() {
        if (!modal) return;
        modal.classList.remove('open');
        document.body.style.overflow = '';
        if (lastTrigger && typeof lastTrigger.focus === 'function') {
            lastTrigger.focus();
            lastTrigger = null;
        }
    }

    document.querySelectorAll('.js-open-receipt').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var oid = btn.getAttribute('data-order-id');
            if (oid) openModal(oid, btn);
        });
    });

    if (closeBtn && modal) {
        closeBtn.addEventListener('click', closeModal);
    }

    if (modal) {
        modal.addEventListener('click', function (e) {
            if (e.target === modal) closeModal();
        });
    }

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && modal && modal.classList.contains('open')) {
            closeModal();
        }
    });
})();
</script>
<script src="../assets/js/icon-fallback.js" defer></script>
</body>
</html>
<?php ob_end_flush(); ?>
