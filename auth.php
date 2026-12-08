
<?php
/**
 * SoundTube Authentication
 * MySQL is the only source of account and relationship data.
 */

$isHttps = (
    (!empty($_SERVER["HTTPS"]) &&
        strtolower((string)$_SERVER["HTTPS"]) !== "off") ||
    (
        isset($_SERVER["SERVER_PORT"]) &&
        (int)$_SERVER["SERVER_PORT"] === 443
    )
);

if (session_status() !== PHP_SESSION_ACTIVE) {

    ini_set("session.use_strict_mode", "1");
    ini_set("session.use_only_cookies", "1");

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

require_once __DIR__ . "/db.php";

$currentUser = null;
$isLoggedIn = false;

/*
|--------------------------------------------------------------------------
| Load user from MySQL
|--------------------------------------------------------------------------
*/

$loadUser = static function (PDO $pdo, int $userId): ?array {

    $stmt = $pdo->prepare(
        "SELECT
            id,
            username,
            role,
            profile_image
         FROM users
         WHERE id = ?
         LIMIT 1"
    );

    $stmt->execute([$userId]);

    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    return is_array($user) ? $user : null;
};

try {

    /*
    |--------------------------------------------------------------------------
    | Existing session
    |--------------------------------------------------------------------------
    */

    if (!empty($_SESSION["user_id"])) {

        $sessionUserId = (int)$_SESSION["user_id"];

        if ($sessionUserId > 0) {
            $currentUser = $loadUser($pdo, $sessionUserId);
        }

        if ($currentUser === null) {

            unset(
                $_SESSION["user_id"],
                $_SESSION["username"],
                $_SESSION["role"]
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Remember me
    |--------------------------------------------------------------------------
    */

    if (
        $currentUser === null &&
        !empty($_COOKIE["remember_token"])
    ) {

        $cookieToken = (string)$_COOKIE["remember_token"];

        if (
            strlen($cookieToken) >= 32 &&
            strlen($cookieToken) <= 128
        ) {

            $tokenHash = hash("sha256", $cookieToken);

            $stmt = $pdo->prepare(
                "SELECT
                    id,
                    username,
                    role,
                    profile_image
                 FROM users
                 WHERE remember_token_hash = ?
                 LIMIT 1"
            );

            $stmt->execute([$tokenHash]);

            $rememberedUser = $stmt->fetch(PDO::FETCH_ASSOC);

            if (is_array($rememberedUser)) {

                session_regenerate_id(true);

                $currentUser = $rememberedUser;

                $_SESSION["user_id"] = (int)$currentUser["id"];
                $_SESSION["username"] = (string)$currentUser["username"];
                $_SESSION["role"] = (string)$currentUser["role"];
            }
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Load all user relationships from MySQL
    |--------------------------------------------------------------------------
    */

    if ($currentUser !== null) {

        $userId = (int)$currentUser["id"];

        $relations = [
            "liked_videos" => [
                "table" => "user_video_likes",
                "column" => "video_ref"
            ],

            "saved_videos" => [
                "table" => "user_video_saves",
                "column" => "video_ref"
            ],

            "liked_music" => [
                "table" => "user_music_likes",
                "column" => "music_ref"
            ],

            "saved_music" => [
                "table" => "user_music_saves",
                "column" => "music_ref"
            ]
        ];

        foreach ($relations as $field => $relation) {

            $table = $relation["table"];
            $column = $relation["column"];

            $stmt = $pdo->prepare(
                "SELECT `$column`
                 FROM `$table`
                 WHERE user_id = ?
                 ORDER BY created_at ASC"
            );

            $stmt->execute([$userId]);

            $currentUser[$field] = array_map(
                "strval",
                $stmt->fetchAll(PDO::FETCH_COLUMN)
            );
        }

        $_SESSION["user_id"] = $userId;
        $_SESSION["username"] = (string)$currentUser["username"];
        $_SESSION["role"] = (string)$currentUser["role"];

        $isLoggedIn = true;
    }

} catch (Throwable $exception) {

    error_log(
        "[SoundTube Auth] " . $exception->getMessage()
    );

    http_response_code(500);

    exit(
        "خطا در بررسی حساب کاربری. اتصال و ساختار دیتابیس را بررسی کن."
    );
}

?>
