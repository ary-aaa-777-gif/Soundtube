
(function () {
    "use strict";

    const STORAGE_KEY = "soundtube_music_state";
    const audio = document.getElementById("main-audio");

    if (!audio) {
        return;
    }

    let lastSaveTime = 0;
    let pausedForOtherAudio = false;

    function getSongList() {
        return Array.isArray(window.musicPageList)
            ? window.musicPageList
            : [];
    }

    function getCurrentSong() {
        if (typeof window.getCurrentMusic === "function") {
            return window.getCurrentMusic();
        }

        return null;
    }

    function saveCurrentState(force) {
        try {
            const now = Date.now();

            if (!force && now - lastSaveTime < 5000) {
                return;
            }

            const song = getCurrentSong();

            if (!song) {
                return;
            }

            const state = {
                id: String(song.id || ""),
                file: String(song.file || ""),
                title: String(song.title || ""),
                artist: String(song.artist || ""),
                cover: String(song.cover || ""),
                time: Number(audio.currentTime) || 0,
                playing: !audio.paused,
                savedAt: now
            };

            localStorage.setItem(
                STORAGE_KEY,
                JSON.stringify(state)
            );

            lastSaveTime = now;

        } catch (error) {
            console.warn(
                "SoundTube: Could not save music state.",
                error
            );
        }
    }

    function findSongIndex(state) {
        const list = getSongList();

        return list.findIndex(function (song) {
            if (
                state.id &&
                String(song.id || "") === state.id
            ) {
                return true;
            }

            return (
                state.file &&
                String(song.file || "") === state.file
            );
        });
    }

    function restoreState() {
        let state;

        try {
            const raw = localStorage.getItem(STORAGE_KEY);

            if (!raw) {
                return;
            }

            state = JSON.parse(raw);

            if (
                !state ||
                (!state.id && !state.file)
            ) {
                return;
            }

        } catch (error) {
            console.warn(
                "SoundTube: Invalid saved music state.",
                error
            );
            return;
        }

        const index = findSongIndex(state);

        if (index < 0) {
            return;
        }

        if (typeof window.playMusic !== "function") {
            return;
        }

        let restored = false;

        function restorePosition() {
            if (restored) {
                return;
            }

            restored = true;

            const savedTime = Number(state.time) || 0;

            if (
                Number.isFinite(audio.duration) &&
                savedTime >= 0 &&
                savedTime < audio.duration
            ) {
                try {
                    audio.currentTime = savedTime;
                } catch (error) {
                    console.warn(
                        "SoundTube: Could not restore playback position.",
                        error
                    );
                }
            }

            if (state.playing) {
                const result = audio.play();

                if (
                    result &&
                    typeof result.catch === "function"
                ) {
                    result.catch(function (error) {
                        console.info(
                            "SoundTube: Browser requires user interaction to resume playback.",
                            error
                        );
                    });
                }
            } else {
                audio.pause();
            }
        }

        audio.addEventListener(
            "loadedmetadata",
            restorePosition,
            { once: true }
        );

        window.playMusic(index);

        /*
         * Do not leave a previously paused song playing
         * just because playMusic initializes the audio element.
         */
        if (!state.playing) {
            audio.pause();
        }

        if (audio.readyState >= 1) {
            restorePosition();
        }
    }

    /*
     * Save playback position periodically.
     */
    audio.addEventListener("timeupdate", function () {
        if (!audio.paused) {
            saveCurrentState(false);
        }
    });

    audio.addEventListener("pause", function () {
        saveCurrentState(true);
    });

    audio.addEventListener("play", function () {
        saveCurrentState(true);
    });

    window.addEventListener("pagehide", function () {
        saveCurrentState(true);
    });

    window.addEventListener("beforeunload", function () {
        saveCurrentState(true);
    });

    /*
     * Pause SoundTube music if another audio element starts.
     * Video playback is already handled by music.js.
     */
    document.addEventListener("play", function (event) {
        const target = event.target;

        if (
            target &&
            target.tagName === "AUDIO" &&
            target !== audio &&
            !audio.paused
        ) {
            pausedForOtherAudio = true;
            audio.pause();
        }
    }, true);

    function resumeAfterOtherAudio() {
        if (!pausedForOtherAudio) {
            return;
        }

        const otherAudios = document.querySelectorAll("audio");

        let anotherAudioPlaying = false;

        otherAudios.forEach(function (item) {
            if (
                item !== audio &&
                !item.paused &&
                !item.ended
            ) {
                anotherAudioPlaying = true;
            }
        });

        if (anotherAudioPlaying) {
            return;
        }

        pausedForOtherAudio = false;

        const result = audio.play();

        if (
            result &&
            typeof result.catch === "function"
        ) {
            result.catch(function (error) {
                console.info(
                    "SoundTube: Music could not resume automatically.",
                    error
                );
            });
        }
    }

    document.addEventListener(
        "pause",
        function (event) {
            if (
                event.target &&
                event.target.tagName === "AUDIO" &&
                event.target !== audio
            ) {
                resumeAfterOtherAudio();
            }
        },
        true
    );

    document.addEventListener(
        "ended",
        function (event) {
            if (
                event.target &&
                event.target.tagName === "AUDIO" &&
                event.target !== audio
            ) {
                resumeAfterOtherAudio();
            }
        },
        true
    );

    restoreState();

})();
