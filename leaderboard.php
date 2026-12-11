<?php

require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/leaderboard.php';

$pageTitle = "Leaderboard";

$filters = Leaderboard::validateFilters();

$rankings = [];
$summary = [];
$playerRank = null;
$error = null;
$filterError = null;
$loaded = false;

$userId = isLoggedIn()
    ? currentUserId()
    : null;

// Validate the selected leaderboard filters.
try {

    $filters = Leaderboard::validateFilters([
        'board_size' => $_GET['board_size'] ?? 4,
        'difficulty' => $_GET['difficulty'] ?? 'normal',
        'ranking' => $_GET['ranking'] ?? 'score',
        'limit' => 50
    ]);

} catch (InvalidArgumentException $exception) {

    $filterError = $exception->getMessage();

    $filters = Leaderboard::validateFilters();
}

// Retrieve the leaderboard from the database.
try {

    $result = Leaderboard::getLeaderboard(
        $filters,
        $userId
    );

    $rankings = $result['rankings'];

    $summary = $result['summary'];

    $playerRank = $result['player_rank'];

    $loaded = true;

} catch (Throwable $exception) {

    error_log(
        'Leaderboard error: ' .
        $exception->getMessage()
    );

    $error = 'The leaderboard is temporarily unavailable. '
        . 'Please try again later.';
}

$boardSizes = [
    'all' => 'All Board Sizes',
    3 => '3 x 3',
    4 => '4 x 4',
    6 => '6 x 6',
    8 => '8 x 8',
    10 => '10 x 10'
];

$difficulties = [
    'all' => 'All Difficulties',
    'easy' => 'Easy',
    'normal' => 'Normal',
    'hard' => 'Hard',
    'expert' => 'Expert'
];

$rankingTypes = [
    'score' => 'Highest Score',
    'time' => 'Fastest Time',
    'moves' => 'Fewest Moves'
];

$themeNames = [
    'workshop' => "Santa's Workshop",
    'village' => 'Christmas Village',
    'winter' => 'Winter Wonderland'
];

$visualModes = [
    'numbers' => 'Numbers',
    'image' => 'Image',
    'combined' => 'Image and Numbers'
];

// Avoid caching personalized ranking information.
header('Cache-Control: no-store');

require_once __DIR__ . '/includes/header.php';

?>

<section class="hero">

    <p class="eyebrow">Workshop Competition</p>

    <h1>Workshop Leaderboard</h1>

    <p>
        Compare your puzzle-solving performance with
        other players in Santa's Winter Puzzle Workshop.
    </p>

    <p>
        Complete puzzles, improve your personal records,
        and climb the workshop rankings.
    </p>

</section>

