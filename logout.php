
<?php
require_once __DIR__ . "/db.php";

$isHttps = (
    (!empty($_SERVER["HTTPS"]) &&
        strtolower((string)$_SERVER["HTTPS"]) !== "off") ||
    (
        isset($_SERVER["SERVER_PORT"]) &&
        (int)$_SERVER["SERVER_PORT"] === 443
    )
);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        "lifetime" => 0,
        "path" => "/",
        "domain" => "",
        "secure" => $isHttps,
        "httponly" => true,
        "samesite" => "Lax"
    ]);

    session_start();
}

$userId = (int)($_SESSION["user_id"] ?? 0);

try {
    if ($userId > 0) {
        $stmt = $pdo->prepare(
            "UPDATE users
             SET remember_token_hash = NULL
             WHERE id = ?
             LIMIT 1"
        );

        $stmt->execute([$userId]);
    }

} catch (Throwable $e) {
    error_log("[SoundTube Logout] " . $e->getMessage());
}

$_SESSION = [];

if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();

    setcookie(session_name(), "", [
        "expires" => time() - 42000,
        "path" => $params["path"] ?: "/",
        "domain" => $params["domain"] ?? "",
        "secure" => $isHttps,
        "httponly" => true,
        "samesite" => "Lax"
    ]);
}

setcookie("remember_token", "", [
    "expires" => time() - 3600,
    "path" => "/",
    "secure" => $isHttps,
    "httponly" => true,
    "samesite" => "Lax"
]);

session_destroy();

header("Location: login.php");
exit;
