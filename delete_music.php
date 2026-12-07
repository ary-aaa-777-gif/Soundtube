
<?php

require_once __DIR__ . '/auth.php';

if (
    !$isLoggedIn ||
    empty($currentUser['id']) ||
    ($currentUser['role'] ?? '') !== 'admin'
) {
    header('Location: index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: settings.php');
    exit;
}

$fileInput = trim((string)($_POST['file'] ?? ''));
$idInput = trim((string)($_POST['id'] ?? ''));

if ($fileInput === '' && $idInput === '') {
    header('Location: settings.php');
    exit;
}

$fileInput = str_replace('\\', '/', $fileInput);
$fileName = $fileInput !== '' ? basename($fileInput) : '';

try {
    $pdo->beginTransaction();

    if ($idInput !== '') {
        $findTrack = $pdo->prepare(
            'SELECT id, file, cover_path
             FROM music_tracks
             WHERE id = ?
             LIMIT 1
             FOR UPDATE'
        );

        $findTrack->execute([$idInput]);

    } else {
        $findTrack = $pdo->prepare(
            'SELECT id, file, cover_path
             FROM music_tracks
             WHERE file = ? OR file = ?
             ORDER BY created_at DESC
             LIMIT 1
             FOR UPDATE'
        );

        $findTrack->execute([$fileInput, $fileName]);
    }

    $track = $findTrack->fetch(PDO::FETCH_ASSOC);

    if (!$track) {
        $pdo->rollBack();
        header('Location: settings.php');
        exit;
    }

    $musicId = (string)$track['id'];
    $storedFile = (string)$track['file'];
    $storedCover = (string)($track['cover_path'] ?? '');

    $possibleRefs = array_values(array_unique([
        $storedFile,
        basename($storedFile),
        'music/' . basename($storedFile)
    ]));

    $placeholders = implode(',', array_fill(0, count($possibleRefs), '?'));

    $deleteLikes = $pdo->prepare(
        'DELETE FROM user_music_likes
         WHERE music_id = ?
            OR music_ref IN (' . $placeholders . ')'
    );

    $deleteLikes->execute(array_merge([$musicId], $possibleRefs));

    $deleteSaves = $pdo->prepare(
        'DELETE FROM user_music_saves
         WHERE music_id = ?
            OR music_ref IN (' . $placeholders . ')'
    );

    $deleteSaves->execute(array_merge([$musicId], $possibleRefs));

    $deleteTrack = $pdo->prepare(
        'DELETE FROM music_tracks WHERE id = ?'
    );

    $deleteTrack->execute([$musicId]);

    $pdo->commit();

    /*
     * Remove only files inside the expected media folders.
     * basename prevents a database value from escaping those folders.
     */

    $musicName = basename(str_replace('\\', '/', $storedFile));
    $coverName = basename(str_replace('\\', '/', $storedCover));

    if ($musicName !== '') {
        $musicPath = __DIR__ . DIRECTORY_SEPARATOR .
            'music' . DIRECTORY_SEPARATOR . $musicName;

        if (is_file($musicPath)) {
            if (!@unlink($musicPath)) {
                error_log('[Soundtube] Could not delete music file: ' . $musicPath);
            }
        }
    }

    if (
        $coverName !== '' &&
        $coverName !== 'default.png'
    ) {
        $coverPath = __DIR__ . DIRECTORY_SEPARATOR .
            'music-covers' . DIRECTORY_SEPARATOR . $coverName;

        if (is_file($coverPath)) {
            if (!@unlink($coverPath)) {
                error_log('[Soundtube] Could not delete cover: ' . $coverPath);
            }
        }
    }

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('[Soundtube Delete Music] ' . $e->getMessage());
}

header('Location: settings.php');
exit;