<div class="leaderboard-layout">

    <!-- Leaderboard filters -->
    <section class="panel leaderboard-filters">

        <h2>Filter Rankings</h2>

        <p class="muted">
            Select a board size, difficulty, and ranking
            method to compare player performance.
        </p>

        <?php if ($filterError !== null): ?>

            <div class="leaderboard-notice"
                 role="alert">

                <?= escapeHtml($filterError) ?>

                Default filters have been applied.

            </div>

        <?php endif; ?>

        <form method="get"
              action="leaderboard.php"
              class="leaderboard-filter-form">

            <div class="form-group">

                <label for="leaderboard-board-size">
                    Board Size
                </label>

                <select id="leaderboard-board-size"
                        name="board_size">

                    <?php foreach ($boardSizes as $size => $label): ?>

                        <option
                            value="<?= escapeHtml((string) $size) ?>"
                            <?= (string) $filters['board_size'] ===
                                (string) $size
                                ? 'selected'
                                : '' ?>>

                            <?= escapeHtml($label) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="form-group">

                <label for="leaderboard-difficulty">
                    Difficulty
                </label>

                <select id="leaderboard-difficulty"
                        name="difficulty">

                    <?php foreach ($difficulties as $difficulty => $label): ?>

                        <option
                            value="<?= escapeHtml($difficulty) ?>"
                            <?= $filters['difficulty'] === $difficulty
                                ? 'selected'
                                : '' ?>>

                            <?= escapeHtml($label) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="form-group">

                <label for="leaderboard-ranking">
                    Rank By
                </label>

                <select id="leaderboard-ranking"
                        name="ranking">

                    <?php foreach ($rankingTypes as $ranking => $label): ?>

                        <option
                            value="<?= escapeHtml($ranking) ?>"
                            <?= $filters['ranking'] === $ranking
                                ? 'selected'
                                : '' ?>>

                            <?= escapeHtml($label) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="leaderboard-filter-actions">

                <button type="submit"
                        class="button">

                    Apply Filters

                </button>

                <a href="leaderboard.php"
                   class="button secondary">

                    Reset Filters

                </a>

            </div>

        </form>

        <?php if (
            $filters['board_size'] === 'all' ||
            $filters['difficulty'] === 'all'
        ): ?>

            <p class="leaderboard-notice">

                Rankings across different board sizes
                or difficulty levels may not be directly
                comparable. Select a specific board size
                and difficulty for a fairer comparison.

            </p>

        <?php endif; ?>

    </section>

    <?php if (!$loaded): ?>

        <!-- Database failure state -->
        <section class="panel leaderboard-empty"
                 role="alert">

            <h2>Leaderboard Unavailable</h2>

            <p><?= escapeHtml($error ?? '') ?></p>

            <a href="leaderboard.php?<?= escapeHtml(
                http_build_query([
                    'board_size' => $filters['board_size'],
                    'difficulty' => $filters['difficulty'],
                    'ranking' => $filters['ranking']
                ])
            ) ?>"
               class="button">

                Try Again

            </a>

        </section>

    <?php else: ?>

        <!-- Summary of the selected leaderboard -->
        <section class="panel leaderboard-overview">

            <h2>Competition Overview</h2>

            <p class="muted">

                <?= escapeHtml(
                    $boardSizes[$filters['board_size']]
                ) ?>

                &middot;

                <?= escapeHtml(
                    $difficulties[$filters['difficulty']]
                ) ?>

            </p>

            <div class="leaderboard-summary-grid">

                <div class="leaderboard-stat">

                    <span>Participating Players</span>

                    <strong id="leaderboard-total-players">

                        <?= number_format(
                            $summary['total_players']
                        ) ?>

                    </strong>

                </div>

                <div class="leaderboard-stat">

                    <span>Completed Puzzles</span>

                    <strong id="leaderboard-completed-games">

                        <?= number_format(
                            $summary['completed_games']
                        ) ?>

                    </strong>

                </div>

                <div class="leaderboard-stat">

                    <span>Highest Score</span>

                    <strong id="leaderboard-highest-score">

                        <?= $summary['highest_score'] === null
                            ? '--'
                            : number_format(
                                $summary['highest_score']
                            ) ?>

                    </strong>

                </div>

                <div class="leaderboard-stat">

                    <span>Fastest Time</span>

                    <strong id="leaderboard-fastest-time">

                        <?= escapeHtml(
                            Leaderboard::formatTime(
                                $summary['fastest_time']
                            )
                        ) ?>

                    </strong>

                </div>

                <div class="leaderboard-stat">

                    <span>Fewest Moves</span>

                    <strong id="leaderboard-fewest-moves">

                        <?= $summary['fewest_moves'] === null
                            ? '--'
                            : number_format(
                                $summary['fewest_moves']
                            ) ?>

                    </strong>

                </div>

            </div>

        </section>

        <!-- Personal ranking -->
        <section class="panel leaderboard-personal">

            <h2>Your Ranking</h2>

            <?php if ($userId === null): ?>

                <p>
                    Log in to view your personal ranking
                    and compete with other players.
                </p>

                <div class="leaderboard-personal-actions">

                    <a href="login.php"
                       class="button">

                        Log In

                    </a>

                    <a href="register.php"
                       class="button secondary">

                        Create Account

                    </a>

                </div>

            <?php elseif ($playerRank === null): ?>

                <p id="player-unranked">

                    You have not completed a qualifying
                    puzzle for the selected filters yet.

                </p>

                <p class="muted">

                    Complete a matching puzzle to earn
                    your position on this leaderboard.

                </p>

                <a href="index.php"
                   class="button">

                    Play a Puzzle

                </a>

            <?php else: ?>

                <div class="leaderboard-personal-content">

                    <div class="leaderboard-personal-rank">

                        <span>Your Position</span>

                        <strong id="personal-ranking">

                            #<?= number_format(
                                $playerRank['rank']
                            ) ?>

                        </strong>

                        <span>

                            of <?= number_format(
                                $summary['total_players']
                            ) ?> players

                        </span>

                    </div>

                    <div class="leaderboard-personal-details">

                        <div class="leaderboard-stat">

                            <span>Score</span>

                            <strong id="personal-score">

                                <?= number_format(
                                    $playerRank['score']
                                ) ?>

                            </strong>

                        </div>

                        <div class="leaderboard-stat">

                            <span>Completion Time</span>

                            <strong id="personal-time">

                                <?= escapeHtml(
                                    $playerRank['formatted_time']
                                ) ?>

                            </strong>

                        </div>

                        <div class="leaderboard-stat">

                            <span>Moves</span>

                            <strong id="personal-moves">

                                <?= number_format(
                                    $playerRank['moves']
                                ) ?>

                            </strong>

                        </div>

                        <div class="leaderboard-stat">

                            <span>Difficulty</span>

                            <strong>

                                <?= escapeHtml(
                                    ucfirst(
                                        $playerRank['difficulty']
                                    )
                                ) ?>

                            </strong>

                        </div>

                    </div>

                </div>

                <?php if (
                    $playerRank['rank'] > $filters['limit']
                ): ?>

                    <p class="muted">

                        Your current position is outside
                        the displayed top
                        <?= (int) $filters['limit'] ?>
                        players.

                    </p>

                <?php endif; ?>

                <p class="muted">

                    Your ranking is based on your best
                    qualifying attempt for the selected
                    ranking method.

                </p>

                <div class="leaderboard-personal-actions">

                    <a href="index.php"
                       class="button">

                        Improve Your Ranking

                    </a>

                    <a href="profile.php"
                       class="button secondary">

                        View Profile

                    </a>

                </div>

            <?php endif; ?>

        </section>

        <!-- Ranked player results -->
        <section class="panel leaderboard-results">

            <div class="leaderboard-results-heading">

                <div>

                    <h2>Player Rankings</h2>

                    <p class="muted">

                        Ranked by

                        <?= escapeHtml(
                            strtolower(
                                $rankingTypes[$filters['ranking']]
                            )
                        ) ?>.

                    </p>

                </div>

                <span class="leaderboard-result-count">

                    Showing <?= count($rankings) ?>

                    of <?= number_format(
                        $summary['total_players']
                    ) ?> players

                </span>

            </div>

            <?php if (empty($rankings)): ?>

                <div class="leaderboard-empty">

                    <h3>No Ranked Players Yet</h3>

                    <p>

                        No completed puzzles match
                        the selected filters.

                    </p>

                    <p>

                        Try another board size or difficulty,
                        or complete a puzzle to become
                        the first ranked player.

                    </p>

                    <a href="index.php"
                       class="button">

                        Play a Puzzle

                    </a>

                </div>

            <?php else: ?>

                <div class="leaderboard-table-wrapper"
                     role="region"
                     aria-label="Scrollable player rankings"
                     tabindex="0">

                    <table class="leaderboard-table"
                           id="leaderboard-table">

                        <caption class="leaderboard-table-caption">

                            Completed puzzle rankings.
                            Each player appears once.

                        </caption>

                        <thead>

                            <tr>

                                <th scope="col">Rank</th>

                                <th scope="col">Player</th>

                                <th scope="col">Board</th>

                                <th scope="col">Difficulty</th>

                                <th scope="col"
                                    <?= $filters['ranking'] === 'score'
                                        ? 'aria-sort="descending"'
                                        : '' ?>>

                                    Score

                                </th>

                                <th scope="col"
                                    <?= $filters['ranking'] === 'time'
                                        ? 'aria-sort="ascending"'
                                        : '' ?>>

                                    Time

                                </th>

                                <th scope="col"
                                    <?= $filters['ranking'] === 'moves'
                                        ? 'aria-sort="ascending"'
                                        : '' ?>>

                                    Moves

                                </th>

                                <th scope="col">Hints</th>

                                <th scope="col">Undos</th>

                                <th scope="col">Completed</th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach ($rankings as $entry): ?>

                                <tr class="<?= $entry['is_current_player']
                                    ? 'current-player-row'
                                    : '' ?>">

                                    <td>

                                        <span class="leaderboard-rank rank-<?= min(
                                            $entry['rank'],
                                            4
                                        ) ?>">

                                            #<?= (int) $entry['rank'] ?>

                                        </span>

                                    </td>

                                    <th scope="row">

                                        <div class="leaderboard-player-name">

                                            <strong>

                                                <?= escapeHtml(
                                                    $entry['display_name']
                                                ) ?>

                                            </strong>

                                            <?php if (
                                                $entry['is_current_player']
                                            ): ?>

                                                <span class="current-player-label">

                                                    You

                                                </span>

                                            <?php endif; ?>

                                        </div>

                                        <span class="leaderboard-username">

                                            @<?= escapeHtml(
                                                $entry['username']
                                            ) ?>

                                        </span>

                                    </th>

                                    <td>

                                        <?= (int) $entry['board_size'] ?>

                                        x

                                        <?= (int) $entry['board_size'] ?>

                                    </td>

                                    <td>

                                        <span class="leaderboard-difficulty difficulty-<?= escapeHtml(
                                            $entry['difficulty']
                                        ) ?>">

                                            <?= escapeHtml(
                                                ucfirst(
                                                    $entry['difficulty']
                                                )
                                            ) ?>

                                        </span>

                                    </td>

                                    <td class="<?= $filters['ranking'] === 'score'
                                        ? 'ranking-active-column'
                                        : '' ?>">

                                        <?= number_format(
                                            $entry['score']
                                        ) ?>

                                    </td>

                                    <td class="<?= $filters['ranking'] === 'time'
                                        ? 'ranking-active-column'
                                        : '' ?>">

                                        <?= escapeHtml(
                                            $entry['formatted_time']
                                        ) ?>

                                    </td>

                                    <td class="<?= $filters['ranking'] === 'moves'
                                        ? 'ranking-active-column'
                                        : '' ?>">

                                        <?= number_format(
                                            $entry['moves']
                                        ) ?>

                                    </td>

                                    <td>

                                        <?= (int) $entry['hints_used'] ?>

                                    </td>

                                    <td>

                                        <?= (int) $entry['undos_used'] ?>

                                    </td>

                                    <td>

                                        <?= escapeHtml(
                                            substr(
                                                $entry['completed_at'],
                                                0,
                                                10
                                            )
                                        ) ?>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

                <p class="muted leaderboard-table-note">

                    Completion dates are recorded in UTC.
                    Scroll horizontally on smaller screens
                    to view all ranking details.

                </p>

            <?php endif; ?>

        </section>

    <?php endif; ?>

    <!-- Explain how the ranking system works -->
    <section class="panel leaderboard-rules">

        <h2>How Rankings Work</h2>

        <p>

            Only completed puzzles from active registered
            accounts qualify for the leaderboard.

            Abandoned and unfinished attempts are excluded.

        </p>

        <div class="leaderboard-rules-grid">

            <div class="leaderboard-rule">

                <h3>Highest Score</h3>

                <p>

                    Players with higher scores rank first.
                    Equal scores are resolved using
                    completion time and move count.

                </p>

            </div>

            <div class="leaderboard-rule">

                <h3>Fastest Time</h3>

                <p>

                    Players who complete puzzles in less
                    time rank first. Equal times are
                    resolved using move count and score.

                </p>

            </div>

            <div class="leaderboard-rule">

                <h3>Fewest Moves</h3>

                <p>

                    Players who complete puzzles using
                    fewer moves rank first. Equal move
                    counts are resolved using time
                    and score.

                </p>

            </div>

        </div>

        <p>

            If all performance measurements are equal,
            completion date and session identifier
            determine the final ordering.

        </p>

        <p>

            Each player appears only once using their
            best qualifying attempt for the selected
            ranking method.

        </p>

        <p>

            Rankings use gameplay records validated
            and stored by the server.

            Guest gameplay does not qualify for
            the online leaderboard.

        </p>

        <p class="muted">

            The current scoring system is provisional.
            Scores and completion times are not normalized
            across different board sizes and difficulties.

        </p>

    </section>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>