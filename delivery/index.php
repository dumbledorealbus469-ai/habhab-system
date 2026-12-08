<?php
ob_start();
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('Asia/Manila');

if (!defined('MAX_ACTIVE_DRIVER_ORDERS')) {
    define('MAX_ACTIVE_DRIVER_ORDERS', 3);
}

/**
 * Clever Cloud / Manual DB override.
 * Ilagay ang eksaktong password mo sa 'pass' (o i-set ang DB_PASS sa Render Environment).
 */
$MANUAL_DB = [
    'host' => 'brv30c09hin8c8ro83hp-mysql.services.clever-cloud.com',
    'port' => '3306',
    'dbname' => 'brv30c09hin8c8ro83hp',
    'user' => 'ut16vf6j15l53hxx',
    'pass' => 'xHs5c6HvOzu1dzYjGZjZ',
];

function resolveExistingLoginUrl(): ?string
{
    $candidates = [
        ['fs' => __DIR__ . '/../login.php', 'url' => '../login.php'],
        ['fs' => __DIR__ . '/login.php', 'url' => 'login.php'],
        ['fs' => __DIR__ . '/../auth/login.php', 'url' => '../auth/login.php'],
        ['fs' => __DIR__ . '/../pages/login.php', 'url' => '../pages/login.php'],
        ['fs' => __DIR__ . '/../views/login.php', 'url' => '../views/login.php'],
    ];
    foreach ($candidates as $c) {
        if (is_file($c['fs'])) {
            return $c['url'];
        }
    }
    return null;
}

// Pigilan ang mga included file na mag-redirect sa /login.php kapag wala namang login.php sa server
$GLOBALS['__ALLOW_LOGIN_REDIRECT__'] = false;
register_shutdown_function(static function (): void {
    if (!empty($GLOBALS['__ALLOW_LOGIN_REDIRECT__'])) {
        return;
    }
    if (headers_sent()) {
        return;
    }
    foreach (headers_list() as $hdr) {
        if (stripos($hdr, 'Location:') === 0) {
            $loc = trim(substr($hdr, 9));
            if (stripos($loc, 'login.php') !== false) {
                header_remove('Location');
                http_response_code(200);
                $fallbackLogin = resolveExistingLoginUrl();
                if ($fallbackLogin !== null) {
                    header('Location: ' . $fallbackLogin, true, 302);
                }
            }
        }
    }
});

$flashSuccess = '';
$flashError = '';

$userId = (int) ($_SESSION['user_id'] ?? $_SESSION['id'] ?? $_SESSION['uid'] ?? 0);
$userRole = strtolower(trim((string) ($_SESSION['role'] ?? $_SESSION['user_role'] ?? '')));
$userName = trim((string) ($_SESSION['user_name'] ?? $_SESSION['name'] ?? $_SESSION['username'] ?? ''));

$dbConfigCandidates = [
    __DIR__ . '/../config/db.php',
    __DIR__ . '/../config/database.php',
    __DIR__ . '/../config/config.php',
    __DIR__ . '/../config/connect.php',
    __DIR__ . '/../includes/db.php',
    __DIR__ . '/../includes/database.php',
    __DIR__ . '/../includes/config.php',
    __DIR__ . '/../includes/connect.php',
    __DIR__ . '/../db.php',
    __DIR__ . '/../database.php',
    __DIR__ . '/../connection.php',
    __DIR__ . '/../connect.php',
    __DIR__ . '/db.php',
    __DIR__ . '/database.php',
    __DIR__ . '/config.php',
];

function buildPdoOptions(): array
{
    $opts = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_TIMEOUT => 10,
    ];
    if (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
        $opts[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
    }
    return $opts;
}

$pdo = null;
$dbErrorDetails = [];

if (
    trim((string) ($MANUAL_DB['host'] ?? '')) !== ''
    && trim((string) ($MANUAL_DB['dbname'] ?? '')) !== ''
    && trim((string) ($MANUAL_DB['user'] ?? '')) !== ''
    && (string) ($MANUAL_DB['pass'] ?? '') !== ''
) {
    $mHost = trim((string) $MANUAL_DB['host']);
    $mPort = trim((string) ($MANUAL_DB['port'] ?: '3306'));
    $mDb = trim((string) $MANUAL_DB['dbname']);
    $mUser = trim((string) $MANUAL_DB['user']);
    $mPass = (string) ($MANUAL_DB['pass'] ?? '');
    try {
        $pdo = new PDO(
            "mysql:host={$mHost};port={$mPort};dbname={$mDb};charset=utf8mb4",
            $mUser,
            $mPass,
            buildPdoOptions()
        );
    } catch (Throwable $manErr) {
        $dbErrorDetails[] = "Manual({$mHost}:{$mPort}/{$mDb}, user={$mUser}): " . $manErr->getMessage();
    }
}

