
<?php
require_once __DIR__ . "/auth.php";

if (
    !$isLoggedIn ||
    ($currentUser["role"] ?? "") !== "admin"
) {
    header("Location: index.php");
    exit;
}

$categoryFile = __DIR__ . "/categories.json";
$dataFile = __DIR__ . "/data.json";

$theme = $_COOKIE["theme"] ?? "dark";
$allowedThemes = ["dark", "red", "blue", "purple", "light"];

if (!in_array($theme, $allowedThemes, true)) {
    $theme = "dark";
}

if (empty($_SESSION["csrf_delete_music"])) {
    $_SESSION["csrf_delete_music"] = bin2hex(random_bytes(32));
}

$deleteToken = $_SESSION["csrf_delete_music"];

function settingsEscape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function cleanName($name) {
    return ucwords(str_replace("_", " ", (string)$name));
}

/* Categories */

$categories = [];

if (is_file($categoryFile)) {
    $loaded = json_decode(file_get_contents($categoryFile), true);
    if (is_array($loaded)) {
        $categories = $loaded;
    }
}

/* Videos */

$videos = [];

if (is_file($dataFile)) {
    $loaded = json_decode(file_get_contents($dataFile), true);
    if (is_array($loaded)) {
        $videos = $loaded;
    }
}

/* Music: MySQL is the source of truth */

$musics = [];
$musicLoadError = false;

