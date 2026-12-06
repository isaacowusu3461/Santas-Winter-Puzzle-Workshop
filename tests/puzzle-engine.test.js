"use strict";

const assert = require("node:assert/strict");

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

// T1: Default puzzle configuration.
test("T1 - Default 4x4 board is valid", function () {

    const engine = new PuzzleEngine();

    assert.equal(engine.size, 4);
    assert.equal(engine.board.length, 16);
    assert.equal(engine.getBlankIndex(), 15);
    assert.equal(engine.isValidBoard(), true);
    assert.equal(engine.isSolved(), true);
});

// T2: Reject unsupported board sizes.
test("T2 - Unsupported board sizes are rejected", function () {

    assert.throws(function () {
        new PuzzleEngine(5);
    });

});

// T3: Complete the proposal's architecture anchor puzzle.
test("T3 - Legal move completes the puzzle", function () {

    const engine = new PuzzleEngine(4);

    engine.loadBoard([
        1, 2, 3, 4,
        5, 6, 7, 8,
        9, 10, 11, 12,
        13, 14, 0, 15
    ]);

    assert.equal(engine.attemptMove(15), true);
    assert.equal(engine.moves, 1);
    assert.equal(engine.isSolved(), true);
    assert.equal(engine.status, "completed");
});

// T4: Reject a tile that is not adjacent.
test("T4 - Illegal move does not change the board", function () {

    const engine = new PuzzleEngine(4);

    engine.loadBoard([
        1, 2, 3, 4,
        5, 6, 7, 8,
        9, 10, 11, 12,
        13, 14, 0, 15
    ]);

    const originalBoard = [...engine.board];

    assert.equal(engine.attemptMove(0), false);
    assert.equal(engine.moves, 0);
    assert.deepEqual(engine.board, originalBoard);
});

// T5: Reject diagonal moves.
test("T5 - Diagonal movement is rejected", function () {

    const engine = new PuzzleEngine(4);

    engine.loadBoard([
        1, 2, 3, 4,
        5, 6, 7, 8,
        9, 10, 11, 12,
        13, 14, 0, 15
    ]);

    assert.equal(engine.attemptMove(9), false);
    assert.equal(engine.moves, 0);
});

// T6: Prevent movement across row boundaries.
test("T6 - Row wrapping is rejected", function () {

    const engine = new PuzzleEngine(4);

    engine.loadBoard([
        1, 2, 3, 0,
        5, 6, 7, 4,
        9, 10, 11, 8,
        13, 14, 15, 12
    ]);

    assert.equal(engine.getBlankIndex(), 3);
    assert.equal(engine.canMove(4), false);
    assert.equal(engine.attemptMove(4), false);
});

// T7: Reject invalid tile indices.
test("T7 - Invalid tile indices are rejected", function () {

    const engine = new PuzzleEngine(4);

    engine.shuffle();

    assert.equal(engine.attemptMove(-1), false);
    assert.equal(engine.attemptMove(16), false);
    assert.equal(engine.attemptMove(2.5), false);
    assert.equal(engine.attemptMove("2"), false);
    assert.equal(engine.moves, 0);
});

// T8: Reject duplicate or missing tiles.
test("T8 - Invalid board configurations are rejected", function () {

    const engine = new PuzzleEngine(4);

    assert.equal(
        engine.isValidBoard([
            1, 1, 3, 4,
            5, 6, 7, 8,
            9, 10, 11, 12,
            13, 14, 15, 0
        ]),
        false
    );

    assert.equal(engine.isValidBoard([1, 2, 0]), false);

    assert.throws(function () {
        engine.loadBoard([1, 2, 0]);
    });
});

// T9: Reject an unsolvable even-width board.
test("T9 - Unsolvable 4x4 board is rejected", function () {

    const engine = new PuzzleEngine(4);

    const board = [
        1, 2, 3, 4,
        5, 6, 7, 8,
        9, 10, 11, 12,
        13, 15, 14, 0
    ];

    assert.equal(engine.isSolvable(board), false);

    assert.throws(function () {
        engine.loadBoard(board);
    });
});

// T10: Reject an unsolvable odd-width board.
test("T10 - Unsolvable 3x3 board is rejected", function () {

    const engine = new PuzzleEngine(3);

    const board = [
        1, 2, 3,
        4, 5, 6,
        8, 7, 0
    ];

    assert.equal(engine.isSolvable(board), false);
});

// T11: Verify shuffling for every supported board size.
test("T11 - All supported board sizes generate solvable puzzles",
    function () {

        const sizes = [3, 4, 6, 8, 10];

        for (const size of sizes) {

            const engine = new PuzzleEngine(size);

            for (let i = 0; i < 100; i++) {

                engine.shuffle();

                assert.equal(engine.isValidBoard(), true);
                assert.equal(engine.isSolvable(), true);
                assert.equal(engine.isSolved(), false);
                assert.equal(engine.moves, 0);
                assert.equal(engine.status, "playing");

            }
        }
    }
);

// T12: Reset restores the original shuffled board.
test("T12 - Reset restores the original puzzle", function () {

    const engine = new PuzzleEngine(4);

    engine.shuffle();

    const originalBoard = [...engine.board];

    const legalMove = engine.getLegalMoves()[0];

    assert.equal(engine.attemptMove(legalMove), true);
    assert.equal(engine.moves, 1);

    engine.reset();

    assert.deepEqual(engine.board, originalBoard);
    assert.equal(engine.moves, 0);
    assert.equal(engine.history.length, 0);
    assert.equal(engine.status, "playing");
});

// T13: Prevent movement after puzzle completion.
test("T13 - Completed puzzles reject further moves", function () {

    const engine = new PuzzleEngine(4);

    engine.loadBoard([
        1, 2, 3, 4,
        5, 6, 7, 8,
        9, 10, 11, 12,
        13, 14, 0, 15
    ]);

    engine.attemptMove(15);

    const completedBoard = [...engine.board];

    assert.equal(engine.attemptMove(14), false);
    assert.equal(engine.moves, 1);
    assert.deepEqual(engine.board, completedBoard);
});

// T14: Returned game state cannot modify the engine.
test("T14 - Game state returns an independent board copy",
    function () {

        const engine = new PuzzleEngine(4);

        const state = engine.getState();

        state.board[0] = 99;

        assert.equal(engine.board[0], 1);
        assert.equal(engine.isValidBoard(), true);
    }
);

// T15: Legal moves preserve the puzzle invariant.
test("T15 - Legal moves preserve all tiles and solvability",
    function () {

        const engine = new PuzzleEngine(4);

        engine.shuffle();

        for (let i = 0; i < 100; i++) {

            if (engine.status === "completed") {
                engine.shuffle();
            }

            const legalMoves = engine.getLegalMoves();

            const index = legalMoves[
                Math.floor(Math.random() * legalMoves.length)
            ];

            assert.equal(engine.attemptMove(index), true);
            assert.equal(engine.isValidBoard(), true);
            assert.equal(engine.isSolvable(), true);
        }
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