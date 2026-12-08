<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../includes/helpers.php';

if (file_exists(__DIR__ . '/../config/db_connect.php')) {
    require_once __DIR__ . '/../config/db_connect.php';
} elseif (file_exists(__DIR__ . '/../config/database.php')) {
    require_once __DIR__ . '/../config/database.php';
} else {
    http_response_code(500);
    exit('Database configuration file not found.');
}

if (function_exists('require_login')) {
    require_login();
}
if (function_exists('require_role')) {
    require_role(['delivery', 'rider', 'driver']);
}

$sessionUserId = (int) ($_SESSION['user_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

$orderId = filter_input(INPUT_POST, 'order_id', FILTER_VALIDATE_INT) ?: 0;
$riderMessage = trim((string) ($_POST['rider_message'] ?? ''));

if ($orderId <= 0 || $sessionUserId <= 0) {
    header('Location: index.php?err=' . urlencode('Invalid order reference.'));
    exit;
}

if ($riderMessage === '') {
    $riderMessage = 'Order successfully delivered to the customer.';
} elseif (mb_strlen($riderMessage) > 250) {
    $riderMessage = mb_substr($riderMessage, 0, 250);
}

try {
    if (!isset($pdo) || !($pdo instanceof PDO)) {
        throw new Exception('Database connection is not available.');
    }

    // Collect valid IDs that belong to this logged-in rider/driver
    $allowedDriverIds = [$sessionUserId];
    if (!empty($_SESSION['driver_id']) && (int) $_SESSION['driver_id'] > 0) {
        $allowedDriverIds[] = (int) $_SESSION['driver_id'];
    }
    if (!empty($_SESSION['rider_id']) && (int) $_SESSION['rider_id'] > 0) {
        $allowedDriverIds[] = (int) $_SESSION['rider_id'];
    }

    foreach (['drivers', 'riders'] as $tbl) {
        $chkTbl = $pdo->query("SHOW TABLES LIKE '{$tbl}'");
        if ($chkTbl && $chkTbl->fetch()) {
            $tCols = array_column($pdo->query("SHOW COLUMNS FROM {$tbl}")->fetchAll(PDO::FETCH_ASSOC), 'Field');
            if (in_array('user_id', $tCols, true)) {
                $dStmt = $pdo->prepare("SELECT id FROM {$tbl} WHERE user_id = ?");
                $dStmt->execute([$sessionUserId]);
                foreach ($dStmt->fetchAll(PDO::FETCH_COLUMN) as $did) {
                    if ((int) $did > 0) {
                        $allowedDriverIds[] = (int) $did;
                    }
                }
            }
        }
    }
    $allowedDriverIds = array_values(array_unique($allowedDriverIds));

    $colsStmt = $pdo->query("SHOW COLUMNS FROM orders");
    $columns = array_column($colsStmt->fetchAll(PDO::FETCH_ASSOC), 'Field');

    $ownerCols = array_values(array_intersect(['rider_id', 'driver_id'], $columns));
    $selectCols = array_merge(['id', 'status'], $ownerCols);

    $stmt = $pdo->prepare("
        SELECT " . implode(', ', $selectCols) . "
        FROM orders
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->execute([$orderId]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$order) {
        throw new Exception('Order not found.');
    }

    $assignedDriverId = 0;
    foreach ($ownerCols as $oc) {
        if (!empty($order[$oc]) && (int) $order[$oc] > 0) {
            $assignedDriverId = (int) $order[$oc];
            break;
        }
    }

    if (!empty($ownerCols) && ($assignedDriverId <= 0 || !in_array($assignedDriverId, $allowedDriverIds, true))) {
        throw new Exception('Hindi mo pagmamay-ari ang order na ito.');
    }

    $normStatus = strtolower(trim(str_replace(['_', '-'], ' ', (string) ($order['status'] ?? ''))));
    if (!in_array($normStatus, ['out for delivery', 'delivering', 'in transit', 'ready for pickup', 'ready to pick up'], true)) {
        throw new Exception('Pwede lang i-mark as delivered ang order na Out for Delivery.');
    }

    $setParts = ["status = 'delivered'"];
    $params = [];

    if (in_array('rider_message', $columns, true)) {
        $setParts[] = "rider_message = ?";
        $params[] = $riderMessage;
    }

    if (in_array('delivered_at', $columns, true)) {
        $setParts[] = "delivered_at = NOW()";
    }

    $whereSql = "id = ?";
    $params[] = $orderId;

    if (!empty($ownerCols) && $assignedDriverId > 0) {
        $ownerConds = [];
        foreach ($ownerCols as $oc) {
            $ownerConds[] = "{$oc} = ?";
            $params[] = $assignedDriverId;
        }
        $whereSql .= " AND (" . implode(' OR ', $ownerConds) . ")";
    }

    $sql = "UPDATE orders SET " . implode(', ', $setParts) . " WHERE {$whereSql}";
    $upd = $pdo->prepare($sql);
    $upd->execute($params);

    header('Location: index.php?delivered_order=' . $orderId . '&msg=' . urlencode('Order #' . $orderId . ' na-deliver na!'));
    exit;
} catch (Throwable $e) {
    error_log('mark_delivered.php error: ' . $e->getMessage());
    header('Location: index.php?err=' . urlencode('Hindi na-update ang delivery. Subukan ulit mamaya.'));
    exit;
}
