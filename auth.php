
<?php
/**
 * SoundTube authentication bridge.
 * MySQL is authoritative for account identity and profile photos.
 */

$isHttps = (
    !empty($_SERVER['HTTPS']) &&
    strtolower((string)$_SERVER['HTTPS']) !== 'off'
) || (
    isset($_SERVER['SERVER_PORT']) &&
    (int)$_SERVER['SERVER_PORT'] === 443
);

if (session_status() !== PHP_SESSION_ACTIVE) {

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    session_start();
}

require_once __DIR__ . '/db.php';

$userFile = __DIR__ . '/users.json';

$currentUser = null;
$users = [];

/* Read legacy JSON safely */

if (is_file($userFile) && is_readable($userFile)) {

    $legacyUsers = json_decode(
        (string)file_get_contents($userFile),
        true
    );

    if (is_array($legacyUsers)) {
        $users = $legacyUsers;
    }
}

/* Find legacy user */

$findLegacyById = static function ($id) use (&$users) {

    foreach ($users as $legacyUser) {

        if (
            is_array($legacyUser) &&
            isset($legacyUser['id']) &&
            (string)$legacyUser['id'] === (string)$id
        ) {
            return $legacyUser;
        }
    }

    return null;
};

/* Ensure legacy account exists in MySQL */

$ensureDatabaseUser = static function (PDO $pdo, array $legacyUser) {

    $id = (int)($legacyUser['id'] ?? 0);

    $username = trim(
        (string)($legacyUser['username'] ?? '')
    );

    $passwordHash = (string)(
        $legacyUser['password']
        ?? $legacyUser['password_hash']
        ?? ''
    );

    if ($id <= 0 || $username === '' || $passwordHash === '') {
        return false;
    }

    $check = $pdo->prepare(
        'SELECT id, username FROM users WHERE id = ? LIMIT 1'
    );

    $check->execute([$id]);

    $existing = $check->fetch();

    if (is_array($existing)) {

        return strcasecmp(
            (string)$existing['username'],
            $username
        ) === 0;
    }

    $token = (string)($legacyUser['token'] ?? '');

    $tokenHash = $token !== ''
        ? hash('sha256', $token)
        : null;

    $profileImage = trim(
        (string)($legacyUser['profile_image'] ?? '')
    );

    $insert = $pdo->prepare(
        'INSERT INTO users
        (
            id,
            username,
            password_hash,
            role,
            profile_image,
            remember_token_hash
        )
        VALUES (?, ?, ?, ?, ?, ?)'
    );

    $insert->execute([
        $id,
        $username,
        $passwordHash,
        (string)($legacyUser['role'] ?? 'user'),
        $profileImage !== '' ? $profileImage : null,
        $tokenHash
    ]);

    return true;
};

/* Load account from MySQL */

$loadDatabaseUser = static function (PDO $pdo, $id) {

    $stmt = $pdo->prepare(
        'SELECT id, username, role, profile_image
         FROM users
         WHERE id = ?
         LIMIT 1'
    );

    $stmt->execute([(int)$id]);

    $row = $stmt->fetch();

    return is_array($row) ? $row : null;
};

