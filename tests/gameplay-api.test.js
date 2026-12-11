"use strict";

const assert = require("node:assert/strict");

const GameplayAPI = require(
    "../assets/js/gameplay-api.js"
);

let passed = 0;
let failed = 0;

// Create a simulated server game.
function game(overrides = {}) {

    return {
        id: 1,
        board_size: 4,
        board: [
            1, 2, 3, 4,
            5, 6, 7, 8,
            9, 10, 11, 12,
            13, 14, 0, 15
        ],
        status: "playing",
        moves: 0,
        sequence: 0,
        hints_used: 0,
        undos_used: 0,
        elapsed_ms: 0,
        ...overrides
    };
}

// Create a simulated HTTP response.
function response(data, status = 200) {

    return {
        ok: status >= 200 && status < 300,
        status,
        json: async () => data
    };
}

// Create a client with a simulated fetch function.
function createClient(handler) {

    const requests = [];

    const api = new GameplayAPI({
        csrfToken: "test-token",
        idFactory: () => "test-session-identifier",
        fetcher: async (url, options) => {

            requests.push({
                url,
                options,
                body: options.body
                    ? JSON.parse(options.body)
                    : null
            });

            return handler(url, options);
        }
    });

    return { api, requests };
}

// Return a standard puzzle configuration.
function configuration() {

    return {
        size: 4,
        theme: "workshop",
        visualMode: "numbers"
    };
}

// Run an individual asynchronous test.
async function test(name, callback) {

    try {

        await callback();

        passed++;

        console.log(`PASS: ${name}`);

    } catch (error) {

        failed++;

        console.log(`FAIL: ${name}`);

        console.log(error.message);
    }
}

