
<?php

require_once __DIR__ . '/auth.php';

header('Content-Type: text/plain; charset=utf-8');

function likeError($message, $status = 400) {
    http_response_code($status);
    exit($message);
}

if (!$isLoggedIn || empty($currentUser['id'])) {
    likeError('LOGIN_REQUIRED', 401);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    likeError('INVALID_METHOD', 405);
}

$csrf = (string)($_POST['csrf_token'] ?? '');

if (
    empty($_SESSION['csrf_video_actions']) ||
    !hash_equals($_SESSION['csrf_video_actions'], $csrf)
) {
    likeError('INVALID_TOKEN', 403);
}

$file = trim((string)($_POST['file'] ?? ''));

if (
    $file === '' ||
    basename($file) !== $file ||
    strpos($file, "\0") !== false
) {
    likeError('INVALID_FILE', 400);
}

try {
    $pdo->beginTransaction();

    // قفل ردیف ویدیو برای جلوگیری از تداخل هم‌زمان
    $findVideo = $pdo->prepare(
        'SELECT id, file, likes_count
         FROM videos
         WHERE file = ?
         LIMIT 1
         FOR UPDATE'
    );

    $findVideo->execute([$file]);
    $video = $findVideo->fetch(PDO::FETCH_ASSOC);

    if (!$video) {
        $pdo->rollBack();
        likeError('VIDEO_NOT_FOUND', 404);
    }

    $userId = (int)$currentUser['id'];
    $videoId = (string)$video['id'];
    $storedFile = (string)$video['file'];

    $check = $pdo->prepare(
        'SELECT 1
         FROM user_video_likes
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

    $alreadyLiked = (bool)$check->fetchColumn();

    if ($alreadyLiked) {

        $delete = $pdo->prepare(
            'DELETE FROM user_video_likes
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

        $update = $pdo->prepare(
            'UPDATE videos
             SET likes_count = GREATEST(likes_count - 1, 0)
             WHERE id = ?'
        );

        $update->execute([$videoId]);

    } else {

        $insert = $pdo->prepare(
            'INSERT INTO user_video_likes
             (user_id, video_ref, video_id, created_at)
             VALUES (?, ?, ?, NOW())'
        );

        $insert->execute([
            $userId,
            $storedFile,
            $videoId
        ]);

        $update = $pdo->prepare(
            'UPDATE videos
             SET likes_count = likes_count + 1
             WHERE id = ?'
        );

        $update->execute([$videoId]);
    }

    $count = $pdo->prepare(
        'SELECT likes_count FROM videos WHERE id = ?'
    );

    $count->execute([$videoId]);
    $likes = (int)$count->fetchColumn();

    $pdo->commit();

    echo $likes;
    exit;

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('[Soundtube Video Like] ' . $e->getMessage());

    likeError('DATABASE_ERROR', 500);
}
