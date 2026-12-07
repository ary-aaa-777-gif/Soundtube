
<?php

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/video_data.php';

/* =========================
   SECURITY TOKEN
========================= */

if (empty($_SESSION['csrf_video_actions'])) {
    $_SESSION['csrf_video_actions'] = bin2hex(random_bytes(32));
}

$videoActionCsrf = $_SESSION['csrf_video_actions'];

/* =========================
   EXPLORE AJAX ACTIONS
========================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['explore_action'])) {

    header('Content-Type: application/json; charset=utf-8');

    if (!$isLoggedIn || empty($currentUser['id'])) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'LOGIN_REQUIRED']);
        exit;
    }

    $token = (string)($_POST['csrf_token'] ?? '');

    if (!hash_equals($videoActionCsrf, $token)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'INVALID_TOKEN']);
        exit;
    }

    $userId = (int)$currentUser['id'];
    $action = (string)$_POST['explore_action'];

    try {

        if ($action === 'mark_watched') {

            $videoId = trim((string)($_POST['video_id'] ?? ''));
            $file = trim((string)($_POST['file'] ?? ''));

            if ($videoId === '' || $file === '') {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'INVALID_VIDEO']);
                exit;
            }

            $check = $pdo->prepare(
                'SELECT id FROM videos WHERE id = ? AND file = ? LIMIT 1'
            );

            $check->execute([$videoId, $file]);

            if (!$check->fetchColumn()) {
                http_response_code(404);
                echo json_encode(['success' => false, 'message' => 'VIDEO_NOT_FOUND']);
                exit;
            }

            $stmt = $pdo->prepare(
                'INSERT INTO video_watch_history
                    (user_id, video_id, video_file, watched_at)
                 VALUES (?, ?, ?, NOW())
                 ON DUPLICATE KEY UPDATE
                    video_file = VALUES(video_file),
                    watched_at = NOW()'
            );

            $stmt->execute([$userId, $videoId, $file]);

            echo json_encode(['success' => true]);
            exit;
        }

        if ($action === 'reset_history') {

            $stmt = $pdo->prepare(
                'DELETE FROM video_watch_history WHERE user_id = ?'
            );

            $stmt->execute([$userId]);

            echo json_encode(['success' => true]);
            exit;
        }

        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'INVALID_ACTION']);
        exit;

    } catch (Throwable $e) {

        error_log('[Soundtube Explore] ' . $e->getMessage());

        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'DATABASE_ERROR']);
        exit;
    }
}

/* =========================
   FILTER EXPLORE VIDEOS
========================= */

$exploreVideos = [];

foreach ($videos as $video) {

    if (empty($video['file'])) {
        continue;
    }

    $file = (string)$video['file'];

    if (!is_file(__DIR__ . '/videos/' . $file)) {
        continue;
    }

    if (
        isset($video['category']) &&
        strtolower($video['category']) === strtolower($EXPLORE_CATEGORY)
    ) {
        continue;
    }

    if (
        isset($video['duration']) &&
        (int)$video['duration'] > (int)$SHORT_VIDEO_LIMIT
    ) {
        continue;
    }

    $exploreVideos[] = $video;
}

/* =========================
   LOAD WATCHED VIDEOS
========================= */

$watchedIds = [];

if ($isLoggedIn && !empty($currentUser['id'])) {

    try {

        $stmt = $pdo->prepare(
            'SELECT video_id
             FROM video_watch_history
             WHERE user_id = ?'
        );

        $stmt->execute([(int)$currentUser['id']]);

        $watchedIds = array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));

    } catch (Throwable $e) {

        error_log('[Soundtube Explore History] ' . $e->getMessage());
    }
}

$watchedLookup = array_fill_keys($watchedIds, true);

/* =========================
   LOAD UPLOADER PROFILES
========================= */

$uploaderProfiles = [];