async function runTests() {

    await test("T1 - Default endpoint is correct", async () => {

        const { api } = createClient(() => {});

        assert.equal(
            api.endpoint,
            "api/gameplay.php"
        );
    });

    await test("T2 - Initial session is empty", async () => {

        const { api } = createClient(() => {});

        assert.equal(api.session, null);

        assert.equal(
            api.hasPendingRequest(),
            false
        );
    });

    await test("T3 - Start sends correct configuration", async () => {

        const { api, requests } = createClient(
            () => response({
                success: true,
                game: game()
            })
        );

        await api.start(configuration());

        assert.equal(requests[0].body.action, "start");

        assert.equal(requests[0].body.board_size, 4);

        assert.equal(
            requests[0].body.theme,
            "workshop"
        );

        assert.equal(
            requests[0].body.visual_mode,
            "numbers"
        );
    });

    await test("T4 - CSRF token is included", async () => {

        const { api, requests } = createClient(
            () => response({
                success: true,
                game: game()
            })
        );

        await api.start(configuration());

        assert.equal(
            requests[0].body.csrf_token,
            "test-token"
        );
    });

    await test("T5 - Same-origin credentials are included", async () => {

        const { api, requests } = createClient(
            () => response({
                success: true,
                game: game()
            })
        );

        await api.start(configuration());

        assert.equal(
            requests[0].options.credentials,
            "same-origin"
        );
    });

    await test("T6 - Start saves authoritative state", async () => {

        const { api } = createClient(
            () => response({
                success: true,
                game: game({ id: 42 })
            })
        );

        await api.start(configuration());

        assert.equal(api.session.id, 42);
    });

    await test("T7 - Moves use the correct session ID", async () => {

        const { api, requests } = createClient(
            () => response({
                success: true,
                game: game({ sequence: 1 })
            })
        );

        api.session = game({ id: 20 });

        await api.record("move", { index: 15 });

        assert.equal(
            requests[0].body.session_id,
            20
        );

        assert.equal(
            requests[0].body.index,
            15
        );
    });

    await test("T8 - Actions use the next sequence number", async () => {

        const { api, requests } = createClient(
            () => response({
                success: true,
                game: game({ sequence: 8 })
            })
        );

        api.session = game({ sequence: 7 });

        await api.record("hint");

        assert.equal(
            requests[0].body.sequence,
            8
        );
    });

    await test("T9 - Move response updates local state", async () => {

        const { api } = createClient(
            () => response({
                success: true,
                game: game({
                    moves: 1,
                    sequence: 1
                })
            })
        );

        api.session = game();

        await api.record("move", { index: 15 });

        assert.equal(api.session.moves, 1);
    });

    await test("T10 - Invalid actions are recorded separately", async () => {

        const { api, requests } = createClient(
            () => response({
                success: true,
                game: game({
                    invalid_moves: 1,
                    sequence: 1
                })
            })
        );

        api.session = game();

        await api.record("invalid");

        assert.equal(
            requests[0].body.type,
            "invalid"
        );

        assert.equal(
            api.session.invalid_moves,
            1
        );
    });

    await test("T11 - Hint requests update usage", async () => {

        const { api } = createClient(
            () => response({
                success: true,
                game: game({
                    hints_used: 1,
                    sequence: 1
                })
            })
        );

        api.session = game();

        await api.record("hint");

        assert.equal(
            api.session.hints_used,
            1
        );
    });

    await test("T12 - Undo requests update usage", async () => {

        const { api } = createClient(
            () => response({
                success: true,
                game: game({
                    undos_used: 1,
                    sequence: 2
                })
            })
        );

        api.session = game({ sequence: 1 });

        await api.record("undo");

        assert.equal(
            api.session.undos_used,
            1
        );
    });

    await test("T13 - Actions require an active game", async () => {

        const { api } = createClient(() => {});

        await assert.rejects(
            () => api.record("move"),
            /No active server game/
        );
    });

    await test("T14 - Completed games reject new actions", async () => {

        const { api } = createClient(() => {});

        api.session = game({
            status: "completed"
        });

        await assert.rejects(
            () => api.record("hint"),
            /No active server game/
        );
    });

    await test("T15 - Abandonment sends the correct reason", async () => {

        const { api, requests } = createClient(
            () => response({
                success: true,
                game: game({
                    status: "abandoned"
                })
            })
        );

        api.session = game();

        await api.abandon("reset");

        assert.equal(
            requests[0].body.reason,
            "reset"
        );

        assert.equal(
            api.session.status,
            "abandoned"
        );
    });

    await test("T16 - Completed games are not abandoned", async () => {

        const { api, requests } = createClient(
            () => {}
        );

        api.session = game({
            status: "completed"
        });

        await api.abandon();

        assert.equal(requests.length, 0);
    });

    await test("T17 - Statistics use a GET request", async () => {

        const { api, requests } = createClient(
            () => response({
                success: true,
                statistics: {
                    games_completed: 3
                }
            })
        );

        const stats = await api.statistics();

        assert.equal(
            requests[0].options.method,
            "GET"
        );

        assert.match(
            requests[0].url,
            /action=statistics/
        );

        assert.equal(
            stats.games_completed,
            3
        );
    });

    await test("T18 - Recent completed games are retrieved", async () => {

        const { api, requests } = createClient(
            () => response({
                success: true,
                games: [{ id: 1 }]
            })
        );

        const games = await api.recentCompleted();

        assert.equal(games.length, 1);

        assert.match(
            requests[0].url,
            /action=recent/
        );
    });

    await test("T19 - Refresh synchronizes game state", async () => {

        const { api, requests } = createClient(
            () => response({
                success: true,
                game: game({
                    moves: 5,
                    sequence: 5
                })
            })
        );

        api.session = game();

        await api.refresh();

        assert.equal(api.session.moves, 5);

        assert.match(
            requests[0].url,
            /session_id=1/
        );
    });

    await test("T20 - Network failure retries the same request", async () => {

        let attempts = 0;

        const { api, requests } = createClient(
            () => {

                attempts++;

                if (attempts === 1) {
                    throw new TypeError(
                        "Network failure"
                    );
                }

                return response({
                    success: true,
                    game: game()
                });
            }
        );

        await api.start(configuration());

        assert.equal(requests.length, 2);

        assert.deepEqual(
            requests[0].body,
            requests[1].body
        );
    });

    await test("T21 - Failed start preserves its request identifier", async () => {

        let available = false;

        const { api, requests } = createClient(
            () => {

                if (!available) {
                    throw new TypeError("Offline");
                }

                return response({
                    success: true,
                    game: game()
                });
            }
        );

        await assert.rejects(
            () => api.start(configuration())
        );

        assert.equal(
            api.hasPendingRequest(),
            true
        );

        available = true;

        await api.retryPending();

        assert.deepEqual(
            requests[0].body,
            requests[2].body
        );

        assert.equal(
            api.hasPendingRequest(),
            false
        );
    });

    await test("T22 - Failed move preserves its sequence number", async () => {

        let available = false;

        const { api, requests } = createClient(
            () => {

                if (!available) {
                    throw new TypeError("Offline");
                }

                return response({
                    success: true,
                    game: game({
                        sequence: 4,
                        moves: 1
                    })
                });
            }
        );

        api.session = game({ sequence: 3 });

        await assert.rejects(
            () => api.record("move", { index: 15 })
        );

        available = true;

        await api.retryPending();

        assert.deepEqual(
            requests[0].body,
            requests[2].body
        );

        assert.equal(api.session.sequence, 4);
    });

    await test("T23 - Rejected requests are not retried", async () => {

        const { api, requests } = createClient(
            () => response({
                success: false,
                message: "Invalid security token."
            }, 403)
        );

        await assert.rejects(
            () => api.start(configuration()),
            /Invalid security token/
        );

        assert.equal(requests.length, 1);

        assert.equal(
            api.hasPendingRequest(),
            false
        );
    });

    await test("T24 - Simultaneous actions are rejected", async () => {

        let resolveRequest;

        const { api, requests } = createClient(
            () => new Promise(resolve => {
                resolveRequest = resolve;
            })
        );

        api.session = game();

        const first = api.record("hint");

        await assert.rejects(
            () => api.record("undo"),
            /in progress/
        );

        resolveRequest(
            response({
                success: true,
                game: game({
                    hints_used: 1,
                    sequence: 1
                })
            })
        );

        await first;

        assert.equal(requests.length, 1);
    });

    await test("T25 - Server errors preserve pending requests", async () => {

        const { api } = createClient(
            () => response({
                success: false,
                message: "Service unavailable."
            }, 503)
        );

        await assert.rejects(
            () => api.start(configuration()),
            /Service unavailable/
        );

        assert.equal(
            api.hasPendingRequest(),
            true
        );

        assert.equal(api.session, null);
    });

    console.log("\n------------------------------");

    console.log(`Passed: ${passed}`);

    console.log(`Failed: ${failed}`);

    console.log(`Total: ${passed + failed}`);

    console.log("------------------------------");

    process.exitCode = failed > 0 ? 1 : 0;
}

runTests();