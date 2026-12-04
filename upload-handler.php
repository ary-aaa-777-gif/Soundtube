
<?php

require "auth.php";
require "config.php";

/* =====================================
   AUTHENTICATION
===================================== */

if (!$isLoggedIn) {
    header("Location: login.php");
    exit;
}

/* =====================================
   THEME
===================================== */

$theme = $_COOKIE["theme"] ?? "dark";

$allowedThemes = [
    "dark",
    "red",
    "blue",
    "purple",
    "light"
];

if (!in_array($theme, $allowedThemes, true)) {
    $theme = "dark";
}

/* =====================================
   RESULT PAGE
===================================== */

function renderVideoUploadResult($title, $message, $theme, $type = "info")
{
    $title = htmlspecialchars($title, ENT_QUOTES, "UTF-8");
    $message = htmlspecialchars($message, ENT_QUOTES, "UTF-8");
    $theme = htmlspecialchars($theme, ENT_QUOTES, "UTF-8");

    echo '<!DOCTYPE html>
    <html lang="en" dir="ltr">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>' . $title . '</title>
        <link rel="stylesheet" href="style.css?v=3">

        <style>
            .result-page {
                width: 100%;
                max-width: 560px;
                margin: 35px auto;
                padding: 0 14px;
            }

            .result-card {
                padding: 30px 24px;
                text-align: center;
                background: var(--card);
                border: 1px solid var(--border);
                border-radius: 23px;
            }

            .result-icon {
                width: 75px;
                height: 75px;
                margin: 0 auto 20px;
                display: flex;
                align-items: center;
                justify-content: center;
                border-radius: 23px;
                background: var(--card2);
                font-size: 35px;
            }

            .result-card h2 {
                color: var(--text);
                font-size: 23px;
                margin: 0 0 12px;
            }

            .result-card p {
                color: var(--muted);
                line-height: 1.9;
                font-size: 14px;
                overflow-wrap: anywhere;
            }

            .result-actions {
                display: flex;
                flex-direction: column;
                gap: 12px;
                margin-top: 25px;
            }

            .result-link {
                display: flex;
                align-items: center;
                justify-content: center;
                min-height: 52px;
                border-radius: 14px;
                background: var(--accent);
                color: white;
                text-decoration: none;
                font-weight: bold;
            }

            .result-link.secondary {
                background: var(--card2);
                color: var(--text);
                border: 1px solid var(--border);
            }

            .result-card.success .result-icon {
                color: #22c55e;
            }

            .result-card.error .result-icon {
                color: #ef4444;
            }
        </style>
    </head>

    <body class="' . $theme . '">
        <div class="container">
            <main class="result-page">
                <section class="result-card ' . $type . '">

                    <div class="result-icon">' .
                        ($type === "success" ? "✓" : ($type === "error" ? "!" : "🎬")) .
                    '</div>

                    <h2>' . $title . '</h2>

                    <p>' . $message . '</p>

                    <div class="result-actions">

                        <a class="result-link" href="panel.php">
                            Back to Panel
                        </a>

                        <a class="result-link secondary" href="index.php">
                            Back to Library
                        </a>

                    </div>

                </section>
            </main>
        </div>
    </body>
    </html>';

    exit;
}

/* =====================================
   SHELL ARGUMENT
===================================== */

function videoShellArgument($value)
{
    if (DIRECTORY_SEPARATOR === "\\") {
        return '"' . str_replace('"', '""', $value) . '"';
    }

    return escapeshellarg($value);
}

/* =====================================
   FIND FFMPEG / FFPROBE
===================================== */

function findMediaTool($tool)
{
    $filename = $tool . ".exe";

    $path = "E:\\Misc\\ffmpeg\\ffmpeg-8.1.2-essentials_build\\bin\\" . $filename;

    if (is_file($path)) {
        return $path;
    }

    return $tool;
}
/* =====================================
   GENERATE VIDEO THUMBNAIL
===================================== */

