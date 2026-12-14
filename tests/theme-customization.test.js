"use strict";

const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");

const {
    DEFAULTS,
    normalizeSettings,
    getEffectiveSettings
} = require("../assets/js/theme-customization.js");

let passed = 0;
let failed = 0;

// Run each test independently.
function test(name, callback) {

    const number = passed + failed + 1;

    try {

        callback();

        passed++;

        console.log(`PASS T${number}: ${name}`);

    } catch (error) {

        failed++;

        console.error(`FAIL T${number}: ${name}`);

        console.error(error.message);
    }
}

// Create customization settings for individual tests.
function settings(overrides = {}) {

    return {
        ...DEFAULTS,
        ...overrides
    };
}

// Read frontend files for integration checks.
function readFile(relativePath) {

    return fs.readFileSync(
        path.join(__dirname, "..", relativePath),
        "utf8"
    );
}

console.log("\nTheme Customization Frontend Tests\n");

// --------------------------------------------------
// Group A: Default settings and normalization
// T1 - T10
// --------------------------------------------------

test("Default customization contains all five settings", function () {

    assert.deepEqual(DEFAULTS, {
        accent_color: "evergreen",
        snow_intensity: "light",
        tile_style: "rounded",
        decorations_enabled: true,
        transitions_enabled: true
    });
});

test("Default settings are immutable", function () {

    assert.equal(
        Object.isFrozen(DEFAULTS),
        true
    );
});

test("Undefined customization uses defaults", function () {

    assert.deepEqual(
        normalizeSettings(undefined),
        DEFAULTS
    );
});

test("Null customization uses defaults", function () {

    assert.deepEqual(
        normalizeSettings(null),
        DEFAULTS
    );
});

test("Empty customization uses defaults", function () {

    assert.deepEqual(
        normalizeSettings({}),
        DEFAULTS
    );
});

test("String customization uses defaults", function () {

    assert.deepEqual(
        normalizeSettings("invalid"),
        DEFAULTS
    );
});

test("Numeric customization uses defaults", function () {

    assert.deepEqual(
        normalizeSettings(123),
        DEFAULTS
    );
});

test("Array customization uses defaults", function () {

    assert.deepEqual(
        normalizeSettings(["gold", "moderate"]),
        DEFAULTS
    );
});

test("Partial customization preserves supported values", function () {

    assert.deepEqual(
        normalizeSettings({
            accent_color: "gold"
        }),

        settings({
            accent_color: "gold"
        })
    );
});

test("Unknown customization fields are ignored", function () {

    assert.deepEqual(
        normalizeSettings({
            ...DEFAULTS,
            user_id: 100,
            unsupported: true
        }),

        DEFAULTS
    );
});

// --------------------------------------------------
// Group B: Accent, snowfall and tile validation
// T11 - T20
// --------------------------------------------------

test("All four accent colors are supported", function () {

    [
        "evergreen",
        "cranberry",
        "gold",
        "ice"
    ].forEach(function (color) {

        const result = normalizeSettings({
            accent_color: color
        });

        assert.equal(
            result.accent_color,
            color
        );
    });
});

test("Unsupported accent color falls back to Evergreen", function () {

    assert.equal(
        normalizeSettings({
            accent_color: "purple"
        }).accent_color,

        "evergreen"
    );
});

test("Accent color validation is case-sensitive", function () {

    assert.equal(
        normalizeSettings({
            accent_color: "GOLD"
        }).accent_color,

        "evergreen"
    );
});

test("Script-like accent values are rejected", function () {

    assert.equal(
        normalizeSettings({
            accent_color: "<script>alert(1)</script>"
        }).accent_color,

        "evergreen"
    );
});

test("All three snowfall intensities are supported", function () {

    [
        "off",
        "light",
        "moderate"
    ].forEach(function (intensity) {

        assert.equal(
            normalizeSettings({
                snow_intensity: intensity
            }).snow_intensity,

            intensity
        );
    });
});

test("Unsupported snowfall intensity uses Light", function () {

    assert.equal(
        normalizeSettings({
            snow_intensity: "heavy"
        }).snow_intensity,

        "light"
    );
});

