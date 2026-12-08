<?php
ob_start();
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

require_role(['driver', 'rider', 'delivery']);

$userId = (int) ($_SESSION['user_id'] ?? 0);
$userName = (string) ($_SESSION['name'] ?? $_SESSION['full_name'] ?? 'Delivery Driver');

$flashSuccess = '';
$flashError = '';
$driverRecordId = 0;

if (isset($_GET['msg']) && (string) $_GET['msg'] !== '') {
    $flashSuccess = (string) $_GET['msg'];
}
if (isset($_GET['err']) && (string) $_GET['err'] !== '') {
    $flashError = (string) $_GET['err'];
}

function normalizeDriverOrderStatus(string $raw): string
{
    return strtolower(trim(str_replace(['_', '-'], ' ', $raw)));
}

function resolveAllowedOrderStatusValue(PDO $pdo, string $desiredLabel): string
{
    static $cachedAllowed = null;
    if ($cachedAllowed === null) {
        $cachedAllowed = [];
        try {
            $colStmt = $pdo->query("SHOW COLUMNS FROM orders LIKE 'status'");
            $colRow = $colStmt ? $colStmt->fetch(PDO::FETCH_ASSOC) : null;
            $typeStr = (string) ($colRow['Type'] ?? '');
            if (stripos($typeStr, 'enum(') === 0 && preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'/", $typeStr, $m)) {
                foreach ($m[1] as $val) {
                    $cachedAllowed[] = stripslashes($val);
                }
            }
        } catch (Throwable $ignored) {
            $cachedAllowed = [];
        }
    }

    if (empty($cachedAllowed)) {
        return $desiredLabel;
    }

    $targetNorm = normalizeDriverOrderStatus($desiredLabel);
    foreach ($cachedAllowed as $allowed) {
        if (normalizeDriverOrderStatus($allowed) === $targetNorm) {
            return $allowed;
        }
    }

    $candidatesByBucket = [
        'out for delivery' => ['out_for_delivery', 'Out for Delivery', 'out for delivery', 'delivering', 'on_delivery', 'in_transit', 'picked_up', 'picked up'],
        'delivered'        => ['delivered', 'Delivered', 'completed', 'Completed'],
        'ready to pick up' => ['ready_to_pick_up', 'Ready to pick up', 'ready for pickup', 'ready', 'preparing', 'pending'],
    ];

    foreach ($candidatesByBucket[$targetNorm] ?? [] as $cand) {
        foreach ($cachedAllowed as $allowed) {
            if (strcasecmp($allowed, $cand) === 0 || normalizeDriverOrderStatus($allowed) === normalizeDriverOrderStatus($cand)) {
                return $allowed;
            }
        }
    }

    return $cachedAllowed[0];
}

function isGenericCustomerLabel(string $value): bool
{
    $low = strtolower(trim($value));
    return $low === '' || in_array($low, ['customer', 'guest', 'n/a', 'none', 'null'], true);
}

function resolveCustomerName(?array $ord): string
{
    if (!$ord) {
        return 'Customer';
    }
    foreach (['customer_name', 'recipient_name', 'full_name', 'buyer_name', 'name', 'joined_customer_name', 'customer_username'] as $col) {
        if (!empty($ord[$col])) {
            $candidate = trim((string) $ord[$col]);
            if (!isGenericCustomerLabel($candidate)) {
                return $candidate;
            }
        }
    }
    if (!empty($ord['user_id']) && (int) $ord['user_id'] > 0) {
        return 'Customer #' . (int) $ord['user_id'];
    }
    return 'Customer';
}

function resolveCustomerPhone(?array $ord): string
{
    if (!$ord) {
        return '';
    }
    foreach (['customer_phone', 'contact_number', 'phone', 'mobile', 'contact_no', 'joined_customer_phone'] as $col) {
        if (!empty($ord[$col]) && trim((string) $ord[$col]) !== '') {
            return trim((string) $ord[$col]);
        }
    }
    return '';
}

function resolveOrderAddress(?array $ord): string
{
    if (!$ord) {
        return 'City of Baybay, Leyte';
    }
    $addr = trim((string) (
        $ord['delivery_address']
        ?? $ord['address']
        ?? $ord['customer_address']
        ?? $ord['shipping_address']
        ?? $ord['location']
        ?? 'City of Baybay, Leyte'
    ));
    return $addr !== '' ? $addr : 'City of Baybay, Leyte';
}

function resolveOrderFranchiseId(?array $ord): int
{
    if (!$ord) {
        return 0;
    }
    foreach (['franchise_id', 'store_id', 'branch_id'] as $col) {
        if (isset($ord[$col]) && (int) $ord[$col] > 0) {
            return (int) $ord[$col];
        }
    }
    return 0;
}

function resolveFranchiseInfo(?array $ord, array $franchisesById): array
{
    $fid = resolveOrderFranchiseId($ord);
    $fRow = ($fid > 0 && isset($franchisesById[$fid])) ? $franchisesById[$fid] : null;

    $name = '';
    if ($fRow) {
        foreach (['name', 'franchise_name', 'store_name', 'branch_name', 'title'] as $col) {
            if (!empty($fRow[$col]) && trim((string) $fRow[$col]) !== '') {
                $name = trim((string) $fRow[$col]);
                break;
            }
        }
    }
    if ($name === '' && $ord) {
        foreach (['franchise_name', 'store_name', 'branch_name'] as $col) {
            if (!empty($ord[$col]) && trim((string) $ord[$col]) !== '') {
                $name = trim((string) $ord[$col]);
                break;
            }
        }
    }
    if ($name === '') {
        $name = $fid > 0 ? "Franchise #{$fid}" : 'HABHAB Franchise';
    }

    $location = '';
    if ($fRow) {
        foreach (['address', 'location', 'franchise_address', 'store_address', 'street_address', 'municipality', 'city'] as $col) {
            if (!empty($fRow[$col]) && trim((string) $fRow[$col]) !== '') {
                $location = trim((string) $fRow[$col]);
                break;
            }
        }
    }
    if ($location === '' && $ord) {
        foreach (['franchise_address', 'store_address', 'pickup_address', 'franchise_location'] as $col) {
            if (!empty($ord[$col]) && trim((string) $ord[$col]) !== '') {
                $location = trim((string) $ord[$col]);
                break;
            }
        }
    }
    if ($location === '') {
        $location = 'Location not specified';
    }

    return [
        'id' => $fid,
        'name' => $name,
        'location' => $location,
    ];
}

function resolvePaymentMethod(?array $ord, ?array $reportRow = null): string
{
    $methodKeys = [
        'payment_method',
        'payment_mode',
        'pay_method',
        'payment_gateway',
        'payment_type',
        'payment',
        'method',
    ];

    $paymongoHintKeys = [
        'paymongo_id',
        'paymongo_intent_id',
        'paymongo_payment_id',
        'paymongo_source_id',
        'checkout_id',
        'payment_intent_id',
    ];

    foreach ([$ord, $reportRow] as $src) {
        if (!is_array($src)) {
            continue;
        }
        foreach ($paymongoHintKeys as $pk) {
            if (!empty($src[$pk]) && trim((string) $src[$pk]) !== '') {
                return 'PayMongo';
            }
        }
        foreach ($methodKeys as $k) {
            if (!empty($src[$k])) {
                $val = trim((string) $src[$k]);
                $low = strtolower($val);
                if ($val !== '' && !in_array($low, ['n/a', 'none', 'null', 'undefined', 'paid', 'unpaid', 'pending'], true)) {
                    if (str_contains($low, 'paymongo')) {
                        return 'PayMongo';
                    }
                    if ($low === 'cod' || str_contains($low, 'cash on delivery')) {
                        return 'Cash on Delivery (COD)';
                    }
                    if ($low === 'gcash') {
                        return 'GCash';
                    }
                    if ($low === 'maya' || $low === 'paymaya') {
                        return 'Maya';
                    }
                    return $val;
                }
            }
        }
    }

    return 'PayMongo';
}

function computeUniqueOrderCoords(int $orderId, string $address, float $baseLat, float $baseLng): array
{
    $seed = crc32($orderId . '|' . strtolower(trim($address)));
    $angle = (($seed % 3600) / 3600.0) * (2.0 * M_PI);
    $radius = 0.0028 + ((($seed >> 12) % 85) / 100.0) * 0.012;

    $lat = round($baseLat + ($radius * cos($angle)), 6);
    $lng = round($baseLng + ($radius * sin($angle)), 6);

    return [$lat, $lng];
}

function buildOrdersSelectWithCustomer(PDO $pdo, array $orderCols, string $alias = 'o'): array
{
    $joins = '';
    $selects = ["{$alias}.*"];

    $custFk = in_array('user_id', $orderCols, true)
        ? 'user_id'
        : (in_array('customer_id', $orderCols, true) ? 'customer_id' : null);

    if ($custFk) {
        $uCheck = $pdo->query("SHOW TABLES LIKE 'users'");
        if ($uCheck && $uCheck->fetch()) {
            $uColsStmt = $pdo->query("SHOW COLUMNS FROM users");
            $uCols = array_column($uColsStmt->fetchAll(PDO::FETCH_ASSOC), 'Field');

            $nameExprs = [];
            foreach (['full_name', 'name', 'username', 'email'] as $uc) {
                if (in_array($uc, $uCols, true)) {
                    $nameExprs[] = "NULLIF(TRIM(u.{$uc}), '')";
                }
            }
            if (!empty($nameExprs)) {
                $joins .= " LEFT JOIN users u ON u.id = {$alias}.{$custFk}";
                $selects[] = "COALESCE(" . implode(', ', $nameExprs) . ") AS joined_customer_name";
            }
            if (in_array('phone', $uCols, true)) {
                $selects[] = "NULLIF(TRIM(u.phone), '') AS joined_customer_phone";
            }
        }
    }

    return [
        'select' => implode(', ', $selects),
        'joins' => $joins,
    ];
}

const MAX_ACTIVE_DRIVER_ORDERS = 3;
$driverProfile = null;
$driverStatus = 'available';