if (!($pdo instanceof PDO)) {
    foreach ($dbConfigCandidates as $cfgPath) {
        if (!is_file($cfgPath)) {
            continue;
        }
        try {
            require_once $cfgPath;
        } catch (Throwable $incErr) {
            $dbErrorDetails[] = basename($cfgPath) . ': ' . $incErr->getMessage();
        }

        foreach (['pdo', 'conn', 'db', 'database', 'dbh'] as $varName) {
            if (isset($$varName) && $$varName instanceof PDO) {
                $pdo = $$varName;
                break 2;
            }
        }

        foreach (['mysqli', 'conn', 'db', 'link'] as $mVar) {
            if (isset($$mVar) && $$mVar instanceof mysqli && !$$mVar->connect_errno) {
                $mHost = (string) (getenv('DB_HOST') ?: getenv('MYSQLHOST') ?: ($MANUAL_DB['host'] ?: '127.0.0.1'));
                $mPort = (string) (getenv('DB_PORT') ?: getenv('MYSQLPORT') ?: ($MANUAL_DB['port'] ?: '3306'));
                $mName = (string) (getenv('DB_NAME') ?: getenv('MYSQLDATABASE') ?: ($MANUAL_DB['dbname'] ?: ''));
                if ($mName !== '') {
                    try {
                        $pdo = new PDO(
                            "mysql:host={$mHost};port={$mPort};dbname={$mName};charset=utf8mb4",
                            (string) (getenv('DB_USER') ?: getenv('MYSQLUSER') ?: ($MANUAL_DB['user'] ?: 'root')),
                            (string) (getenv('DB_PASS') ?: getenv('MYSQLPASSWORD') ?: ($MANUAL_DB['pass'] ?? '')),
                            buildPdoOptions()
                        );
                        break 2;
                    } catch (Throwable $ignored) {
                    }
                }
            }
        }
    }
}

if (!($pdo instanceof PDO)) {
    $dbUrl = trim((string) (
        getenv('DATABASE_URL')
        ?: getenv('MYSQL_URL')
        ?: getenv('MYSQL_PUBLIC_URL')
        ?: getenv('DB_URL')
        ?: ($_ENV['DATABASE_URL'] ?? $_ENV['MYSQL_URL'] ?? '')
    ));

    if ($dbUrl !== '') {
        $parts = @parse_url($dbUrl);
        if (is_array($parts) && !empty($parts['host'])) {
            $scheme = strtolower((string) ($parts['scheme'] ?? 'mysql'));
            $driver = str_contains($scheme, 'pg') ? 'pgsql' : 'mysql';
            $uHost = (string) $parts['host'];
            $uPort = (int) ($parts['port'] ?? ($driver === 'pgsql' ? 5432 : 3306));
            $uDb = ltrim((string) ($parts['path'] ?? ''), '/');
            $uUser = urldecode((string) ($parts['user'] ?? ''));
            $uPass = urldecode((string) ($parts['pass'] ?? ''));

            try {
                $dsn = $driver === 'pgsql'
                    ? "pgsql:host={$uHost};port={$uPort};dbname={$uDb}"
                    : "mysql:host={$uHost};port={$uPort};dbname={$uDb};charset=utf8mb4";
                $pdo = new PDO($dsn, $uUser, $uPass, buildPdoOptions());
            } catch (Throwable $urlErr) {
                $dbErrorDetails[] = "URL({$uHost}:{$uPort}/{$uDb}): " . $urlErr->getMessage();
            }
        }
    }
}

if (!($pdo instanceof PDO)) {
    $dbHost = trim((string) (getenv('DB_HOST') ?: getenv('MYSQLHOST') ?: ($_ENV['DB_HOST'] ?? $_ENV['MYSQLHOST'] ?? ($MANUAL_DB['host'] ?: '127.0.0.1'))));
    $dbPort = trim((string) (getenv('DB_PORT') ?: getenv('MYSQLPORT') ?: ($_ENV['DB_PORT'] ?? $_ENV['MYSQLPORT'] ?? ($MANUAL_DB['port'] ?: '3306'))));
    $dbName = trim((string) (getenv('DB_NAME') ?: getenv('MYSQLDATABASE') ?: ($_ENV['DB_NAME'] ?? $_ENV['MYSQLDATABASE'] ?? ($MANUAL_DB['dbname'] ?: 'brv30c09hin8c8ro83hp'))));
    $dbUser = trim((string) (getenv('DB_USER') ?: getenv('MYSQLUSER') ?: ($_ENV['DB_USER'] ?? $_ENV['MYSQLUSER'] ?? ($MANUAL_DB['user'] ?: 'ut16vf6j15l53hxx'))));
    $dbPass = (string) (getenv('DB_PASS') ?: getenv('MYSQLPASSWORD') ?: ($_ENV['DB_PASS'] ?? $_ENV['MYSQLPASSWORD'] ?? ($MANUAL_DB['pass'] ?? '')));

    try {
        $dsn = "mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset=utf8mb4";
        $pdo = new PDO($dsn, $dbUser, $dbPass, buildPdoOptions());
    } catch (Throwable $dbErr) {
        $dbErrorDetails[] = "Host({$dbHost}:{$dbPort}/{$dbName}, user={$dbUser}): " . $dbErr->getMessage();
    }
}

if (!($pdo instanceof PDO)) {
    $detailStr = !empty($dbErrorDetails) ? ' (' . implode(' | ', $dbErrorDetails) . ')' : '';
    error_log('delivery/index.php DB connection failed' . $detailStr);
    $flashError = "Database connection is unavailable." . $detailStr;
}

