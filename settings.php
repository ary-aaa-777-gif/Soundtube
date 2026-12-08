
<?php
require_once __DIR__ . "/auth.php";

if (!$isLoggedIn || ($currentUser["role"] ?? "") !== "admin") {
    header("Location: index.php");
    exit;
}

$theme = $_COOKIE["theme"] ?? "dark";

if (!in_array($theme, ["dark", "red", "blue", "purple", "light"], true)) {
    $theme = "dark";
}

if (empty($_SESSION["csrf_settings"])) {
    $_SESSION["csrf_settings"] = bin2hex(random_bytes(32));
}

if (empty($_SESSION["csrf_delete_music"])) {
    $_SESSION["csrf_delete_music"] = bin2hex(random_bytes(32));
}

$settingsToken = $_SESSION["csrf_settings"];
$deleteMusicToken = $_SESSION["csrf_delete_music"];

function settingsEscape($value): string {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        "UTF-8"
    );
}

function settingsCleanName($name): string {
    return ucwords(str_replace("_", " ", (string)$name));
}

$categories = [];
$videos = [];
$musics = [];

$categoryError = false;
$videoError = false;
$musicError = false;

try {
    $stmt = $pdo->query("
        SELECT id,name,parent_id,cover_path,sort_order
        FROM categories
        ORDER BY sort_order ASC,id ASC
    ");

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $rootNames = [];

    foreach ($rows as $row) {
        if ($row["parent_id"] !== null) {
            continue;
        }

        $id = (int)$row["id"];
        $name = trim((string)$row["name"]);

        $rootNames[$id] = $name;

        $categories[$name] = [
            "id" => $id,
            "cover" => (string)$row["cover_path"],
            "children" => []
        ];
    }

    foreach ($rows as $row) {
        if ($row["parent_id"] === null) {
            continue;
        }

        $parentId = (int)$row["parent_id"];

        if (!isset($rootNames[$parentId])) {
            continue;
        }

        $parentName = $rootNames[$parentId];
        $childName = trim((string)$row["name"]);

        $categories[$parentName]["children"][$childName] = [
            "id" => (int)$row["id"]
        ];
    }

} catch (Throwable $e) {
    error_log("[SoundTube Settings Categories] " . $e->getMessage());
    $categoryError = true;
}

try {
    $stmt = $pdo->query("
        SELECT
            id,file,original_name,caption,thumbnail,
            category_name,subcategory_name
        FROM videos
        ORDER BY COALESCE(published_at,created_at) DESC
    ");

    $videos = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {
    error_log("[SoundTube Settings Videos] " . $e->getMessage());
    $videoError = true;
}

try {
    $stmt = $pdo->query("
        SELECT id,file,title,artist,cover_path,
               uploader_username,created_at
        FROM music_tracks
        ORDER BY created_at DESC
    ");

    $musics = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {
    error_log("[SoundTube Settings Music] " . $e->getMessage());
    $musicError = true;
}

$status = (string)($_GET["status"] ?? "");
$musicStatus = (string)($_GET["music_status"] ?? "");
$videoStatus = (string)($_GET["video_status"] ?? "");

$messages = [
    "category_added" => ["Category created successfully.", "success"],
    "category_deleted" => ["Category deleted successfully.", "success"],
    "subcategory_added" => ["Subcategory created successfully.", "success"],
    "subcategory_deleted" => ["Subcategory deleted successfully.", "success"],
    "category_exists" => ["This category already exists.", "warning"],
    "subcategory_exists" => ["This subcategory already exists.", "warning"],
    "category_not_found" => ["The selected category was not found.", "error"],
    "invalid_category" => ["Please enter a valid category name.", "error"],
    "csrf" => ["Invalid request. Refresh the page and try again.", "error"],
    "error" => ["The operation failed. Check the PHP error log.", "error"]
];

$musicMessages = [
    "success" => ["Music and related data deleted successfully.", "success"],
    "partial" => ["Database record deleted, but some media files could not be removed.", "warning"],
    "not_found" => ["The selected music was not found.", "error"],
    "error" => ["Music deletion failed. Check the PHP error log.", "error"],
    "csrf" => ["Security validation failed. Refresh the page.", "error"]
];

$videoMessages = [
    "deleted" => ["Video and related data deleted successfully.", "success"],
    "partial" => ["Video record deleted, but a media file could not be removed.", "warning"],
    "not_found" => ["The selected video was not found.", "error"],
    "csrf" => ["Invalid request. Refresh the page and try again.", "error"]
];
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Manage Website</title>
<link rel="stylesheet" href="style.css">

<style>
.settings-page {
    width:100%;
    max-width:920px;
    margin:15px auto 35px;
    padding:0 14px;
    box-sizing:border-box;
}
.settings-header {
    display:flex;
    align-items:center;
    justify-content:space-between;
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
    min-height:43px;
    padding:0 16px;
    border-radius:13px;
    background:var(--card2);
    color:var(--text);
    text-decoration:none;
    font-size:13px;
}
.settings-card {
    padding:22px;
    margin-bottom:20px;
    border:1px solid var(--border);
    border-radius:21px;
    background:var(--card);
    box-shadow:0 10px 30px rgba(0,0,0,.10);
}
.settings-card h2 {
    margin:0 0 17px;
    color:var(--text);
    font-size:19px;
}
.settings-form {
    display:flex;
    flex-wrap:wrap;
    gap:10px;
}
.settings-input,.settings-select {
    flex:1;
    min-width:160px;
    height:48px;
    padding:0 13px;
    border:1px solid var(--border);
    border-radius:12px;
    background:var(--card2);
    color:var(--text);
    font:inherit;
    box-sizing:border-box;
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
    gap:12px;
    min-width:0;
    padding:13px;
    border:1px solid var(--border);
    border-radius:15px;
    background:var(--card2);
}
.settings-row-main {
    display:flex;
    align-items:center;
    gap:12px;
    flex:1;
    min-width:0;
}
.settings-row-info {
    flex:1;
    min-width:0;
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
    width:62px;
    height:62px;
    min-width:62px;
    object-fit:cover;
    border-radius:12px;
    background:var(--card);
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
.settings-subrow {
    margin-left:25px;
}
.settings-search {
    width:100%;
    height:48px;
    margin-bottom:14px;
    padding:0 14px;
    border:1px solid var(--border);
    border-radius:12px;
    background:var(--card2);
    color:var(--text);
    box-sizing:border-box;
    font:inherit;
}
.settings-message {
    padding:13px 15px;
    margin-bottom:16px;
    border-radius:12px;
    font-size:13px;
    line-height:1.7;
}
.settings-message.success {
    color:#4ade80;
    background:rgba(34,197,94,.12);
}
.settings-message.warning {
    color:#fbbf24;
    background:rgba(245,158,11,.12);
}
.settings-message.error {
    color:#f87171;
    background:rgba(239,68,68,.12);
}
.settings-empty {
    padding:22px 14px;
    border:1px dashed var(--border);
    border-radius:14px;
    color:var(--muted);
    text-align:center;
}
.status {
    display:inline-block;
    margin:5px 4px 0 0;
    padding:4px 8px;
    border-radius:20px;
    font-size:10px;
}
.status-ok {
    color:#22c55e;
    background:rgba(34,197,94,.12);
}
.status-missing {
    color:#f87171;
    background:rgba(239,68,68,.12);
}
@media(max-width:600px) {
    .settings-page {padding:0 10px;margin-top:5px}
    .settings-header h1 {font-size:20px}
    .settings-card {padding:16px 12px}
    .settings-form {flex-direction:column}
    .settings-input,.settings-select,.settings-add {
        width:100%;min-width:0;min-height:50px;font-size:16px
    }
    .settings-row {padding:10px;gap:8px}
    .settings-thumb {width:51px;height:51px;min-width:51px}
    .settings-icon {width:46px;height:46px;min-width:46px}
    .settings-subrow {margin-left:10px}
}
button,a { -webkit-tap-highlight-color:transparent;touch-action:manipulation }
</style>
</head>

<body class="<?php echo settingsEscape($theme); ?>">
<div class="container">
<main class="settings-page">

<header class="settings-header">
    <h1>⚙️ Manage Website</h1>
    <a class="settings-back" href="panel.php">← Back</a>
</header>

<?php
foreach ([
    [$messages, $status],
    [$musicMessages, $musicStatus],
    [$videoMessages, $videoStatus]
] as $messageGroup):
    if (isset($messageGroup[0][$messageGroup[1]])):
        $messageData = $messageGroup[0][$messageGroup[1]];
?>
    <div class="settings-message <?php echo settingsEscape($messageData[1]); ?>">
        <?php echo settingsEscape($messageData[0]); ?>
    </div>
<?php
    endif;
endforeach;
?>

<section class="settings-card">
    <h2>➕ New Category</h2>

    <form class="settings-form" action="add_category.php" method="post">
        <input type="hidden" name="csrf_token"
               value="<?php echo settingsEscape($settingsToken); ?>">

        <input class="settings-input" type="text" name="category"
               maxlength="120" placeholder="Category name" required>

        <button class="settings-add" type="submit">Create Category</button>
    </form>
</section>

<section class="settings-card">
    <h2>➕ New Subcategory</h2>

    <form class="settings-form" action="add_subcategory.php" method="post">
        <input type="hidden" name="csrf_token"
               value="<?php echo settingsEscape($settingsToken); ?>">

        <select class="settings-select" name="category" required>
            <?php foreach ($categories as $name => $info): ?>
                <option value="<?php echo settingsEscape($name); ?>">
                    <?php echo settingsEscape(settingsCleanName($name)); ?>
                </option>
            <?php endforeach; ?>
        </select>

        <input class="settings-input" type="text" name="subcategory"
               maxlength="120" placeholder="Subcategory name" required>

        <button class="settings-add" type="submit">Create Subcategory</button>
    </form>
</section>

<section class="settings-card">
    <h2>📂 Categories</h2>

    <?php if ($categoryError): ?>
        <div class="settings-message error">Could not load categories from MySQL.</div>
    <?php elseif (!$categories): ?>
        <div class="settings-empty">No categories found.</div>
    <?php else: ?>

        <div class="settings-list">
        <?php foreach ($categories as $cat => $info): ?>

            <div class="settings-row">
                <div class="settings-row-main">
                    <div class="settings-icon">📂</div>
                    <div class="settings-row-info">
                        <div class="settings-row-title">
                            <?php echo settingsEscape(settingsCleanName($cat)); ?>
                        </div>
                    </div>
                </div>

                <form action="delete_category.php" method="post"
                      onsubmit="return confirm('Delete this category and its subcategories?');">

                    <input type="hidden" name="csrf_token"
                           value="<?php echo settingsEscape($settingsToken); ?>">

                    <input type="hidden" name="category"
                           value="<?php echo settingsEscape($cat); ?>">

                    <button class="settings-delete" type="submit">🗑</button>
                </form>
            </div>

            <?php foreach (($info["children"] ?? []) as $sub => $value): ?>
                <div class="settings-row settings-subrow">
                    <div class="settings-row-main">
                        <div class="settings-icon">↳</div>
                        <div class="settings-row-info">
                            <div class="settings-row-title">
                                <?php echo settingsEscape(settingsCleanName($sub)); ?>
                            </div>
                        </div>
                    </div>

                    <form action="delete_subcategory.php" method="post"
                          onsubmit="return confirm('Delete this subcategory?');">

                        <input type="hidden" name="csrf_token"
                               value="<?php echo settingsEscape($settingsToken); ?>">

                        <input type="hidden" name="category"
                               value="<?php echo settingsEscape($cat); ?>">

                        <input type="hidden" name="subcategory"
                               value="<?php echo settingsEscape($sub); ?>">

                        <button class="settings-delete" type="submit">🗑</button>
                    </form>
                </div>
            <?php endforeach; ?>

        <?php endforeach; ?>
        </div>

    <?php endif; ?>
</section>

<section class="settings-card">
    <h2>🎬 Manage Videos</h2>

    <?php if ($videoError): ?>
        <div class="settings-message error">Could not load videos from MySQL.</div>
    <?php elseif (!$videos): ?>
        <div class="settings-empty">No videos found.</div>
    <?php else: ?>

        <div class="settings-list">
        <?php foreach ($videos as $video): ?>

            <?php
            $file = (string)$video["file"];
            $thumb = basename(str_replace("\\", "/", (string)$video["thumbnail"]));
            $title = trim((string)$video["caption"]);

            if ($title === "") {
                $title = (string)$video["original_name"];
            }

            if ($title === "") {
                $title = $file;
            }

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
                            <?php echo settingsEscape($title); ?>
                        </div>
                        <div class="settings-row-subtitle">
                            <?php echo settingsEscape($video["category_name"]); ?>
                            <?php if ($video["subcategory_name"] !== ""): ?>
                                / <?php echo settingsEscape($video["subcategory_name"]); ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <form action="delete_video.php" method="post"
                      onsubmit="return confirm('Permanently delete this video and related data?');">

                    <input type="hidden" name="csrf_token"
                           value="<?php echo settingsEscape($settingsToken); ?>">

                    <input type="hidden" name="file"
                           value="<?php echo settingsEscape($file); ?>">

                    <button class="settings-delete" type="submit">🗑</button>
                </form>
            </div>

        <?php endforeach; ?>
        </div>

    <?php endif; ?>
</section>

<section class="settings-card">
    <h2>🎵 Manage Music (<?php echo count($musics); ?>)</h2>

    <?php if ($musicError): ?>
        <div class="settings-message error">Could not load music from MySQL.</div>
    <?php elseif (!$musics): ?>
        <div class="settings-empty">No music records found.</div>
    <?php else: ?>

        <input class="settings-search" id="musicSearch" type="search"
               placeholder="Search title, artist, uploader or file...">

        <div class="settings-list" id="musicList">

        <?php foreach ($musics as $music): ?>

            <?php
            $musicId = (string)$music["id"];
            $musicFile = basename(str_replace("\\", "/", (string)$music["file"]));
            $coverFile = basename(str_replace("\\", "/", (string)$music["cover_path"]));

            $audioExists = $musicFile !== "" &&
                is_file(__DIR__ . "/music/" . $musicFile);

            $coverExists = $coverFile !== "" &&
                is_file(__DIR__ . "/music-covers/" . $coverFile);

            $searchText = strtolower(
                $music["title"] . " " .
                $music["artist"] . " " .
                $music["uploader_username"] . " " .
                $music["file"]
            );
            ?>

            <article class="settings-row music-item"
                     data-search="<?php echo settingsEscape($searchText); ?>">

                <div class="settings-row-main">

                    <?php if ($coverExists): ?>
                        <img class="settings-thumb"
                             src="music-covers/<?php echo rawurlencode($coverFile); ?>"
                             alt="Music cover">
                    <?php else: ?>
                        <div class="settings-icon">♫</div>
                    <?php endif; ?>

                    <div class="settings-row-info">
                        <div class="settings-row-title">
                            <?php echo settingsEscape($music["title"]); ?>
                        </div>

                        <div class="settings-row-subtitle">
                            🎤 <?php echo settingsEscape($music["artist"]); ?>
                            <br>
                            Uploaded by:
                            <?php echo settingsEscape($music["uploader_username"]); ?>
                            <br>
                            <span class="status <?php echo $audioExists ? "status-ok" : "status-missing"; ?>">
                                <?php echo $audioExists ? "Audio available" : "Audio missing"; ?>
                            </span>
                            <span class="status <?php echo $coverExists ? "status-ok" : "status-missing"; ?>">
                                <?php echo $coverExists ? "Cover available" : "Cover missing"; ?>
                            </span>
                            <br>
                            File: <?php echo settingsEscape($musicFile); ?>
                        </div>
                    </div>
                </div>

                <form action="delete_music.php" method="post"
                      onsubmit="return confirm('Permanently delete this music and related data?');">

                    <input type="hidden" name="id"
                           value="<?php echo settingsEscape($musicId); ?>">

                    <input type="hidden" name="csrf_token"
                           value="<?php echo settingsEscape($deleteMusicToken); ?>">

                    <button class="settings-delete" type="submit">🗑</button>
                </form>
            </article>

        <?php endforeach; ?>

        </div>

        <div class="settings-empty" id="musicNoResults" hidden>
            No matching music found.
        </div>

    <?php endif; ?>
</section>

<a class="settings-back" href="index.php">← Back to Library</a>

</main>
</div>

<script>
(function() {
    const search = document.getElementById("musicSearch");
    const items = document.querySelectorAll(".music-item");
    const empty = document.getElementById("musicNoResults");

    if (!search) return;

    search.addEventListener("input", function() {
        const query = this.value.trim().toLowerCase();
        let visible = 0;

        items.forEach(function(item) {
            const match = (item.dataset.search || "").includes(query);
            item.hidden = !match;
            if (match) visible++;
        });

        if (empty) {
            empty.hidden = visible !== 0;
        }
    });
})();
</script>

</body>
</html>
