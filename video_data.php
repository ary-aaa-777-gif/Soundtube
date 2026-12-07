
<?php

/*
|--------------------------------------------------------------------------
| SoundTube - Video Data Loader
|--------------------------------------------------------------------------
| Loads videos, categories, likes and saves from MySQL.
| No JSON file storage is used in this file.
|--------------------------------------------------------------------------
*/

// Ensure database connection exists
if (!isset($pdo) || !($pdo instanceof PDO)) {
    require_once __DIR__ . '/db.php';
}

// Initialize data
$videos = [];
$categories = [];
$videoDbError = false;

/*
|--------------------------------------------------------------------------
| LOAD VIDEOS AND CATEGORIES
|--------------------------------------------------------------------------
*/

try {

    // Load videos from MySQL
    $sql = "
        SELECT
            id,
            file,
            original_name,
            caption,
            thumbnail,
            category_name,
            subcategory_name,
            duration,
            likes_count,
            views_count,
            uploader_username,
            date_label
        FROM videos
        ORDER BY
            COALESCE(published_at, created_at) DESC,
            created_at DESC
    ";

    $stmt = $pdo->query($sql);

    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {

        $videos[] = [
            'id'          => (string)$row['id'],
            'file'        => (string)$row['file'],
            'name'        => (string)$row['original_name'],
            'caption'     => (string)$row['caption'],
            'thumbnail'   => (string)$row['thumbnail'],
            'category'    => (string)$row['category_name'],
            'subcategory' => (string)$row['subcategory_name'],
            'duration'    => (int)$row['duration'],
            'likes'       => (int)$row['likes_count'],
            'views'       => (int)$row['views_count'],
            'uploader'    => (string)($row['uploader_username'] ?? ''),
            'date'        => (string)$row['date_label']
        ];
    }

    // Load categories from MySQL
    $stmt = $pdo->query("
        SELECT
            id,
            name,
            parent_id,
            cover_path,
            sort_order
        FROM categories
        ORDER BY sort_order ASC, id ASC
    ");

    $categoryRows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Build category tree
    $buildTree = function ($parentId = null) use (&$buildTree, $categoryRows) {

        $tree = [];

        foreach ($categoryRows as $row) {

            $rowParentId = $row['parent_id'] === null
                ? null
                : (int)$row['parent_id'];

            if ($rowParentId !== $parentId) {
                continue;
            }

            $name = trim((string)$row['name']);

            if ($name === '') {
                continue;
            }

            // Do not display Uncategorized as a category card
            if (
                $parentId === null &&
                strtolower($name) === 'uncategorized'
            ) {
                continue;
            }

            $categoryId = (int)$row['id'];

            $tree[$name] = [
                'cover' => (string)$row['cover_path'],
                'children' => $buildTree($categoryId)
            ];
        }

        return $tree;
    };

    $categories = $buildTree(null);

} catch (Throwable $e) {

    $videoDbError = true;

    $videos = [];
    $categories = [];

    error_log('[Soundtube Video DB] ' . $e->getMessage());
}

/*
|--------------------------------------------------------------------------
| LOAD USER VIDEO LIKES AND SAVES
|--------------------------------------------------------------------------
| The existing page structure expects:
| $currentUser['liked_videos']
| $currentUser['saved_videos']
|--------------------------------------------------------------------------
*/

if (
    isset($currentUser) &&
    is_array($currentUser) &&
    !empty($currentUser['id'])
) {

    try {

        $userId = (int)$currentUser['id'];

        $videoFiles = [];
        $videoIds = [];

        foreach ($videos as $video) {

            if (empty($video['file'])) {
                continue;
            }

            $file = (string)$video['file'];

            $videoFiles[$file] = $file;

            if (!empty($video['id'])) {
                $videoIds[(string)$video['id']] = $file;
            }
        }

        $liked = [];
        $saved = [];

        // Load liked videos
        $stmt = $pdo->prepare("
            SELECT video_ref, video_id
            FROM user_video_likes
            WHERE user_id = ?
        ");

        $stmt->execute([$userId]);

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {

            $videoId = (string)($row['video_id'] ?? '');
            $videoRef = (string)($row['video_ref'] ?? '');

            $file = $videoIds[$videoId]
                ?? $videoFiles[$videoRef]
                ?? null;

            if ($file !== null) {
                $liked[] = $file;
            }
        }

        // Load saved videos
        $stmt = $pdo->prepare("
            SELECT video_ref, video_id
            FROM user_video_saves
            WHERE user_id = ?
        ");

        $stmt->execute([$userId]);

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {

            $videoId = (string)($row['video_id'] ?? '');
            $videoRef = (string)($row['video_ref'] ?? '');

            $file = $videoIds[$videoId]
                ?? $videoFiles[$videoRef]
                ?? null;

            if ($file !== null) {
                $saved[] = $file;
            }
        }

        // Preserve the existing page data structure
        $currentUser['liked_videos'] = array_values(
            array_unique($liked)
        );

        $currentUser['saved_videos'] = array_values(
            array_unique($saved)
        );

    } catch (Throwable $e) {

        error_log('[Soundtube Video Relations] ' . $e->getMessage());

    }
}

/*
|--------------------------------------------------------------------------
| VIDEO ACTION SECURITY TOKEN
|--------------------------------------------------------------------------
*/

$videoActionCsrf = '';

if (
    isset($currentUser) &&
    is_array($currentUser) &&
    !empty($currentUser['id'])
) {

    if (empty($_SESSION['csrf_video_actions'])) {
        $_SESSION['csrf_video_actions'] = bin2hex(random_bytes(32));
    }

    $videoActionCsrf = $_SESSION['csrf_video_actions'];
}
