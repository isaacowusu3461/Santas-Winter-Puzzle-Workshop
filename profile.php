<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/player.php';
require_once __DIR__ . '/includes/player-statistics.php';
require_once __DIR__ . '/includes/rewards.php';
require_once __DIR__ . '/includes/story.php';

requireLogin();

header('Cache-Control: no-store');

$pageTitle = 'Player Profile';

$userId = currentUserId();

try {

    $user = Auth::getUser($userId);

    $preferences = Player::getPreferences(
        $userId
    );

} catch (Throwable $error) {

    error_log('Workshop profile could not be loaded.');

    http_response_code(503);

    exit('Your profile is temporarily unavailable.');
}

if ($user === null || $preferences === null) {

    $_SESSION = [];

    session_regenerate_id(true);

    setFlashMessage(
        'error',
        'Your account is unavailable. Please log in again.'
    );

    redirectTo('login.php');
}

// Load the player's detailed gameplay statistics.
$statistics = null;
$statisticsError = null;

try {

    $statistics = PlayerStatistics::getReport(
        $userId,
        10
    );

} catch (Throwable $error) {

    error_log(
        'Player statistics could not be loaded: ' .
        $error->getMessage()
    );

    $statisticsError =
        'Your gameplay statistics are temporarily unavailable. '
        . 'Please try again later.';
}

// Load the player's achievement collection separately.
$achievementSummary = null;

try {

    $achievementSummary = Rewards::getSummary($userId);

} catch (Throwable $error) {

    error_log('Profile achievements could not be loaded.');
}

$storyProgress = null;

try {

    $storyProgress = Story::getProgress(
        currentUserId()
    );

} catch (Throwable $exception) {

    error_log(
        'Profile story: ' .
        $exception->getMessage()
    );
}

$themeNames = [
    'workshop' => "Santa's Workshop",
    'village' => 'Christmas Village',
    'winter' => 'Winter Wonderland'
];

$visualModeNames = [
    'numbers' => 'Numbers',
    'image' => 'Image',
    'combined' => 'Image and Numbers'
];

// Format missing performance records without
// displaying misleading zero values.
function formatProfileStatistic(
    int|float|null $value,
    int $decimals = 0
): string {

    if ($value === null) {

        return '--';
    }

    return number_format(
        $value,
        $decimals
    );
}

require_once __DIR__ . '/includes/header.php';

?>

<section class="hero">

    <p class="eyebrow">Workshop Player Profile</p>

    <h1>
        Welcome, <?= escapeHtml($user['display_name']) ?>!
    </h1>

    <p>
        Manage your account, personalize your workshop
        and follow your Christmas adventure.
    </p>

</section>

