
<?php
require_once __DIR__ . "/auth.php";

if (!$isLoggedIn || ($currentUser["role"] ?? "") !== "admin") {
    http_response_code(403);
    exit("Access Denied");
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    exit("Method not allowed.");
}

$token = (string)($_POST["csrf_token"] ?? "");
$sessionToken = (string)($_SESSION["csrf_settings"] ?? "");

if (
    $token === "" ||
    $sessionToken === "" ||
    !hash_equals($sessionToken, $token)
) {
    header("Location: settings.php?status=csrf");
    exit;
}

$name = trim((string)($_POST["category"] ?? ""));

if ($name === "") {
    header("Location: settings.php");
    exit;
}

try {
    $stmt = $pdo->prepare(
        "DELETE FROM categories
         WHERE name = ?
           AND parent_id IS NULL
         LIMIT 1"
    );

    $stmt->execute([$name]);

} catch (Throwable $e) {
    error_log("[SoundTube Delete Category] " . $e->getMessage());

    header("Location: settings.php?status=error");
    exit;
}

header("Location: settings.php?status=category_deleted");
exit;
