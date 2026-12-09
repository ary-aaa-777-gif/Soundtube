<?php

if (isset($musicPlayerLoaded) && $musicPlayerLoaded) {
    return;
}

$musicPlayerLoaded = true;

?>

<div id="music-player" class="music-player" role="region" aria-label="Music player">

    <div class="player-cover">
        <img
            id="player-cover-img"
            src="music-covers/default.png"
            alt="Current track cover"
        >
        <span class="player-cover-glow"></span>
    </div>

    <div class="player-main">

        <div class="player-info">

            <div class="player-eyebrow">
                NOW PLAYING
            </div>

            <div id="player-title">
                No Music
            </div>

            <div id="player-artist">
                Choose a track to start listening
            </div>

        </div>

        <div class="player-progress">

            <span id="current-time">0:00</span>

            <input
                type="range"
                id="music-progress"
                value="0"
                min="0"
                max="100"
                step="0.1"
                aria-label="Seek through track"
            >

            <span id="duration">0:00</span>

        </div>

    </div>

    <div class="player-controls">

        <button
            type="button"
            class="player-skip"
            onclick="previousMusic()"
            aria-label="Previous track"
            title="Previous"
        >
            ⏮
        </button>

        <button
            type="button"
            id="play-btn"
            class="player-play"
            onclick="toggleMusic()"
            aria-label="Play"
            title="Play"
        >
            ▶
        </button>

        <button
            type="button"
            class="player-skip"
            onclick="nextMusic()"
            aria-label="Next track"
            title="Next"
        >
            ⏭
        </button>

    </div>

    <audio id="main-audio" preload="metadata"></audio>

</div>

<link rel="stylesheet" href="music.css">
<link rel="stylesheet" href="music-player-modern.css">