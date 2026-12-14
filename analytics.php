<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/session.php';

requireLogin();

header('Cache-Control: no-store');

$pageTitle = 'Predictive Analytics';

require_once __DIR__ . '/includes/header.php';

?>

<section class="analytics-page" id="analytics-page">

    <section class="analytics-hero">

        <p class="analytics-eyebrow">
            Graduate Feature
        </p>

        <h1>Predictive Analytics</h1>

        <p>
            Explore how your recent puzzle performance
            influences future difficulty and estimated
            completion times.
        </p>

        <button
            type="button"
            id="analytics-refresh"
            class="analytics-button"
        >
            Refresh Analytics
        </button>

    </section>

    <p
        id="analytics-status"
        class="analytics-status"
        role="status"
        aria-live="polite"
    >
        Loading your predictive analytics...
    </p>

    <section aria-labelledby="analytics-summary-heading">

        <h2 id="analytics-summary-heading">
            Prediction Overview
        </h2>

        <div class="analytics-summary-grid">

            <article class="analytics-card">
                <h3>Total Predictions</h3>
                <strong id="analytics-total">--</strong>
            </article>

            <article class="analytics-card">
                <h3>Evaluated Predictions</h3>
                <strong id="analytics-evaluated">--</strong>
            </article>

            <article class="analytics-card">
                <h3>Pending Predictions</h3>
                <strong id="analytics-pending">--</strong>
            </article>

            <article class="analytics-card">
                <h3>Abandoned Predictions</h3>
                <strong id="analytics-abandoned">--</strong>
            </article>

        </div>

    </section>

    <section
        class="analytics-panel"
        aria-labelledby="analytics-comparison-heading"
    >

        <h2 id="analytics-comparison-heading">
            Predictive Model vs. Baseline
        </h2>

        <p>
            Mean absolute error measures the average
            difference between predicted and actual
            completion times. Lower values are better.
        </p>

        <div class="analytics-comparison-grid">

            <article class="analytics-card">

                <h3>Weighted Predictive Model</h3>

                <strong id="analytics-model-mae">--</strong>

                <div class="analytics-meter" aria-hidden="true">
                    <div
                        id="analytics-model-bar"
                        class="analytics-meter-fill analytics-model-fill"
                    ></div>
                </div>

                <p>
                    Recent games receive weights of
                    50%, 30% and 20%.
                </p>

            </article>

            <article class="analytics-card">

                <h3>Historical Average Baseline</h3>

                <strong id="analytics-baseline-mae">--</strong>

                <div class="analytics-meter" aria-hidden="true">
                    <div
                        id="analytics-baseline-bar"
                        class="analytics-meter-fill analytics-baseline-fill"
                    ></div>
                </div>

                <p>
                    All three historical games receive
                    equal weight.
                </p>

            </article>

        </div>

        <div class="analytics-result">

            <h3>Measured Performance</h3>

            <p id="analytics-comparison-result">
                Complete personalized puzzles to compare
                prediction accuracy.
            </p>

            <p id="analytics-improvement"></p>

            <p class="analytics-note">
                Both models are evaluated against the same
                completed puzzles. Small samples may not
                represent long-term performance.
            </p>

        </div>

    </section>

    <section
        class="analytics-panel"
        aria-labelledby="analytics-preview-heading"
    >

        <h2 id="analytics-preview-heading">
            Next Puzzle Prediction
        </h2>

        <div class="analytics-preview-controls">

            <label for="analytics-board-size">
                Board Size
            </label>

            <select id="analytics-board-size">

                <option value="3">3 × 3</option>
                <option value="4" selected>4 × 4</option>
                <option value="6">6 × 6</option>
                <option value="8">8 × 8</option>
                <option value="10">10 × 10</option>

            </select>

        </div>

        <div class="analytics-summary-grid">

            <article class="analytics-card">

                <h3>Predicted Difficulty</h3>

                <strong id="analytics-difficulty">--</strong>

            </article>

            <article class="analytics-card">

                <h3>Baseline Difficulty</h3>

                <strong id="analytics-baseline-difficulty">
                    --
                </strong>

            </article>

            <article class="analytics-card">

                <h3>Predicted Completion Time</h3>

                <strong id="analytics-predicted-time">--</strong>

            </article>

            <article class="analytics-card">

                <h3>Baseline Completion Time</h3>

                <strong id="analytics-baseline-time">--</strong>

            </article>

        </div>

        <p id="analytics-source-sessions"></p>

        <p
            id="analytics-prediction-reason"
            class="analytics-note"
            aria-live="polite"
        ></p>

        <a href="index.php" class="analytics-button">
            Play a Puzzle
        </a>

    </section>

    <section
        class="analytics-panel"
        aria-labelledby="analytics-trends-heading"
    >

        <h2 id="analytics-trends-heading">
            Prediction Error Trends
        </h2>

        <p>
            Compare the errors recorded for your most
            recent evaluated puzzles.
        </p>

        <div class="analytics-legend">

            <span>
                <span class="analytics-legend-model"></span>
                Predictive model
            </span>

            <span>
                <span class="analytics-legend-baseline"></span>
                Baseline
            </span>

        </div>

        <div id="analytics-trends">

            <p>No evaluated predictions yet.</p>

        </div>

    </section>

    <section
        class="analytics-panel"
        aria-labelledby="analytics-history-heading"
    >

        <h2 id="analytics-history-heading">
            Prediction History
        </h2>

        <div
            class="analytics-table-wrapper"
            tabindex="0"
            role="region"
            aria-label="Scrollable prediction history"
        >

            <table class="analytics-table">

                <caption>
                    Recent server-recorded predictions
                </caption>

                <thead>

                    <tr>
                        <th scope="col">Session</th>
                        <th scope="col">Board</th>
                        <th scope="col">Difficulty</th>
                        <th scope="col">Baseline Difficulty</th>
                        <th scope="col">Predicted Time</th>
                        <th scope="col">Baseline Time</th>
                        <th scope="col">Actual Time</th>
                        <th scope="col">Model Error</th>
                        <th scope="col">Baseline Error</th>
                        <th scope="col">Status</th>
                    </tr>

                </thead>

                <tbody id="analytics-history">

                    <tr>
                        <td colspan="10">
                            Loading prediction history...
                        </td>
                    </tr>

                </tbody>

            </table>

        </div>

    </section>

    <section class="analytics-panel">

        <h2>How the Prediction Model Works</h2>

        <ol class="analytics-methodology">

            <li>
                Retrieve the three most recent completed
                individual puzzles.
            </li>

            <li>
                Analyze completion time, moves, accuracy,
                hints and undo usage.
            </li>

            <li>
                Assign higher weights to more recent
                gameplay performance.
            </li>

            <li>
                Normalize historical completion times
                according to board size.
            </li>

            <li>
                Save the prediction before the next
                generated puzzle begins.
            </li>

            <li>
                Compare predicted completion times against
                the actual server-recorded completion time.
            </li>

        </ol>

        <p>
            Model version:
            <strong id="analytics-model-version">
                weighted-performance-v1
            </strong>
        </p>

        <p class="analytics-note">
            This is a lightweight statistical prediction
            model, not a trained neural network.
            Abandoned games, competitive challenges,
            collaborative rooms and reset attempts are
            excluded from prediction evaluation.
        </p>

    </section>

</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>