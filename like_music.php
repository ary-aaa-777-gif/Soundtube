
<?php

require_once __DIR__ . '/auth.php';

header('Content-Type: application/json; charset=utf-8');

function likeResponse($ok, $data = [], $status = 200) {
    http_response_code($status);
    echo json_encode(
        array_merge(['ok' => $ok], $data),
        JSON_UNESCAPED_UNICODE
    );
    exit;
}

if (!$isLoggedIn || empty($currentUser['id'])) {
    likeResponse(false, ['message' => 'Login required.'], 401);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    likeResponse(false, ['message' => 'Invalid request method.'], 405);
}

$csrf = (string)($_POST['csrf_token'] ?? '');

if (
    empty($_SESSION['csrf_music']) ||
    !hash_equals($_SESSION['csrf_music'], $csrf)
) {
    likeResponse(false, ['message' => 'Invalid security token.'], 403);
}

$fileInput = trim((string)($_POST['file'] ?? ''));

if ($fileInput === '') {
    likeResponse(false, ['message' => 'Music file is missing.'], 400);
}

$fileInput = str_replace('\\', '/', $fileInput);
$fileName = basename($fileInput);

if ($fileName === '' || $fileName === '.' || $fileName === '..') {
    likeResponse(false, ['message' => 'Invalid music file.'], 400);
}

try {
    $pdo->beginTransaction();

    $findTrack = $pdo->prepare(
        'SELECT id, file, likes_count
         FROM music_tracks
         WHERE file = ? OR file = ?
         ORDER BY created_at DESC
         LIMIT 1
         FOR UPDATE'
    );

    $findTrack->execute([$fileInput, $fileName]);
    $track = $findTrack->fetch(PDO::FETCH_ASSOC);

    if (!$track) {
        $pdo->rollBack();
        likeResponse(false, ['message' => 'Music not found.'], 404);
    }

    $userId = (int)$currentUser['id'];
    $musicId = (string)$track['id'];
    $storedFile = (string)$track['file'];

    $checkLike = $pdo->prepare(
        'SELECT 1
         FROM user_music_likes
         WHERE user_id = ?
           AND (
                music_id = ?
                OR music_ref IN (?, ?, ?)
           )
         LIMIT 1'
    );

    $checkLike->execute([
        $userId,
        $musicId,
        $storedFile,
        $fileName,
        'music/' . $fileName
    ]);

    $alreadyLiked = (bool)$checkLike->fetchColumn();

    if ($alreadyLiked) {
        $deleteLike = $pdo->prepare(
            'DELETE FROM user_music_likes
             WHERE user_id = ?
               AND (
                    music_id = ?
                    OR music_ref IN (?, ?, ?)
               )'
        );

        $deleteLike->execute([
            $userId,
            $musicId,
            $storedFile,
            $fileName,
            'music/' . $fileName
        ]);

        $updateCount = $pdo->prepare(
            'UPDATE music_tracks
             SET likes_count = GREATEST(likes_count - 1, 0)
             WHERE id = ?'
        );

        $updateCount->execute([$musicId]);

        $liked = false;

    } else {
        $insertLike = $pdo->prepare(
            'INSERT INTO user_music_likes
             (user_id, music_ref, music_id, created_at)
             VALUES (?, ?, ?, NOW())'
        );

        $insertLike->execute([
            $userId,
            $storedFile,
            $musicId
        ]);

        $updateCount = $pdo->prepare(
            'UPDATE music_tracks
             SET likes_count = likes_count + 1
             WHERE id = ?'
        );

        $updateCount->execute([$musicId]);

        $liked = true;
    }

    $countQuery = $pdo->prepare(
        'SELECT likes_count FROM music_tracks WHERE id = ?'
    );

    $countQuery->execute([$musicId]);
    $likes = (int)$countQuery->fetchColumn();

    $pdo->commit();

    likeResponse(true, [
        'liked' => $liked,
        'likes' => $likes
    ]);

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('[Soundtube Like Music] ' . $e->getMessage());

    likeResponse(false, [
        'message' => 'Could not update like.'
    ], 500);
}
