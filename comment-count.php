
<?php

require_once __DIR__ . '/auth.php';

header('Content-Type: text/plain; charset=UTF-8');

$ref = trim(
    (string)($_GET['id'] ?? $_GET['file'] ?? '')
);

if (
    $ref === '' ||
    strlen($ref) > 255 ||
    strpos($ref, "\0") !== false
) {
    echo '0';
    exit;
}

try {

    $video = $pdo->prepare(
        'SELECT id, file
         FROM videos
         WHERE id = ? OR file = ?
         LIMIT 1'
    );

    $video->execute([$ref, $ref]);

    $row = $video->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        echo '0';
        exit;
    }

    $count = $pdo->prepare(
        'SELECT COUNT(*)
         FROM comments
         WHERE
            video_id = ?
            OR video_ref = ?
            OR video_ref = ?
            OR video_file = ?'
    );

    $count->execute([
        (string)$row['id'],
        (string)$row['id'],
        (string)$row['file'],
        (string)$row['file']
    ]);

    echo (string)(int)$count->fetchColumn();

} catch (Throwable $e) {

    error_log(
        '[SoundTube Comment Count] ' . $e->getMessage()
    );

    http_response_code(500);
    echo '0';
}

?>