try {
    $stmt = $pdo->prepare("SELECT * FROM delivery_drivers WHERE user_id = ? LIMIT 1");
    $stmt->execute([$userId]);
    $driverProfile = $stmt->fetch(PDO::FETCH_ASSOC);

    $colsStmt = $pdo->query("SHOW COLUMNS FROM delivery_drivers");
    $driverCols = array_column($colsStmt->fetchAll(PDO::FETCH_ASSOC), 'Field');

    if (!$driverProfile) {
        $insertCols = ['user_id'];
        $insertVals = [$userId];

        if (in_array('full_name', $driverCols, true)) {
            $insertCols[] = 'full_name';
            $insertVals[] = $userName;
        }
        if (in_array('status', $driverCols, true)) {
            $insertCols[] = 'status';
            $insertVals[] = 'available';
        }

        $placeholders = implode(', ', array_fill(0, count($insertCols), '?'));
        $ins = $pdo->prepare(
            "INSERT INTO delivery_drivers (" . implode(', ', $insertCols) . ") VALUES (" . $placeholders . ")"
        );
        $ins->execute($insertVals);

        $stmt->execute([$userId]);
        $driverProfile = $stmt->fetch(PDO::FETCH_ASSOC);
    }

    $driverRecordId = (int) ($driverProfile['id'] ?? 0);
    $driverStatus = strtolower(trim((string) ($driverProfile['status'] ?? 'available')));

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
            sent_to_franchise TINYINT(1) NOT NULL DEFAULT 1,
            sent_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_order_receipt (order_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $repColsStmt = $pdo->query("SHOW COLUMNS FROM delivery_receipt_reports");
    $repCols = array_column($repColsStmt->fetchAll(PDO::FETCH_ASSOC), 'Field');
    if (!in_array('franchise_id', $repCols, true)) {
        $pdo->exec("ALTER TABLE delivery_receipt_reports ADD COLUMN franchise_id INT NOT NULL DEFAULT 0 AFTER order_id");
    }

    $validRiderUserId = null;
    if ($userId > 0) {
        $uCheck = $pdo->query("SHOW TABLES LIKE 'users'");
        if ($uCheck && $uCheck->fetch()) {
            $uStmt = $pdo->prepare("SELECT id FROM users WHERE id = ? LIMIT 1");
            $uStmt->execute([$userId]);
            if ($uStmt->fetchColumn()) {
                $validRiderUserId = $userId;
            }
        } else {
            $validRiderUserId = $userId;
        }
    }

    $orderColsStmt = $pdo->query("SHOW COLUMNS FROM orders");
    $orderCols = array_column($orderColsStmt->fetchAll(PDO::FETCH_ASSOC), 'Field');
    $hasDriverId = in_array('driver_id', $orderCols, true);
    $hasRiderId = in_array('rider_id', $orderCols, true);
    $hasDriverLat = in_array('driver_lat', $orderCols, true);
    $hasDriverLng = in_array('driver_lng', $orderCols, true);
    $hasGpsUpdated = in_array('gps_updated_at', $orderCols, true);
    $hasDeliveredAt = in_array('delivered_at', $orderCols, true);
    $hasRiderMessage = in_array('rider_message', $orderCols, true);

    $custQueryParts = buildOrdersSelectWithCustomer($pdo, $orderCols, 'o');

    $ownerConds = [];
    $ownerMatchParams = [];
    if ($hasDriverId && $driverRecordId > 0) {
        $ownerConds[] = "o.driver_id = ?";
        $ownerMatchParams[] = $driverRecordId;
    }
    if ($hasRiderId && $userId > 0) {
        $ownerConds[] = "o.rider_id = ?";
        $ownerMatchParams[] = $userId;
    }
    $ownerMatchSql = !empty($ownerConds) ? ('(' . implode(' OR ', $ownerConds) . ')') : '';

    $hasNotifTable = false;
    $notifCheck = $pdo->query("SHOW TABLES LIKE 'driver_notifications'");
    if ($notifCheck && $notifCheck->fetch()) {
        $hasNotifTable = true;
    }

    $saveFranchiseReceipt = function (array $ordRow, string $note) use (
        $pdo,
        $driverRecordId,
        $validRiderUserId,
        $userName,
        $hasRiderMessage,
        $ownerMatchSql,
        $ownerMatchParams,
        $hasNotifTable
    ): array {
        $orderId = (int) ($ordRow['id'] ?? 0);
        $franchiseId = resolveOrderFranchiseId($ordRow);
        $custName = resolveCustomerName($ordRow);
        $custPhone = resolveCustomerPhone($ordRow);
        $delivAddr = resolveOrderAddress($ordRow);
        $payMethod = resolvePaymentMethod($ordRow);
        $ordTotal = (float) ($ordRow['total_amount'] ?? 0);

        $repIns = $pdo->prepare("
            INSERT INTO delivery_receipt_reports (
                order_id, franchise_id, driver_id, rider_user_id, rider_name,
                customer_name, customer_phone, delivery_address,
                payment_method, total_amount, receipt_note, sent_to_franchise, sent_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, NOW())
            ON DUPLICATE KEY UPDATE
                franchise_id = VALUES(franchise_id),
                driver_id = VALUES(driver_id),
                rider_name = VALUES(rider_name),
                customer_name = VALUES(customer_name),
                customer_phone = VALUES(customer_phone),
                delivery_address = VALUES(delivery_address),
                payment_method = VALUES(payment_method),
                total_amount = VALUES(total_amount),
                receipt_note = VALUES(receipt_note),
                sent_to_franchise = 1,
                sent_at = NOW()
        ");
        $repIns->execute([
            $orderId,
            $franchiseId,
            $driverRecordId,
            $validRiderUserId,
            $userName,
            $custName,
            $custPhone,
            $delivAddr,
            $payMethod,
            $ordTotal,
            $note,
        ]);

        if ($hasRiderMessage && $ownerMatchSql !== '') {
            $pdo->prepare("UPDATE orders o SET o.rider_message = ? WHERE o.id = ? AND {$ownerMatchSql}")
                ->execute(array_merge([$note, $orderId], $ownerMatchParams));
        }

        if ($hasNotifTable) {
            $fLabel = $franchiseId > 0 ? "Franchise #{$franchiseId}" : "Franchise";
            $pdo->prepare("INSERT INTO driver_notifications (driver_id, order_id, message, is_read) VALUES (?, ?, ?, 1)")
                ->execute([$driverRecordId, $orderId, "Receipt sent & order marked Delivered ({$fLabel}): {$note}"]);
        }

        return [
            'franchise_id' => $franchiseId,
            'customer_name' => $custName,
            'delivery_address' => $delivAddr,
            'payment_method' => $payMethod,
        ];
    };

    $markOrderDeliveredAndSyncDriver = function (int $orderId, string $note) use (
        $pdo,
        $hasDeliveredAt,
        $hasRiderMessage,
        $ownerMatchSql,
        $ownerMatchParams,
        $driverCols,
        $driverRecordId,
        &$driverStatus
    ): int {
        if ($ownerMatchSql === '') {
            return 0;
        }

        $deliveredStatusVal = resolveAllowedOrderStatusValue($pdo, 'Delivered');
        $delSets = ["o.status = ?"];
        $delParams = [$deliveredStatusVal];
        if ($hasDeliveredAt) {
            $delSets[] = "o.delivered_at = NOW()";
        }
        if ($hasRiderMessage) {
            $delSets[] = "o.rider_message = ?";
            $delParams[] = $note;
        }
        $delParams[] = $orderId;
        $delParams = array_merge($delParams, $ownerMatchParams);

        $updDel = $pdo->prepare("UPDATE orders o SET " . implode(', ', $delSets) . " WHERE o.id = ? AND {$ownerMatchSql}");
        $updDel->execute($delParams);

        $remStmt = $pdo->prepare("SELECT o.status FROM orders o WHERE {$ownerMatchSql}");
        $remStmt->execute($ownerMatchParams);
        $remainingUnfinished = 0;
        foreach ($remStmt->fetchAll(PDO::FETCH_COLUMN) as $remSt) {
            $rNorm = normalizeDriverOrderStatus((string) $remSt);
            if (!in_array($rNorm, ['delivered', 'completed', 'cancelled', 'failed'], true)) {
                $remainingUnfinished++;
            }
        }

        if ($remainingUnfinished === 0 && in_array('status', $driverCols, true) && $driverStatus !== 'offline') {
            $pdo->prepare("UPDATE delivery_drivers SET status = 'available' WHERE id = ?")->execute([$driverRecordId]);
            $driverStatus = 'available';
        }

        return $remainingUnfinished;
    };

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = (string) ($_POST['action'] ?? '');

        if ($action === 'toggle_status' && in_array('status', $driverCols, true)) {
            $newStatus = ($driverStatus === 'available') ? 'offline' : 'available';
            $updStatus = $pdo->prepare("UPDATE delivery_drivers SET status = ? WHERE id = ?");
            $updStatus->execute([$newStatus, $driverRecordId]);
            $driverStatus = $newStatus;
            $flashSuccess = "Na-update ang status mo sa: " . strtoupper($newStatus) . ".";
        }

        if ($action === 'claim_order') {
            $orderId = (int) ($_POST['order_id'] ?? 0);

            if (!$hasDriverId && !$hasRiderId) {
                $flashError = "Wala pang `driver_id` column sa `orders` table.";
            } elseif ($driverRecordId <= 0) {
                $flashError = "Hindi nahanap ang driver profile record mo sa `delivery_drivers`.";
            } elseif ($driverStatus === 'offline') {
                $flashError = "Naka-set ang status mo sa OFFLINE. I-click ang Status button sa itaas upang maging AVAILABLE.";
            } elseif ($orderId > 0) {
                try {
                    $pdo->beginTransaction();

                    $unfinishedCount = 0;
                    if ($ownerMatchSql !== '') {
                        $activeCheck = $pdo->prepare("
                            SELECT o.id, o.status FROM orders o
                            WHERE {$ownerMatchSql}
                            FOR UPDATE
                        ");
                        $activeCheck->execute($ownerMatchParams);

                        foreach ($activeCheck->fetchAll(PDO::FETCH_ASSOC) as $existingOrd) {
                            $exNorm = normalizeDriverOrderStatus((string) ($existingOrd['status'] ?? ''));
                            if (!in_array($exNorm, ['delivered', 'completed', 'cancelled', 'failed'], true)) {
                                $unfinishedCount++;
                            }
                        }
                    }

                    if ($unfinishedCount >= MAX_ACTIVE_DRIVER_ORDERS) {
                        $pdo->rollBack();
                        $flashError = "Nasa maximum limit ka na (" . MAX_ACTIVE_DRIVER_ORDERS . " active orders). Mag-deliver muna ng isa bago mag-claim ng bago.";
                    } else {
                        $lockOrder = $pdo->prepare("
                            SELECT * FROM orders
                            WHERE id = ?
                            LIMIT 1
                            FOR UPDATE
                        ");
                        $lockOrder->execute([$orderId]);
                        $targetOrder = $lockOrder->fetch(PDO::FETCH_ASSOC);

                        $normStatus = normalizeDriverOrderStatus((string) ($targetOrder['status'] ?? ''));
                        $assignedDriver = (int) ($targetOrder['driver_id'] ?? 0);
                        $assignedRider = (int) ($targetOrder['rider_id'] ?? 0);

                        $claimableStatuses = [
                            'ready to pick up',
                            'ready for pickup',
                            'ready',
                            'preparing',
                            'confirmed',
                            'accepted',
                        ];

                        if (!$targetOrder || $assignedDriver > 0 || $assignedRider > 0 || !in_array($normStatus, $claimableStatuses, true)) {
                            $pdo->rollBack();
                            $flashError = "Hindi na available ang Order #{$orderId} — maaaring na-claim na ito ng ibang driver o hindi na Ready to pick up.";
                        } else {
                            $activeStatusVal = resolveAllowedOrderStatusValue($pdo, 'Out for Delivery');
                            $assignSets = ["status = ?"];
                            $assignParams = [$activeStatusVal];

                            if ($hasDriverId && $driverRecordId > 0) {
                                $assignSets[] = "driver_id = ?";
                                $assignParams[] = $driverRecordId;
                            }

                            if ($hasRiderId) {
                                if ($validRiderUserId !== null) {
                                    $assignSets[] = "rider_id = ?";
                                    $assignParams[] = $validRiderUserId;
                                } else {
                                    $assignSets[] = "rider_id = NULL";
                                }
                            }

                            $assignParams[] = $orderId;

                            $claimStmt = $pdo->prepare("
                                UPDATE orders
                                SET " . implode(', ', $assignSets) . "
                                WHERE id = ?
                            ");
                            $claimStmt->execute($assignParams);

                            if (in_array('status', $driverCols, true) && $driverStatus !== 'available') {
                                $pdo->prepare("UPDATE delivery_drivers SET status = 'available' WHERE id = ?")->execute([$driverRecordId]);
                                $driverStatus = 'available';
                            }
                            if ($hasNotifTable) {
                                $updNotif = $pdo->prepare("
                                    UPDATE driver_notifications
                                    SET driver_id = ?,
                                        is_read = 1,
                                        message = ?
                                    WHERE order_id = ?
                                ");
                                $claimMsg = "Naka-assign na sa account mo ({$userName}) ang Order #{$orderId}.";
                                $updNotif->execute([$driverRecordId, $claimMsg, $orderId]);
                            }
                            $pdo->commit();
                            $newActiveTotal = $unfinishedCount + 1;
                            $flashSuccess = "Na-claim mo na ang Order #{$orderId}! May {$newActiveTotal} aktibo ka nang order na kailangang i-deliver.";
                        }
                    }
                } catch (Throwable $claimErr) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $flashError = "Hindi ma-claim ang Order #{$orderId}: " . $claimErr->getMessage();
                }
            }
        }

        if ($action === 'mark_picked_up') {
            $orderId = (int) ($_POST['order_id'] ?? 0);
            if ($orderId > 0 && $ownerMatchSql !== '') {
                $chkStmt = $pdo->prepare("SELECT {$custQueryParts['select']} FROM orders o {$custQueryParts['joins']} WHERE o.id = ? AND {$ownerMatchSql} LIMIT 1");
                $chkStmt->execute(array_merge([$orderId], $ownerMatchParams));
                $ordRow = $chkStmt->fetch(PDO::FETCH_ASSOC);

                if (!$ordRow) {
                    $flashError = "Hindi mo pagmamay-ari ang Order #{$orderId}.";
                } else {
                    $pickedStatusVal = resolveAllowedOrderStatusValue($pdo, 'Out for Delivery');
                    $updPick = $pdo->prepare("UPDATE orders o SET o.status = ? WHERE o.id = ? AND {$ownerMatchSql}");
                    $updPick->execute(array_merge([$pickedStatusVal, $orderId], $ownerMatchParams));
                    $flashSuccess = "Na-pick up mo na ang pagkain para sa Order #{$orderId} ({$pickedStatusVal}).";
                }
            }
        }

        if ($action === 'mark_delivered') {
            $orderId = (int) ($_POST['order_id'] ?? 0);
            $riderMsg = trim((string) ($_POST['rider_message'] ?? ''));
            if ($riderMsg === '') {
                $riderMsg = 'Na-deliver na ang pagkain sa customer.';
            }

            if ($orderId > 0 && $ownerMatchSql !== '') {
                $chkStmt = $pdo->prepare("SELECT {$custQueryParts['select']} FROM orders o {$custQueryParts['joins']} WHERE o.id = ? AND {$ownerMatchSql} LIMIT 1");
                $chkStmt->execute(array_merge([$orderId], $ownerMatchParams));
                $ordRow = $chkStmt->fetch(PDO::FETCH_ASSOC);

                if (!$ordRow) {
                    $flashError = "Hindi mo pagmamay-ari ang Order #{$orderId}.";
                } else {
                    $custName = resolveCustomerName($ordRow);
                    $custPhone = resolveCustomerPhone($ordRow);
                    $delivAddr = resolveOrderAddress($ordRow);
                    $payMethod = resolvePaymentMethod($ordRow);
                    $fullReportNote = "Rider: {$userName} (Driver #{$driverRecordId}) | Customer: {$custName}"
                        . ($custPhone !== '' ? " ({$custPhone})" : "")
                        . " | Delivered To: {$delivAddr} | Payment: {$payMethod} | {$riderMsg}";

                    $remainingUnfinished = $markOrderDeliveredAndSyncDriver($orderId, $fullReportNote);
                    $saveFranchiseReceipt($ordRow, $fullReportNote);

                    $flashSuccess = $remainingUnfinished > 0
                        ? "Na-deliver at naipadala sa franchise ang receipt ng Order #{$orderId} ({$custName} • {$payMethod})! May natitira ka pang {$remainingUnfinished} aktibong order."
                        : "Na-deliver at naipadala sa franchise ang receipt ng Order #{$orderId} ({$custName} • {$payMethod})!";
                }
            }
        }

        if ($action === 'send_receipt_to_franchise') {
            $orderId = (int) ($_POST['order_id'] ?? 0);
            $inspected = !empty($_POST['receipt_inspected']) && (string) $_POST['receipt_inspected'] === '1';
            $verifiedDetails = !empty($_POST['confirm_receipt_verified']) && (string) $_POST['confirm_receipt_verified'] === '1';
            $verifiedAmount = !empty($_POST['confirm_amount_verified']) && (string) $_POST['confirm_amount_verified'] === '1';
            $customNote = trim((string) ($_POST['receipt_note'] ?? ''));

            if (!$inspected || !$verifiedDetails || !$verifiedAmount) {
                $flashError = "Kailangang suriin muna ang receipt at i-check ang lahat ng verification box bago ipadala sa Franchise.";
            } elseif ($orderId > 0 && $ownerMatchSql !== '') {
                $chkStmt = $pdo->prepare("SELECT {$custQueryParts['select']} FROM orders o {$custQueryParts['joins']} WHERE o.id = ? AND {$ownerMatchSql} LIMIT 1");
                $chkStmt->execute(array_merge([$orderId], $ownerMatchParams));
                $ordRow = $chkStmt->fetch(PDO::FETCH_ASSOC);

                if (!$ordRow) {
                    $flashError = "Hindi mo pagmamay-ari ang Order #{$orderId}.";
                } else {
                    $custName = resolveCustomerName($ordRow);
                    $delivAddr = resolveOrderAddress($ordRow);
                    $payMethod = resolvePaymentMethod($ordRow);
                    $ordAmt = number_format((float) ($ordRow['total_amount'] ?? 0), 2);
                    $note = "Inspected & Verified by {$userName} (Driver #{$driverRecordId}) | Customer: {$custName} | Address: {$delivAddr} | Payment: {$payMethod} | Total: ₱{$ordAmt} | Status: Delivered"
                        . ($customNote !== '' ? " | Note: {$customNote}" : "");

                    $markOrderDeliveredAndSyncDriver($orderId, $note);
                    $savedMeta = $saveFranchiseReceipt($ordRow, $note);
                    $fText = $savedMeta['franchise_id'] > 0 ? "Franchise #{$savedMeta['franchise_id']}" : "Franchise";

                    $flashSuccess = "Naipadala na ang receipt sa {$fText} at awtomatikong naging DELIVERED ang Order #{$orderId} ({$custName} • {$payMethod}).";
                }
            }
        }

        if ($action === 'update_gps') {
            $lat = filter_var($_POST['lat'] ?? null, FILTER_VALIDATE_FLOAT);
            $lng = filter_var($_POST['lng'] ?? null, FILTER_VALIDATE_FLOAT);
            $activeOrderId = (int) ($_POST['active_order_id'] ?? 0);

            if ($lat !== false && $lng !== false && $lat >= -90 && $lat <= 90 && $lng >= -180 && $lng <= 180) {
                $nowStr = date('Y-m-d H:i:s');
                $gpsEntry = [
                    'lat' => round((float) $lat, 6),
                    'lng' => round((float) $lng, 6),
                    'updated_at' => $nowStr,
                ];

                if (!isset($_SESSION['order_gps']) || !is_array($_SESSION['order_gps'])) {
                    $_SESSION['order_gps'] = [];
                }
                if ($activeOrderId > 0) {
                    $_SESSION['order_gps'][$activeOrderId] = $gpsEntry;
                }
                $_SESSION['last_gps'] = $gpsEntry;

                if ($activeOrderId > 0 && $ownerMatchSql !== '') {
                    $oSets = [];
                    $oParams = [];
                    if ($hasDriverLat) {
                        $oSets[] = "driver_lat = ?";
                        $oParams[] = $gpsEntry['lat'];
                    }
                    if ($hasDriverLng) {
                        $oSets[] = "driver_lng = ?";
                        $oParams[] = $gpsEntry['lng'];
                    }
                    if ($hasGpsUpdated) {
                        $oSets[] = "gps_updated_at = NOW()";
                    }
                    if (!empty($oSets)) {
                        $oParams[] = $activeOrderId;
                        $oParams = array_merge($oParams, $ownerMatchParams);
                        $pdo->prepare("UPDATE orders o SET " . implode(', ', $oSets) . " WHERE o.id = ? AND {$ownerMatchSql}")
                            ->execute($oParams);
                    }
                }

                $dSets = [];
                $dParams = [];
                if (in_array('current_lat', $driverCols, true)) {
                    $dSets[] = "current_lat = ?";
                    $dParams[] = $gpsEntry['lat'];
                }
                if (in_array('current_lng', $driverCols, true)) {
                    $dSets[] = "current_lng = ?";
                    $dParams[] = $gpsEntry['lng'];
                }
                if (in_array('last_seen_at', $driverCols, true)) {
                    $dSets[] = "last_seen_at = NOW()";
                }
                if (!empty($dSets) && $driverRecordId > 0) {
                    $dParams[] = $driverRecordId;
                    $pdo->prepare("UPDATE delivery_drivers SET " . implode(', ', $dSets) . " WHERE id = ?")
                        ->execute($dParams);
                }

                $orderLabel = $activeOrderId > 0 ? " para sa Order #{$activeOrderId}" : "";
                $flashSuccess = "Na-update ang live GPS location{$orderLabel} (" . number_format($gpsEntry['lat'], 6) . ", " . number_format($gpsEntry['lng'], 6) . ").";
            } else {
                $flashError = "Hindi wasto ang GPS coordinates na natanggap.";
            }
        }

        if ($action === 'mark_notif_read' && $hasNotifTable) {
            $pdo->prepare("UPDATE driver_notifications SET is_read = 1 WHERE driver_id IS NULL OR driver_id = ?")
                ->execute([$driverRecordId]);
            $flashSuccess = "Minarkahang nabasa na ang mga notification.";
        }

        $stmt->execute([$userId]);
        $driverProfile = $stmt->fetch(PDO::FETCH_ASSOC);
        $driverRecordId = (int) ($driverProfile['id'] ?? $driverRecordId);
        $driverStatus = strtolower(trim((string) ($driverProfile['status'] ?? 'available')));
    }

    $unassignedConds = [];
    if ($hasDriverId) {
        $unassignedConds[] = "(o.driver_id IS NULL OR o.driver_id = 0)";
    }
    if ($hasRiderId) {
        $unassignedConds[] = "(o.rider_id IS NULL OR o.rider_id = 0)";
    }

    if (!empty($unassignedConds)) {
        $unassignedWhere = implode(' AND ', $unassignedConds);
        $readyUnassignedStmt = $pdo->query("
            SELECT {$custQueryParts['select']}
            FROM orders o
            {$custQueryParts['joins']}
            WHERE {$unassignedWhere}
              AND LOWER(TRIM(REPLACE(o.status, '_', ' '))) IN ('ready to pick up', 'ready for pickup', 'ready', 'preparing', 'confirmed', 'accepted')
            ORDER BY o.id DESC
        ");
        $readyOrders = $readyUnassignedStmt->fetchAll(PDO::FETCH_ASSOC);

        if ($hasNotifTable && !empty($readyOrders)) {
            foreach ($readyOrders as $ro) {
                $roId = (int) $ro['id'];
                $chkNotif = $pdo->prepare("SELECT id FROM driver_notifications WHERE order_id = ? LIMIT 1");
                $chkNotif->execute([$roId]);
                if (!$chkNotif->fetch()) {
                    $custText = resolveCustomerName($ro);
                    $addrText = resolveOrderAddress($ro);
                    $notifMsg = "Ready to pick up na ang Customer Order #{$roId} ({$custText} • {$addrText}) galing sa franchise!";
                    $pdo->prepare("INSERT INTO driver_notifications (driver_id, order_id, message, is_read) VALUES (NULL, ?, ?, 0)")
                        ->execute([$roId, $notifMsg]);
                }
            }
        }
    } else {
        $readyOrders = [];
    }

    $myActiveOrders = [];
    $myHistoryOrders = [];
    if ($ownerMatchSql !== '' && ($driverRecordId > 0 || $userId > 0)) {
        $myStmt = $pdo->prepare("
            SELECT {$custQueryParts['select']}
            FROM orders o
            {$custQueryParts['joins']}
            WHERE {$ownerMatchSql}
            ORDER BY o.id DESC
            LIMIT 30
        ");
        $myStmt->execute($ownerMatchParams);
        $allMyOrders = $myStmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($allMyOrders as $mo) {
            $st = normalizeDriverOrderStatus((string) ($mo['status'] ?? ''));
            if (in_array($st, ['delivered', 'completed', 'cancelled', 'failed'], true)) {
                $myHistoryOrders[] = $mo;
            } else {
                $myActiveOrders[] = $mo;
            }
        }
    }

    $notifications = [];
    if ($hasNotifTable) {
        $nStmt = $pdo->prepare("
            SELECT n.*
            FROM driver_notifications n
            LEFT JOIN orders o ON n.order_id = o.id
            WHERE n.driver_id = ?
               OR (n.driver_id IS NULL AND (o.id IS NULL OR o.driver_id IS NULL OR o.driver_id = 0))
            ORDER BY n.id DESC
            LIMIT 10
        ");
        $nStmt->execute([$driverRecordId]);
        $notifications = $nStmt->fetchAll(PDO::FETCH_ASSOC);
    } else {
        foreach ($readyOrders as $ro) {
            $notifications[] = [
                'id' => (int) $ro['id'],
                'order_id' => (int) $ro['id'],
                'message' => "Ready to pick up na ang Customer Order #" . (int) $ro['id'] . " (" . resolveCustomerName($ro) . ") galing sa franchise.",
                'is_read' => 0,
                'created_at' => (string) ($ro['updated_at'] ?? $ro['created_at'] ?? date('Y-m-d H:i:s')),
            ];
        }
    }

    $franchisesById = [];
    $fCheck = $pdo->query("SHOW TABLES LIKE 'franchises'");
    if ($fCheck && $fCheck->fetch()) {
        $fStmt = $pdo->query("SELECT * FROM franchises");
        foreach ($fStmt->fetchAll(PDO::FETCH_ASSOC) as $fRow) {
            if (isset($fRow['id'])) {
                $franchisesById[(int) $fRow['id']] = $fRow;
            }
        }
    }

    $selectedOrderId = isset($_GET['order_id']) ? (int) $_GET['order_id'] : (isset($_GET['receipt_id']) ? (int) $_GET['receipt_id'] : 0);
    $autoPrint = isset($_GET['print']) && $_GET['print'] === '1';

    $monitoredOrder = null;
    if ($selectedOrderId > 0) {
        foreach (array_merge($myActiveOrders, $myHistoryOrders) as $o) {
            if ((int) ($o['id'] ?? 0) === $selectedOrderId) {
                $monitoredOrder = $o;
                break;
            }
        }
        if (!$monitoredOrder && $ownerMatchSql !== '') {
            $selOrderStmt = $pdo->prepare("SELECT {$custQueryParts['select']} FROM orders o {$custQueryParts['joins']} WHERE o.id = ? AND {$ownerMatchSql} LIMIT 1");
            $selOrderStmt->execute(array_merge([$selectedOrderId], $ownerMatchParams));
            $fetchedSel = $selOrderStmt->fetch(PDO::FETCH_ASSOC);
            if ($fetchedSel) {
                $monitoredOrder = $fetchedSel;
            }
        }
    }
    if (!$monitoredOrder && !empty($myActiveOrders)) {
        $monitoredOrder = $myActiveOrders[0];
    } elseif (!$monitoredOrder && !empty($myHistoryOrders)) {
        $monitoredOrder = $myHistoryOrders[0];
    }

    $receiptOrder = $monitoredOrder;

    $itemsByOrderId = [];
    $receiptReportsByOrderId = [];
    $allRiderOrderIds = [];
    foreach (array_merge($myActiveOrders, $myHistoryOrders) as $ordItem) {
        $oid = (int) ($ordItem['id'] ?? 0);
        if ($oid > 0) {
            $allRiderOrderIds[$oid] = $oid;
        }
    }

    if (!empty($allRiderOrderIds)) {
        $idList = array_values($allRiderOrderIds);
        $placeholders = implode(',', array_fill(0, count($idList), '?'));

        $repStmt = $pdo->prepare("SELECT * FROM delivery_receipt_reports WHERE order_id IN ({$placeholders})");
        $repStmt->execute($idList);
        foreach ($repStmt->fetchAll(PDO::FETCH_ASSOC) as $repRow) {
            $receiptReportsByOrderId[(int) $repRow['order_id']] = $repRow;
        }

        $oiCheck = $pdo->query("SHOW TABLES LIKE 'order_items'");
        if ($oiCheck && $oiCheck->fetch()) {
            $oiColsStmt = $pdo->query("SHOW COLUMNS FROM order_items");
            $oiCols = array_column($oiColsStmt->fetchAll(PDO::FETCH_ASSOC), 'Field');

            $orderFk = in_array('order_id', $oiCols, true) ? 'order_id' : null;
            if ($orderFk) {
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
                $sqlItems .= " FROM order_items oi {$joins} WHERE oi.{$orderFk} IN ({$placeholders})";
                $itemsStmt = $pdo->prepare($sqlItems);
                $itemsStmt->execute($idList);
                foreach ($itemsStmt->fetchAll(PDO::FETCH_ASSOC) as $rowItem) {
                    $parentOrderId = (int) ($rowItem[$orderFk] ?? 0);
                    $itemsByOrderId[$parentOrderId][] = $rowItem;
                }
            }
        }
    }

    $receiptItems = $receiptOrder ? ($itemsByOrderId[(int) $receiptOrder['id']] ?? []) : [];
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('delivery/index.php error: ' . $e->getMessage());
    $flashError = "Database error: " . $e->getMessage();
    $readyOrders = $readyOrders ?? [];
    $myActiveOrders = $myActiveOrders ?? [];
    $myHistoryOrders = $myHistoryOrders ?? [];
    $notifications = $notifications ?? [];
    $franchisesById = $franchisesById ?? [];
    $monitoredOrder = $monitoredOrder ?? null;
    $receiptOrder = $receiptOrder ?? null;
    $receiptItems = $receiptItems ?? [];
    $itemsByOrderId = $itemsByOrderId ?? [];
    $receiptReportsByOrderId = $receiptReportsByOrderId ?? [];
}

$baseDriverLat = (float) ($driverProfile['current_lat'] ?? ($_SESSION['last_gps']['lat'] ?? 10.874104));
$baseDriverLng = (float) ($driverProfile['current_lng'] ?? ($_SESSION['last_gps']['lng'] ?? 124.513234));

$orderGpsMap = [];
foreach (array_merge($myActiveOrders, $myHistoryOrders) as $ordGpsEntry) {
    $oid = (int) ($ordGpsEntry['id'] ?? 0);
    if ($oid <= 0) {
        continue;
    }
    $addrGps = resolveOrderAddress($ordGpsEntry);
    $sessGps = $_SESSION['order_gps'][$oid] ?? null;

    if ($sessGps && isset($sessGps['lat'], $sessGps['lng'])) {
        $dLat = (float) $sessGps['lat'];
        $dLng = (float) $sessGps['lng'];
        $gTime = (string) ($sessGps['updated_at'] ?? date('Y-m-d H:i:s'));
        $gSource = 'Synced GPS';
    } elseif (!empty($ordGpsEntry['driver_lat']) && !empty($ordGpsEntry['driver_lng'])) {
        $dLat = (float) $ordGpsEntry['driver_lat'];
        $dLng = (float) $ordGpsEntry['driver_lng'];
        $gTime = (string) ($ordGpsEntry['gps_updated_at'] ?? 'Database GPS');
        $gSource = 'Order GPS';
    } else {
        $dLat = $baseDriverLat;
        $dLng = $baseDriverLng;
        $gTime = 'Order Pin #' . $oid;
        $gSource = 'Driver Base';
    }

    [$destLat, $destLng] = computeUniqueOrderCoords($oid, $addrGps, $dLat, $dLng);

    $orderGpsMap[$oid] = [
        'lat' => $dLat,
        'lng' => $dLng,
        'dest_lat' => $destLat,
        'dest_lng' => $destLng,
        'updated_at' => $gTime,
        'source' => $gSource,
        'address' => $addrGps,
        'customer' => resolveCustomerName($ordGpsEntry),
    ];
}

function buildOrderPayload(
    array $ord,
    array $rawItems,
    ?array $reportRow,
    string $userName,
    int $driverRecordId,
    ?array $gpsInfo = null,
    array $franchisesById = []
): array {
    $oid = (int) ($ord['id'] ?? 0);
    $fInfo = resolveFranchiseInfo($ord, $franchisesById);
    $franchiseId = (int) $fInfo['id'];
    $franchiseName = (string) $fInfo['name'];
    $franchiseLocation = (string) $fInfo['location'];
    $custName = resolveCustomerName($ord);
    $phone = resolveCustomerPhone($ord);
    $address = resolveOrderAddress($ord);
    $payment = resolvePaymentMethod($ord, $reportRow);
    $status = (string) ($ord['status'] ?? 'Pending');
    $total = (float) ($ord['total_amount'] ?? 0);
    $createdAt = (string) ($ord['created_at'] ?? $ord['updated_at'] ?? date('Y-m-d H:i:s'));

    $formattedItems = [];
    $computedTotal = 0.0;
    foreach ($rawItems as $ri) {
        $itemName = (string) ($ri['item_name'] ?? $ri['food_name'] ?? $ri['menu_name'] ?? $ri['name'] ?? 'Order Item');
        $qty = (int) ($ri['quantity'] ?? $ri['qty'] ?? 1);
        $unitPrice = (float) ($ri['price'] ?? $ri['food_price'] ?? $ri['menu_price'] ?? 0);
        $lineSub = isset($ri['subtotal']) ? (float) $ri['subtotal'] : ($unitPrice * $qty);
        if ($unitPrice <= 0 && $qty > 0 && $lineSub > 0) {
            $unitPrice = $lineSub / $qty;
        }
        $computedTotal += $lineSub;
        $formattedItems[] = [
            'name' => $itemName,
            'qty' => $qty,
            'unit_price' => $unitPrice,
            'subtotal' => $lineSub,
        ];
    }

    $gLat = (float) ($gpsInfo['lat'] ?? 10.874104);
    $gLng = (float) ($gpsInfo['lng'] ?? 124.513234);
    $destLat = (float) ($gpsInfo['dest_lat'] ?? ($gLat + 0.008));
    $destLng = (float) ($gpsInfo['dest_lng'] ?? ($gLng + 0.008));

    $directionsUrl = "https://www.google.com/maps/dir/?api=1&origin="
        . urlencode($gLat . ',' . $gLng)
        . "&destination=" . urlencode($address)
        . "&travelmode=driving";

    return [
        'id' => $oid,
        'ref_code' => 'HABHAB-' . str_pad((string) $oid, 6, '0', STR_PAD_LEFT),
        'franchise_id' => $franchiseId,
        'franchise_name' => $franchiseName,
        'franchise_location' => $franchiseLocation,
        'driver_id' => $driverRecordId,
        'rider_name' => $userName,
        'customer_name' => $custName,
        'customer_phone' => $phone,
        'delivery_address' => $address,
        'payment_method' => $payment,
        'status' => $status,
        'created_at' => $createdAt,
        'total_amount' => $total > 0 ? $total : $computedTotal,
        'sent_to_franchise' => !empty($reportRow['sent_to_franchise']),
        'sent_at' => (string) ($reportRow['sent_at'] ?? ''),
        'receipt_note' => (string) ($reportRow['receipt_note'] ?? ''),
        'gps_lat' => $gLat,
        'gps_lng' => $gLng,
        'dest_lat' => $destLat,
        'dest_lng' => $destLng,
        'gps_updated_at' => (string) ($gpsInfo['updated_at'] ?? 'Hindi pa na-sync'),
        'gps_source' => (string) ($gpsInfo['source'] ?? 'Order Pin'),
        'directions_url' => $directionsUrl,
        'items' => $formattedItems,
        'print_url' => 'index.php?order_id=' . $oid . '&receipt_id=' . $oid . '&print=1',
    ];
}

$orderPayloadsMap = [];
foreach (array_merge($myActiveOrders, $myHistoryOrders) as $ordEntry) {
    $oid = (int) ($ordEntry['id'] ?? 0);
    if ($oid > 0) {
        $orderPayloadsMap[$oid] = buildOrderPayload(
            $ordEntry,
            $itemsByOrderId[$oid] ?? [],
            $receiptReportsByOrderId[$oid] ?? null,
            $userName,
            $driverRecordId,
            $orderGpsMap[$oid] ?? null,
            $franchisesById
        );
    }
}

$monitoredOrderId = (int) ($monitoredOrder['id'] ?? 0);
$activeGpsInfo = ($monitoredOrderId > 0 && isset($orderGpsMap[$monitoredOrderId]))
    ? $orderGpsMap[$monitoredOrderId]
    : [
        'lat' => $baseDriverLat,
        'lng' => $baseDriverLng,
        'dest_lat' => $baseDriverLat + 0.0085,
        'dest_lng' => $baseDriverLng + 0.0085,
        'updated_at' => (string) ($driverProfile['last_seen_at'] ?? ($_SESSION['last_gps']['updated_at'] ?? date('Y-m-d H:i:s'))),
        'source' => 'Driver Base',
        'address' => resolveOrderAddress($monitoredOrder),
        'customer' => resolveCustomerName($monitoredOrder),
    ];

$destinationAddress = (string) $activeGpsInfo['address'];
$currentLat = (float) $activeGpsInfo['lat'];
$currentLng = (float) $activeGpsInfo['lng'];
$destLat = (float) ($activeGpsInfo['dest_lat'] ?? ($currentLat + 0.0085));
$destLng = (float) ($activeGpsInfo['dest_lng'] ?? ($currentLng + 0.0085));
$gpsUpdatedAt = (string) $activeGpsInfo['updated_at'];
$gpsSourceLabel = (string) $activeGpsInfo['source'];

$googleMapsDirectionsUrl = "https://www.google.com/maps/dir/?api=1&origin="
    . urlencode($currentLat . ',' . $currentLng)
    . "&destination=" . urlencode($destinationAddress)
    . "&travelmode=driving";

$selectableOrders = array_merge($myActiveOrders, $myHistoryOrders);
$isAvailable = ($driverStatus === 'available');
?>
<!DOCTYPE html>
<html lang="tl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<meta name="theme-color" content="#0d0e11">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="format-detection" content="telephone=no">
<title>Delivery Driver Dashboard | HABHAB</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
<style>
:root {
    --bg-main: #0d0e11;
    --bg-card: #14161b;
    --bg-card-hover: #1a1d24;
    --bg-elevated: #1d2028;
    --bg-soft: #111318;
    --border-subtle: rgba(255, 255, 255, 0.08);
    --border-strong: rgba(216, 190, 138, 0.34);
    --text-primary: #f6f6f5;
    --text-secondary: #a6aab5;
    --text-muted: #727785;
    --accent: #d8be8a;
    --accent-hover: #e6d1a4;
    --accent-ink: #121212;
    --accent-soft: rgba(216, 190, 138, 0.13);
    --success: #4ade80;
    --success-bg: rgba(74, 222, 128, 0.13);
    --success-border: rgba(74, 222, 128, 0.32);
    --warn: #fbbf24;
    --warn-bg: rgba(251, 191, 36, 0.13);
    --warn-border: rgba(251, 191, 36, 0.34);
    --danger: #f87171;
    --danger-bg: rgba(248, 113, 113, 0.13);
    --danger-border: rgba(248, 113, 113, 0.34);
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
        radial-gradient(circle at 12% 4%, rgba(216, 190, 138, 0.08), transparent 34%),
        radial-gradient(circle at 88% 10%, rgba(74, 222, 128, 0.04), transparent 28%),
        var(--bg-main);
    color: var(--text-primary);
    min-height: 100dvh;
    line-height: 1.48;
    overflow-x: clip;
    padding: calc(0.75rem + env(safe-area-inset-top)) clamp(10px, 3.5vw, 32px) calc(2.2rem + env(safe-area-inset-bottom));
}

a, button, input, label {
    touch-action: manipulation;
}

a:focus-visible, button:focus-visible, input:focus-visible {
    outline: 2px solid var(--accent);
    outline-offset: 2px;
}

.page-shell {
    width: 100%;
    max-width: 1280px;
    margin: 0 auto;
}

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    background: linear-gradient(180deg, rgba(255, 255, 255, 0.02), rgba(255, 255, 255, 0)), var(--bg-card);
    border: 1px solid var(--border-subtle);
    border-radius: 16px;
    padding: 13px 16px;
    margin-bottom: 10px;
    box-shadow: 0 12px 28px rgba(0, 0, 0, 0.25);
}

.rider-title-row {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
}

.topbar h1 {
    font-size: clamp(1.06rem, 2vw, 1.32rem);
    font-weight: 800;
    color: var(--text-primary);
    letter-spacing: -0.01em;
}

.queue-chip {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 3px 9px;
    border-radius: 999px;
    font-size: 0.68rem;
    font-weight: 700;
    background: var(--accent-soft);
    border: 1px solid var(--border-strong);
    color: var(--accent);
}

.topbar p {
    color: var(--text-secondary);
    font-size: 0.74rem;
    margin-top: 3px;
    overflow-wrap: anywhere;
}

.actions {
    display: flex;
    gap: 7px;
    flex-wrap: wrap;
    align-items: center;
}

.status-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    display: inline-block;
}

.status-dot.online {
    background: var(--success);
    box-shadow: 0 0 8px rgba(74, 222, 128, 0.7);
}

.status-dot.offline {
    background: var(--danger);
}

.steps-strip {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 8px;
    margin-bottom: 10px;
}

.step-box {
    background: var(--bg-card);
    border: 1px solid var(--border-subtle);
    border-radius: 12px;
    padding: 9px 12px;
    display: flex;
    align-items: center;
    gap: 10px;
    font-size: 0.72rem;
    color: var(--text-secondary);
}

.step-num {
    width: 24px;
    height: 24px;
    border-radius: 999px;
    background: var(--accent-soft);
    border: 1px solid var(--border-strong);
    color: var(--accent);
    font-size: 0.72rem;
    font-weight: 800;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.step-box strong {
    color: var(--text-primary);
    display: block;
    font-size: 0.76rem;
    margin-bottom: 1px;
}

.quick-jump-bar {
    display: none;
}

.focus-bar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 8px;
    background: var(--bg-card);
    border: 1px solid var(--border-subtle);
    border-radius: 13px;
    padding: 9px 13px;
    margin-bottom: 12px;
}

.focus-bar-label {
    font-size: 0.73rem;
    font-weight: 700;
    color: var(--text-secondary);
    display: flex;
    align-items: center;
    gap: 6px;
}

.focus-bar-label i {
    color: var(--accent);
}

.order-switch-bar {
    display: flex;
    gap: 6px;
    flex-wrap: nowrap;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
    scrollbar-width: none;
    max-width: 100%;
    padding-bottom: 2px;
}

.order-switch-bar::-webkit-scrollbar {
    display: none;
}

.order-tab {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    min-height: 34px;
    padding: 5px 12px;
    border-radius: 999px;
    font-size: 0.72rem;
    font-weight: 700;
    text-decoration: none;
    background: var(--bg-elevated);
    color: var(--text-secondary);
    border: 1px solid var(--border-subtle);
    white-space: nowrap;
    flex-shrink: 0;
    transition: all 0.15s ease;
}

.order-tab:hover {
    border-color: var(--border-strong);
    color: var(--accent);
}

.order-tab.active {
    background: var(--accent);
    color: var(--accent-ink);
    border-color: var(--accent);
}

.btn {
    position: relative;
    z-index: 2;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    min-height: var(--touch-min);
    padding: 7px 12px;
    border-radius: 10px;
    font-size: 0.75rem;
    font-weight: 700;
    text-decoration: none;
    border: 1px solid var(--border-subtle);
    background: var(--bg-elevated);
    color: var(--text-primary);
    cursor: pointer;
    white-space: nowrap;
    transition: background 0.16s ease, border-color 0.16s ease, color 0.16s ease, transform 0.12s ease;
}

.btn:hover {
    background: var(--bg-card-hover);
    border-color: var(--border-strong);
    color: var(--accent);
}

.btn:active {
    transform: scale(0.99);
}

.btn:disabled {
    opacity: 0.45;
    cursor: not-allowed;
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
}

.btn-pickup {
    background: var(--accent-soft);
    color: var(--accent);
    border-color: var(--border-strong);
}

.btn-pickup:hover {
    background: rgba(216, 190, 138, 0.22);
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

.btn-sm {
    min-height: 36px;
    padding: 6px 10px;
    font-size: 0.73rem;
    border-radius: 9px;
}

.alert {
    padding: 10px 14px;
    border-radius: 12px;
    margin-bottom: 12px;
    font-size: 0.8rem;
    font-weight: 600;
    display: flex;
    align-items: center;
    gap: 8px;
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

.grid-2 {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(0, 1.32fr);
    gap: 14px;
    margin-bottom: 14px;
}

.card {
    background: var(--bg-card);
    border: 1px solid var(--border-subtle);
    border-radius: 16px;
    padding: clamp(12px, 2.2vw, 18px);
    margin-bottom: 14px;
    box-shadow: 0 12px 28px rgba(0, 0, 0, 0.26);
    min-width: 0;
}

.card-highlight {
    border-color: var(--success);
    box-shadow: 0 0 0 2px rgba(74, 222, 128, 0.22);
}

.card-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
    margin-bottom: 11px;
    padding-bottom: 9px;
    border-bottom: 1px solid var(--border-subtle);
}

.card h2 {
    font-size: clamp(0.92rem, 1.6vw, 1.04rem);
    font-weight: 800;
    color: var(--text-primary);
    display: flex;
    align-items: center;
    gap: 8px;
    letter-spacing: -0.01em;
}

.card h2 i {
    color: var(--accent);
    flex-shrink: 0;
}

.meta {
    color: var(--text-secondary);
    font-size: 0.78rem;
    line-height: 1.55;
    overflow-wrap: anywhere;
}

.gps-badge-strip {
    display: flex;
    gap: 6px;
    flex-wrap: wrap;
    margin: 6px 0 8px;
}

.gps-tag {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 4px 9px;
    border-radius: 8px;
    background: var(--bg-elevated);
    border: 1px solid var(--border-subtle);
    font-size: 0.69rem;
    color: var(--text-primary);
    overflow-wrap: anywhere;
}

.gps-tag i {
    color: var(--accent);
}

.gps-route-legend {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: 0.7rem;
    color: var(--text-secondary);
    margin-top: 6px;
}

.red-line-swatch {
    display: inline-block;
    width: 18px;
    height: 4px;
    border-radius: 999px;
    background: #ef4444;
    box-shadow: 0 0 6px rgba(239, 68, 68, 0.75);
}

.gps-status-note {
    font-size: 0.72rem;
    color: var(--text-secondary);
    margin-top: 6px;
    overflow-wrap: anywhere;
}

.pill {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 3px 9px;
    border-radius: 999px;
    font-size: 0.64rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    background: var(--bg-elevated);
    border: 1px solid var(--border-subtle);
    color: var(--text-primary);
    white-space: nowrap;
}

.pill-ready {
    background: var(--accent-soft);
    border-color: var(--border-strong);
    color: var(--accent);
}

.pill-active {
    background: var(--warn-bg);
    border-color: var(--warn-border);
    color: var(--warn);
}

.pill-done {
    background: var(--success-bg);
    border-color: var(--success-border);
    color: var(--success);
}

.notif-list {
    display: grid;
    gap: 8px;
    max-height: 270px;
    overflow-y: auto;
    -webkit-overflow-scrolling: touch;
    padding-right: 2px;
}

.notif-item {
    background: var(--bg-soft);
    border: 1px solid var(--border-subtle);
    border-left: 3px solid var(--accent);
    border-radius: 10px;
    padding: 9px 11px;
    font-size: 0.74rem;
    display: flex;
    justify-content: space-between;
    gap: 8px;
    align-items: flex-start;
    overflow-wrap: anywhere;
}

.notif-item.read {
    opacity: 0.65;
    border-left-color: var(--text-muted);
}

.notif-body {
    color: var(--text-primary);
    line-height: 1.42;
}

.notif-time {
    color: var(--text-muted);
    font-size: 0.66rem;
    margin-top: 4px;
    display: inline-flex;
    align-items: center;
    gap: 4px;
}

.map-frame {
    width: 100%;
    height: clamp(210px, 28vw, 255px);
    border: 1px solid var(--border-subtle);
    border-radius: 12px;
    margin-top: 9px;
    background: #101216;
    z-index: 1;
}

.receipt-paper {
    background: var(--bg-soft);
    border: 1px solid var(--border-subtle);
    border-radius: 13px;
    padding: clamp(12px, 2.2vw, 16px);
}

.receipt-brand-bar {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    flex-wrap: wrap;
    gap: 10px;
    padding-bottom: 10px;
    margin-bottom: 10px;
    border-bottom: 1px dashed var(--border-strong);
}

.receipt-brand-title {
    font-size: clamp(0.92rem, 1.7vw, 1.04rem);
    font-weight: 900;
    color: var(--accent);
}

.receipt-brand-sub {
    color: var(--text-secondary);
    font-size: 0.73rem;
    margin-top: 2px;
    line-height: 1.48;
    overflow-wrap: anywhere;
}

.receipt-meta-strip {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    gap: 8px;
    background: var(--bg-card);
    border: 1px solid var(--border-subtle);
    border-radius: 10px;
    padding: 10px 12px;
    margin-bottom: 10px;
    font-size: 0.76rem;
}

.receipt-meta-strip > div {
    min-width: 0;
    overflow-wrap: anywhere;
}

.receipt-k {
    color: var(--text-muted);
    font-size: 0.6rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    display: block;
    margin-bottom: 2px;
}

.receipt-v {
    font-weight: 700;
    color: var(--text-primary);
}

.receipt-v-sub {
    display: block;
    font-size: 0.7rem;
    font-weight: 500;
    color: var(--text-secondary);
    margin-top: 2px;
}

.receipt-summary-box {
    margin-top: 10px;
    padding-top: 8px;
    border-top: 1px dashed var(--border-subtle);
    display: flex;
    flex-direction: column;
    gap: 5px;
    font-size: 0.78rem;
}

.receipt-summary-row {
    display: flex;
    justify-content: space-between;
    color: var(--text-secondary);
}

.receipt-total {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding-top: 7px;
    margin-top: 3px;
    border-top: 1px solid var(--border-subtle);
    font-size: clamp(0.94rem, 1.8vw, 1.06rem);
    font-weight: 900;
    color: var(--accent);
}

.receipt-audit-foot {
    margin-top: 10px;
    padding: 9px 11px;
    border-radius: 10px;
    background: var(--bg-card);
    border: 1px solid var(--border-subtle);
    font-size: 0.72rem;
    color: var(--text-secondary);
    overflow-wrap: anywhere;
}

.chip-btn {
    min-height: 34px;
    padding: 5px 10px;
    border-radius: 999px;
    font-size: 0.7rem;
    font-weight: 600;
    background: var(--bg-elevated);
    color: var(--text-primary);
    border: 1px solid var(--border-subtle);
    cursor: pointer;
}

.chip-btn:hover {
    border-color: var(--border-strong);
    color: var(--accent);
}

.table-wrap {
    width: 100%;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
}

table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.78rem;
}

th, td {
    text-align: left;
    padding: 9px 10px;
    border-bottom: 1px solid var(--border-subtle);
    vertical-align: middle;
}

th {
    color: var(--text-muted);
    font-size: 0.62rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    white-space: nowrap;
}

.row-actions {
    position: relative;
    z-index: 2;
    display: flex;
    gap: 6px;
    flex-wrap: wrap;
    align-items: center;
}

.mobile-order-list {
    display: none;
}

.empty {
    color: var(--text-muted);
    font-size: 0.78rem;
    padding: 8px 0;
}

.receipt-modal-backdrop {
    display: none;
    position: fixed;
    inset: 0;
    z-index: 9999;
    background: rgba(0, 0, 0, 0.82);
    backdrop-filter: blur(6px);
    padding: calc(12px + env(safe-area-inset-top)) calc(12px + env(safe-area-inset-right)) calc(12px + env(safe-area-inset-bottom)) calc(12px + env(safe-area-inset-left));
    overflow-y: auto;
    align-items: center;
    justify-content: center;
}

.receipt-modal-backdrop.open {
    display: flex;
}

.receipt-modal-dialog {
    width: 100%;
    max-width: 700px;
    max-height: 90dvh;
    overflow-y: auto;
    -webkit-overflow-scrolling: touch;
    background: var(--bg-card);
    border: 1px solid var(--border-strong);
    border-radius: 16px;
    padding: clamp(13px, 2.5vw, 18px);
    box-shadow: 0 24px 60px rgba(0, 0, 0, 0.72);
}

.receipt-modal-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 8px;
    margin-bottom: 11px;
    padding-bottom: 8px;
    border-bottom: 1px solid var(--border-subtle);
}

.receipt-modal-head h2 i {
    color: var(--accent);
}

.receipt-modal-foot {
    display: flex;
    justify-content: flex-end;
    gap: 8px;
    flex-wrap: wrap;
    margin-top: 12px;
}

@media (max-width: 900px) {
    .grid-2, .steps-strip {
        grid-template-columns: 1fr;
    }
    .grid-2 .card {
        margin-bottom: 0;
    }
}

@media (max-width: 720px) {
    body {
        padding: calc(0.6rem + env(safe-area-inset-top)) 10px calc(2rem + env(safe-area-inset-bottom));
    }

    .topbar {
        padding: 11px 12px;
        border-radius: 14px;
        gap: 9px;
    }

    .actions {
        width: 100%;
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 7px;
    }

    .actions > form {
        grid-column: 1 / -1;
        width: 100%;
    }

    .actions > form .btn,
    .actions > a.btn {
        width: 100%;
        min-height: 38px;
    }

    .steps-strip {
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 6px;
        margin-bottom: 8px;
    }

    .step-box {
        padding: 7px 8px;
        border-radius: 10px;
        flex-direction: column;
        align-items: flex-start;
        gap: 4px;
    }

    .step-num {
        width: 20px;
        height: 20px;
        font-size: 0.65rem;
    }

    .step-box strong {
        font-size: 0.7rem;
        line-height: 1.2;
    }

    .step-box > div > span,
    .step-box > div {
        font-size: 0.64rem;
        line-height: 1.25;
    }

    .quick-jump-bar {
        display: flex;
        gap: 6px;
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
        scrollbar-width: none;
        margin-bottom: 8px;
        padding-bottom: 2px;
    }

    .quick-jump-bar::-webkit-scrollbar {
        display: none;
    }

    .jump-pill {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        min-height: 32px;
        padding: 4px 11px;
        border-radius: 999px;
        background: var(--bg-card);
        border: 1px solid var(--border-subtle);
        color: var(--text-secondary);
        font-size: 0.7rem;
        font-weight: 700;
        text-decoration: none;
        white-space: nowrap;
        flex-shrink: 0;
    }

    .jump-pill i {
        color: var(--accent);
    }

    .jump-pill:hover {
        border-color: var(--border-strong);
        color: var(--accent);
    }

    .focus-bar {
        padding: 8px 11px;
        border-radius: 12px;
        margin-bottom: 10px;
    }

    .card {
        padding: 12px;
        border-radius: 14px;
        margin-bottom: 10px;
    }

    .notif-list {
        max-height: 205px;
    }

    .map-frame {
        height: 195px;
    }

    .order-table-wrap {
        display: none;
    }

    .mobile-order-list {
        display: grid;
        gap: 10px;
    }

    .m-order-card {
        background: var(--bg-soft);
        border: 1px solid var(--border-subtle);
        border-radius: 13px;
        padding: 11px 12px;
        display: flex;
        flex-direction: column;
        gap: 8px;
    }

    .m-order-top {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 8px;
        padding-bottom: 7px;
        border-bottom: 1px solid var(--border-subtle);
    }

    .m-order-id {
        font-size: 0.88rem;
        font-weight: 800;
        color: var(--accent);
    }

    .m-order-cust {
        font-size: 0.86rem;
        font-weight: 700;
        color: var(--text-primary);
        overflow-wrap: anywhere;
    }

    .m-order-addr {
        font-size: 0.74rem;
        color: var(--text-secondary);
        line-height: 1.42;
        margin-top: 2px;
        overflow-wrap: anywhere;
    }

    .m-order-pay-row {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 8px;
        background: var(--bg-card);
        border: 1px solid var(--border-subtle);
        border-radius: 9px;
        padding: 7px 10px;
        font-size: 0.75rem;
    }

    .m-order-total {
        font-size: 0.86rem;
        font-weight: 800;
        color: var(--accent);
    }

    .m-order-actions {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 6px;
        margin-top: 2px;
    }

    .m-order-actions > form {
        width: 100%;
    }

    .m-order-actions > form .btn,
    .m-order-actions > a.btn,
    .m-order-actions > button.btn {
        width: 100%;
        min-height: 36px;
    }

    .m-action-span-2 {
        grid-column: 1 / -1;
    }

    .receipt-modal-foot .btn {
        flex: 1 1 auto;
    }
}

@media print {
    * {
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }
    body {
        background: #ffffff !important;
        color: #111111 !important;
        padding: 16px !important;
    }
    .topbar, .steps-strip, .quick-jump-bar, .focus-bar, .grid-2, .card:not(#customerReceiptCard), .no-print, .receipt-modal-backdrop {
        display: none !important;
    }
    #customerReceiptCard {
        display: block !important;
        border: 1px solid #222222 !important;
        background: #ffffff !important;
        color: #111111 !important;
        box-shadow: none !important;
        margin: 0 !important;
        padding: 18px !important;
    }
    .receipt-paper, .receipt-meta-strip, .receipt-audit-foot {
        background: #ffffff !important;
        color: #111111 !important;
        border-color: #cccccc !important;
    }
    .receipt-brand-bar, .receipt-summary-box, .receipt-total, th, td {
        border-color: #cccccc !important;
        color: #111111 !important;
    }
    .receipt-v, .receipt-v-sub, .receipt-summary-row, .receipt-brand-title {
        color: #111111 !important;
    }
    .pill {
        background: #f3f4f6 !important;
        color: #111111 !important;
        border-color: #9ca3af !important;
    }
}
</style>
</head>
<body>

<div class="page-shell">
<div class="topbar">
    <div>
        <div class="rider-title-row">
            <h1>Delivery Driver Portal</h1>
            <span class="queue-chip">
                <i class="fa-solid fa-motorcycle"></i>
                Queue: <?= count($myActiveOrders) ?>/<?= MAX_ACTIVE_DRIVER_ORDERS ?>
            </span>
        </div>
        <p>
            Rider: <strong><?= htmlspecialchars($userName, ENT_QUOTES, 'UTF-8') ?></strong>
            • Driver #<?= $driverRecordId ?> (User #<?= $userId ?>)
        </p>
    </div>
    <div class="actions">
        <form method="POST" action="index.php">
            <input type="hidden" name="action" value="toggle_status">
            <button type="submit" class="btn">
                <span class="status-dot <?= $isAvailable ? 'online' : 'offline' ?>"></span>
                Status: <?= htmlspecialchars(strtoupper($driverStatus), ENT_QUOTES, 'UTF-8') ?>
            </button>
        </form>
        <a href="../index.php" class="btn"><i class="fa-solid fa-house"></i> Marketplace</a>
        <a href="logout.php" class="btn btn-primary"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
    </div>
</div>

<div class="steps-strip no-print">
    <div class="step-box">
        <span class="step-num">1</span>
        <div><strong>Mag-claim</strong><span>Pumili sa Ready to Pick Up.</span></div>
    </div>
    <div class="step-box">
        <span class="step-num">2</span>
        <div><strong>GPS & Ruta</strong><span>I-sync at buksan ang Maps.</span></div>
    </div>
    <div class="step-box">
        <span class="step-num">3</span>
        <div><strong>Receipt</strong><span>I-send sa Franchise pag-deliver.</span></div>
    </div>
</div>

<div class="quick-jump-bar no-print" aria-label="Mabilis na paglipat ng bahagi">
    <a href="#myTripsCard" class="jump-pill"><i class="fa-solid fa-motorcycle"></i> Biyahe (<?= count($myActiveOrders) ?>)</a>
    <a href="#readyOrdersCard" class="jump-pill"><i class="fa-solid fa-box-open"></i> Ready (<?= count($readyOrders) ?>)</a>
    <a href="#liveGpsCard" class="jump-pill"><i class="fa-solid fa-location-crosshairs"></i> GPS</a>
    <a href="#customerReceiptCard" class="jump-pill"><i class="fa-solid fa-receipt"></i> Receipt</a>
    <a href="#notifCard" class="jump-pill"><i class="fa-solid fa-bell"></i> Abiso</a>
</div>

<?php if (!empty($selectableOrders)): ?>
<div class="focus-bar no-print">
    <div class="focus-bar-label">
        <i class="fa-solid fa-sliders"></i>
        <span>Napiling Order:</span>
    </div>
    <div class="order-switch-bar">
        <?php foreach ($selectableOrders as $selTab): ?>
            <?php
                $sId = (int) $selTab['id'];
                $sCust = resolveCustomerName($selTab);
                $sSt = (string) ($selTab['status'] ?? '');
                $isCur = ($sId === $monitoredOrderId);
            ?>
            <a
                href="index.php?order_id=<?= $sId ?>"
                class="order-tab <?= $isCur ? 'active' : '' ?>"
                title="<?= htmlspecialchars($sCust . ' — ' . resolveOrderAddress($selTab), ENT_QUOTES, 'UTF-8') ?>"
            >
                <i class="fa-solid <?= normalizeDriverOrderStatus($sSt) === 'delivered' ? 'fa-circle-check' : 'fa-motorcycle' ?>"></i>
                #<?= $sId ?> • <?= htmlspecialchars($sCust, ENT_QUOTES, 'UTF-8') ?>
            </a>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<?php if ($flashSuccess !== ''): ?>
    <div class="alert alert-success">
        <i class="fa-solid fa-circle-check"></i>
        <span><?= htmlspecialchars($flashSuccess, ENT_QUOTES, 'UTF-8') ?></span>
    </div>
<?php endif; ?>

<?php if ($flashError !== ''): ?>
    <div class="alert alert-error">
        <i class="fa-solid fa-circle-exclamation"></i>
        <span><?= htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8') ?></span>
    </div>
<?php endif; ?>

<div class="grid-2">
    <div class="card" style="margin-bottom:0;" id="notifCard">
        <div class="card-header">
            <h2><i class="fa-solid fa-bell"></i> Bagong Abiso</h2>
            <?php if (!empty($notifications)): ?>
                <form method="POST" action="index.php<?= $monitoredOrderId > 0 ? '?order_id=' . $monitoredOrderId : '' ?>" style="display:inline;">
                    <input type="hidden" name="action" value="mark_notif_read">
                    <button type="submit" class="btn btn-sm">Mark All Read</button>
                </form>
            <?php endif; ?>
        </div>

        <?php if (empty($notifications)): ?>
            <p class="empty">Walang bagong notification sa ngayon.</p>
        <?php else: ?>
            <div class="notif-list">
                <?php foreach ($notifications as $notif): ?>
                    <?php $isRead = !empty($notif['is_read']); ?>
                    <div class="notif-item <?= $isRead ? 'read' : '' ?>">
                        <div>
                            <div class="notif-body"><?= htmlspecialchars((string) ($notif['message'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                            <?php if (!empty($notif['created_at'])): ?>
                                <div class="notif-time"><i class="fa-regular fa-clock"></i> <?= htmlspecialchars((string) $notif['created_at'], ENT_QUOTES, 'UTF-8') ?></div>
                            <?php endif; ?>
                        </div>
                        <?php if (!empty($notif['order_id'])): ?>
                            <a href="index.php?order_id=<?= (int) $notif['order_id'] ?>" class="pill pill-ready" style="text-decoration:none;">
                                #<?= (int) $notif['order_id'] ?>
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="card" style="margin-bottom:0;" id="liveGpsCard">
        <div class="card-header">
            <h2>
                <i class="fa-solid fa-location-crosshairs"></i>
                GPS & Ruta <?= $monitoredOrderId > 0 ? '(Order #' . $monitoredOrderId . ')' : '' ?>
            </h2>
            <a id="gpsDirectionsLink" href="<?= htmlspecialchars($googleMapsDirectionsUrl, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-primary">
                <i class="fa-solid fa-diamond-turn-right"></i> Google Maps Route
            </a>
        </div>

        <div class="gps-badge-strip">
            <span class="gps-tag"><i class="fa-solid fa-map-pin"></i> <span id="gpsSourceText"><?= htmlspecialchars($gpsSourceLabel, ENT_QUOTES, 'UTF-8') ?></span></span>
            <span class="gps-tag"><i class="fa-solid fa-crosshairs"></i> <span id="gpsCoordsText"><?= number_format($currentLat, 6) ?>, <?= number_format($currentLng, 6) ?></span></span>
            <span class="gps-tag"><i class="fa-regular fa-clock"></i> <span id="gpsUpdatedText"><?= htmlspecialchars($gpsUpdatedAt, ENT_QUOTES, 'UTF-8') ?></span></span>
        </div>

        <div class="meta">
            <div>
                <strong>Destination:</strong>
                <?= $monitoredOrderId > 0 ? '<strong>Order #' . $monitoredOrderId . ' (' . htmlspecialchars(resolveCustomerName($monitoredOrder), ENT_QUOTES, 'UTF-8') . '):</strong> ' : '' ?>
                <span id="gpsDestText"><?= htmlspecialchars($destinationAddress, ENT_QUOTES, 'UTF-8') ?></span>
            </div>
            <div class="gps-route-legend">
                <span class="red-line-swatch"></span>
                <span>Pulang linya: Driver patungo sa lokasyon ng order / destination</span>
            </div>
        </div>

        <form id="gpsUpdateForm" method="POST" action="index.php<?= $monitoredOrderId > 0 ? '?order_id=' . $monitoredOrderId : '' ?>" class="row-actions" style="margin-top:8px;">
            <input type="hidden" name="action" value="update_gps">
            <input type="hidden" name="active_order_id" id="gpsActiveOrderInput" value="<?= $monitoredOrderId ?>">
            <input type="hidden" name="lat" id="gpsLatInput" value="<?= htmlspecialchars((string) $currentLat, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="lng" id="gpsLngInput" value="<?= htmlspecialchars((string) $currentLng, ENT_QUOTES, 'UTF-8') ?>">
            <button type="button" id="syncGpsBtn" class="btn btn-sm btn-pickup">
                <i class="fa-solid fa-satellite-dish"></i> Sync GPS <?= $monitoredOrderId > 0 ? '#' . $monitoredOrderId : '' ?>
            </button>
            <button type="button" id="simGpsBtn" class="btn btn-sm">
                <i class="fa-solid fa-location-arrow"></i> Test Live Ping
            </button>
        </form>

        <div id="gpsLiveFeedback" class="gps-status-note"></div>

        <div id="liveOrderMapFrame" class="map-frame" aria-label="GPS Route Map"></div>
    </div>
</div>

<div class="card <?= $autoPrint ? 'card-highlight' : '' ?>" id="customerReceiptCard">
    <div class="card-header">
        <h2>
            <i class="fa-solid fa-receipt"></i>
            HABHAB Delivery Receipt <?= $receiptOrder ? '(Order #' . (int) $receiptOrder['id'] . ')' : '' ?>
        </h2>
        <?php if ($receiptOrder): ?>
            <?php
                $rId = (int) $receiptOrder['id'];
                $rRep = $receiptReportsByOrderId[$rId] ?? null;
                $rFInfo = resolveFranchiseInfo($receiptOrder, $franchisesById);
                $rCustName = resolveCustomerName($receiptOrder);
                $rPhone = resolveCustomerPhone($receiptOrder);
                $rAddress = resolveOrderAddress($receiptOrder);
                $rPayment = resolvePaymentMethod($receiptOrder, $rRep);
                $rStatus = (string) ($receiptOrder['status'] ?? 'Pending');
                $rTotal = (float) ($receiptOrder['total_amount'] ?? 0);
                $rRefCode = 'HABHAB-' . str_pad((string) $rId, 6, '0', STR_PAD_LEFT);
                $rFranchiseId = (int) $rFInfo['id'];
                $rFranchiseName = (string) $rFInfo['name'];
                $rFranchiseLoc = (string) $rFInfo['location'];
                $rCreatedAt = (string) ($receiptOrder['created_at'] ?? $receiptOrder['updated_at'] ?? date('Y-m-d H:i:s'));
                $rItemsPayload = $orderPayloadsMap[$rId]['items'] ?? [];
                $rIsDelivered = normalizeDriverOrderStatus($rStatus) === 'delivered';
            ?>
            <div class="row-actions no-print">
                <span class="pill <?= $rIsDelivered ? 'pill-done' : 'pill-active' ?>">
                    <i class="fa-solid <?= $rIsDelivered ? 'fa-circle-check' : 'fa-clock' ?>"></i>
                    <?= htmlspecialchars($rStatus, ENT_QUOTES, 'UTF-8') ?>
                </span>
                <button
                    type="button"
                    class="btn btn-sm btn-success js-open-confirm-send"
                    data-order-id="<?= $rId ?>"
                    data-ref="<?= htmlspecialchars($rRefCode, ENT_QUOTES, 'UTF-8') ?>"
                    data-pickup="<?= htmlspecialchars($rFranchiseName . ' — ' . $rFranchiseLoc, ENT_QUOTES, 'UTF-8') ?>"
                    data-customer="<?= htmlspecialchars($rCustName . ($rPhone !== '' ? ' (' . $rPhone . ')' : ''), ENT_QUOTES, 'UTF-8') ?>"
                    data-address="<?= htmlspecialchars($rAddress, ENT_QUOTES, 'UTF-8') ?>"
                    data-payment="<?= htmlspecialchars($rPayment, ENT_QUOTES, 'UTF-8') ?>"
                    data-total="₱<?= number_format($rTotal, 2) ?>"
                    data-items="<?= htmlspecialchars(json_encode($rItemsPayload), ENT_QUOTES, 'UTF-8') ?>"
                >
                    <i class="fa-solid fa-paper-plane"></i>
                    Review & Send Receipt
                </button>
                <button type="button" onclick="window.print()" class="btn btn-sm">
                    <i class="fa-solid fa-print"></i> Print
                </button>
            </div>
        <?php endif; ?>
    </div>

    <?php if (!$receiptOrder): ?>
        <p class="empty">Walang napiling order para sa Delivery Receipt.</p>
    <?php else: ?>
        <div class="receipt-paper">
            <div class="receipt-brand-bar">
                <div>
                    <div class="receipt-brand-title">HABHAB DELIVERY RECEIPT</div>
                    <div class="receipt-brand-sub">
                        Ref: <strong><?= htmlspecialchars($rRefCode, ENT_QUOTES, 'UTF-8') ?></strong> • Order <strong>#<?= $rId ?></strong>
                        • Franchise: <strong><?= htmlspecialchars($rFranchiseName, ENT_QUOTES, 'UTF-8') ?></strong><?= $rFranchiseId > 0 ? ' (#' . $rFranchiseId . ')' : '' ?><br>
                        Rider: <strong><?= htmlspecialchars($userName, ENT_QUOTES, 'UTF-8') ?></strong> (Driver #<?= $driverRecordId ?>) • <?= htmlspecialchars($rCreatedAt, ENT_QUOTES, 'UTF-8') ?>
                    </div>
                </div>
                <span class="pill <?= $rIsDelivered ? 'pill-done' : 'pill-active' ?>"><?= htmlspecialchars($rStatus, ENT_QUOTES, 'UTF-8') ?></span>
            </div>

            <div class="receipt-meta-strip">
                <div>
                    <span class="receipt-k">Franchise / Pickup Location</span>
                    <span class="receipt-v"><?= htmlspecialchars($rFranchiseName, ENT_QUOTES, 'UTF-8') ?></span>
                    <span class="receipt-v-sub"><i class="fa-solid fa-store"></i> <?= htmlspecialchars($rFranchiseLoc, ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <div>
                    <span class="receipt-k">Customer</span>
                    <span class="receipt-v">
                        <?= htmlspecialchars($rCustName, ENT_QUOTES, 'UTF-8') ?>
                        <?php if ($rPhone !== ''): ?>
                            <span style="color:var(--text-secondary);font-weight:500;">(<?= htmlspecialchars($rPhone, ENT_QUOTES, 'UTF-8') ?>)</span>
                        <?php endif; ?>
                    </span>
                </div>
                <div>
                    <span class="receipt-k">Delivery Address</span>
                    <span class="receipt-v"><?= htmlspecialchars($rAddress, ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <div>
                    <span class="receipt-k">Payment Method</span>
                    <span class="receipt-v"><?= htmlspecialchars($rPayment, ENT_QUOTES, 'UTF-8') ?></span>
                </div>
            </div>

            <?php if (!empty($receiptItems)): ?>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Item</th>
                                <th>Qty</th>
                                <th>Unit Price</th>
                                <th>Subtotal</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                                $computedTotal = 0.0;
                                foreach ($receiptItems as $ri):
                                    $itemName = (string) ($ri['item_name'] ?? $ri['food_name'] ?? $ri['menu_name'] ?? $ri['name'] ?? 'Order Item');
                                    $qty = (int) ($ri['quantity'] ?? $ri['qty'] ?? 1);
                                    $unitPrice = (float) ($ri['price'] ?? $ri['food_price'] ?? $ri['menu_price'] ?? 0);
                                    $lineSub = isset($ri['subtotal']) ? (float) $ri['subtotal'] : ($unitPrice * $qty);
                                    if ($unitPrice <= 0 && $qty > 0 && $lineSub > 0) {
                                        $unitPrice = $lineSub / $qty;
                                    }
                                    $computedTotal += $lineSub;
                            ?>
                                <tr>
                                    <td><?= htmlspecialchars($itemName, ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= $qty ?></td>
                                    <td>₱<?= number_format($unitPrice, 2) ?></td>
                                    <td><strong style="color:var(--accent);">₱<?= number_format($lineSub, 2) ?></strong></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="empty">Walang nakalistang item rows sa `order_items` para sa order na ito.</p>
            <?php endif; ?>

            <?php $finalReceiptTotal = $rTotal > 0 ? $rTotal : ($computedTotal ?? 0); ?>
            <div class="receipt-summary-box">
                <div class="receipt-summary-row">
                    <span>Payment Method</span>
                    <strong style="color:var(--text-primary);"><?= htmlspecialchars($rPayment, ENT_QUOTES, 'UTF-8') ?></strong>
                </div>
                <div class="receipt-total">
                    <span>TOTAL AMOUNT</span>
                    <span>₱<?= number_format($finalReceiptTotal, 2) ?></span>
                </div>
            </div>

            <div class="receipt-audit-foot">
                <i class="fa-solid fa-shield-check" style="color:var(--success);"></i>
                Kapag naipadala ang receipt sa Franchise, awtomatikong magiging <strong>Delivered</strong> ang order.
                <?php if (!empty($rRep['receipt_note'])): ?>
                    <div style="margin-top:4px;color:var(--text-primary);">Huling Note: <?= htmlspecialchars((string) $rRep['receipt_note'], ENT_QUOTES, 'UTF-8') ?></div>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<div class="card" id="myTripsCard">
    <div class="card-header">
        <h2>
            <i class="fa-solid fa-motorcycle"></i>
            Aking Mga Biyahe (<?= count($myActiveOrders) ?> Active)
        </h2>
        <span class="pill pill-active"><?= count($myActiveOrders) ?> / <?= MAX_ACTIVE_DRIVER_ORDERS ?> Active</span>
    </div>

    <?php if (empty($myActiveOrders)): ?>
        <p class="empty">Wala ka pang aktibong biyahe sa ngayon. Pumili sa <strong>Ready to Pick Up</strong> sa ibaba.</p>
    <?php else: ?>
        <div class="table-wrap order-table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Order</th>
                        <th>Customer & Address</th>
                        <th>Payment & Total</th>
                        <th>Status</th>
                        <th>Aksyon</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($myActiveOrders as $ao): ?>
                        <?php
                            $aoId = (int) $ao['id'];
                            $aoCust = resolveCustomerName($ao);
                            $aoAddr = resolveOrderAddress($ao);
                            $aoPay = resolvePaymentMethod($ao, $receiptReportsByOrderId[$aoId] ?? null);
                            $aoTotal = (float) ($ao['total_amount'] ?? 0);
                            $aoStatus = (string) ($ao['status'] ?? 'Out for Delivery');
                            $aoGps = $orderGpsMap[$aoId] ?? ['lat' => $currentLat, 'lng' => $currentLng];
                            $aoRouteUrl = "https://www.google.com/maps/dir/?api=1&origin="
                                . urlencode($aoGps['lat'] . ',' . $aoGps['lng'])
                                . "&destination=" . urlencode($aoAddr)
                                . "&travelmode=driving";
                            $aoPayload = $orderPayloadsMap[$aoId] ?? null;
                            $aoPhone = (string) ($aoPayload['customer_phone'] ?? resolveCustomerPhone($ao));
                            $aoRef = (string) ($aoPayload['ref_code'] ?? ('HABHAB-' . str_pad((string) $aoId, 6, '0', STR_PAD_LEFT)));
                            $aoPickup = trim((string) ($aoPayload['franchise_name'] ?? ''))
                                . (!empty($aoPayload['franchise_location']) ? ' — ' . (string) $aoPayload['franchise_location'] : '');
                            $aoItemsJson = json_encode($aoPayload['items'] ?? []);
                        ?>
                        <tr>
                            <td><strong style="color:var(--accent);">#<?= $aoId ?></strong></td>
                            <td>
                                <div><strong><?= htmlspecialchars($aoCust, ENT_QUOTES, 'UTF-8') ?></strong></div>
                                <div style="color:var(--text-secondary);font-size:0.75rem;"><?= htmlspecialchars($aoAddr, ENT_QUOTES, 'UTF-8') ?></div>
                            </td>
                            <td>
                                <div><strong style="color:var(--accent);">₱<?= number_format($aoTotal, 2) ?></strong></div>
                                <div style="color:var(--text-secondary);font-size:0.75rem;"><?= htmlspecialchars($aoPay, ENT_QUOTES, 'UTF-8') ?></div>
                            </td>
                            <td><span class="pill pill-active"><?= htmlspecialchars($aoStatus, ENT_QUOTES, 'UTF-8') ?></span></td>
                            <td>
                                <div class="row-actions">
                                    <button type="button" class="btn btn-sm btn-pickup js-focus-order-gps" data-order-id="<?= $aoId ?>">
                                        <i class="fa-solid fa-location-dot"></i> GPS
                                    </button>
                                    <a href="<?= htmlspecialchars($aoRouteUrl, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm">
                                        <i class="fa-solid fa-diamond-turn-right"></i> Maps
                                    </a>
                                    <button type="button" class="btn btn-sm js-open-receipt-modal" data-order-id="<?= $aoId ?>">
                                        <i class="fa-solid fa-receipt"></i> Receipt
                                    </button>
                                    <form method="POST" action="index.php" style="display:inline;">
                                        <input type="hidden" name="action" value="mark_picked_up">
                                        <input type="hidden" name="order_id" value="<?= $aoId ?>">
                                        <button type="submit" class="btn btn-sm btn-pickup">Picked Up</button>
                                    </form>
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-primary js-open-confirm-send"
                                        data-order-id="<?= $aoId ?>"
                                        data-ref="<?= htmlspecialchars($aoRef, ENT_QUOTES, 'UTF-8') ?>"
                                        data-pickup="<?= htmlspecialchars($aoPickup, ENT_QUOTES, 'UTF-8') ?>"
                                        data-customer="<?= htmlspecialchars($aoCust . ($aoPhone !== '' ? ' (' . $aoPhone . ')' : ''), ENT_QUOTES, 'UTF-8') ?>"
                                        data-address="<?= htmlspecialchars($aoAddr, ENT_QUOTES, 'UTF-8') ?>"
                                        data-payment="<?= htmlspecialchars($aoPay, ENT_QUOTES, 'UTF-8') ?>"
                                        data-total="₱<?= number_format($aoTotal, 2) ?>"
                                        data-items="<?= htmlspecialchars((string) $aoItemsJson, ENT_QUOTES, 'UTF-8') ?>"
                                    >
                                        <i class="fa-solid fa-receipt"></i> Delivered
                                    </button>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="mobile-order-list">
            <?php foreach ($myActiveOrders as $ao): ?>
                <?php
                    $aoId = (int) $ao['id'];
                    $aoCust = resolveCustomerName($ao);
                    $aoAddr = resolveOrderAddress($ao);
                    $aoPay = resolvePaymentMethod($ao, $receiptReportsByOrderId[$aoId] ?? null);
                    $aoTotal = (float) ($ao['total_amount'] ?? 0);
                    $aoStatus = (string) ($ao['status'] ?? 'Out for Delivery');
                    $aoGps = $orderGpsMap[$aoId] ?? ['lat' => $currentLat, 'lng' => $currentLng];
                    $aoRouteUrl = "https://www.google.com/maps/dir/?api=1&origin="
                        . urlencode($aoGps['lat'] . ',' . $aoGps['lng'])
                        . "&destination=" . urlencode($aoAddr)
                        . "&travelmode=driving";
                    $aoPayload = $orderPayloadsMap[$aoId] ?? null;
                    $aoPhone = (string) ($aoPayload['customer_phone'] ?? resolveCustomerPhone($ao));
                    $aoRef = (string) ($aoPayload['ref_code'] ?? ('HABHAB-' . str_pad((string) $aoId, 6, '0', STR_PAD_LEFT)));
                    $aoPickup = trim((string) ($aoPayload['franchise_name'] ?? ''))
                        . (!empty($aoPayload['franchise_location']) ? ' — ' . (string) $aoPayload['franchise_location'] : '');
                    $aoItemsJson = json_encode($aoPayload['items'] ?? []);
                ?>
                <div class="m-order-card">
                    <div class="m-order-top">
                        <span class="m-order-id">Order #<?= $aoId ?></span>
                        <span class="pill pill-active"><?= htmlspecialchars($aoStatus, ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                    <div>
                        <div class="m-order-cust"><?= htmlspecialchars($aoCust, ENT_QUOTES, 'UTF-8') ?></div>
                        <div class="m-order-addr"><i class="fa-solid fa-location-dot" style="color:var(--accent);"></i> <?= htmlspecialchars($aoAddr, ENT_QUOTES, 'UTF-8') ?></div>
                    </div>
                    <div class="m-order-pay-row">
                        <span style="color:var(--text-secondary);"><?= htmlspecialchars($aoPay, ENT_QUOTES, 'UTF-8') ?></span>
                        <span class="m-order-total">₱<?= number_format($aoTotal, 2) ?></span>
                    </div>
                    <div class="m-order-actions">
                        <button type="button" class="btn btn-sm btn-pickup js-focus-order-gps" data-order-id="<?= $aoId ?>">
                            <i class="fa-solid fa-location-dot"></i> Focus GPS
                        </button>
                        <a href="<?= htmlspecialchars($aoRouteUrl, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm">
                            <i class="fa-solid fa-diamond-turn-right"></i> Maps
                        </a>
                        <button type="button" class="btn btn-sm js-open-receipt-modal" data-order-id="<?= $aoId ?>">
                            <i class="fa-solid fa-receipt"></i> Receipt
                        </button>
                        <form method="POST" action="index.php">
                            <input type="hidden" name="action" value="mark_picked_up">
                            <input type="hidden" name="order_id" value="<?= $aoId ?>">
                            <button type="submit" class="btn btn-sm btn-pickup">Picked Up</button>
                        </form>
                        <button
                            type="button"
                            class="btn btn-sm btn-primary m-action-span-2 js-open-confirm-send"
                            data-order-id="<?= $aoId ?>"
                            data-ref="<?= htmlspecialchars($aoRef, ENT_QUOTES, 'UTF-8') ?>"
                            data-pickup="<?= htmlspecialchars($aoPickup, ENT_QUOTES, 'UTF-8') ?>"
                            data-customer="<?= htmlspecialchars($aoCust . ($aoPhone !== '' ? ' (' . $aoPhone . ')' : ''), ENT_QUOTES, 'UTF-8') ?>"
                            data-address="<?= htmlspecialchars($aoAddr, ENT_QUOTES, 'UTF-8') ?>"
                            data-payment="<?= htmlspecialchars($aoPay, ENT_QUOTES, 'UTF-8') ?>"
                            data-total="₱<?= number_format($aoTotal, 2) ?>"
                            data-items="<?= htmlspecialchars((string) $aoItemsJson, ENT_QUOTES, 'UTF-8') ?>"
                        >
                            <i class="fa-solid fa-receipt"></i> Review & Delivered
                        </button>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<div class="card" id="readyOrdersCard">
    <div class="card-header">
        <h2><i class="fa-solid fa-box-open"></i> Ready to Pick Up</h2>
        <span class="pill pill-ready"><?= count($readyOrders) ?> Available</span>
    </div>

    <?php if ($driverStatus === 'offline'): ?>
        <p class="empty">Naka-OFFLINE ka. I-click ang Status button sa itaas upang maging AVAILABLE.</p>
    <?php elseif (count($myActiveOrders) >= MAX_ACTIVE_DRIVER_ORDERS): ?>
        <p class="empty">Nasa maximum ka na (<?= MAX_ACTIVE_DRIVER_ORDERS ?> active orders). Mag-deliver muna bago mag-claim ng bago.</p>
    <?php elseif (empty($readyOrders)): ?>
        <p class="empty">Walang available na Ready to Pick Up order sa ngayon.</p>
    <?php else: ?>
        <div class="table-wrap order-table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Order</th>
                        <th>Customer & Address</th>
                        <th>Payment & Total</th>
                        <th>Status</th>
                        <th>Aksyon</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($readyOrders as $ro): ?>
                        <?php
                            $roId = (int) $ro['id'];
                            $roCust = resolveCustomerName($ro);
                            $roAddr = resolveOrderAddress($ro);
                            $roPay = resolvePaymentMethod($ro);
                            $roTotal = (float) ($ro['total_amount'] ?? 0);
                            $roStatus = (string) ($ro['status'] ?? 'Ready to pick up');
                        ?>
                        <tr>
                            <td><strong style="color:var(--accent);">#<?= $roId ?></strong></td>
                            <td>
                                <div><strong><?= htmlspecialchars($roCust, ENT_QUOTES, 'UTF-8') ?></strong></div>
                                <div style="color:var(--text-secondary);font-size:0.75rem;"><?= htmlspecialchars($roAddr, ENT_QUOTES, 'UTF-8') ?></div>
                            </td>
                            <td>
                                <div><strong style="color:var(--accent);">₱<?= number_format($roTotal, 2) ?></strong></div>
                                <div style="color:var(--text-secondary);font-size:0.75rem;"><?= htmlspecialchars($roPay, ENT_QUOTES, 'UTF-8') ?></div>
                            </td>
                            <td><span class="pill pill-ready"><?= htmlspecialchars($roStatus, ENT_QUOTES, 'UTF-8') ?></span></td>
                            <td>
                                <form method="POST" action="index.php" style="display:inline;">
                                    <input type="hidden" name="action" value="claim_order">
                                    <input type="hidden" name="order_id" value="<?= $roId ?>">
                                    <button type="submit" class="btn btn-sm btn-primary">
                                        <i class="fa-solid fa-hand"></i> Claim Order
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="mobile-order-list">
            <?php foreach ($readyOrders as $ro): ?>
                <?php
                    $roId = (int) $ro['id'];
                    $roCust = resolveCustomerName($ro);
                    $roAddr = resolveOrderAddress($ro);
                    $roPay = resolvePaymentMethod($ro);
                    $roTotal = (float) ($ro['total_amount'] ?? 0);
                    $roStatus = (string) ($ro['status'] ?? 'Ready to pick up');
                ?>
                <div class="m-order-card">
                    <div class="m-order-top">
                        <span class="m-order-id">Order #<?= $roId ?></span>
                        <span class="pill pill-ready"><?= htmlspecialchars($roStatus, ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                    <div>
                        <div class="m-order-cust"><?= htmlspecialchars($roCust, ENT_QUOTES, 'UTF-8') ?></div>
                        <div class="m-order-addr"><i class="fa-solid fa-location-dot" style="color:var(--accent);"></i> <?= htmlspecialchars($roAddr, ENT_QUOTES, 'UTF-8') ?></div>
                    </div>
                    <div class="m-order-pay-row">
                        <span style="color:var(--text-secondary);"><?= htmlspecialchars($roPay, ENT_QUOTES, 'UTF-8') ?></span>
                        <span class="m-order-total">₱<?= number_format($roTotal, 2) ?></span>
                    </div>
                    <form method="POST" action="index.php">
                        <input type="hidden" name="action" value="claim_order">
                        <input type="hidden" name="order_id" value="<?= $roId ?>">
                        <button type="submit" class="btn btn-sm btn-primary" style="width:100%;">
                            <i class="fa-solid fa-hand"></i> Claim Order #<?= $roId ?>
                        </button>
                    </form>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<div class="card" id="historyCard">
    <div class="card-header">
        <h2><i class="fa-solid fa-clock-rotate-left"></i> Mga Na-deliver Mo Na</h2>
        <span class="pill pill-done"><?= count($myHistoryOrders) ?> Completed</span>
    </div>

    <?php if (empty($myHistoryOrders)): ?>
        <p class="empty">Wala pang completed deliveries sa history mo.</p>
    <?php else: ?>
        <div class="table-wrap order-table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Order</th>
                        <th>Customer & Address</th>
                        <th>Payment & Total</th>
                        <th>Status</th>
                        <th>Receipt</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($myHistoryOrders as $ho): ?>
                        <?php
                            $hoId = (int) $ho['id'];
                            $hoCust = resolveCustomerName($ho);
                            $hoAddr = resolveOrderAddress($ho);
                            $hoPay = resolvePaymentMethod($ho, $receiptReportsByOrderId[$hoId] ?? null);
                            $hoTotal = (float) ($ho['total_amount'] ?? 0);
                            $hoStatus = (string) ($ho['status'] ?? 'Delivered');
                        ?>
                        <tr>
                            <td><strong style="color:var(--accent);">#<?= $hoId ?></strong></td>
                            <td>
                                <div><strong><?= htmlspecialchars($hoCust, ENT_QUOTES, 'UTF-8') ?></strong></div>
                                <div style="color:var(--text-secondary);font-size:0.75rem;"><?= htmlspecialchars($hoAddr, ENT_QUOTES, 'UTF-8') ?></div>
                            </td>
                            <td>
                                <div><strong style="color:var(--accent);">₱<?= number_format($hoTotal, 2) ?></strong></div>
                                <div style="color:var(--text-secondary);font-size:0.75rem;"><?= htmlspecialchars($hoPay, ENT_QUOTES, 'UTF-8') ?></div>
                            </td>
                            <td><span class="pill pill-done"><?= htmlspecialchars($hoStatus, ENT_QUOTES, 'UTF-8') ?></span></td>
                            <td>
                                <button type="button" class="btn btn-sm js-open-receipt-modal" data-order-id="<?= $hoId ?>">
                                    <i class="fa-solid fa-receipt"></i> View Receipt
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="mobile-order-list">
            <?php foreach ($myHistoryOrders as $ho): ?>
                <?php
                    $hoId = (int) $ho['id'];
                    $hoCust = resolveCustomerName($ho);
                    $hoAddr = resolveOrderAddress($ho);
                    $hoPay = resolvePaymentMethod($ho, $receiptReportsByOrderId[$hoId] ?? null);
                    $hoTotal = (float) ($ho['total_amount'] ?? 0);
                    $hoStatus = (string) ($ho['status'] ?? 'Delivered');
                ?>
                <div class="m-order-card">
                    <div class="m-order-top">
                        <span class="m-order-id">Order #<?= $hoId ?></span>
                        <span class="pill pill-done"><?= htmlspecialchars($hoStatus, ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                    <div>
                        <div class="m-order-cust"><?= htmlspecialchars($hoCust, ENT_QUOTES, 'UTF-8') ?></div>
                        <div class="m-order-addr"><i class="fa-solid fa-location-dot" style="color:var(--accent);"></i> <?= htmlspecialchars($hoAddr, ENT_QUOTES, 'UTF-8') ?></div>
                    </div>
                    <div class="m-order-pay-row">
                        <span style="color:var(--text-secondary);"><?= htmlspecialchars($hoPay, ENT_QUOTES, 'UTF-8') ?></span>
                        <span class="m-order-total">₱<?= number_format($hoTotal, 2) ?></span>
                    </div>
                    <button type="button" class="btn btn-sm js-open-receipt-modal" data-order-id="<?= $hoId ?>" style="width:100%;">
                        <i class="fa-solid fa-receipt"></i> View Receipt
                    </button>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<div class="receipt-modal-backdrop" id="orderReceiptModal" role="dialog" aria-modal="true" aria-labelledby="modalReceiptTitle">
    <div class="receipt-modal-dialog">
        <div class="receipt-modal-head">
            <h2 id="modalReceiptTitle" style="font-size:1rem;font-weight:800;display:flex;align-items:center;gap:8px;">
                <i class="fa-solid fa-receipt"></i> HABHAB Delivery Receipt
            </h2>
            <button type="button" id="closeReceiptModalBtn" class="btn btn-sm">
                <i class="fa-solid fa-xmark"></i> Close
            </button>
        </div>

        <div class="receipt-paper">
            <div class="receipt-brand-bar">
                <div>
                    <div id="modalOrderHeading" class="receipt-brand-title">HABHAB DELIVERY RECEIPT</div>
                    <div id="modalRiderSub" class="receipt-brand-sub"></div>
                </div>
                <span id="modalOrderStatus" class="pill pill-active"></span>
            </div>

            <div class="receipt-meta-strip">
                <div>
                    <span class="receipt-k">Franchise / Pickup Location</span>
                    <span id="modalFranchiseName" class="receipt-v"></span>
                    <span id="modalFranchiseLocation" class="receipt-v-sub"></span>
                </div>
                <div>
                    <span class="receipt-k">Customer</span>
                    <span id="modalCustomerName" class="receipt-v"></span>
                </div>
                <div>
                    <span class="receipt-k">Delivery Address</span>
                    <span id="modalDeliveryAddress" class="receipt-v"></span>
                </div>
                <div>
                    <span class="receipt-k">Payment Method</span>
                    <span id="modalPaymentMethod" class="receipt-v"></span>
                </div>
            </div>

            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Item</th>
                            <th>Qty</th>
                            <th>Unit Price</th>
                            <th>Subtotal</th>
                        </tr>
                    </thead>
                    <tbody id="modalItemsBody"></tbody>
                </table>
            </div>

            <div class="receipt-summary-box">
                <div class="receipt-summary-row">
                    <span>Payment Method</span>
                    <strong id="modalPaymentSummary" style="color:var(--text-primary);">-</strong>
                </div>
                <div class="receipt-total">
                    <span>TOTAL AMOUNT</span>
                    <span id="modalTotalAmount">₱0.00</span>
                </div>
            </div>

            <div id="modalFranchiseAudit" class="receipt-audit-foot"></div>
        </div>

        <div class="receipt-modal-foot">
            <button type="button" id="modalProceedToSendBtn" class="btn btn-sm btn-success">
                <i class="fa-solid fa-paper-plane"></i> Send Receipt & Mark Delivered
            </button>
            <a id="modalFullReceiptLink" href="index.php" class="btn btn-sm btn-primary">
                <i class="fa-solid fa-print"></i> Print View
            </a>
        </div>
    </div>
</div>

<div class="receipt-modal-backdrop" id="riderConfirmReceiptModal" role="dialog" aria-modal="true" aria-labelledby="rcModalTitle">
    <div class="receipt-modal-dialog" style="max-width:560px;">
        <div class="receipt-modal-head">
            <h2 id="rcModalTitle" style="font-size:1rem;font-weight:800;display:flex;align-items:center;gap:8px;">
                <i class="fa-solid fa-shield-check"></i> Kumpirmahin Bago Ipadala
            </h2>
            <button type="button" id="rcCloseBtn" class="btn btn-sm">
                <i class="fa-solid fa-xmark"></i> Close
            </button>
        </div>

        <p style="font-size:0.78rem;color:var(--success);background:var(--success-bg);border:1px solid var(--success-border);padding:10px 12px;border-radius:10px;margin-bottom:12px;">
            Pag naipadala sa Franchise, awtomatikong magiging <strong>Delivered</strong> ang order na ito.
        </p>

        <div class="receipt-paper" style="margin-bottom:12px;">
            <div style="margin-bottom:3px;font-size:0.8rem;"><strong>Order:</strong> <span id="rcOrderText">-</span></div>
            <div style="margin-bottom:3px;font-size:0.8rem;"><strong>Pickup Location:</strong> <span id="rcPickupText">-</span></div>
            <div style="margin-bottom:3px;font-size:0.8rem;"><strong>Customer:</strong> <span id="rcCustomerText">-</span></div>
            <div style="margin-bottom:3px;font-size:0.8rem;"><strong>Delivery Address:</strong> <span id="rcAddressText">-</span></div>
            <div style="margin-bottom:6px;font-size:0.8rem;"><strong>Payment:</strong> <span id="rcPaymentText">-</span> • <strong>Total:</strong> <strong id="rcTotalText" style="color:var(--accent);">₱0.00</strong></div>
            <div id="rcItemsPreview" style="border-top:1px dashed var(--border-subtle);padding-top:6px;font-size:0.76rem;color:var(--text-secondary);"></div>
        </div>

        <form method="POST" action="index.php">
            <input type="hidden" name="action" value="send_receipt_to_franchise">
            <input type="hidden" name="order_id" id="rcOrderIdInput" value="">
            <input type="hidden" name="receipt_inspected" id="rcInspectedInput" value="0">

            <label style="display:flex;gap:10px;align-items:flex-start;font-size:0.8rem;margin-bottom:9px;cursor:pointer;">
                <input type="checkbox" id="rcCheckDetails" name="confirm_receipt_verified" value="1" style="margin-top:3px;accent-color:#d8be8a;">
                <span>Nasuri ko na ang pickup location, customer, address, at mga item.</span>
            </label>

            <label style="display:flex;gap:10px;align-items:flex-start;font-size:0.8rem;margin-bottom:12px;cursor:pointer;">
                <input type="checkbox" id="rcCheckAmount" name="confirm_amount_verified" value="1" style="margin-top:3px;accent-color:#d8be8a;">
                <span>Nakumpirma ko ang payment method at total amount.</span>
            </label>

            <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:10px;">
                <button type="button" class="chip-btn js-note-chip" data-note="Inspected & paid via PayMongo">Inspected & paid via PayMongo</button>
                <button type="button" class="chip-btn js-note-chip" data-note="Verified items & delivered">Verified items & delivered</button>
                <button type="button" class="chip-btn js-note-chip" data-note="Handed over directly to customer">Handed over directly to customer</button>
            </div>

            <div style="margin-bottom:12px;">
                <label for="rcNoteInput" style="display:block;font-size:0.74rem;color:var(--text-secondary);margin-bottom:5px;">
                    Note (Optional)
                </label>
                <input
                    type="text"
                    id="rcNoteInput"
                    name="receipt_note"
                    placeholder="Maglagay ng note..."
                    style="width:100%;min-height:42px;padding:8px 12px;border-radius:10px;border:1px solid var(--border-subtle);background:var(--bg-elevated);color:var(--text-primary);font-size:0.82rem;"
                >
            </div>

            <div class="receipt-modal-foot" style="margin-top:0;">
                <button type="button" id="rcCancelBtn" class="btn btn-sm">Cancel</button>
                <button type="submit" id="rcSubmitBtn" class="btn btn-sm btn-success" disabled>
                    <i class="fa-solid fa-paper-plane"></i> Send Receipt & Mark Delivered
                </button>
            </div>
        </form>
    </div>
</div>
</div>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
<script>
(function () {
    var ordersData = <?= json_encode($orderPayloadsMap, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    var modal = document.getElementById('orderReceiptModal');
    var closeBtn = document.getElementById('closeReceiptModalBtn');
    var proceedToSendBtn = document.getElementById('modalProceedToSendBtn');
    var currentModalOrderId = null;
    var lastTrigger = null;
    var confirmModal = document.getElementById('riderConfirmReceiptModal');

    var initLat = <?= json_encode($currentLat) ?>;
    var initLng = <?= json_encode($currentLng) ?>;
    var initDestLat = <?= json_encode($destLat) ?>;
    var initDestLng = <?= json_encode($destLng) ?>;
    var initDestLabel = <?= json_encode($destinationAddress) ?>;

    var leafletMap = null;
    var driverMarker = null;
    var destMarker = null;
    var redRouteLine = null;

    function renderRedLineMap(dLat, dLng, destLat, destLng, destLabel) {
        var mapEl = document.getElementById('liveOrderMapFrame');
        if (!mapEl || typeof L === 'undefined') return;

        var lat1 = Number(dLat) || 10.874104;
        var lng1 = Number(dLng) || 124.513234;
        var lat2 = Number(destLat);
        var lng2 = Number(destLng);

        if (isNaN(lat2) || isNaN(lng2) || (lat1 === lat2 && lng1 === lng2)) {
            lat2 = lat1 + 0.0085;
            lng2 = lng1 + 0.0085;
        }

        if (!leafletMap) {
            leafletMap = L.map('liveOrderMapFrame', { zoomControl: true }).setView([lat1, lng1], 14);
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '&copy; OpenStreetMap'
            }).addTo(leafletMap);
        }

        if (driverMarker) leafletMap.removeLayer(driverMarker);
        if (destMarker) leafletMap.removeLayer(destMarker);
        if (redRouteLine) leafletMap.removeLayer(redRouteLine);

        driverMarker = L.circleMarker([lat1, lng1], {
            radius: 8,
            color: '#ffffff',
            weight: 2,
            fillColor: '#38bdf8',
            fillOpacity: 0.95
        }).addTo(leafletMap).bindPopup('<strong>Driver Location</strong><br>' + lat1.toFixed(6) + ', ' + lng1.toFixed(6));

        destMarker = L.circleMarker([lat2, lng2], {
            radius: 9,
            color: '#ffffff',
            weight: 2,
            fillColor: '#ef4444',
            fillOpacity: 0.95
        }).addTo(leafletMap).bindPopup('<strong>Destination</strong><br>' + (destLabel || 'Delivery Address'));

        redRouteLine = L.polyline([[lat1, lng1], [lat2, lng2]], {
            color: '#ef4444',
            weight: 4,
            opacity: 0.92,
            dashArray: '8, 6'
        }).addTo(leafletMap);

        var bounds = L.latLngBounds([[lat1, lng1], [lat2, lng2]]);
        leafletMap.fitBounds(bounds, { padding: [26, 26], maxZoom: 16 });
    }

    window.addEventListener('load', function () {
        renderRedLineMap(initLat, initLng, initDestLat, initDestLng, initDestLabel);
    });

    function lockBodyScroll() {
        document.body.style.overflow = 'hidden';
    }

    function unlockBodyScrollIfNoneOpen() {
        var anyOpen = (modal && modal.classList.contains('open')) || (confirmModal && confirmModal.classList.contains('open'));
        if (!anyOpen) {
            document.body.style.overflow = '';
        }
    }

    function formatPeso(val) {
        var num = Number(val || 0);
        return '₱' + num.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function openReceiptModal(orderId, triggerEl) {
        var data = ordersData[String(orderId)];
        if (!data || !modal) return;
        currentModalOrderId = String(orderId);
        lastTrigger = triggerEl || null;

        document.getElementById('modalOrderHeading').textContent = 'HABHAB RECEIPT — #' + data.id + (data.ref_code ? ' (' + data.ref_code + ')' : '');
        document.getElementById('modalRiderSub').textContent = 'Rider: ' + data.rider_name + ' (Driver #' + data.driver_id + ') • Date: ' + (data.created_at || '');
        document.getElementById('modalOrderStatus').textContent = data.status;

        document.getElementById('modalFranchiseName').textContent = data.franchise_name || (data.franchise_id ? 'Franchise #' + data.franchise_id : 'HABHAB Franchise');
        document.getElementById('modalFranchiseLocation').textContent = data.franchise_location || 'Location not specified';

        var custText = data.customer_name + (data.customer_phone ? ' (' + data.customer_phone + ')' : '');
        document.getElementById('modalCustomerName').textContent = custText;
        document.getElementById('modalDeliveryAddress').textContent = data.delivery_address;
        document.getElementById('modalPaymentMethod').textContent = data.payment_method;
        document.getElementById('modalPaymentSummary').textContent = data.payment_method;
        document.getElementById('modalTotalAmount').textContent = formatPeso(data.total_amount);

        var auditEl = document.getElementById('modalFranchiseAudit');
        if (auditEl) {
            auditEl.textContent = 'Kapag naipadala ang receipt sa Franchise, awtomatikong magiging Delivered ang order.';
        }

        var fullLink = document.getElementById('modalFullReceiptLink');
        if (fullLink && data.print_url) {
            fullLink.setAttribute('href', data.print_url);
        }

        var tbody = document.getElementById('modalItemsBody');
        tbody.innerHTML = '';
        if (Array.isArray(data.items) && data.items.length > 0) {
            data.items.forEach(function (item) {
                var tr = document.createElement('tr');
                var tdName = document.createElement('td');
                tdName.textContent = item.name;
                var tdQty = document.createElement('td');
                tdQty.textContent = String(item.qty);
                var tdUnit = document.createElement('td');
                tdUnit.textContent = formatPeso(item.unit_price || 0);
                var tdPrice = document.createElement('td');
                tdPrice.textContent = formatPeso(item.subtotal);
                tr.appendChild(tdName);
                tr.appendChild(tdQty);
                tr.appendChild(tdUnit);
                tr.appendChild(tdPrice);
                tbody.appendChild(tr);
            });
        } else {
            var emptyTr = document.createElement('tr');
            var emptyTd = document.createElement('td');
            emptyTd.colSpan = 4;
            emptyTd.className = 'empty';
            emptyTd.textContent = 'Walang nakalistang item rows sa `order_items` para sa order na ito.';
            emptyTr.appendChild(emptyTd);
            tbody.appendChild(emptyTr);
        }

        modal.classList.add('open');
        lockBodyScroll();
        if (closeBtn) closeBtn.focus();
    }

    function closeReceiptModal() {
        if (!modal) return;
        modal.classList.remove('open');
        unlockBodyScrollIfNoneOpen();
        if (lastTrigger && typeof lastTrigger.focus === 'function') {
            lastTrigger.focus();
            lastTrigger = null;
        }
    }

    document.querySelectorAll('.js-open-receipt-modal').forEach(function (btn) {
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            var oid = btn.getAttribute('data-order-id');
            if (oid) {
                openReceiptModal(oid, btn);
            }
        });
    });

    if (closeBtn && modal) {
        closeBtn.addEventListener('click', closeReceiptModal);
    }

    if (modal) {
        modal.addEventListener('click', function (e) {
            if (e.target === modal) {
                closeReceiptModal();
            }
        });
    }

    var rcCloseBtn = document.getElementById('rcCloseBtn');
    var rcCancelBtn = document.getElementById('rcCancelBtn');
    var rcCheckDetails = document.getElementById('rcCheckDetails');
    var rcCheckAmount = document.getElementById('rcCheckAmount');
    var rcSubmitBtn = document.getElementById('rcSubmitBtn');
    var rcOrderIdInput = document.getElementById('rcOrderIdInput');
    var rcInspectedInput = document.getElementById('rcInspectedInput');
    var rcNoteInput = document.getElementById('rcNoteInput');

    function syncConfirmSubmit() {
        var isInspected = rcInspectedInput && rcInspectedInput.value === '1';
        if (rcSubmitBtn && rcCheckDetails && rcCheckAmount) {
            rcSubmitBtn.disabled = !(isInspected && rcCheckDetails.checked && rcCheckAmount.checked);
        }
    }

    function openConfirmSendFromData(oid, ref, pickup, cust, addr, pay, totalStr, itemsJsonStr, triggerEl) {
        if (triggerEl) lastTrigger = triggerEl;
        if (rcOrderIdInput) rcOrderIdInput.value = String(oid || '');
        if (rcInspectedInput) rcInspectedInput.value = '1';
        document.getElementById('rcOrderText').textContent = '#' + oid + (ref ? ' (' + ref + ')' : '');
        document.getElementById('rcPickupText').textContent = pickup || '-';
        document.getElementById('rcCustomerText').textContent = cust || 'Customer';
        document.getElementById('rcAddressText').textContent = addr || '-';
        document.getElementById('rcPaymentText').textContent = pay || 'PayMongo';
        document.getElementById('rcTotalText').textContent = totalStr || '₱0.00';

        var itemsPreview = document.getElementById('rcItemsPreview');
        itemsPreview.innerHTML = '';
        try {
            var parsedItems = JSON.parse(itemsJsonStr || '[]');
            if (Array.isArray(parsedItems) && parsedItems.length > 0) {
                parsedItems.forEach(function (it) {
                    var row = document.createElement('div');
                    row.style.display = 'flex';
                    row.style.justifyContent = 'space-between';
                    row.style.padding = '2px 0';
                    var s1 = document.createElement('span');
                    s1.textContent = (it.name || 'Item') + ' × ' + (it.qty || 1);
                    var s2 = document.createElement('strong');
                    s2.textContent = formatPeso(it.subtotal || 0);
                    row.appendChild(s1);
                    row.appendChild(s2);
                    itemsPreview.appendChild(row);
                });
            } else {
                itemsPreview.textContent = 'Walang nakalistang item rows.';
            }
        } catch (err) {
            itemsPreview.textContent = '';
        }

        if (rcCheckDetails) rcCheckDetails.checked = false;
        if (rcCheckAmount) rcCheckAmount.checked = false;
        syncConfirmSubmit();
        if (confirmModal) {
            confirmModal.classList.add('open');
            lockBodyScroll();
            if (rcCloseBtn) rcCloseBtn.focus();
        }
    }

    if (proceedToSendBtn) {
        proceedToSendBtn.addEventListener('click', function () {
            if (!currentModalOrderId) return;
            var d = ordersData[currentModalOrderId];
            if (!d) return;
            if (modal) modal.classList.remove('open');
            var cLabel = d.customer_name + (d.customer_phone ? ' (' + d.customer_phone + ')' : '');
            var pLabel = (d.franchise_name || '') + (d.franchise_location ? ' — ' + d.franchise_location : '');
            openConfirmSendFromData(
                d.id,
                d.ref_code,
                pLabel,
                cLabel,
                d.delivery_address,
                d.payment_method,
                formatPeso(d.total_amount),
                JSON.stringify(d.items || []),
                null
            );
        });
    }

    document.querySelectorAll('.js-open-confirm-send').forEach(function (btn) {
        btn.addEventListener('click', function () {
            openConfirmSendFromData(
                btn.getAttribute('data-order-id') || '',
                btn.getAttribute('data-ref') || '',
                btn.getAttribute('data-pickup') || '',
                btn.getAttribute('data-customer') || 'Customer',
                btn.getAttribute('data-address') || '-',
                btn.getAttribute('data-payment') || 'PayMongo',
                btn.getAttribute('data-total') || '₱0.00',
                btn.getAttribute('data-items') || '[]',
                btn
            );
        });
    });

    document.querySelectorAll('.js-note-chip').forEach(function (chip) {
        chip.addEventListener('click', function () {
            if (rcNoteInput) {
                rcNoteInput.value = chip.getAttribute('data-note') || '';
                rcNoteInput.focus();
            }
        });
    });

    if (rcCheckDetails) rcCheckDetails.addEventListener('change', syncConfirmSubmit);
    if (rcCheckAmount) rcCheckAmount.addEventListener('change', syncConfirmSubmit);

    function closeConfirmModal() {
        if (confirmModal) confirmModal.classList.remove('open');
        unlockBodyScrollIfNoneOpen();
        if (lastTrigger && typeof lastTrigger.focus === 'function') {
            lastTrigger.focus();
            lastTrigger = null;
        }
    }

    if (rcCloseBtn) rcCloseBtn.addEventListener('click', closeConfirmModal);
    if (rcCancelBtn) rcCancelBtn.addEventListener('click', closeConfirmModal);
    if (confirmModal) {
        confirmModal.addEventListener('click', function (e) {
            if (e.target === confirmModal) closeConfirmModal();
        });
    }

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            if (modal && modal.classList.contains('open')) closeReceiptModal();
            if (confirmModal && confirmModal.classList.contains('open')) closeConfirmModal();
        }
    });

    document.querySelectorAll('.js-focus-order-gps').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var oid = btn.getAttribute('data-order-id') || '';
            var d = ordersData[String(oid)];
            var dirLink = document.getElementById('gpsDirectionsLink');
            var coordsEl = document.getElementById('gpsCoordsText');
            var updatedEl = document.getElementById('gpsUpdatedText');
            var sourceEl = document.getElementById('gpsSourceText');
            var destEl = document.getElementById('gpsDestText');
            var latIn = document.getElementById('gpsLatInput');
            var lngIn = document.getElementById('gpsLngInput');
            var ordIn = document.getElementById('gpsActiveOrderInput');

            if (d) {
                if (dirLink && d.directions_url) dirLink.href = d.directions_url;
                if (coordsEl) coordsEl.textContent = Number(d.gps_lat).toFixed(6) + ', ' + Number(d.gps_lng).toFixed(6);
                if (updatedEl) updatedEl.textContent = d.gps_updated_at || '';
                if (sourceEl) sourceEl.textContent = d.gps_source || 'Order Pin';
                if (destEl) destEl.textContent = d.delivery_address || '';
                if (latIn) latIn.value = String(d.gps_lat);
                if (lngIn) lngIn.value = String(d.gps_lng);
                if (ordIn) ordIn.value = String(d.id || oid);
                renderRedLineMap(d.gps_lat, d.gps_lng, d.dest_lat, d.dest_lng, d.delivery_address);
            }
            var card = document.getElementById('liveGpsCard');
            if (card) card.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        });
    });

    var gpsForm = document.getElementById('gpsUpdateForm');
    var syncBtn = document.getElementById('syncGpsBtn');
    var simBtn = document.getElementById('simGpsBtn');
    var latInput = document.getElementById('gpsLatInput');
    var lngInput = document.getElementById('gpsLngInput');
    var gpsFeedback = document.getElementById('gpsLiveFeedback');

    function submitCoords(latVal, lngVal) {
        if (!latInput || !lngInput || !gpsForm) return;
        latInput.value = Number(latVal).toFixed(6);
        lngInput.value = Number(lngVal).toFixed(6);
        gpsForm.submit();
    }

    if (simBtn) {
        simBtn.addEventListener('click', function () {
            var baseLat = latInput ? parseFloat(latInput.value) : 10.874104;
            var baseLng = lngInput ? parseFloat(lngInput.value) : 124.513234;
            var nextLat = (isNaN(baseLat) ? 10.874104 : baseLat) + 0.0008;
            var nextLng = (isNaN(baseLng) ? 124.513234 : baseLng) + 0.0006;
            simBtn.disabled = true;
            simBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Saving...';
            submitCoords(nextLat, nextLng);
        });
    }

    if (syncBtn) {
        syncBtn.addEventListener('click', function () {
            var origHtml = syncBtn.innerHTML;
            if (!navigator.geolocation) {
                if (gpsFeedback) {
                    gpsFeedback.textContent = 'Walang Geolocation API sa browser na ito. Gamitin ang Test Live Ping.';
                }
                return;
            }

            syncBtn.disabled = true;
            if (simBtn) simBtn.disabled = true;
            syncBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Syncing GPS...';
            if (gpsFeedback) {
                gpsFeedback.textContent = 'Kinukuha ang live location ng device...';
            }

            navigator.geolocation.getCurrentPosition(
                function (pos) {
                    submitCoords(pos.coords.latitude, pos.coords.longitude);
                },
                function (err) {
                    syncBtn.disabled = false;
                    if (simBtn) simBtn.disabled = false;
                    syncBtn.innerHTML = origHtml;
                    var detail = (err && err.message) ? err.message : 'Location unavailable';
                    if (gpsFeedback) {
                        gpsFeedback.textContent = 'Hindi makuha ang live GPS (' + detail + '). I-allow ang Location sa browser o pindutin ang Test Live Ping.';
                    }
                    alert('Hindi makuha ang GPS location: ' + detail + '\n\nI-check ang Location permission ng browser o gamitin ang "Test Live Ping" para masubukan agad.');
                },
                { enableHighAccuracy: true, timeout: 12000, maximumAge: 0 }
            );
        });
    }
})();
</script>

<?php if ($autoPrint && $receiptOrder): ?>
<script>
window.addEventListener('load', function () {
    setTimeout(function () {
        window.print();
    }, 300);
});
</script>
<?php endif; ?>

</body>
</html>
<?php ob_end_flush(); ?>
