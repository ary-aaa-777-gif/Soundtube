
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
    $find = $pdo->prepare(
        "SELECT id, role
         FROM users
         WHERE username = ?
         LIMIT 1"
    );

    $find->execute([$username]);

    $target = $find->fetch(PDO::FETCH_ASSOC);

    if ($target) {
        $targetId = (int)$target["id"];

        /*
         * Prevent deleting the last administrator.
         */
        if ($target["role"] === "admin") {
            $adminCount = (int)$pdo->query(
                "SELECT COUNT(*)
                 FROM users
                 WHERE role = 'admin'"
            )->fetchColumn();

            if ($adminCount <= 1) {
                header("Location: users.php?status=last_admin");
                exit;
            }
        }

        $pdo->beginTransaction();

        /*
         * Preserve historical comments but detach
         * the deleted user's account relationship.
         */
        $detachComments = $pdo->prepare(
            "UPDATE comments
             SET user_id = NULL,
                 legacy_user_id = ?
             WHERE user_id = ?"
        );

        $detachComments->execute([
            $targetId,
            $targetId
        ]);

        /*
         * Foreign keys remove likes, saves and watch
         * history. Media files are not deleted.
         */
        $delete = $pdo->prepare(
            "DELETE FROM users
             WHERE id = ?
             LIMIT 1"
        );

        $delete->execute([$targetId]);

        $pdo->commit();
    }

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log("[SoundTube Delete User] " . $e->getMessage());

    http_response_code(500);
    exit("Could not delete user.");
}

header("Location: users.php");
exit;
