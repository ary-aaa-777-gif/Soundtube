<?php
/**
 * Soundtube database connection.
 * Place this file in the project root beside index.php.
 * Local XAMPP defaults are provided for development only.
 * Configure SOUNDTUBE_DB_* environment variables on the public host.
 */

$dbHost = getenv('SOUNDTUBE_DB_HOST');
$dbPort = getenv('SOUNDTUBE_DB_PORT');
$dbName = getenv('SOUNDTUBE_DB_NAME');
$dbUser = getenv('SOUNDTUBE_DB_USER');
$dbPass = getenv('SOUNDTUBE_DB_PASSWORD');

// XAMPP local defaults. Do not use these credentials on a public host.
$dbHost = ($dbHost !== false && $dbHost !== '') ? $dbHost : '127.0.0.1';
$dbPort = ($dbPort !== false && $dbPort !== '') ? $dbPort : '3306';
$dbName = ($dbName !== false && $dbName !== '') ? $dbName : 'soundtube';
$dbUser = ($dbUser !== false && $dbUser !== '') ? $dbUser : 'root';
$dbPass = ($dbPass !== false) ? $dbPass : '';

try {
    $dsn = "mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset=utf8mb4";

    $pdo = new PDO($dsn, $dbUser, $dbPass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::ATTR_STRINGIFY_FETCHES  => false,
    ]);
} catch (PDOException $exception) {
    error_log('[Soundtube DB] Connection failed: ' . $exception->getMessage());
    http_response_code(500);
    exit('اتصال به پایگاه داده برقرار نشد. تنظیمات اتصال MySQL را بررسی کن.');
}
