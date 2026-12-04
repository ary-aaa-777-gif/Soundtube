
<?php

require "auth.php";
require_once "getid3/getid3.php";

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
   UPLOAD PROCESS
========================= */

$message = "";
$messageType = "success";

$titleValue = "";
$artistValue = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $title = trim($_POST["title"] ?? "");
    $artist = trim($_POST["artist"] ?? "");

    $titleValue = $title;
    $artistValue = $artist;

    if ($title === "" || $artist === "") {

        $message = "Please enter the song title and artist name.";
        $messageType = "error";

    } elseif (!isset($_FILES["music"])) {

        $message = "Please select a music file.";
        $messageType = "error";

    } elseif ($_FILES["music"]["error"] !== UPLOAD_ERR_OK) {

        $errors = [
            UPLOAD_ERR_INI_SIZE => "The file is larger than the server upload limit.",
            UPLOAD_ERR_FORM_SIZE => "The selected file is too large.",
            UPLOAD_ERR_PARTIAL => "The file was only partially uploaded.",
            UPLOAD_ERR_NO_FILE => "Please select a music file.",
            UPLOAD_ERR_NO_TMP_DIR => "Temporary upload folder is missing.",
            UPLOAD_ERR_CANT_WRITE => "The server could not save the uploaded file.",
            UPLOAD_ERR_EXTENSION => "A server extension stopped the upload."
        ];

        $errorCode = $_FILES["music"]["error"];

        $message = $errors[$errorCode] ?? "An upload error occurred.";
        $messageType = "error";

    } else {

        $originalName = basename($_FILES["music"]["name"]);

        $extension = strtolower(
            pathinfo($originalName, PATHINFO_EXTENSION)
        );

        $extension = preg_replace("/[^a-z0-9]/", "", $extension);

        $uniqueName = substr(
            md5(uniqid((string)mt_rand(), true)),
            0,
            12
        );

        $musicName = "music_" . date("Ymd_His") . "_" . $uniqueName;

        if ($extension !== "") {
            $musicName .= "." . $extension;
        }

        $musicDirectory = "music/";
        $coverDirectory = "music-covers/";

        if (!is_dir($musicDirectory)) {
            @mkdir($musicDirectory, 0755, true);
        }

        if (!is_dir($coverDirectory)) {
            @mkdir($coverDirectory, 0755, true);
        }

        if (!is_dir($musicDirectory) || !is_dir($coverDirectory)) {

            $message = "The music storage folders could not be created.";
            $messageType = "error";

        } else {

            $musicPath = $musicDirectory . $musicName;

            if (move_uploaded_file(
                $_FILES["music"]["tmp_name"],
                $musicPath
            )) {

                /* =========================
                   EXTRACT MP3 COVER
                ========================= */

                $coverName = "";

                $getID3 = new getID3();

                $fileInfo = $getID3->analyze($musicPath);

                if (
                    isset($fileInfo["comments"]["picture"][0]["data"])
                ) {

                    $pictureData =
                        $fileInfo["comments"]["picture"][0]["data"];

                    $mime =
                        $fileInfo["comments"]["picture"][0]["image_mime"] ?? "";

                    $extensions = [
                        "image/jpeg" => "jpg",
                        "image/jpg" => "jpg",
                        "image/png" => "png",
                        "image/gif" => "gif",
                        "image/webp" => "webp"
                    ];

                    $coverExtension = $extensions[$mime] ?? "png";

                    $coverName = "cover_" . $uniqueName . "." . $coverExtension;

                    $savedCover = file_put_contents(
                        $coverDirectory . $coverName,
                        $pictureData
                    );

                    if ($savedCover === false) {
                        $coverName = "";
                    }

                }

                /* =========================
                   DEFAULT COVER GENERATOR
                ========================= */

                if ($coverName === "" && function_exists("imagecreatetruecolor")) {

                    $coverName = "cover_" . $uniqueName . ".png";

                    $image = imagecreatetruecolor(600, 600);

                    $background = imagecolorallocate($image, 21, 21, 21);
                    $white = imagecolorallocate($image, 240, 240, 240);
                    $red = imagecolorallocate($image, 229, 9, 20);
                    $muted = imagecolorallocate($image, 150, 150, 150);

                    imagefill($image, 0, 0, $background);

                    /* Music symbol */

                    imagestring(
                        $image,
                        5,
                        285,
                        170,
                        "MUSIC",
                        $red
                    );

                    imagestring(
                        $image,
                        5,
                        250,
                        270,
                        substr($title, 0, 25),
                        $white
                    );

                    imagestring(
                        $image,
                        4,
                        250,
                        320,
                        substr($artist, 0, 25),
                        $muted
                    );

                    imagepng(
                        $image,
                        $coverDirectory . $coverName
                    );

                    imagedestroy($image);

                }

                /* =========================
                   SAVE MUSIC DATA
                ========================= */

                $musicFile = "music.json";

                $musics = [];

                if (file_exists($musicFile)) {

                    $musics = json_decode(
                        file_get_contents($musicFile),
                        true
                    );

                }

                if (!is_array($musics)) {
                    $musics = [];
                }

                $musics[] = [

                    "id" => uniqid(),

                    "title" => $title,

                    "artist" => $artist,

                    "file" => $musicName,

                    "cover" => $coverName,

                    "uploader" => $currentUser["username"],

                    "likes" => 0,

                    "saves" => 0

                ];

                $jsonSaved = file_put_contents(
                    $musicFile,
                    json_encode(
                        $musics,
                        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
                    ),
                    LOCK_EX
                );

                if ($jsonSaved !== false) {

                    $message = "Music uploaded successfully!";
                    $messageType = "success";

                    $titleValue = "";
                    $artistValue = "";

                } else {

                    @unlink($musicPath);

                    if ($coverName !== "") {
                        @unlink($coverDirectory . $coverName);
                    }

                    $message = "Could not save music information.";
                    $messageType = "error";

                }

            } else {

                $message = "The music file could not be uploaded.";
                $messageType = "error";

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

/* =========================
   UPLOAD PAGE
========================= */

.upload-page {
    width: 100%;
    max-width: 680px;
    margin: 15px auto 30px;
    padding: 0 14px;
    box-sizing: border-box;
}

.upload-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 22px;
}

.upload-header h2 {
    margin: 0;
    font-size: 23px;
    color: var(--text);
}

.upload-back {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 42px;
    padding: 0 17px;
    border-radius: 13px;
    background: var(--card2);
    color: var(--text);
    text-decoration: none;
    font-size: 13px;
    transition: .2s ease;
}

.upload-back:hover {
    background: var(--accent);
    color: white;
}

.upload-card {
    padding: 27px;
    border-radius: 23px;
    background: var(--card);
    border: 1px solid var(--border);
    box-shadow: 0 14px 40px rgba(0,0,0,.16);
}

.upload-title {
    margin: 0 0 9px;
    color: var(--text);
    font-size: 23px;
}

.upload-description {
    color: var(--muted);
    font-size: 13px;
    line-height: 1.8;
    margin: 0 0 24px;
}

/* =========================
   MESSAGE
========================= */

.upload-message {
    padding: 14px 16px;
    margin-bottom: 20px;
    border-radius: 13px;
    font-size: 13px;
    line-height: 1.7;
}

.upload-message.success {
    background: rgba(34,197,94,.12);
    border: 1px solid rgba(34,197,94,.3);
    color: #4ade80;
}

.upload-message.error {
    background: rgba(239,68,68,.12);
    border: 1px solid rgba(239,68,68,.3);
    color: #f87171;
}

/* =========================
   MUSIC FILE SELECTOR
========================= */

.drop-zone {
    position: relative;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    min-height: 195px;
    padding: 23px 15px;
    border: 2px dashed var(--border);
    border-radius: 20px;
    background: var(--card2);
    color: var(--text);
    text-align: center;
    cursor: pointer;
    transition: .2s ease;
    overflow: hidden;
}

.drop-zone:hover,
.drop-zone.dragging {
    border-color: var(--accent);
    background: var(--card2);
    box-shadow: inset 0 0 0 999px rgba(255,255,255,.025);
}

.drop-icon {
    width: 62px;
    height: 62px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 19px;
    background: rgba(229,9,20,.12);
    color: var(--accent);
    font-size: 30px;
    margin-bottom: 14px;
}

.drop-zone strong {
    font-size: 16px;
    margin-bottom: 8px;
}

.drop-zone small {
    color: var(--muted);
    font-size: 12px;
    line-height: 1.8;
}

.drop-zone input {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    opacity: 0;
    cursor: pointer;
}

/* =========================
   AUDIO PREVIEW
========================= */

.preview-box {
    display: none;
    margin-top: 17px;
    padding: 15px;
    border-radius: 18px;
    background: var(--card2);
    border: 1px solid var(--border);
}

.audio-preview-header {
    display: flex;
    align-items: center;
    gap: 13px;
    margin-bottom: 15px;
}

.audio-art {
    width: 58px;
    height: 58px;
    min-width: 58px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 15px;
    background: rgba(229,9,20,.13);
    color: var(--accent);
    font-size: 27px;
}

.preview-info {
    min-width: 0;
    flex: 1;
}

.preview-caption {
    color: var(--text);
    font-size: 15px;
    font-weight: bold;
    overflow-wrap: anywhere;
}

.preview-artist {
    margin-top: 6px;
    color: var(--muted);
    font-size: 12px;
    overflow-wrap: anywhere;
}

.preview-details {
    margin-top: 7px;
    color: var(--muted);
    font-size: 11px;
    overflow-wrap: anywhere;
}

.preview-box audio {
    display: block;
    width: 100%;
    height: 45px;
    margin-top: 8px;
}

/* =========================
   FORM
========================= */

.form-group {
    margin-top: 23px;
}

.form-group label {
    display: block;
    margin-bottom: 9px;
    color: var(--text);
    font-size: 14px;
    font-weight: bold;
}

.optional {
    margin-left: 5px;
    color: var(--muted);
    font-size: 11px;
    font-weight: normal;
}

.upload-input {
    display: block;
    width: 100%;
    height: 52px;
    padding: 0 15px;
    box-sizing: border-box;
    border: 1px solid var(--border);
    border-radius: 13px;
    outline: none;
    background: var(--card2);
    color: var(--text);
    font-family: Arial, Helvetica, sans-serif;
    font-size: 15px;
    transition: .2s;
}

.upload-input::placeholder {
    color: var(--muted);
    opacity: .8;
}

.upload-input:focus {
    border-color: var(--accent);
}

/* =========================
   UPLOAD BUTTON
========================= */

.upload-submit {
    width: 100%;
    min-height: 56px;
    margin-top: 27px;
    padding: 0 18px;
    border: none;
    border-radius: 15px;
    background: var(--accent);
    color: white;
    font-size: 16px;
    font-weight: bold;
    cursor: pointer;
    transition: .2s;
}

.upload-submit:hover {
    filter: brightness(1.12);
}

.upload-submit:disabled {
    opacity: .65;
    cursor: wait;
}

.upload-note {
    margin: 14px 0 0;
    color: var(--muted);
    font-size: 12px;
    text-align: center;
    line-height: 1.8;
}

/* =========================
   MOBILE
========================= */

@media(max-width:600px) {

    .upload-page {
        margin-top: 5px;
        padding: 0 10px;
    }

    .upload-header {
        margin-bottom: 17px;
    }

    .upload-header h2 {
        font-size: 20px;
    }

    .upload-card {
        padding: 19px 15px;
        border-radius: 20px;
    }

    .upload-title {
        font-size: 21px;
    }

    .drop-zone {
        min-height: 180px;
        padding: 20px 10px;
    }

    .drop-zone strong {
        font-size: 15px;
    }

    .upload-input {
        height: 53px;
        font-size: 16px;
    }

    .upload-submit {
        min-height: 58px;
        font-size: 16px;
    }

    .preview-box {
        padding: 12px;
    }

    .audio-art {
        width: 50px;
        height: 50px;
        min-width: 50px;
    }

}

@media(prefers-reduced-motion: reduce) {

    .drop-zone,
    .upload-input,
    .upload-submit,
    .upload-back {
        transition: none;
    }

}

</style>

</head>

<body class="<?php echo htmlspecialchars($theme, ENT_QUOTES, "UTF-8"); ?>">

<div class="container">

    <main class="upload-page">

        <header class="upload-header">

            <h2>Upload Music</h2>

            <a class="upload-back" href="panel.php">
                ← Back
            </a>

        </header>

        <section class="upload-card">

            <h2 class="upload-title">Upload New Music</h2>

            <p class="upload-description">
                Choose your music file, add its title and artist, and preview it before uploading.
            </p>

            <?php if ($message !== ""): ?>

                <div class="upload-message <?php echo $messageType; ?>">
                    <?php echo htmlspecialchars($message, ENT_QUOTES, "UTF-8"); ?>
                </div>

            <?php endif; ?>

            <form
                method="post"
                enctype="multipart/form-data"
                id="uploadForm"
            >

                <!-- MUSIC FILE -->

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
                        accept="audio/*"
                        required
                    >

                </label>

                <!-- AUDIO PREVIEW -->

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

                    <audio
                        id="audioPreview"
                        controls
                        preload="metadata"
                    ></audio>

                </div>

                <!-- TITLE -->

                <div class="form-group">

                    <label for="title">
                        Song Title
                    </label>

                    <input
                        class="upload-input"
                        type="text"
                        name="title"
                        id="title"
                        maxlength="200"
                        placeholder="Enter song title..."
                        value="<?php echo htmlspecialchars($titleValue, ENT_QUOTES, "UTF-8"); ?>"
                        required
                    >

                </div>

                <!-- ARTIST -->

                <div class="form-group">

                    <label for="artist">
                        Artist Name
                    </label>

                    <input
                        class="upload-input"
                        type="text"
                        name="artist"
                        id="artist"
                        maxlength="150"
                        placeholder="Enter artist name..."
                        value="<?php echo htmlspecialchars($artistValue, ENT_QUOTES, "UTF-8"); ?>"
                        required
                    >

                </div>

                <!-- SUBMIT -->

                <button
                    class="upload-submit"
                    id="uploadButton"
                    type="submit"
                >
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

/* =========================
   ELEMENTS
========================= */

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

/* =========================
   FILE SIZE
========================= */

function formatSize(bytes) {

    if (bytes < 1024 * 1024) {

        return (bytes / 1024).toFixed(1) + " KB";

    }

    return (bytes / (1024 * 1024)).toFixed(2) + " MB";

}

/* =========================
   DURATION
========================= */

function formatDuration(seconds) {

    if (!Number.isFinite(seconds)) {
        return "";
    }

    const minutes = Math.floor(seconds / 60);

    const remainingSeconds = Math.floor(seconds % 60);

    return minutes + ":" + String(remainingSeconds).padStart(2, "0");

}

/* =========================
   UPDATE PREVIEW TEXT
========================= */

function updatePreviewText() {

    previewCaption.textContent =
        titleInput.value.trim() || "Song title";

    previewArtist.textContent =
        artistInput.value.trim() || "Artist name";

}

/* =========================
   SHOW AUDIO
========================= */

function showMusic(file) {

    if (!file) return;

    if (file.type && !file.type.startsWith("audio/")) {

        alert("Please select a valid audio file.");

        musicInput.value = "";

        return;

    }

    if (currentAudioURL) {

        URL.revokeObjectURL(currentAudioURL);

    }

    currentAudioURL = URL.createObjectURL(file);

    audioPreview.src = currentAudioURL;

    previewDetails.textContent = file.name + " • " + formatSize(file.size);

    previewBox.style.display = "block";

    updatePreviewText();

    audioPreview.onloadedmetadata = function() {

        previewDetails.textContent =
            file.name +
            " • " +
            formatSize(file.size) +
            " • " +
            formatDuration(audioPreview.duration);

    };

}

/* =========================
   FILE INPUT
========================= */

musicInput.addEventListener("change", function() {

    showMusic(this.files[0]);

});

/* =========================
   LIVE TITLE / ARTIST
========================= */

titleInput.addEventListener("input", updatePreviewText);

artistInput.addEventListener("input", updatePreviewText);

/* =========================
   DRAG AND DROP
========================= */

["dragenter", "dragover"].forEach(function(eventName) {

    dropZone.addEventListener(eventName, function(event) {

        event.preventDefault();

        dropZone.classList.add("dragging");

    });

});

["dragleave", "drop"].forEach(function(eventName) {

    dropZone.addEventListener(eventName, function(event) {

        event.preventDefault();

        dropZone.classList.remove("dragging");

    });

});

dropZone.addEventListener("drop", function(event) {

    const files = event.dataTransfer.files;

    if (!files.length) return;

    try {

        musicInput.files = files;

        showMusic(files[0]);

    } catch (error) {

        alert("Unable to select this file. Please use the file picker.");

    }

});

/* =========================
   PREVENT DOUBLE SUBMISSION
========================= */

uploadForm.addEventListener("submit", function() {

    uploadButton.disabled = true;

    uploadButton.textContent = "Uploading...";

});

/* =========================
   CLEANUP
========================= */

window.addEventListener("beforeunload", function() {

    if (currentAudioURL) {

        URL.revokeObjectURL(currentAudioURL);

    }

});

/* =========================
   MOBILE CLICK FIX
========================= */

document.addEventListener("touchend", function(event) {

    const element = event.target.closest("a, button, [role='button']");

    if (element) {

        setTimeout(function() {

            if (document.activeElement === element) {

                element.blur();

            }

        }, 0);

    }

}, {passive: true});

document.addEventListener("click", function(event) {

    const element = event.target.closest("a, button, [role='button']");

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
