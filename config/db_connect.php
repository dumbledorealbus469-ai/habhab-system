<?php

$databaseUrl = trim((string) (getenv('DATABASE_URL') ?: getenv('MYSQL_URL') ?: getenv('DB_URL') ?: ''));
$host = trim((string) (getenv('DB_HOST') ?: getenv('MYSQLHOST') ?: getenv('MYSQL_ADDON_HOST') ?: ''));
$port = trim((string) (getenv('DB_PORT') ?: getenv('MYSQLPORT') ?: getenv('MYSQL_ADDON_PORT') ?: '3306'));
$dbname = trim((string) (getenv('DB_NAME') ?: getenv('MYSQLDATABASE') ?: getenv('MYSQL_ADDON_DB') ?: ''));
$username = trim((string) (getenv('DB_USER') ?: getenv('MYSQLUSER') ?: getenv('MYSQL_ADDON_USER') ?: ''));
$password = (string) (getenv('DB_PASSWORD') ?: getenv('DB_PASS') ?: getenv('MYSQLPASSWORD') ?: getenv('MYSQL_ADDON_PASSWORD') ?: '');

$dsn = '';
if ($databaseUrl !== '') {
    $parts = parse_url($databaseUrl);
    if (is_array($parts) && !empty($parts['host']) && !empty($parts['path'])) {
        $host = (string) $parts['host'];
        $port = (string) ($parts['port'] ?? '3306');
        $dbname = ltrim((string) $parts['path'], '/');
        $username = urldecode((string) ($parts['user'] ?? ''));
        $password = urldecode((string) ($parts['pass'] ?? ''));
        $dsn = "mysql:host={$host};port={$port};dbname={$dbname};charset=utf8mb4";
    }
} elseif ($host !== '' && $dbname !== '' && $username !== '') {
    $dsn = "mysql:host={$host};port={$port};dbname={$dbname};charset=utf8mb4";
}

if ($dsn === '') {
    error_log('Database connection is missing one or more required environment variables.');
    http_response_code(500);
    exit('Database connection is not configured.');
}

try {
    $pdo = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $e) {
    error_log('Database connection failed: ' . $e->getMessage());
    http_response_code(500);
    exit('Database connection is unavailable.');
}
