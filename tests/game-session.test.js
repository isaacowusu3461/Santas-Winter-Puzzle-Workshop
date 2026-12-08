"use strict";

const assert = require("node:assert/strict");

const GameSession = require(
    "../assets/js/game-session.js"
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

// Create a temporary storage implementation for testing.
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
        },

        removeItem(key) {

            values.delete(key);
        }
    };
}

// Create a session manager with a controllable clock.
function createManager(storage = createStorage()) {

    let currentTime = 1000000;

    const manager = new GameSession({

        storage: storage,

        now: () => currentTime,

        clock: () => currentTime
    });

    return {

        manager,

        storage,

        advance(milliseconds) {

            currentTime += milliseconds;
        }
    };
}

// T1: No session exists before a game starts.
test("T1 - Initial session state is ready", function () {

    const { manager } = createManager();

    assert.equal(manager.isPlaying(), false);

    assert.equal(manager.getCurrentSession(), null);

    assert.equal(manager.getElapsedMs(), 0);

    assert.equal(manager.getHistory().length, 0);
});

// T2: Start a game session.
test("T2 - New session starts correctly", function () {

    const { manager } = createManager();

    const session = manager.start({

        size: 4,

        theme: "workshop",

        difficulty: "normal"
    });

    assert.equal(session.status, "playing");

    assert.equal(session.size, 4);

    assert.equal(session.moves, 0);

    assert.equal(session.elapsedMs, 0);

    assert.equal(manager.isPlaying(), true);
});

// T3: Verify elapsed time.
test("T3 - Timer measures elapsed time correctly", function () {

    const { manager, advance } = createManager();

    manager.start();

    advance(5000);

    assert.equal(manager.getElapsedMs(), 5000);

    advance(2500);

    assert.equal(manager.getElapsedMs(), 7500);
});

// T4: Verify timer formatting.
test("T4 - Timer formatting is correct", function () {

    assert.equal(GameSession.formatTime(0), "00:00");

    assert.equal(GameSession.formatTime(9000), "00:09");

    assert.equal(GameSession.formatTime(65000), "01:05");

    assert.equal(
        GameSession.formatTime(3661000),
        "01:01:01"
    );
});

// T5: Record valid moves.
test("T5 - Valid moves are recorded", function () {

    const { manager } = createManager();

    manager.start();

    manager.recordMove();

    manager.recordMove();

    assert.equal(
        manager.getCurrentSession().moves,
        2
    );
});

// T6: Invalid moves are counted separately.
test("T6 - Invalid moves do not increase valid moves", function () {

    const { manager } = createManager();

    manager.start();

    manager.recordMove();

    manager.recordInvalidMove();

    manager.recordInvalidMove();

    const session = manager.getCurrentSession();

    assert.equal(session.moves, 1);

    assert.equal(session.invalidMoves, 2);
});

// T7: Record hints and undo actions.
test("T7 - Assistance usage is tracked", function () {

    const { manager } = createManager();

    manager.start();

    manager.recordHint();

    manager.recordHint();

    manager.recordUndo();

    const session = manager.getCurrentSession();

    assert.equal(session.hintsUsed, 2);

    assert.equal(session.undosUsed, 1);
});

// T8: Completing a game stops the timer.
test("T8 - Completion stops the timer", function () {

    const { manager, advance } = createManager();

    manager.start();

    advance(12000);

    manager.complete();

    advance(10000);

    assert.equal(manager.getElapsedMs(), 12000);

    assert.equal(
        manager.getCurrentSession().status,
        "completed"
    );

    assert.equal(manager.isPlaying(), false);
});

// T9: Abandon an unfinished game.
test("T9 - Abandoned games are recorded correctly", function () {

    const { manager, advance } = createManager();

    manager.start();

    advance(8000);

    manager.abandon("left-page");

    const session = manager.getCurrentSession();

    assert.equal(session.status, "abandoned");

    assert.equal(session.endReason, "left-page");

    assert.equal(session.elapsedMs, 8000);

    assert.equal(manager.getCompletedGames().length, 0);
});

// T10: Starting a new game abandons the previous game.
test("T10 - New games close unfinished sessions", function () {

    const { manager } = createManager();

    manager.start();

    const firstId = manager.getCurrentSession().id;

    manager.start();

    const secondId = manager.getCurrentSession().id;

    assert.notEqual(firstId, secondId);

    assert.equal(manager.getHistory().length, 1);

    assert.equal(
        manager.getHistory()[0].status,
        "abandoned"
    );

    assert.equal(
        manager.getCurrentSession().status,
        "playing"
    );
});

// T11: Reset creates a separate attempt.
test("T11 - Reset clears time and move counts", function () {

    const { manager, advance } = createManager();

    manager.start();

    manager.recordMove();

    advance(5000);

    manager.abandon("reset");

    manager.start();

    assert.equal(manager.getElapsedMs(), 0);

    assert.equal(manager.getCurrentSession().moves, 0);

    assert.equal(
        manager.getHistory()[0].endReason,
        "reset"
    );
});

// T12: Prevent duplicate completion records.
test("T12 - Completed sessions cannot be saved twice", function () {

    const { manager } = createManager();

    manager.start();

    manager.complete();

    assert.equal(manager.complete(), null);

    assert.equal(manager.abandon(), null);

    assert.equal(manager.getHistory().length, 1);
});