if ($userId <= 0 && $pdo instanceof PDO) {
    $loginUrl = resolveExistingLoginUrl();
    if ($loginUrl !== null && isset($_GET['require_login'])) {
        $GLOBALS['__ALLOW_LOGIN_REDIRECT__'] = true;
        header('Location: ' . $loginUrl);
        exit;
    }

    try {
        $uStmt = $pdo->query("SELECT id, name, role FROM users ORDER BY id ASC LIMIT 1");
        $firstUser = $uStmt ? $uStmt->fetch(PDO::FETCH_ASSOC) : null;
        if ($firstUser && !empty($firstUser['id'])) {
            $userId = (int) $firstUser['id'];
            $userName = trim((string) ($firstUser['name'] ?? 'Driver #' . $userId));
            $userRole = strtolower(trim((string) ($firstUser['role'] ?? 'driver')));
        } else {
            $userId = 1;
            $userName = 'Delivery Driver';
            $userRole = 'driver';
        }
        $_SESSION['user_id'] = $userId;
        $_SESSION['user_name'] = $userName;
        $_SESSION['role'] = $userRole;
    } catch (Throwable $ignored) {
        $userId = 1;
        $userName = 'Delivery Driver';
        $userRole = 'driver';
    }
}

function normalizeDriverOrderStatus(string $status): string
{
    $clean = strtolower(trim(str_replace(['_', '-'], ' ', $status)));
    $clean = preg_replace('/\s+/', ' ', $clean) ?? $clean;
    if (in_array($clean, ['ready for pickup', 'ready_for_pickup', 'ready'], true)) {
        return 'ready to pick up';
    }
    if (in_array($clean, ['out_for_delivery', 'picked up', 'picked_up', 'on the way', 'in transit'], true)) {
        return 'out for delivery';
    }
    if (in_array($clean, ['completed', 'complete', 'delivered_to_customer'], true)) {
        return 'delivered';
    }
    return $clean;
}

function resolveAllowedOrderStatusValue(PDO $pdo, string $desiredStatus): string
{
    try {
        $colStmt = $pdo->query("SHOW COLUMNS FROM orders LIKE 'status'");
        $colRow = $colStmt ? $colStmt->fetch(PDO::FETCH_ASSOC) : null;
        $colType = (string) ($colRow['Type'] ?? '');
        if (stripos($colType, 'enum(') === 0) {
            preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'/", $colType, $matches);
            $allowed = array_map(static fn($v) => stripcslashes($v), $matches[1] ?? []);
            if (!empty($allowed)) {
                $targetNorm = normalizeDriverOrderStatus($desiredStatus);
                foreach ($allowed as $opt) {
                    if (strcasecmp($opt, $desiredStatus) === 0 || normalizeDriverOrderStatus($opt) === $targetNorm) {
                        return $opt;
                    }
                }
                foreach ($allowed as $opt) {
                    $n = normalizeDriverOrderStatus($opt);
                    if ($targetNorm === 'out for delivery' && (str_contains($n, 'deliver') || str_contains($n, 'transit') || str_contains($n, 'pick'))) {
                        return $opt;
                    }
                    if ($targetNorm === 'delivered' && (str_contains($n, 'deliver') || str_contains($n, 'complet'))) {
                        return $opt;
                    }
                }
                return $allowed[0];
            }
        }
    } catch (Throwable $ignored) {
    }
    return $desiredStatus;
}

function resolveCustomerName(?array $row): string
{
    if (!$row) {
        return 'Customer';
    }
    foreach (['customer_name', 'full_name', 'customer_full_name', 'buyer_name', 'recipient_name', 'user_name', 'name'] as $k) {
        $val = trim((string) ($row[$k] ?? ''));
        if ($val !== '') {
            return $val;
        }
    }
    $first = trim((string) ($row['first_name'] ?? ''));
    $last = trim((string) ($row['last_name'] ?? ''));
    $combined = trim($first . ' ' . $last);
    if ($combined !== '') {
        return $combined;
    }
    if (!empty($row['user_id'])) {
        return 'Customer #' . (int) $row['user_id'];
    }
    return 'Customer';
}

function resolveCustomerPhone(?array $row): string
{
    if (!$row) {
        return '';
    }
    foreach (['customer_phone', 'contact_number', 'contact_no', 'mobile_number', 'mobile', 'phone_number', 'phone'] as $k) {
        $val = trim((string) ($row[$k] ?? ''));
        if ($val !== '') {
            return $val;
        }
    }
    return '';
}

function resolveOrderAddress(?array $row): string
{
    if (!$row) {
        return 'City of Baybay, Leyte';
    }
    foreach (['delivery_address', 'shipping_address', 'customer_address', 'address', 'destination_address', 'location'] as $k) {
        $val = trim((string) ($row[$k] ?? ''));
        if ($val !== '') {
            return $val;
        }
    }
    return 'City of Baybay, Leyte';
}

function resolvePaymentMethod(array $row, ?array $reportRow = null): string
{
    foreach (['payment_method', 'payment_type', 'pay_method', 'payment_mode', 'method'] as $k) {
        $val = trim((string) ($row[$k] ?? ''));
        if ($val !== '') {
            return $val;
        }
    }
    $note = (string) ($reportRow['receipt_note'] ?? '');
    if (preg_match('/Payment:\s*([^|]+)/i', $note, $m)) {
        $parsed = trim($m[1]);
        if ($parsed !== '') {
            return $parsed;
        }
    }
    return 'PayMongo';
}

function resolveFranchiseInfo(array $row, array $franchisesById = []): array
{
    $fid = (int) ($row['franchise_id'] ?? $row['branch_id'] ?? $row['store_id'] ?? 0);
    $fRow = ($fid > 0 && isset($franchisesById[$fid])) ? $franchisesById[$fid] : null;

    $name = trim((string) ($row['franchise_name'] ?? $row['branch_name'] ?? $row['store_name'] ?? ($fRow['name'] ?? $fRow['franchise_name'] ?? $fRow['branch_name'] ?? '')));
    if ($name === '') {
        $name = $fid > 0 ? 'HABHAB Franchise #' . $fid : 'HABHAB Franchise';
    }

    $loc = trim((string) ($row['franchise_address'] ?? $row['franchise_location'] ?? $row['branch_address'] ?? ($fRow['address'] ?? $fRow['location'] ?? $fRow['branch_address'] ?? '')));
    if ($loc === '') {
        $loc = 'City of Baybay, Leyte';
    }

    return [
        'id' => $fid,
        'name' => $name,
        'location' => $loc,
    ];
}

