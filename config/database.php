<?php
$host = 'brv30c09hin8c8ro83hp-mysql.services.clever-cloud.com';
$port = '3306';
$dbname = 'brv30c09hin8c8ro83hp';
$username = 'ut16vf6j15l53hxx';
$password = 'xHs5c6HvOzu1dzYjGZJz';

try {
    $pdo = new PDO(
        "mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4",
        $username,
        $password
    );
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}
?>
