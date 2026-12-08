"use strict";

class GameSession {

    constructor(options = {}) {

        this.now = options.now || (() => Date.now());

        this.clock = options.clock || (() => {

            if (typeof performance !== "undefined") {
                return performance.now();
            }

            return Date.now();
        });

        this.storage = options.storage || null;

        this.storageKey = "santa_workshop_game_history";

        this.currentSession = null;
        this.startedClock = null;

        this.history = this.loadHistory();
    }

    // Load previous game sessions from local storage.
    loadHistory() {

        if (!this.storage) {
            return [];
        }

        try {

            const saved = this.storage.getItem(
                this.storageKey
            );

            if (!saved) {
                return [];
            }

            const history = JSON.parse(saved);

            if (!Array.isArray(history)) {
                return [];
            }

            return history.filter(function (session) {

                return session &&
                    typeof session.id === "string" &&
                    ["completed", "abandoned"].includes(
                        session.status
                    ) &&
                    Number.isFinite(session.elapsedMs) &&
                    session.elapsedMs >= 0 &&
                    Number.isInteger(session.moves) &&
                    session.moves >= 0;
            });

        } catch (error) {

            return [];
        }
    }

    // Save finished sessions to local storage.
    saveHistory() {

        if (!this.storage) {
            return false;
        }

        try {

            this.storage.setItem(
                this.storageKey,
                JSON.stringify(this.history)
            );

            return true;

        } catch (error) {

            return false;
        }
    }

    // Generate a unique identifier for a game session.
    createId() {

        if (
            typeof crypto !== "undefined" &&
            typeof crypto.randomUUID === "function"
        ) {
            return crypto.randomUUID();
        }

        return `${this.now()}-${Math.random()
            .toString(36)
            .slice(2)}`;
    }

    // Start tracking a new puzzle attempt.
    start(options = {}) {

        if (this.isPlaying()) {
            this.abandon("new-game");
        }

        const size = options.size || 4;

        this.currentSession = {

            id: this.createId(),

            size: size,

            theme: options.theme || "workshop",

            difficulty: options.difficulty || "normal",

            visualMode: options.visualMode || "numbers",

            initialBoard: [...(options.initialBoard || [])],

            finalBoard: [...(options.initialBoard || [])],

            startedAt: this.now(),

            endedAt: null,

            elapsedMs: 0,

            moves: 0,

            invalidMoves: 0,

            hintsUsed: 0,

            undosUsed: 0,

            status: "playing",

            endReason: null
        };

        this.startedClock = this.clock();

        return this.getCurrentSession();
    }

    // Check whether a game is currently active.
    isPlaying() {

        return this.currentSession !== null &&
            this.currentSession.status === "playing";
    }

    // Calculate elapsed time without counting timer ticks.
    getElapsedMs() {

        if (!this.currentSession) {
            return 0;
        }

        if (!this.isPlaying()) {
            return this.currentSession.elapsedMs;
        }

        return Math.max(
            0,
            Math.floor(
                this.clock() - this.startedClock
            )
        );
    }

    // Convert milliseconds into a readable timer.
    static formatTime(milliseconds) {

        const totalSeconds = Math.floor(
            Math.max(0, milliseconds) / 1000
        );

        const hours = Math.floor(totalSeconds / 3600);

        const minutes = Math.floor(
            (totalSeconds % 3600) / 60
        );

        const seconds = totalSeconds % 60;

        const formattedMinutes = String(minutes)
            .padStart(2, "0");

        const formattedSeconds = String(seconds)
            .padStart(2, "0");

        if (hours > 0) {

            return `${String(hours).padStart(2, "0")}:` +
                `${formattedMinutes}:${formattedSeconds}`;
        }

        return `${formattedMinutes}:${formattedSeconds}`;
    }

    // Record a successful puzzle move.
    recordMove(board) {

        if (!this.isPlaying()) {
            return false;
        }

        this.currentSession.moves++;

        if (Array.isArray(board)) {
            this.currentSession.finalBoard = [...board];
        }

        return true;
    }

