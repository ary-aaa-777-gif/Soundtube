<?php
$isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
    || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);

if (session_status() !== PHP_SESSION_ACTIVE) {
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

$userId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;

try {
    require_once __DIR__ . '/db.php';
    if ($userId > 0) {
        $stmt = $pdo->prepare('UPDATE users SET remember_token_hash = NULL WHERE id = ?');
        $stmt->execute([$userId]);
    }
} catch (Throwable $exception) {
    error_log('[Soundtube Logout] ' . $exception->getMessage());
}

// Clear the legacy JSON token during the transition period.
$userFile = __DIR__ . '/users.json';
if ($userId > 0 && is_file($userFile) && is_readable($userFile) && is_writable($userFile)) {
    $users = json_decode((string)file_get_contents($userFile), true);
    if (is_array($users)) {
        $changed = false;
        foreach ($users as &$user) {
            if (is_array($user) && isset($user['id']) && (string)$user['id'] === (string)$userId) {
                unset($user['token']);
                $changed = true;
                break;
            }
        }
        unset($user);
        if ($changed) {
            file_put_contents(
                $userFile,
                json_encode($users, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
                LOCK_EX
            );
        }
    }
}

$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires' => time() - 42000,
        'path' => $params['path'] ?: '/',
        'domain' => $params['domain'] ?? '',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
}

setcookie('remember_token', '', [
    'expires' => time() - 3600,
    'path' => '/',
    'secure' => $isHttps,
    'httponly' => true,
    'samesite' => 'Lax'
]);

session_destroy();
header('Location: login.php');
exit;
