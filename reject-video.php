<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/config.php';

if (!$isLoggedIn) { header('Location: login.php'); exit; }
if (($currentUser['role'] ?? '') !== 'admin') { http_response_code(403); exit('Access Denied'); }

$id = trim((string)($_GET['id'] ?? ''));
if ($id === '') { header('Location: pending.php'); exit; }

try {
    $stmt = $pdo->prepare('SELECT file,thumbnail FROM pending_videos WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $video = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($video) {
        $delete = $pdo->prepare('DELETE FROM pending_videos WHERE id = ?');
        $delete->execute([$id]);
        if ($delete->rowCount() > 0) {
            $file = basename((string)$video['file']);
            $thumb = basename((string)$video['thumbnail']);
            $videoPath = __DIR__ . DIRECTORY_SEPARATOR . 'videos' . DIRECTORY_SEPARATOR . $file;
            $thumbPath = __DIR__ . DIRECTORY_SEPARATOR . 'thumbnails' . DIRECTORY_SEPARATOR . $thumb;
            if ($file !== '' && is_file($videoPath)) @unlink($videoPath);
            if ($thumb !== '' && is_file($thumbPath)) @unlink($thumbPath);
        }
    }
} catch (Throwable $e) {
    error_log('[Soundtube reject video] ' . $e->getMessage());
    http_response_code(500);
    exit('The video could not be rejected. The pending database record was preserved.');
}

header('Location: pending.php');
exit;
