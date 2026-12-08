"use strict";

const assert = require("node:assert/strict");

const fs = require("node:fs");

const path = require("node:path");

const PuzzleVisuals = require(
    "../assets/js/puzzle-visuals.js"
);

const PuzzleEngine = require(
    "../assets/js/puzzle-engine.js"
);

let passed = 0;
let failed = 0;

function test(name, callback) {

    try {

        callback();

        passed++;

        console.log(`PASS: ${name}`);

    } catch (error) {

        failed++;

        console.error(`FAIL: ${name}`);

        console.error(error.message);
    }
}

// Create temporary storage for preference tests.
function createStorage() {

    const values = new Map();

    return {

        getItem(key) {

            return values.has(key)
                ? values.get(key)
                : null;
        },

        setItem(key, value) {

            values.set(key, String(value));
        }
    };
}

// T1: Verify default visual preferences.
test("T1 - Default preferences are correct", function () {

    const visuals = new PuzzleVisuals();

    assert.equal(visuals.theme, "workshop");

    assert.equal(visuals.mode, "numbers");
});

// T2: Verify all three festive themes.
test("T2 - All festive themes are supported", function () {

    const visuals = new PuzzleVisuals();

    for (const theme of [
        "workshop",
        "village",
        "winter"
    ]) {

        assert.equal(
            visuals.setTheme(theme),
            true
        );

        assert.equal(visuals.theme, theme);

        assert.ok(visuals.getTheme().image);
    }
});

// T3: Reject unsupported themes.
test("T3 - Invalid themes are rejected", function () {

    const visuals = new PuzzleVisuals();

    assert.equal(
        visuals.setTheme("unknown"),
        false
    );

    assert.equal(
        visuals.setTheme("__proto__"),
        false
    );

    assert.equal(visuals.theme, "workshop");
});

// T4: Verify all visual modes.
test("T4 - All visual modes are supported", function () {

    const visuals = new PuzzleVisuals();

    for (const mode of [
        "numbers",
        "image",
        "combined"
    ]) {

        assert.equal(
            visuals.setMode(mode),
            true
        );

        assert.equal(visuals.mode, mode);
    }
});

// T5: Reject invalid visual modes.
test("T5 - Invalid visual modes are rejected", function () {

    const visuals = new PuzzleVisuals();

    assert.equal(
        visuals.setMode("invalid"),
        false
    );

    assert.equal(visuals.mode, "numbers");
});

// T6: Verify that all theme images exist.
test("T6 - All local theme assets exist", function () {

    const visuals = new PuzzleVisuals();

    for (const theme of [
        "workshop",
        "village",
        "winter"
    ]) {

        visuals.setTheme(theme);

        const file = path.join(
            __dirname,
            "..",
            visuals.getTheme().image
        );

        assert.equal(fs.existsSync(file), true);

        assert.ok(fs.statSync(file).size > 0);
    }
});

// T7: Verify the first tile's image position.
test("T7 - First tile uses the top-left image section",
    function () {

        const visuals = new PuzzleVisuals();

        const style = visuals.getTileStyle(1, 4);

        assert.equal(style.row, 0);

        assert.equal(style.col, 0);

        assert.equal(
            style.backgroundPosition,
            "0% 0%"
        );

        assert.equal(
            style.backgroundSize,
            "400% 400%"
        );
    }
);

// T8: Verify the top-right image position.
test("T8 - Top-right tile uses the correct image section",
    function () {

        const visuals = new PuzzleVisuals();

        const style = visuals.getTileStyle(4, 4);

        assert.equal(style.row, 0);

        assert.equal(style.col, 3);

        assert.equal(
            style.backgroundPosition,
            "100% 0%"
        );
    }
);

// T9: Verify the final numbered tile.
test("T9 - Final numbered tile uses the correct image section",
    function () {

        const visuals = new PuzzleVisuals();

        const style = visuals.getTileStyle(15, 4);

        assert.equal(style.row, 3);

        assert.equal(style.col, 2);

        const coordinates =
            style.backgroundPosition.split(" ");

        assert.ok(
            Math.abs(
                parseFloat(coordinates[0]) -
                66.66666666666667
            ) < 0.0001
        );

        assert.equal(coordinates[1], "100%");
    }
);

// T10: Verify image scaling across all board sizes.
test("T10 - Image scaling supports every board size",
    function () {

        const visuals = new PuzzleVisuals();

        for (const size of [3, 4, 6, 8, 10]) {

            const style = visuals.getTileStyle(
                1,
                size
            );

            assert.equal(
                style.backgroundSize,
                `${size * 100}% ${size * 100}%`
            );
        }
    }
);

