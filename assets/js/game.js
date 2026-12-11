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

    const hintButton = document.getElementById("hint-button");
    const undoButton = document.getElementById("undo-button");

    const hintsRemaining = document.getElementById("hints-remaining");
    const undosRemaining = document.getElementById("undos-remaining");
    const hintsUsed = document.getElementById("hints-used");
    const undosUsed = document.getElementById("undos-used");

    const connectionStatus = document.getElementById(
        "connection-status"
    );

    const retryButton = document.getElementById(
        "retry-gameplay-button"
    );

    // Read the authentication context supplied by PHP.
    const context = JSON.parse(
        document.getElementById("gameplay-context").textContent
    );

    const authenticated = context.authenticated === true;

    const api = authenticated
        ? new GameplayAPI({
            csrfToken: context.csrf_token
        })
        : null;

    let engine = new PuzzleEngine(
        Number(boardSize.value) || 4
    );

    let storage = null;

    // The game should still work if local storage is unavailable.
    try {

        storage = window.localStorage;

    } catch (error) {

        storage = null;
    }

    const sessionManager = new GameSession({
        storage: authenticated ? null : storage
    });

    let assistance = new PuzzleAssistance(
        engine,
        sessionManager
    );

    let timerInterval = null;

    let serverState = null;

    let serverElapsed = 0;

    let serverClock = performance.now();

    let busy = false;

    let connectionFailed = false;

    let pendingOperation = null;

    let highlightedTile = null;

    let hintTimeout = null;

    let serverUndoDepth = 0;

    let statisticsRequest = 0;

    let leavingPage = false;

    // Return the current status for either gameplay mode.
    function getStatus() {

        if (authenticated) {
            return serverState
                ? serverState.status
                : "ready";
        }

        const session = sessionManager.getCurrentSession();

        return session
            ? session.status
            : "ready";
    }

    // Determine whether the current puzzle is active.
    function isPlaying() {
        return getStatus() === "playing";
    }

    // Update the connection indicator.
    function setConnection(message, state = "ready") {

        connectionStatus.textContent = message;

        connectionStatus.dataset.state = state;
    }

    // Update the visible timer.
    function updateTimer() {

        let elapsed;

        if (authenticated) {

            elapsed = serverElapsed;

            if (isPlaying()) {

                elapsed += Math.max(
                    0,
                    performance.now() - serverClock
                );
            }

        } else {

            elapsed = sessionManager.getElapsedMs();
        }

        timer.textContent = GameSession.formatTime(
            Math.floor(elapsed)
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

        const status = getStatus();

        const labels = {
            ready: "Ready",
            playing: "Playing",
            completed: "Completed",
            abandoned: "Abandoned"
        };

        sessionStatus.textContent = labels[status];

        sessionStatus.dataset.status = status;
    }

    // Display feedback to the player.
    function showMessage(message, type = "normal") {

        gameMessage.textContent = message;

        gameMessage.className = "game-message";

        if (type !== "normal") {

            gameMessage.classList.add(type);
        }
    }

    // Display statistics from either the browser or MySQL.
    function displayStatistics(stats) {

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

    // Retrieve statistics for the current gameplay mode.
    async function updateStatistics() {

        if (!authenticated) {

            displayStatistics(
                sessionManager.getStatistics()
            );

            return true;
        }

        const requestId = ++statisticsRequest;

        try {

            const stats = await api.statistics();

            // Ignore older statistics responses.
            if (requestId !== statisticsRequest) {
                return true;
            }

            displayStatistics({
                gamesPlayed: stats.games_played,
                gamesCompleted: stats.games_completed,
                gamesAbandoned: stats.games_abandoned,
                bestTimeMs: stats.best_time,
                completionRate: stats.completion_rate
            });

            return true;

        } catch (error) {

            if (requestId === statisticsRequest) {

                document.getElementById(
                    "games-played"
                ).textContent = "--";

                document.getElementById(
                    "games-completed"
                ).textContent = "--";

                document.getElementById(
                    "games-abandoned"
                ).textContent = "--";

                document.getElementById(
                    "best-time"
                ).textContent = "--:--";

                document.getElementById(
                    "completion-rate"
                ).textContent = "--";
            }

            return false;
        }
    }

    // Update the hint and undo counters.
    function updateAssistance() {

        let usedHints = 0;

        let usedUndos = 0;

        let canHint = false;

        let canUndo = false;

        if (authenticated) {

            if (serverState) {

                usedHints = serverState.hints_used;

                usedUndos = serverState.undos_used;
            }

            canHint = isPlaying() && usedHints < 3;

            canUndo = isPlaying()
                && usedUndos < 3
                && serverUndoDepth > 0;

        } else {

            usedHints =
                3 - assistance.getRemainingHints();

            usedUndos =
                3 - assistance.getRemainingUndos();

            canHint = assistance.canHint();

            canUndo = assistance.canUndo();
        }

        hintsUsed.textContent = usedHints;

        undosUsed.textContent = usedUndos;

        hintsRemaining.textContent = Math.max(
            0,
            3 - usedHints
        );

        undosRemaining.textContent = Math.max(
            0,
            3 - usedUndos
        );

        hintButton.disabled =
            busy || connectionFailed || !canHint;

        undoButton.disabled =
            busy || connectionFailed || !canUndo;
    }

    // Prevent overlapping gameplay requests.
    function updateControls() {

        const locked = busy || connectionFailed;

        shuffleButton.disabled = locked;

        newGameButton.disabled = locked;

        resetButton.disabled =
            locked || getStatus() === "ready";

        boardSize.disabled = locked;

        puzzleBoard.setAttribute(
            "aria-busy",
            String(busy)
        );

        puzzleBoard.querySelectorAll(
            "button.tile"
        ).forEach(function (tile) {

            // Keep keyboard focus while a request is being saved.
            tile.disabled = !isPlaying();

            tile.setAttribute(
                "aria-disabled",
                String(locked || !isPlaying())
            );
        });

        retryButton.hidden = !connectionFailed;

        retryButton.disabled = busy;

        updateAssistance();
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

            tile.disabled = !isPlaying();

            if (isPlaying() && engine.canMove(index)) {

                tile.classList.add("movable");
            }

            if (value === highlightedTile) {

                tile.classList.add("hinted");

                tile.setAttribute(
                    "aria-label",
                    `Tile ${value}, suggested move`
                );
            }

            tile.addEventListener("click", function () {

                moveTile(index);
            });

            puzzleBoard.appendChild(tile);
        });

        moveCount.textContent = engine.moves;

        updateSessionStatus();

        updateControls();

        // Restore keyboard focus after rebuilding the board.
        if (focusedTile !== null) {

            const tile = puzzleBoard.querySelector(
                `[data-value="${focusedTile}"]`
            );

            if (tile && !tile.disabled) {

                tile.focus();

            } else if (getStatus() === "completed") {

                newGameButton.focus();
            }
        }
    }

    // Remove the current hint highlight.
    function clearHint() {

        highlightedTile = null;

        if (hintTimeout !== null) {

            window.clearTimeout(hintTimeout);

            hintTimeout = null;
        }

        if (!authenticated) {
            assistance.clearHint();
        }

        puzzleBoard.querySelectorAll(
            ".hinted"
        ).forEach(function (tile) {

            tile.classList.remove("hinted");

            tile.setAttribute(
                "aria-label",
                `Tile ${tile.dataset.value}`
            );
        });
    }

    // Display a hint for five seconds.
    function displayHint(tile) {

        clearHint();

        highlightedTile = tile;

        renderBoard(tile);

        showMessage(
            `Hint: Try moving tile ${tile} into the empty space.`
        );

        hintTimeout = window.setTimeout(
            clearHint,
            5000
        );
    }

    // Begin tracking a guest puzzle.
    function startSession() {

        assistance.reset();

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

    // Finish an unfinished guest attempt.
    function abandonCurrentGame(reason) {

        if (sessionManager.isPlaying()) {

            sessionManager.abandon(reason);

            stopTimer();

            updateStatistics();

            updateSessionStatus();
        }
    }

    // Apply a board returned by the server.
    function applyServerState(state) {

        if (!state) {
            return;
        }

        serverState = state;

        engine = new PuzzleEngine(state.board_size);

        engine.loadBoard(state.board);

        engine.initialBoard = state.initial_board.slice();

        engine.moves = state.moves;

        engine.status = state.status;

        boardSize.value = String(state.board_size);

        difficulty.textContent =
            state.difficulty.charAt(0).toUpperCase()
            + state.difficulty.slice(1);

        serverElapsed = state.elapsed_ms;

        serverClock = performance.now();

        // Synchronize the timer with the latest server response.
        if (state.status === "playing") {

            startTimer();

        } else {

            stopTimer();
        }
    }

    // Calculate the hint tile when a retried response
    // does not contain the original hint index.
    function calculateHintTile() {

        let bestTile = null;

        let bestDistance = Infinity;

        const blank = engine.getBlankIndex();

        for (const index of engine.getLegalMoves()) {

            const candidate = engine.board.slice();

            [candidate[blank], candidate[index]] = [
                candidate[index],
                candidate[blank]
            ];

            let distance = 0;

            candidate.forEach(function (tile, position) {

                if (tile === 0) {
                    return;
                }

                const target = tile - 1;

                distance += Math.abs(
                    Math.floor(position / engine.size)
                    - Math.floor(target / engine.size)
                );

                distance += Math.abs(
                    position % engine.size
                    - target % engine.size
                );
            });

            if (distance < bestDistance) {

                bestDistance = distance;

                bestTile = engine.board[index];
            }
        }

        return bestTile;
    }

    // Handle a confirmed server action.
    async function finishServerOperation(state, operation) {

        clearHint();

        applyServerState(state);

        if (operation.type === "start") {

            serverUndoDepth = 0;

        } else if (operation.type === "move") {

            serverUndoDepth++;

        } else if (operation.type === "undo") {

            serverUndoDepth = Math.max(
                0,
                serverUndoDepth - 1
            );
        }

        if (operation.type === "start") {

            renderBoard();

            showMessage(
                operation.reason === "reset"
                    ? "Puzzle reset. A new attempt has started."
                    : "Puzzle started. Arrange the tiles in the correct order."
            );

        } else if (state.status === "completed") {

            renderBoard(operation.tile ?? null);

            showMessage(
                `Puzzle completed in ${state.moves} moves ` +
                `and ${GameSession.formatTime(state.elapsed_ms)}!`,
                "success"
            );

        } else if (state.status === "abandoned") {

            renderBoard();

            showMessage(
                "This attempt has ended. Start a new puzzle."
            );

        } else if (operation.type === "hint") {

            const index = state.hint_index;

            const tile = Number.isInteger(index)
                ? engine.board[index]
                : calculateHintTile();

            if (tile !== null && tile !== 0) {

                displayHint(tile);

            } else {

                renderBoard();

                showMessage("Hint recorded.");
            }

        } else if (operation.type === "undo") {

            renderBoard();

            showMessage(
                "Previous board restored. Your timer and total move count have been retained."
            );

        } else if (operation.type === "invalid") {

            renderBoard(operation.tile ?? null);

            showMessage(
                operation.message ||
                "Invalid move. Select a tile next to the empty space.",
                "error"
            );

        } else {

            renderBoard(operation.tile ?? null);

            showMessage("Good move! Keep going.");
        }

        if (
            operation.type === "start" ||
            state.status !== "playing"
        ) {

            const saved = await updateStatistics();

            if (!saved) {

                setConnection(
                    "Game saved; statistics unavailable",
                    "error"
                );
            }
        }
    }

    // Execute a server operation and handle failures safely.
    async function executeServerOperation(operation, callback) {

        if (busy || connectionFailed) {
            return;
        }

        busy = true;

        pendingOperation = operation;

        setConnection("Saving...", "saving");

        updateControls();

        try {

            const state = await callback();

            if (leavingPage) {
                api.abandonOnExit();
                return;
            }

            setConnection("Connected", "ready");

            await finishServerOperation(
                state,
                operation
            );

            pendingOperation = null;

        } catch (error) {

            connectionFailed = true;

            setConnection(
                "Connection or request failed",
                "error"
            );

            showMessage(
                error.status === 401
                    ? "Your login session expired. Please log in again."
                    : "Gameplay could not be confirmed. Retry the connection.",
                "error"
            );

            // Do not silently switch to guest gameplay.

        } finally {

            busy = false;

            updateControls();

            if (getStatus() === "completed") {
                newGameButton.focus();
            }
        }
    }

    // Retry a failed operation using the original request.
    async function retryConnection() {

        if (!authenticated || busy) {
            return;
        }

        busy = true;

        setConnection("Reconnecting...", "saving");

        updateControls();

        try {

            if (api.hasPendingRequest()) {

                const state = await api.retryPending();

                connectionFailed = false;

                setConnection("Connected", "ready");

                await finishServerOperation(
                    state,
                    pendingOperation
                );

            } else if (api.session) {

                const state = await api.refresh();

                applyServerState(state);

                clearHint();

                // Every accepted move pushes one board and
                // every accepted undo removes one board.
                serverUndoDepth = Math.max(
                    0,
                    state.moves - state.undos_used
                );

                connectionFailed = false;

                renderBoard();

                showMessage(
                    "Connection restored. Game state synchronized."
                );

            } else {

                const available = await updateStatistics();

                if (!available) {
                    throw new Error(
                        "The server is still unavailable."
                    );
                }

                connectionFailed = false;

                showMessage(
                    "Connection restored. Start a new puzzle."
                );
            }

            pendingOperation = null;

            setConnection("Connected", "ready");

            await updateStatistics();

        } catch (error) {

            connectionFailed = true;

            setConnection("Connection unavailable", "error");

            showMessage(
                error.status === 401
                    ? "Please log in again to continue."
                    : "Unable to reconnect. Please try again.",
                "error"
            );

        } finally {

            busy = false;

            updateControls();
        }
    }

    // Attempt a move and update the interface.
    function moveTile(index) {

        if (!isPlaying() || busy || connectionFailed) {
            return;
        }

        const selectedTile = engine.board[index];

        if (authenticated) {

            const legal = engine.canMove(index);

            executeServerOperation(
                {
                    type: legal ? "move" : "invalid",
                    tile: selectedTile
                },
                () => api.record(
                    legal ? "move" : "invalid",
                    legal ? { index } : {}
                )
            );

            return;
        }

        const moved = engine.attemptMove(index);

        if (!moved) {

            sessionManager.recordInvalidMove();

            showMessage(
                "Invalid move. Select a tile next to the empty space.",
                "error"
            );

            return;
        }

        clearHint();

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

    // Request a hint using the appropriate gameplay mode.
    function requestHint() {

        if (
            busy ||
            connectionFailed ||
            hintButton.disabled
        ) {
            return;
        }

        if (authenticated) {

            executeServerOperation(
                { type: "hint" },
                () => api.record("hint")
            );

            return;
        }

        const hint = assistance.requestHint();

        if (!hint) {

            showMessage(
                "No hints are currently available.",
                "error"
            );

            return;
        }

        displayHint(hint.tile);
    }

    // Restore the previous board.
    function undoMove() {

        if (
            busy ||
            connectionFailed ||
            undoButton.disabled
        ) {
            return;
        }

        if (authenticated) {

            executeServerOperation(
                { type: "undo" },
                () => api.record("undo")
            );

            return;
        }

        const result = assistance.undo();

        if (!result) {

            showMessage(
                "There are no moves available to undo.",
                "error"
            );

            return;
        }

        clearHint();

        renderBoard();

        showMessage(
            "Previous board restored. Your timer and total move count have been retained."
        );
    }

    // Start a new solvable puzzle.
    function startNewGame(reason = "new-game") {

        if (busy || connectionFailed) {
            return;
        }

        clearHint();

        const size = Number(boardSize.value);

        if (authenticated) {

            const configuration = {
                size,
                theme: theme.value,
                visualMode: visualMode.value
            };

            executeServerOperation(
                {
                    type: "start",
                    reason
                },
                () => api.start(configuration)
            );

            return;
        }

        abandonCurrentGame(reason);

        engine = new PuzzleEngine(size);

        assistance = new PuzzleAssistance(
            engine,
            sessionManager
        );

        engine.shuffle();

        startSession();

        renderBoard();

        showMessage(
            "Puzzle started. Arrange the tiles in the correct order."
        );
    }

    // Restore the original guest puzzle as a new attempt.
    function resetGame() {

        if (busy || connectionFailed) {
            return;
        }

        clearHint();

        if (authenticated) {

            // The server generates a new board for this attempt.
            startNewGame("reset");

            return;
        }

        abandonCurrentGame("reset");

        engine.reset();

        assistance.reset();

        if (engine.status === "playing") {

            startSession();
        }

        renderBoard();

        showMessage(
            "Puzzle reset. A new attempt has started."
        );
    }

    shuffleButton.addEventListener("click", function () {

        startNewGame("new-game");
    });

    newGameButton.addEventListener("click", function () {

        startNewGame("new-game");
    });

    resetButton.addEventListener("click", resetGame);

    hintButton.addEventListener("click", requestHint);

    undoButton.addEventListener("click", undoMove);

    retryButton.addEventListener(
        "click",
        retryConnection
    );

    // Start a new puzzle when the board size changes.
    boardSize.addEventListener("change", function () {

        startNewGame("size-change");
    });

    // Allow the player to move tiles using arrow keys.
    puzzleBoard.addEventListener("keydown", function (event) {

        if (!isPlaying() || busy || connectionFailed) {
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

        } else if (authenticated) {

            executeServerOperation(
                {
                    type: "invalid",
                    message:
                        "There is no tile to move in that direction."
                },
                () => api.record("invalid")
            );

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

        leavingPage = true;

        if (authenticated) {

            api.abandonOnExit();

        } else {

            abandonCurrentGame("left-page");
        }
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

    // Initialize the correct gameplay mode.
    async function initialize() {

        if (authenticated) {

            busy = true;

            setConnection("Connecting...", "saving");

            renderBoard();

            const available = await updateStatistics();

            busy = false;

            connectionFailed = !available;

            if (available) {

                setConnection("Connected", "ready");

                showMessage(
                    "Select Shuffle or New Puzzle to begin."
                );

            } else {

                setConnection(
                    "Connection unavailable",
                    "error"
                );

                showMessage(
                    "Unable to connect to your account. Retry the connection.",
                    "error"
                );
            }

        } else {

            setConnection("Local gameplay", "ready");

            renderBoard();

            updateStatistics();

            showMessage(
                "Select Shuffle or New Puzzle to begin."
            );
        }

        updateTimer();

        updateControls();
    }

    initialize();
});