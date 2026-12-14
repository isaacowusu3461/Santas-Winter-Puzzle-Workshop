"use strict";

document.addEventListener("DOMContentLoaded", function () {

    const dashboard = document.getElementById(
        "collaboration-dashboard"
    );

    const game = document.getElementById(
        "collaborative-game"
    );

    if (!dashboard && !game) {
        return;
    }

    const context = JSON.parse(
        document.getElementById(
            "gameplay-context"
        ).textContent
    );

    if (!context.authenticated) {
        return;
    }

    const api = new CollaborationAPI({
        csrfToken: context.csrf_token
    });

    // Handle room creation and joining.
    if (dashboard) {

        const createForm = document.getElementById(
            "create-room-form"
        );

        const joinForm = document.getElementById(
            "join-room-form"
        );

        const message = document.getElementById(
            "collaboration-message"
        );

        let submitting = false;

        async function submit(callback) {

            if (submitting) {
                return;
            }

            submitting = true;

            const buttons = dashboard.querySelectorAll(
                "button[type='submit']"
            );

            buttons.forEach(button => {
                button.disabled = true;
            });

            message.textContent = "Connecting to room...";

            try {

                const state = await callback();

                window.location.assign(
                    "collaborative-game.php?id=" + state.id
                );

            } catch (error) {

                message.textContent = error.message;

            } finally {

                submitting = false;

                buttons.forEach(button => {
                    button.disabled = false;
                });
            }
        }

        createForm.addEventListener(
            "submit",
            function (event) {

                event.preventDefault();

                submit(() => api.create({

                    size: Number(
                        document.getElementById(
                            "collaboration-size"
                        ).value
                    ),

                    theme: document.getElementById(
                        "collaboration-theme"
                    ).value,

                    difficulty: document.getElementById(
                        "collaboration-difficulty"
                    ).value
                }));
            }
        );

        joinForm.addEventListener(
            "submit",
            function (event) {

                event.preventDefault();

                const code = document.getElementById(
                    "collaboration-room-code"
                ).value.trim().toUpperCase();

                submit(() => api.join(code));
            }
        );

        return;
    }

    let state = JSON.parse(
        document.getElementById(
            "collaborative-room-context"
        ).textContent
    );

    const board = document.getElementById(
        "shared-puzzle-board"
    );

    const message = document.getElementById(
        "shared-game-message"
    );

    const connection = document.getElementById(
        "shared-connection-status"
    );

    const startButton = document.getElementById(
        "start-shared-puzzle"
    );

    const abandonButton = document.getElementById(
        "abandon-shared-puzzle"
    );

    const retryButton = document.getElementById(
        "retry-shared-connection"
    );

    const copyButton = document.getElementById(
        "copy-room-code"
    );

    const memberList = document.getElementById(
        "shared-member-list"
    );

    const completion = document.getElementById(
        "shared-completion"
    );

    let busy = false;
    let polling = false;
    let disconnected = false;
    let pollTimer = null;
    let renderedBoard = null;

    function terminal() {

        return state.status === "completed" ||
            state.status === "abandoned";
    }

    function setConnection(available) {

        disconnected = !available;

        connection.textContent = available
            ? "Connected — shared board synchronized"
            : "Connection unavailable";

        retryButton.hidden = available;

        updateControls();
    }

    function updateControls() {

        startButton.hidden =
            !state.is_host ||
            state.status !== "waiting";

        startButton.disabled =
            busy ||
            disconnected ||
            !state.can_start;

        abandonButton.hidden =
            !state.is_host ||
            terminal();

        abandonButton.disabled =
            busy || disconnected;

        board.setAttribute(
            "aria-busy",
            String(busy)
        );

        board.querySelectorAll("button").forEach(
            function (tile) {

                tile.disabled =
                    state.status !== "playing";

                tile.setAttribute(
                    "aria-disabled",
                    String(
                        busy ||
                        disconnected ||
                        state.status !== "playing"
                    )
                );
            }
        );
    }

    // Keep the keyboard focus on the same tile after synchronization.
    function renderBoard() {

        const signature = JSON.stringify([
            state.board_size,
            state.board,
            state.status
        ]);

        if (signature === renderedBoard) {
            return;
        }

        const focusedTile =
            board.contains(document.activeElement)
                ? document.activeElement.dataset.tile
                : null;

        renderedBoard = signature;

        board.style.setProperty(
            "--shared-size",
            String(state.board_size)
        );

        board.dataset.theme = state.theme;

        const fragment =
            document.createDocumentFragment();

        state.board.forEach(function (value, index) {

            if (value === 0) {

                const empty = document.createElement(
                    "div"
                );

                empty.className = "shared-empty";

                empty.setAttribute(
                    "aria-label",
                    "Empty space"
                );

                fragment.appendChild(empty);

                return;
            }

            const tile = document.createElement(
                "button"
            );

            tile.type = "button";

            tile.className = "shared-tile";

            tile.dataset.index = String(index);

            tile.dataset.tile = String(value);

            tile.textContent = String(value);

            tile.setAttribute(
                "aria-label",
                "Tile " + value
            );

            tile.disabled =
                state.status !== "playing";

            fragment.appendChild(tile);
        });

        board.replaceChildren(fragment);

        if (
            focusedTile !== null &&
            state.status === "playing"
        ) {

            const target = board.querySelector(
                `[data-tile="${focusedTile}"]`
            );

            if (target) {
                target.focus();
            }
        }
    }

    function renderMembers() {

        const fragment =
            document.createDocumentFragment();

        state.members.forEach(function (member) {

            const item = document.createElement("li");

            const name = document.createElement(
                "strong"
            );

            name.textContent =
                member.display_name || member.username;

            const details = document.createElement(
                "span"
            );

            details.textContent =
                `${member.member_role} — ` +
                `${member.moves_made} moves` +
                (
                    member.user_id === state.current_user_id
                        ? " (You)"
                        : ""
                );

            item.append(name, details);

            fragment.appendChild(item);
        });

        memberList.replaceChildren(fragment);
    }

    function render() {

        document.getElementById(
            "shared-room-status"
        ).textContent = state.status;

        document.getElementById(
            "shared-move-count"
        ).textContent = state.moves;

        document.getElementById(
            "shared-state-version"
        ).textContent = state.state_version;

        renderBoard();

        renderMembers();

        updateControls();

        completion.hidden =
            state.status !== "completed";

        if (state.status === "waiting") {

            message.textContent =
                `Waiting for players: ${state.member_count}` +
                `/${state.max_players}.`;

        } else if (state.status === "completed") {

            message.textContent =
                "Your team completed the puzzle!";

        } else if (state.status === "abandoned") {

            message.textContent =
                "The host closed this room.";
        }

        if (terminal() && pollTimer !== null) {

            clearInterval(pollTimer);

            pollTimer = null;
        }
    }

    // Never replace a newer board with an older response.
    function applyState(nextState) {

        if (
            nextState.id !== state.id ||
            nextState.state_version < state.state_version
        ) {
            return;
        }

        state = nextState;

        render();
    }

    async function refresh() {

        if (busy || polling || terminal()) {
            return;
        }

        polling = true;

        try {

            const nextState = await api.state(state.id);

            applyState(nextState);

            setConnection(true);

        } catch (error) {

            setConnection(false);

            message.textContent = error.message;

        } finally {

            polling = false;
        }
    }

    // Serialize local requests while the server handles other players.
    async function perform(callback) {

        if (busy || polling || disconnected || terminal()) {
            return;
        }

        busy = true;

        updateControls();

        let refreshRequired = false;

        try {

            const nextState = await callback();

            applyState(nextState);

            setConnection(true);

            if (state.status === "playing") {

                message.textContent =
                    "Shared puzzle updated.";
            }

        } catch (error) {

            if (error.status === 409) {

                refreshRequired = true;

                message.textContent =
                    error.message;

            } else if (
                error.status === 422 ||
                error.status === 400 ||
                error.status === 403
            ) {

                message.textContent = error.message;

            } else {

                setConnection(false);

                message.textContent =
                    "Connection interrupted. Refresh before moving again.";
            }

        } finally {

            busy = false;

            updateControls();
        }

        if (refreshRequired) {

            await refresh();
        }
    }

    board.addEventListener(
        "click",
        function (event) {

            const tile = event.target.closest(
                "button[data-index]"
            );

            if (
                !tile ||
                busy ||
                polling ||
                disconnected ||
                state.status !== "playing"
            ) {
                return;
            }

            const index = Number(tile.dataset.index);

            perform(() => api.move(
                state.id,
                state.state_version,
                index
            ));
        }
    );

    startButton.addEventListener(
        "click",
        function () {

            perform(() => api.start(state.id));
        }
    );

    abandonButton.addEventListener(
        "click",
        function () {

            if (
                window.confirm(
                    "Close this collaborative room for everyone?"
                )
            ) {

                perform(() => api.abandon(state.id));
            }
        }
    );

    retryButton.addEventListener(
        "click",
        refresh
    );

    copyButton.addEventListener(
        "click",
        async function () {

            try {

                await navigator.clipboard.writeText(
                    state.room_code
                );

                message.textContent =
                    "Room code copied.";

            } catch (error) {

                message.textContent =
                    "Room code: " + state.room_code;
            }
        }
    );

    document.addEventListener(
        "visibilitychange",
        function () {

            if (!document.hidden) {

                refresh();
            }
        }
    );

    window.addEventListener(
        "pagehide",
        function () {

            if (pollTimer !== null) {

                clearInterval(pollTimer);
            }
        }
    );

    window.addEventListener(
        "pageshow",
        function (event) {

            if (event.persisted) {

                window.location.reload();
            }
        }
    );

    render();

    setConnection(true);

    if (!terminal()) {

        pollTimer = window.setInterval(
            refresh,
            2000
        );
    }
});