if (!empty($exploreVideos)) {

    try {

        $files = [];

        foreach ($exploreVideos as $video) {
            if (!empty($video['file'])) {
                $files[] = (string)$video['file'];
            }
        }

        $files = array_values(array_unique($files));

        if (!empty($files)) {

            $placeholders = implode(',', array_fill(0, count($files), '?'));

            $sql = "
                SELECT
                    v.file,
                    v.uploader_username,
                    u.username AS account_username,
                    u.profile_image
                FROM videos v
                LEFT JOIN users u ON u.id = v.uploader_id
                WHERE v.file IN ($placeholders)
            ";

            $stmt = $pdo->prepare($sql);
            $stmt->execute($files);

            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {

                $username = trim((string)($row['account_username'] ?? ''));

                if ($username === '') {
                    $username = trim((string)($row['uploader_username'] ?? ''));
                }

                if ($username === '') {
                    $username = 'Unknown User';
                }

                $uploaderProfiles[(string)$row['file']] = [
                    'username' => $username,
                    'profile_image' => (string)($row['profile_image'] ?? '')
                ];
            }
        }

    } catch (Throwable $e) {

        error_log('[Soundtube Explore Profiles] ' . $e->getMessage());
    }
}

/* =========================
   REMOVE WATCHED VIDEOS
========================= */

$exploreVideos = array_values(array_filter(
    $exploreVideos,
    function ($video) use ($watchedLookup) {

        $id = (string)($video['id'] ?? '');

        return $id === '' || !isset($watchedLookup[$id]);
    }
));

shuffle($exploreVideos);

$theme = $_COOKIE['theme'] ?? 'dark';

?>

<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Explore</title>

<link rel="stylesheet" href="style.css">

<style>

html,
body {
    margin: 0;
    padding: 0;
    background: #000;
    height: 100%;
    overflow: hidden;
}

.explore-container {
    height: 100vh;
    overflow-y: auto;
    scroll-snap-type: y mandatory;
    scroll-behavior: smooth;
    overscroll-behavior: none;
}

.reel {
    height: 100vh;
    width: 100%;
    scroll-snap-align: start;
    scroll-snap-stop: always;
    position: relative;
    background: #000;
    display: flex;
    align-items: center;
    justify-content: center;
}

.reel-video {
    width: 100%;
    height: 100vh;
    max-width: 100%;
    max-height: 100vh;
    object-fit: contain;
    background: #000;
}

.reel-actions {
    position: absolute;
    right: 20px;
    bottom: 120px;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 14px;
    z-index: 5;
}

.reel-actions button {
    width: 56px;
    height: 56px;
    padding: 0;
    border: none;
    border-radius: 0;
    background: transparent;
    color: #fff;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: .2s ease;
    -webkit-tap-highlight-color: transparent;
}

.reel-actions button:active {
    transform: scale(.88);
}

.reel-icon {
    width: 34px;
    height: 34px;
    display: block;
}

.like-icon {
    width: 37px;
    height: 37px;
}

.like-btn[data-liked="true"] {
    color: #ff1f3d;
}

.action-count {
    color: #fff;
    font-size: 15px;
    font-weight: 500;
    line-height: 1;
    margin-top: -7px;
    margin-bottom: 3px;
    text-align: center;
    text-shadow: 0 1px 4px rgba(0,0,0,.8);
}

/* VIDEO INFORMATION */

.reel-info {
    position: absolute;
    left: 18px;
    right: 18px;
    bottom: 32px;
    max-width: calc(100% - 105px);
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 8px;
    z-index: 4;
    color: #fff;
    text-align: left;
    direction: ltr;
    text-shadow: 0 1px 5px rgba(0,0,0,.8);
}

.reel-uploader {
    display: flex;
    align-items: center;
    gap: 10px;
    max-width: 100%;
}

.reel-avatar {
    width: 42px;
    height: 42px;
    min-width: 42px;
    border-radius: 50%;
    object-fit: cover;
    background: #292929;
    border: 1px solid rgba(255,255,255,.55);
}

.reel-avatar-fallback {
    width: 42px;
    height: 42px;
    min-width: 42px;
    border-radius: 50%;
    background: #333;
    color: #fff;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 17px;
    font-weight: bold;
    border: 1px solid rgba(255,255,255,.4);
}

.reel-username {
    color: #fff;
    font-size: 15px;
    font-weight: 700;
    overflow-wrap: anywhere;
}

.reel-caption {
    color: rgba(255,255,255,.72);
    font-size: 13px;
    line-height: 1.7;
    max-width: 100%;
    overflow-wrap: anywhere;
    white-space: pre-wrap;
    padding-left: 52px;
}