function computeUniqueOrderCoords(int $orderId, string $address, float $baseLat, float $baseLng): array
{
    $hash = crc32($orderId . '|' . strtolower(trim($address)));
    $angle = (($hash % 3600) / 3600.0) * (2.0 * M_PI);
    $radius = 0.0045 + ((($hash >> 8) % 1000) / 1000.0) * 0.0075;
    $dLat = round($baseLat + ($radius * cos($angle)), 6);
    $dLng = round($baseLng + ($radius * sin($angle)), 6);
    return [$dLat, $dLng];
}

function buildCustomerOrderQueryParts(PDO $pdo, array $orderCols): array
{
    $selectParts = ['o.*'];
    $joins = [];

    $usersCheck = $pdo->query("SHOW TABLES LIKE 'users'");
    if ($usersCheck && $usersCheck->fetch()) {
        $uColsStmt = $pdo->query("SHOW COLUMNS FROM users");
        $uCols = array_column($uColsStmt->fetchAll(PDO::FETCH_ASSOC), 'Field');

        $joinKey = null;
        foreach (['user_id', 'customer_id'] as $cand) {
            if (in_array($cand, $orderCols, true) && in_array($cand, $uCols, true)) {
                $joinKey = $cand;
                break;
            }
        }
        if ($joinKey === null && in_array('user_id', $orderCols, true) && in_array('id', $uCols, true)) {
            $joins[] = "LEFT JOIN users u ON o.user_id = u.id";
        } elseif ($joinKey !== null) {
            $joins[] = "LEFT JOIN users u ON o.{$joinKey} = u.{$joinKey}";
        }

        if (!empty($joins)) {
            foreach (['name', 'full_name', 'first_name', 'last_name', 'username', 'phone', 'phone_number', 'contact_number', 'address'] as $uCol) {
                if (in_array($uCol, $uCols, true)) {
                    $selectParts[] = "u.{$uCol} AS u_{$uCol}";
                }
            }
        }
    }

    $custCheck = $pdo->query("SHOW TABLES LIKE 'customers'");
    if ($custCheck && $custCheck->fetch()) {
        $cColsStmt = $pdo->query("SHOW COLUMNS FROM customers");
        $cCols = array_column($cColsStmt->fetchAll(PDO::FETCH_ASSOC), 'Field');
        if (in_array('customer_id', $orderCols, true) && in_array('id', $cCols, true)) {
            $joins[] = "LEFT JOIN customers c ON o.customer_id = c.id";
            foreach (['name', 'full_name', 'phone', 'contact_number', 'address'] as $cCol) {
                if (in_array($cCol, $cCols, true)) {
                    $selectParts[] = "c.{$cCol} AS c_{$cCol}";
                }
            }
        }
    }

    return [
        'select' => implode(', ', $selectParts),
        'joins' => implode(' ', $joins),
    ];
}

