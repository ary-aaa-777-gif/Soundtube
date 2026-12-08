
<?php
require_once __DIR__ . "/auth.php";

if (!$isLoggedIn) {
    header("Location: login.php");
    exit;
}

if (($currentUser["role"] ?? "") !== "admin") {
    http_response_code(403);
    exit("Access Denied");
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    header("Allow: POST");
    exit("Method not allowed.");
}

$token = (string)($_POST["csrf_token"] ?? "");
$sessionToken = (string)($_SESSION["csrf_admin_actions"] ?? "");

if (
    $token === "" ||
    $sessionToken === "" ||
    !hash_equals($sessionToken, $token)
) {
    http_response_code(403);
    exit("Invalid request.");
}

$username = trim((string)($_POST["username"] ?? ""));

if (
    $username === "" ||
    $username === (string)$currentUser["username"]
) {
    header("Location: users.php");
    exit;
}

try {
    $stmt = $pdo->prepare(
        "SELECT id, role
         FROM users
         WHERE username = ?
         LIMIT 1"
    );

    $stmt->execute([$username]);

    $target = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($target) {
        $newRole = ($target["role"] === "admin")
            ? "user"
            : "admin";

        $update = $pdo->prepare(
            "UPDATE users
             SET role = ?
             WHERE id = ?
             LIMIT 1"
        );

        $update->execute([
            $newRole,
            (int)$target["id"]
        ]);
    }

} catch (Throwable $e) {
    error_log("[SoundTube Change Role] " . $e->getMessage());

    http_response_code(500);
    exit("Could not change user role.");
}

header("Location: users.php");
exit;