/* EMPTY STATE */

.explore-empty {
    min-height: 100vh;
    width: 100%;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 14px;
    padding: 25px;
    box-sizing: border-box;
    color: #fff;
    text-align: center;
    background: #080808;
}

.explore-empty h2 {
    margin: 0;
    font-size: 22px;
}

.explore-empty p {
    margin: 0;
    color: #aaa;
    font-size: 14px;
    line-height: 1.8;
}

.explore-reset-btn {
    min-height: 46px;
    padding: 0 24px;
    border: none;
    border-radius: 24px;
    background: #fff;
    color: #111;
    font-size: 14px;
    font-weight: bold;
    cursor: pointer;
    margin-top: 8px;
}

.explore-reset-btn:disabled {
    opacity: .5;
}

/* DESKTOP */

@media (min-width: 601px) {

    .reel-video {
        width: auto;
        height: 90vh;
        max-width: 80vw;
    }

}

/* MOBILE */

@media (max-width: 600px) {

    .explore-container {
        scroll-snap-type: y mandatory;
        -webkit-overflow-scrolling: touch;
    }

    .reel,
    .reel-video {
        height: 100svh;
    }

    .reel-actions {
        right: 12px;
        bottom: 110px;
        gap: 11px;
    }

    .reel-actions button {
        width: 52px;
        height: 52px;
        background: transparent;
    }

    .reel-icon {
        width: 32px;
        height: 32px;
    }

    .like-icon {
        width: 36px;
        height: 36px;
    }

    .action-count {
        font-size: 14px;
    }

    .reel-info {
        left: 12px;
        right: 12px;
        bottom: 25px;
        max-width: calc(100% - 90px);
    }

    .reel-avatar,
    .reel-avatar-fallback {
        width: 38px;
        height: 38px;
        min-width: 38px;
    }

    .reel-username {
        font-size: 14px;
    }

    .reel-caption {
        font-size: 12px;
        padding-left: 48px;
    }
}

@media (max-width: 380px) {

    .reel-actions {
        right: 8px;
        bottom: 100px;
    }

    .reel-actions button {
        width: 49px;
        height: 49px;
    }

    .reel-icon {
        width: 30px;
        height: 30px;
    }

    .like-icon {
        width: 34px;
        height: 34px;
    }
}

/* BUTTON FOCUS FIX */

.reel-actions .like-btn,
.reel-actions .save-btn {
    outline: none !important;
    box-shadow: none !important;
    -webkit-tap-highlight-color: transparent !important;
    -webkit-appearance: none;
    appearance: none;
    background: transparent !important;
    border: none !important;
}

.reel-actions .like-btn:focus,
.reel-actions .save-btn:focus,
.reel-actions .like-btn:focus-visible,
.reel-actions .save-btn:focus-visible,
.reel-actions .like-btn:active,
.reel-actions .save-btn:active {
    outline: none !important;
    box-shadow: none !important;
}

</style>

</head>

<body class="<?php echo htmlspecialchars($theme, ENT_QUOTES, 'UTF-8'); ?>">

<div class="explore-container" id="exploreContainer">

<?php if (count($exploreVideos) === 0): ?>

    <div class="explore-empty">

        <?php if ($isLoggedIn && count($watchedIds) > 0): ?>

            <h2>You're all caught up!</h2>

            <p>
                You have watched all available videos in Explore.
                Reset Explore to watch them again.
            </p>

            <button
                type="button"
                class="explore-reset-btn"
                onclick="resetExplore()"
            >
                Reset Explore
            </button>

        <?php else: ?>

            <h2>No videos available</h2>

            <p>There are no videos to show right now.</p>

        <?php endif; ?>

    </div>

<?php else: ?>

<?php foreach ($exploreVideos as $video):

    $file = (string)$video['file'];
    $videoId = (string)($video['id'] ?? '');
    $likes = (int)($video['likes'] ?? 0);

    $isLiked = $currentUser
        ? in_array($file, $currentUser['liked_videos'] ?? [], true)
        : false;

    $isSaved = $currentUser
        ? in_array($file, $currentUser['saved_videos'] ?? [], true)
        : false;

    $profile = $uploaderProfiles[$file] ?? [];

    $username = $profile['username']
        ?? ($video['uploader'] ?? 'Unknown User');

    $profileImage = trim((string)($profile['profile_image'] ?? ''));

    $caption = trim((string)($video['caption'] ?? ''));

