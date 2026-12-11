"use strict";

// Read account preferences supplied by PHP.
function getAccountPreferences() {
    const element = document.getElementById(
        "account-preferences-data"
    );

    if (!element) {
        return null;
    }

    try {
        const preferences = JSON.parse(
            element.textContent
        );

        return preferences &&
            typeof preferences === "object"
            ? preferences
            : null;

    } catch (error) {
        return null;
    }
}

// Prepare account preferences before the game controllers run.
document.addEventListener("DOMContentLoaded", function () {

    const preferences = getAccountPreferences();

    const volumeInput = document.getElementById(
        "preferred-volume"
    );

    const volumeOutput = document.getElementById(
        "preferred-volume-output"
    );

    // Update the volume label on the preferences page.
    if (volumeInput && volumeOutput) {
        volumeInput.addEventListener("input", function () {
            volumeOutput.textContent =
                `${volumeInput.value}%`;
        });
    }

    if (!preferences) {
        return;
    }

    // Apply the player's saved display mode.
    document.body.dataset.displayMode =
        preferences.display_mode === "night"
            ? "night"
            : "day";

    document.body.dataset.theme =
        preferences.theme;

    const systemReducedMotion = window.matchMedia(
        "(prefers-reduced-motion: reduce)"
    ).matches;

    const reducedMotion =
        preferences.reduced_motion ||
        systemReducedMotion;

    document.body.classList.toggle(
        "reduced-motion",
        reducedMotion
    );

    const board = document.getElementById(
        "puzzle-board"
    );

    // Only initialize game settings on the home page.
    if (!board) {
        return;
    }

    const boardSize = document.getElementById(
        "board-size"
    );

    const theme = document.getElementById(
        "theme"
    );

    const visualMode = document.getElementById(
        "visual-mode"
    );

    const motionToggle = document.getElementById(
        "motion-toggle"
    );

    const soundToggle = document.getElementById(
        "sound-toggle"
    );

    const musicToggle = document.getElementById(
        "music-toggle"
    );

    if (boardSize) {
        boardSize.value =
            String(preferences.preferred_board_size);
    }

    if (theme) {
        theme.value = preferences.theme;
    }

    if (visualMode) {
        visualMode.value = preferences.visual_mode;
    }

    if (motionToggle) {
        motionToggle.checked = reducedMotion;
    }

    if (soundToggle) {
        soundToggle.checked =
            preferences.sound_enabled;
    }

    // Never enable music automatically after a reload.
    if (musicToggle) {
        musicToggle.checked = false;
    }
});

// Apply account settings after the existing controllers initialize.
window.addEventListener("load", function () {

    const preferences = getAccountPreferences();

    if (!preferences) {
        return;
    }

    const board = document.getElementById(
        "puzzle-board"
    );

    if (!board) {
        return;
    }

    const theme = document.getElementById("theme");

    const visualMode = document.getElementById(
        "visual-mode"
    );

    const motionToggle = document.getElementById(
        "motion-toggle"
    );

    const soundToggle = document.getElementById(
        "sound-toggle"
    );

    const volume = document.getElementById(
        "audio-volume"
    );

    // The visual controller may have loaded guest settings.
    // Apply the account values after initialization.
    if (theme) {
        theme.value = preferences.theme;

        theme.dispatchEvent(
            new Event("change", { bubbles: true })
        );
    }

    if (visualMode) {
        visualMode.value = preferences.visual_mode;

        visualMode.dispatchEvent(
            new Event("change", { bubbles: true })
        );
    }

    const reducedMotion =
        preferences.reduced_motion ||
        window.matchMedia(
            "(prefers-reduced-motion: reduce)"
        ).matches;

    if (motionToggle) {
        motionToggle.checked = reducedMotion;

        motionToggle.dispatchEvent(
            new Event("change", { bubbles: true })
        );
    }

    if (soundToggle) {
        soundToggle.checked =
            preferences.sound_enabled;

        // Synchronize audio without starting playback.
        soundToggle.dispatchEvent(
            new Event("change", { bubbles: true })
        );
    }

    if (volume) {

        const maximum = Number(volume.max) || 100;

        volume.value = String(
            preferences.volume / 100 * maximum
        );

        volume.dispatchEvent(
            new Event("input", { bubbles: true })
        );
    }

    // Explain the saved music preference without autoplay.
    if (preferences.music_enabled) {

        const musicToggle = document.getElementById(
            "music-toggle"
        );

        if (musicToggle && musicToggle.parentElement) {

            const note = document.createElement("small");

            note.className = "music-preference-note";

            note.textContent =
                "Music is preferred. Enable it manually to begin playback.";

            musicToggle.parentElement.after(note);
        }
    }
});