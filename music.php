
<?php

require_once __DIR__ . '/auth.php';

/* =========================
   SETTINGS
========================= */

$theme = $_COOKIE["theme"] ?? "dark";

$allowedThemes = ["dark", "red", "blue", "purple", "light"];

if (!in_array($theme, $allowedThemes, true)) {
    $theme = "dark";
}

$musics = [];
$musicDbError = false;

/* CSRF token for music actions */

if (empty($_SESSION["csrf_music"])) {
    $_SESSION["csrf_music"] = bin2hex(random_bytes(32));
}

$musicCsrfToken = $_SESSION["csrf_music"];

/* Load tracks from MySQL */

try {

    $musicQuery = $pdo->query("
        SELECT
            id,
            file,
            title,
            artist,
            cover_path AS cover,
            uploader_username AS uploader,
            likes_count AS likes
        FROM music_tracks
        ORDER BY created_at ASC, id ASC
    ");

    $musics = $musicQuery->fetchAll();

if (!is_array($musics)) {
    $musics = [];
}

/*
 * REMOVE TRACKS WHOSE AUDIO FILE DOES NOT EXIST
 * Supports both old and new database paths.
 */

$musics = array_values(array_filter($musics, function ($song) {

    $file = trim((string)($song["file"] ?? ""));

    if ($file === "") {
        return false;
    }

    $file = str_replace("\\", "/", $file);
    $filename = basename($file);

    if ($filename === "" || $filename === "." || $filename === "..") {
        return false;
    }

    $realMusicPath = __DIR__ . "/music/" . $filename;

    return is_file($realMusicPath) && is_readable($realMusicPath);

}));

} catch (PDOException $e) {

    error_log("Soundtube music page error: " . $e->getMessage());
    $musicDbError = true;
    $musics = [];

}

/* =========================
   USER LIKE / SAVE DATA
========================= */

$userLikedMusic = [];
$userSavedMusic = [];

if (!empty($currentUser) && !empty($currentUser["id"])) {

    try {

        $likedQuery = $pdo->prepare("
            SELECT
                l.music_ref,
                m.file
            FROM user_music_likes l
            LEFT JOIN music_tracks m ON m.id = l.music_id
            WHERE l.user_id = :user_id
        ");

        $likedQuery->execute([
            "user_id" => $currentUser["id"]
        ]);

        foreach ($likedQuery->fetchAll() as $item) {

            if (!empty($item["music_ref"])) {
                $userLikedMusic[] = (string)$item["music_ref"];
            }

            if (!empty($item["file"])) {
                $userLikedMusic[] = (string)$item["file"];
            }

        }

        $savedQuery = $pdo->prepare("
            SELECT
                s.music_ref,
                m.file
            FROM user_music_saves s
            LEFT JOIN music_tracks m ON m.id = s.music_id
            WHERE s.user_id = :user_id
        ");

        $savedQuery->execute([
            "user_id" => $currentUser["id"]
        ]);

        foreach ($savedQuery->fetchAll() as $item) {

            if (!empty($item["music_ref"])) {
                $userSavedMusic[] = (string)$item["music_ref"];
            }

            if (!empty($item["file"])) {
                $userSavedMusic[] = (string)$item["file"];
            }

        }

        $userLikedMusic = array_values(array_unique($userLikedMusic));
        $userSavedMusic = array_values(array_unique($userSavedMusic));

    } catch (PDOException $e) {

        error_log("Soundtube music user data error: " . $e->getMessage());
        $musicDbError = true;

    }

}

/* =========================
   PLAYLIST DISCOVERY
========================= */

$playlistUsers = [];
$allPlaylistCover = "";

function getMusicCover($song) {

    $cover = basename((string)($song["cover"] ?? ""));

    if ($cover !== "" && is_file(
        __DIR__ . "/music-covers/" . $cover
    )) {
        return "music-covers/" . rawurlencode($cover);
    }

    return "";
}

foreach ($musics as $song) {

    $cover = getMusicCover($song);

    if ($allPlaylistCover === "" && $cover !== "") {
        $allPlaylistCover = $cover;
    }

    $uploader = trim((string)($song["uploader"] ?? ""));

    if ($uploader === "") {
        continue;
    }

    if (!isset($playlistUsers[$uploader])) {

        $playlistUsers[$uploader] = [
            "username" => $uploader,
            "count" => 0,
            "cover" => $cover
        ];

    }

    $playlistUsers[$uploader]["count"]++;

    if (
        $playlistUsers[$uploader]["cover"] === "" &&
        $cover !== ""
    ) {
        $playlistUsers[$uploader]["cover"] = $cover;
    }

}

/* =========================
   PAGE FILTERS
========================= */

$playlistParam = isset($_GET["playlist"])
    ? trim((string)$_GET["playlist"])
    : null;

$showLikedMusic = isset($_GET["liked"]);
$showSavedMusic = isset($_GET["saved"]);

$musicSearch = trim((string)($_GET["music_search"] ?? ""));

$isTrackView = (
    $playlistParam !== null ||
    $showLikedMusic ||
    $showSavedMusic ||
    $musicSearch !== ""
);

/* =========================
   BUILD SELECTED TRACK LIST
========================= */

$visibleMusics = [];

if ($isTrackView) {

    foreach ($musics as $song) {

        $file = (string)($song["file"] ?? "");

        if ($file === "") {
            continue;
        }

        /* USER PLAYLIST */

        if (
            $playlistParam !== null &&
            $playlistParam !== "all"
        ) {

            $uploader = trim((string)($song["uploader"] ?? ""));

            if ($uploader !== $playlistParam) {
                continue;
            }

        }

        /* LIKED */

        if (
            $showLikedMusic &&
            !in_array($file, $userLikedMusic, true)
        ) {
            continue;
        }

        /* SAVED */

        if (
            $showSavedMusic &&
            !in_array($file, $userSavedMusic, true)
        ) {
            continue;
        }

        /* SEARCH */

        if ($musicSearch !== "") {

            $searchText =
                ($song["title"] ?? "") . " " .
                ($song["artist"] ?? "") . " " .
                ($song["uploader"] ?? "");

            if (
                stripos($searchText, $musicSearch) === false
            ) {
                continue;
            }

        }

        $visibleMusics[] = $song;

    }

}

/* =========================
   PLAYER QUEUE
========================= */

$playerQueue = $isTrackView
    ? array_values($visibleMusics)
    : array_values($musics);

/* =========================
   PLAYER CONTEXT
========================= */

if (!$isTrackView || $playlistParam === "all") {

    $playerContext = "music:all";

} else {

    $contextData = json_encode([
        "playlist" => $playlistParam,
        "liked" => $showLikedMusic,
        "saved" => $showSavedMusic,
        "search" => $musicSearch
    ]);

    $playerContext = "music:view:" . sha1((string)$contextData);

}

/* =========================
   TITLES
========================= */

$pageTitle = "Music Library";
$pageSubtitle = "Discover and enjoy your music.";

if ($showLikedMusic) {

    $pageTitle = "Liked Songs";
    $pageSubtitle = "Your favorite tracks.";

} elseif ($showSavedMusic) {

    $pageTitle = "Saved Songs";
    $pageSubtitle = "Your saved music collection.";

} elseif ($musicSearch !== "") {

    $pageTitle = "Search Results";
    $pageSubtitle = "Music matching your search.";

} elseif ($playlistParam === "all") {

    $pageTitle = "All Music";
    $pageSubtitle = "Every song in the library.";

} elseif ($playlistParam !== null) {

    $pageTitle = $playlistParam . "'s Playlist";
    $pageSubtitle = "Music uploaded by " . $playlistParam . ".";

}

/* =========================
   PAGE URL
========================= */

$pageUrl = basename($_SERVER["PHP_SELF"] ?? "music.php");

$playerQueueJson = json_encode(
    $playerQueue,
    JSON_UNESCAPED_UNICODE |
    JSON_HEX_TAG |
    JSON_HEX_APOS |
    JSON_HEX_AMP |
    JSON_HEX_QUOT
);

if ($playerQueueJson === false) {
    $playerQueueJson = "[]";
}

?>

<!DOCTYPE html>
<html lang="en" dir="rtl">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title><?php echo htmlspecialchars($pageTitle); ?></title>

<link rel="stylesheet" href="./music.css?v=<?php echo file_exists(__DIR__ . '/music.css') ? filemtime(__DIR__ . '/music.css') : time(); ?>">

</head>

<body class="<?php echo htmlspecialchars($theme); ?>">

<div class="container">

<main class="music-container">

    <?php if ($musicDbError) { ?>
        <div style="margin:15px 0;padding:14px 16px;border-radius:12px;background:rgba(239,68,68,.12);border:1px solid rgba(239,68,68,.3);color:#f87171;line-height:1.8;font-size:13px;">
            Could not load music data from the database. Please check the MySQL connection.
        </div>
    <?php } ?>

    <!-- HEADER -->

    <header class="music-header">

        <div class="music-heading">

            <div class="music-heading-icon">
                ♪
            </div>

            <div>
                <h1>Music Library</h1>
                <p>Your personal music space</p>
            </div>

        </div>

    </header>

    <!-- SEARCH -->

    <form
        class="music-search"
        method="get"
        action="<?php echo htmlspecialchars($pageUrl); ?>"
    >

        <?php if ($playlistParam !== null) { ?>

            <input
                type="hidden"
                name="playlist"
                value="<?php echo htmlspecialchars($playlistParam); ?>"
            >

        <?php } ?>

        <?php if ($showLikedMusic) { ?>
            <input type="hidden" name="liked" value="1">
        <?php } ?>

        <?php if ($showSavedMusic) { ?>
            <input type="hidden" name="saved" value="1">
        <?php } ?>

        <div class="music-search-icon">
            <svg viewBox="0 0 24 24" fill="none">
                <circle cx="11" cy="11" r="6.5"
                    stroke="currentColor" stroke-width="2"/>
                <path d="M16 16L20.5 20.5"
                    stroke="currentColor" stroke-width="2"
                    stroke-linecap="round"/>
            </svg>
        </div>

        <input
            type="text"
            name="music_search"
            placeholder="Search songs, artists..."
            value="<?php echo htmlspecialchars($musicSearch); ?>"
            autocomplete="off"
        >

        <button type="submit" aria-label="Search">
            <svg viewBox="0 0 24 24" fill="none">
                <circle cx="11" cy="11" r="6.5"
                    stroke="currentColor" stroke-width="2"/>
                <path d="M16 16L20.5 20.5"
                    stroke="currentColor" stroke-width="2"
                    stroke-linecap="round"/>
            </svg>
            <span>Search</span>
        </button>

    </form>

    <!-- QUICK LINKS -->

    <nav class="music-shortcuts">

        <a
            href="<?php echo htmlspecialchars($pageUrl); ?>"
            class="<?php echo !$isTrackView ? 'active' : ''; ?>"
        >
            <span>▦</span>
            Playlists
        </a>

        <a
            href="<?php echo htmlspecialchars($pageUrl); ?>?liked=1"
            class="<?php echo $showLikedMusic ? 'active' : ''; ?>"
        >
            <span>♥</span>
            Liked
        </a>

        <a
            href="<?php echo htmlspecialchars($pageUrl); ?>?saved=1"
            class="<?php echo $showSavedMusic ? 'active' : ''; ?>"
        >
            <span>▣</span>
            Saved
        </a>

    </nav>

    <?php if (!$isTrackView) { ?>

        <section class="music-section-heading">

            <div>
                <h2>Your Playlists</h2>
                <p>Choose a playlist to explore its songs</p>
            </div>

            <span class="music-total">
                <?php echo count($musics); ?> Tracks
            </span>

        </section>

        <div class="playlist-grid">

            <a
                class="playlist-card all-playlist"
                href="<?php echo htmlspecialchars($pageUrl); ?>?playlist=all"
            >

                <div class="playlist-art">

                    <?php if ($allPlaylistCover !== "") { ?>

                        <img
                            src="<?php echo htmlspecialchars($allPlaylistCover); ?>"
                            alt="All Music"
                        >

                    <?php } ?>

                    <div class="playlist-art-overlay">

                        <span class="playlist-type">YOUR LIBRARY</span>

                        <span class="playlist-art-icon">♫</span>

                    </div>

                </div>

                <div class="playlist-info">

                    <h3>All Music</h3>

                    <p>Every song in one place</p>

                    <div class="playlist-meta">
                        <span>♫</span>
                        <?php echo count($musics); ?> Songs
                    </div>

                </div>

                <div class="playlist-play">
                    ▶
                </div>

            </a>

            <?php foreach ($playlistUsers as $userPlaylist) { ?>

                <a
                    class="playlist-card"
                    href="<?php echo htmlspecialchars($pageUrl); ?>?playlist=<?php echo rawurlencode($userPlaylist["username"]); ?>"
                >

                    <div class="playlist-art">

                        <?php if ($userPlaylist["cover"] !== "") { ?>

                            <img
                                src="<?php echo htmlspecialchars($userPlaylist["cover"]); ?>"
                                alt=""
                            >

                        <?php } ?>

                        <div class="playlist-art-overlay">

                            <span class="playlist-type">
                                USER COLLECTION
                            </span>

                            <span class="playlist-art-icon">
                                ♫
                            </span>

                        </div>

                    </div>

                    <div class="playlist-info">

                        <h3>
                            <?php echo htmlspecialchars($userPlaylist["username"]); ?>
                        </h3>

                        <p>Uploaded by this user</p>

                        <div class="playlist-meta">
                            <span>♫</span>
                            <?php echo $userPlaylist["count"]; ?> Songs
                        </div>

                    </div>

                    <div class="playlist-play">
                        ▶
                    </div>

                </a>

            <?php } ?>

        </div>

        <?php if (count($musics) === 0) { ?>

            <div class="music-empty">
                <div class="empty-icon">♫</div>
                <h2>No Music Yet</h2>
                <p>Your music library is currently empty</p>
            </div>

        <?php } ?>

    <?php } else { ?>

        <a
            class="back-to-playlists"
            href="<?php echo htmlspecialchars($pageUrl); ?>"
        >
            <span>←</span>
            Back to Playlists
        </a>

        <section class="selected-playlist-header">

            <div class="selected-playlist-art">

                <?php

                $selectedCover = "";

                if ($visibleMusics) {

                    foreach ($visibleMusics as $coverSong) {

                        $selectedCover = getMusicCover($coverSong);

                        if ($selectedCover !== "") {
                            break;
                        }

                    }

                }

                ?>

                <?php if ($selectedCover !== "") { ?>

                    <img
                        src="<?php echo htmlspecialchars($selectedCover); ?>"
                        alt=""
                    >

                <?php } else { ?>

                    <span>♫</span>

                <?php } ?>

            </div>

            <div class="selected-playlist-info">

                <span class="playlist-type">MUSIC COLLECTION</span>

                <h2>
                    <?php echo htmlspecialchars($pageTitle); ?>
                </h2>

                <p>
                    <?php echo htmlspecialchars($pageSubtitle); ?>
                </p>

                <span class="selected-track-count">
                    <?php echo count($visibleMusics); ?> Songs
                </span>

            </div>

        </section>

        <section class="music-track-section">

            <div class="track-section-heading">

                <h2>Tracks</h2>

                <span>
                    <?php echo count($visibleMusics); ?> songs
                </span>

            </div>

            <?php if (count($visibleMusics) === 0) { ?>

                <div class="music-empty">

                    <div class="empty-icon">♫</div>

                    <h2>No Songs Found</h2>

                    <p>
                        There are no songs in this collection yet.
                    </p>

                </div>

            <?php } else { ?>

                <div class="song-list">

                    <?php foreach ($visibleMusics as $index => $song) {

                        $file = (string)$song["file"];
                        $title = $song["title"] ?? "Untitled";
                        $artist = $song["artist"] ?? "Unknown Artist";
                        $likes = $song["likes"] ?? 0;
                        $cover = getMusicCover($song);

                        $isLiked = in_array($file, $userLikedMusic, true);
                        $isSaved = in_array($file, $userSavedMusic, true);

                        $fileArgument = htmlspecialchars(
                            json_encode($file),
                            ENT_QUOTES,
                            "UTF-8"
                        );

                    ?>

                        <article class="song-row">

                            <div class="song-cover-wrapper">

                                <?php if ($cover !== "") { ?>

                                    <img
                                        class="song-cover"
                                        src="<?php echo htmlspecialchars($cover); ?>"
                                        alt=""
                                        loading="lazy"
                                    >

                                <?php } else { ?>

                                    <div class="song-cover song-cover-fallback">
                                        ♪
                                    </div>

                                <?php } ?>

                            </div>

                            <div class="song-info">

                                <div class="song-name">
                                    <?php echo htmlspecialchars($title); ?>
                                </div>

                                <div class="song-artist">
                                    <?php echo htmlspecialchars($artist); ?>
                                </div>

                                <div class="song-likes">
                                    ♥ <?php echo (int)$likes; ?>
                                </div>

                            </div>

                            <div class="song-buttons">

                                <button
                                    type="button"
                                    class="play-song"
                                    onclick="playMusic(<?php echo (int)$index; ?>)"
                                    aria-label="Play"
                                    title="Play"
                                >
                                    ▶
                                </button>

                                <button
                                    type="button"
                                    class="like-btn"
                                    data-liked="<?php echo $isLiked ? 'true' : 'false'; ?>"
                                    onclick="likeMusic(<?php echo $fileArgument; ?>, this)"
                                    aria-label="Like"
                                    title="Like"
                                >
                                    <?php echo $isLiked ? "♥" : "♡"; ?>
                                </button>

                                <button
                                    type="button"
                                    class="save-btn"
                                    data-saved="<?php echo $isSaved ? 'true' : 'false'; ?>"
                                    onclick="saveMusic(<?php echo $fileArgument; ?>, this)"
                                    aria-label="Save"
                                    title="Save"
                                >

                                    <?php if ($isSaved) { ?>

                                        <svg
                                            class="save-icon"
                                            viewBox="0 0 24 24"
                                            fill="currentColor"
                                        >
                                            <path d="M5 3.5C5 2.67 5.67 2 6.5 2h11c.83 0 1.5.67 1.5 1.5V22l-7-4.8L5 22V3.5Z"/>
                                        </svg>

                                    <?php } else { ?>

                                        <svg
                                            class="save-icon"
                                            viewBox="0 0 24 24"
                                            fill="none"
                                        >
                                            <path
                                                d="M6.5 3h11c.83 0 1.5.67 1.5 1.5V21l-7-4.8L5.5 21V4.5C5.5 3.67 5.67 3 6.5 3Z"
                                                stroke="currentColor"
                                                stroke-width="2"
                                                stroke-linecap="round"
                                                stroke-linejoin="round"
                                            />
                                        </svg>

                                    <?php } ?>

                                </button>

                                <a
                                    class="download-btn"
                                    href="music/<?php echo rawurlencode(basename($file)); ?>"
                                    download
                                    aria-label="Download"
                                    title="Download"
                                >
                                    <svg viewBox="0 0 24 24" fill="none">
                                        <path
                                            d="M12 3v12m0 0 5-5m-5 5-5-5M5 17v3h14v-3"
                                            stroke="currentColor"
                                            stroke-width="2"
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                        />
                                    </svg>
                                </a>

                            </div>

                        </article>

                    <?php } ?>

                </div>

            <?php } ?>

        </section>

    <?php } ?>

</main>

</div>

<?php include "music-player.php"; ?>

<?php include "bottom-nav.php"; ?>

<script>

window.musicCsrfToken = <?php echo json_encode($musicCsrfToken); ?>;

window.musicPageList = <?php echo $playerQueueJson; ?>;

window.musicPlaylistContext = <?php echo json_encode($playerContext); ?>;

</script>

<script src="music.js"></script>
<script src="music-persistence.js"></script>

<script>

/* =========================
   LIKE MUSIC
========================= */

function likeMusic(file, button) {

    const body = new URLSearchParams({
        file: file,
        csrf_token: window.musicCsrfToken
    });

    fetch("like_music.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded"
        },
        body: body.toString()
    })
    .then(response => response.json())
    .then(data => {

        if (!data.ok) {
            throw new Error(data.message || "Like request failed");
        }

        const row = button.closest(".song-row");
        const count = row ? row.querySelector(".song-likes") : null;

        if (count) {
            count.textContent = "♥ " + data.likes;
        }

        button.dataset.liked = data.liked ? "true" : "false";
        button.textContent = data.liked ? "♥" : "♡";

    })
    .catch(error => {
        console.error(error);
        alert("Could not update like. Please try again.");
    });

}

/* =========================
   SAVE ICONS
========================= */

function bookmarkOutline() {

    return `
        <svg class="save-icon" viewBox="0 0 24 24" fill="none">
            <path
                d="M6.5 3h11c.83 0 1.5.67 1.5 1.5V21l-7-4.8L5.5 21V4.5C5.5 3.67 5.67 3 6.5 3Z"
                stroke="currentColor"
                stroke-width="2"
                stroke-linecap="round"
                stroke-linejoin="round"
            />
        </svg>
    `;

}

function bookmarkFilled() {

    return `
        <svg class="save-icon" viewBox="0 0 24 24" fill="currentColor">
            <path d="M5 3.5C5 2.67 5.67 2 6.5 2h11c.83 0 1.5.67 1.5 1.5V22l-7-4.8L5 22V3.5Z"/>
        </svg>
    `;

}

/* =========================
   SAVE MUSIC
========================= */

function saveMusic(file, button) {

    const body = new URLSearchParams({
        file: file,
        csrf_token: window.musicCsrfToken
    });

    fetch("save_music.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded"
        },
        body: body.toString()
    })
    .then(response => response.json())
    .then(data => {

        if (!data.ok) {
            throw new Error(data.message || "Save request failed");
        }

        button.dataset.saved = data.saved ? "true" : "false";

        button.innerHTML = data.saved
            ? bookmarkFilled()
            : bookmarkOutline();

    })
    .catch(error => {
        console.error(error);
        alert("Could not update saved songs. Please try again.");
    });

}

/* =========================
   MOBILE CLICK FIX
========================= */

document.addEventListener("touchend", function(event) {

    const element = event.target.closest(
        "a, button, [role='button']"
    );

    if (element) {

        requestAnimationFrame(function() {

            if (document.activeElement === element) {
                element.blur();
            }

        });

    }

}, {passive: true});

document.addEventListener("click", function(event) {

    const element = event.target.closest(
        "a, button, [role='button']"
    );

    if (element) {

        requestAnimationFrame(function() {

            if (document.activeElement === element) {
                element.blur();
            }

        });

    }

});

</script>

</body>
</html>