try {
    $musicQuery = $pdo->query("
        SELECT
            id,
            file,
            title,
            artist,
            cover_path,
            uploader_username,
            created_at
        FROM music_tracks
        ORDER BY created_at DESC
    ");

    $musics = $musicQuery->fetchAll(PDO::FETCH_ASSOC);

    if (!is_array($musics)) {
        $musics = [];
    }
} catch (Throwable $e) {
    error_log("[Soundtube Settings] Music query failed: " . $e->getMessage());
    $musicLoadError = true;
    $musics = [];
}

/* Status message */

$musicStatus = $_GET["music_status"] ?? "";

$statusMessages = [
    "success" => ["Music and related data deleted successfully.", "success"],
    "partial" => ["The database record was deleted, but one or more files could not be removed. Check the server log.", "warning"],
    "not_found" => ["The selected music record was not found.", "error"],
    "error" => ["Music deletion failed. Please check the server log.", "error"],
    "csrf" => ["Security validation failed. Refresh the page and try again.", "error"]
];

?><!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Manage Website</title>
<link rel="stylesheet" href="style.css?v=3">

<style>
.settings-page {
    width:100%;
    max-width:900px;
    margin:15px auto 35px;
    padding:0 14px;
    box-sizing:border-box;
}

.settings-header {
    display:flex;
    justify-content:space-between;
    align-items:center;
    gap:12px;
    margin-bottom:22px;
}

.settings-header h1 {
    margin:0;
    color:var(--text);
    font-size:23px;
}

.settings-back {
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
}

.settings-back:hover {
    background:var(--accent);
    color:white;
}

.settings-card {
    padding:23px;
    margin-bottom:22px;
    border-radius:22px;
    background:var(--card);
    border:1px solid var(--border);
    box-shadow:0 12px 35px rgba(0,0,0,.13);
}

.settings-card h2 {
    margin:0 0 17px;
    color:var(--text);
    font-size:19px;
}

.settings-description {
    color:var(--muted);
    font-size:12px;
    line-height:1.8;
    margin:-8px 0 17px;
}

.settings-form {
    display:flex;
    flex-wrap:wrap;
    gap:10px;
}

.settings-input,
.settings-select {
    flex:1;
    min-width:160px;
    height:48px;
    padding:0 13px;
    border:1px solid var(--border);
    border-radius:12px;
    outline:none;
    background:var(--card2);
    color:var(--text);
    font-size:14px;
    box-sizing:border-box;
}

.settings-input:focus,
.settings-select:focus {
    border-color:var(--accent);
}

.settings-add {
    min-height:48px;
    padding:0 20px;
    border:0;
    border-radius:12px;
    background:#16a34a;
    color:white;
    font-weight:bold;
    cursor:pointer;
}

.settings-list {
    display:flex;
    flex-direction:column;
    gap:10px;
}

.settings-row {
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:13px;
    padding:14px;
    border:1px solid var(--border);
    border-radius:16px;
    background:var(--card2);
    min-width:0;
}

.settings-row-main {
    display:flex;
    align-items:center;
    gap:13px;
    min-width:0;
    flex:1;
}

.settings-row-info {
    min-width:0;
    flex:1;
}

.settings-row-title {
    color:var(--text);
    font-size:14px;
    font-weight:bold;
    overflow-wrap:anywhere;
}

.settings-row-subtitle {
    margin-top:6px;
    color:var(--muted);
    font-size:12px;
    line-height:1.7;
    overflow-wrap:anywhere;
}

.settings-thumb {
    width:66px;
    height:66px;
    min-width:66px;
    object-fit:cover;
    border-radius:13px;
    background:var(--card);
    border:1px solid var(--border);
}

.settings-icon {
    width:55px;
    height:55px;
    min-width:55px;
    display:flex;
    align-items:center;
    justify-content:center;
    border-radius:13px;
    background:rgba(229,9,20,.12);
    color:var(--accent);
    font-size:25px;
}

.settings-delete {
    width:43px;
    height:43px;
    min-width:43px;
    border:0;
    border-radius:12px;
    background:rgba(220,38,38,.13);
    color:#ef4444;
    font-size:18px;
    cursor:pointer;
}

.settings-delete:hover {
    background:#dc2626;
    color:white;
}

.settings-subrow {
    margin-left:28px;
}

.settings-search {
    width:100%;
    height:49px;
    margin-bottom:15px;
    padding:0 15px;
    border:1px solid var(--border);
    border-radius:13px;
    outline:none;
    background:var(--card2);
    color:var(--text);
    font-size:14px;
    box-sizing:border-box;
}

.settings-search:focus {
    border-color:var(--accent);
}

.status {
    display:inline-flex;
    align-items:center;
    gap:5px;
    margin-top:8px;
    padding:5px 9px;
    border-radius:20px;
    font-size:10px;
    font-weight:bold;
}

.status-ok {
    color:#22c55e;
    background:rgba(34,197,94,.12);
}

.status-missing {
    color:#f87171;
    background:rgba(239,68,68,.12);
}

.music-count {
    display:inline-flex;
    align-items:center;
    justify-content:center;
    min-width:28px;
    height:27px;
    padding:0 8px;
    border-radius:20px;
    background:var(--card2);
    color:var(--muted);
    font-size:12px;
}

.settings-message {
    padding:14px 16px;
    margin-bottom:18px;
    border-radius:13px;
    font-size:13px;
    line-height:1.7;
}

.settings-message.success {
    color:#4ade80;
    background:rgba(34,197,94,.12);
    border:1px solid rgba(34,197,94,.3);
}

.settings-message.warning {
    color:#fbbf24;
    background:rgba(245,158,11,.12);
    border:1px solid rgba(245,158,11,.3);
}

.settings-message.error {
    color:#f87171;
    background:rgba(239,68,68,.12);
    border:1px solid rgba(239,68,68,.3);
}

.settings-empty {
    padding:22px 14px;
    text-align:center;
    color:var(--muted);
    font-size:13px;
    border:1px dashed var(--border);
    border-radius:14px;
}

.settings-divider {
    height:1px;
    margin:25px 0;
    border:0;
    background:var(--border);
}

@media(max-width:600px) {
    .settings-page {
        margin-top:5px;
        padding:0 10px;
    }

    .settings-header {
        margin-bottom:17px;
    }

    .settings-header h1 {
        font-size:20px;
    }

    .settings-card {
        padding:17px 13px;
        border-radius:19px;
    }

    .settings-card h2 {
        font-size:17px;
    }

    .settings-form {
        flex-direction:column;
    }

    .settings-input,
    .settings-select,
    .settings-add {
        width:100%;
        min-width:0;
        min-height:51px;
        font-size:16px;
    }

    .settings-row {
        padding:11px;
        gap:9px;
    }

    .settings-thumb {
        width:54px;
        height:54px;
        min-width:54px;
    }

    .settings-icon {
        width:48px;
        height:48px;
        min-width:48px;
    }

    .settings-row-title {
        font-size:13px;
    }

    .settings-row-subtitle {
        font-size:11px;
    }

    .settings-delete {
        width:42px;
        height:42px;
        min-width:42px;
    }

    .settings-subrow {
        margin-left:13px;
    }
}

@media(prefers-reduced-motion:reduce) {
    * {
        scroll-behavior:auto !important;
        transition:none !important;
    }
}
</style>
</head>

<body class="<?php echo settingsEscape($theme); ?>">
<div class="container">
<main class="settings-page">

<header class="settings-header">
    <h1>⚙️ Manage Website</h1>
    <a class="settings-back" href="panel.php">← Back</a>
</header>

<?php if (isset($statusMessages[$musicStatus])): ?>
    <div class="settings-message <?php echo settingsEscape($statusMessages[$musicStatus][1]); ?>">
        <?php echo settingsEscape($statusMessages[$musicStatus][0]); ?>
    </div>
<?php endif; ?>

<!-- Categories -->

<section class="settings-card">
    <h2>➕ New Category</h2>

    <form class="settings-form" action="add_category.php" method="post">
        <input class="settings-input" type="text" name="category"
               placeholder="Category name" required>
        <button class="settings-add" type="submit">Create Category</button>
    </form>
</section>

<section class="settings-card">
    <h2>➕ New Subcategory</h2>

    <form class="settings-form" action="add_subcategory.php" method="post">
        <select class="settings-select" name="category" required>
            <?php foreach ($categories as $cat => $info): ?>
                <option value="<?php echo settingsEscape($cat); ?>">
                    <?php echo settingsEscape(cleanName($cat)); ?>
                </option>
            <?php endforeach; ?>
        </select>

        <input class="settings-input" type="text" name="subcategory"
               placeholder="Subcategory name" required>

        <button class="settings-add" type="submit">Create Subcategory</button>
    </form>
</section>

<section class="settings-card">
    <h2>📂 Categories</h2>

    <?php if (!$categories): ?>
        <div class="settings-empty">No categories found.</div>
    <?php else: ?>
        <div class="settings-list">
        <?php foreach ($categories as $cat => $info): ?>
            <div class="settings-row">
                <div class="settings-row-main">
                    <div class="settings-icon">📂</div>
                    <div class="settings-row-info">
                        <div class="settings-row-title">
                            <?php echo settingsEscape(cleanName($cat)); ?>
                        </div>
                    </div>
                </div>

                <form action="delete_category.php" method="post"
                      onsubmit="return confirm('Delete this category?');">
                    <input type="hidden" name="category"
                           value="<?php echo settingsEscape($cat); ?>">
                    <button class="settings-delete" type="submit" aria-label="Delete category">🗑</button>
                </form>
            </div>

            <?php if (!empty($info["children"]) && is_array($info["children"])): ?>
                <?php foreach ($info["children"] as $sub => $value): ?>
                    <div class="settings-row settings-subrow">
                        <div class="settings-row-main">
                            <div class="settings-icon">↳</div>
                            <div class="settings-row-info">
                                <div class="settings-row-title">
                                    <?php echo settingsEscape(cleanName($sub)); ?>
                                </div>
                            </div>
                        </div>

                        <form action="delete_subcategory.php" method="post"
                              onsubmit="return confirm('Delete this subcategory?');">
                            <input type="hidden" name="category"
                                   value="<?php echo settingsEscape($cat); ?>">
                            <input type="hidden" name="subcategory"
                                   value="<?php echo settingsEscape($sub); ?>">
                            <button class="settings-delete" type="submit" aria-label="Delete subcategory">🗑</button>
                        </form>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<!-- Videos: original JSON workflow preserved -->

<section class="settings-card">
    <h2>🎬 Manage Videos</h2>

    <?php if (!$videos): ?>
        <div class="settings-empty">No videos found.</div>
    <?php else: ?>
        <div class="settings-list">
        <?php foreach ($videos as $video): ?>
            <?php
            if (!is_array($video) || empty($video["file"])) {
                continue;
            }

            $videoFile = (string)$video["file"];
            $videoName = $video["name"] ?? "Untitled";
            $videoCategory = $video["category"] ?? "";
            $videoSubcategory = $video["subcategory"] ?? "";
            $thumb = basename(str_replace("\\", "/", (string)($video["thumbnail"] ?? "")));
            $thumbPath = __DIR__ . "/thumbnails/" . $thumb;
            ?>

            <div class="settings-row">
                <div class="settings-row-main">
                    <?php if ($thumb !== "" && is_file($thumbPath)): ?>
                        <img class="settings-thumb"
                             src="thumbnails/<?php echo rawurlencode($thumb); ?>"
                             alt="">
                    <?php else: ?>
                        <div class="settings-icon">🎬</div>
                    <?php endif; ?>

                    <div class="settings-row-info">
                        <div class="settings-row-title">
                            <?php echo settingsEscape($videoName); ?>
                        </div>
                        <div class="settings-row-subtitle">
                            <?php echo settingsEscape($videoCategory); ?>
                            <?php if ($videoSubcategory !== ""): ?>
                                / <?php echo settingsEscape($videoSubcategory); ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <form action="delete_video.php" method="post"
                      onsubmit="return confirm('Delete this video?');">
                    <input type="hidden" name="file"
                           value="<?php echo settingsEscape($videoFile); ?>">
                    <button class="settings-delete" type="submit" aria-label="Delete video">🗑</button>
                </form>
            </div>
        <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<!-- Music: MySQL records, including missing files -->

<section class="settings-card">
    <h2>🎵 Manage Music <span class="music-count"><?php echo count($musics); ?></span></h2>

    <p class="settings-description">
        All music database records are listed here, including songs whose audio or cover file is missing.
    </p>

    <?php if ($musicLoadError): ?>
        <div class="settings-message error">
            Could not load music from the database. Check the database connection and table structure.
        </div>
    <?php elseif (!$musics): ?>
        <div class="settings-empty">No music records found in the database.</div>
    <?php else: ?>

        <input class="settings-search" type="search" id="musicSearch"
               placeholder="Search by title, artist, uploader or file...">

        <div class="settings-list" id="musicList">
        <?php foreach ($musics as $music): ?>
            <?php
            $musicId = (string)($music["id"] ?? "");
            $musicFile = (string)($music["file"] ?? "");
            $musicTitle = (string)($music["title"] ?? "Untitled");
            $musicArtist = (string)($music["artist"] ?? "");
            $musicCover = (string)($music["cover_path"] ?? "");
            $uploader = (string)($music["uploader_username"] ?? "");

            $musicFileName = basename(str_replace("\\", "/", $musicFile));
            $coverFileName = basename(str_replace("\\", "/", $musicCover));

            $audioExists = $musicFileName !== "" &&
                is_file(__DIR__ . "/music/" . $musicFileName);

            $coverExists = $coverFileName !== "" &&
                is_file(__DIR__ . "/music-covers/" . $coverFileName);

            $searchText = strtolower(
                $musicTitle . " " . $musicArtist . " " .
                $uploader . " " . $musicFile
            );
            ?>

            <article class="settings-row music-item"
                     data-search="<?php echo settingsEscape($searchText); ?>">

                <div class="settings-row-main">
                    <?php if ($coverExists): ?>
                        <img class="settings-thumb"
                             src="music-covers/<?php echo rawurlencode($coverFileName); ?>"
                             alt="Music cover">
                    <?php else: ?>
                        <div class="settings-icon">♫</div>
                    <?php endif; ?>

                    <div class="settings-row-info">
                        <div class="settings-row-title">
                            <?php echo settingsEscape($musicTitle); ?>
                        </div>

                        <div class="settings-row-subtitle">
                            🎤 <?php echo settingsEscape($musicArtist ?: "Unknown artist"); ?>
                            <?php if ($uploader !== ""): ?>
                                <br>Uploaded by: <?php echo settingsEscape($uploader); ?>
                            <?php endif; ?>
                            <br>
                            <span class="status <?php echo $audioExists ? "status-ok" : "status-missing"; ?>">
                                <?php echo $audioExists ? "● Audio available" : "● Audio missing"; ?>
                            </span>

                            <span class="status <?php echo $coverExists ? "status-ok" : "status-missing"; ?>">
                                <?php echo $coverExists ? "● Cover available" : "● Cover missing"; ?>
                            </span>

                            <br>
                            <span>File: <?php echo settingsEscape($musicFileName ?: "Not set"); ?></span>
                            <br>
                            <span>ID: <?php echo settingsEscape($musicId); ?></span>
                        </div>
                    </div>
                </div>

                <form action="delete_music.php" method="post"
                      onsubmit="return confirm('Permanently delete this music record and its related data?');">

                    <input type="hidden" name="id"
                           value="<?php echo settingsEscape($musicId); ?>">

                    <input type="hidden" name="csrf_token"
                           value="<?php echo settingsEscape($deleteToken); ?>">

                    <button class="settings-delete" type="submit"
                            aria-label="Delete music">🗑</button>
                </form>
            </article>
        <?php endforeach; ?>
        </div>

        <div class="settings-empty" id="musicNoResults" style="display:none;">
            No matching music found.
        </div>

    <?php endif; ?>
</section>

<a href="index.php" class="settings-back">← Back to Library</a>

</main>
</div>

<script>
const musicSearch = document.getElementById("musicSearch");
const musicItems = document.querySelectorAll(".music-item");
const musicNoResults = document.getElementById("musicNoResults");

if (musicSearch) {
    musicSearch.addEventListener("input", function () {
        const query = this.value.trim().toLowerCase();
        let visibleCount = 0;

        musicItems.forEach(function (item) {
            const matches = (item.dataset.search || "").includes(query);
            item.style.display = matches ? "flex" : "none";
            if (matches) visibleCount++;
        });

        if (musicNoResults) {
            musicNoResults.style.display = visibleCount === 0 ? "block" : "none";
        }
    });
}

/* Mobile tap focus fix */
document.addEventListener("touchend", function(event) {
    const element = event.target.closest("a, button");
    if (element) {
        setTimeout(function() {
            if (document.activeElement === element) element.blur();
        }, 0);
    }
}, {passive:true});

document.addEventListener("click", function(event) {
    const element = event.target.closest("a, button");
    if (element) {
        setTimeout(function() {
            if (document.activeElement === element) element.blur();
        }, 0);
    }
});
</script>

</body>
</html>
