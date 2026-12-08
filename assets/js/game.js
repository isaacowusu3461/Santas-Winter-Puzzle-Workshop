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

    const timer = document.getElementById("timer");
    const sessionStatus = document.getElementById("session-status");
    const theme = document.getElementById("theme");
    const visualMode = document.getElementById("visual-mode");
    const difficulty = document.getElementById("difficulty");

    let engine = new PuzzleEngine(4);

    let storage = null;

    // The game should still work if local storage is unavailable.
    try {

        storage = window.localStorage;

    } catch (error) {

        storage = null;
    }

    const sessionManager = new GameSession({
        storage: storage
    });

    let timerInterval = null;

    // Update the visible timer.
    function updateTimer() {

        timer.textContent = GameSession.formatTime(
            sessionManager.getElapsedMs()
        );
    }

    // Start updating the timer display.
    function startTimer() {

        stopTimer();

        updateTimer();

        timerInterval = window.setInterval(
            updateTimer,
            250
        );
    }

    // Stop updating the timer display.
    function stopTimer() {

        if (timerInterval !== null) {

            window.clearInterval(timerInterval);

            timerInterval = null;
        }

        updateTimer();
    }

    // Update the current game status.
    function updateSessionStatus() {

        const session = sessionManager.getCurrentSession();

        const status = session
            ? session.status
            : "ready";

        const labels = {

            ready: "Ready",

            playing: "Playing",

            completed: "Completed",

            abandoned: "Abandoned"
        };

        sessionStatus.textContent = labels[status];

        sessionStatus.dataset.status = status;
    }

    // Display the player's saved guest statistics.
    function updateStatistics() {

        const stats = sessionManager.getStatistics();

        document.getElementById(
            "games-played"
        ).textContent = stats.gamesPlayed;

        document.getElementById(
            "games-completed"
        ).textContent = stats.gamesCompleted;

        document.getElementById(
            "games-abandoned"
        ).textContent = stats.gamesAbandoned;

        document.getElementById(
            "best-time"
        ).textContent = stats.bestTimeMs === null
            ? "--:--"
            : GameSession.formatTime(stats.bestTimeMs);

        document.getElementById(
            "completion-rate"
        ).textContent = `${stats.completionRate}%`;
    }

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

        updateSessionStatus();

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

    // Begin tracking the current puzzle.
    function startSession() {

        sessionManager.start({

            size: engine.size,

            theme: theme.value,

            visualMode: visualMode.value,

            difficulty: difficulty.textContent
                .trim()
                .toLowerCase(),

            initialBoard: engine.board
        });

        startTimer();

        updateSessionStatus();

        updateStatistics();
    }

    // Finish an unfinished attempt.
    function abandonCurrentGame(reason) {

        if (sessionManager.isPlaying()) {

            sessionManager.abandon(reason);

            stopTimer();

            updateStatistics();

            updateSessionStatus();
        }
    }

    // Attempt a move and update the interface.
    function moveTile(index) {

        if (!sessionManager.isPlaying()) {
            return;
        }

        const selectedTile = engine.board[index];

        const moved = engine.attemptMove(index);

        if (!moved) {

            sessionManager.recordInvalidMove();

            showMessage(
                "Invalid move. Select a tile next to the empty space.",
                "error"
            );

            return;
        }

        sessionManager.recordMove(engine.board);

        if (engine.status === "completed") {

            const completed = sessionManager.complete(
                engine.board
            );

            stopTimer();

            renderBoard(selectedTile);

            updateStatistics();

            const completionTime = GameSession.formatTime(
                completed.elapsedMs
            );

            showMessage(
                `Puzzle completed in ${engine.moves} moves ` +
                `and ${completionTime}!`,
                "success"
            );

        } else {

            renderBoard(selectedTile);

            showMessage("Good move! Keep going.");
        }
    }

    // Start a new solvable puzzle.
    function startNewGame(reason = "new-game") {

        abandonCurrentGame(reason);

        const size = Number(boardSize.value);

        engine = new PuzzleEngine(size);

        engine.shuffle();

        startSession();

        renderBoard();

        showMessage(
            "Puzzle started. Arrange the tiles in the correct order."
        );
    }

    // Restore the original shuffled puzzle as a new attempt.
    function resetGame() {

        abandonCurrentGame("reset");

        engine.reset();

        if (engine.status === "playing") {

            startSession();
        }

        renderBoard();

        showMessage(
            "Puzzle reset. A new attempt has started."
        );
    }

    shuffleButton.disabled = false;

    newGameButton.disabled = false;

    shuffleButton.addEventListener("click", function () {

        startNewGame("shuffle");

    });

    newGameButton.addEventListener("click", function () {

        startNewGame("new-game");

    });

    resetButton.addEventListener("click", resetGame);

    // Start a new puzzle when the board size changes.
    boardSize.addEventListener("change", function () {

        startNewGame("board-size-change");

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

            sessionManager.recordInvalidMove();

            showMessage(
                "There is no tile to move in that direction.",
                "error"
            );
        }
    });

    // Save an unfinished game when the player leaves the page.
    window.addEventListener("pagehide", function () {

        abandonCurrentGame("left-page");

    });

    // Handle pages restored from the browser's back-forward cache.
    window.addEventListener("pageshow", function (event) {

        if (event.persisted) {

            window.location.reload();
        }
    });

    // Refresh the timer when returning to a background tab.
    document.addEventListener("visibilitychange", function () {

        if (!document.hidden) {

            updateTimer();
        }
    });

    renderBoard();

    updateTimer();

    updateStatistics();

    showMessage(
        "Select Shuffle or New Puzzle to begin."
    );
});