// T13: Reject actions outside an active session.
test("T13 - Inactive sessions reject actions", function () {

    const { manager } = createManager();

    assert.equal(manager.recordMove(), false);

    assert.equal(manager.recordInvalidMove(), false);

    assert.equal(manager.recordHint(), false);

    assert.equal(manager.recordUndo(), false);

    manager.start();

    manager.complete();

    assert.equal(manager.recordMove(), false);
});

// T14: Verify persistent history.
test("T14 - Session history survives manager recreation", function () {

    const storage = createStorage();

    const first = createManager(storage);

    first.manager.start();

    first.advance(15000);

    first.manager.complete();

    const second = createManager(storage);

    assert.equal(second.manager.getHistory().length, 1);

    assert.equal(
        second.manager.getHistory()[0].elapsedMs,
        15000
    );

    assert.equal(
        second.manager.getCompletedGames().length,
        1
    );
});

// T15: Handle invalid local storage data.
test("T15 - Corrupted history is handled safely", function () {

    const storage = createStorage();

    storage.setItem(
        "santa_workshop_game_history",
        "{invalid-json"
    );

    const { manager } = createManager(storage);

    assert.deepEqual(manager.getHistory(), []);

    manager.start();

    manager.complete();

    assert.equal(manager.getHistory().length, 1);
});

// T16: Abandoned games must not affect completed game estimates.
test("T16 - Abandoned fourth game is excluded", function () {

    const { manager, advance } = createManager();

    const times = [30000, 25000, 20000];

    for (const time of times) {

        manager.start();

        manager.recordMove();

        advance(time);

        manager.complete();
    }

    const before = manager.getRecentCompletedGames(3);

    manager.start();

    advance(120000);

    manager.recordMove();

    manager.abandon("left-page");

    const after = manager.getRecentCompletedGames(3);

    assert.deepEqual(before, after);

    assert.equal(after.length, 3);

    assert.equal(manager.getHistory().length, 4);

    assert.equal(
        manager.getStatistics().averageTimeMs,
        25000
    );
});

// T17: Verify player statistics.
test("T17 - Performance statistics are calculated correctly", function () {

    const { manager, advance } = createManager();

    manager.start();

    manager.recordMove();

    manager.recordMove();

    advance(10000);

    manager.complete();

    manager.start();

    manager.recordMove();

    manager.recordMove();

    manager.recordMove();

    manager.recordMove();

    advance(20000);

    manager.complete();

    manager.start();

    advance(90000);

    manager.abandon();

    const stats = manager.getStatistics();

    assert.equal(stats.gamesPlayed, 3);

    assert.equal(stats.gamesCompleted, 2);

    assert.equal(stats.gamesAbandoned, 1);

    assert.equal(stats.bestTimeMs, 10000);

    assert.equal(stats.averageTimeMs, 15000);

    assert.equal(stats.averageMoves, 3);

    assert.equal(stats.completionRate, 67);
});

// T18: Verify engine and session integration.
test("T18 - Solving a puzzle completes its game session", function () {

    const { manager, advance } = createManager();

    const engine = new PuzzleEngine(4);

    engine.loadBoard([
        1, 2, 3, 4,
        5, 6, 7, 8,
        9, 10, 11, 12,
        13, 14, 0, 15
    ]);

    manager.start({

        size: 4,

        initialBoard: engine.board
    });

    advance(3000);

    assert.equal(engine.attemptMove(15), true);

    manager.recordMove(engine.board);

    assert.equal(engine.isSolved(), true);

    manager.complete(engine.board);

    const session = manager.getCurrentSession();

    assert.equal(session.status, "completed");

    assert.equal(session.moves, 1);

    assert.equal(session.elapsedMs, 3000);

    assert.deepEqual(
        session.finalBoard,
        engine.createSolvedBoard()
    );
});

// T19: Returned history cannot modify saved records.
test("T19 - Session history returns independent copies", function () {

    const { manager } = createManager();

    manager.start({

        initialBoard: [1, 2, 3, 0]
    });

    manager.complete();

    const history = manager.getHistory();

    history[0].moves = 999;

    history[0].initialBoard[0] = 999;

    assert.equal(manager.getHistory()[0].moves, 0);

    assert.equal(
        manager.getHistory()[0].initialBoard[0],
        1
    );
});

// T20: Game sessions work without persistent storage.
test("T20 - Storage failures do not stop gameplay", function () {

    const storage = {

        getItem() {

            throw new Error("Storage unavailable");
        },

        setItem() {

            throw new Error("Storage unavailable");
        }
    };

    const { manager } = createManager(storage);

    manager.start();

    manager.recordMove();

    manager.complete();

    assert.equal(manager.getHistory().length, 1);

    assert.equal(manager.getCompletedGames().length, 1);

    assert.equal(manager.saveHistory(), false);
});

console.log("\n------------------------------");

console.log(`Passed: ${passed}`);

console.log(`Failed: ${failed}`);

console.log(`Total: ${passed + failed}`);

console.log("------------------------------");

if (failed > 0) {

    process.exitCode = 1;
}