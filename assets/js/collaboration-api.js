"use strict";

// Communicate with the server-authoritative collaboration API.
class CollaborationAPI {

    constructor(options = {}) {

        this.endpoint =
            options.endpoint || "api/collaboration.php";

        this.csrfToken = options.csrfToken || "";

        this.fetcher = options.fetcher ||
            ((...args) => fetch(...args));
    }

    async request(action, data = {}, method = "POST") {

        let url = this.endpoint;

        const options = {
            method,
            credentials: "same-origin",
            cache: "no-store",
            headers: {
                Accept: "application/json"
            }
        };

        if (method === "GET") {

            const parameters = new URLSearchParams({
                action,
                ...data
            });

            url += "?" + parameters.toString();

        } else {

            options.headers["Content-Type"] =
                "application/json";

            options.body = JSON.stringify({
                ...data,
                action,
                csrf_token: this.csrfToken
            });
        }

        const response = await this.fetcher(
            url,
            options
        );

        const result = await response.json();

        if (!response.ok || result.success !== true) {

            const error = new Error(
                result.error || "Collaboration request failed."
            );

            error.status = response.status;

            throw error;
        }

        return result;
    }

    async create(configuration) {

        const result = await this.request(
            "create",
            {
                board_size: configuration.size,
                theme: configuration.theme,
                difficulty: configuration.difficulty
            }
        );

        return result.state;
    }

    async join(roomCode) {

        const result = await this.request(
            "join",
            {
                room_code: roomCode
            }
        );

        return result.state;
    }

    async state(gameId) {

        const result = await this.request(
            "state",
            {
                game_id: gameId
            },
            "GET"
        );

        return result.state;
    }

    async start(gameId) {

        const result = await this.request(
            "start",
            {
                game_id: gameId
            }
        );

        return result.state;
    }

    async move(gameId, version, fromIndex) {

        const result = await this.request(
            "move",
            {
                game_id: gameId,
                state_version: version,
                from_index: fromIndex
            }
        );

        return result.state;
    }

    async abandon(gameId) {

        const result = await this.request(
            "abandon",
            {
                game_id: gameId
            }
        );

        return result.state;
    }

    async history() {

        const result = await this.request(
            "history",
            {},
            "GET"
        );

        return result.rooms;
    }
}

// Allow the API controller to be tested using Node.js.
if (
    typeof module !== "undefined" &&
    module.exports
) {

    module.exports = CollaborationAPI;
}