function generateVideoThumbnail($videoPath, $thumbPath)
{
    if (!function_exists("shell_exec")) {

        error_log(
            "Thumbnail error: shell_exec is disabled."
        );

        return false;
    }

    if (!is_file($videoPath)) {
        return false;
    }

    $ffmpeg = findMediaTool("ffmpeg");

    if (is_file($ffmpeg)) {
        $ffmpegCommand = videoShellArgument($ffmpeg);
    } else {
        $ffmpegCommand = "ffmpeg";
    }

    $videoArgument = videoShellArgument($videoPath);
    $thumbArgument = videoShellArgument($thumbPath);

    /*
       First attempt:
       Extract at 1 second to avoid a black opening frame.
    */

    $command = $ffmpegCommand .
        ' -hide_banner -loglevel error -y' .
        ' -ss 1' .
        ' -i ' . $videoArgument .
        ' -map 0:v:0' .
        ' -frames:v 1' .
        ' -q:v 3' .
        ' ' . $thumbArgument .
        ' 2>&1';

    $output = @shell_exec($command);

    clearstatcache(true, $thumbPath);

    if (
        is_file($thumbPath) &&
        filesize($thumbPath) > 0
    ) {
        return true;
    }

    /*
       Second attempt:
       Extract the first available frame.
    */

    if (is_file($thumbPath)) {
        @unlink($thumbPath);
    }

    $command = $ffmpegCommand .
        ' -hide_banner -loglevel error -y' .
        ' -i ' . $videoArgument .
        ' -map 0:v:0' .
        ' -frames:v 1' .
        ' -q:v 3' .
        ' ' . $thumbArgument .
        ' 2>&1';

    $output = @shell_exec($command);

    clearstatcache(true, $thumbPath);

    if (
        is_file($thumbPath) &&
        filesize($thumbPath) > 0
    ) {
        return true;
    }

    error_log(
        "Thumbnail generation failed: " . (string)$output
    );

    if (is_file($thumbPath)) {
        @unlink($thumbPath);
    }

    return false;
}

/* =====================================
   GET VIDEO DURATION
===================================== */

function getVideoDuration($videoPath)
{
    if (!function_exists("shell_exec")) {
        return 0;
    }

    $ffprobe = findMediaTool("ffprobe");

    if (is_file($ffprobe)) {
        $ffprobeCommand = videoShellArgument($ffprobe);
    } else {
        $ffprobeCommand = "ffprobe";
    }

    $videoArgument = videoShellArgument($videoPath);

    $command = $ffprobeCommand .
        ' -v error' .
        ' -show_entries format=duration' .
        ' -of default=noprint_wrappers=1:nokey=1 ' .
        $videoArgument .
        ' 2>&1';

    $output = @shell_exec($command);

    $duration = floatval(trim((string)$output));

    if (!is_finite($duration) || $duration < 0) {
        return 0;
    }

    return (int)round($duration);
}

/* =====================================
   REQUEST VALIDATION
===================================== */

if ($_SERVER["REQUEST_METHOD"] !== "POST") {

    renderVideoUploadResult(
        "Invalid Request",
        "Please submit the upload form first.",
        $theme,
        "error"
    );

}

if (
    !isset($_FILES["video"]) ||
    !isset($_FILES["video"]["error"])
) {

    renderVideoUploadResult(
        "No Video Selected",
        "Please select a video file and try again.",
        $theme,
        "error"
    );

}

$uploadError = $_FILES["video"]["error"];

if ($uploadError !== UPLOAD_ERR_OK) {

    $uploadErrors = [

        UPLOAD_ERR_INI_SIZE =>
            "The video is larger than the server upload limit.",

        UPLOAD_ERR_FORM_SIZE =>
            "The selected video is too large.",

        UPLOAD_ERR_PARTIAL =>
            "The video upload was interrupted.",

        UPLOAD_ERR_NO_FILE =>
            "Please select a video file.",

        UPLOAD_ERR_NO_TMP_DIR =>
            "The server temporary upload directory is missing.",

        UPLOAD_ERR_CANT_WRITE =>
            "The server could not write the uploaded file.",

        UPLOAD_ERR_EXTENSION =>
            "A server extension stopped the upload."

    ];

    $errorMessage = $uploadErrors[$uploadError]
        ?? "An unknown upload error occurred.";

    renderVideoUploadResult(
        "Upload Error",
        $errorMessage,
        $theme,
        "error"
    );

}

/* =====================================
   VALIDATE FILE
===================================== */

$originalName = basename(
    str_replace("\\", "/", $_FILES["video"]["name"])
);

$extension = strtolower(
    pathinfo($originalName, PATHINFO_EXTENSION)
);

$allowedExtensions = [

    "mp4",
    "m4v",
    "mov",
    "webm",
    "mkv",
    "avi",
    "wmv",
    "flv",
    "mpeg",
    "mpg",
    "3gp",
    "ogv"

];

if (!in_array($extension, $allowedExtensions, true)) {

    renderVideoUploadResult(
        "Unsupported File",
        "Please select a supported video format.",
        $theme,
        "error"
    );

}

if (
    !is_uploaded_file($_FILES["video"]["tmp_name"])
) {

    renderVideoUploadResult(
        "Invalid Upload",
        "The uploaded file could not be verified.",
        $theme,
        "error"
    );

}

/* =====================================
   DIRECTORIES
===================================== */

$videoFolder = __DIR__ . DIRECTORY_SEPARATOR . "videos";
$thumbFolder = __DIR__ . DIRECTORY_SEPARATOR . "thumbnails";

$pendingPath = __DIR__ . DIRECTORY_SEPARATOR . "pending.json";

if (
    !is_dir($videoFolder) &&
    !@mkdir($videoFolder, 0775, true)
) {

    renderVideoUploadResult(
        "Storage Error",
        "The video storage folder could not be created.",
        $theme,
        "error"
    );

}

