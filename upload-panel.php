
<?php

require "auth.php";
require "config.php";

if (!$isLoggedIn) {
    header("Location: login.php");
    exit;
}

/* =========================
   THEME
========================= */

$theme = $_COOKIE["theme"] ?? "dark";

$allowedThemes = ["dark", "red", "blue", "purple", "light"];

if (!in_array($theme, $allowedThemes, true)) {
    $theme = "dark";
}

/* =========================
   RESULT PAGE
========================= */

function showUploadResult($title, $message, $theme, $success = false) {

    $title = htmlspecialchars($title, ENT_QUOTES, "UTF-8");
    $message = htmlspecialchars($message, ENT_QUOTES, "UTF-8");
    $theme = htmlspecialchars($theme, ENT_QUOTES, "UTF-8");

    $icon = $success ? "✓" : "!";

    echo "
    <!DOCTYPE html>
    <html lang='en' dir='ltr'>
    <head>
        <meta charset='UTF-8'>
        <meta name='viewport' content='width=device-width, initial-scale=1.0'>
        <title>$title</title>
        <link rel='stylesheet' href='style.css'>

        <style>
            .result-page {
                width: 100%;
                max-width: 650px;
                margin: 20px auto 35px;
                padding: 0 14px;
                box-sizing: border-box;
            }

            .result-card {
                width: 100%;
                padding: 35px 25px;
                box-sizing: border-box;
                background: var(--card);
                border: 1px solid var(--border);
                border-radius: 25px;
                text-align: center;
                box-shadow: 0 15px 40px rgba(0,0,0,.17);
            }

            .result-icon {
                width: 82px;
                height: 82px;
                margin: 0 auto 23px;
                display: flex;
                align-items: center;
                justify-content: center;
                border-radius: 50%;
                background: " . ($success ? "rgba(34,197,94,.13)" : "rgba(239,68,68,.13)") . ";
                color: " . ($success ? "#22c55e" : "#ef4444") . ";
                font-size: 42px;
                font-weight: bold;
            }

            .result-card h1 {
                color: var(--text);
                font-size: 27px;
                margin: 0 0 15px;
            }

            .result-card p {
                color: var(--muted);
                font-size: 15px;
                line-height: 1.9;
                margin: 0;
                overflow-wrap: anywhere;
            }

            .result-actions {
                display: flex;
                flex-direction: column;
                gap: 12px;
                margin-top: 28px;
            }

            .result-actions a {
                min-height: 54px;
                display: flex;
                align-items: center;
                justify-content: center;
                padding: 0 15px;
                border-radius: 14px;
                background: var(--accent);
                color: white;
                text-decoration: none;
                font-size: 15px;
                font-weight: bold;
            }

            .result-actions a.secondary {
                background: var(--card2);
                color: var(--text);
                border: 1px solid var(--border);
            }

            @media(max-width:600px) {
                .result-page {
                    margin-top: 10px;
                    padding: 0 10px;
                }

                .result-card {
                    padding: 30px 18px;
                    border-radius: 21px;
                }

                .result-card h1 {
                    font-size: 24px;
                }

                .result-card p {
                    font-size: 14px;
                }

                .result-icon {
                    width: 75px;
                    height: 75px;
                    font-size: 37px;
                }

                .result-actions a {
                    min-height: 58px;
                    font-size: 16px;
                }
            }
        </style>
    </head>

    <body class='$theme'>

        <div class='container'>

            <main class='result-page'>

                <section class='result-card'>

                    <div class='result-icon'>$icon</div>

                    <h1>$title</h1>

                    <p>$message</p>

                    <div class='result-actions'>
                        <a href='index.php'>Back to Library</a>
                        <a class='secondary' href='panel.php'>Back to Panel</a>
                    </div>

                </section>

            </main>

            

        </div>

    </body>
    </html>
    ";

    exit;
}

/* =========================
   REQUEST VALIDATION
========================= */

if ($_SERVER["REQUEST_METHOD"] !== "POST") {

    showUploadResult(
        "Invalid Request",
        "Please submit the upload form first.",
        $theme
    );

}

if (
    !isset($_FILES["video"]) ||
    $_FILES["video"]["error"] !== UPLOAD_ERR_OK
) {

    $error = $_FILES["video"]["error"] ?? UPLOAD_ERR_NO_FILE;

    $errorMessage = "Please select a video and try again.";

    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        $errorMessage = "The selected video is too large.";
    } elseif ($error === UPLOAD_ERR_PARTIAL) {
        $errorMessage = "The video was only partially uploaded. Please try again.";
    } elseif ($error === UPLOAD_ERR_NO_FILE) {
        $errorMessage = "No video was selected.";
    }

    showUploadResult(
        "Upload Failed",
        $errorMessage,
        $theme
    );

}

/* =========================
   FILE INFORMATION
========================= */

