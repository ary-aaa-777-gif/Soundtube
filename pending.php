
<?php

require "auth.php";
require "config.php";

/* =========================
   ACCESS
========================= */

if (!$isLoggedIn) {
    header("Location: login.php");
    exit;
}

if (($currentUser["role"] ?? "") !== "admin") {
    http_response_code(403);
    exit("Access Denied");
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
   READ PENDING
========================= */

$pending = [];
$pendingError = false;

$pendingPath = $pendingFile ?? "pending.json";

if (file_exists($pendingPath)) {

    $content = @file_get_contents($pendingPath);

    if ($content === false) {

        $pendingError = true;

    } elseif (trim($content) !== "") {

        $decoded = json_decode($content, true);

        if (is_array($decoded)) {
            $pending = $decoded;
        } else {
            $pendingError = true;
        }

    }

}

?>

<!DOCTYPE html>
<html lang="en" dir="ltr">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Pending Uploads</title>

<link rel="stylesheet" href="style.css?v=3">

<style>

.pending-page {
    width: 100%;
    margin: 0 auto;
}

.pending-message {
    padding: 17px;
    margin: 20px 0;
    border-radius: 15px;
    background: var(--card);
    border: 1px solid var(--border);
    color: var(--muted);
    text-align: center;
    line-height: 1.8;
}

.pending-error {
    color: #f87171;
    border-color: rgba(239,68,68,.35);
}

.pending-video-title {
    margin: 0 0 8px;
    color: var(--text);
    font-size: 17px;
    line-height: 1.6;
    overflow-wrap: anywhere;
}

.pending-filename {
    margin: 0 0 13px;
    color: var(--muted);
    font-size: 11px;
    line-height: 1.7;
    overflow-wrap: anywhere;
}

.pending-meta {
    color: var(--muted);
    font-size: 13px;
    line-height: 1.9;
    overflow-wrap: anywhere;
}

.pending-actions {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-top: 16px;
}

.pending-actions a {
    text-decoration: none;
}

.pending-approve {
    display: flex;
    flex: 1;
    align-items: center;
    justify-content: center;
    min-height: 42px;
    border-radius: 13px;
    background: var(--accent);
    color: white;
    font-size: 13px;
    font-weight: bold;
}

.pending-reject {
    display: inline-flex;
    width: 42px;
    height: 42px;
    align-items: center;
    justify-content: center;
    border-radius: 13px;
    background: #dc2626;
    color: white;
    font-size: 17px;
}

.pending-reject:hover {
    background: #ef4444;
}

.pending-page .video-card {
    min-width: 0;
}

.pending-page .thumbnail-box img {
    object-fit: cover;
}

@media(max-width:600px) {

    .pending-video-title {
        font-size: 16px;
    }

    .pending-meta {
        font-size: 12px;
    }

}

</style>

</head>

<body class="<?php echo htmlspecialchars($theme, ENT_QUOTES, "UTF-8"); ?>">

<div class="container">

    <main class="pending-page">

        <header class="panel-header">

            <h2>📥 Pending Uploads</h2>

            <a class="back-btn" href="panel.php">
                ← Back
            </a>

        </header>

        <?php if ($pendingError): ?>

            <div class="pending-message pending-error">
                Could not read pending.json. The file may contain invalid JSON.
                No pending data has been changed.
            </div>

        <?php elseif (count($pending) === 0): ?>

            <div class="pending-message">
                <h2>✅ No Pending Videos</h2>
                <p>There are currently no videos waiting for approval.</p>
            </div>

        <?php else: ?>

            <div class="video-grid">

                <?php foreach ($pending as $video): ?>

                    <?php

                    if (!is_array($video)) {
                        continue;
                    }

                    $videoId = (string)($video["id"] ?? "");

                    $caption = trim((string)($video["caption"] ?? ""));

                    $originalName = (string)($video["name"] ?? "Untitled video");

                    $displayTitle = $caption !== ""
                        ? $caption
                        : $originalName;

                    $uploader = (string)($video["uploader"] ?? "Unknown");

                    $category = (string)($video["category"] ?? "Uncategorized");

                    $subcategory = (string)($video["subcategory"] ?? "General");

                    $date = (string)($video["date"] ?? "");

                    $thumbnail = basename((string)($video["thumbnail"] ?? ""));

                    $thumbnailPath = "thumbnails/" . $thumbnail;

                    ?>

                    <div class="video-card">

                        <div class="thumbnail-box">

                            <?php if (
                                $thumbnail !== "" &&
                                is_file($thumbnailPath)
                            ): ?>

                                <img
                                    src="<?php echo htmlspecialchars($thumbnailPath, ENT_QUOTES, "UTF-8"); ?>"
                                    alt="Video thumbnail"
                                >

                            <?php else: ?>

                                <div class="no-thumbnail">
                                    🎬
                                </div>

                            <?php endif; ?>

                        </div>

                        <div class="video-info">

                            <h3 class="pending-video-title">
                                <?php
                                echo htmlspecialchars(
                                    $displayTitle,
                                    ENT_QUOTES,
                                    "UTF-8"
                                );
                                ?>
                            </h3>

                            <?php if (
                                $caption !== "" &&
                                $caption !== $originalName
                            ): ?>

                                <p class="pending-filename">
                                    File:
                                    <?php
                                    echo htmlspecialchars(
                                        $originalName,
                                        ENT_QUOTES,
                                        "UTF-8"
                                    );
                                    ?>
                                </p>

                            <?php endif; ?>

                            <div class="pending-meta">

                                <div>
                                    👤
                                    <?php echo htmlspecialchars($uploader, ENT_QUOTES, "UTF-8"); ?>
                                </div>

                                <div>
                                    📂
                                    <?php echo htmlspecialchars($category, ENT_QUOTES, "UTF-8"); ?>
                                    /
                                    <?php echo htmlspecialchars($subcategory, ENT_QUOTES, "UTF-8"); ?>
                                </div>

                                <?php if ($date !== ""): ?>

                                    <div>
                                        📅
                                        <?php echo htmlspecialchars($date, ENT_QUOTES, "UTF-8"); ?>
                                    </div>

                                <?php endif; ?>

                                <?php if (!empty($video["duration"])): ?>

                                    <div>
                                        ⏱
                                        <?php
                                        $seconds = (int)$video["duration"];

                                        echo floor($seconds / 60) .
                                            ":" .
                                            str_pad(
                                                (string)($seconds % 60),
                                                2,
                                                "0",
                                                STR_PAD_LEFT
                                            );
                                        ?>
                                    </div>

                                <?php endif; ?>

                            </div>

                            <div class="pending-actions">

                                <?php if ($videoId !== ""): ?>

                                    <a
                                        class="pending-approve"
                                        href="approve-video.php?id=<?php echo urlencode($videoId); ?>"
                                    >
                                        ✅ Approve
                                    </a>

                                    <a
                                        class="pending-reject"
                                        href="reject-video.php?id=<?php echo urlencode($videoId); ?>"
                                        aria-label="Reject video"
                                        onclick="return confirm('Are you sure you want to reject this video?');"
                                    >
                                        ❌
                                    </a>

                                <?php endif; ?>

                            </div>

                        </div>

                    </div>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

    </main>

    <?php include "bottom-nav.php"; ?>

</div>

<script>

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

</body>
</html>
