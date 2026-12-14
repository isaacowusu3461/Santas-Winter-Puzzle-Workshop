document.addEventListener("DOMContentLoaded", () => {

    const page = document.getElementById("analytics-page");

    if (!page) {
        return;
    }

    const endpoint = "api/predictive-analytics.php";

    const status = document.getElementById("analytics-status");

    const refreshButton = document.getElementById(
        "analytics-refresh"
    );

    const boardSize = document.getElementById(
        "analytics-board-size"
    );

    let refreshVersion = 0;

    let previewVersion = 0;

    // Update text without inserting untrusted HTML.
    function setText(id, value) {

        const element = document.getElementById(id);

        if (element) {
            element.textContent = String(value);
        }
    }

    function formatTime(value) {

        if (
            value === null ||
            value === undefined ||
            !Number.isFinite(Number(value))
        ) {
            return "--";
        }

        return `${(Number(value) / 1000).toFixed(1)} s`;
    }

    function capitalize(value) {

        if (typeof value !== "string" || !value) {
            return "--";
        }

        return value.charAt(0).toUpperCase() + value.slice(1);
    }

    // Retrieve authenticated analytics data.
    async function request(action, parameters = {}) {

        const query = new URLSearchParams({
            action,
            ...parameters
        });

        const response = await fetch(
            `${endpoint}?${query.toString()}`,
            {
                method: "GET",
                credentials: "same-origin",
                cache: "no-store",
                headers: {
                    Accept: "application/json"
                }
            }
        );

        const result = await response.json();

        if (!response.ok || result.success !== true) {

            throw new Error(
                result.message || "Analytics request failed."
            );
        }

        return result.data;
    }

    function updateComparisonBars(model, baseline) {

        const modelBar = document.getElementById(
            "analytics-model-bar"
        );

        const baselineBar = document.getElementById(
            "analytics-baseline-bar"
        );

        const maximum = Math.max(
            Number(model) || 0,
            Number(baseline) || 0,
            1
        );

        modelBar.style.width = model === null
            ? "0%"
            : `${Number(model) / maximum * 100}%`;

        baselineBar.style.width = baseline === null
            ? "0%"
            : `${Number(baseline) / maximum * 100}%`;
    }

    // Display measured results without assuming the model is better.
    function renderSummary(summary) {

        setText(
            "analytics-total",
            summary.total_predictions
        );

        setText(
            "analytics-evaluated",
            summary.evaluated_predictions
        );

        setText(
            "analytics-pending",
            summary.pending_predictions
        );

        setText(
            "analytics-abandoned",
            summary.abandoned_predictions
        );

        setText(
            "analytics-model-mae",
            formatTime(summary.model_mae_ms)
        );

        setText(
            "analytics-baseline-mae",
            formatTime(summary.baseline_mae_ms)
        );

        setText(
            "analytics-model-version",
            summary.model_version
        );

        updateComparisonBars(
            summary.model_mae_ms,
            summary.baseline_mae_ms
        );

        const messages = {

            "predictive-model":
                "The weighted predictive model currently has " +
                "a lower mean absolute error.",

            "baseline":
                "The historical baseline currently has " +
                "a lower mean absolute error.",

            "tie":
                "Both models currently have the same " +
                "mean absolute error.",

            "insufficient-data":
                "There are not enough evaluated predictions " +
                "to compare the models yet."
        };

        setText(
            "analytics-comparison-result",
            messages[summary.better_model] ||
            messages["insufficient-data"]
        );

        const improvement = summary.improvement_percentage;

        let improvementMessage = "";

        if (improvement !== null) {

            const value = Number(improvement);

            if (value > 0) {

                improvementMessage =
                    `The predictive model has ${value.toFixed(2)}% ` +
                    "lower error than the baseline.";

            } else if (value < 0) {

                improvementMessage =
                    `The predictive model has ${Math.abs(value).toFixed(2)}% ` +
                    "higher error than the baseline.";

            } else {

                improvementMessage =
                    "There is no measured percentage difference.";
            }

        } else if (summary.evaluated_predictions > 0) {

            improvementMessage =
                "Percentage improvement is unavailable " +
                "when the baseline error is zero.";
        }

        setText(
            "analytics-improvement",
            improvementMessage
        );
    }

    // Render a prediction preview without creating a gameplay session.
    function renderPreview(prediction) {

        setText(
            "analytics-difficulty",
            capitalize(prediction.predicted_difficulty)
        );

        setText(
            "analytics-baseline-difficulty",
            capitalize(prediction.baseline_difficulty)
        );

        setText(
            "analytics-predicted-time",
            formatTime(prediction.predicted_time_ms)
        );

        setText(
            "analytics-baseline-time",
            formatTime(prediction.baseline_time_ms)
        );

        const sources = prediction.source_sessions || [];

        setText(
            "analytics-source-sessions",
            sources.length > 0
                ? `Historical sessions: ${sources.map(
                    id => `#${id}`
                ).join(", ")}`
                : "No completed historical sessions yet."
        );

        setText(
            "analytics-prediction-reason",
            prediction.reason
        );
    }

    function createCell(value) {

        const cell = document.createElement("td");

        cell.textContent = String(value);

        return cell;
    }

    // Render history using safe DOM methods.
    function renderHistory(history) {

        const table = document.getElementById(
            "analytics-history"
        );

        table.replaceChildren();

        if (!history.length) {

            const row = document.createElement("tr");

            const cell = createCell(
                "No predictions have been recorded yet."
            );

            cell.colSpan = 10;

            row.appendChild(cell);

            table.appendChild(row);

            return;
        }

        history.forEach(prediction => {

            const row = document.createElement("tr");

            const values = [
                `#${prediction.session_id}`,
                `${prediction.board_size} × ${prediction.board_size}`,
                capitalize(prediction.predicted_difficulty),
                capitalize(prediction.baseline_difficulty),
                formatTime(prediction.predicted_time_ms),
                formatTime(prediction.baseline_time_ms),
                formatTime(prediction.actual_time_ms),
                formatTime(prediction.prediction_error_ms),
                formatTime(prediction.baseline_error_ms),
                capitalize(prediction.status)
            ];

            values.forEach(value => {

                row.appendChild(
                    createCell(value)
                );
            });

            table.appendChild(row);
        });
    }

    // Create one accessible error comparison bar.
    function createTrendBar(value, maximum, type) {

        const wrapper = document.createElement("div");

        wrapper.className = "analytics-trend-bar-row";

        const label = document.createElement("span");

        label.textContent =
            type === "model" ? "Model" : "Baseline";

        const meter = document.createElement("div");

        meter.className = "analytics-meter";

        meter.setAttribute("aria-hidden", "true");

        const fill = document.createElement("div");

        fill.className =
            "analytics-meter-fill " +
            (
                type === "model"
                    ? "analytics-model-fill"
                    : "analytics-baseline-fill"
            );

        fill.style.width =
            `${Number(value) / maximum * 100}%`;

        const amount = document.createElement("span");

        amount.textContent = formatTime(value);

        meter.appendChild(fill);

        wrapper.append(label, meter, amount);

        return wrapper;
    }

    function renderTrends(history) {

        const container = document.getElementById(
            "analytics-trends"
        );

        container.replaceChildren();

        const evaluated = history.filter(item =>

            item.status === "completed" &&
            item.evaluated_at !== null &&
            item.prediction_error_ms !== null &&
            item.baseline_error_ms !== null

        ).slice(0, 10).reverse();

        if (!evaluated.length) {

            const message = document.createElement("p");

            message.textContent =
                "Complete personalized puzzles to view error trends.";

            container.appendChild(message);

            return;
        }

        const maximum = Math.max(
            1,
            ...evaluated.flatMap(item => [
                Number(item.prediction_error_ms),
                Number(item.baseline_error_ms)
            ])
        );

        evaluated.forEach(item => {

            const group = document.createElement("article");

            group.className = "analytics-trend-group";

            const heading = document.createElement("h3");

            heading.textContent =
                `Session #${item.session_id}`;

            group.append(
                heading,
                createTrendBar(
                    item.prediction_error_ms,
                    maximum,
                    "model"
                ),
                createTrendBar(
                    item.baseline_error_ms,
                    maximum,
                    "baseline"
                )
            );

            container.appendChild(group);
        });
    }

    // Ignore outdated preview responses when the board size changes.
    async function loadPreview() {

        const version = ++previewVersion;

        try {

            const prediction = await request(
                "preview",
                {
                    board_size: boardSize.value
                }
            );

            if (version !== previewVersion) {
                return;
            }

            renderPreview(prediction);

        } catch (error) {

            if (version !== previewVersion) {
                return;
            }

            [
                "analytics-difficulty",
                "analytics-baseline-difficulty",
                "analytics-predicted-time",
                "analytics-baseline-time"
            ].forEach(id => setText(id, "--"));

            setText("analytics-source-sessions", "");

            setText(
                "analytics-prediction-reason",
                error.message
            );
        }
    }

    // Refresh summary and history without reloading the page.
    async function loadAnalytics() {

        const version = ++refreshVersion;

        refreshButton.disabled = true;

        status.textContent = "Loading predictive analytics...";

        try {

            const [summary, history] = await Promise.all([

                request("summary"),

                request("history", {
                    limit: 20
                })

            ]);

            if (version !== refreshVersion) {
                return;
            }

            renderSummary(summary);

            renderHistory(history);

            renderTrends(history);

            status.textContent =
                "Predictive analytics updated successfully.";

        } catch (error) {

            if (version === refreshVersion) {

                status.textContent =
                    "Unable to load analytics. " + error.message;
            }

        } finally {

            if (version === refreshVersion) {

                refreshButton.disabled = false;
            }
        }

        if (version === refreshVersion) {
            await loadPreview();
        }
    }

    refreshButton.addEventListener(
        "click",
        loadAnalytics
    );

    boardSize.addEventListener(
        "change",
        loadPreview
    );

    loadAnalytics();
});