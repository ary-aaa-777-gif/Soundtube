
<?php
require_once __DIR__ . "/auth.php";

if (!$isLoggedIn || ($currentUser["role"] ?? "") !== "admin") {
    http_response_code(403);
    exit("Access Denied");
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    header("Allow: POST");
    exit("Method not allowed.");
}

$token = (string)($_POST["csrf_token"] ?? "");
$sessionToken = (string)($_SESSION["csrf_settings"] ?? "");

if (
    $token === "" ||
    $sessionToken === "" ||
    !hash_equals($sessionToken, $token)
) {
    header("Location: settings.php?status=csrf");
    exit;
}

$file = trim((string)($_POST["file"] ?? ""));

if (
    $file === "" ||
    basename(str_replace("\\", "/", $file)) !== $file ||
    strpos($file, "..") !== false
) {
    header("Location: settings.php?video_status=not_found");
    exit;
}

try {
    $find = $pdo->prepare(
        "SELECT id, file, thumbnail
         FROM videos
         WHERE file = ?
         LIMIT 1"
    );

    $find->execute([$file]);

    $video = $find->fetch(PDO::FETCH_ASSOC);

    if (!$video) {
        header("Location: settings.php?video_status=not_found");
        exit;
    }

    $videoId = (string)$video["id"];
    $videoFile = (string)$video["file"];
    $thumbnail = (string)($video["thumbnail"] ?? "");

    $pdo->beginTransaction();

    /*
     * Remove comments associated with this video.
     */
    $deleteComments = $pdo->prepare(
        "DELETE FROM comments
         WHERE video_id = ?
            OR video_ref = ?
            OR video_file = ?
            OR video_ref = ?"
    );

    $deleteComments->execute([
        $videoId,
        $videoId,
        $videoFile,
        $videoFile
    ]);

    /*
     * Remove user likes.
     */
    $deleteLikes = $pdo->prepare(
        "DELETE FROM user_video_likes
         WHERE video_id = ?
            OR video_ref = ?
            OR video_ref = ?"
    );

    $deleteLikes->execute([
        $videoId,
        $videoId,
        $videoFile
    ]);

    /*
     * Remove user saves.
     */
    $deleteSaves = $pdo->prepare(
        "DELETE FROM user_video_saves
         WHERE video_id = ?
            OR video_ref = ?
            OR video_ref = ?"
    );

    $deleteSaves->execute([
        $videoId,
        $videoId,
        $videoFile
    ]);

    /*
     * Remove watch history.
     */
    $deleteHistory = $pdo->prepare(
        "DELETE FROM video_watch_history
         WHERE video_id = ?
            OR video_file = ?"
    );

    $deleteHistory->execute([
        $videoId,
        $videoFile
    ]);

    /*
     * Remove the video database record.
     */
    $deleteVideo = $pdo->prepare(
        "DELETE FROM videos
         WHERE id = ?
         LIMIT 1"
    );

    $deleteVideo->execute([$videoId]);

    $pdo->commit();

    /*
     * Remove media files only after the database
     * transaction has completed successfully.
     */
    $partial = false;

    $safeVideoFile = basename(
        str_replace("\\", "/", $videoFile)
    );

    if ($safeVideoFile !== "") {
        $videoPath = __DIR__
            . DIRECTORY_SEPARATOR
            . "videos"
            . DIRECTORY_SEPARATOR
            . $safeVideoFile;

        if (
            is_file($videoPath) &&
            !@unlink($videoPath) &&
            is_file($videoPath)
        ) {
            $partial = true;
        }
    }

    $safeThumbnail = basename(
        str_replace("\\", "/", $thumbnail)
    );

    if (
        $safeThumbnail !== "" &&
        $safeThumbnail !== "." &&
        $safeThumbnail !== ".."
    ) {
        $thumbnailPath = __DIR__
            . DIRECTORY_SEPARATOR
            . "thumbnails"
            . DIRECTORY_SEPARATOR
            . $safeThumbnail;

        if (
            is_file($thumbnailPath) &&
            !@unlink($thumbnailPath) &&
            is_file($thumbnailPath)
        ) {
            $partial = true;
        }
    }

    header(
        "Location: settings.php?video_status=" .
        ($partial ? "partial" : "deleted")
    );

    exit;

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log("[SoundTube Delete Video] " . $e->getMessage());

    http_response_code(500);
    exit("Could not delete video. Please check the server log.");
}
