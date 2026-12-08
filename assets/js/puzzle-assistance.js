"use strict";

class PuzzleAssistance {

    constructor(engine, sessionManager, options = {}) {

        this.engine = engine;
        this.sessionManager = sessionManager;

        this.maxHints = options.maxHints ?? 3;
        this.maxUndos = options.maxUndos ?? 3;

        this.hintsUsed = 0;
        this.undosUsed = 0;

        this.lastHint = null;
    }

    // Reset assistance when a new attempt starts.
    reset(engine = this.engine) {

        this.engine = engine;

        this.hintsUsed = 0;
        this.undosUsed = 0;

        this.lastHint = null;
    }

    getRemainingHints() {

        return Math.max(
            0,
            this.maxHints - this.hintsUsed
        );
    }

    getRemainingUndos() {

        return Math.max(
            0,
            this.maxUndos - this.undosUsed
        );
    }

    isPlaying() {

        return this.engine.status === "playing" &&
            this.sessionManager.isPlaying();
    }

    canHint() {

        return this.isPlaying() &&
            this.getRemainingHints() > 0;
    }

    canUndo() {

        return this.isPlaying() &&
            this.getRemainingUndos() > 0 &&
            this.engine.history.length > 0;
    }

    // Calculate the total distance from the solved board.
    calculateManhattanDistance(board = this.engine.board) {

        const size = this.engine.size;

        let distance = 0;

        for (let i = 0; i < board.length; i++) {

            const tile = board[i];

            // The empty space is not included.
            if (tile === 0) {
                continue;
            }

            const currentRow = Math.floor(i / size);
            const currentCol = i % size;

            const goalIndex = tile - 1;

            const goalRow = Math.floor(
                goalIndex / size
            );

            const goalCol = goalIndex % size;

            distance +=
                Math.abs(currentRow - goalRow) +
                Math.abs(currentCol - goalCol);
        }

        return distance;
    }

    // Evaluate every legal move without changing the board.
    findBestMove() {

        if (!this.isPlaying()) {
            return null;
        }

        const legalMoves = this.engine.getLegalMoves();

        const blankIndex = this.engine.getBlankIndex();

        const currentDistance =
            this.calculateManhattanDistance();

        let bestMove = null;

        for (const index of legalMoves) {

            const candidateBoard = [
                ...this.engine.board
            ];

            const tile = candidateBoard[index];

            candidateBoard[blankIndex] = tile;

            candidateBoard[index] = 0;

            const distance =
                this.calculateManhattanDistance(
                    candidateBoard
                );

            const candidate = {

                index: index,

                tile: tile,

                distance: distance,

                improvement:
                    currentDistance - distance
            };

            if (
                bestMove === null ||
                candidate.distance < bestMove.distance
            ) {

                bestMove = candidate;
            }
        }

        return bestMove;
    }

    // Request a hint without moving any tiles.
    requestHint() {

        if (!this.canHint()) {
            return null;
        }

        const bestMove = this.findBestMove();

        if (!bestMove) {
            return null;
        }

        if (!this.sessionManager.recordHint()) {
            return null;
        }

        this.hintsUsed++;

        this.lastHint = {

            ...bestMove
        };

        return {

            ...bestMove
        };
    }

    // Remove the previous hint highlight.
    clearHint() {

        this.lastHint = null;
    }

    // Restore the board before the last successful move.
    undo() {

        if (!this.canUndo()) {
            return false;
        }

        const previousBoard =
            this.engine.history[
                this.engine.history.length - 1
            ];

        if (
            !this.engine.isValidBoard(previousBoard) ||
            !this.engine.isSolvable(previousBoard)
        ) {
            return false;
        }

        if (
            !this.sessionManager.recordUndo(
                previousBoard
            )
        ) {
            return false;
        }

        this.engine.history.pop();

        this.engine.board = [...previousBoard];

        this.engine.status = "playing";

        // Keep the total number of successful forward moves.
        // Undo should not erase the player's previous effort.

        this.undosUsed++;

        this.clearHint();

        return true;
    }

    // Return the current assistance state.
    getState() {

        return {

            hintsUsed: this.hintsUsed,

            undosUsed: this.undosUsed,

            remainingHints:
                this.getRemainingHints(),

            remainingUndos:
                this.getRemainingUndos(),

            canHint: this.canHint(),

            canUndo: this.canUndo(),

            lastHint: this.lastHint
                ? { ...this.lastHint }
                : null
        };
    }
}

// Export the assistance engine for automated tests.
if (
    typeof module !== "undefined" &&
    module.exports
) {
    module.exports = PuzzleAssistance;
}