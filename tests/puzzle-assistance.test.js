"use strict";

const assert = require("node:assert/strict");

const PuzzleEngine = require(
    "../assets/js/puzzle-engine.js"
);

const GameSession = require(
    "../assets/js/game-session.js"
);

const PuzzleAssistance = require(
    "../assets/js/puzzle-assistance.js"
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

// Create an active puzzle with a controllable clock.
function createGame(size = 4, board = null) {

    let currentTime = 1000000;

    const engine = new PuzzleEngine(size);

    if (board) {

        engine.loadBoard(board);

    } else {

        engine.shuffle();
    }

    const session = new GameSession({

        now: () => currentTime,

        clock: () => currentTime
    });

    session.start({

        size: size,

        initialBoard: engine.board
    });

    const assistance = new PuzzleAssistance(
        engine,
        session
    );

    return {

        engine,

        session,

        assistance,

        advance(milliseconds) {

            currentTime += milliseconds;
        },

        move(index) {

            const moved = engine.attemptMove(index);

            if (moved) {

                assistance.clearHint();

                session.recordMove(engine.board);

                if (engine.isSolved()) {

                    session.complete(engine.board);
                }
            }

            return moved;
        }
    };
}

// A puzzle that requires only one move.
const nearSolvedBoard = [

    1, 2, 3, 4,
    5, 6, 7, 8,
    9, 10, 11, 12,
    13, 14, 0, 15
];

// T1: Verify the initial assistance limits.
test("T1 - Initial assistance allowances are correct",
    function () {

        const { assistance } = createGame();

        assert.equal(
            assistance.getRemainingHints(),
            3
        );

        assert.equal(
            assistance.getRemainingUndos(),
            3
        );

        assert.equal(assistance.hintsUsed, 0);

        assert.equal(assistance.undosUsed, 0);
    }
);

// T2: Assistance is disabled before a puzzle starts.
test("T2 - Inactive puzzles reject assistance",
    function () {

        const engine = new PuzzleEngine(4);

        const session = new GameSession();

        const assistance = new PuzzleAssistance(
            engine,
            session
        );

        assert.equal(assistance.canHint(), false);

        assert.equal(assistance.canUndo(), false);

        assert.equal(assistance.requestHint(), null);

        assert.equal(assistance.undo(), false);
    }
);

// T3: Solved boards have zero Manhattan distance.
test("T3 - Solved board has zero Manhattan distance",
    function () {

        const { engine, assistance } = createGame();

        assert.equal(
            assistance.calculateManhattanDistance(
                engine.createSolvedBoard()
            ),
            0
        );
    }
);

// T4: Verify the distance of the architecture anchor.
test("T4 - Near-solved board has Manhattan distance one",
    function () {

        const { assistance } = createGame(
            4,
            nearSolvedBoard
        );

        assert.equal(
            assistance.calculateManhattanDistance(),
            1
        );
    }
);

// T5: The hint recommends the correct final tile.
test("T5 - Hint identifies the solving move",
    function () {

        const { assistance } = createGame(
            4,
            nearSolvedBoard
        );

        const hint = assistance.requestHint();

        assert.equal(hint.tile, 15);

        assert.equal(hint.index, 15);

        assert.equal(hint.distance, 0);

        assert.equal(hint.improvement, 1);
    }
);

// T6: A hint must not change the board.
test("T6 - Hint does not modify the puzzle",
    function () {

        const { engine, assistance } = createGame();

        const original = [...engine.board];

        assistance.requestHint();

        assert.deepEqual(engine.board, original);

        assert.equal(engine.moves, 0);

        assert.equal(engine.history.length, 0);
    }
);

// T7: Hint usage is recorded in the game session.
test("T7 - Hint usage is recorded correctly",
    function () {

        const { session, assistance } = createGame();

        assistance.requestHint();

        assert.equal(assistance.hintsUsed, 1);

        assert.equal(
            assistance.getRemainingHints(),
            2
        );

        assert.equal(
            session.getCurrentSession().hintsUsed,
            1
        );
    }
);

// T8: Prevent hints beyond the allowed limit.
test("T8 - Hint limit is enforced",
    function () {

        const { session, assistance } = createGame();

        for (let i = 0; i < 3; i++) {

            assert.notEqual(
                assistance.requestHint(),
                null
            );
        }

        assert.equal(
            assistance.requestHint(),
            null
        );

        assert.equal(assistance.canHint(), false);

        assert.equal(
            session.getCurrentSession().hintsUsed,
            3
        );
    }
);

// T9: Hints must always recommend legal moves.
test("T9 - Hints are legal for every board size",
    function () {

        for (const size of [3, 4, 6, 8, 10]) {

            for (let i = 0; i < 20; i++) {

                const {
                    engine,
                    assistance
                } = createGame(size);

                const hint = assistance.requestHint();

                assert.notEqual(hint, null);

                assert.equal(
                    engine.canMove(hint.index),
                    true
                );

                assert.equal(
                    engine.board[hint.index],
                    hint.tile
                );
            }
        }
    }
);

// T10: Verify that the hint chooses a minimum-distance move.
test("T10 - Hint selects the best legal heuristic move",
    function () {

        const { engine, assistance } = createGame();

        const hint = assistance.findBestMove();

        const blank = engine.getBlankIndex();

        const distances = engine.getLegalMoves().map(
            function (index) {

                const board = [...engine.board];

                board[blank] = board[index];

                board[index] = 0;

                return assistance
                    .calculateManhattanDistance(board);
            }
        );

        assert.equal(
            hint.distance,
            Math.min(...distances)
        );
    }
);

// T11: Undo is unavailable without move history.
test("T11 - Undo requires a previous move",
    function () {

        const { assistance } = createGame();

        assert.equal(assistance.canUndo(), false);

        assert.equal(assistance.undo(), false);

        assert.equal(assistance.undosUsed, 0);
    }
);

// T12: Undo restores the previous board.
test("T12 - Undo restores the previous puzzle state",
    function () {

        const game = createGame(
            4,
            nearSolvedBoard
        );

        const original = [...game.engine.board];

        // Move tile 14 instead of solving the puzzle.
        assert.equal(game.move(13), true);

        assert.equal(game.assistance.undo(), true);

        assert.deepEqual(
            game.engine.board,
            original
        );

        assert.equal(
            game.engine.isSolvable(),
            true
        );

        assert.equal(
            game.engine.history.length,
            0
        );
    }
);

// T13: Undo retains the total successful move count.
test("T13 - Undo preserves cumulative move counts",
    function () {

        const game = createGame(
            4,
            nearSolvedBoard
        );

        game.move(13);

        game.assistance.undo();

        assert.equal(game.engine.moves, 1);

        assert.equal(
            game.session.getCurrentSession().moves,
            1
        );
    }
);

// T14: Undo updates the session's final board.
test("T14 - Undo updates session state correctly",
    function () {

        const game = createGame(
            4,
            nearSolvedBoard
        );

        game.move(13);

        game.assistance.undo();

        const session =
            game.session.getCurrentSession();

        assert.equal(session.undosUsed, 1);

        assert.deepEqual(
            session.finalBoard,
            nearSolvedBoard
        );

        assert.equal(
            game.assistance.getRemainingUndos(),
            2
        );
    }
);

// T15: Prevent undo actions beyond the allowed limit.
test("T15 - Undo limit is enforced",
    function () {

        const game = createGame(
            4,
            nearSolvedBoard
        );

        for (let i = 0; i < 3; i++) {

            assert.equal(game.move(13), true);

            assert.equal(
                game.assistance.undo(),
                true
            );
        }

        game.move(13);

        const original = [...game.engine.board];

        assert.equal(
            game.assistance.undo(),
            false
        );

        assert.deepEqual(
            game.engine.board,
            original
        );

        assert.equal(
            game.session.getCurrentSession().undosUsed,
            3
        );
    }
);

// T16: Assistance does not restart or pause the timer.
test("T16 - Assistance preserves elapsed time",
    function () {

        const game = createGame(
            4,
            nearSolvedBoard
        );

        game.advance(5000);

        game.assistance.requestHint();

        game.move(13);

        game.advance(3000);

        game.assistance.undo();

        assert.equal(
            game.session.getElapsedMs(),
            8000
        );
    }
);

// T17: Completed puzzles reject assistance.
test("T17 - Completed puzzles disable assistance",
    function () {

        const game = createGame(
            4,
            nearSolvedBoard
        );

        game.move(15);

        assert.equal(
            game.engine.status,
            "completed"
        );

        assert.equal(
            game.assistance.requestHint(),
            null
        );

        assert.equal(
            game.assistance.undo(),
            false
        );
    }
);

// T18: Reset restores assistance allowances.
test("T18 - New attempts reset assistance allowances",
    function () {

        const game = createGame(
            4,
            nearSolvedBoard
        );

        game.assistance.requestHint();

        game.move(13);

        game.assistance.undo();

        game.session.abandon("reset");

        game.engine.reset();

        game.session.start({

            initialBoard: game.engine.board
        });

        game.assistance.reset(game.engine);

        assert.equal(
            game.assistance.getRemainingHints(),
            3
        );

        assert.equal(
            game.assistance.getRemainingUndos(),
            3
        );

        assert.equal(
            game.assistance.lastHint,
            null
        );

        assert.equal(
            game.session.getCurrentSession().hintsUsed,
            0
        );
    }
);

// T19: Successful moves clear old hint highlights.
test("T19 - Successful moves clear previous hints",
    function () {

        const game = createGame(
            4,
            nearSolvedBoard
        );

        game.assistance.requestHint();

        assert.notEqual(
            game.assistance.lastHint,
            null
        );

        game.move(13);

        assert.equal(
            game.assistance.lastHint,
            null
        );
    }
);

// T20: Completed sessions retain assistance statistics.
test("T20 - Completed history preserves assistance usage",
    function () {

        const game = createGame(
            4,
            nearSolvedBoard
        );

        game.assistance.requestHint();

        game.move(13);

        game.assistance.undo();

        game.move(15);

        const completed =
            game.session.getCompletedGames()[0];

        assert.equal(completed.hintsUsed, 1);

        assert.equal(completed.undosUsed, 1);

        assert.equal(completed.moves, 2);

        assert.equal(completed.status, "completed");

        assert.deepEqual(
            completed.finalBoard,
            game.engine.createSolvedBoard()
        );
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