try {

    /* Existing session */

    if (isset($_SESSION['user_id'])) {

        $sessionId = (int)$_SESSION['user_id'];

        $dbUser = $loadDatabaseUser($pdo, $sessionId);

        if ($dbUser === null) {

            $legacyUser = $findLegacyById($sessionId);

            if (
                is_array($legacyUser) &&
                $ensureDatabaseUser($pdo, $legacyUser)
            ) {
                $dbUser = $loadDatabaseUser($pdo, $sessionId);
            }
        }

        if ($dbUser !== null) {

            $currentUser = $dbUser;

            if (!empty($_COOKIE['remember_token'])) {

                $cookieToken = (string)$_COOKIE['remember_token'];

                $legacyUser = $findLegacyById($sessionId);

                if (
                    is_array($legacyUser) &&
                    !empty($legacyUser['token']) &&
                    hash_equals(
                        (string)$legacyUser['token'],
                        $cookieToken
                    )
                ) {

                    $update = $pdo->prepare(
                        'UPDATE users
                         SET remember_token_hash = ?
                         WHERE id = ?'
                    );

                    $update->execute([
                        hash('sha256', $cookieToken),
                        $sessionId
                    ]);
                }
            }

        } else {

            unset(
                $_SESSION['user_id'],
                $_SESSION['username'],
                $_SESSION['role']
            );
        }
    }

    /* Remember token */

    if (
        $currentUser === null &&
        !empty($_COOKIE['remember_token'])
    ) {

        $cookieToken = (string)$_COOKIE['remember_token'];

        $tokenHash = hash('sha256', $cookieToken);

        $stmt = $pdo->prepare(
            'SELECT id, username, role, profile_image
             FROM users
             WHERE remember_token_hash = ?
             LIMIT 1'
        );

        $stmt->execute([$tokenHash]);

        $currentUser = $stmt->fetch() ?: null;

        /* Legacy remember token compatibility */

        if ($currentUser === null) {

            foreach ($users as $legacyUser) {

                if (
                    is_array($legacyUser) &&
                    !empty($legacyUser['token']) &&
                    hash_equals(
                        (string)$legacyUser['token'],
                        $cookieToken
                    )
                ) {

                    if ($ensureDatabaseUser($pdo, $legacyUser)) {

                        $legacyId = (int)$legacyUser['id'];

                        $update = $pdo->prepare(
                            'UPDATE users
                             SET remember_token_hash = ?
                             WHERE id = ?'
                        );

                        $update->execute([
                            $tokenHash,
                            $legacyId
                        ]);

                        $currentUser = $loadDatabaseUser(
                            $pdo,
                            $legacyId
                        );
                    }

                    break;
                }
            }
        }

        if ($currentUser !== null) {

            session_regenerate_id(true);

            $_SESSION['user_id'] = (int)$currentUser['id'];
            $_SESSION['username'] = (string)$currentUser['username'];
            $_SESSION['role'] = (string)$currentUser['role'];
        }
    }

    /* Legacy favourite fields */

    if ($currentUser !== null) {

        $legacyUser = $findLegacyById($currentUser['id']);

        if (is_array($legacyUser)) {

            $currentUser['liked_videos'] =
                $legacyUser['liked_videos']
                ?? $legacyUser['liked']
                ?? [];

            $currentUser['saved_videos'] =
                $legacyUser['saved_videos']
                ?? $legacyUser['saved']
                ?? [];

            $currentUser['liked_music'] =
                $legacyUser['liked_music'] ?? [];

            $currentUser['saved_music'] =
                $legacyUser['saved_music'] ?? [];

            /*
             * Important:
             * MySQL profile_image wins.
             * JSON is only a fallback for older accounts.
             */

            if (
                empty($currentUser['profile_image']) &&
                !empty($legacyUser['profile_image'])
            ) {
                $currentUser['profile_image'] =
                    (string)$legacyUser['profile_image'];
            }

        } else {

            $relations = [

                'liked_videos' => [
                    'user_video_likes',
                    'video_ref'
                ],

                'saved_videos' => [
                    'user_video_saves',
                    'video_ref'
                ],

                'liked_music' => [
                    'user_music_likes',
                    'music_ref'
                ],

                'saved_music' => [
                    'user_music_saves',
                    'music_ref'
                ]
            ];

            foreach ($relations as $field => $info) {

                $stmt = $pdo->prepare(
                    'SELECT `' . $info[1] . '`
                     FROM `' . $info[0] . '`
                     WHERE user_id = ?
                     ORDER BY created_at ASC'
                );

                $stmt->execute([
                    (int)$currentUser['id']
                ]);

                $currentUser[$field] = array_map(
                    'strval',
                    $stmt->fetchAll(PDO::FETCH_COLUMN)
                );
            }
        }

        foreach (
            [
                'liked_videos',
                'saved_videos',
                'liked_music',
                'saved_music'
            ] as $field
        ) {

            if (
                !isset($currentUser[$field]) ||
                !is_array($currentUser[$field])
            ) {
                $currentUser[$field] = [];
            }
        }

        $_SESSION['user_id'] = (int)$currentUser['id'];

        $_SESSION['username'] =
            (string)$currentUser['username'];

        $_SESSION['role'] =
            (string)$currentUser['role'];
    }

} catch (Throwable $exception) {

    error_log('[Soundtube Auth] ' . $exception->getMessage());

    http_response_code(500);

    exit(
        'خطا در بررسی حساب کاربری. تنظیمات دیتابیس را بررسی کن.'
    );
}

$isLoggedIn = $currentUser !== null;

?>