<div class="profile-layout">

    <section class="panel">

        <h2>Account Information</h2>

        <div class="profile-avatar" aria-hidden="true">

            <?= escapeHtml(
                strtoupper(
                    substr($user['username'], 0, 1)
                )
            ) ?>

        </div>

        <dl class="profile-details">

            <dt>Display Name</dt>

            <dd>
                <?= escapeHtml($user['display_name']) ?>
            </dd>

            <dt>Username</dt>

            <dd>
                <?= escapeHtml($user['username']) ?>
            </dd>

            <dt>Email Address</dt>

            <dd>
                <?= escapeHtml($user['email']) ?>
            </dd>

            <dt>Member Since</dt>

            <dd>
                <?= escapeHtml(
                    date(
                        'F j, Y',
                        strtotime($user['created_at'])
                    )
                ) ?>
            </dd>

            <dt>Biography</dt>

            <dd class="profile-bio">

                <?= trim($user['bio'] ?? '') !== ''
                    ? escapeHtml($user['bio'])
                    : 'No biography added yet.' ?>

            </dd>

        </dl>

        <div class="settings-actions">

            <a
                href="edit-profile.php"
                class="button"
            >
                Edit Profile
            </a>

            <a
                href="index.php"
                class="button secondary"
            >
                Play a Puzzle
            </a>

        </div>

    </section>

    <section class="panel">

        <h2>Player Progress</h2>

        <div class="progress-item">

            <span>Player Level</span>

            <strong>
                <?= number_format(
                    (int) $user['player_level']
                ) ?>
            </strong>

        </div>

        <div class="progress-item">

            <span>Experience Points</span>

            <strong>
                <?= number_format(
                    (int) $user['experience_points']
                ) ?>
            </strong>

        </div>

        <div class="progress-item">

            <span>Gift Balance</span>

            <strong>
                <?= number_format(
                    (int) $user['gifts_balance']
                ) ?>
            </strong>

        </div>

        <div class="progress-item">

            <span>Magic Resources</span>

            <strong>
                <?= number_format(
                    (int) $user['magic_balance']
                ) ?>
            </strong>

        </div>

        <?php if ($achievementSummary !== null): ?>

            <div class="achievement-progress">

                <label for="profile-level-progress">
                    Progress Toward Next Level
                </label>

                <progress
                    id="profile-level-progress"
                    max="100"
                    value="<?= (float)
                        $achievementSummary['level_progress']
                            ['progress_percentage'] ?>"
                ></progress>

                <p class="muted">

                    <?= $achievementSummary['level_progress']
                        ['experience_for_next_level'] ?>

                    more XP required for the next level.

                </p>

            </div>

        <?php endif; ?>

        <a href="achievements.php" class="button full-width">
            View Rewards and Achievements
        </a>

    </section>

    <section class="panel">

        <h2>Player Preferences</h2>

        <dl class="profile-details">

            <dt>Festive Theme</dt>

            <dd>
                <?= escapeHtml(
                    $themeNames[$preferences['theme']]
                    ?? 'Workshop'
                ) ?>
            </dd>

            <dt>Visual Mode</dt>

            <dd>
                <?= escapeHtml(
                    ucfirst($preferences['visual_mode'])
                ) ?>
            </dd>

            <dt>Display Mode</dt>

            <dd>
                <?= escapeHtml(
                    ucfirst($preferences['display_mode'])
                ) ?>
            </dd>

            <dt>Preferred Board Size</dt>

            <dd>
                <?= $preferences['preferred_board_size'] ?>
                ×
                <?= $preferences['preferred_board_size'] ?>
            </dd>

            <dt>Background Music Preference</dt>

            <dd>
                <?= $preferences['music_enabled']
                    ? 'Enabled' : 'Disabled' ?>
            </dd>

            <dt>Sound Effects</dt>

            <dd>
                <?= $preferences['sound_enabled']
                    ? 'Enabled' : 'Disabled' ?>
            </dd>

            <dt>Audio Volume</dt>

            <dd>
                <?= $preferences['volume'] ?>%
            </dd>

            <dt>Reduced Motion</dt>

            <dd>
                <?= $preferences['reduced_motion']
                    ? 'Enabled' : 'Disabled' ?>
            </dd>

        </dl>

        <a
            href="preferences.php"
            class="button full-width"
        >
            Edit Preferences
        </a>

    </section>

    <section class="panel">

        <h2>Christmas Story</h2>

        <h3>Chapter 1: The Missing Gifts</h3>

        <p>
            Santa needs your help recovering the gifts
            scattered across his workshop.
        </p>

        <p class="muted">
            Story progression will be unlocked
            as the workshop expands.
        </p>

    </section>

    <section class="panel">

        <h2>Achievements</h2>

        <?php if ($achievementSummary === null): ?>

            <p class="muted">
                Achievement information is temporarily unavailable.
            </p>

        <?php else: ?>

            <p>

                <strong>

                    <?= $achievementSummary['achievement_count'] ?>

                    /

                    <?= $achievementSummary['available_achievements'] ?>

                </strong>

                achievements unlocked.

            </p>

            <?php if (
                empty($achievementSummary['unlocked_achievements'])
            ): ?>

                <p class="muted">
                    Complete puzzles to earn your first achievement.
                </p>

            <?php else: ?>

                <ul class="achievement-showcase-list">

                    <?php foreach (
                        $achievementSummary['unlocked_achievements']
                        as $achievement
                    ): ?>

                        <li>

                            <strong>

                                <?= escapeHtml(
                                    $achievement['title']
                                ) ?>

                            </strong>

                            <br>

                            <span class="muted">

                                <?= $achievement['gift_reward'] ?>
                                gifts and
                                <?= $achievement['xp_reward'] ?> XP

                            </span>

                        </li>

                    <?php endforeach; ?>

                </ul>

            <?php endif; ?>

        <?php endif; ?>

        <a href="achievements.php" class="button full-width">
            View Achievement Collection
        </a>

    </section>

    <section class="panel">

        <h2>Friends and Challenges</h2>

        <p>
            Connect with other workshop players
            and solve Christmas puzzles together.
        </p>

        <p class="muted">
            Social features will be introduced
            in a later update.
        </p>

    </section>

