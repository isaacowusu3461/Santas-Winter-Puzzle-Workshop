"use strict";

// Communicate with the authenticated gameplay API.
class GameplayAPI {

    constructor(options = {}) {

        this.endpoint =
            options.endpoint || "api/gameplay.php";

        this.csrfToken =
            options.csrfToken || "";

        this.fetcher =
            options.fetcher || window.fetch.bind(window);

        this.idFactory =
            options.idFactory || null;

        this.session = null;

        this.pendingRequest = null;

        this.inFlight = false;
    }

    // Generate a unique client-side request identifier.
    createClientId() {

        if (this.idFactory) {
            return this.idFactory();
        }

        if (
            typeof crypto !== "undefined" &&
            typeof crypto.randomUUID === "function"
        ) {
            return crypto.randomUUID();
        }

        const bytes = new Uint8Array(16);

        crypto.getRandomValues(bytes);

        return Array.from(bytes)
            .map(value =>
                value.toString(16).padStart(2, "0")
            )
            .join("");
    }

    // Send a request and validate the API response.
    async request(method, data = {}) {

        let url = this.endpoint;

        const options = {
            method,
            credentials: "same-origin",
            cache: "no-store"
        };

        if (method === "GET") {

            const parameters =
                new URLSearchParams(data);

            url += `?${parameters.toString()}`;

        } else {

            options.headers = {
                "Content-Type": "application/json"
            };

            options.body = JSON.stringify({
                ...data,
                csrf_token: this.csrfToken
            });
        }

        const response = await this.fetcher(
            url,
            options
        );

        let result;

        try {

            result = await response.json();

        } catch (error) {

            throw new Error(
                "The server returned an invalid response."
            );
        }

        if (!response.ok || !result.success) {

            const error = new Error(
                result.message ||
                "Gameplay request failed."
            );

            error.status = response.status;

            throw error;
        }

        return result;
    }

    // Retry a request once when a network failure occurs.
    async post(data) {

        try {

            return await this.request("POST", data);

        } catch (error) {

            if (!(error instanceof TypeError)) {
                throw error;
            }

            return this.request("POST", data);
        }
    }

    // Preserve a request until its outcome is confirmed.
    async submit(data) {

        if (this.inFlight) {
            throw new Error(
                "Another gameplay request is in progress."
            );
        }

        if (this.pendingRequest !== null) {
            throw new Error(
                "Retry the previous request first."
            );
        }

        this.pendingRequest = { ...data };

        return this.retryPending();
    }

    // Retry the same request without changing its identifier.
    async retryPending() {

        if (this.inFlight) {
            throw new Error(
                "Another gameplay request is in progress."
            );
        }

        if (!this.pendingRequest) {
            return this.session;
        }

        this.inFlight = true;

        try {

            const result = await this.post(
                this.pendingRequest
            );

            this.session = result.game;

            this.pendingRequest = null;

            return this.session;

        } catch (error) {

            // A rejected request does not need to be retried.
            if (
                error.status >= 400 &&
                error.status < 500
            ) {
                this.pendingRequest = null;
            }

            throw error;

        } finally {

            this.inFlight = false;
        }
    }

    hasPendingRequest() {
        return this.pendingRequest !== null;
    }

    // Start a server-generated puzzle.
    async start(configuration) {

        return this.submit({
            action: "start",
            client_session_id: this.createClientId(),
            board_size: configuration.size,
            theme: configuration.theme,
            visual_mode: configuration.visualMode
        });
    }

    // Record the next action using an ordered sequence number.
    async record(type, details = {}) {

        if (
            !this.session ||
            this.session.status !== "playing"
        ) {
            throw new Error("No active server game.");
        }

        return this.submit({
            ...details,
            action: "record",
            session_id: this.session.id,
            sequence: this.session.sequence + 1,
            type
        });
    }

    // Retrieve the latest authoritative game state.
    async refresh() {

        if (!this.session) {
            return null;
        }

        if (this.inFlight || this.pendingRequest) {
            throw new Error(
                "Resolve the pending gameplay request first."
            );
        }

        const result = await this.request("GET", {
            action: "state",
            session_id: this.session.id
        });

        this.session = result.game;

        return this.session;
    }

    // Close an unfinished game.
    async abandon(reason = "left-page") {

        if (
            !this.session ||
            this.session.status !== "playing"
        ) {
            return this.session;
        }

        return this.submit({
            action: "abandon",
            session_id: this.session.id,
            reason
        });
    }

    // Attempt to close a game when leaving the page.
    abandonOnExit() {

        if (
            !this.session ||
            this.session.status !== "playing"
        ) {
            return false;
        }

        const data = JSON.stringify({
            action: "abandon",
            session_id: this.session.id,
            reason: "left-page",
            csrf_token: this.csrfToken
        });

        if (
            typeof navigator !== "undefined" &&
            typeof navigator.sendBeacon === "function"
        ) {

            return navigator.sendBeacon(
                this.endpoint,
                new Blob(
                    [data],
                    { type: "application/json" }
                )
            );
        }

        return false;
    }

    // Retrieve persistent player statistics.
    async statistics() {

        const result = await this.request("GET", {
            action: "statistics"
        });

        return result.statistics;
    }

    // Retrieve the last three completed games.
    async recentCompleted() {

        const result = await this.request("GET", {
            action: "recent"
        });

        return result.games;
    }
}

if (typeof module !== "undefined") {
    module.exports = GameplayAPI;
}