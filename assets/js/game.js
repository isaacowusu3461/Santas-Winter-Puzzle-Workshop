"use strict";

document.addEventListener("DOMContentLoaded", function () {

    const puzzleBoard = document.getElementById("puzzle-board");

    // Only initialize the game on the home page.
    if (!puzzleBoard) {
        return;
    }

    const moveCount = document.getElementById("move-count");
    const gameMessage = document.getElementById("game-message");
    const shuffleButton = document.getElementById("shuffle-button");
    const resetButton = document.getElementById("reset-button");
    const newGameButton = document.getElementById("new-game-button");
    const boardSize = document.getElementById("board-size");

    let engine = new PuzzleEngine(4);

    // Display the current puzzle state.
    function renderBoard(focusedTile = null) {

        puzzleBoard.innerHTML = "";

        puzzleBoard.style.setProperty(
            "--board-size",
            engine.size
        );

        puzzleBoard.setAttribute(
            "aria-label",
            `${engine.size} by ${engine.size} sliding puzzle board`
        );

        engine.board.forEach(function (value, index) {

            if (value === 0) {

                const emptyTile = document.createElement("div");

                emptyTile.className = "tile empty";

                emptyTile.setAttribute(
                    "aria-label",
                    "Empty space"
                );

                puzzleBoard.appendChild(emptyTile);

                return;
            }

            const tile = document.createElement("button");

            tile.type = "button";
            tile.className = "tile";
            tile.textContent = value;

            tile.dataset.value = value;
            tile.dataset.index = index;

            tile.setAttribute(
                "aria-label",
                `Tile ${value}`
            );

            tile.disabled = engine.status !== "playing";

            if (engine.canMove(index)) {
                tile.classList.add("movable");
            }

            tile.addEventListener("click", function () {

                moveTile(index);

            });

            puzzleBoard.appendChild(tile);

        });

        moveCount.textContent = engine.moves;

        resetButton.disabled = engine.status === "ready";

        // Restore keyboard focus after rebuilding the board.
        if (focusedTile !== null) {

            const tile = puzzleBoard.querySelector(
                `[data-value="${focusedTile}"]`
            );

            if (tile && !tile.disabled) {
                tile.focus();
            } else if (engine.status === "completed") {
                newGameButton.focus();
            }

        }
    }

    // Display feedback to the player.
    function showMessage(message, type = "normal") {

        gameMessage.textContent = message;

        gameMessage.className = "game-message";

        if (type !== "normal") {
            gameMessage.classList.add(type);
        }
    }

    // Attempt a move and update the interface.
    function moveTile(index) {

        const selectedTile = engine.board[index];

        const moved = engine.attemptMove(index);

        if (!moved) {

            showMessage(
                "Invalid move. Select a tile next to the empty space.",
                "error"
            );

            return;
        }

        renderBoard(selectedTile);

        if (engine.status === "completed") {

            showMessage(
                `Puzzle completed in ${engine.moves} moves!`,
                "success"
            );

        } else {

            showMessage("Good move! Keep going.");

        }
    }

    // Start a new solvable puzzle.
    function startNewGame() {

        const size = Number(boardSize.value);

        engine = new PuzzleEngine(size);

        engine.shuffle();

        renderBoard();

        showMessage(
            "Puzzle started. Arrange the tiles in the correct order."
        );
    }

    // Restore the original shuffled puzzle.
    function resetGame() {

        engine.reset();

        renderBoard();

        showMessage(
            "Puzzle reset. Your move count has been cleared."
        );
    }

    shuffleButton.disabled = false;
    newGameButton.disabled = false;

    shuffleButton.addEventListener(
        "click",
        startNewGame
    );

    newGameButton.addEventListener(
        "click",
        startNewGame
    );

    resetButton.addEventListener(
        "click",
        resetGame
    );

    // Start a new puzzle when the board size changes.
    boardSize.addEventListener("change", function () {

        startNewGame();

    });

    // Allow the player to move tiles using arrow keys.
    puzzleBoard.addEventListener("keydown", function (event) {

        if (engine.status !== "playing") {
            return;
        }

        const blank = engine.getBlankIndex();

        const position = engine.getPosition(blank);

        let target = -1;

        switch (event.key) {

            case "ArrowUp":

                if (position.row < engine.size - 1) {
                    target = blank + engine.size;
                }

                break;

            case "ArrowDown":

                if (position.row > 0) {
                    target = blank - engine.size;
                }

                break;

            case "ArrowLeft":

                if (position.col < engine.size - 1) {
                    target = blank + 1;
                }

                break;

            case "ArrowRight":

                if (position.col > 0) {
                    target = blank - 1;
                }

                break;

            default:
                return;
        }

        event.preventDefault();

        if (target !== -1) {

            moveTile(target);

        } else {

            showMessage(
                "There is no tile to move in that direction.",
                "error"
            );

        }
    });

    renderBoard();

    showMessage(
        "Select Shuffle or New Puzzle to begin."
    );
});