test("All three tile styles are supported", function () {

    [
        "classic",
        "rounded",
        "festive"
    ].forEach(function (style) {

        assert.equal(
            normalizeSettings({
                tile_style: style
            }).tile_style,

            style
        );
    });
});

test("Unsupported tile style uses Rounded", function () {

    assert.equal(
        normalizeSettings({
            tile_style: "unknown"
        }).tile_style,

        "rounded"
    );
});

test("Explicit false decoration preference is preserved", function () {

    assert.equal(
        normalizeSettings({
            decorations_enabled: false
        }).decorations_enabled,

        false
    );
});

test("Explicit false transition preference is preserved", function () {

    assert.equal(
        normalizeSettings({
            transitions_enabled: false
        }).transitions_enabled,

        false
    );
});

// --------------------------------------------------
// Group C: Invalid types and safe fallback behavior
// T21 - T25
// --------------------------------------------------

test("String boolean values fall back to defaults", function () {

    const result = normalizeSettings({
        decorations_enabled: "false",
        transitions_enabled: "false"
    });

    assert.equal(
        result.decorations_enabled,
        true
    );

    assert.equal(
        result.transitions_enabled,
        true
    );
});

test("Numeric boolean values fall back to defaults", function () {

    const result = normalizeSettings({
        decorations_enabled: 0,
        transitions_enabled: 0
    });

    assert.equal(
        result.decorations_enabled,
        true
    );

    assert.equal(
        result.transitions_enabled,
        true
    );
});

test("Nested objects are not accepted as setting values", function () {

    assert.deepEqual(
        normalizeSettings({
            accent_color: {
                value: "gold"
            },

            snow_intensity: {
                value: "moderate"
            },

            tile_style: {
                value: "festive"
            },

            decorations_enabled: {},
            transitions_enabled: {}
        }),

        DEFAULTS
    );
});

test("Array values are not accepted for individual settings", function () {

    assert.deepEqual(
        normalizeSettings({
            accent_color: ["gold"],
            snow_intensity: ["moderate"],
            tile_style: ["festive"],
            decorations_enabled: [false],
            transitions_enabled: [false]
        }),

        DEFAULTS
    );
});

test("Normalization does not modify the original settings", function () {

    const original = {
        accent_color: "invalid",
        tile_style: "festive"
    };

    const copy = {
        ...original
    };

    normalizeSettings(original);

    assert.deepEqual(
        original,
        copy
    );
});

// --------------------------------------------------
// Group D: Snowfall and performance limits
// T26 - T35
// --------------------------------------------------

test("Snowfall Off creates zero particles", function () {

    const result = getEffectiveSettings(
        settings({
            snow_intensity: "off"
        }),

        4
    );

    assert.equal(
        result.max_snow_particles,
        0
    );
});

test("Light snowfall creates twelve particles", function () {

    const result = getEffectiveSettings(
        settings({
            snow_intensity: "light"
        }),

        4
    );

    assert.equal(
        result.max_snow_particles,
        12
    );
});

test("Moderate snowfall creates twenty-four particles", function () {

    const result = getEffectiveSettings(
        settings({
            snow_intensity: "moderate"
        }),

        4
    );

    assert.equal(
        result.max_snow_particles,
        24
    );
});

test("Three-by-three boards support moderate snowfall", function () {

    const result = getEffectiveSettings(
        settings({
            snow_intensity: "moderate"
        }),

        3
    );

    assert.equal(
        result.max_snow_particles,
        24
    );
});

test("Six-by-six boards support moderate snowfall", function () {

    const result = getEffectiveSettings(
        settings({
            snow_intensity: "moderate"
        }),

        6
    );

    assert.equal(
        result.max_snow_particles,
        24
    );
});

test("Eight-by-eight boards limit moderate snowfall", function () {

    const result = getEffectiveSettings(
        settings({
            snow_intensity: "moderate"
        }),

        8
    );

    assert.equal(
        result.snow_intensity,
        "light"
    );

    assert.equal(
        result.max_snow_particles,
        8
    );
});