    // Record an unsuccessful move separately.
    recordInvalidMove() {

        if (!this.isPlaying()) {
            return false;
        }

        this.currentSession.invalidMoves++;

        return true;
    }

    // Record assistance for future difficulty calculations.
    recordHint() {

        if (!this.isPlaying()) {
            return false;
        }

        this.currentSession.hintsUsed++;

        return true;
    }

    recordUndo(board) {

        if (!this.isPlaying()) {
            return false;
        }

        this.currentSession.undosUsed++;

        if (Array.isArray(board)) {
            this.currentSession.finalBoard = [...board];
        }

        return true;
    }

    // Finish a session and prevent duplicate history entries.
    finish(status, reason, finalBoard = null) {

        if (!this.isPlaying()) {
            return null;
        }

        if (!["completed", "abandoned"].includes(status)) {
            return null;
        }

        const elapsedMs = this.getElapsedMs();

        this.currentSession.elapsedMs = elapsedMs;

        this.currentSession.endedAt = this.now();

        this.currentSession.status = status;

        this.currentSession.endReason = reason;

        if (Array.isArray(finalBoard)) {

            this.currentSession.finalBoard = [
                ...finalBoard
            ];
        }

        const finishedSession = this.getCurrentSession();

        this.history.push(finishedSession);

        // Limit temporary browser storage usage.
        if (this.history.length > 200) {

            this.history = this.history.slice(-200);
        }

        this.saveHistory();

        return this.getCurrentSession();
    }

    // Mark a puzzle as completed.
    complete(finalBoard) {

        return this.finish(
            "completed",
            "solved",
            finalBoard
        );
    }

    // Mark a puzzle as abandoned.
    abandon(reason = "left-game") {

        return this.finish(
            "abandoned",
            reason
        );
    }

    // Return a copy of the current session.
    getCurrentSession() {

        if (!this.currentSession) {
            return null;
        }

        return {

            ...this.currentSession,

            elapsedMs: this.getElapsedMs(),

            initialBoard: [
                ...this.currentSession.initialBoard
            ],

            finalBoard: [
                ...this.currentSession.finalBoard
            ]
        };
    }

    // Return independent copies of saved sessions.
    getHistory() {

        return JSON.parse(
            JSON.stringify(this.history)
        );
    }

    // Only completed games should influence performance.
    getCompletedGames() {

        return this.getHistory().filter(
            function (session) {

                return session.status === "completed";
            }
        );
    }

    // Return the most recent completed games.
    getRecentCompletedGames(limit = 3) {

        if (!Number.isInteger(limit) || limit < 1) {
            return [];
        }

        return this.getCompletedGames().slice(-limit);
    }

    // Calculate basic performance statistics.
    getStatistics() {

        const completed = this.getCompletedGames();

        const abandoned = this.history.filter(
            function (session) {

                return session.status === "abandoned";
            }
        );

        const totalTime = completed.reduce(
            function (sum, session) {

                return sum + session.elapsedMs;
            },
            0
        );

        const totalMoves = completed.reduce(
            function (sum, session) {

                return sum + session.moves;
            },
            0
        );

        return {

            gamesPlayed: this.history.length,

            gamesCompleted: completed.length,

            gamesAbandoned: abandoned.length,

            bestTimeMs: completed.length > 0
                ? Math.min(
                    ...completed.map(
                        session => session.elapsedMs
                    )
                )
                : null,

            averageTimeMs: completed.length > 0
                ? Math.round(totalTime / completed.length)
                : null,

            averageMoves: completed.length > 0
                ? Math.round(totalMoves / completed.length)
                : null,

            completionRate: this.history.length > 0
                ? Math.round(
                    completed.length /
                    this.history.length * 100
                )
                : 0
        };
    }
}

// Export the session manager for automated tests.
if (
    typeof module !== "undefined" &&
    module.exports
) {
    module.exports = GameSession;
}