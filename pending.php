<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/config.php';

if (!$isLoggedIn) { header('Location: login.php'); exit; }
if (($currentUser['role'] ?? '') !== 'admin') { http_response_code(403); exit('Access Denied'); }

$theme = $_COOKIE['theme'] ?? 'dark';
if (!in_array($theme, ['dark','red','blue','purple','light'], true)) $theme = 'dark';
$pending = [];
$pendingError = '';

/* One-time, non-destructive import of old pending.json records into MySQL. */
try {
    $check = $pdo->prepare("SELECT setting_value FROM app_settings WHERE setting_key = 'legacy_pending_json_imported' LIMIT 1");
    $check->execute();
    $alreadyImported = $check->fetchColumn();
    if ($alreadyImported === false) {
        $legacyPath = __DIR__ . '/pending.json';
        $pdo->beginTransaction();
        if (is_file($legacyPath)) {
            $raw = file_get_contents($legacyPath);
            if ($raw === false) throw new RuntimeException('Could not read the old pending.json file.');
            if (trim($raw) !== '') {
                $legacy = json_decode($raw, true);
                if (!is_array($legacy)) throw new RuntimeException('The old pending.json file contains invalid data.');
                $findUser = $pdo->prepare('SELECT id, username FROM users WHERE username = ? LIMIT 1');
                $insert = $pdo->prepare('INSERT IGNORE INTO pending_videos (id,file,original_name,caption,thumbnail,category_name,subcategory_name,duration,uploader_id,uploader_username,date_label) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
                foreach ($legacy as $item) {
                    if (!is_array($item) || empty($item['id']) || empty($item['file'])) continue;
                    $username = trim((string)($item['uploader'] ?? ''));
                    $findUser->execute([$username]);
                    $user = $findUser->fetch(PDO::FETCH_ASSOC) ?: null;
                    $insert->execute([(string)$item['id'],(string)$item['file'],(string)($item['name'] ?? ''),(string)($item['caption'] ?? ''),(string)($item['thumbnail'] ?? ''),(string)($item['category'] ?? 'Uncategorized'),(string)($item['subcategory'] ?? 'General'),max(0,(int)($item['duration'] ?? 0)),$user ? (int)$user['id'] : null,$user['username'] ?? ($username !== '' ? $username : null),(string)($item['date'] ?? '')]);
                }
            }
        }
        $mark = $pdo->prepare("INSERT INTO app_settings (setting_key,setting_value) VALUES ('legacy_pending_json_imported','1')");
        $mark->execute();
        $pdo->commit();
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('[Soundtube legacy pending import] ' . $e->getMessage());
    $pendingError = 'Could not import the old pending uploads. The original file was not changed. Details were written to the PHP error log.';
}

if ($pendingError === '') {
    try {
        $stmt = $pdo->query('SELECT p.id,p.file,p.original_name,p.caption,p.thumbnail,p.category_name,p.subcategory_name,p.duration,p.uploader_id,p.uploader_username,p.date_label,u.username AS account_username,u.profile_image FROM pending_videos p LEFT JOIN users u ON u.id=p.uploader_id ORDER BY p.submitted_at DESC');
        $pending = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        error_log('[Soundtube pending list] ' . $e->getMessage());
        $pendingError = 'Could not load pending videos from MySQL.';
    }
}
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Pending Uploads</title><link rel="stylesheet" href="style.css?v=3">
<style>
.pending-page{width:100%;margin:0 auto}.pending-message{padding:17px;margin:20px 0;border-radius:15px;background:var(--card);border:1px solid var(--border);color:var(--muted);text-align:center;line-height:1.8}.pending-error{color:#f87171;border-color:rgba(239,68,68,.35)}.pending-video-title{margin:0 0 8px;color:var(--text);font-size:17px;line-height:1.6;overflow-wrap:anywhere}.pending-filename{margin:0 0 13px;color:var(--muted);font-size:11px;line-height:1.7;overflow-wrap:anywhere}.pending-meta{color:var(--muted);font-size:13px;line-height:1.9;overflow-wrap:anywhere}.pending-actions{display:flex;align-items:center;gap:10px;margin-top:16px}.pending-actions a{text-decoration:none}.pending-approve{display:flex;flex:1;align-items:center;justify-content:center;min-height:44px;border-radius:13px;background:var(--accent);color:white;font-size:13px;font-weight:bold}.pending-reject{display:inline-flex;width:44px;height:44px;align-items:center;justify-content:center;border-radius:13px;background:#dc2626;color:white;font-size:17px}.pending-page .video-card{min-width:0}.pending-page .thumbnail-box img{object-fit:cover}@media(max-width:600px){.pending-video-title{font-size:16px}.pending-meta{font-size:12px}}
</style></head>
<body class="<?php echo htmlspecialchars($theme, ENT_QUOTES, 'UTF-8'); ?>"><div class="container"><main class="pending-page">
<header class="panel-header"><h2>📥 Pending Uploads</h2><a class="back-btn" href="panel.php">← Back</a></header>
<?php if ($pendingError !== ''): ?><div class="pending-message pending-error"><?php echo htmlspecialchars($pendingError, ENT_QUOTES, 'UTF-8'); ?></div>
<?php elseif (!$pending): ?><div class="pending-message"><h2>✅ No Pending Videos</h2><p>There are currently no videos waiting for approval.</p></div>
<?php else: ?><div class="video-grid">
<?php foreach ($pending as $video): $caption=trim((string)$video['caption']); $original=(string)$video['original_name']; $display=$caption!==''?$caption:($original!==''?$original:'Untitled video'); $uploader=(string)($video['account_username'] ?: ($video['uploader_username'] ?: 'Unknown User')); $thumbnail=basename((string)$video['thumbnail']); $thumbnailPath='thumbnails/'.$thumbnail; ?>
<div class="video-card"><div class="thumbnail-box"><?php if ($thumbnail!=='' && is_file(__DIR__.'/thumbnails/'.$thumbnail)): ?><img src="<?php echo htmlspecialchars($thumbnailPath, ENT_QUOTES, 'UTF-8'); ?>" alt="Video thumbnail"><?php else: ?><div class="no-thumbnail">🎬</div><?php endif; ?></div><div class="video-info">
<h3 class="pending-video-title"><?php echo htmlspecialchars($display, ENT_QUOTES, 'UTF-8'); ?></h3>
<?php if ($caption!=='' && $original!==''): ?><p class="pending-filename">File: <?php echo htmlspecialchars($original, ENT_QUOTES, 'UTF-8'); ?></p><?php endif; ?>
<div class="pending-meta"><div>👤 <?php echo htmlspecialchars($uploader, ENT_QUOTES, 'UTF-8'); ?></div><div>📂 <?php echo htmlspecialchars((string)$video['category_name'], ENT_QUOTES, 'UTF-8'); ?> / <?php echo htmlspecialchars((string)$video['subcategory_name'], ENT_QUOTES, 'UTF-8'); ?></div><?php if (!empty($video['date_label'])): ?><div>📅 <?php echo htmlspecialchars((string)$video['date_label'], ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?><?php if ((int)$video['duration']>0): ?><div>⏱ <?php $s=(int)$video['duration']; echo floor($s/60).':'.str_pad((string)($s%60),2,'0',STR_PAD_LEFT); ?></div><?php endif; ?></div>
<div class="pending-actions"><a class="pending-approve" href="approve-video.php?id=<?php echo urlencode((string)$video['id']); ?>">✅ Approve</a><a class="pending-reject" href="reject-video.php?id=<?php echo urlencode((string)$video['id']); ?>" aria-label="Reject video" onclick="return confirm('Are you sure you want to reject this video?');">❌</a></div>
</div></div><?php endforeach; ?></div><?php endif; ?></main><?php include __DIR__.'/bottom-nav.php'; ?></div>
<script>document.addEventListener('touchend',function(e){const a=e.target.closest('a,button,[role="button"]');if(a)setTimeout(function(){if(document.activeElement===a)a.blur()},0)},{passive:true});document.addEventListener('click',function(e){const a=e.target.closest('a,button,[role="button"]');if(a)setTimeout(function(){if(document.activeElement===a)a.blur()},0)});</script>
</body></html>
