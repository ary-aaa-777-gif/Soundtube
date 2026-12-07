
<?php

require_once __DIR__ . '/auth.php';

header('Content-Type: text/plain; charset=utf-8');

function saveError($message, $status = 400) {
    http_response_code($status);
    exit($message);
}

if (!$isLoggedIn || empty($currentUser['id'])) {
    saveError('LOGIN_REQUIRED', 401);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    saveError('INVALID_METHOD', 405);
}

$csrf = (string)($_POST['csrf_token'] ?? '');

if (
    empty($_SESSION['csrf_video_actions']) ||
    !hash_equals($_SESSION['csrf_video_actions'], $csrf)
) {
    saveError('INVALID_TOKEN', 403);
}

$file = trim((string)($_POST['file'] ?? ''));

if (
    $file === '' ||
    basename($file) !== $file ||
    strpos($file, "\0") !== false
) {
    saveError('INVALID_FILE', 400);
}

try {
    $pdo->beginTransaction();

    $findVideo = $pdo->prepare(
        'SELECT id, file
         FROM videos
         WHERE file = ?
         LIMIT 1
         FOR UPDATE'
    );

    $findVideo->execute([$file]);
    $video = $findVideo->fetch(PDO::FETCH_ASSOC);

    if (!$video) {
        $pdo->rollBack();
        saveError('VIDEO_NOT_FOUND', 404);
    }

    $userId = (int)$currentUser['id'];
    $videoId = (string)$video['id'];
    $storedFile = (string)$video['file'];

    $check = $pdo->prepare(
        'SELECT 1
         FROM user_video_saves
         WHERE user_id = ?
           AND (
                video_id = ?
                OR video_ref IN (?, ?, ?)
           )
         LIMIT 1'
    );

    $check->execute([
        $userId,
        $videoId,
        $storedFile,
        $videoId,
        'videos/' . $storedFile
    ]);

    $alreadySaved = (bool)$check->fetchColumn();

    if ($alreadySaved) {

        $delete = $pdo->prepare(
            'DELETE FROM user_video_saves
             WHERE user_id = ?
               AND (
                    video_id = ?
                    OR video_ref IN (?, ?, ?)
               )'
        );

        $delete->execute([
            $userId,
            $videoId,
            $storedFile,
            $videoId,
            'videos/' . $storedFile
        ]);

        $result = 'REMOVED';

    } else {

        $insert = $pdo->prepare(
            'INSERT INTO user_video_saves
             (user_id, video_ref, video_id, created_at)
             VALUES (?, ?, ?, NOW())'
        );

        $insert->execute([
            $userId,
            $storedFile,
            $videoId
        ]);

        $result = 'SAVED';
    }

    $pdo->commit();

    echo $result;
    exit;

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('[Soundtube Video Save] ' . $e->getMessage());

    saveError('DATABASE_ERROR', 500);
}
