
/* =========================================================
   SOUNDTUBE MUSIC PLAYER
   MySQL compatible - Mobile friendly
   File: music.js
========================================================= */

(function () {
    "use strict";

    // -----------------------------------------------------
    // DATA
    // -----------------------------------------------------

    const musicList = Array.isArray(window.musicPageList)
        ? window.musicPageList
        : [];

    const playlistContext = window.musicPlaylistContext || "music:all";

    const audio = document.getElementById("main-audio");

    const titleBox = document.getElementById("player-title");
    const artistBox = document.getElementById("player-artist");
    const coverBox = document.getElementById("player-cover-img");

    const playBtn = document.getElementById("play-btn");
    const progress = document.getElementById("music-progress");

    const currentTimeBox = document.getElementById("current-time");
    const durationBox = document.getElementById("duration");

    if (!audio) {
        console.error("SoundTube: Audio element not found.");
        return;
    }

    let currentMusicIndex = -1;
    let pausedForVideo = false;
    let wasPlayingBeforeVideo = false;

    // -----------------------------------------------------
    // PATH HANDLING
    // -----------------------------------------------------

    function normalizeMediaPath(value, folder) {
        if (!value) return "";

        let path = String(value).trim();

        path = path.replace(/\\/g, "/");
        path = path.replace(/^\.\/+/, "");
        path = path.replace(/^\/+/, "");

        const prefix = folder + "/";

        if (!path.toLowerCase().startsWith(prefix.toLowerCase())) {
            path = prefix + path;
        }

        return path.split("/").map(function (part) {
            return encodeURIComponent(decodeURIComponentSafe(part));
        }).join("/");
    }

    function decodeURIComponentSafe(value) {
        try {
            return decodeURIComponent(value);
        } catch (error) {
            return value;
        }
    }

    function getSongURL(song) {
        if (!song || !song.file) return "";

        return normalizeMediaPath(song.file, "music");
    }

    function getCoverURL(song) {
        if (!song || !song.cover) return "";

        return normalizeMediaPath(song.cover, "music-covers");
    }

    // -----------------------------------------------------
    // HELPERS
    // -----------------------------------------------------

    function formatTime(seconds) {
        if (!Number.isFinite(seconds) || seconds < 0) {
            return "0:00";
        }

        const minutes = Math.floor(seconds / 60);
        const remainingSeconds = Math.floor(seconds % 60);

        return minutes + ":" + String(remainingSeconds).padStart(2, "0");
    }

    function updatePlayButton(playing) {
        if (!playBtn) return;

        playBtn.textContent = playing ? "❚❚" : "▶";
        playBtn.setAttribute("aria-label", playing ? "Pause" : "Play");
    }

    function updatePlayerInfo(song) {
        if (!song) return;

        if (titleBox) {
            titleBox.textContent = song.title || "Unknown title";
        }

        if (artistBox) {
            artistBox.textContent = song.artist || "Unknown artist";
        }

        if (coverBox) {
            const coverURL = getCoverURL(song);

            if (coverURL) {
                coverBox.onerror = function () {
                    this.onerror = null;
                    this.removeAttribute("src");
                };

                coverBox.src = coverURL;
            } else {
                coverBox.removeAttribute("src");
            }
        }
    }

    function saveMusicState() {
        try {
            if (currentMusicIndex < 0 || !musicList[currentMusicIndex]) {
                return;
            }

            const song = musicList[currentMusicIndex];

            const state = {
                context: playlistContext,
                id: song.id || "",
                file: song.file || "",
                time: audio.currentTime || 0,
                playing: !audio.paused
            };

            localStorage.setItem("soundtube_music_state", JSON.stringify(state));

        } catch (error) {
            console.warn("Could not save music state:", error);
        }
    }

    function findSongIndex(id, file) {
        return musicList.findIndex(function (song) {
            if (id && String(song.id) === String(id)) {
                return true;
            }

            if (file && String(song.file) === String(file)) {
                return true;
            }

            return false;
        });
    }

    // -----------------------------------------------------
    // PLAY MUSIC
    // -----------------------------------------------------

    function playMusic(index) {
        index = Number(index);

        if (!Number.isInteger(index) || index < 0 || index >= musicList.length) {
            console.error("SoundTube: Invalid music index:", index);
            return;
        }

        const song = musicList[index];
        const songURL = getSongURL(song);

        if (!songURL) {
            console.error("SoundTube: Music file path is empty.", song);
            return;
        }

        currentMusicIndex = index;

        updatePlayerInfo(song);

        audio.pause();
        audio.removeAttribute("src");
        audio.load();

        audio.src = songURL;
        audio.load();

        updatePlayButton(false);

        try {
            const playPromise = audio.play();

            if (playPromise && typeof playPromise.then === "function") {
                playPromise.then(function () {
                    updatePlayButton(true);
                    saveMusicState();
                }).catch(function (error) {
                    updatePlayButton(false);

                    console.error("SoundTube playback error:", error);
                    console.error("Music URL:", songURL);
                });
            }

        } catch (error) {
            console.error("SoundTube playback error:", error);
            console.error("Music URL:", songURL);
        }

        saveMusicState();
    }

    // -----------------------------------------------------
    // PLAY / PAUSE
    // -----------------------------------------------------

    function toggleMusic() {
        if (audio.paused) {
            if (!audio.src && musicList.length > 0) {
                playMusic(currentMusicIndex >= 0 ? currentMusicIndex : 0);
                return;
            }

            const result = audio.play();

            if (result && typeof result.catch === "function") {
                result.catch(function (error) {
                    console.error("Music play error:", error);
                });
            }

        } else {
            audio.pause();
        }
    }

    // -----------------------------------------------------
    // NEXT / PREVIOUS
    // -----------------------------------------------------

    function nextMusic() {
        if (!musicList.length) return;

        let nextIndex = currentMusicIndex + 1;

        if (nextIndex >= musicList.length) {
            nextIndex = 0;
        }

        playMusic(nextIndex);
    }

    function previousMusic() {
        if (!musicList.length) return;

        if (audio.currentTime > 3) {
            audio.currentTime = 0;
            return;
        }

        let previousIndex = currentMusicIndex - 1;

        if (previousIndex < 0) {
            previousIndex = musicList.length - 1;
        }

        playMusic(previousIndex);
    }

    // -----------------------------------------------------
    // RESTORE PLAYER
    // -----------------------------------------------------

    function restoreMusic() {
        try {
            const saved = localStorage.getItem("soundtube_music_state");

            if (!saved) return;

            const state = JSON.parse(saved);

            if (!state || state.context !== playlistContext) {
                return;
            }

            const index = findSongIndex(state.id, state.file);

            if (index < 0) return;

            currentMusicIndex = index;

            const song = musicList[index];
            const songURL = getSongURL(song);

            if (!songURL) return;

            updatePlayerInfo(song);

            audio.src = songURL;
            audio.load();

            audio.addEventListener("loadedmetadata", function restorePosition() {
                audio.removeEventListener("loadedmetadata", restorePosition);

                const savedTime = Number(state.time) || 0;

                if (
                    Number.isFinite(audio.duration) &&
                    savedTime >= 0 &&
                    savedTime < audio.duration
                ) {
                    audio.currentTime = savedTime;
                }

                // Do not autoplay automatically.
                updatePlayButton(false);

            }, { once: true });

        } catch (error) {
            console.warn("Could not restore music:", error);
        }
    }

    // -----------------------------------------------------
    // AUDIO EVENTS
    // -----------------------------------------------------

    audio.addEventListener("play", function () {
        updatePlayButton(true);
        saveMusicState();
    });

    audio.addEventListener("pause", function () {
        updatePlayButton(false);
        saveMusicState();
    });

    audio.addEventListener("timeupdate", function () {
        if (currentTimeBox) {
            currentTimeBox.textContent = formatTime(audio.currentTime);
        }

        if (durationBox) {
            durationBox.textContent = formatTime(audio.duration);
        }

        if (progress && Number.isFinite(audio.duration) && audio.duration > 0) {
            progress.value = (audio.currentTime / audio.duration) * 100;
        }
    });

    audio.addEventListener("loadedmetadata", function () {
        if (durationBox) {
            durationBox.textContent = formatTime(audio.duration);
        }
    });

    audio.addEventListener("ended", function () {
        nextMusic();
    });

    audio.addEventListener("error", function () {
        const song = musicList[currentMusicIndex];

        console.error("SoundTube audio loading error:", audio.error);

        if (song) {
            console.error("Failed music file:", getSongURL(song));
        }

        updatePlayButton(false);
    });

    // -----------------------------------------------------
    // PROGRESS SEEK
    // -----------------------------------------------------

    if (progress) {
        progress.addEventListener("input", function () {
            if (
                Number.isFinite(audio.duration) &&
                audio.duration > 0
            ) {
                audio.currentTime =
                    (Number(progress.value) / 100) * audio.duration;
            }
        });
    }

    // -----------------------------------------------------
    // VIDEO INTEGRATION
    // -----------------------------------------------------

    function pauseMusicForVideo() {
        if (!audio.paused) {
            wasPlayingBeforeVideo = true;
            pausedForVideo = true;
            audio.pause();
        } else {
            wasPlayingBeforeVideo = false;
        }
    }

    function resumeMusicAfterVideo() {
        if (!pausedForVideo || !wasPlayingBeforeVideo) {
            pausedForVideo = false;
            return;
        }

        pausedForVideo = false;

        const result = audio.play();

        if (result && typeof result.catch === "function") {
            result.catch(function (error) {
                console.warn("Music could not resume after video:", error);
            });
        }
    }

    document.addEventListener("play", function (event) {
        const target = event.target;

        if (
            target &&
            target.tagName === "VIDEO"
        ) {
            pauseMusicForVideo();
        }
    }, true);

    document.addEventListener("pause", function (event) {
        const target = event.target;

        if (
            target &&
            target.tagName === "VIDEO"
        ) {
            const videos = document.querySelectorAll("video");

            let anotherVideoPlaying = false;

            videos.forEach(function (video) {
                if (video !== target && !video.paused && !video.ended) {
                    anotherVideoPlaying = true;
                }
            });

            if (!anotherVideoPlaying) {
                resumeMusicAfterVideo();
            }
        }
    }, true);

    document.addEventListener("ended", function (event) {
        if (
            event.target &&
            event.target.tagName === "VIDEO"
        ) {
            resumeMusicAfterVideo();
        }
    }, true);

    // -----------------------------------------------------
    // GLOBAL FUNCTIONS
    // -----------------------------------------------------

    window.playMusic = playMusic;
    window.toggleMusic = toggleMusic;
    window.nextMusic = nextMusic;
    window.previousMusic = previousMusic;

    window.pauseMusicForVideo = pauseMusicForVideo;
    window.resumeMusicAfterVideo = resumeMusicAfterVideo;

    window.getCurrentMusicIndex = function () {
        return currentMusicIndex;
    };

    window.getCurrentMusic = function () {
        return currentMusicIndex >= 0
            ? musicList[currentMusicIndex]
            : null;
    };

    // -----------------------------------------------------
    // START
    // -----------------------------------------------------

    restoreMusic();

    console.log("SoundTube music player loaded successfully.");

})();
