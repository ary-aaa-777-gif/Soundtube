
/* =========================================
   MUSIC PLAYER — PLAYLIST VERSION
========================================= */

(function () {

    "use strict";

    let musicList = Array.isArray(window.musicPageList)
        ? window.musicPageList
        : [];

    let currentMusicIndex = -1;

    const playlistContext = window.musicPlaylistContext || "music:all";

    const audio = document.getElementById("main-audio");

    const titleBox = document.getElementById("player-title");

    const artistBox = document.getElementById("player-artist");

    const coverBox = document.getElementById("player-cover-img");

    const playBtn = document.getElementById("play-btn");

    const progress = document.getElementById("music-progress");

    const currentTimeBox = document.getElementById("current-time");

    const durationBox = document.getElementById("duration");

    let pausedForVideo = false;

    if (!audio) {

        console.log("Music player not found.");

        return;

    }

    /* =========================================
       HELPER FUNCTIONS
    ========================================= */

    function setPlayButton(isPlaying) {

        if (playBtn) {
            playBtn.textContent = isPlaying ? "⏸" : "▶";
        }

    }

    function formatTime(time) {

        if (!Number.isFinite(time) || time < 0) {
            return "0:00";
        }

        const minutes = Math.floor(time / 60);

        const seconds = Math.floor(time % 60);

        return minutes + ":" + String(seconds).padStart(2, "0");

    }

    function getSongURL(song) {

        return "music/" + encodeURIComponent(song.file);

    }

    function getCoverURL(song) {

        if (!song.cover) {
            return "";
        }

        return "music-covers/" + encodeURIComponent(song.cover);

    }

    function updatePlayerInfo(song) {

        if (titleBox) {
            titleBox.textContent = song.title || "Untitled";
        }

        if (artistBox) {
            artistBox.textContent = song.artist || "Unknown Artist";
        }

        if (coverBox) {

            if (song.cover) {
                coverBox.src = getCoverURL(song);
            } else {
                coverBox.removeAttribute("src");
            }

        }

    }

    /* =========================================
       SAVE PLAYER STATE
    ========================================= */

    function saveMusicState(playingOverride) {

        if (currentMusicIndex < 0) {
            return;
        }

        const song = musicList[currentMusicIndex];

        if (!song) {
            return;
        }

        const songID = song.id || song.file;

        localStorage.setItem(
            "currentMusic",
            String(currentMusicIndex)
        );

        localStorage.setItem(
            "currentMusicId",
            String(songID)
        );

        localStorage.setItem(
            "currentMusicContext",
            playlistContext
        );

        localStorage.setItem(
            "musicTime",
            String(audio.currentTime || 0)
        );

        const isPlaying = typeof playingOverride === "boolean"
            ? playingOverride
            : !audio.paused;

        localStorage.setItem(
            "musicPlaying",
            isPlaying ? "true" : "false"
        );

    }

    /* =========================================
       PLAY MUSIC
    ========================================= */

    function playMusic(index) {

        if (!musicList[index]) {
            return;
        }

        currentMusicIndex = index;

        const song = musicList[index];

        updatePlayerInfo(song);

        audio.src = getSongURL(song);

        audio.load();

        audio.play()

            .then(function () {

                setPlayButton(true);

                saveMusicState(true);

                localStorage.removeItem("musicPausedForVideo");

                pausedForVideo = false;

            })

            .catch(function (error) {

                console.log("Playback error:", error);

                setPlayButton(false);

                saveMusicState(false);

            });

    }

    /* =========================================
       PLAY / PAUSE
    ========================================= */

    function toggleMusic() {

        if (audio.paused) {

            if (currentMusicIndex < 0 && musicList.length > 0) {

                playMusic(0);

                return;

            }

            audio.play()

                .then(function () {

                    setPlayButton(true);

                    saveMusicState(true);

                })

                .catch(function (error) {

                    console.log("Playback error:", error);

                });

        } else {

            audio.pause();

            setPlayButton(false);

            saveMusicState(false);

        }

    }

    /* =========================================
       NEXT TRACK
    ========================================= */

    function nextMusic() {

        if (musicList.length === 0) {
            return;
        }

        currentMusicIndex++;

        if (currentMusicIndex >= musicList.length) {
            currentMusicIndex = 0;
        }

        playMusic(currentMusicIndex);

    }

    /* =========================================
       PREVIOUS TRACK
    ========================================= */

    function previousMusic() {

        if (musicList.length === 0) {
            return;
        }

        currentMusicIndex--;

        if (currentMusicIndex < 0) {
            currentMusicIndex = musicList.length - 1;
        }

        playMusic(currentMusicIndex);

    }

    /* =========================================
       RESTORE PLAYER
    ========================================= */

    function restoreMusic() {

        const savedContext = localStorage.getItem(
            "currentMusicContext"
        );

        const savedID = localStorage.getItem(
            "currentMusicId"
        );

        const savedTime = localStorage.getItem(
            "musicTime"
        );

        const wasPlaying = localStorage.getItem(
            "musicPlaying"
        );

        let savedIndex = -1;

        /*
         * Restore by song ID when the same playlist
         * is opened again.
         */

        if (
            savedContext === playlistContext &&
            savedID !== null
        ) {

            savedIndex = musicList.findIndex(function (song) {

                return String(song.id || song.file) === savedID;

            });

        }

        /*
         * Compatibility with old music.js state.
         * The old index was based on the full music.json list.
         */

        else if (
            savedContext === null &&
            playlistContext === "music:all"
        ) {

            const oldIndex = Number(
                localStorage.getItem("currentMusic")
            );

            if (
                Number.isInteger(oldIndex) &&
                oldIndex >= 0 &&
                oldIndex < musicList.length
            ) {

                savedIndex = oldIndex;

            }

        }

        if (
            savedIndex < 0 ||
            !musicList[savedIndex]
        ) {

            return;

        }

        currentMusicIndex = savedIndex;

        const song = musicList[savedIndex];

        updatePlayerInfo(song);

        audio.src = getSongURL(song);

        audio.load();

        const targetTime = Math.max(
            0,
            Number(savedTime) || 0
        );

        audio.addEventListener(

            "loadedmetadata",

            function () {

                if (Number.isFinite(audio.duration)) {

                    audio.currentTime = Math.min(
                        targetTime,
                        audio.duration
                    );

                }

            },

            { once: true }

        );

        if (wasPlaying === "true") {

            audio.play()

                .then(function () {

                    setPlayButton(true);

                })

                .catch(function () {

                    setPlayButton(false);

                });

        } else {

            setPlayButton(false);

        }

    }

    /* =========================================
       AUDIO EVENTS
    ========================================= */

    audio.addEventListener("ended", function () {

        nextMusic();

    });

    audio.addEventListener("play", function () {

        setPlayButton(true);

    });

    audio.addEventListener("pause", function () {

        setPlayButton(false);

    });

    audio.addEventListener("timeupdate", function () {

        if (!Number.isFinite(audio.duration) || audio.duration <= 0) {
            return;
        }

        const percent = (
            audio.currentTime / audio.duration
        ) * 100;

        if (progress) {
            progress.value = percent;
        }

        if (currentTimeBox) {
            currentTimeBox.textContent = formatTime(audio.currentTime);
        }

        if (durationBox) {
            durationBox.textContent = formatTime(audio.duration);
        }

        saveMusicState();

    });

    /* =========================================
       SEEK
    ========================================= */

    if (progress) {

        progress.addEventListener("input", function () {

            if (
                Number.isFinite(audio.duration) &&
                audio.duration > 0
            ) {

                audio.currentTime = (
                    Number(this.value) / 100
                ) * audio.duration;

            }

        });

    }

    /* =========================================
       VIDEO INTEGRATION
    ========================================= */

    function pauseMusicForVideo() {

        if (!audio.paused) {

            pausedForVideo = true;

            audio.pause();

            saveMusicState(true);

            localStorage.setItem(
                "musicPausedForVideo",
                "true"
            );

        }

    }

    function resumeMusicAfterVideo() {

        const shouldResume =
            pausedForVideo ||
            localStorage.getItem("musicPausedForVideo") === "true";

        if (!shouldResume) {
            return;
        }

        pausedForVideo = false;

        localStorage.removeItem("musicPausedForVideo");

        audio.play()

            .then(function () {

                setPlayButton(true);

                saveMusicState(true);

            })

            .catch(function () {

                setPlayButton(false);

                console.log("Waiting for user interaction.");

            });

    }

    /* =========================================
       GLOBAL FUNCTIONS
    ========================================= */

    window.playMusic = playMusic;

    window.toggleMusic = toggleMusic;

    window.nextMusic = nextMusic;

    window.previousMusic = previousMusic;

    window.pauseMusicForVideo = pauseMusicForVideo;

    window.resumeMusicAfterVideo = resumeMusicAfterVideo;

    window.formatTime = formatTime;

    /* =========================================
       START
    ========================================= */

    restoreMusic();

})();
