"use strict";

document.addEventListener("DOMContentLoaded", function () {

    const board = document.getElementById("puzzle-board");

    if (!board) {

        return;
    }

    const musicToggle =
        document.getElementById("music-toggle");

    const soundToggle =
        document.getElementById("sound-toggle");

    const motionToggle =
        document.getElementById("motion-toggle");

    const timer =
        document.getElementById("timer");

    const sessionStatus =
        document.getElementById("session-status");

    const gameMessage =
        document.getElementById("game-message");

    const moveCount =
        document.getElementById("move-count");

    const undosUsed =
        document.getElementById("undos-used");

    const settingsPanel =
        document.querySelector(".settings-panel");

    const puzzlePanel =
        document.querySelector(".puzzle-panel");

    let storage = null;

    try {

        storage = window.localStorage;

    } catch (error) {

        storage = null;
    }

    const audio = new GameAudio({

        storage: storage
    });

    musicToggle.checked = false;

    soundToggle.checked = audio.soundEnabled;

    // Create the volume control.
    const audioControls = document.createElement("div");

    audioControls.className = "audio-controls";

    const volumeLabel = document.createElement("label");

    volumeLabel.htmlFor = "audio-volume";

    volumeLabel.textContent = "Audio Volume";

    const volumeInput = document.createElement("input");

    volumeInput.id = "audio-volume";

    volumeInput.type = "range";

    volumeInput.min = "0";

    volumeInput.max = "100";

    volumeInput.value = String(
        Math.round(audio.volume * 100)
    );

    const volumeValue = document.createElement("output");

    volumeValue.htmlFor = "audio-volume";

    volumeValue.textContent =
        `${volumeInput.value}%`;

    const intensityDisplay =
        document.createElement("p");

    intensityDisplay.className = "music-intensity";

    intensityDisplay.textContent =
        "Music Intensity: Calm";

    const audioStatus = document.createElement("p");

    audioStatus.className = "audio-status";

    audioStatus.setAttribute("role", "status");

    audioStatus.textContent = "Background music is off.";

    audioControls.appendChild(volumeLabel);

    audioControls.appendChild(volumeInput);

    audioControls.appendChild(volumeValue);

    audioControls.appendChild(intensityDisplay);

    audioControls.appendChild(audioStatus);

    motionToggle.closest("label").after(audioControls);

    // Create the victory celebration container.
    const victoryPanel = document.createElement("section");

    victoryPanel.className = "victory-panel";

    victoryPanel.hidden = true;

    const victoryHeading = document.createElement("h2");

    victoryHeading.textContent = "Workshop Restored!";

    const victoryMessage = document.createElement("p");

    const victoryDetails = document.createElement("p");

    victoryDetails.className = "victory-details";

    victoryPanel.appendChild(victoryHeading);

    victoryPanel.appendChild(victoryMessage);

    victoryPanel.appendChild(victoryDetails);

    puzzlePanel.appendChild(victoryPanel);

    const confettiLayer = document.createElement("div");

    confettiLayer.className = "confetti-layer";

    confettiLayer.setAttribute("aria-hidden", "true");

    puzzlePanel.appendChild(confettiLayer);

    let celebrationTimer = null;

    let previousStatus = "ready";

    let previousMoves = 0;

    let previousUndos = 0;

    let previousPositions = new Map();

    let audioUnlocked = false;

    let unlockPromise = null;

    let actionVersion = 0;

    // Read the current session status.
    function getStatus() {

        return sessionStatus.dataset.status || "ready";
    }

    // Convert the displayed timer into milliseconds.
    function getElapsedMs() {

        const parts = timer.textContent
            .trim()
            .split(":")
            .map(Number);

        if (
            parts.length < 2 ||
            parts.some(value => !Number.isFinite(value))
        ) {

            return 0;
        }

        let seconds = 0;

        for (const value of parts) {

            seconds = seconds * 60 + value;
        }

        return seconds * 1000;
    }

    // Respect both browser and application motion preferences.
    function prefersReducedMotion() {

        return motionToggle.checked ||
            document.body.classList.contains(
                "reduced-motion"
            ) ||
            window.matchMedia(
                "(prefers-reduced-motion: reduce)"
            ).matches;
    }

    // Unlock audio only in response to player interaction.
    function unlockAudio() {

        if (
            audioUnlocked &&
            audio.context &&
            audio.context.state === "running"
        ) {

            return Promise.resolve(true);
        }

        if (!unlockPromise) {

            unlockPromise = audio.initialize().then(
                function (success) {

                    audioUnlocked = success;

                    unlockPromise = null;

                    return success;
                }
            );
        }

        return unlockPromise;
    }

    // Allow pointer and keyboard interactions to unlock audio.
    function handleInteraction(event) {

        if (!event.isTrusted) {

            return;
        }

        if (audio.musicEnabled || audio.soundEnabled) {

            unlockAudio();
        }
    }

    document.addEventListener(
        "pointerdown",
        handleInteraction,
        true
    );

    document.addEventListener(
        "keydown",
        handleInteraction,
        true
    );

    document.addEventListener(
        "click",
        handleInteraction,
        true
    );

    // Play a sound after the user's interaction unlocks audio.
    function playEffect(name) {

        const version = actionVersion;

        if (audioUnlocked) {

            audio.playEffect(name);

        } else if (unlockPromise) {

            unlockPromise.then(function (success) {

                if (
                    success &&
                    version === actionVersion
                ) {

                    audio.playEffect(name);
                }
            });
        }
    }

    // Update background music using the current game state.
    function synchronizeMusic() {

        const elapsed = getElapsedMs();

        audio.updateIntensity(elapsed);

        intensityDisplay.textContent =
            `Music Intensity: ${audio.getIntensity(elapsed)}`;

        if (
            audio.musicEnabled &&
            getStatus() === "playing" &&
            !document.hidden
        ) {

            if (audio.startMusic(elapsed)) {

                audioStatus.textContent =
                    "Background music is playing.";
            }

        } else {

            audio.stopMusic();

            audioStatus.textContent =
                audio.musicEnabled
                    ? "Music enabled for the next puzzle."
                    : "Background music is off.";
        }
    }

    musicToggle.addEventListener(
        "change",
        async function () {

            audio.setMusicEnabled(
                musicToggle.checked
            );

            if (musicToggle.checked) {

                const success = await unlockAudio();

                if (!success) {

                    audio.setMusicEnabled(false);

                    musicToggle.checked = false;

                    audioStatus.textContent =
                        "Audio is unavailable in this browser.";

                    return;
                }
            }

            synchronizeMusic();
        }
    );

    soundToggle.addEventListener(
        "change",
        async function () {

            audio.setSoundEnabled(
                soundToggle.checked
            );

            if (soundToggle.checked) {

                const success = await unlockAudio();

                if (success) {

                    audio.playEffect("start");
                }
            }
        }
    );

    volumeInput.addEventListener(
        "input",
        function () {

            audio.setVolume(
                Number(volumeInput.value) / 100
            );

            volumeValue.textContent =
                `${volumeInput.value}%`;
        }
    );

    // Save tile positions before the next board update.
    function capturePositions() {

        const positions = new Map();

        board.querySelectorAll(
            ".tile[data-value]"
        ).forEach(function (tile) {

            const rect = tile.getBoundingClientRect();

            positions.set(tile.dataset.value, {

                left: rect.left,

                top: rect.top
            });
        });

        return positions;
    }

    // Animate tiles from their old positions to new positions.
    function animateTiles() {

        const currentPositions = capturePositions();

        if (!prefersReducedMotion()) {

            board.querySelectorAll(
                ".tile[data-value]"
            ).forEach(function (tile) {

                const oldPosition =
                    previousPositions.get(
                        tile.dataset.value
                    );

                const newPosition =
                    currentPositions.get(
                        tile.dataset.value
                    );

                if (
                    !oldPosition ||
                    !newPosition ||
                    typeof tile.animate !== "function"
                ) {

                    return;
                }

                const x =
                    oldPosition.left -
                    newPosition.left;

                const y =
                    oldPosition.top -
                    newPosition.top;

                if (x === 0 && y === 0) {

                    return;
                }

                tile.animate(

                    [
                        {
                            transform:
                                `translate(${x}px, ${y}px)`
                        },

                        {
                            transform: "translate(0, 0)"
                        }
                    ],

                    {
                        duration: 160,

                        easing: "ease-out"
                    }
                );
            });
        }

        previousPositions = currentPositions;
    }

    // Remove celebration particles and stop their timer.
    function clearConfetti() {

        if (celebrationTimer !== null) {

            clearTimeout(celebrationTimer);

            celebrationTimer = null;
        }

        confettiLayer.replaceChildren();
    }

    function clearCelebration() {

        clearConfetti();

        victoryPanel.hidden = true;

        board.classList.remove("victory-board");
    }

    // Display a short festive confetti animation.
    function createConfetti() {

        clearConfetti();

        if (prefersReducedMotion()) {

            return;
        }

        const colors = [

            "#b83240",

            "#20583c",

            "#f2c94c",

            "#ffffff",

            "#70b9d6"
        ];

        // Limit the particle count for better performance.
        for (let i = 0; i < 36; i++) {

            const particle =
                document.createElement("span");

            particle.className = "confetti-particle";

            particle.style.left =
                `${Math.random() * 100}%`;

            particle.style.backgroundColor =
                colors[i % colors.length];

            particle.style.setProperty(
                "--particle-delay",
                `${Math.random() * 0.6}s`
            );

            particle.style.setProperty(
                "--particle-duration",
                `${1.5 + Math.random()}s`
            );

            particle.style.setProperty(
                "--particle-drift",
                `${Math.random() * 100 - 50}px`
            );

            confettiLayer.appendChild(particle);
        }

        celebrationTimer = setTimeout(
            clearConfetti,
            3500
        );
    }

    // Celebrate only when a game transitions to completed.
    function celebrateVictory() {

        audio.stopMusic();

        victoryMessage.textContent =
            "Congratulations! You restored the festive picture.";

        victoryDetails.textContent =
            `Completed in ${moveCount.textContent} moves ` +
            `and ${timer.textContent}.`;

        victoryPanel.hidden = false;

        board.classList.add("victory-board");

        playEffect("victory");

        createConfetti();
    }

    // Cancel movement animations when reduced motion is enabled.
    function handleMotionChange() {

        if (!prefersReducedMotion()) {

            return;
        }

        clearConfetti();

        if (typeof board.getAnimations === "function") {

            board.getAnimations({
                subtree: true
            }).forEach(function (animation) {

                animation.cancel();
            });
        }
    }

    motionToggle.addEventListener(
        "change",
        handleMotionChange
    );

    const motionPreference = window.matchMedia(
        "(prefers-reduced-motion: reduce)"
    );

    motionPreference.addEventListener(
        "change",
        handleMotionChange
    );

    // Observe the game interface without changing puzzle state.
    function synchronizeGame() {

        const status = getStatus();

        const moves = Number(moveCount.textContent);

        const undos = Number(undosUsed.textContent);

        const message = gameMessage.textContent.trim();

        const newAttempt =
            status === "playing" &&
            (
                previousStatus !== "playing" ||
                message.startsWith("Puzzle started.") ||
                message.startsWith("Puzzle reset.")
            );

        if (newAttempt) {

            actionVersion++;

            audio.stopVoices(audio.effectVoices);

            clearCelebration();

            previousPositions = capturePositions();

            playEffect("start");

        } else if (
            status === "completed" &&
            previousStatus !== "completed"
        ) {

            animateTiles();

            celebrateVictory();

        } else if (status === "playing") {

            if (undos > previousUndos) {

                animateTiles();

                playEffect("undo");

            } else if (moves > previousMoves) {

                animateTiles();

                playEffect("move");

            } else if (message.startsWith("Hint:")) {

                playEffect("hint");

            } else if (
                message.startsWith("Invalid move.") ||
                message.startsWith("There is no tile")
            ) {

                playEffect("invalid");
            }
        }

        previousStatus = status;

        previousMoves = moves;

        previousUndos = undos;

        previousPositions = capturePositions();

        synchronizeMusic();
    }

    // The existing controller updates the message after actions.
    const gameObserver = new MutationObserver(
        synchronizeGame
    );

    gameObserver.observe(gameMessage, {

        childList: true,

        characterData: true,

        subtree: true
    });

    // Update music intensity when the timer changes.
    const timerObserver = new MutationObserver(
        synchronizeMusic
    );

    timerObserver.observe(timer, {

        childList: true,

        characterData: true,

        subtree: true
    });

    // Refresh saved positions after the window is resized.
    window.addEventListener("resize", function () {

        previousPositions = capturePositions();
    });

    document.addEventListener(
        "visibilitychange",
        synchronizeMusic
    );

    // Stop all audio and animation when leaving the page.
    window.addEventListener("pagehide", function () {

        actionVersion++;

        audio.shutdown();

        clearConfetti();

        gameObserver.disconnect();

        timerObserver.disconnect();
    });

    previousPositions = capturePositions();

    previousStatus = getStatus();

    previousMoves = Number(moveCount.textContent);

    previousUndos = Number(undosUsed.textContent);

    synchronizeMusic();
});