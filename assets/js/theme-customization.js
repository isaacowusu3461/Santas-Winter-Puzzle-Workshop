"use strict";

// Apply saved festive customization to the actual workshop.
(function () {

    const DEFAULTS = Object.freeze({
        accent_color: "evergreen",
        snow_intensity: "light",
        tile_style: "rounded",
        decorations_enabled: true,
        transitions_enabled: true
    });

    const ACCENT_COLORS = [
        "evergreen",
        "cranberry",
        "gold",
        "ice"
    ];

    const SNOW_INTENSITIES = [
        "off",
        "light",
        "moderate"
    ];

    const TILE_STYLES = [
        "classic",
        "rounded",
        "festive"
    ];

    const BOARD_SIZES = [
        3, 4, 6, 8, 10
    ];

    const PARTICLE_LIMITS = {
        off: 0,
        light: 12,
        moderate: 24
    };

    // Validate settings before applying them to the interface.
    function normalizeSettings(data) {

        const settings =
            data && typeof data === "object"
                ? data
                : {};

        return {
            accent_color: ACCENT_COLORS.includes(
                settings.accent_color
            )
                ? settings.accent_color
                : DEFAULTS.accent_color,

            snow_intensity: SNOW_INTENSITIES.includes(
                settings.snow_intensity
            )
                ? settings.snow_intensity
                : DEFAULTS.snow_intensity,

            tile_style: TILE_STYLES.includes(
                settings.tile_style
            )
                ? settings.tile_style
                : DEFAULTS.tile_style,

            decorations_enabled:
                typeof settings.decorations_enabled === "boolean"
                    ? settings.decorations_enabled
                    : DEFAULTS.decorations_enabled,

            transitions_enabled:
                typeof settings.transitions_enabled === "boolean"
                    ? settings.transitions_enabled
                    : DEFAULTS.transitions_enabled
        };
    }

    // Reduce decorative effects when necessary.
    function getEffectiveSettings(
        data,
        boardSize = 4,
        reducedMotion = false
    ) {

        const settings = normalizeSettings(data);

        const size = BOARD_SIZES.includes(Number(boardSize))
            ? Number(boardSize)
            : 4;

        if (reducedMotion) {

            settings.snow_intensity = "off";

            settings.transitions_enabled = false;
        }

        if (
            size >= 8 &&
            settings.snow_intensity === "moderate"
        ) {

            settings.snow_intensity = "light";
        }

        settings.max_snow_particles =
            PARTICLE_LIMITS[settings.snow_intensity];

        if (size >= 8) {

            settings.max_snow_particles = Math.min(
                settings.max_snow_particles,
                8
            );
        }

        return settings;
    }

    // Export pure functions for automated frontend testing.
    if (
        typeof module !== "undefined" &&
        module.exports
    ) {

        module.exports = {
            DEFAULTS,
            normalizeSettings,
            getEffectiveSettings
        };
    }

    if (typeof document === "undefined") {

        return;
    }

    document.addEventListener(
        "DOMContentLoaded",
        function () {

            const body = document.body;

            const board = document.getElementById(
                "puzzle-board"
            );

            const boardSize = document.getElementById(
                "board-size"
            );

            const motionToggle = document.getElementById(
                "motion-toggle"
            );

            const hero = document.querySelector(".hero");

            const preferences =
                typeof getAccountPreferences === "function"
                    ? getAccountPreferences()
                    : null;

            // Guests always use the original default customization.
            const savedSettings = normalizeSettings(
                preferences
                    ? preferences.customization
                    : null
            );

            const systemMotion = window.matchMedia(
                "(prefers-reduced-motion: reduce)"
            );

            let snowLayer = null;

            let decorationLayer = null;

            let currentParticleCount = -1;

            let suspended = false;

            let observer = null;

            // Read the actual selected puzzle size.
            function getBoardSize() {

                const size = boardSize
                    ? Number(boardSize.value)
                    : 4;

                return BOARD_SIZES.includes(size)
                    ? size
                    : 4;
            }

            // Respect account, game and system motion preferences.
            function prefersReducedMotion() {

                return Boolean(
                    systemMotion.matches ||
                    (preferences && preferences.reduced_motion) ||
                    body.classList.contains("reduced-motion") ||
                    (motionToggle && motionToggle.checked)
                );
            }

            // Create decorative elements only on the home page.
            function createEffectLayers() {

                if (!hero || !board) {

                    return;
                }

                if (!snowLayer) {

                    snowLayer = document.createElement("div");

                    snowLayer.id = "workshop-snow-layer";

                    snowLayer.className =
                        "workshop-snow-layer";

                    snowLayer.setAttribute(
                        "aria-hidden",
                        "true"
                    );

                    hero.appendChild(snowLayer);
                }

                if (!decorationLayer) {

                    decorationLayer =
                        document.createElement("div");

                    decorationLayer.id =
                        "workshop-decoration-layer";

                    decorationLayer.className =
                        "workshop-decoration-layer";

                    decorationLayer.setAttribute(
                        "aria-hidden",
                        "true"
                    );

                    const symbols = [
                        "★", "❄", "★", "❄"
                    ];

                    symbols.forEach(function (symbol) {

                        const decoration =
                            document.createElement("span");

                        decoration.textContent = symbol;

                        decorationLayer.appendChild(
                            decoration
                        );
                    });

                    hero.appendChild(decorationLayer);
                }
            }

            // Rebuild snowfall only when the particle limit changes.
            function renderSnow(count) {

                if (!snowLayer) {

                    return;
                }

                if (count === currentParticleCount) {

                    return;
                }

                currentParticleCount = count;

                snowLayer.replaceChildren();

                if (count === 0) {

                    return;
                }

                const fragment =
                    document.createDocumentFragment();

                for (let index = 0; index < count; index++) {

                    const particle =
                        document.createElement("span");

                    particle.className =
                        "workshop-snow-particle";

                    particle.style.left =
                        `${(index * 37 + 11) % 100}%`;

                    particle.style.setProperty(
                        "--workshop-snow-size",
                        `${3 + index % 4}px`
                    );

                    particle.style.setProperty(
                        "--workshop-snow-duration",
                        `${5 + index % 5}s`
                    );

                    particle.style.setProperty(
                        "--workshop-snow-delay",
                        `${-(index * 1.37)}s`
                    );

                    particle.style.setProperty(
                        "--workshop-snow-drift",
                        `${index % 2 === 0 ? 18 : -18}px`
                    );

                    fragment.appendChild(particle);
                }

                snowLayer.appendChild(fragment);
            }

            // Apply appearance settings without changing game state.
            function applyCustomization() {

                if (suspended) {

                    return;
                }

                const reducedMotion =
                    prefersReducedMotion();

                const effective = getEffectiveSettings(
                    savedSettings,
                    getBoardSize(),
                    reducedMotion
                );

                body.dataset.customAccent =
                    effective.accent_color;

                body.dataset.customTileStyle =
                    effective.tile_style;

                body.dataset.customDecorations =
                    String(effective.decorations_enabled);

                body.dataset.customTransitions =
                    String(effective.transitions_enabled);

                body.dataset.customSnow =
                    effective.snow_intensity;

                body.dataset.customMotion =
                    reducedMotion
                        ? "reduced"
                        : "normal";

                body.dataset.customBoardSize =
                    String(getBoardSize());

                body.dataset.customParticleCount =
                    String(
                        snowLayer
                            ? effective.max_snow_particles
                            : 0
                    );

                if (decorationLayer) {

                    decorationLayer.hidden =
                        !effective.decorations_enabled;
                }

                renderSnow(
                    effective.max_snow_particles
                );
            }

            // Pause snowfall when the browser tab is hidden.
            function updateVisibility() {

                body.dataset.customPaused =
                    String(document.hidden);
            }

            // Watch only settings-related changes.
            function startObserver() {

                if (!observer) {

                    observer = new MutationObserver(
                        applyCustomization
                    );
                }

                observer.observe(body, {
                    attributes: true,
                    attributeFilter: [
                        "class",
                        "data-theme",
                        "data-display-mode"
                    ]
                });

                if (board) {

                    observer.observe(board, {
                        attributes: true,
                        attributeFilter: [
                            "style",
                            "data-board-size"
                        ]
                    });
                }
            }

            if (boardSize) {

                boardSize.addEventListener(
                    "change",
                    applyCustomization
                );
            }

            if (motionToggle) {

                motionToggle.addEventListener(
                    "change",
                    applyCustomization
                );
            }

            if (
                typeof systemMotion.addEventListener === "function"
            ) {

                systemMotion.addEventListener(
                    "change",
                    applyCustomization
                );

            } else if (
                typeof systemMotion.addListener === "function"
            ) {

                systemMotion.addListener(
                    applyCustomization
                );
            }

            document.addEventListener(
                "visibilitychange",
                updateVisibility
            );

            // Remove decorative particles when leaving the page.
            window.addEventListener(
                "pagehide",
                function () {

                    suspended = true;

                    renderSnow(0);

                    body.dataset.customParticleCount = "0";

                    if (observer) {

                        observer.disconnect();
                    }
                }
            );

            // Restore effects if the browser restores this page.
            window.addEventListener(
                "pageshow",
                function () {

                    suspended = false;

                    startObserver();

                    applyCustomization();

                    updateVisibility();
                }
            );

            // Synchronize after the original controllers finish loading.
            window.addEventListener(
                "load",
                applyCustomization
            );

            createEffectLayers();

            startObserver();

            applyCustomization();

            updateVisibility();
        }
    );

})();