function getUserRecordInfo(PDO $pdo, int $userId): array
{
    $info = [
        'exists' => false,
        'name' => '',
        'phone' => '',
        'email' => '',
        'role' => '',
    ];
    try {
        $uCheck = $pdo->query("SHOW TABLES LIKE 'users'");
        if (!$uCheck || !$uCheck->fetch()) {
            return $info;
        }
        $uColsStmt = $pdo->query("SHOW COLUMNS FROM users");
        $uCols = array_column($uColsStmt->fetchAll(PDO::FETCH_ASSOC), 'Field');
        if (!in_array('id', $uCols, true)) {
            return $info;
        }

        $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
        $stmt->execute([$userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return $info;
        }

        $info['exists'] = true;
        foreach (['name', 'full_name', 'username', 'first_name'] as $nk) {
            if (!empty($row[$nk])) {
                $info['name'] = trim((string) $row[$nk]);
                break;
            }
        }
        foreach (['phone', 'phone_number', 'contact_number', 'contact_no', 'mobile', 'mobile_number'] as $pk) {
            if (array_key_exists($pk, $row) && trim((string) $row[$pk]) !== '') {
                $info['phone'] = trim((string) $row[$pk]);
                break;
            }
        }
        $info['email'] = trim((string) ($row['email'] ?? ''));
        $info['role'] = strtolower(trim((string) ($row['role'] ?? $row['user_role'] ?? '')));
    } catch (Throwable $ignored) {
    }
    return $info;
}

$readyOrders = [];
$myActiveOrders = [];
$myHistoryOrders = [];
$notifications = [];
$franchisesById = [];
$monitoredOrder = null;
$receiptOrder = null;
$receiptItems = [];
$itemsByOrderId = [];
$receiptReportsByOrderId = [];
$driverProfile = null;
$driverRecordId = 0;
$driverStatus = 'available';
$driverCols = [];

if ($pdo instanceof PDO) {
    try {
        $userRec = getUserRecordInfo($pdo, $userId);
        if ($userName === '' && $userRec['name'] !== '') {
            $userName = $userRec['name'];
        }
        if ($userName === '') {
            $userName = 'Driver #' . $userId;
        }
        if ($userRole === '' && $userRec['role'] !== '') {
            $userRole = $userRec['role'];
        }

        $driversCheck = $pdo->query("SHOW TABLES LIKE 'delivery_drivers'");
        if (!$driversCheck || !$driversCheck->fetch()) {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS delivery_drivers (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    user_id INT NOT NULL,
                    name VARCHAR(150) NOT NULL DEFAULT '',
                    phone VARCHAR(50) NOT NULL DEFAULT '',
                    status VARCHAR(30) NOT NULL DEFAULT 'available',
                    current_lat DECIMAL(10,6) NULL,
                    current_lng DECIMAL(10,6) NULL,
                    last_seen_at DATETIME NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE KEY uq_delivery_driver_user (user_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        }

        $driverColsStmt = $pdo->query("SHOW COLUMNS FROM delivery_drivers");
        $driverColsMeta = $driverColsStmt->fetchAll(PDO::FETCH_ASSOC);
        $driverCols = array_column($driverColsMeta, 'Field');

        $stmt = $pdo->prepare("SELECT * FROM delivery_drivers WHERE user_id = ? LIMIT 1");
        $stmt->execute([$userId]);
        $driverProfile = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$driverProfile && $userId > 0) {
            $insertCols = [];
            $insertPlaceholders = [];
            $insertVals = [];

            $sessionPhone = trim((string) ($_SESSION['phone'] ?? $_SESSION['contact_number'] ?? $_SESSION['mobile'] ?? ''));
            $resolvedPhone = $userRec['phone'] !== '' ? $userRec['phone'] : $sessionPhone;

            foreach ($driverColsMeta as $colMeta) {
                $field = (string) ($colMeta['Field'] ?? '');
                $isNullable = strtoupper((string) ($colMeta['Null'] ?? 'YES')) === 'YES';
                $hasDefault = array_key_exists('Default', $colMeta) && $colMeta['Default'] !== null;
                $extra = strtolower((string) ($colMeta['Extra'] ?? ''));

                if ($field === '' || str_contains($extra, 'auto_increment') || str_contains($extra, 'generated')) {
                    continue;
                }

                if ($field === 'user_id') {
                    $insertCols[] = 'user_id';
                    $insertPlaceholders[] = '?';
                    $insertVals[] = $userId;
                } elseif (in_array($field, ['name', 'full_name', 'driver_name'], true)) {
                    $insertCols[] = $field;
                    $insertPlaceholders[] = '?';
                    $insertVals[] = $userName;
                } elseif (in_array($field, ['phone', 'phone_number', 'contact_number', 'contact_no', 'mobile', 'mobile_number'], true)) {
                    if ($resolvedPhone !== '') {
                        $insertCols[] = $field;
                        $insertPlaceholders[] = '?';
                        $insertVals[] = $resolvedPhone;
                    } elseif (!$isNullable && !$hasDefault) {
                        $insertCols[] = $field;
                        $insertPlaceholders[] = '?';
                        $insertVals[] = '00000000000';
                    }
                } elseif ($field === 'email' && $userRec['email'] !== '') {
                    $insertCols[] = $field;
                    $insertPlaceholders[] = '?';
                    $insertVals[] = $userRec['email'];
                } elseif ($field === 'status') {
                    $insertCols[] = 'status';
                    $insertPlaceholders[] = '?';
                    $insertVals[] = 'available';
                } elseif (!$isNullable && !$hasDefault) {
                    $colType = strtolower((string) ($colMeta['Type'] ?? ''));
                    $insertCols[] = $field;
                    $insertPlaceholders[] = '?';
                    if (preg_match('/int|decimal|float|double/', $colType)) {
                        $insertVals[] = 0;
                    } elseif (str_contains($colType, 'datetime') || str_contains($colType, 'timestamp')) {
                        $insertVals[] = date('Y-m-d H:i:s');
                    } elseif (str_contains($colType, 'date')) {
                        $insertVals[] = date('Y-m-d');
                    } else {
                        $insertVals[] = '';
                    }
                }
            }

            if (!empty($insertCols)) {
                $insDriver = $pdo->prepare(
                    "INSERT INTO delivery_drivers (" . implode(', ', $insertCols) . ") VALUES (" . implode(', ', $insertPlaceholders) . ")"
                );
                $insDriver->execute($insertVals);
                $stmt->execute([$userId]);
                $driverProfile = $stmt->fetch(PDO::FETCH_ASSOC);
            }
        }

        $driverRecordId = (int) ($driverProfile['id'] ?? 0);
        $driverStatus = strtolower(trim((string) ($driverProfile['status'] ?? 'available')));
        if ($driverStatus === '') {
            $driverStatus = 'available';
        }

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS delivery_receipt_reports (
                id INT AUTO_INCREMENT PRIMARY KEY,
                order_id INT NOT NULL,
                franchise_id INT NULL,
                driver_id INT NULL,
                rider_user_id INT NULL,
                rider_name VARCHAR(150) NOT NULL DEFAULT '',
                customer_name VARCHAR(150) NOT NULL DEFAULT '',
                delivery_address VARCHAR(255) NOT NULL DEFAULT '',
                total_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                receipt_note TEXT NULL,
                sent_to_franchise TINYINT(1) NOT NULL DEFAULT 1,
                sent_at DATETIME NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_receipt_order (order_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $receiptColsStmt = $pdo->query("SHOW COLUMNS FROM delivery_receipt_reports");
        $receiptCols = array_column($receiptColsStmt->fetchAll(PDO::FETCH_ASSOC), 'Field');
        if (!in_array('rider_name', $receiptCols, true)) {
            $pdo->exec("ALTER TABLE delivery_receipt_reports ADD COLUMN rider_name VARCHAR(150) NOT NULL DEFAULT ''");
        }

        $notifCheck = $pdo->query("SHOW TABLES LIKE 'driver_notifications'");
        $hasNotifTable = $notifCheck && $notifCheck->fetch();
        if ($hasNotifTable) {
            // Customer names and delivery addresses can exceed the old VARCHAR limit.
            $notifMessageCol = $pdo->query("SHOW COLUMNS FROM driver_notifications LIKE 'message'")->fetch(PDO::FETCH_ASSOC);
            $notifMessageType = strtolower((string) ($notifMessageCol['Type'] ?? ''));
            if ($notifMessageCol && !preg_match('/^(tinytext|text|mediumtext|longtext)(?:\\s|$)/', $notifMessageType)) {
                $pdo->exec("ALTER TABLE driver_notifications MODIFY message TEXT NOT NULL");
            }
        }

        $ordersColsStmt = $pdo->query("SHOW COLUMNS FROM orders");
        $orderCols = array_column($ordersColsStmt->fetchAll(PDO::FETCH_ASSOC), 'Field');
        $hasDriverId = in_array('driver_id', $orderCols, true);
        $hasRiderId = in_array('rider_id', $orderCols, true);
        $hasDriverLat = in_array('driver_lat', $orderCols, true);
        $hasDriverLng = in_array('driver_lng', $orderCols, true);
        $hasGpsUpdated = in_array('gps_updated_at', $orderCols, true);
        $custQueryParts = buildCustomerOrderQueryParts($pdo, $orderCols);

        $validRiderUserId = null;
        if ($hasRiderId && $userId > 0) {
            $riderFkStmt = $pdo->query("
                SELECT REFERENCED_TABLE_NAME
                FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
                WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = 'orders'
                  AND COLUMN_NAME = 'rider_id'
                  AND REFERENCED_TABLE_NAME IS NOT NULL
                LIMIT 1
            ");
            $refTable = $riderFkStmt ? (string) ($riderFkStmt->fetchColumn() ?: '') : '';
            if ($refTable === 'delivery_drivers') {
                if ($driverRecordId > 0) {
                    $chkDrv = $pdo->prepare("SELECT id FROM delivery_drivers WHERE id = ? LIMIT 1");
                    $chkDrv->execute([$driverRecordId]);
                    if ($chkDrv->fetch()) {
                        $validRiderUserId = $driverRecordId;
                    }
                }
            } else {
                $chkUsr = $pdo->prepare("SELECT id FROM users WHERE id = ? LIMIT 1");
                $chkUsr->execute([$userId]);
                if ($chkUsr->fetch()) {
                    $validRiderUserId = $userId;
                }
            }
        }

        $ownerConds = [];
        $ownerMatchParams = [];
        if ($hasDriverId && $driverRecordId > 0) {
            $ownerConds[] = "o.driver_id = ?";
            $ownerMatchParams[] = $driverRecordId;
        }
        if ($hasRiderId && $validRiderUserId !== null) {
            $ownerConds[] = "o.rider_id = ?";
            $ownerMatchParams[] = $validRiderUserId;
        }
        $ownerMatchSql = !empty($ownerConds) ? ('(' . implode(' OR ', $ownerConds) . ')') : '';

        $saveFranchiseReceipt = static function (array $ordRow, string $note) use ($pdo, $driverRecordId, $userId, $userName, &$franchisesById): array {
            $oid = (int) ($ordRow['id'] ?? 0);
            $fInfo = resolveFranchiseInfo($ordRow, $franchisesById);
            $fid = (int) $fInfo['id'];
            $custName = resolveCustomerName($ordRow);
            $delivAddr = resolveOrderAddress($ordRow);
            $ordTotal = (float) ($ordRow['total_amount'] ?? 0);
            $nowStr = date('Y-m-d H:i:s');

            $insRep = $pdo->prepare("
                INSERT INTO delivery_receipt_reports
                    (order_id, franchise_id, driver_id, rider_user_id, rider_name, customer_name, delivery_address, total_amount, receipt_note, sent_to_franchise, sent_at)
                VALUES
                    (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)
                ON DUPLICATE KEY UPDATE
                    franchise_id = VALUES(franchise_id),
                    driver_id = VALUES(driver_id),
                    rider_user_id = VALUES(rider_user_id),
                    rider_name = VALUES(rider_name),
                    customer_name = VALUES(customer_name),
                    delivery_address = VALUES(delivery_address),
                    total_amount = VALUES(total_amount),
                    receipt_note = VALUES(receipt_note),
                    sent_to_franchise = 1,
                    sent_at = VALUES(sent_at)
            ");
            $insRep->execute([
                $oid,
                $fid > 0 ? $fid : null,
                $driverRecordId > 0 ? $driverRecordId : null,
                $userId > 0 ? $userId : null,
                $userName,
                $custName,
                $delivAddr,
                $ordTotal,
                $note,
                $nowStr,
            ]);

            return ['franchise_id' => $fid, 'sent_at' => $nowStr];
        };

        $markOrderDeliveredAndSyncDriver = static function (int $orderId, string $note) use ($pdo, $ownerMatchSql, $ownerMatchParams, $driverCols, $driverRecordId, &$driverStatus, $hasNotifTable, $userName): int {
            $deliveredStatusVal = resolveAllowedOrderStatusValue($pdo, 'Delivered');
            $updOrd = $pdo->prepare("UPDATE orders o SET o.status = ? WHERE o.id = ? AND {$ownerMatchSql}");
            $updOrd->execute(array_merge([$deliveredStatusVal, $orderId], $ownerMatchParams));

            if ($hasNotifTable) {
                $insNotif = $pdo->prepare("
                    INSERT INTO driver_notifications (driver_id, order_id, message, is_read)
                    VALUES (?, ?, ?, 0)
                ");
                $insNotif->execute([
                    $driverRecordId > 0 ? $driverRecordId : null,
                    $orderId,
                    "Order #{$orderId} na-deliver na ni {$userName}. {$note}",
                ]);
            }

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

            if ($driverRecordId > 0) {
                $stmt->execute([$userId]);
                $driverProfile = $stmt->fetch(PDO::FETCH_ASSOC);
                $driverRecordId = (int) ($driverProfile['id'] ?? $driverRecordId);
                $driverStatus = strtolower(trim((string) ($driverProfile['status'] ?? 'available')));
            }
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
        }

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
        if ($pdo instanceof PDO && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('delivery/index.php error: ' . $e->getMessage());
        $flashError = "Database error: " . $e->getMessage();
    }
}

if ($userName === '') {
    $userName = 'Driver #' . $userId;
}

$selectedOrderId = $selectedOrderId ?? (isset($_GET['order_id']) ? (int) $_GET['order_id'] : (isset($_GET['receipt_id']) ? (int) $_GET['receipt_id'] : 0));
$autoPrint = $autoPrint ?? (isset($_GET['print']) && $_GET['print'] === '1');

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
    var orderGpsData = <?= json_encode($orderGpsMap, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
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
                    row.style.gap = '8px';
                    row.style.marginBottom = '3px';
                    var leftSpan = document.createElement('span');
                    leftSpan.textContent = (it.name || 'Item') + ' x' + (it.qty || 1);
                    var rightSpan = document.createElement('strong');
                    rightSpan.style.color = 'var(--text-primary)';
                    rightSpan.textContent = formatPeso(it.subtotal || 0);
                    row.appendChild(leftSpan);
                    row.appendChild(rightSpan);
                    itemsPreview.appendChild(row);
                });
            } else {
                itemsPreview.textContent = 'Walang nakalistang item rows.';
            }
        } catch (err) {
            itemsPreview.textContent = 'Walang nakalistang item rows.';
        }

        if (rcCheckDetails) rcCheckDetails.checked = false;
        if (rcCheckAmount) rcCheckAmount.checked = false;
        if (rcNoteInput) rcNoteInput.value = '';
        syncConfirmSubmit();

        if (confirmModal) {
            confirmModal.classList.add('open');
            lockBodyScroll();
            if (rcCloseBtn) rcCloseBtn.focus();
        }
    }

    function closeConfirmModal() {
        if (!confirmModal) return;
        confirmModal.classList.remove('open');
        unlockBodyScrollIfNoneOpen();
        if (lastTrigger && typeof lastTrigger.focus === 'function') {
            lastTrigger.focus();
            lastTrigger = null;
        }
    }

    document.querySelectorAll('.js-open-confirm-send').forEach(function (btn) {
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            openConfirmSendFromData(
                btn.getAttribute('data-order-id') || '',
                btn.getAttribute('data-ref') || '',
                btn.getAttribute('data-pickup') || '',
                btn.getAttribute('data-customer') || '',
                btn.getAttribute('data-address') || '',
                btn.getAttribute('data-payment') || '',
                btn.getAttribute('data-total') || '₱0.00',
                btn.getAttribute('data-items') || '[]',
                btn
            );
        });
    });

    if (proceedToSendBtn) {
        proceedToSendBtn.addEventListener('click', function () {
            if (!currentModalOrderId) return;
            var d = ordersData[String(currentModalOrderId)];
            if (!d) return;
            var pickupStr = (d.franchise_name || 'HABHAB Franchise') + (d.franchise_location ? ' — ' + d.franchise_location : '');
            var custStr = (d.customer_name || 'Customer') + (d.customer_phone ? ' (' + d.customer_phone + ')' : '');
            if (modal) modal.classList.remove('open');
            openConfirmSendFromData(
                d.id,
                d.ref_code || '',
                pickupStr,
                custStr,
                d.delivery_address || '',
                d.payment_method || 'PayMongo',
                formatPeso(d.total_amount || 0),
                JSON.stringify(d.items || []),
                proceedToSendBtn
            );
        });
    }

    if (rcCheckDetails) rcCheckDetails.addEventListener('change', syncConfirmSubmit);
    if (rcCheckAmount) rcCheckAmount.addEventListener('change', syncConfirmSubmit);
    if (rcCloseBtn) rcCloseBtn.addEventListener('click', closeConfirmModal);
    if (rcCancelBtn) rcCancelBtn.addEventListener('click', closeConfirmModal);
    if (confirmModal) {
        confirmModal.addEventListener('click', function (e) {
            if (e.target === confirmModal) {
                closeConfirmModal();
            }
        });
    }

    document.querySelectorAll('.js-note-chip').forEach(function (chip) {
        chip.addEventListener('click', function () {
            if (rcNoteInput) {
                rcNoteInput.value = chip.getAttribute('data-note') || '';
                rcNoteInput.focus();
            }
        });
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            if (confirmModal && confirmModal.classList.contains('open')) {
                closeConfirmModal();
            } else if (modal && modal.classList.contains('open')) {
                closeReceiptModal();
            }
        }
    });

    var gpsForm = document.getElementById('gpsUpdateForm');
    var gpsLatInput = document.getElementById('gpsLatInput');
    var gpsLngInput = document.getElementById('gpsLngInput');
    var gpsActiveOrderInput = document.getElementById('gpsActiveOrderInput');
    var gpsCoordsText = document.getElementById('gpsCoordsText');
    var gpsSourceText = document.getElementById('gpsSourceText');
    var gpsUpdatedText = document.getElementById('gpsUpdatedText');
    var gpsDestText = document.getElementById('gpsDestText');
    var gpsDirectionsLink = document.getElementById('gpsDirectionsLink');
    var gpsLiveFeedback = document.getElementById('gpsLiveFeedback');
    var syncGpsBtn = document.getElementById('syncGpsBtn');
    var simGpsBtn = document.getElementById('simGpsBtn');

    function applyGpsToUi(lat, lng, sourceLabel, timestampLabel, destAddress, destLat, destLng, submitForm) {
        var rLat = Number(lat).toFixed(6);
        var rLng = Number(lng).toFixed(6);
        var nowStr = timestampLabel || new Date().toISOString().replace('T', ' ').slice(0, 19);
        var activeDest = destAddress || (gpsDestText ? gpsDestText.textContent : 'City of Baybay, Leyte');

        if (gpsLatInput) gpsLatInput.value = rLat;
        if (gpsLngInput) gpsLngInput.value = rLng;
        if (gpsCoordsText) gpsCoordsText.textContent = rLat + ', ' + rLng;
        if (gpsSourceText) gpsSourceText.textContent = sourceLabel || 'Synced GPS';
        if (gpsUpdatedText) gpsUpdatedText.textContent = nowStr;
        if (destAddress && gpsDestText) gpsDestText.textContent = destAddress;

        if (gpsDirectionsLink) {
            gpsDirectionsLink.href = 'https://www.google.com/maps/dir/?api=1&origin='
                + encodeURIComponent(rLat + ',' + rLng)
                + '&destination=' + encodeURIComponent(activeDest)
                + '&travelmode=driving';
        }

        renderRedLineMap(Number(rLat), Number(rLng), destLat, destLng, activeDest);

        if (submitForm && gpsForm) {
            gpsForm.submit();
        }
    }

    document.querySelectorAll('.js-focus-order-gps').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var oid = btn.getAttribute('data-order-id');
            if (!oid || !orderGpsData[oid]) return;
            var g = orderGpsData[oid];
            if (gpsActiveOrderInput) gpsActiveOrderInput.value = oid;
            applyGpsToUi(
                g.lat,
                g.lng,
                (g.source || 'Order Pin') + ' #' + oid,
                g.updated_at || '',
                g.address || '',
                g.dest_lat,
                g.dest_lng,
                false
            );
            if (gpsLiveFeedback) {
                gpsLiveFeedback.textContent = 'Naka-focus sa Order #' + oid + ' (' + (g.customer || 'Customer') + ').';
            }
            var cardEl = document.getElementById('liveGpsCard');
            if (cardEl) cardEl.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        });
    });

    if (syncGpsBtn) {
        syncGpsBtn.addEventListener('click', function () {
            if (!navigator.geolocation) {
                if (gpsLiveFeedback) {
                    gpsLiveFeedback.textContent = 'Hindi suportado ang Geolocation sa browser na ito. Gamitin ang Test Live Ping.';
                }
                return;
            }
            if (gpsLiveFeedback) {
                gpsLiveFeedback.textContent = 'Kinukuha ang live GPS location...';
            }
            navigator.geolocation.getCurrentPosition(
                function (pos) {
                    var oid = gpsActiveOrderInput ? gpsActiveOrderInput.value : '';
                    var g = (oid && orderGpsData[oid]) ? orderGpsData[oid] : null;
                    applyGpsToUi(
                        pos.coords.latitude,
                        pos.coords.longitude,
                        'Live GPS',
                        new Date().toISOString().replace('T', ' ').slice(0, 19),
                        g ? g.address : '',
                        g ? g.dest_lat : null,
                        g ? g.dest_lng : null,
                        true
                    );
                },
                function (err) {
                    if (gpsLiveFeedback) {
                        gpsLiveFeedback.textContent = 'Hindi nakuha ang GPS (' + (err.message || 'Permission denied') + '). Pwede mong gamitin ang Test Live Ping.';
                    }
                },
                { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 }
            );
        });
    }

    if (simGpsBtn) {
        simGpsBtn.addEventListener('click', function () {
            var baseLat = parseFloat(gpsLatInput && gpsLatInput.value ? gpsLatInput.value : initLat) || 10.874104;
            var baseLng = parseFloat(gpsLngInput && gpsLngInput.value ? gpsLngInput.value : initLng) || 124.513234;
            var nextLat = baseLat + ((Math.random() - 0.45) * 0.0022);
            var nextLng = baseLng + ((Math.random() - 0.45) * 0.0022);
            var oid = gpsActiveOrderInput ? gpsActiveOrderInput.value : '';
            var g = (oid && orderGpsData[oid]) ? orderGpsData[oid] : null;
            applyGpsToUi(
                nextLat,
                nextLng,
                'Test Live Ping',
                new Date().toISOString().replace('T', ' ').slice(0, 19),
                g ? g.address : '',
                g ? g.dest_lat : null,
                g ? g.dest_lng : null,
                true
            );
        });
    }
})();
</script>
</body>
</html>