if (
    !is_dir($thumbFolder) &&
    !@mkdir($thumbFolder, 0775, true)
) {

    renderVideoUploadResult(
        "Storage Error",
        "The thumbnail storage folder could not be created.",
        $theme,
        "error"
    );

}

if (
    !is_writable($videoFolder) ||
    !is_writable($thumbFolder)
) {

    renderVideoUploadResult(
        "Permission Error",
        "The server does not have permission to save videos or thumbnails.",
        $theme,
        "error"
    );

}

/* =====================================
   UNIQUE FILE NAMES
===================================== */

$uniqueName = substr(
    md5(uniqid((string)mt_rand(), true)),
    0,
    14
);

$newName =
    "video_" .
    date("Ymd_His") .
    "_" .
    $uniqueName .
    "." .
    $extension;

$videoID = uniqid("vid_");

$thumbName =
    pathinfo($newName, PATHINFO_FILENAME) . ".jpg";

$videoPath =
    $videoFolder .
    DIRECTORY_SEPARATOR .
    $newName;

$thumbPath =
    $thumbFolder .
    DIRECTORY_SEPARATOR .
    $thumbName;

/* =====================================
   MOVE UPLOADED VIDEO
===================================== */

if (!move_uploaded_file(
    $_FILES["video"]["tmp_name"],
    $videoPath
)) {

    renderVideoUploadResult(
        "Upload Failed",
        "The server could not save your video file.",
        $theme,
        "error"
    );

}

/* =====================================
   THUMBNAIL GENERATION
===================================== */

$thumbnailCreated = generateVideoThumbnail(
    $videoPath,
    $thumbPath
);

if (!$thumbnailCreated) {
    $thumbName = "";
}

/* =====================================
   VIDEO DURATION
===================================== */

$duration = getVideoDuration($videoPath);

/* =====================================
   FORM INFORMATION
===================================== */

/*
   IMPORTANT:
   The upload form sends the caption field.
   It must be saved here and passed on
   during admin approval.
*/

$caption = trim($_POST["caption"] ?? "");

$category = trim($_POST["category"] ?? "");

$subcategory = trim($_POST["subcategory"] ?? "");

if ($category === "") {
    $category = "Uncategorized";
}

if ($subcategory === "") {
    $subcategory = "General";
}

/* =====================================
   READ PENDING JSON
===================================== */

$pending = [];

if (file_exists($pendingPath)) {

    $pendingContent = @file_get_contents($pendingPath);

    if ($pendingContent === false) {

        @unlink($videoPath);

        if ($thumbnailCreated) {
            @unlink($thumbPath);
        }

        renderVideoUploadResult(
            "Storage Error",
            "The pending uploads file could not be read.",
            $theme,
            "error"
        );

    }

    if (trim($pendingContent) !== "") {

        $decodedPending = json_decode(
            $pendingContent,
            true
        );

        if (!is_array($decodedPending)) {

            @unlink($videoPath);

            if ($thumbnailCreated) {
                @unlink($thumbPath);
            }

            renderVideoUploadResult(
                "Data Error",
                "The pending uploads file contains invalid data. It was not overwritten.",
                $theme,
                "error"
            );

        }

        $pending = $decodedPending;

    }

}

/* =====================================
   ADD VIDEO TO PENDING
===================================== */

$pending[] = [

    "id" => $videoID,

    "file" => $newName,

    "name" => $originalName,

    "caption" => $caption,

    "thumbnail" => $thumbName,

    "category" => $category,

    "subcategory" => $subcategory,

    "duration" => $duration,

    "uploader" => $currentUser["username"] ?? "Unknown",

    "date" => date("d M Y")

];

/* =====================================
   SAVE PENDING JSON
===================================== */

$jsonData = json_encode(
    $pending,
    JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
);

if ($jsonData === false) {

    @unlink($videoPath);

    if ($thumbnailCreated) {
        @unlink($thumbPath);
    }

    renderVideoUploadResult(
        "Data Error",
        "The video information could not be converted to JSON.",
        $theme,
        "error"
    );

}

$saved = @file_put_contents(
    $pendingPath,
    $jsonData,
    LOCK_EX
);

if ($saved === false) {

    @unlink($videoPath);

    if ($thumbnailCreated) {
        @unlink($thumbPath);
    }

    renderVideoUploadResult(
        "Save Failed",
        "The video was uploaded, but its information could not be saved.",
        $theme,
        "error"
    );

}

/* =====================================
   SUCCESS
===================================== */

if ($thumbnailCreated) {

    $successMessage =
        "Your video has been uploaded successfully and is waiting for admin approval.";

} else {

    $successMessage =
        "Your video has been uploaded and is waiting for admin approval, but its thumbnail could not be generated. Please check the FFmpeg installation and server error log.";

}

renderVideoUploadResult(
    "Upload Pending",
    $successMessage,
    $theme,
    "success"
);

?>
