"use strict";

class PuzzleEngine {

    constructor(size = 4) {

        this.allowedSizes = [3, 4, 6, 8, 10];

        if (!this.allowedSizes.includes(size)) {
            throw new Error("Unsupported board size.");
        }

        this.size = size;
        this.board = this.createSolvedBoard();
        this.initialBoard = [...this.board];
        this.moves = 0;
        this.history = [];
        this.status = "ready";
    }

    // Create a board in the correct order.
    createSolvedBoard() {

        const board = [];

        for (let i = 1; i < this.size * this.size; i++) {
            board.push(i);
        }

        board.push(0);

        return board;
    }

    // Make sure the board contains each tile exactly once.
    isValidBoard(board = this.board) {

        if (!Array.isArray(board)) {
            return false;
        }

        const total = this.size * this.size;

        if (board.length !== total) {
            return false;
        }

        const uniqueTiles = new Set(board);

        if (uniqueTiles.size !== total) {
            return false;
        }

        return board.every(function (tile) {

            return Number.isInteger(tile) &&
                   tile >= 0 &&
                   tile < total;

        });
    }

    // Return the position of the empty space.
    getBlankIndex() {
        return this.board.indexOf(0);
    }

    // Convert an array index into a row and column.
    getPosition(index) {

        return {
            row: Math.floor(index / this.size),
            col: index % this.size
        };
    }

    // Check if a tile is directly beside the empty space.
    canMove(index) {

        if (
            !Number.isInteger(index) ||
            index < 0 ||
            index >= this.board.length ||
            this.board[index] === 0
        ) {
            return false;
        }

        const tilePosition = this.getPosition(index);

        const blankPosition = this.getPosition(
            this.getBlankIndex()
        );

        const distance =
            Math.abs(tilePosition.row - blankPosition.row) +
            Math.abs(tilePosition.col - blankPosition.col);

        return distance === 1;
    }

    // Find every tile that can currently move.
    getLegalMoves() {

        const moves = [];

        for (let i = 0; i < this.board.length; i++) {

            if (this.canMove(i)) {
                moves.push(i);
            }

        }

        return moves;
    }

    // Swap two positions on the board.
    swap(first, second) {

        const temp = this.board[first];

        this.board[first] = this.board[second];
        this.board[second] = temp;
    }

    // Move a tile only when the move is legal.
    attemptMove(index) {

        if (this.status !== "playing") {
            return false;
        }

        if (!this.isValidBoard() || !this.canMove(index)) {
            return false;
        }

        const blankIndex = this.getBlankIndex();

        this.history.push([...this.board]);

        this.swap(index, blankIndex);

        this.moves++;

        if (this.isSolved()) {
            this.status = "completed";
        }

        return true;
    }

    // Check whether all tiles are in the correct order.
    isSolved() {

        if (!this.isValidBoard()) {
            return false;
        }

        const total = this.board.length;

        for (let i = 0; i < total - 1; i++) {

            if (this.board[i] !== i + 1) {
                return false;
            }

        }

        return this.board[total - 1] === 0;
    }

    // Count pairs of tiles that are out of order.
    countInversions(board = this.board) {

        let inversions = 0;

        const tiles = board.filter(function (tile) {
            return tile !== 0;
        });

        for (let i = 0; i < tiles.length; i++) {

            for (let j = i + 1; j < tiles.length; j++) {

                if (tiles[i] > tiles[j]) {
                    inversions++;
                }

            }

        }

        return inversions;
    }

    // Check whether a puzzle configuration is solvable.
    isSolvable(board = this.board) {

        if (!this.isValidBoard(board)) {
            return false;
        }

        const inversions = this.countInversions(board);

        // Odd board widths require an even inversion count.
        if (this.size % 2 !== 0) {
            return inversions % 2 === 0;
        }

        // Even board widths also depend on the blank row.
        const blankIndex = board.indexOf(0);

        const blankRowFromBottom =
            this.size - Math.floor(blankIndex / this.size);

        return (inversions + blankRowFromBottom) % 2 === 1;
    }

    // Shuffle using legal moves so the result stays solvable.
    shuffle(steps = this.size * this.size * 10) {

        if (!Number.isInteger(steps) || steps < 1) {
            throw new Error("Invalid number of shuffle steps.");
        }

        this.board = this.createSolvedBoard();

        let previousBlank = -1;

        for (let i = 0; i < steps; i++) {

            const blankIndex = this.getBlankIndex();

            let legalMoves = this.getLegalMoves();

            // Avoid immediately reversing the previous move.
            const filteredMoves = legalMoves.filter(
                function (index) {
                    return index !== previousBlank;
                }
            );

            if (filteredMoves.length > 0) {
                legalMoves = filteredMoves;
            }

            const randomIndex = Math.floor(
                Math.random() * legalMoves.length
            );

            const selectedTile = legalMoves[randomIndex];

            this.swap(selectedTile, blankIndex);

            previousBlank = blankIndex;
        }

        // Make sure the shuffled puzzle is not already solved.
        if (this.isSolved()) {

            const legalMoves = this.getLegalMoves();

            this.swap(
                legalMoves[0],
                this.getBlankIndex()
            );
        }

        this.initialBoard = [...this.board];

        this.moves = 0;
        this.history = [];
        this.status = "playing";

        return [...this.board];
    }

    // Load a valid puzzle configuration.
    loadBoard(board) {

        if (!this.isValidBoard(board)) {
            throw new Error("Invalid puzzle board.");
        }

        if (!this.isSolvable(board)) {
            throw new Error("Puzzle board is not solvable.");
        }

        this.board = [...board];
        this.initialBoard = [...board];
        this.moves = 0;
        this.history = [];

        this.status = this.isSolved()
            ? "completed"
            : "playing";
    }

    // Restart the current puzzle from its original state.
    reset() {

        this.board = [...this.initialBoard];

        this.moves = 0;
        this.history = [];

        this.status = this.isSolved()
            ? "ready"
            : "playing";
    }

    // Return a copy of the current game state.
    getState() {

        return {
            size: this.size,
            board: [...this.board],
            blankIndex: this.getBlankIndex(),
            moves: this.moves,
            status: this.status,
            solved: this.isSolved()
        };
    }
}

// Export the engine for automated Node.js tests.
if (
    typeof module !== "undefined" &&
    module.exports
) {
    module.exports = PuzzleEngine;
}