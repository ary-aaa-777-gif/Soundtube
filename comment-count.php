<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

header('Content-Type: text/plain; charset=UTF-8');

$ref = trim((string)($_GET['id'] ?? $_GET['file'] ?? ''));

if ($ref === '' || strlen($ref) > 255) {
    echo '0';
    exit;
}

try {

    $videoQuery = $pdo->prepare(
        'SELECT id, file
         FROM videos
         WHERE id = ? OR file = ?
         LIMIT 1'
    );

    $videoQuery->execute([$ref, $ref]);
    $video = $videoQuery->fetch(PDO::FETCH_ASSOC);

    if (!$video) {
        echo '0';
        exit;
    }

    $countQuery = $pdo->prepare(
        'SELECT COUNT(*)
         FROM comments
         WHERE video_ref = ?
            OR video_id = ?
            OR video_file = ?'
    );

    $countQuery->execute([
        $video['id'],
        $video['id'],
        $video['file']
    ]);

    echo (string)(int)$countQuery->fetchColumn();

} catch (Throwable $e) {

    error_log('[SoundTube Comment Count] ' . $e->getMessage());

    http_response_code(500);
    echo '0';
}