test("Ten-by-ten boards limit moderate snowfall", function () {

    const result = getEffectiveSettings(
        settings({
            snow_intensity: "moderate"
        }),

        10
    );

    assert.equal(
        result.snow_intensity,
        "light"
    );

    assert.equal(
        result.max_snow_particles,
        8
    );
});

test("Light snowfall is also limited on large boards", function () {

    [8, 10].forEach(function (size) {

        const result = getEffectiveSettings(
            settings({
                snow_intensity: "light"
            }),

            size
        );

        assert.equal(
            result.max_snow_particles,
            8
        );
    });
});

test("String board sizes are supported", function () {

    const result = getEffectiveSettings(
        settings({
            snow_intensity: "moderate"
        }),

        "10"
    );

    assert.equal(
        result.max_snow_particles,
        8
    );
});

test("Invalid board sizes use the default board size", function () {

    [
        0,
        -1,
        5,
        100,
        "invalid",
        null,
        undefined
    ].forEach(function (size) {

        const result = getEffectiveSettings(
            settings({
                snow_intensity: "moderate"
            }),

            size
        );

        assert.equal(
            result.max_snow_particles,
            24
        );
    });
});

// --------------------------------------------------
// Group E: Accessibility and settings independence
// T36 - T45
// --------------------------------------------------

test("Reduced motion disables light snowfall", function () {

    const result = getEffectiveSettings(
        settings({
            snow_intensity: "light"
        }),

        4,
        true
    );

    assert.equal(
        result.snow_intensity,
        "off"
    );

    assert.equal(
        result.max_snow_particles,
        0
    );
});

test("Reduced motion disables moderate snowfall", function () {

    const result = getEffectiveSettings(
        settings({
            snow_intensity: "moderate"
        }),

        4,
        true
    );

    assert.equal(
        result.max_snow_particles,
        0
    );
});

test("Reduced motion disables appearance transitions", function () {

    const result = getEffectiveSettings(
        settings({
            transitions_enabled: true
        }),

        4,
        true
    );

    assert.equal(
        result.transitions_enabled,
        false
    );
});

test("Reduced motion preserves the selected accent", function () {

    const result = getEffectiveSettings(
        settings({
            accent_color: "cranberry"
        }),

        4,
        true
    );

    assert.equal(
        result.accent_color,
        "cranberry"
    );
});

test("Reduced motion preserves the selected tile style", function () {

    const result = getEffectiveSettings(
        settings({
            tile_style: "festive"
        }),

        4,
        true
    );

    assert.equal(
        result.tile_style,
        "festive"
    );
});

test("Reduced motion permits static decorations", function () {

    const result = getEffectiveSettings(
        settings({
            decorations_enabled: true
        }),

        4,
        true
    );

    assert.equal(
        result.decorations_enabled,
        true
    );
});

test("Disabled decorations remain disabled", function () {

    const result = getEffectiveSettings(
        settings({
            decorations_enabled: false
        }),

        4,
        false
    );

    assert.equal(
        result.decorations_enabled,
        false
    );
});

test("Disabled transitions do not disable snowfall", function () {

    const result = getEffectiveSettings(
        settings({
            transitions_enabled: false,
            snow_intensity: "moderate"
        }),

        4,
        false
    );

    assert.equal(
        result.transitions_enabled,
        false
    );

    assert.equal(
        result.max_snow_particles,
        24
    );
});

test("Reduced motion overrides large-board snowfall limits", function () {

    const result = getEffectiveSettings(
        settings({
            snow_intensity: "moderate"
        }),

        10,
        true
    );

    assert.equal(
        result.snow_intensity,
        "off"
    );

    assert.equal(
        result.max_snow_particles,
        0
    );

    assert.equal(
        result.transitions_enabled,
        false
    );
});

test("Effective settings do not overwrite saved preferences", function () {

    const original = settings({
        accent_color: "gold",
        snow_intensity: "moderate",
        tile_style: "festive",
        transitions_enabled: true
    });

    const copy = {
        ...original
    };

    const limited = getEffectiveSettings(
        original,
        10,
        true
    );

    const restored = getEffectiveSettings(
        original,
        4,
        false
    );

    assert.deepEqual(
        original,
        copy
    );

    assert.equal(
        limited.max_snow_particles,
        0
    );

    assert.equal(
        restored.max_snow_particles,
        24
    );

    assert.equal(
        restored.transitions_enabled,
        true
    );

    assert.equal(
        restored.snow_intensity,
        "moderate"
    );
});

