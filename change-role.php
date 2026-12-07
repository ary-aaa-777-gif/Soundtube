<?php
require_once __DIR__ . '/auth.php';

if (!$isLoggedIn) {
    header('Location: login.php');
    exit;
}

if (($currentUser['role'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Access Denied');
}

$username = trim((string)($_GET['username'] ?? ''));
if ($username === '' || $username === (string)$currentUser['username']) {
    header('Location: users.php');
    exit;
}

try {
    $stmt = $pdo->prepare('SELECT id, role FROM users WHERE username = ? LIMIT 1');
    $stmt->execute([$username]);
    $target = $stmt->fetch();

    if ($target) {
        $newRole = (($target['role'] ?? 'user') === 'admin') ? 'user' : 'admin';
        $update = $pdo->prepare('UPDATE users SET role = ? WHERE id = ?');
        $update->execute([$newRole, (int)$target['id']]);

        // Keep the old JSON shadow file coherent until its removal phase.
        $userFile = __DIR__ . '/users.json';
        if (is_file($userFile) && is_readable($userFile) && is_writable($userFile)) {
            $jsonUsers = json_decode((string)file_get_contents($userFile), true);
            if (is_array($jsonUsers)) {
                foreach ($jsonUsers as &$jsonUser) {
                    if (is_array($jsonUser) && (string)($jsonUser['id'] ?? '') === (string)$target['id']) {
                        $jsonUser['role'] = $newRole;
                        break;
                    }
                }
                unset($jsonUser);
                file_put_contents(
                    $userFile,
                    json_encode($jsonUsers, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
                    LOCK_EX
                );
            }
        }
    }
} catch (Throwable $exception) {
    error_log('[Soundtube Change Role] ' . $exception->getMessage());
    http_response_code(500);
    exit('خطا هنگام تغییر سطح دسترسی.');
}

header('Location: users.php');
exit;
