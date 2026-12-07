<?php
/**
 * Soundtube authentication bridge: MySQL is authoritative for account identity.
 * JSON account arrays are read temporarily for compatibility with the current
 * like/save UI while the remaining endpoints are migrated.
 */

// Secure session defaults (HTTPS is detected automatically on public hosting).
$isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
    || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);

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

/** Read legacy JSON safely; it remains a temporary compatibility source. */
if (is_file($userFile) && is_readable($userFile)) {
    $legacyUsers = json_decode((string)file_get_contents($userFile), true);
    if (is_array($legacyUsers)) {
        $users = $legacyUsers;
    }
}

/** Find a legacy user by ID without changing the source file. */
$findLegacyById = static function ($id) use (&$users) {
    foreach ($users as $legacyUser) {
        if (is_array($legacyUser) && isset($legacyUser['id']) && (string)$legacyUser['id'] === (string)$id) {
            return $legacyUser;
        }
    }
    return null;
};

/**
 * Ensure a newly-created legacy account exists in MySQL.
 * Existing MySQL records are never overwritten by the JSON copy.
 */
$ensureDatabaseUser = static function (PDO $pdo, array $legacyUser) {
    $id = (int)($legacyUser['id'] ?? 0);
    $username = trim((string)($legacyUser['username'] ?? ''));
    $passwordHash = (string)($legacyUser['password'] ?? $legacyUser['password_hash'] ?? '');

    if ($id <= 0 || $username === '' || $passwordHash === '') {
        return false;
    }

    $check = $pdo->prepare('SELECT id, username FROM users WHERE id = ? LIMIT 1');
    $check->execute([$id]);
    $existing = $check->fetch();
    if (is_array($existing)) {
        // Never attach a JSON session to a different DB account that happens
        // to have the same numeric ID.
        return strcasecmp((string)$existing['username'], $username) === 0;
    }

    $token = (string)($legacyUser['token'] ?? '');
    $tokenHash = $token !== '' ? hash('sha256', $token) : null;
    $profileImage = trim((string)($legacyUser['profile_image'] ?? ''));

    $insert = $pdo->prepare(
        'INSERT INTO users (id, username, password_hash, role, profile_image, remember_token_hash)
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

/** Load one account from MySQL. Never expose password hashes to page code. */
$loadDatabaseUser = static function (PDO $pdo, $id) {
    $stmt = $pdo->prepare(
        'SELECT id, username, role, profile_image FROM users WHERE id = ? LIMIT 1'
    );
    $stmt->execute([(int)$id]);
    $row = $stmt->fetch();
    return is_array($row) ? $row : null;
};

try {
    // 1) Existing PHP session.
    if (isset($_SESSION['user_id'])) {
        $sessionId = (int)$_SESSION['user_id'];
        $dbUser = $loadDatabaseUser($pdo, $sessionId);

        // Compatibility: a user registered after the JSON->MySQL migration
        // is inserted on their first authenticated request.
        if ($dbUser === null) {
            $legacyUser = $findLegacyById($sessionId);
            if (is_array($legacyUser) && $ensureDatabaseUser($pdo, $legacyUser)) {
                $dbUser = $loadDatabaseUser($pdo, $sessionId);
            }
        }

        if ($dbUser !== null) {
            $currentUser = $dbUser;

            // Upgrade the just-issued legacy remember token to its DB hash.
            if (!empty($_COOKIE['remember_token'])) {
                $cookieToken = (string)$_COOKIE['remember_token'];
                $legacyUser = $findLegacyById($sessionId);
                if (
                    is_array($legacyUser) &&
                    !empty($legacyUser['token']) &&
                    hash_equals((string)$legacyUser['token'], $cookieToken)
                ) {
                    $tokenHash = hash('sha256', $cookieToken);
                    $update = $pdo->prepare('UPDATE users SET remember_token_hash = ? WHERE id = ?');
                    $update->execute([$tokenHash, $sessionId]);
                }
            }
        } else {
            // Do not keep a session for a non-existent database account.
            unset($_SESSION['user_id'], $_SESSION['username'], $_SESSION['role']);
        }
    }

    // 2) Persistent login cookie. The database stores only SHA-256 token hashes.
    if ($currentUser === null && !empty($_COOKIE['remember_token'])) {
        $cookieToken = (string)$_COOKIE['remember_token'];
        $tokenHash = hash('sha256', $cookieToken);

        $stmt = $pdo->prepare(
            'SELECT id, username, role, profile_image FROM users WHERE remember_token_hash = ? LIMIT 1'
        );
        $stmt->execute([$tokenHash]);
        $currentUser = $stmt->fetch() ?: null;

        // One-time compatibility for cookies created by the old JSON login flow.
        if ($currentUser === null) {
            foreach ($users as $legacyUser) {
                if (
                    is_array($legacyUser) &&
                    !empty($legacyUser['token']) &&
                    hash_equals((string)$legacyUser['token'], $cookieToken)
                ) {
                    if ($ensureDatabaseUser($pdo, $legacyUser)) {
                        $legacyId = (int)$legacyUser['id'];
                        $update = $pdo->prepare('UPDATE users SET remember_token_hash = ? WHERE id = ?');
                        $update->execute([$tokenHash, $legacyId]);
                        $currentUser = $loadDatabaseUser($pdo, $legacyId);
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

    // 3) Keep legacy profile/favourite fields available while media and
    //    account-action endpoints are migrated in the following steps.
    if ($currentUser !== null) {
        $legacyUser = $findLegacyById($currentUser['id']);
        if (is_array($legacyUser)) {
            $currentUser['liked_videos'] = $legacyUser['liked_videos'] ?? $legacyUser['liked'] ?? [];
            $currentUser['saved_videos'] = $legacyUser['saved_videos'] ?? $legacyUser['saved'] ?? [];
            $currentUser['liked_music'] = $legacyUser['liked_music'] ?? [];
            $currentUser['saved_music'] = $legacyUser['saved_music'] ?? [];

            // The profile path is still read from the legacy copy until the
            // profile-photo handler is switched to MySQL.
            if (!empty($legacyUser['profile_image'])) {
                $currentUser['profile_image'] = $legacyUser['profile_image'];
            }
        } else {
            // DB fallback for accounts that no longer have a JSON shadow row.
            $relations = [
                'liked_videos' => ['user_video_likes', 'video_ref'],
                'saved_videos' => ['user_video_saves', 'video_ref'],
                'liked_music' => ['user_music_likes', 'music_ref'],
                'saved_music' => ['user_music_saves', 'music_ref']
            ];
            foreach ($relations as $field => $info) {
                $stmt = $pdo->prepare('SELECT `' . $info[1] . '` FROM `' . $info[0] . '` WHERE user_id = ? ORDER BY created_at ASC');
                $stmt->execute([(int)$currentUser['id']]);
                $currentUser[$field] = array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
            }
        }

        // Standardize fields expected by the existing pages.
        foreach (['liked_videos', 'saved_videos', 'liked_music', 'saved_music'] as $field) {
            if (!isset($currentUser[$field]) || !is_array($currentUser[$field])) {
                $currentUser[$field] = [];
            }
        }

        $_SESSION['user_id'] = (int)$currentUser['id'];
        $_SESSION['username'] = (string)$currentUser['username'];
        $_SESSION['role'] = (string)$currentUser['role'];
    }
} catch (Throwable $exception) {
    error_log('[Soundtube Auth] ' . $exception->getMessage());
    http_response_code(500);
    exit('خطا در بررسی حساب کاربری. تنظیمات دیتابیس را بررسی کن.');
}

$isLoggedIn = $currentUser !== null;
?>
