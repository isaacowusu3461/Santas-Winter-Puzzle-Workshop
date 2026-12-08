"use strict";

class PuzzleVisuals {

    constructor(options = {}) {

        this.storage = options.storage || null;

        this.storageKey = "santa_workshop_visual_preferences";

        this.themes = {

            workshop: {
                name: "Santa's Workshop",
                image: "assets/images/themes/workshop.svg",
                description: "Santa, presents and a decorated workshop"
            },

            village: {
                name: "Christmas Village",
                image: "assets/images/themes/village.svg",
                description: "Snowy houses and a festive Christmas tree"
            },

            winter: {
                name: "Winter Wonderland",
                image: "assets/images/themes/winter.svg",
                description: "A snowman in a snowy mountain landscape"
            }
        };

        this.modes = [
            "numbers",
            "image",
            "combined"
        ];

        this.theme = "workshop";

        this.mode = "numbers";

        this.loadPreferences();
    }

    // Check whether a theme is supported.
    isValidTheme(theme) {

        return Object.prototype.hasOwnProperty.call(
            this.themes,
            theme
        );
    }

    // Check whether a visual mode is supported.
    isValidMode(mode) {

        return this.modes.includes(mode);
    }

    setTheme(theme) {

        if (!this.isValidTheme(theme)) {
            return false;
        }

        this.theme = theme;

        this.savePreferences();

        return true;
    }

    setMode(mode) {

        if (!this.isValidMode(mode)) {
            return false;
        }

        this.mode = mode;

        this.savePreferences();

        return true;
    }

    getTheme() {

        return {
            ...this.themes[this.theme]
        };
    }

    getPreferences() {

        return {

            theme: this.theme,

            mode: this.mode
        };
    }

    // Load previously selected visual preferences.
    loadPreferences() {

        if (!this.storage) {
            return false;
        }

        try {

            const saved = this.storage.getItem(
                this.storageKey
            );

            if (!saved) {
                return false;
            }

            const preferences = JSON.parse(saved);

            if (!preferences || typeof preferences !== "object") {
                return false;
            }

            if (this.isValidTheme(preferences.theme)) {

                this.theme = preferences.theme;
            }

            if (this.isValidMode(preferences.mode)) {

                this.mode = preferences.mode;
            }

            return true;

        } catch (error) {

            return false;
        }
    }

    // Save preferences without interrupting gameplay.
    savePreferences() {

        if (!this.storage) {
            return false;
        }

        try {

            this.storage.setItem(
                this.storageKey,
                JSON.stringify(this.getPreferences())
            );

            return true;

        } catch (error) {

            return false;
        }
    }

    // Calculate the image section belonging to a tile.
    getTileStyle(tile, size) {

        if (![3, 4, 6, 8, 10].includes(size)) {
            return null;
        }

        if (
            !Number.isInteger(tile) ||
            tile < 1 ||
            tile >= size * size
        ) {
            return null;
        }

        const goalIndex = tile - 1;

        const row = Math.floor(goalIndex / size);

        const col = goalIndex % size;

        const x = col / (size - 1) * 100;

        const y = row / (size - 1) * 100;

        return {

            row: row,

            col: col,

            backgroundImage:
                `url("${this.getTheme().image}")`,

            backgroundSize:
                `${size * 100}% ${size * 100}%`,

            backgroundPosition:
                `${x}% ${y}%`
        };
    }

    // Return the presentation settings for a tile.
    getTilePresentation(tile, size) {

        const style = this.getTileStyle(tile, size);

        if (!style) {
            return null;
        }

        return {

            ...style,

            showImage: this.mode !== "numbers",

            showNumber: this.mode !== "image",

            label: `Tile ${tile}`
        };
    }
}

if (
    typeof module !== "undefined" &&
    module.exports
) {
    module.exports = PuzzleVisuals;
}