<?php
// TEMPLATE: copy to db.php ONLY if you do not already have a db.php, then edit the values.
// Database connection config for Hireswipe
// Update these values to match your environment.

$DB_HOST = '127.0.0.1';
$DB_NAME = 'hireswipe_second';   // case-sensitive on Linux
$DB_USER = 'root';
$DB_PASS = '';

try {
    $pdo = new PDO(
        "mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4",
        $DB_USER,
        $DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
} catch (PDOException $e) {
    die('Database connection failed: ' . $e->getMessage());
}