</div>

<!-- Detailed gameplay statistics -->

<div class="player-statistics-layout">

    <section class="panel player-statistics-intro">

        <h2>Your Gameplay Statistics</h2>

        <p>
            Track your puzzle-solving performance,
            personal records, and progress across
            different difficulty levels and board sizes.
        </p>

        <p class="muted">
            These statistics are calculated from your
            authenticated gameplay records stored
            in the workshop database.
        </p>

        <div class="settings-actions">

            <a href="leaderboard.php" class="button">

                View Leaderboard

            </a>

            <a href="index.php" class="button secondary">

                Play a Puzzle

            </a>

        </div>

    </section>

    <?php if ($statistics === null): ?>

        <section class="panel statistics-empty"
                 role="alert">

            <h2>Statistics Unavailable</h2>

            <p>
                <?= escapeHtml($statisticsError ?? '') ?>
            </p>

            <a href="profile.php" class="button">

                Try Again

            </a>

        </section>

    <?php else: ?>

        <?php

        $overview = $statistics['overview'];

        $difficultyBreakdown =
            $statistics['difficulty_breakdown'];

        $boardSizeBreakdown =
            $statistics['board_size_breakdown'];

        $recentGames = $statistics['recent_games'];

        $completionRate =
            (float) $overview['completion_rate'];

        $moveAccuracy =
            (float) $overview['move_accuracy'];

        $hasMoveAttempts =
            $overview['total_moves'] +
            $overview['total_invalid_moves'] > 0;

        ?>

        <!-- Overall gameplay statistics -->

        <section class="panel">

            <h2>Gameplay Overview</h2>

            <p class="muted">

                Completed and abandoned attempts
                are included in your overall activity.

                Currently active puzzles are excluded.

            </p>

            <?php

            $overviewItems = [
                [
                    'id' => 'profile-games-played',
                    'label' => 'Games Played',
                    'value' => number_format(
                        $overview['games_played']
                    )
                ],
                [
                    'id' => 'profile-games-completed',
                    'label' => 'Games Completed',
                    'value' => number_format(
                        $overview['games_completed']
                    )
                ],
                [
                    'id' => 'profile-games-abandoned',
                    'label' => 'Games Abandoned',
                    'value' => number_format(
                        $overview['games_abandoned']
                    )
                ],
                [
                    'id' => 'profile-completion-rate',
                    'label' => 'Completion Rate',
                    'value' => number_format(
                        $completionRate,
                        1
                    ) . '%'
                ],
                [
                    'id' => 'profile-move-accuracy',
                    'label' => 'Move Accuracy',
                    'value' => $hasMoveAttempts
                        ? number_format(
                            $moveAccuracy,
                            1
                        ) . '%'
                        : '--'
                ],
                [
                    'id' => 'profile-total-play-time',
                    'label' => 'Total Play Time',
                    'value' =>
                        $overview['formatted_total_play_time']
                ]
            ];

            ?>

            <div class="statistics-grid">

                <?php foreach ($overviewItems as $item): ?>

                    <div class="statistics-card">

                        <span>
                            <?= escapeHtml($item['label']) ?>
                        </span>

                        <strong id="<?= escapeHtml($item['id']) ?>">

                            <?= escapeHtml($item['value']) ?>

                        </strong>

                    </div>

                <?php endforeach; ?>

            </div>

            <div class="statistics-progress-grid">

                <div class="statistics-progress-item">

                    <div class="statistics-progress-heading">

                        <label for="profile-completion-progress">

                            Puzzle Completion Rate

                        </label>

                        <strong>

                            <?= number_format(
                                $completionRate,
                                1
                            ) ?>%

                        </strong>

                    </div>

                    <progress
                        id="profile-completion-progress"
                        max="100"
                        value="<?= $completionRate ?>"
                    >

                        <?= $completionRate ?>%

                    </progress>

                    <p class="muted">

                        <?= number_format(
                            $overview['games_completed']
                        ) ?>

                        of

                        <?= number_format(
                            $overview['games_played']
                        ) ?>

                        finished attempts completed.

                    </p>

                </div>

                <div class="statistics-progress-item">

                    <div class="statistics-progress-heading">

                        <label for="profile-accuracy-progress">

                            Move Accuracy

                        </label>

                        <strong>

                            <?= $hasMoveAttempts
                                ? number_format(
                                    $moveAccuracy,
                                    1
                                ) . '%'
                                : '--' ?>

                        </strong>

                    </div>

                    <progress
                        id="profile-accuracy-progress"
                        max="100"
                        value="<?= $moveAccuracy ?>"
                    >

                        <?= $moveAccuracy ?>%

                    </progress>

                    <p class="muted">

                        <?= number_format(
                            $overview['total_moves']
                        ) ?>

                        valid moves and

                        <?= number_format(
                            $overview['total_invalid_moves']
                        ) ?>

                        invalid moves.

                    </p>

                </div>

            </div>

            <?php if ($overview['games_played'] === 0): ?>

                <div class="statistics-notice">

                    <p>

                        You have no finished online puzzle
                        attempts yet. Start playing to
                        build your gameplay history.

                    </p>

                    <a href="index.php" class="button">

                        Start Playing

                    </a>

                </div>

            <?php endif; ?>

        </section>

        <!-- Personal performance records -->

        <section class="panel">

            <h2>Personal Records</h2>

            <p class="muted">

                Best and average performance records
                are calculated using completed puzzles only.

            </p>

            <?php

            $recordItems = [
                [
                    'id' => 'profile-best-time',
                    'label' => 'Best Completion Time',
                    'value' =>
                        $overview['formatted_best_time']
                ],
                [
                    'id' => 'profile-average-time',
                    'label' => 'Average Completion Time',
                    'value' =>
                        $overview['formatted_average_time']
                ],
                [
                    'id' => 'profile-best-score',
                    'label' => 'Best Score',
                    'value' => formatProfileStatistic(
                        $overview['best_score']
                    )
                ],
                [
                    'id' => 'profile-average-score',
                    'label' => 'Average Score',
                    'value' => formatProfileStatistic(
                        $overview['average_score'],
                        1
                    )
                ],
                [
                    'id' => 'profile-fewest-moves',
                    'label' => 'Fewest Moves',
                    'value' => formatProfileStatistic(
                        $overview['fewest_moves']
                    )
                ],
                [
                    'id' => 'profile-average-moves',
                    'label' => 'Average Moves',
                    'value' => formatProfileStatistic(
                        $overview['average_moves'],
                        1
                    )
                ]
            ];

            ?>

            <div class="statistics-grid">

                <?php foreach ($recordItems as $item): ?>

                    <div class="statistics-card">

                        <span>
                            <?= escapeHtml($item['label']) ?>
                        </span>

                        <strong id="<?= escapeHtml($item['id']) ?>">

                            <?= escapeHtml($item['value']) ?>

                        </strong>

                    </div>

                <?php endforeach; ?>

            </div>

            <?php if ($overview['games_completed'] === 0): ?>

                <p class="statistics-notice">

                    Complete your first puzzle to unlock
                    your personal performance records.

                </p>

            <?php endif; ?>

            <p class="muted statistics-note">

                Overall records combine different board sizes
                and difficulty levels. Use the performance
                breakdowns below for more specific comparisons.

            </p>

        </section>

        <!-- Assistance and resource usage -->

        <section class="panel">

            <h2>Assistance and Resource Usage</h2>

            <p class="muted">

                Total assistance and resource usage
                across completed and abandoned attempts.

            </p>

            <?php

            $assistanceItems = [
                [
                    'id' => 'profile-total-moves',
                    'label' => 'Valid Moves',
                    'value' => $overview['total_moves']
                ],
                [
                    'id' => 'profile-invalid-moves',
                    'label' => 'Invalid Moves',
                    'value' => $overview['total_invalid_moves']
                ],
                [
                    'id' => 'profile-total-hints',
                    'label' => 'Hints Used',
                    'value' => $overview['total_hints']
                ],
                [
                    'id' => 'profile-total-undos',
                    'label' => 'Undos Used',
                    'value' => $overview['total_undos']
                ],
                [
                    'id' => 'profile-total-magic',
                    'label' => 'Magic Resources Used',
                    'value' => $overview['total_magic_used']
                ]
            ];

            ?>

            <div class="statistics-grid">

                <?php foreach ($assistanceItems as $item): ?>

                    <div class="statistics-card">

                        <span>
                            <?= escapeHtml($item['label']) ?>
                        </span>

                        <strong id="<?= escapeHtml($item['id']) ?>">

                            <?= number_format($item['value']) ?>

                        </strong>

                    </div>

                <?php endforeach; ?>

            </div>

            <p class="muted statistics-note">

                Strategic magic resource usage will become
                available in a future workshop update.

            </p>

        </section>

        <!-- Performance by difficulty -->

        <section class="panel">

            <h2>Performance by Difficulty</h2>

            <p class="muted">

                Compare your progress across the four
                adaptive difficulty levels.

            </p>

            <div class="statistics-difficulty-grid">

                <?php foreach (
                    $difficultyBreakdown as $difficulty => $data
                ): ?>

                    <article class="statistics-difficulty-card">

                        <div class="statistics-category-heading">

                            <h3>

                                <?= escapeHtml(
                                    ucfirst($difficulty)
                                ) ?>

                            </h3>

                            <span class="statistics-category-label">

                                <?= number_format(
                                    $data['games_completed']
                                ) ?>

                                completed

                            </span>

                        </div>

                        <div class="statistics-progress-heading">

                            <label for="difficulty-progress-<?= escapeHtml(
                                $difficulty
                            ) ?>">

                                Completion Rate

                            </label>

                            <strong>

                                <?= number_format(
                                    $data['completion_rate'],
                                    1
                                ) ?>%

                            </strong>

                        </div>

                        <progress
                            id="difficulty-progress-<?= escapeHtml(
                                $difficulty
                            ) ?>"
                            max="100"
                            value="<?= (float) $data['completion_rate'] ?>"
                        >

                            <?= (float) $data['completion_rate'] ?>%

                        </progress>

                        <dl class="statistics-category-details">

                            <dt>Games Played</dt>

                            <dd>

                                <?= number_format(
                                    $data['games_played']
                                ) ?>

                            </dd>

                            <dt>Completed</dt>

                            <dd>

                                <?= number_format(
                                    $data['games_completed']
                                ) ?>

                            </dd>

                            <dt>Abandoned</dt>

                            <dd>

                                <?= number_format(
                                    $data['games_abandoned']
                                ) ?>

                            </dd>

                            <dt>Best Time</dt>

                            <dd>

                                <?= escapeHtml(
                                    $data['formatted_best_time']
                                ) ?>

                            </dd>

                            <dt>Average Time</dt>

                            <dd>

                                <?= escapeHtml(
                                    $data['formatted_average_time']
                                ) ?>

                            </dd>

                            <dt>Best Score</dt>

                            <dd>

                                <?= formatProfileStatistic(
                                    $data['best_score']
                                ) ?>

                            </dd>

                            <dt>Average Score</dt>

                            <dd>

                                <?= formatProfileStatistic(
                                    $data['average_score'],
                                    1
                                ) ?>

                            </dd>

                            <dt>Fewest Moves</dt>

                            <dd>

                                <?= formatProfileStatistic(
                                    $data['fewest_moves']
                                ) ?>

                            </dd>

                            <dt>Average Moves</dt>

                            <dd>

                                <?= formatProfileStatistic(
                                    $data['average_moves'],
                                    1
                                ) ?>

                            </dd>

                        </dl>

                        <?php if ($data['games_played'] === 0): ?>

                            <p class="muted">

                                No finished attempts at
                                this difficulty yet.

                            </p>

                        <?php endif; ?>

                        <a
                            href="leaderboard.php?board_size=all&amp;difficulty=<?= escapeHtml(
                                $difficulty
                            ) ?>&amp;ranking=score"
                            class="statistics-category-link"
                        >

                            View <?= escapeHtml(
                                ucfirst($difficulty)
                            ) ?> Rankings

                        </a>

                    </article>

                <?php endforeach; ?>

            </div>

        </section>

        <!-- Performance by board size -->

        <section class="panel">

            <h2>Performance by Board Size</h2>

            <p class="muted">

                Track your personal records across all
                five supported puzzle sizes.

            </p>

            <div
                class="statistics-table-wrapper"
                role="region"
                aria-label="Scrollable board size statistics"
                tabindex="0"
            >

                <table
                    class="statistics-table"
                    id="profile-board-statistics"
                >

                    <caption>

                        Performance records grouped
                        by puzzle board size.

                    </caption>

                    <thead>

                        <tr>

                            <th scope="col">Board</th>

                            <th scope="col">Played</th>

                            <th scope="col">Completed</th>

                            <th scope="col">Abandoned</th>

                            <th scope="col">Completion</th>

                            <th scope="col">Best Time</th>

                            <th scope="col">Avg. Time</th>

                            <th scope="col">Best Score</th>

                            <th scope="col">Avg. Score</th>

                            <th scope="col">Fewest Moves</th>

                            <th scope="col">Avg. Moves</th>

                        </tr>

                    </thead>

                    <tbody>

                        <?php foreach (
                            $boardSizeBreakdown as $size => $data
                        ): ?>

                            <tr>

                                <th scope="row">

                                    <?= (int) $size ?>

                                    ×

                                    <?= (int) $size ?>

                                </th>

                                <td>

                                    <?= number_format(
                                        $data['games_played']
                                    ) ?>

                                </td>

                                <td>

                                    <?= number_format(
                                        $data['games_completed']
                                    ) ?>

                                </td>

                                <td>

                                    <?= number_format(
                                        $data['games_abandoned']
                                    ) ?>

                                </td>

                                <td>

                                    <?= number_format(
                                        $data['completion_rate'],
                                        1
                                    ) ?>%

                                </td>

                                <td>

                                    <?= escapeHtml(
                                        $data['formatted_best_time']
                                    ) ?>

                                </td>

                                <td>

                                    <?= escapeHtml(
                                        $data['formatted_average_time']
                                    ) ?>

                                </td>

                                <td>

                                    <?= formatProfileStatistic(
                                        $data['best_score']
                                    ) ?>

                                </td>

                                <td>

                                    <?= formatProfileStatistic(
                                        $data['average_score'],
                                        1
                                    ) ?>

                                </td>

                                <td>

                                    <?= formatProfileStatistic(
                                        $data['fewest_moves']
                                    ) ?>

                                </td>

                                <td>

                                    <?= formatProfileStatistic(
                                        $data['average_moves'],
                                        1
                                    ) ?>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

            <p class="muted statistics-note">

                Scroll horizontally on smaller screens
                to view all performance measurements.

            </p>

        </section>

        <!-- Recent completed gameplay history -->

        <section class="panel">

            <h2>Recent Completed Puzzles</h2>

            <p class="muted">

                Your ten most recent completed puzzles,
                ordered from newest to oldest.

            </p>

            <?php if (empty($recentGames)): ?>

                <div class="statistics-empty">

                    <h3>No Completed Puzzles Yet</h3>

                    <p>

                        Complete a puzzle while logged in
                        to see your gameplay history here.

                    </p>

                    <a href="index.php" class="button">

                        Play Your First Puzzle

                    </a>

                </div>

            <?php else: ?>

                <div
                    class="statistics-history"
                    id="profile-recent-games"
                >

                    <?php foreach ($recentGames as $game): ?>

                        <article class="statistics-history-card">

                            <div class="statistics-history-heading">

                                <div>

                                    <h3>

                                        <?= (int) $game['board_size'] ?>

                                        ×

                                        <?= (int) $game['board_size'] ?>

                                        Puzzle

                                    </h3>

                                    <p class="muted">

                                        <?= escapeHtml(
                                            $themeNames[$game['theme']]
                                            ?? ucfirst($game['theme'])
                                        ) ?>

                                        &middot;

                                        <?= escapeHtml(
                                            ucfirst($game['difficulty'])
                                        ) ?>

                                    </p>

                                </div>

                                <div class="statistics-history-score">

                                    <span>Score</span>

                                    <strong>

                                        <?= number_format(
                                            $game['score']
                                        ) ?>

                                    </strong>

                                </div>

                            </div>

                            <dl class="statistics-history-details">

                                <div>

                                    <dt>Completion Time</dt>

                                    <dd>

                                        <?= escapeHtml(
                                            $game['formatted_time']
                                        ) ?>

                                    </dd>

                                </div>

                                <div>

                                    <dt>Moves</dt>

                                    <dd>

                                        <?= number_format(
                                            $game['moves']
                                        ) ?>

                                    </dd>

                                </div>

                                <div>

                                    <dt>Invalid Moves</dt>

                                    <dd>

                                        <?= number_format(
                                            $game['invalid_moves']
                                        ) ?>

                                    </dd>

                                </div>

                                <div>

                                    <dt>Move Accuracy</dt>

                                    <dd>

                                        <?= number_format(
                                            $game['move_accuracy'],
                                            1
                                        ) ?>%

                                    </dd>

                                </div>

                                <div>

                                    <dt>Hints Used</dt>

                                    <dd>

                                        <?= number_format(
                                            $game['hints_used']
                                        ) ?>

                                    </dd>

                                </div>

                                <div>

                                    <dt>Undos Used</dt>

                                    <dd>

                                        <?= number_format(
                                            $game['undos_used']
                                        ) ?>

                                    </dd>

                                </div>

                                <div>

                                    <dt>Magic Used</dt>

                                    <dd>

                                        <?= number_format(
                                            $game['magic_used']
                                        ) ?>

                                    </dd>

                                </div>

                                <div>

                                    <dt>Visual Mode</dt>

                                    <dd>

                                        <?= escapeHtml(
                                            $visualModeNames[
                                                $game['visual_mode']
                                            ] ?? ucfirst(
                                                $game['visual_mode']
                                            )
                                        ) ?>

                                    </dd>

                                </div>

                            </dl>

                            <?php if (
                                trim(
                                    $game['difficulty_reason'] ?? ''
                                ) !== ''
                            ): ?>

                                <details class="statistics-adaptive-details">

                                    <summary>

                                        Adaptive Difficulty Explanation

                                    </summary>

                                    <p>

                                        <?= escapeHtml(
                                            $game['difficulty_reason']
                                        ) ?>

                                    </p>

                                </details>

                            <?php endif; ?>

                            <div class="statistics-history-footer">

                                <span class="muted">

                                    Completed:

                                    <time datetime="<?= escapeHtml(
                                        str_replace(
                                            ' ',
                                            'T',
                                            $game['completed_at']
                                        ) . 'Z'
                                    ) ?>">

                                        <?= escapeHtml(
                                            $game['completed_at']
                                        ) ?>

                                        UTC

                                    </time>

                                </span>

                                <a
                                    class="statistics-category-link"
                                    href="leaderboard.php?board_size=<?= (int) $game['board_size'] ?>&amp;difficulty=<?= escapeHtml(
                                        $game['difficulty']
                                    ) ?>&amp;ranking=score"
                                >

                                    Compare Ranking

                                </a>

                            </div>

                        </article>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

        </section>

        <!-- Explain how gameplay statistics are calculated -->

        <section class="panel">

            <h2>Understanding Your Statistics</h2>

            <div class="statistics-explanation-grid">

                <article>

                    <h3>Completion Rate</h3>

                    <p>

                        The number of completed puzzles
                        divided by the total number of
                        completed and abandoned attempts,
                        multiplied by 100.

                    </p>

                </article>

                <article>

                    <h3>Move Accuracy</h3>

                    <p>

                        The number of valid moves divided
                        by the total number of valid and
                        invalid moves, multiplied by 100.

                    </p>

                </article>

                <article>

                    <h3>Personal Records</h3>

                    <p>

                        Best times, scores, move counts,
                        and performance averages use
                        successfully completed puzzles only.

                    </p>

                </article>

                <article>

                    <h3>Adaptive Difficulty</h3>

                    <p>

                        The workshop analyzes your three
                        most recent completed puzzles
                        to personalize future difficulty.

                        Abandoned attempts are excluded
                        from adaptive difficulty analysis.

                    </p>

                </article>

            </div>

            <p class="muted">

                Guest gameplay is stored locally and does
                not contribute to your online profile.

                Active attempts are excluded until they
                are completed or recorded as abandoned.

            </p>

        </section>

    <?php endif; ?>

</div>

<section class="panel">

    <h2>Christmas Adventure Progress</h2>

    <?php if ($storyProgress !== null): ?>

        <p>

            Chapters completed:

            <?= $storyProgress['completed_chapters'] ?>

            /

            <?= $storyProgress['required_chapters'] ?>

        </p>

        <p>

            Story gifts earned:

            <?= $storyProgress['story_gifts_earned'] ?>

        </p>

        <label for="profile-story-progress">

            Adventure progress:

            <?= $storyProgress['story_progress'] ?>%

        </label>

        <progress
            id="profile-story-progress"
            class="story-progress"
            value="<?= $storyProgress['story_progress'] ?>"
            max="100"
        ></progress>

        <?php if ($storyProgress['finished']): ?>

            <p>Christmas adventure completed!</p>

        <?php endif; ?>

    <?php else: ?>

        <p>Story progress is temporarily unavailable.</p>

    <?php endif; ?>

    <a href="story.php" class="button">
        View Christmas Adventure
    </a>

</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>