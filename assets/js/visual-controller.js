"use strict";

document.addEventListener("DOMContentLoaded", function () {

    const board = document.getElementById("puzzle-board");

    const themeSelect = document.getElementById("theme");

    const modeSelect = document.getElementById("visual-mode");

    if (!board || !themeSelect || !modeSelect) {
        return;
    }

    let storage = null;

    try {

        storage = window.localStorage;

    } catch (error) {

        storage = null;
    }

    const visuals = new PuzzleVisuals({
        storage: storage
    });

    themeSelect.value = visuals.theme;

    modeSelect.value = visuals.mode;

    // Create a reference image below the puzzle settings.
    const preview = document.createElement("section");

    preview.className = "theme-preview";

    const previewHeading = document.createElement("h2");

    previewHeading.textContent = "Reference Image";

    const previewImage = document.createElement("img");

    previewImage.width = 800;

    previewImage.height = 800;

    previewImage.className = "reference-image";

    const previewCaption = document.createElement("p");

    previewCaption.className = "theme-caption";

    preview.appendChild(previewHeading);

    preview.appendChild(previewImage);

    preview.appendChild(previewCaption);

    const settingsPanel = document.querySelector(
        ".settings-panel"
    );

    settingsPanel.appendChild(preview);

    let imageReady = false;

    let imageRequest = 0;

    // Apply the current theme and visual mode to each tile.
    function applyVisuals() {

        const size = Number(
            board.style.getPropertyValue("--board-size")
        ) || 4;

        const mode = imageReady
            ? visuals.mode
            : "numbers";

        board.dataset.visualMode = mode;

        board.dataset.theme = visuals.theme;

        board.querySelectorAll(".tile").forEach(
            function (tile) {

                if (tile.classList.contains("empty")) {
                    return;
                }

                const value = Number(tile.dataset.value);

                const style = visuals.getTileStyle(
                    value,
                    size
                );

                if (!style) {
                    return;
                }

                let number = tile.querySelector(
                    ".tile-number"
                );

                // Create a number overlay only once.
                if (!number) {

                    number = document.createElement("span");

                    number.className = "tile-number";

                    number.textContent = value;

                    number.setAttribute(
                        "aria-hidden",
                        "true"
                    );

                    tile.replaceChildren(number);
                }

                if (mode === "numbers") {

                    tile.style.removeProperty(
                        "background-image"
                    );

                    tile.style.removeProperty(
                        "background-size"
                    );

                    tile.style.removeProperty(
                        "background-position"
                    );

                } else {

                    tile.style.backgroundImage =
                        style.backgroundImage;

                    tile.style.backgroundSize =
                        style.backgroundSize;

                    tile.style.backgroundPosition =
                        style.backgroundPosition;
                }
            }
        );
    }

    // Load the selected theme before displaying its image.
    function updateTheme() {

        const selectedTheme = visuals.getTheme();

        const requestId = ++imageRequest;

        imageReady = false;

        document.body.dataset.theme = visuals.theme;

        previewCaption.textContent = selectedTheme.name;

        previewImage.alt = selectedTheme.description;

        previewImage.hidden = true;

        applyVisuals();

        const loader = new Image();

        loader.onload = function () {

            if (requestId !== imageRequest) {
                return;
            }

            imageReady = true;

            previewImage.src = selectedTheme.image;

            previewImage.hidden = false;

            previewCaption.textContent =
                selectedTheme.name;

            applyVisuals();
        };

        loader.onerror = function () {

            if (requestId !== imageRequest) {
                return;
            }

            imageReady = false;

            previewImage.hidden = true;

            previewCaption.textContent =
                "Image unavailable. Numbers mode is active.";

            applyVisuals();
        };

        loader.src = selectedTheme.image;
    }

    // Changing the theme must not restart the puzzle.
    themeSelect.addEventListener("change", function () {

        if (visuals.setTheme(themeSelect.value)) {

            updateTheme();
        }
    });

    // Changing the visual mode must preserve game state.
    modeSelect.addEventListener("change", function () {

        if (visuals.setMode(modeSelect.value)) {

            applyVisuals();
        }
    });

    // The game controller rebuilds the tiles after moves.
    // Reapply the visuals whenever new tiles are rendered.
    const observer = new MutationObserver(
        function (records) {

            const boardChanged = records.some(
                function (record) {

                    return record.target === board;
                }
            );

            if (boardChanged) {

                applyVisuals();
            }
        }
    );

    observer.observe(board, {

        childList: true
    });

    updateTheme();
});