
<?php
if (!isset($pdo) || !($pdo instanceof PDO)) {
    require_once __DIR__ . "/auth.php";
}

$panelPlayerTracks = [];

try {
    $stmt = $pdo->query(
        "SELECT
            id,
            file,
            title,
            artist,
            cover_path AS cover
         FROM music_tracks
         ORDER BY created_at ASC, id ASC"
    );

    $panelPlayerTracks = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!is_array($panelPlayerTracks)) {
        $panelPlayerTracks = [];
    }

} catch (Throwable $e) {
    error_log("[SoundTube Panel Player] " . $e->getMessage());
    $panelPlayerTracks = [];
}

$panelPlayerJson = json_encode(
    $panelPlayerTracks,
    JSON_UNESCAPED_UNICODE |
    JSON_HEX_TAG |
    JSON_HEX_APOS |
    JSON_HEX_AMP |
    JSON_HEX_QUOT
);

if ($panelPlayerJson === false) {
    $panelPlayerJson = "[]";
}
?>
<style>
body {
    padding-top: 100px !important;
}

#panelMusicPlayer {
    position: relative;
    z-index: 9999;
}
</style>
<div id="panelMusicPlayer">
    <?php include __DIR__ . "/music-player.php"; ?>
</div>

<script>
window.musicPageList = <?php echo $panelPlayerJson; ?>;
window.musicPlaylistContext = "music:all";
</script>

<script src="music.js"></script>
<script src="music-persistence.js"></script>
