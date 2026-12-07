<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/config.php';

if (!$isLoggedIn) { header('Location: login.php'); exit; }
if (($currentUser['role'] ?? '') !== 'admin') { http_response_code(403); exit('Access Denied'); }

$id = trim((string)($_GET['id'] ?? ''));
if ($id === '') { header('Location: pending.php'); exit; }

function approveVideoError($message) {
    $message = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="style.css?v=3"><title>Approval Error</title></head><body><div class="container"><div class="upload-box"><h2>⚠️ Approval Error</h2><p>'.$message.'</p><a class="back-btn" href="pending.php">Back to Pending Uploads</a></div></div></body></html>';
    exit;
}

try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare('SELECT * FROM pending_videos WHERE id = ? LIMIT 1 FOR UPDATE');
    $stmt->execute([$id]);
    $video = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$video) { $pdo->rollBack(); header('Location: pending.php'); exit; }

    $categoryName = trim((string)$video['category_name']) ?: 'Uncategorized';
    $subcategoryName = trim((string)$video['subcategory_name']) ?: 'General';

    $findCategory = $pdo->prepare('SELECT id FROM categories WHERE name = ? AND parent_id IS NULL ORDER BY id LIMIT 1');
    $findCategory->execute([$categoryName]);
    $categoryId = $findCategory->fetchColumn();
    if ($categoryId === false) {
        $insertCategory = $pdo->prepare('INSERT INTO categories (name,parent_id,cover_path,sort_order) VALUES (?,NULL,\'\',0)');
        $insertCategory->execute([$categoryName]);
        $categoryId = (int)$pdo->lastInsertId();
    } else { $categoryId = (int)$categoryId; }

    $findSub = $pdo->prepare('SELECT id FROM categories WHERE name = ? AND parent_id = ? ORDER BY id LIMIT 1');
    $findSub->execute([$subcategoryName, $categoryId]);
    $subcategoryId = $findSub->fetchColumn();
    if ($subcategoryId === false) {
        $insertSub = $pdo->prepare('INSERT INTO categories (name,parent_id,cover_path,sort_order) VALUES (?,?,\'\',0)');
        $insertSub->execute([$subcategoryName, $categoryId]);
        $subcategoryId = (int)$pdo->lastInsertId();
    } else { $subcategoryId = (int)$subcategoryId; }

    $existing = $pdo->prepare('SELECT id,uploader_id,uploader_username FROM videos WHERE id = ? OR file = ? LIMIT 1 FOR UPDATE');
    $existing->execute([(string)$video['id'], (string)$video['file']]);
    $existingVideo = $existing->fetch(PDO::FETCH_ASSOC);

    if ($existingVideo) {
        $update = $pdo->prepare("UPDATE videos SET caption=IF(caption='',?,caption), original_name=IF(original_name='',?,original_name), thumbnail=IF(thumbnail='',?,thumbnail), uploader_id=COALESCE(uploader_id,?), uploader_username=COALESCE(NULLIF(uploader_username,''),?), category_id=COALESCE(category_id,?), subcategory_id=COALESCE(subcategory_id,?), category_name=IF(category_name='',?,category_name), subcategory_name=IF(subcategory_name='',?,subcategory_name) WHERE id = ?");
        $update->execute([(string)$video['caption'],(string)$video['original_name'],(string)$video['thumbnail'],$video['uploader_id'] !== null ? (int)$video['uploader_id'] : null,$video['uploader_username'],$categoryId,$subcategoryId,$categoryName,$subcategoryName,(string)$existingVideo['id']]);
    } else {
        $insertVideo = $pdo->prepare('INSERT INTO videos (id,file,original_name,caption,thumbnail,category_id,subcategory_id,category_name,subcategory_name,duration,likes_count,views_count,uploader_id,uploader_username,date_label,published_at) VALUES (?,?,?,?,?,?,?,?,?,?,0,0,?,?,?,NOW())');
        $insertVideo->execute([(string)$video['id'],(string)$video['file'],(string)$video['original_name'],(string)$video['caption'],(string)$video['thumbnail'],$categoryId,$subcategoryId,$categoryName,$subcategoryName,(int)$video['duration'],$video['uploader_id'] !== null ? (int)$video['uploader_id'] : null,$video['uploader_username'],(string)$video['date_label']]);
    }

    $delete = $pdo->prepare('DELETE FROM pending_videos WHERE id = ?');
    $delete->execute([$id]);
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('[Soundtube approve video] ' . $e->getMessage());
    approveVideoError('The video could not be approved and the pending record was preserved. Check the PHP error log for details.');
}

header('Location: pending.php');
exit;