?>

<div
    class="reel"
    data-video-id="<?php echo htmlspecialchars($videoId, ENT_QUOTES, 'UTF-8'); ?>"
    data-video-file="<?php echo htmlspecialchars($file, ENT_QUOTES, 'UTF-8'); ?>"
>

    <video
        class="reel-video"
        playsinline
        preload="metadata"
        loop
    >
        <source
            src="videos/<?php echo rawurlencode($file); ?>"
            type="video/mp4"
        >
    </video>

    <div class="reel-info">

        <div class="reel-uploader">

            <?php if ($profileImage !== ''): ?>

                <img
                    class="reel-avatar"
                    src="<?php echo htmlspecialchars($profileImage, ENT_QUOTES, 'UTF-8'); ?>"
                    alt=""
                    onerror="this.style.display='none';this.nextElementSibling.style.display='flex';"
                >

                <div
                    class="reel-avatar-fallback"
                    style="display:none"
                >
                    <?php echo htmlspecialchars(strtoupper(substr($username, 0, 1)), ENT_QUOTES, 'UTF-8'); ?>
                </div>

            <?php else: ?>

                <div class="reel-avatar-fallback">
                    <?php echo htmlspecialchars(strtoupper(substr($username, 0, 1)), ENT_QUOTES, 'UTF-8'); ?>
                </div>

            <?php endif; ?>

            <span class="reel-username">
                @<?php echo htmlspecialchars($username, ENT_QUOTES, 'UTF-8'); ?>
            </span>

        </div>

        <?php if ($caption !== ''): ?>

            <div class="reel-caption">
                <?php echo htmlspecialchars($caption, ENT_QUOTES, 'UTF-8'); ?>
            </div>

        <?php endif; ?>

    </div>

    <div class="reel-actions">

        <!-- LIKE -->

        <button
            class="like-btn"
            data-liked="<?php echo $isLiked ? 'true' : 'false'; ?>"
            onclick="likeVideo('<?php echo htmlspecialchars($file, ENT_QUOTES, 'UTF-8'); ?>', this)"
            aria-label="Like"
        >

            <?php if ($isLiked): ?>

                <svg class="reel-icon like-icon" viewBox="0 0 24 24" fill="currentColor">
                    <path d="M12 21.2s-7.1-4.7-9.5-9C.7 9.1 2.2 5.4 6 4.7c2.2-.4 4.1.7 5.2 2.4C12.3 5.4 14.2 4.3 16.4 4.7c3.8.7 5.3 4.4 3.5 7.5-2.4 4.3-9.5 9-9.5 9Z"></path>
                </svg>

            <?php else: ?>

                <svg class="reel-icon like-icon" viewBox="0 0 24 24" fill="none">
                    <path d="M20.8 8.9c0 5-8.8 10.7-8.8 10.7S3.2 13.9 3.2 8.9C3.2 6.1 5.2 4 8 4c1.7 0 3.1.8 4 2.2C12.9 4.8 14.3 4 16 4c2.8 0 4.8 2.1 4.8 4.9Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"></path>
                </svg>

            <?php endif; ?>

        </button>

        <div class="action-count like-count">
            <?php echo $likes; ?>
        </div>

        <!-- COMMENTS -->

        <button
            class="comment-btn"
            onclick="openComments('<?php echo htmlspecialchars($file, ENT_QUOTES, 'UTF-8'); ?>')"
            aria-label="Comments"
        >

            <svg class="reel-icon" viewBox="0 0 24 24" fill="none">
                <path d="M20 11.5C20 16.2 16.2 20 11.5 20C9.8 20 8.3 19.5 7 18.7L3.5 20L4.8 16.5C4 15.2 3.5 13.7 3.5 12C3.5 7.3 7.3 3.5 12 3.5C16.2 3.5 20 7.3 20 11.5Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"></path>
            </svg>

        </button>

        <!-- SAVE -->

        <button
            class="save-btn"
            data-saved="<?php echo $isSaved ? 'true' : 'false'; ?>"
            onclick="saveVideo('<?php echo htmlspecialchars($file, ENT_QUOTES, 'UTF-8'); ?>', this)"
            aria-label="Save"
        >

            <?php if ($isSaved): ?>

                <svg class="reel-icon" viewBox="0 0 24 24" fill="currentColor">
                    <path d="M6.5 2.5h11c.8 0 1.5.7 1.5 1.5v17l-7-4.8-7 4.8V4c0-.8.7-1.5 1.5-1.5Z"></path>
                </svg>

            <?php else: ?>

                <svg class="reel-icon" viewBox="0 0 24 24" fill="none">
                    <path d="M6.5 3h11c.83 0 1.5.67 1.5 1.5V21l-7-4.8L5.5 21V4.5C5.5 3.67 5.67 3 6.5 3Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"></path>
                </svg>

            <?php endif; ?>

        </button>

    </div>

