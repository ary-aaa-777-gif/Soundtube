
<?php

require_once __DIR__ . '/auth.php';

header('Content-Type: application/json; charset=utf-8');

function saveResponse($ok, $data = [], $status = 200) {
    http_response_code($status);
    echo json_encode(
        array_merge(['ok' => $ok], $data),
        JSON_UNESCAPED_UNICODE
    );
    exit;
}

if (!$isLoggedIn || empty($currentUser['id'])) {
    saveResponse(false, ['message' => 'Login required.'], 401);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    saveResponse(false, ['message' => 'Invalid request method.'], 405);
}

$csrf = (string)($_POST['csrf_token'] ?? '');

if (
    empty($_SESSION['csrf_music']) ||
    !hash_equals($_SESSION['csrf_music'], $csrf)
) {
    saveResponse(false, ['message' => 'Invalid security token.'], 403);
}

$fileInput = trim((string)($_POST['file'] ?? ''));

if ($fileInput === '') {
    saveResponse(false, ['message' => 'Music file is missing.'], 400);
}

$fileInput = str_replace('\\', '/', $fileInput);
$fileName = basename($fileInput);

if ($fileName === '' || $fileName === '.' || $fileName === '..') {
    saveResponse(false, ['message' => 'Invalid music file.'], 400);
}

try {
    $pdo->beginTransaction();

    $findTrack = $pdo->prepare(
        'SELECT id, file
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
        saveResponse(false, ['message' => 'Music not found.'], 404);
    }

    $userId = (int)$currentUser['id'];
    $musicId = (string)$track['id'];
    $storedFile = (string)$track['file'];

    $checkSave = $pdo->prepare(
        'SELECT 1
         FROM user_music_saves
         WHERE user_id = ?
           AND (
                music_id = ?
                OR music_ref IN (?, ?, ?)
           )
         LIMIT 1'
    );

    $checkSave->execute([
        $userId,
        $musicId,
        $storedFile,
        $fileName,
        'music/' . $fileName
    ]);

    $alreadySaved = (bool)$checkSave->fetchColumn();

    if ($alreadySaved) {
        $deleteSave = $pdo->prepare(
            'DELETE FROM user_music_saves
             WHERE user_id = ?
               AND (
                    music_id = ?
                    OR music_ref IN (?, ?, ?)
               )'
        );

        $deleteSave->execute([
            $userId,
            $musicId,
            $storedFile,
            $fileName,
            'music/' . $fileName
        ]);

        $saved = false;

    } else {
        $insertSave = $pdo->prepare(
            'INSERT INTO user_music_saves
             (user_id, music_ref, music_id, created_at)
             VALUES (?, ?, ?, NOW())'
        );

        $insertSave->execute([
            $userId,
            $storedFile,
            $musicId
        ]);

        $saved = true;
    }

    $pdo->commit();

    saveResponse(true, [
        'saved' => $saved
    ]);

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('[Soundtube Save Music] ' . $e->getMessage());

    saveResponse(false, [
        'message' => 'Could not update saved songs.'
    ], 500);
}
