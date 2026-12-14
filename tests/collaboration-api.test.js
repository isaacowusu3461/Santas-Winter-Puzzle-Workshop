"use strict";

const assert = require("node:assert/strict");

const CollaborationAPI = require(
    "../assets/js/collaboration-api.js"
);

let passed = 0;
let failed = 0;
let total = 0;

// Run an asynchronous test and record its result.
async function test(name, callback) {

    total++;

    try {

        await callback();

        passed++;

        console.log(`PASS T${total}: ${name}`);

    } catch (error) {

        failed++;

        console.log(
            `FAIL T${total}: ${name} - ${error.message}`
        );
    }
}

// Provide mock responses without contacting the live server.
function createMock(
    payload = {
        success: true,
        state: {
            id: 10,
            state_version: 1,
            status: "playing"
        }
    },
    status = 200
) {

    const calls = [];

    const fetcher = async (url, options) => {

        calls.push({
            url,
            options
        });

        return {
            ok: status >= 200 && status < 300,
            status,
            json: async () => payload
        };
    };

    const api = new CollaborationAPI({
        csrfToken: "test-csrf-token",
        fetcher
    });

    return {
        api,
        calls,
        payload
    };
}

function getBody(mock) {

    return JSON.parse(
        mock.calls[0].options.body
    );
}