</div>

<?php endforeach; ?>

<?php endif; ?>

</div>

<script>

const VIDEO_ACTION_CSRF = <?php echo json_encode($videoActionCsrf); ?>;
const EXPLORE_LOGGED_IN = <?php echo $isLoggedIn ? 'true' : 'false'; ?>;

const reels = document.querySelectorAll('.reel');
const videos = document.querySelectorAll('.reel-video');

/* =========================
   VIDEO PLAYBACK
========================= */

const observer = new IntersectionObserver((entries) => {

    entries.forEach(entry => {

        const video = entry.target.querySelector('.reel-video');

        if (!video) return;

        if (entry.isIntersecting) {
            video.play().catch(() => {});
        } else {
            video.pause();
            video.currentTime = 0;
        }

    });

}, {
    threshold: 0.75
});

reels.forEach(reel => observer.observe(reel));

videos.forEach(video => {

    video.addEventListener('click', () => {

        if (video.paused) {
            video.play().catch(() => {});
        } else {
            video.pause();
        }

    });

});

/* =========================
   WATCH HISTORY
   Mark as watched at 80%
========================= */

const watchedOnPage = new Set();

async function markVideoWatched(reel) {

    if (!EXPLORE_LOGGED_IN || !reel) return;

    const videoId = reel.dataset.videoId;
    const file = reel.dataset.videoFile;

    if (!videoId || !file || watchedOnPage.has(videoId)) return;

    watchedOnPage.add(videoId);

    const body = new URLSearchParams({
        explore_action: 'mark_watched',
        video_id: videoId,
        file: file,
        csrf_token: VIDEO_ACTION_CSRF
    });

    try {

        const response = await fetch('explore.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded'
            },
            body: body
        });

        const result = await response.json();

        if (!response.ok || !result.success) {
            watchedOnPage.delete(videoId);
            console.error('Could not save watch history:', result);
        }

    } catch (error) {

        watchedOnPage.delete(videoId);
        console.error(error);
    }
}

reels.forEach(reel => {

    const video = reel.querySelector('.reel-video');

    if (!video) return;

    let marked = false;

    video.addEventListener('timeupdate', () => {

        if (marked || !video.duration || !isFinite(video.duration)) return;

        if (video.currentTime / video.duration >= 0.8) {
            marked = true;
            markVideoWatched(reel);
        }

    });

    video.addEventListener('ended', () => {
        if (!marked) {
            marked = true;
            markVideoWatched(reel);
        }
    });

});

/* =========================
   RESET EXPLORE
========================= */

async function resetExplore() {

    const button = document.querySelector('.explore-reset-btn');

    if (button) {
        button.disabled = true;
        button.textContent = 'Resetting...';
    }

    try {

        const response = await fetch('explore.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded'
            },
            body: new URLSearchParams({
                explore_action: 'reset_history',
                csrf_token: VIDEO_ACTION_CSRF
            })
        });

        const result = await response.json();

        if (!response.ok || !result.success) {
            throw new Error(result.message || 'Reset failed');
        }

        window.location.reload();

    } catch (error) {

        console.error(error);
        alert('Could not reset Explore. Please try again.');

        if (button) {
            button.disabled = false;
            button.textContent = 'Reset Explore';
        }
    }
}

/* =========================
   LIKE
========================= */

