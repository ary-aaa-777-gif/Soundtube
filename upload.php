
<?php
require "auth.php";

if (!$isLoggedIn) {
    header("Location: login.php");
    exit;
}

$theme = $_COOKIE["theme"] ?? "dark";

$allowedThemes = ["dark", "red", "blue", "purple", "light"];

if (!in_array($theme, $allowedThemes, true)) {
    $theme = "dark";
}
?>

<!DOCTYPE html>
<html lang="en" dir="ltr">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Upload Video</title>

<link rel="stylesheet" href="style.css">

<style>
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

/* FILE SELECTOR */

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
    background: color-mix(in srgb, var(--accent) 8%, var(--card2));
}

.drop-icon {
    width: 62px;
    height: 62px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 19px;
    background: color-mix(in srgb, var(--accent) 15%, var(--card));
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

/* PREVIEW */

.preview-box {
    display: none;
    margin-top: 17px;
    padding: 12px;
    border-radius: 18px;
    background: var(--card2);
    border: 1px solid var(--border);
}

.preview-box video {
    display: block;
    width: 100%;
    max-height: 260px;
    object-fit: contain;
    background: #000;
    border-radius: 13px;
}

.preview-info {
    padding: 13px 4px 4px;
}

.preview-caption {
    color: var(--text);
    font-size: 15px;
    font-weight: bold;
    overflow-wrap: anywhere;
}

.preview-details {
    margin-top: 7px;
    color: var(--muted);
    font-size: 12px;
}

/* FORM */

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

/* SUBMIT */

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

/* MOBILE */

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

    .preview-box video {
        max-height: 220px;
    }
}

@media(prefers-reduced-motion: reduce) {
    .drop-zone,
    .upload-input,
    .upload-submit {
        transition: none;
    }
}
</style>

</head>

<body class="<?php echo htmlspecialchars($theme, ENT_QUOTES, "UTF-8"); ?>">

<div class="container">

    <main class="upload-page">

        <header class="upload-header">

            <h2>Upload Video</h2>

            <a class="upload-back" href="panel.php">
                ← Back
            </a>

        </header>

        <section class="upload-card">

            <h2 class="upload-title">Upload New Video</h2>

            <p class="upload-description">
                Select your video and add a caption. Category information is optional.
            </p>

            <form
                action="upload-handler.php"
                method="post"
                enctype="multipart/form-data"
                id="uploadForm"
            >

                <label class="drop-zone" id="dropZone">

                    <div class="drop-icon">🎬</div>

                    <strong>Choose a Video</strong>

                    <small>
                        Click to browse or drag and drop your video here
                    </small>

                    <input
                        type="file"
                        name="video"
                        id="videoInput"
                        accept="video/*"
                        required
                    >

                </label>

                <div class="preview-box" id="previewBox">

                    <video
                        id="videoPreview"
                        controls
                        playsinline
                        preload="metadata"
                    ></video>

                    <div class="preview-info">

                        <div class="preview-caption" id="previewCaption">
                            No caption added
                        </div>

                        <div class="preview-details" id="previewDetails"></div>

                    </div>

                </div>

                <div class="form-group">

                    <label for="caption">
                        Video Caption
                        <span class="optional">(Optional)</span>
                    </label>

                    <input
                        class="upload-input"
                        type="text"
                        name="caption"
                        id="caption"
                        maxlength="200"
                        placeholder="Write a caption for your video..."
                    >

                </div>

                <div class="form-group">

                    <label for="category">
                        Category
                        <span class="optional">(Optional)</span>
                    </label>

                    <input
                        class="upload-input"
                        type="text"
                        name="category"
                        id="category"
                        placeholder="Enter category name..."
                    >

                </div>

                <div class="form-group">

                    <label for="subcategory">
                        Subcategory
                        <span class="optional">(Optional)</span>
                    </label>

                    <input
                        class="upload-input"
                        type="text"
                        name="subcategory"
                        id="subcategory"
                        placeholder="Enter subcategory name..."
                    >

                </div>

                <button class="upload-submit" id="uploadButton" type="submit">
                    ⬆ Upload Video
                </button>

                <p class="upload-note">
                    Category and subcategory are optional.
                </p>

            </form>

        </section>

    </main>


</div>

<script>
const videoInput = document.getElementById("videoInput");
const dropZone = document.getElementById("dropZone");
const previewBox = document.getElementById("previewBox");
const videoPreview = document.getElementById("videoPreview");
const captionInput = document.getElementById("caption");
const previewCaption = document.getElementById("previewCaption");
const previewDetails = document.getElementById("previewDetails");
const uploadForm = document.getElementById("uploadForm");
const uploadButton = document.getElementById("uploadButton");

let currentVideoURL = null;

function formatSize(bytes) {
    if (bytes < 1024 * 1024) {
        return (bytes / 1024).toFixed(1) + " KB";
    }

    return (bytes / (1024 * 1024)).toFixed(2) + " MB";
}

function updateCaption() {
    const value = captionInput.value.trim();

    previewCaption.textContent = value || "No caption added";
}

function showVideo(file) {
    if (!file) return;

    if (file.type && !file.type.startsWith("video/")) {
        alert("Please select a valid video file.");
        videoInput.value = "";
        return;
    }

    if (currentVideoURL) {
        URL.revokeObjectURL(currentVideoURL);
    }

    currentVideoURL = URL.createObjectURL(file);

    videoPreview.src = currentVideoURL;

    previewDetails.textContent = formatSize(file.size);

    previewBox.style.display = "block";

    updateCaption();

    videoPreview.onloadedmetadata = function() {
        const duration = videoPreview.duration;

        if (Number.isFinite(duration)) {
            const minutes = Math.floor(duration / 60);
            const seconds = Math.floor(duration % 60);

            previewDetails.textContent =
                formatSize(file.size) +
                " • " +
                minutes + ":" +
                String(seconds).padStart(2, "0");
        }
    };
}

videoInput.addEventListener("change", function() {
    showVideo(this.files[0]);
});

captionInput.addEventListener("input", updateCaption);

/* DRAG AND DROP */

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
        videoInput.files = files;
        showVideo(files[0]);
    } catch (error) {
        alert("Unable to select this file. Please use the file picker.");
    }
});

/* PREVENT DOUBLE SUBMISSION */

uploadForm.addEventListener("submit", function() {
    uploadButton.disabled = true;
    uploadButton.textContent = "Uploading...";
});

/* CLEANUP */

window.addEventListener("beforeunload", function() {
    if (currentVideoURL) {
        URL.revokeObjectURL(currentVideoURL);
    }
});

/* MOBILE CLICK FIX */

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
<?php include __DIR__ . "/panel-player.php"; ?>
</body>
</html>