// --------------------------------------------------
// Group F: Static frontend integration checks
// T46 - T50
// --------------------------------------------------

test("Header loads customization stylesheets", function () {

    const header = readFile(
        "includes/header.php"
    );

    const previewStyle = header.indexOf(
        'href="assets/css/customization.css"'
    );

    const workshopStyle = header.indexOf(
        'href="assets/css/workshop-customization.css"'
    );

    assert.ok(previewStyle >= 0);

    assert.ok(workshopStyle > previewStyle);
});

test("Header loads customization after account preferences", function () {

    const header = readFile(
        "includes/header.php"
    );

    const preferencesScript = header.indexOf(
        'src="assets/js/player-preferences.js"'
    );

    const previewScript = header.indexOf(
        'src="assets/js/customization-preview.js"'
    );

    const workshopScript = header.indexOf(
        'src="assets/js/theme-customization.js"'
    );

    assert.ok(preferencesScript >= 0);

    assert.ok(previewScript > preferencesScript);

    assert.ok(workshopScript > previewScript);
});

test("Preferences page includes all customization controls", function () {

    const page = readFile(
        "preferences.php"
    );

    [
        "customization-form",
        "custom-accent-color",
        "custom-snow-intensity",
        "custom-tile-style",
        "custom-decorations",
        "custom-transitions",
        "customization-preview",
        "discard-customization-preview"
    ].forEach(function (id) {

        assert.ok(
            page.includes(`id="${id}"`),

            `Missing customization element: ${id}`
        );
    });

    assert.ok(
        page.includes('value="save_customization"')
    );

    assert.ok(
        page.includes('value="reset_customization"')
    );
});

test("Workshop stylesheet supports all accent and tile styles", function () {

    const css = readFile(
        "assets/css/workshop-customization.css"
    );

    [
        "evergreen",
        "cranberry",
        "gold",
        "ice"
    ].forEach(function (color) {

        assert.ok(
            css.includes(
                `[data-custom-accent="${color}"]`
            )
        );

        assert.ok(
            css.includes(
                `[data-display-mode="night"][data-custom-accent="${color}"]`
            )
        );
    });

    [
        "classic",
        "rounded",
        "festive"
    ].forEach(function (style) {

        assert.ok(
            css.includes(
                `[data-custom-tile-style="${style}"]`
            )
        );
    });
});

test("Workshop includes accessibility and lifecycle safeguards", function () {

    const css = readFile(
        "assets/css/workshop-customization.css"
    );

    const controller = readFile(
        "assets/js/theme-customization.js"
    );

    assert.ok(
        css.includes("prefers-reduced-motion: reduce")
    );

    assert.ok(
        css.includes('data-custom-motion="reduced"')
    );

    assert.ok(
        css.includes('data-custom-paused="true"')
    );

    assert.ok(
        css.includes("animation-play-state: paused")
    );

    assert.ok(
        css.includes("pointer-events: none")
    );

    assert.ok(
        css.includes(":focus-visible")
    );

    assert.ok(
        controller.includes('"visibilitychange"')
    );

    assert.ok(
        controller.includes('"pagehide"')
    );

    assert.ok(
        controller.includes('"pageshow"')
    );

    assert.ok(
        controller.includes("observer.disconnect()")
    );

    assert.ok(
        controller.includes("getAccountPreferences()")
    );

    assert.equal(
        controller.includes("localStorage"),
        false
    );
});

// --------------------------------------------------
// Final test summary
// --------------------------------------------------

console.log("\n----------------------------------------");

console.log("Theme Customization Test Summary");

console.log("----------------------------------------");

console.log(`Total tests: ${passed + failed}`);

console.log(`Passed: ${passed}`);

console.log(`Failed: ${failed}`);

if (failed > 0) {

    console.error(
        "\nSome theme customization tests failed."
    );

    process.exitCode = 1;

} else {

    console.log(
        "\nAll theme customization frontend tests passed."
    );
}