async function run() {

    await test(
        "Collaboration API class loads",
        () => {

            assert.equal(
                typeof CollaborationAPI,
                "function"
            );
        }
    );

    await test(
        "Default API endpoint is correct",
        () => {

            const api = new CollaborationAPI();

            assert.equal(
                api.endpoint,
                "api/collaboration.php"
            );
        }
    );

    await test(
        "Custom endpoint supported",
        () => {

            const api = new CollaborationAPI({
                endpoint: "/custom/collaboration"
            });

            assert.equal(
                api.endpoint,
                "/custom/collaboration"
            );
        }
    );

    await test(
        "CSRF token stored correctly",
        () => {

            const { api } = createMock();

            assert.equal(
                api.csrfToken,
                "test-csrf-token"
            );
        }
    );

    await test(
        "Create room uses POST",
        async () => {

            const mock = createMock();

            await mock.api.create({
                size: 4,
                theme: "workshop",
                difficulty: "normal"
            });

            assert.equal(
                mock.calls[0].options.method,
                "POST"
            );
        }
    );

    await test(
        "Create room sends correct configuration",
        async () => {

            const mock = createMock();

            await mock.api.create({
                size: 6,
                theme: "winter",
                difficulty: "hard"
            });

            assert.deepEqual(
                getBody(mock),
                {
                    board_size: 6,
                    theme: "winter",
                    difficulty: "hard",
                    action: "create",
                    csrf_token: "test-csrf-token"
                }
            );
        }
    );

    await test(
        "Create room returns server state",
        async () => {

            const mock = createMock();

            const state = await mock.api.create({
                size: 4,
                theme: "workshop",
                difficulty: "normal"
            });

            assert.deepEqual(
                state,
                mock.payload.state
            );
        }
    );

    await test(
        "Join sends room code",
        async () => {

            const mock = createMock();

            await mock.api.join("ABCDEF123456");

            assert.equal(
                getBody(mock).room_code,
                "ABCDEF123456"
            );
        }
    );

    await test(
        "Join sends correct action",
        async () => {

            const mock = createMock();

            await mock.api.join("ABCDEF123456");

            assert.equal(
                getBody(mock).action,
                "join"
            );
        }
    );

    await test(
        "Room state uses GET",
        async () => {

            const mock = createMock();

            await mock.api.state(10);

            assert.equal(
                mock.calls[0].options.method,
                "GET"
            );
        }
    );

    await test(
        "Room state includes game identifier",
        async () => {

            const mock = createMock();

            await mock.api.state(10);

            assert.equal(
                mock.calls[0].url,
                "api/collaboration.php?action=state&game_id=10"
            );
        }
    );

    await test(
        "GET request has no request body",
        async () => {

            const mock = createMock();

            await mock.api.state(10);

            assert.equal(
                mock.calls[0].options.body,
                undefined
            );
        }
    );

    await test(
        "GET request does not expose CSRF token",
        async () => {

            const mock = createMock();

            await mock.api.state(10);

            assert.equal(
                mock.calls[0].url.includes(
                    "test-csrf-token"
                ),
                false
            );
        }
    );

    await test(
        "Start sends game identifier and action",
        async () => {

            const mock = createMock();

            await mock.api.start(10);

            assert.equal(
                getBody(mock).game_id,
                10
            );

            assert.equal(
                getBody(mock).action,
                "start"
            );
        }
    );

    await test(
        "Move sends expected state version",
        async () => {

            const mock = createMock();

            await mock.api.move(10, 7, 14);

            assert.equal(
                getBody(mock).state_version,
                7
            );
        }
    );

    await test(
        "Move sends selected tile position",
        async () => {

            const mock = createMock();

            await mock.api.move(10, 7, 14);

            assert.equal(
                getBody(mock).from_index,
                14
            );
        }
    );

    await test(
        "Move does not send a client-generated board",
        async () => {

            const mock = createMock();

            await mock.api.move(10, 7, 14);

            assert.equal(
                "board" in getBody(mock),
                false
            );
        }
    );

    await test(
        "Move does not send a client-generated score",
        async () => {

            const mock = createMock();

            await mock.api.move(10, 7, 14);

            assert.equal(
                "score" in getBody(mock),
                false
            );
        }
    );

    await test(
        "Move returns authoritative server state",
        async () => {

            const mock = createMock();

            const state = await mock.api.move(
                10,
                7,
                14
            );

            assert.deepEqual(
                state,
                mock.payload.state
            );
        }
    );

    await test(
        "Abandon sends correct action",
        async () => {

            const mock = createMock();

            await mock.api.abandon(10);

            assert.equal(
                getBody(mock).action,
                "abandon"
            );
        }
    );

    await test(
        "History uses GET",
        async () => {

            const mock = createMock({
                success: true,
                rooms: []
            });

            await mock.api.history();

            assert.equal(
                mock.calls[0].options.method,
                "GET"
            );
        }
    );

    await test(
        "History returns room collection",
        async () => {

            const rooms = [
                {
                    id: 10,
                    status: "completed"
                }
            ];

            const mock = createMock({
                success: true,
                rooms
            });

            assert.deepEqual(
                await mock.api.history(),
                rooms
            );
        }
    );

    await test(
        "POST requests include CSRF protection",
        async () => {

            const mock = createMock();

            await mock.api.start(10);

            assert.equal(
                getBody(mock).csrf_token,
                "test-csrf-token"
            );
        }
    );

    await test(
        "POST requests use JSON content type",
        async () => {

            const mock = createMock();

            await mock.api.start(10);

            assert.equal(
                mock.calls[0].options.headers[
                    "Content-Type"
                ],
                "application/json"
            );
        }
    );

    await test(
        "Requests include same-origin credentials",
        async () => {

            const mock = createMock();

            await mock.api.state(10);

            assert.equal(
                mock.calls[0].options.credentials,
                "same-origin"
            );
        }
    );

    await test(
        "Requests disable cached responses",
        async () => {

            const mock = createMock();

            await mock.api.state(10);

            assert.equal(
                mock.calls[0].options.cache,
                "no-store"
            );
        }
    );

    await test(
        "Requests accept JSON responses",
        async () => {

            const mock = createMock();

            await mock.api.state(10);

            assert.equal(
                mock.calls[0].options.headers.Accept,
                "application/json"
            );
        }
    );

    // Verify that server errors are propagated correctly.
    const errors = [
        [400, "Invalid request"],
        [401, "Authentication required"],
        [403, "Access denied"],
        [404, "Room not found"],
        [409, "Stale state version"],
        [422, "Illegal tile move"],
        [503, "Service unavailable"]
    ];

    for (const [status, message] of errors) {

        await test(
            `HTTP ${status} error propagated`,
            async () => {

                const mock = createMock(
                    {
                        success: false,
                        error: message
                    },
                    status
                );

                await assert.rejects(
                    () => mock.api.move(10, 1, 2),
                    error => {

                        assert.equal(
                            error.status,
                            status
                        );

                        assert.equal(
                            error.message,
                            message
                        );

                        return true;
                    }
                );
            }
        );
    }

    await test(
        "Unsuccessful JSON response rejected",
        async () => {

            const mock = createMock({
                success: false,
                error: "Request failed"
            });

            await assert.rejects(
                () => mock.api.state(10),
                /Request failed/
            );
        }
    );

    await test(
        "Network failure propagated",
        async () => {

            const api = new CollaborationAPI({
                fetcher: async () => {

                    throw new TypeError(
                        "Network unavailable"
                    );
                }
            });

            await assert.rejects(
                () => api.state(10),
                /Network unavailable/
            );
        }
    );

    await test(
        "Failed move is not automatically replayed",
        async () => {

            let attempts = 0;

            const api = new CollaborationAPI({
                fetcher: async () => {

                    attempts++;

                    throw new TypeError(
                        "Network unavailable"
                    );
                }
            });

            await assert.rejects(
                () => api.move(10, 1, 2)
            );

            assert.equal(attempts, 1);
        }
    );

    await test(
        "Invalid JSON response rejected",
        async () => {

            const api = new CollaborationAPI({
                fetcher: async () => ({
                    ok: true,
                    status: 200,
                    json: async () => {

                        throw new SyntaxError(
                            "Invalid JSON"
                        );
                    }
                })
            });

            await assert.rejects(
                () => api.state(10),
                SyntaxError
            );
        }
    );

    await test(
        "Missing server error uses fallback message",
        async () => {

            const mock = createMock(
                {
                    success: false
                },
                500
            );

            await assert.rejects(
                () => mock.api.state(10),
                /Collaboration request failed/
            );
        }
    );

    await test(
        "Completed room state returned correctly",
        async () => {

            const state = {
                id: 10,
                status: "completed",
                state_version: 25,
                moves: 24,
                board: [1, 2, 3, 4, 5, 6, 7, 8, 0]
            };

            const mock = createMock({
                success: true,
                state
            });

            assert.deepEqual(
                await mock.api.state(10),
                state
            );
        }
    );

    console.log(
        "\n========================================"
    );

    console.log("Collaboration API Test Summary");
    console.log(`Passed: ${passed}`);
    console.log(`Failed: ${failed}`);
    console.log(`Total: ${total}`);

    console.log(
        "========================================"
    );

    process.exitCode = failed > 0 ? 1 : 0;
}

run().catch(error => {

    console.error(error);

    process.exitCode = 1;
});