// T11: Verify every numbered tile's image coordinates.
test("T11 - Every tile has valid image coordinates",
    function () {

        const visuals = new PuzzleVisuals();

        for (const size of [3, 4, 6, 8, 10]) {

            for (
                let tile = 1;
                tile < size * size;
                tile++
            ) {

                const style = visuals.getTileStyle(
                    tile,
                    size
                );

                assert.equal(
                    style.row,
                    Math.floor((tile - 1) / size)
                );

                assert.equal(
                    style.col,
                    (tile - 1) % size
                );

                const coordinates =
                    style.backgroundPosition
                        .split(" ")
                        .map(parseFloat);

                for (const value of coordinates) {

                    assert.ok(value >= 0);

                    assert.ok(value <= 100);
                }
            }
        }
    }
);

// T12: Empty and invalid tiles must not display images.
test("T12 - Invalid tile values are rejected",
    function () {

        const visuals = new PuzzleVisuals();

        for (const tile of [0, -1, 16, 100, 1.5]) {

            assert.equal(
                visuals.getTileStyle(tile, 4),
                null
            );
        }
    }
);

// T13: Unsupported board sizes are rejected.
test("T13 - Unsupported board sizes are rejected",
    function () {

        const visuals = new PuzzleVisuals();

        for (const size of [0, 2, 5, 7, 12]) {

            assert.equal(
                visuals.getTileStyle(1, size),
                null
            );
        }
    }
);

// T14: Verify numbers-only presentation.
test("T14 - Numbers mode hides image portions",
    function () {

        const visuals = new PuzzleVisuals();

        visuals.setMode("numbers");

        const tile = visuals.getTilePresentation(1, 4);

        assert.equal(tile.showImage, false);

        assert.equal(tile.showNumber, true);
    }
);

// T15: Verify image-only presentation.
test("T15 - Image mode hides visible numbers",
    function () {

        const visuals = new PuzzleVisuals();

        visuals.setMode("image");

        const tile = visuals.getTilePresentation(1, 4);

        assert.equal(tile.showImage, true);

        assert.equal(tile.showNumber, false);

        assert.equal(tile.label, "Tile 1");
    }
);

// T16: Verify combined presentation.
test("T16 - Combined mode displays images and numbers",
    function () {

        const visuals = new PuzzleVisuals();

        visuals.setMode("combined");

        const tile = visuals.getTilePresentation(1, 4);

        assert.equal(tile.showImage, true);

        assert.equal(tile.showNumber, true);
    }
);

// T17: Verify preference persistence.
test("T17 - Visual preferences survive recreation",
    function () {

        const storage = createStorage();

        const first = new PuzzleVisuals({
            storage: storage
        });

        first.setTheme("winter");

        first.setMode("combined");

        const second = new PuzzleVisuals({
            storage: storage
        });

        assert.equal(second.theme, "winter");

        assert.equal(second.mode, "combined");
    }
);

// T18: Invalid saved preferences must not break the game.
test("T18 - Corrupted preferences are handled safely",
    function () {

        const storage = createStorage();

        storage.setItem(
            "santa_workshop_visual_preferences",
            "{invalid-json"
        );

        const visuals = new PuzzleVisuals({
            storage: storage
        });

        assert.equal(visuals.theme, "workshop");

        assert.equal(visuals.mode, "numbers");
    }
);

// T19: Storage failures must not prevent theme switching.
test("T19 - Visual settings work without storage",
    function () {

        const storage = {

            getItem() {

                throw new Error("Unavailable");
            },

            setItem() {

                throw new Error("Unavailable");
            }
        };

        const visuals = new PuzzleVisuals({
            storage: storage
        });

        assert.equal(
            visuals.setTheme("village"),
            true
        );

        assert.equal(
            visuals.setMode("image"),
            true
        );

        assert.equal(visuals.theme, "village");

        assert.equal(visuals.mode, "image");
    }
);

// T20: Visual changes must preserve puzzle state.
test("T20 - Visual changes preserve the puzzle state",
    function () {

        const engine = new PuzzleEngine(4);

        engine.shuffle();

        const visuals = new PuzzleVisuals();

        const originalBoard = [...engine.board];

        const originalMoves = engine.moves;

        visuals.setTheme("winter");

        visuals.setMode("combined");

        for (const tile of engine.board) {

            if (tile !== 0) {

                visuals.getTilePresentation(
                    tile,
                    engine.size
                );
            }
        }

        assert.deepEqual(
            engine.board,
            originalBoard
        );

        assert.equal(
            engine.moves,
            originalMoves
        );

        assert.equal(engine.isSolvable(), true);
    }
);

console.log("\n------------------------------");

console.log(`Passed: ${passed}`);

console.log(`Failed: ${failed}`);

console.log(`Total: ${passed + failed}`);

console.log("------------------------------");

if (failed > 0) {

    process.exitCode = 1;
}