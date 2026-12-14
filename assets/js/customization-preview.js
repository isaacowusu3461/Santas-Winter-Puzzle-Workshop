"use strict";

// Manage the live appearance preview on the preferences page.
(function () {

    const ACCENT_COLORS = [
        "cranberry",
        "evergreen",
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

    const THEME_NAMES = {
        workshop: "Santa's Workshop",
        village: "Christmas Village",
        winter: "Winter Wonderland"
    };

    const PARTICLE_LIMITS = {
        off: 0,
        light: 12,
        moderate: 24
    };

    // Return a supported value or its default.
    function supportedValue(value, allowed, fallback) {

        return allowed.includes(value)
            ? value
            : fallback;
    }

    // Initialize the preview after the page has loaded.
    document.addEventListener("DOMContentLoaded", function () {

        const form = document.getElementById(
            "customization-form"
        );

        const preview = document.getElementById(
            "customization-preview"
        );

        if (!form || !preview) {
            return;
        }

        const accentColor = document.getElementById(
            "custom-accent-color"
        );

        const snowIntensity = document.getElementById(
            "custom-snow-intensity"
        );

        const tileStyle = document.getElementById(
            "custom-tile-style"
        );

        const decorations = document.getElementById(
            "custom-decorations"
        );

        const transitions = document.getElementById(
            "custom-transitions"
        );

        const snowContainer = document.getElementById(
            "preview-snow"
        );

        const effectsStatus = document.getElementById(
            "preview-effects-status"
        );

        const saveStatus = document.getElementById(
            "customization-save-status"
        );

        const discardButton = document.getElementById(
            "discard-customization-preview"
        );

        const themeName = document.getElementById(
            "preview-theme-name"
        );

        const preferredTheme = document.getElementById(
            "preferred-theme"
        );

        const preferredDisplayMode = document.getElementById(
            "preferred-display-mode"
        );

        const preferredBoardSize = document.getElementById(
            "preferred-board-size"
        );

        const preferredReducedMotion = document.getElementById(
            "preferred-reduced-motion"
        );

        if (
            !accentColor ||
            !snowIntensity ||
            !tileStyle ||
            !decorations ||
            !transitions ||
            !snowContainer ||
            !effectsStatus ||
            !saveStatus ||
            !discardButton ||
            !themeName
        ) {
            return;
        }

        const systemMotion = window.matchMedia(
            "(prefers-reduced-motion: reduce)"
        );

        let currentParticleCount = -1;

        // Read the customization values from the form.
        function readCustomization() {

            return {
                accent_color: supportedValue(
                    accentColor.value,
                    ACCENT_COLORS,
                    "evergreen"
                ),

                snow_intensity: supportedValue(
                    snowIntensity.value,
                    SNOW_INTENSITIES,
                    "light"
                ),

                tile_style: supportedValue(
                    tileStyle.value,
                    TILE_STYLES,
                    "rounded"
                ),

                decorations_enabled: decorations.checked,

                transitions_enabled: transitions.checked
            };
        }

        // Remember the saved settings for comparison and discard.
        const savedCustomization = Object.freeze(
            readCustomization()
        );

        // Read the current display and accessibility controls.
        function readPreviewContext() {

            const size = preferredBoardSize
                ? Number(preferredBoardSize.value)
                : 4;

            const theme = preferredTheme
                ? preferredTheme.value
                : "workshop";

            const displayMode = preferredDisplayMode
                ? preferredDisplayMode.value
                : "day";

            const accountReducedMotion =
                document.body.classList.contains(
                    "reduced-motion"
                );

            const reducedMotion =
                systemMotion.matches ||
                accountReducedMotion ||
                Boolean(
                    preferredReducedMotion &&
                    preferredReducedMotion.checked
                );

            return {
                boardSize: BOARD_SIZES.includes(size)
                    ? size
                    : 4,

                theme: supportedValue(
                    theme,
                    Object.keys(THEME_NAMES),
                    "workshop"
                ),

                displayMode: supportedValue(
                    displayMode,
                    ["day", "night"],
                    "day"
                ),

                reducedMotion
            };
        }

        // Apply the same effect limits used by the PHP backend.
        function getEffectiveSettings(settings, context) {

            const effective = {
                ...settings
            };

            if (context.reducedMotion) {

                effective.snow_intensity = "off";

                effective.transitions_enabled = false;
            }

            if (
                context.boardSize >= 8 &&
                effective.snow_intensity === "moderate"
            ) {
                effective.snow_intensity = "light";
            }

            effective.max_snow_particles =
                PARTICLE_LIMITS[
                    effective.snow_intensity
                ];

            if (context.boardSize >= 8) {

                effective.max_snow_particles = Math.min(
                    effective.max_snow_particles,
                    8
                );
            }

            return effective;
        }

        // Create a limited number of decorative snow particles.
        function renderSnow(count) {

            // Avoid rebuilding particles for unrelated changes.
            if (count === currentParticleCount) {
                return;
            }

            currentParticleCount = count;

            snowContainer.replaceChildren();

            if (count === 0) {
                return;
            }

            const fragment =
                document.createDocumentFragment();

            for (let index = 0; index < count; index++) {

                const particle =
                    document.createElement("span");

                particle.className =
                    "preview-snow-particle";

                particle.style.left =
                    `${(index * 37 + 11) % 100}%`;

                particle.style.setProperty(
                    "--snow-size",
                    `${3 + index % 4}px`
                );

                particle.style.setProperty(
                    "--snow-duration",
                    `${6 + index % 5}s`
                );

                particle.style.setProperty(
                    "--snow-delay",
                    `${-(index * 1.37)}s`
                );

                particle.style.setProperty(
                    "--snow-drift",
                    `${index % 2 === 0 ? 16 : -16}px`
                );

                fragment.appendChild(particle);
            }

            snowContainer.appendChild(fragment);
        }

        // Explain why some visual effects may be limited.
        function updateEffectsStatus(
            settings,
            effective,
            context
        ) {

            if (context.reducedMotion) {

                effectsStatus.textContent =
                    "Reduced motion is active. Snowfall and " +
                    "animated transitions are disabled.";

                return;
            }

            if (effective.max_snow_particles === 0) {

                effectsStatus.textContent =
                    "Snowfall is disabled.";

                return;
            }

            if (context.boardSize >= 8) {

                effectsStatus.textContent =
                    `Performance mode: ${context.boardSize} × ` +
                    `${context.boardSize} boards use a maximum ` +
                    `of ${effective.max_snow_particles} snow particles.`;

                return;
            }

            const intensity =
                effective.snow_intensity.charAt(0).toUpperCase() +
                effective.snow_intensity.slice(1);

            effectsStatus.textContent =
                `${intensity} snowfall: ` +
                `${effective.max_snow_particles} snow particles.`;
        }

        // Show whether the customization has unsaved changes.
        function updateSaveStatus(settings) {

            const dirty = Object.keys(
                savedCustomization
            ).some(function (key) {

                return settings[key] !==
                    savedCustomization[key];
            });

            saveStatus.dataset.dirty = String(dirty);

            saveStatus.textContent = dirty
                ? "Unsaved appearance changes"
                : "Saved customization";

            discardButton.hidden = !dirty;
        }

        // Apply the selected settings to the sample preview.
        function updatePreview() {

            const settings = readCustomization();

            const context = readPreviewContext();

            const effective = getEffectiveSettings(
                settings,
                context
            );

            preview.dataset.accent =
                settings.accent_color;

            preview.dataset.tileStyle =
                settings.tile_style;

            preview.dataset.decorations =
                String(settings.decorations_enabled);

            preview.dataset.transitions =
                String(effective.transitions_enabled);

            preview.dataset.displayMode =
                context.displayMode;

            preview.dataset.theme =
                context.theme;

            preview.dataset.motion =
                context.reducedMotion
                    ? "reduced"
                    : "normal";

            preview.dataset.snowIntensity =
                effective.snow_intensity;

            preview.dataset.particleCount =
                String(effective.max_snow_particles);

            themeName.textContent =
                THEME_NAMES[context.theme];

            renderSnow(
                effective.max_snow_particles
            );

            updateEffectsStatus(
                settings,
                effective,
                context
            );

            updateSaveStatus(settings);
        }

        // Restore the saved values without submitting the form.
        function discardChanges() {

            accentColor.value =
                savedCustomization.accent_color;

            snowIntensity.value =
                savedCustomization.snow_intensity;

            tileStyle.value =
                savedCustomization.tile_style;

            decorations.checked =
                savedCustomization.decorations_enabled;

            transitions.checked =
                savedCustomization.transitions_enabled;

            updatePreview();

            accentColor.focus();
        }

        // Update the preview whenever customization changes.
        [
            accentColor,
            snowIntensity,
            tileStyle,
            decorations,
            transitions
        ].forEach(function (control) {

            control.addEventListener(
                "change",
                updatePreview
            );
        });

        // Preview the selected display and board preferences.
        [
            preferredTheme,
            preferredDisplayMode,
            preferredBoardSize,
            preferredReducedMotion
        ].forEach(function (control) {

            if (control) {

                control.addEventListener(
                    "change",
                    updatePreview
                );
            }
        });

        discardButton.addEventListener(
            "click",
            discardChanges
        );

        // Respond to changes in system accessibility settings.
        if (
            typeof systemMotion.addEventListener === "function"
        ) {

            systemMotion.addEventListener(
                "change",
                updatePreview
            );

        } else if (
            typeof systemMotion.addListener === "function"
        ) {

            systemMotion.addListener(updatePreview);
        }

        // Pause snowfall when the browser tab is not visible.
        function updateVisibility() {

            preview.dataset.paused =
                String(document.hidden);
        }

        document.addEventListener(
            "visibilitychange",
            updateVisibility
        );

        updateVisibility();

        updatePreview();
    });

})();