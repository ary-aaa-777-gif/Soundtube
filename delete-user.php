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
    $find = $pdo->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
    $find->execute([$username]);
    $targetId = $find->fetchColumn();

    if ($targetId !== false) {
        $targetId = (int)$targetId;

        // Remove the account from the legacy shadow first, so auth.php cannot
        // auto-import it again if the database deletion succeeds.
        $userFile = __DIR__ . '/users.json';
        if (is_file($userFile) && is_readable($userFile) && is_writable($userFile)) {
            $jsonUsers = json_decode((string)file_get_contents($userFile), true);
            if (is_array($jsonUsers)) {
                $jsonUsers = array_values(array_filter($jsonUsers, static function ($user) use ($targetId) {
                    return !is_array($user) || (string)($user['id'] ?? '') !== (string)$targetId;
                }));
                $jsonSaved = file_put_contents(
                    $userFile,
                    json_encode($jsonUsers, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
                    LOCK_EX
                );
                if ($jsonSaved === false) {
                    throw new RuntimeException('امکان به‌روزرسانی فایل موقت کاربران وجود ندارد؛ حذف حساب انجام نشد.');
                }
            }
        }

        // Preserve historical comments while detaching the deleted account.
        $detach = $pdo->prepare('UPDATE comments SET user_id = NULL, legacy_user_id = ? WHERE user_id = ?');
        $detach->execute([$targetId, $targetId]);

        // Foreign keys cascade the account's private likes/saves and null the
        // uploader reference on media; the media files themselves are untouched.
        $delete = $pdo->prepare('DELETE FROM users WHERE id = ?');
        $delete->execute([$targetId]);
    }
} catch (Throwable $exception) {
    error_log('[Soundtube Delete User] ' . $exception->getMessage());
    http_response_code(500);
    exit('خطا هنگام حذف حساب کاربری.');
}

header('Location: users.php');
exit;