async function likeVideo(file, button) {

    if (button.dataset.busy === 'true') return;

    button.dataset.busy = 'true';

    try {

        const response = await fetch('like.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded'
            },
            body: new URLSearchParams({
                file: file,
                csrf_token: VIDEO_ACTION_CSRF
            })
        });

        const data = (await response.text()).trim();

        if (!response.ok || !/^\d+$/.test(data)) {
            throw new Error(data || 'Like request failed');
        }

        const count = button.parentElement.querySelector('.like-count');

        if (count) {
            count.textContent = data;
        }

        if (button.dataset.liked === 'true') {

            button.dataset.liked = 'false';

            button.innerHTML = `
                <svg class="reel-icon like-icon" viewBox="0 0 24 24" fill="none">
                    <path d="M20.8 8.9c0 5-8.8 10.7-8.8 10.7S3.2 13.9 3.2 8.9C3.2 6.1 5.2 4 8 4c1.7 0 3.1.8 4 2.2C12.9 4.8 14.3 4 16 4c2.8 0 4.8 2.1 4.8 4.9Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"></path>
                </svg>
            `;

        } else {

            button.dataset.liked = 'true';

            button.innerHTML = `
                <svg class="reel-icon like-icon" viewBox="0 0 24 24" fill="currentColor">
                    <path d="M12 21.2s-7.1-4.7-9.5-9C.7 9.1 2.2 5.4 6 4.7c2.2-.4 4.1.7 5.2 2.4C12.3 5.4 14.2 4.3 16.4 4.7c3.8.7 5.3 4.4 3.5 7.5-2.4 4.3-9.5 9-9.5 9Z"></path>
                </svg>
            `;
        }

    } catch (error) {

        console.error(error);
        alert('Could not update like.');

    } finally {

        button.dataset.busy = 'false';
    }
}

/* =========================
   SAVE
========================= */

async function saveVideo(file, button) {

    if (button.dataset.busy === 'true') return;

    button.dataset.busy = 'true';

    try {

        const response = await fetch('save.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded'
            },
            body: new URLSearchParams({
                file: file,
                csrf_token: VIDEO_ACTION_CSRF
            })
        });

        const data = (await response.text()).trim();

        if (!response.ok || (data !== 'SAVED' && data !== 'REMOVED')) {
            throw new Error(data || 'Save request failed');
        }

        if (data === 'REMOVED') {

            button.dataset.saved = 'false';

            button.innerHTML = `
                <svg class="reel-icon" viewBox="0 0 24 24" fill="none">
                    <path d="M6.5 3h11c.83 0 1.5.67 1.5 1.5V21l-7-4.8L5.5 21V4.5C5.5 3.67 5.67 3 6.5 3Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"></path>
                </svg>
            `;

        } else {

            button.dataset.saved = 'true';

            button.innerHTML = `
                <svg class="reel-icon" viewBox="0 0 24 24" fill="currentColor">
                    <path d="M6.5 2.5h11c.8 0 1.5.7 1.5 1.5v17l-7-4.8-7 4.8V4c0-.8.7-1.5 1.5-1.5Z"></path>
                </svg>
            `;
        }

    } catch (error) {

        console.error(error);
        alert('Could not update saved videos.');

    } finally {

        button.dataset.busy = 'false';
    }
}

/* =========================
   COMMENTS
========================= */

function openComments(file) {
    window.location.href = 'comments.php?id=' + encodeURIComponent(file);
}

/* =========================
   NEXT VIDEO
========================= */

videos.forEach((video, index) => {

    video.addEventListener('ended', () => {

        const next = reels[index + 1];

        if (next) {
            next.scrollIntoView({
                behavior: 'smooth'
            });
        }

    });

});

/* =========================
   MOBILE CLICK FIX
========================= */

document.addEventListener('touchend', function(event) {

    const element = event.target.closest('a, button, [role="button"]');

    if (element) {
        setTimeout(function() {
            if (document.activeElement === element) {
                element.blur();
            }
        }, 0);
    }

}, { passive: true });

document.addEventListener('click', function(event) {

    const element = event.target.closest('a, button, [role="button"]');

    if (element) {
        setTimeout(function() {
            if (document.activeElement === element) {
                element.blur();
            }
        }, 0);
    }

});

</script>

</body>
</html>