$videoFolder = "videos/";
$thumbFolder = "thumbnails/";
$pendingFile = "pending.json";

if (!is_dir($videoFolder)) {
    mkdir($videoFolder, 0777, true);
}

if (!is_dir($thumbFolder)) {
    mkdir($thumbFolder, 0777, true);
}

$originalName = basename($_FILES["video"]["name"]);

$extension = strtolower(
    pathinfo($originalName, PATHINFO_EXTENSION)
);

$extension = preg_replace("/[^a-z0-9]/", "", $extension);

if ($extension === "") {

    showUploadResult(
        "Invalid Video",
        "The selected file does not have a valid extension.",
        $theme
    );

}

$newName = uniqid("video_", true) . "." . $extension;

$videoID = uniqid("vid_", true);

$videoPath = $videoFolder . $newName;

/* =========================
   OPTIONAL FORM FIELDS
========================= */

$caption = trim($_POST["caption"] ?? "");
$category = trim($_POST["category"] ?? "");
$subcategory = trim($_POST["subcategory"] ?? "");

/* Limit caption length */

if (function_exists("mb_substr")) {
    $caption = mb_substr($caption, 0, 200, "UTF-8");
} else {
    $caption = substr($caption, 0, 200);
}

/* A subcategory cannot exist without a category */

if ($category === "") {
    $subcategory = "";
}

/* =========================
   MOVE VIDEO
========================= */

if (!move_uploaded_file($_FILES["video"]["tmp_name"], $videoPath)) {

    showUploadResult(
        "Upload Failed",
        "The server could not save your video. Please try again.",
        $theme
    );

}

/* =========================
   GENERATE THUMBNAIL
========================= */

$thumbName = pathinfo($newName, PATHINFO_FILENAME) . ".jpg";

$thumbPath = $thumbFolder . $thumbName;

if (function_exists("shell_exec")) {

    $videoArgument = escapeshellarg($videoPath);
    $thumbArgument = escapeshellarg($thumbPath);

    @shell_exec(
        "ffmpeg -y -ss 1 -i $videoArgument -frames:v 1 $thumbArgument 2>&1"
    );

}

/* =========================
   GET VIDEO DURATION
========================= */

$duration = 0;

if (function_exists("shell_exec")) {

    $videoArgument = escapeshellarg($videoPath);

    $durationOutput = @shell_exec(
        "ffprobe -v error -show_entries format=duration -of default=noprint_wrappers=1:nokey=1 $videoArgument 2>&1"
    );

    if (is_numeric(trim((string)$durationOutput))) {
        $duration = round((float)$durationOutput);
    }

}

/* =========================
   PENDING VIDEO DATA
========================= */

$newVideo = [

    "id" => $videoID,

    "file" => $newName,

    "name" => $originalName,

    "original_name" => $originalName,

    "caption" => $caption,

    "thumbnail" => $thumbName,

    "category" => $category,

    "subcategory" => $subcategory,

    "duration" => $duration,

    "uploader" => $currentUser["username"] ?? "Unknown",

    "date" => date("d M Y")

];

/* =========================
   SAVE TO PENDING JSON
   WITH FILE LOCKING
========================= */

$handle = fopen($pendingFile, "c+");

if (!$handle) {

    @unlink($videoPath);

    if (file_exists($thumbPath)) {
        @unlink($thumbPath);
    }

    showUploadResult(
        "Upload Failed",
        "The server could not access the pending video list.",
        $theme
    );

}

if (!flock($handle, LOCK_EX)) {

    fclose($handle);

    @unlink($videoPath);

    if (file_exists($thumbPath)) {
        @unlink($thumbPath);
    }

    showUploadResult(
        "Upload Failed",
        "The server could not lock the pending video list.",
        $theme
    );

}

$existingData = stream_get_contents($handle);

$pending = json_decode($existingData, true);

if (!is_array($pending)) {
    $pending = [];
}

$pending[] = $newVideo;

$jsonData = json_encode(
    $pending,
    JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
);

$saveSuccess = false;

if ($jsonData !== false) {

    rewind($handle);

    if (ftruncate($handle, 0)) {

        $written = fwrite($handle, $jsonData);

        if ($written !== false) {
            fflush($handle);
            $saveSuccess = true;
        }

    }

}

flock($handle, LOCK_UN);

fclose($handle);

if (!$saveSuccess) {

    @unlink($videoPath);

    if (file_exists($thumbPath)) {
        @unlink($thumbPath);
    }

    showUploadResult(
        "Upload Failed",
        "The video could not be added to the pending list. Please try again.",
        $theme
    );

}

/* =========================
   SUCCESS
========================= */

showUploadResult(
    "Upload Pending",
    "Your video has been successfully uploaded and added to the review queue. It will appear in the library after admin approval.",
    $theme,
    true
);

?>
