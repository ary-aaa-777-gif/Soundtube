
<?php
require_once __DIR__ . "/auth.php";
require_once __DIR__ . "/getid3/getid3.php";

if (!$isLoggedIn) {
    header("Location: login.php");
    exit;
}

/* -------------------- Theme -------------------- */

$theme = $_COOKIE["theme"] ?? "dark";
$allowedThemes = ["dark", "red", "blue", "purple", "light"];

if (!in_array($theme, $allowedThemes, true)) {
    $theme = "dark";
}

/* -------------------- CSRF -------------------- */

if (empty($_SESSION["csrf_upload_music"])) {
    $_SESSION["csrf_upload_music"] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION["csrf_upload_music"];

$message = "";
$messageType = "success";
$titleValue = "";
$artistValue = "";

/* -------------------- Helpers -------------------- */

function musicUploadMessage($text, $type = "error") {
    global $message, $messageType;
    $message = $text;
    $messageType = $type;
}

function musicUploadEscape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function extractMusicCover($filePath, $coverDirectory, $uniqueName) {

    $getID3 = new getID3();

    $info = @$getID3->analyze($filePath);

    $pictures = [];

    if (!empty($info["comments"]["picture"])) {
        $pictures = $info["comments"]["picture"];
    }

    if (empty($pictures) && !empty($info["id3v2"]["APIC"])) {
        $pictures = $info["id3v2"]["APIC"];
    }

    if (!is_array($pictures)) {
        return "";
    }

    if (isset($pictures["data"])) {
        $pictures = [$pictures];
    }

    $extensions = [
        "image/jpeg" => "jpg",
        "image/png"  => "png",
        "image/gif"  => "gif",
        "image/webp" => "webp"
    ];

    foreach ($pictures as $picture) {

        if (!is_array($picture)) {
            continue;
        }

        $data = $picture["data"] ?? null;

        if (!is_string($data) || $data === "") {
            continue;
        }

        $imageInfo = @getimagesizefromstring($data);

        if (!is_array($imageInfo)) {
            continue;
        }

        $mime = strtolower($imageInfo["mime"] ?? "");

        if (!isset($extensions[$mime])) {
            continue;
        }

        $name = "cover_" . $uniqueName . "." . $extensions[$mime];

        $path = $coverDirectory . $name;

        if (@file_put_contents($path, $data, LOCK_EX) !== false) {
            return $name;
        }
    }

    return "";
}

function createDefaultMusicCover($directory, $uniqueName, $title, $artist) {

    $name = "cover_" . $uniqueName . ".svg";
    $path = $directory . $name;

    $safeTitle = htmlspecialchars(
        $title,
        ENT_QUOTES | ENT_XML1,
        "UTF-8"
    );

    $safeArtist = htmlspecialchars(
        $artist,
        ENT_QUOTES | ENT_XML1,
        "UTF-8"
    );

    $svg = '<?xml version="1.0" encoding="UTF-8"?>
<svg xmlns="http://www.w3.org/2000/svg" width="600" height="600" viewBox="0 0 600 600">
<defs>
<linearGradient id="bg" x1="0" y1="0" x2="1" y2="1">
<stop offset="0%" stop-color="#292929"/>
<stop offset="100%" stop-color="#111111"/>
</linearGradient>
</defs>
<rect width="600" height="600" fill="url(#bg)"/>
<circle cx="300" cy="220" r="95" fill="#e50914" opacity=".13"/>
<circle cx="300" cy="220" r="65" fill="none" stroke="#e50914" stroke-width="5"/>
<circle cx="300" cy="220" r="13" fill="#e50914"/>
<text x="300" y="365" text-anchor="middle" fill="#ffffff" font-size="29" font-family="Arial" font-weight="bold">MUSIC</text>
<text x="300" y="420" text-anchor="middle" fill="#eeeeee" font-size="22" font-family="Arial">' . $safeTitle . '</text>
<text x="300" y="465" text-anchor="middle" fill="#999999" font-size="18" font-family="Arial">' . $safeArtist . '</text>
</svg>';

    if (@file_put_contents($path, $svg, LOCK_EX) !== false) {
        return $name;
    }

    return "";
}

/* -------------------- Upload Processing -------------------- */

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $title = trim($_POST["title"] ?? "");
    $artist = trim($_POST["artist"] ?? "");

    $titleValue = $title;
    $artistValue = $artist;

    $submittedToken = $_POST["csrf_token"] ?? "";

    if (
        !is_string($submittedToken) ||
        !hash_equals($csrfToken, $submittedToken)
    ) {

        musicUploadMessage(
            "Your session expired. Please refresh the page and try again."
        );

    } elseif ($title === "" || $artist === "") {

        musicUploadMessage(
            "Please enter the song title and artist name."
        );

    } elseif (
        mb_strlen($title, "UTF-8") > 200 ||
        mb_strlen($artist, "UTF-8") > 150
    ) {

        musicUploadMessage(
            "The title or artist name is too long."
        );

    } elseif (
        !isset($_FILES["music"]) ||
        !is_array($_FILES["music"])
    ) {

        musicUploadMessage("Please select a music file.");

    } elseif (
        (int)$_FILES["music"]["error"] !== UPLOAD_ERR_OK
    ) {

        $errors = [
            UPLOAD_ERR_INI_SIZE => "The file is larger than the server upload limit.",
            UPLOAD_ERR_FORM_SIZE => "The selected file is too large.",
            UPLOAD_ERR_PARTIAL => "The file was only partially uploaded.",
            UPLOAD_ERR_NO_FILE => "Please select a music file.",
            UPLOAD_ERR_NO_TMP_DIR => "Temporary upload folder is missing.",
            UPLOAD_ERR_CANT_WRITE => "The server could not save the uploaded file.",
            UPLOAD_ERR_EXTENSION => "A server extension stopped the upload."
        ];

        musicUploadMessage(
            $errors[(int)$_FILES["music"]["error"]] ??
            "An upload error occurred."
        );

    } else {

        $originalName = basename((string)$_FILES["music"]["name"]);

        $temporaryPath = $_FILES["music"]["tmp_name"];

        $extension = strtolower(
            pathinfo($originalName, PATHINFO_EXTENSION)
        );

        $extension = preg_replace(
            "/[^a-z0-9]/",
            "",
            $extension
        );

        $allowedExtensions = [
            "mp3",
            "m4a",
            "aac",
            "ogg",
            "oga",
            "opus",
            "wav",
            "flac",
            "wma",
            "aiff",
            "aif",
            "webm"
        ];

        if (
            !is_uploaded_file($temporaryPath) ||
            !in_array($extension, $allowedExtensions, true) ||
            !is_file($temporaryPath) ||
            filesize($temporaryPath) <= 0
        ) {

            musicUploadMessage(
                "Please select a supported audio file."
            );

        } else {

            $uniqueName = bin2hex(random_bytes(16));

            $musicName = "music_" .
                date("Ymd_His") . "_" .
                $uniqueName . "." .
                $extension;

            $musicDirectory = __DIR__ . "/music/";
            $coverDirectory = __DIR__ . "/music-covers/";

            if (!is_dir($musicDirectory)) {
                @mkdir($musicDirectory, 0755, true);
            }

            if (!is_dir($coverDirectory)) {
                @mkdir($coverDirectory, 0755, true);
            }

            if (
                !is_dir($musicDirectory) ||
                !is_writable($musicDirectory)
            ) {

                musicUploadMessage(
                    "The music storage folder is missing or not writable."
                );

            } elseif (
                !is_dir($coverDirectory) ||
                !is_writable($coverDirectory)
            ) {

                musicUploadMessage(
                    "The music cover folder is missing or not writable."
                );

            } else {

                $musicAbsolutePath = $musicDirectory . $musicName;

                $coverName = "";

                $coverAbsolutePath = "";

                $uploadedSuccessfully = false;

                if (!move_uploaded_file(
                    $temporaryPath,
                    $musicAbsolutePath
                )) {

                    musicUploadMessage(
                        "The music file could not be uploaded."
                    );

                } else {

                    try {

                        /*
                         * Extract embedded cover.
                         */

                        try {

                            $coverName = extractMusicCover(
                                $musicAbsolutePath,
                                $coverDirectory,
                                $uniqueName
                            );

                        } catch (Throwable $exception) {

                            error_log(
                                "Soundtube cover extraction: " .
                                $exception->getMessage()
                            );

                            $coverName = "";
                        }

                        /*
                         * Create fallback cover if necessary.
                         */

                        if ($coverName === "") {

                            $coverName = createDefaultMusicCover(
                                $coverDirectory,
                                $uniqueName,
                                $title,
                                $artist
                            );
                        }

                        if ($coverName !== "") {
                            $coverAbsolutePath =
                                $coverDirectory . $coverName;
                        }

                        /*
                         * Check uploader.
                         */

                        $uploaderId = isset($currentUser["id"])
                            ? (int)$currentUser["id"]
                            : null;

                        $uploaderUsername = trim(
                            (string)($currentUser["username"] ?? "")
                        );

                        if ($uploaderUsername === "") {
                            throw new RuntimeException(
                                "Uploader information is unavailable."
                            );
                        }

                        /*
                         * Store complete relative paths.
                         */

                        $musicDatabasePath = "music/" . $musicName;

                        $coverDatabasePath = $coverName !== ""
                            ? "music-covers/" . $coverName
                            : "";

                        /*
                         * Insert into MySQL.
                         */

                        if (!isset($pdo) || !($pdo instanceof PDO)) {
                            throw new RuntimeException(
                                "Database connection is unavailable."
                            );
                        }

                        $musicId = bin2hex(random_bytes(16));

                        $statement = $pdo->prepare("
                            INSERT INTO music_tracks
                            (
                                id,
                                file,
                                title,
                                artist,
                                cover_path,
                                uploader_id,
                                uploader_username,
                                likes_count,
                                date_label,
                                created_at
                            )
                            VALUES
                            (
                                :id,
                                :file,
                                :title,
                                :artist,
                                :cover_path,
                                :uploader_id,
                                :uploader_username,
                                0,
                                :date_label,
                                CURRENT_TIMESTAMP
                            )
                        ");

                        $statement->execute([
                            ":id" => $musicId,
                            ":file" => $musicDatabasePath,
                            ":title" => $title,
                            ":artist" => $artist,
                            ":cover_path" => $coverDatabasePath,
                            ":uploader_id" => $uploaderId,
                            ":uploader_username" => $uploaderUsername,
                            ":date_label" => date("Y-m-d")
                        ]);

                        $uploadedSuccessfully = true;

                        musicUploadMessage(
                            "Music uploaded successfully!",
                            "success"
                        );

                        $titleValue = "";
                        $artistValue = "";

                        /*
                         * Renew CSRF token.
                         */

                        $_SESSION["csrf_upload_music"] =
                            bin2hex(random_bytes(32));

                        $csrfToken =
                            $_SESSION["csrf_upload_music"];

                    } catch (Throwable $exception) {

                        error_log(
                            "Soundtube music upload failed: " .
                            $exception->getMessage()
                        );

                        /*
                         * Remove incomplete upload.
                         */

                        if (is_file($musicAbsolutePath)) {
                            @unlink($musicAbsolutePath);
                        }

                        if (
                            $coverAbsolutePath !== "" &&
                            is_file($coverAbsolutePath)
                        ) {
                            @unlink($coverAbsolutePath);
                        }

                        musicUploadMessage(
                            "Could not save music information. Please try again."
                        );
                    }
                }
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en" dir="ltr">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Upload Music</title>

<link rel="stylesheet" href="style.css?v=3">

<style>

.upload-page {
    width:100%;
    max-width:680px;
    margin:15px auto 30px;
    padding:0 14px;
    box-sizing:border-box;
}

.upload-header {
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:12px;
    margin-bottom:22px;
}

.upload-header h2 {
    margin:0;
    font-size:23px;
    color:var(--text);
}

.upload-back {
    display:inline-flex;
    align-items:center;
    justify-content:center;
    min-height:42px;
    padding:0 17px;
    border-radius:13px;
    background:var(--card2);
    color:var(--text);
    text-decoration:none;
    font-size:13px;
    transition:.2s ease;
}

.upload-back:hover {
    background:var(--accent);
    color:white;
}

.upload-card {
    padding:27px;
    border-radius:23px;
    background:var(--card);
    border:1px solid var(--border);
    box-shadow:0 14px 40px rgba(0,0,0,.16);
}

.upload-title {
    margin:0 0 9px;
    color:var(--text);
    font-size:23px;
}

.upload-description {
    color:var(--muted);
    font-size:13px;
    line-height:1.8;
    margin:0 0 24px;
}

.upload-message {
    padding:14px 16px;
    margin-bottom:20px;
    border-radius:13px;
    font-size:13px;
    line-height:1.7;
}

.upload-message.success {
    background:rgba(34,197,94,.12);
    border:1px solid rgba(34,197,94,.3);
    color:#4ade80;
}

.upload-message.error {
    background:rgba(239,68,68,.12);
    border:1px solid rgba(239,68,68,.3);
    color:#f87171;
}

.drop-zone {
    position:relative;
    display:flex;
    flex-direction:column;
    align-items:center;
    justify-content:center;
    min-height:195px;
    padding:23px 15px;
    border:2px dashed var(--border);
    border-radius:20px;
    background:var(--card2);
    color:var(--text);
    text-align:center;
    cursor:pointer;
    transition:.2s ease;
    overflow:hidden;
}

.drop-zone:hover,
.drop-zone.dragging {
    border-color:var(--accent);
    box-shadow:inset 0 0 0 999px rgba(255,255,255,.025);
}

.drop-icon {
    width:62px;
    height:62px;
    display:flex;
    align-items:center;
    justify-content:center;
    border-radius:19px;
    background:rgba(229,9,20,.12);
    color:var(--accent);
    font-size:30px;
    margin-bottom:14px;
}

.drop-zone strong {
    font-size:16px;
    margin-bottom:8px;
}

.drop-zone small {
    color:var(--muted);
    font-size:12px;
    line-height:1.8;
}

.drop-zone input {
    position:absolute;
    inset:0;
    width:100%;
    height:100%;
    opacity:0;
    cursor:pointer;
}

.preview-box {
    display:none;
    margin-top:17px;
    padding:15px;
    border-radius:18px;
    background:var(--card2);
    border:1px solid var(--border);
}

.audio-preview-header {
    display:flex;
    align-items:center;
    gap:13px;
    margin-bottom:15px;
}

.audio-art {
    width:58px;
    height:58px;
    min-width:58px;
    display:flex;
    align-items:center;
    justify-content:center;
    border-radius:15px;
    background:rgba(229,9,20,.13);
    color:var(--accent);
    font-size:27px;
}

.preview-info {
    min-width:0;
    flex:1;
}

.preview-caption {
    color:var(--text);
    font-size:15px;
    font-weight:bold;
    overflow-wrap:anywhere;
}

.preview-artist {
    margin-top:6px;
    color:var(--muted);
    font-size:12px;
    overflow-wrap:anywhere;
}

.preview-details {
    margin-top:7px;
    color:var(--muted);
    font-size:11px;
    overflow-wrap:anywhere;
}

.preview-box audio {
    display:block;
    width:100%;
    height:45px;
    margin-top:8px;
}

.form-group {
    margin-top:23px;
}

.form-group label {
    display:block;
    margin-bottom:9px;
    color:var(--text);
    font-size:14px;
    font-weight:bold;
}

.upload-input {
    display:block;
    width:100%;
    height:52px;
    padding:0 15px;
    box-sizing:border-box;
    border:1px solid var(--border);
    border-radius:13px;
    outline:none;
    background:var(--card2);
    color:var(--text);
    font-family:Arial,Helvetica,sans-serif;
    font-size:15px;
    transition:.2s;
}

.upload-input::placeholder {
    color:var(--muted);
    opacity:.8;
}

.upload-input:focus {
    border-color:var(--accent);
}

.upload-submit {
    width:100%;
    min-height:56px;
    margin-top:27px;
    padding:0 18px;
    border:0;
    border-radius:15px;
    background:var(--accent);
    color:white;
    font-size:16px;
    font-weight:bold;
    cursor:pointer;
    transition:.2s;
}

.upload-submit:hover {
    filter:brightness(1.12);
}

.upload-submit:disabled {
    opacity:.65;
    cursor:wait;
}

.upload-note {
    margin:14px 0 0;
    color:var(--muted);
    font-size:12px;
    text-align:center;
    line-height:1.8;
}

@media(max-width:600px) {

    .upload-page {
        margin-top:5px;
        padding:0 10px;
    }

    .upload-header {
        margin-bottom:17px;
    }

    .upload-header h2 {
        font-size:20px;
    }

    .upload-card {
        padding:19px 15px;
        border-radius:20px;
    }

    .upload-title {
        font-size:21px;
    }

    .drop-zone {
        min-height:180px;
        padding:20px 10px;
    }

    .drop-zone strong {
        font-size:15px;
    }

    .upload-input {
        height:53px;
        font-size:16px;
    }

    .upload-submit {
        min-height:58px;
        font-size:16px;
    }

    .preview-box {
        padding:12px;
    }

    .audio-art {
        width:50px;
        height:50px;
        min-width:50px;
    }
}

@media(prefers-reduced-motion:reduce) {
    .drop-zone,
    .upload-input,
    .upload-submit,
    .upload-back {
        transition:none;
    }
}

</style>

</head>

<body class="<?php echo musicUploadEscape($theme); ?>">

<div class="container">

<main class="upload-page">

<header class="upload-header">

<h2>Upload Music</h2>

<a class="upload-back" href="panel.php">← Back</a>

</header>

<section class="upload-card">

<h2 class="upload-title">Upload New Music</h2>

<p class="upload-description">
Choose your music file, add its title and artist, and preview it before uploading.
</p>

<?php if ($message !== ""): ?>

<div class="upload-message <?php echo musicUploadEscape($messageType); ?>">
<?php echo musicUploadEscape($message); ?>
</div>

<?php endif; ?>

<form method="post" enctype="multipart/form-data" id="uploadForm">

<input
    type="hidden"
    name="csrf_token"
    value="<?php echo musicUploadEscape($csrfToken); ?>"
>

<label class="drop-zone" id="dropZone">

<div class="drop-icon">♫</div>

<strong>Choose a Music File</strong>

<small>
Click to browse or drag and drop your audio file here
</small>

<input
    type="file"
    name="music"
    id="musicInput"
    accept=".mp3,.m4a,.aac,.ogg,.oga,.opus,.wav,.flac,.wma,.aiff,.aif,.webm,audio/*"
    required
>

</label>

<div class="preview-box" id="previewBox">

<div class="audio-preview-header">

<div class="audio-art">♫</div>

<div class="preview-info">

<div class="preview-caption" id="previewCaption">
Song title
</div>

<div class="preview-artist" id="previewArtist">
Artist name
</div>

<div class="preview-details" id="previewDetails"></div>

</div>

</div>

<audio id="audioPreview" controls preload="metadata"></audio>

</div>

<div class="form-group">

<label for="title">Song Title</label>

<input
    class="upload-input"
    type="text"
    name="title"
    id="title"
    maxlength="200"
    placeholder="Enter song title..."
    value="<?php echo musicUploadEscape($titleValue); ?>"
    required
>

</div>

<div class="form-group">

<label for="artist">Artist Name</label>

<input
    class="upload-input"
    type="text"
    name="artist"
    id="artist"
    maxlength="150"
    placeholder="Enter artist name..."
    value="<?php echo musicUploadEscape($artistValue); ?>"
    required
>

</div>

<button class="upload-submit" id="uploadButton" type="submit">
♫ Upload Music
</button>

<p class="upload-note">
Your music cover will be extracted automatically when available.
</p>

</form>

</section>

</main>

</div>

<script>

const musicInput = document.getElementById("musicInput");
const dropZone = document.getElementById("dropZone");
const previewBox = document.getElementById("previewBox");
const audioPreview = document.getElementById("audioPreview");

const titleInput = document.getElementById("title");
const artistInput = document.getElementById("artist");

const previewCaption = document.getElementById("previewCaption");
const previewArtist = document.getElementById("previewArtist");
const previewDetails = document.getElementById("previewDetails");

const uploadForm = document.getElementById("uploadForm");
const uploadButton = document.getElementById("uploadButton");

let currentAudioURL = null;

const allowedExtensions = [
    "mp3","m4a","aac","ogg","oga","opus",
    "wav","flac","wma","aiff","aif","webm"
];

function formatSize(bytes) {

    if (bytes < 1024 * 1024) {
        return (bytes / 1024).toFixed(1) + " KB";
    }

    return (bytes / (1024 * 1024)).toFixed(2) + " MB";
}

function formatDuration(seconds) {

    if (!Number.isFinite(seconds)) {
        return "";
    }

    const minutes = Math.floor(seconds / 60);

    const remainingSeconds = Math.floor(seconds % 60);

    return minutes + ":" +
        String(remainingSeconds).padStart(2, "0");
}

function updatePreviewText() {

    previewCaption.textContent =
        titleInput.value.trim() || "Song title";

    previewArtist.textContent =
        artistInput.value.trim() || "Artist name";
}

function showMusic(file) {

    if (!file) return;

    const extension = file.name
        .split(".")
        .pop()
        .toLowerCase();

    if (!allowedExtensions.includes(extension)) {

        alert("Please select a supported audio file.");

        musicInput.value = "";

        return;
    }

    if (currentAudioURL) {

        URL.revokeObjectURL(currentAudioURL);

        currentAudioURL = null;
    }

    audioPreview.pause();

    audioPreview.removeAttribute("src");

    audioPreview.load();

    currentAudioURL = URL.createObjectURL(file);

    audioPreview.src = currentAudioURL;

    previewDetails.textContent =
        file.name + " • " + formatSize(file.size);

    previewBox.style.display = "block";

    updatePreviewText();

    audioPreview.onloadedmetadata = function() {

        previewDetails.textContent =
            file.name +
            " • " + formatSize(file.size) +
            " • " + formatDuration(audioPreview.duration);

    };

    audioPreview.onerror = function() {

        previewDetails.textContent =
            file.name + " • Preview unavailable in this browser";

    };
}

musicInput.addEventListener("change", function() {

    showMusic(this.files[0]);

});

titleInput.addEventListener("input", updatePreviewText);

artistInput.addEventListener("input", updatePreviewText);

["dragenter", "dragover"].forEach(function(name) {

    dropZone.addEventListener(name, function(event) {

        event.preventDefault();

        dropZone.classList.add("dragging");

    });

});

["dragleave", "drop"].forEach(function(name) {

    dropZone.addEventListener(name, function(event) {

        event.preventDefault();

        dropZone.classList.remove("dragging");

    });

});

dropZone.addEventListener("drop", function(event) {

    const files = event.dataTransfer.files;

    if (!files.length) return;

    try {

        const transfer = new DataTransfer();

        transfer.items.add(files[0]);

        musicInput.files = transfer.files;

        showMusic(files[0]);

    } catch(error) {

        alert("Unable to select this file. Please use the file picker.");

    }

});

uploadForm.addEventListener("submit", function(event) {

    if (!musicInput.files.length) {

        event.preventDefault();

        alert("Please select a music file.");

        return;
    }

    if (!uploadForm.checkValidity()) {
        return;
    }

    uploadButton.disabled = true;

    uploadButton.textContent = "Uploading...";

});

window.addEventListener("beforeunload", function() {

    if (currentAudioURL) {
        URL.revokeObjectURL(currentAudioURL);
    }

});

document.addEventListener("touchend", function(event) {

    const element = event.target.closest("a, button");

    if (element) {

        setTimeout(function() {

            if (document.activeElement === element) {
                element.blur();
            }

        }, 0);

    }

}, {passive:true});

document.addEventListener("click", function(event) {

    const element = event.target.closest("a, button");

    if (element) {

        setTimeout(function() {

            if (document.activeElement === element) {
                element.blur();
            }

        }, 0);

    }

});

</script>
<?php include __DIR__ . "/panel-player.php"; ?>
</body>
</html>
