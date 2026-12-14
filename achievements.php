<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/rewards.php';

requireLogin();

header('Cache-Control: no-store');

$pageTitle = 'Achievements';

$userId = currentUserId();

$summary = null;
$history = [];
$comparison = null;
$comparisonError = null;
$pageError = null;
$user = null;

$requestedPlayer = $_GET['player'] ?? '';

try {

    $user = Auth::getUser($userId);

    if ($user === null) {

        $_SESSION = [];

        session_regenerate_id(true);

        redirectTo('login.php');
    }

    $summary = Rewards::getSummary($userId);

    $history = Rewards::getGiftHistory(
        $userId,
        50
    );

    if ($requestedPlayer !== '') {

        try {

            if (!is_string($requestedPlayer)) {

                throw new InvalidArgumentException(
                    'Invalid username.'
                );
            }

            $comparison = Rewards::comparePlayers(
                $userId,
                $requestedPlayer
            );

            if ($comparison === null) {

                $comparisonError =
                    'No active player was found with that username.';
            }

        } catch (InvalidArgumentException $error) {

            $comparisonError = $error->getMessage();
        }
    }

} catch (Throwable $error) {

    error_log(
        'Achievement dashboard error: ' .
        $error->getMessage()
    );

    $pageError =
        'Your achievement information is temporarily unavailable.';
}

// Calculate the visible progress for each achievement.
function achievementProgress(
    array $achievement,
    array $progress
): array {

    if ($achievement['unlocked']) {

        return [
            'percentage' => 100,
            'label' => 'Achievement unlocked'
        ];
    }

    $completed = $progress['completed_games'];

    $fastest = $progress['fastest_time_ms'];

    switch ($achievement['achievement_code']) {

        case 'first_puzzle':

            $current = min($completed, 1);
            $target = 1;
            $label = "$current of $target completed puzzles";
            break;

        case 'three_puzzles':

            $current = min($completed, 3);
            $target = 3;
            $label = "$current of $target completed puzzles";
            break;

        case 'ten_puzzles':

            $current = min($completed, 10);
            $target = 10;
            $label = "$current of $target completed puzzles";
            break;

        case 'speed_solver':

            $current = $fastest !== null &&
                $fastest < Achievements::SPEED_LIMIT_MS
                ? 1 : 0;

            $target = 1;

            $label = $fastest === null
                ? 'Complete a puzzle in under 60 seconds.'
                : 'Best time: ' .
                    number_format($fastest / 1000, 1) .
                    ' seconds. Target: under 60 seconds.';

            break;

        case 'no_assistance':

            $current = min(
                $progress['independent_games'],
                1
            );

            $target = 1;

            $label =
                "$current of $target independent solves";

            break;

        case 'large_board':

            $current =
                $progress['largest_board'] >= 8
                    ? 1 : 0;

            $target = 1;

            $label =
                'Complete an 8 × 8 or 10 × 10 puzzle.';

            break;

        case 'all_themes':

            $current =
                $progress['completed_theme_count'];

            $target = count(Achievements::THEMES);

            $label =
                "$current of $target themes completed";

            break;

        default:

            return [
                'percentage' => 0,
                'label' => 'Available when collaborative gameplay launches.'
            ];
    }

    return [
        'percentage' => min(
            100,
            round($current / $target * 100, 1)
        ),

        'label' => $label
    ];
}

require_once __DIR__ . '/includes/header.php';

?>

<section class="hero">

    <p class="eyebrow">Workshop Rewards</p>

    <h1>Gifts and Achievements</h1>

    <p>
        Celebrate your puzzle-solving milestones,
        earn Christmas gifts and advance your player level.
    </p>

</section>

<?php if ($pageError !== null): ?>

    <section class="panel" role="alert">

        <h2>Achievements Unavailable</h2>

        <p><?= escapeHtml($pageError) ?></p>

        <a href="achievements.php" class="button">
            Try Again
        </a>

    </section>

<?php else: ?>

    <div class="achievement-layout">

        <section class="panel">

            <h2>Your Workshop Progress</h2>

            <div class="achievement-summary-grid">

                <div class="achievement-summary-item">

                    <span>Player Level</span>

                    <strong>
                        <?= number_format(
                            $summary['player_level']
                        ) ?>
                    </strong>

                </div>

                <div class="achievement-summary-item">

                    <span>Total Experience</span>

                    <strong>
                        <?= number_format(
                            $summary['experience_points']
                        ) ?> XP
                    </strong>

                </div>

                <div class="achievement-summary-item">

                    <span>Gift Balance</span>

                    <strong>
                        <?= number_format(
                            $summary['gifts_balance']
                        ) ?>
                    </strong>

                </div>

                <div class="achievement-summary-item">

                    <span>Achievements Unlocked</span>

                    <strong>
                        <?= $summary['achievement_count'] ?>
                        /
                        <?= $summary['available_achievements'] ?>
                    </strong>

                </div>

            </div>

            <div class="achievement-progress">

                <label for="player-level-progress">
                    Progress Toward Your Next Level
                </label>

                <progress
                    id="player-level-progress"
                    max="100"
                    value="<?= (float)
                        $summary['level_progress']
                            ['progress_percentage'] ?>"
                ></progress>

                <p class="muted">

                    <?= number_format(
                        $summary['level_progress']
                            ['experience_for_next_level']
                    ) ?>

                    more XP required to reach the next level.

                </p>

            </div>

            <div class="achievement-progress">

                <label for="collection-progress">
                    Achievement Collection
                </label>

                <progress
                    id="collection-progress"
                    max="100"
                    value="<?= (float)
                        $summary['completion_percentage'] ?>"
                ></progress>

                <p>

                    <?= number_format(
                        $summary['completion_percentage'],
                        1
                    ) ?>%

                    of currently available achievements unlocked.

                </p>

            </div>

            <a href="index.php" class="button">
                Continue Playing
            </a>

        </section>

        <section class="panel">

            <h2>Achievement Collection</h2>

            <p class="muted">
                Achievement rewards are granted automatically
                after eligible authenticated puzzle completions.
                Each achievement can only be rewarded once.
            </p>

            <div class="achievement-card-grid">

                <?php foreach (
                    $summary['achievements'] as $achievement
                ): ?>

                    <?php

                    $progress = achievementProgress(
                        $achievement,
                        $summary['progress']
                    );

                    $code = $achievement['achievement_code'];

                    $status = $achievement['unlocked']
                        ? 'unlocked'
                        : (
                            $achievement['available']
                                ? 'locked'
                                : 'upcoming'
                        );

                    ?>

                    <article class="achievement-card <?= $status ?>">

                        <div class="achievement-card-heading">

                            <h3>
                                <?= escapeHtml(
                                    $achievement['title']
                                ) ?>
                            </h3>

                            <span class="achievement-status">

                                <?= escapeHtml(
                                    ucfirst($status)
                                ) ?>

                            </span>

                        </div>

                        <p>

                            <?= escapeHtml(
                                $achievement['description']
                            ) ?>

                        </p>

                        <div class="achievement-reward-values">

                            <span>
                                <?= $achievement['gift_reward'] ?>
                                gifts
                            </span>

                            <span>
                                <?= $achievement['xp_reward'] ?>
                                XP
                            </span>

                        </div>

                        <label
                            for="achievement-<?= escapeHtml($code) ?>"
                            class="muted"
                        >

                            <?= escapeHtml($progress['label']) ?>

                        </label>

                        <progress
                            id="achievement-<?= escapeHtml($code) ?>"
                            max="100"
                            value="<?= (float)
                                $progress['percentage'] ?>"
                        ></progress>

                        <?php if ($achievement['unlocked']): ?>

                            <p class="muted">

                                Unlocked:

                                <?= escapeHtml(
                                    $achievement['unlocked_at']
                                ) ?>

                                UTC

                            </p>

                        <?php endif; ?>

                    </article>

                <?php endforeach; ?>

            </div>

        </section>

        <section class="panel">

            <h2>Share Your Achievements</h2>

            <p>
                Share your achievement collection with
                another registered workshop player.
            </p>

            <p class="muted">
                Other registered players can view your username,
                display name, level and unlocked achievements.
                Your email, private balances and transaction
                history are not included.
            </p>

            <div class="form-group">

                <label for="achievement-share-link">
                    Your Achievement Showcase Link
                </label>

                <input
                    id="achievement-share-link"
                    type="text"
                    readonly
                    value="achievements.php?player=<?= escapeHtml(
                        rawurlencode($user['username'])
                    ) ?>"
                >

            </div>

            <button
                id="copy-achievement-link"
                type="button"
                class="button"
            >
                Copy Showcase Link
            </button>

            <p
                id="achievement-share-status"
                role="status"
                aria-live="polite"
            ></p>

        </section>

        <section class="panel">

            <h2>Compare Achievements</h2>

            <p>
                Enter another player's username to compare
                your workshop progress and achievements.
            </p>

            <form method="GET" action="achievements.php">

                <div class="form-group">

                    <label for="comparison-username">
                        Player Username
                    </label>

                    <input
                        id="comparison-username"
                        name="player"
                        type="text"
                        minlength="3"
                        maxlength="30"
                        pattern="[A-Za-z0-9_]{3,30}"
                        required
                        value="<?= escapeHtml(
                            is_string($requestedPlayer)
                                ? $requestedPlayer : ''
                        ) ?>"
                    >

                </div>

                <button type="submit" class="button">
                    Compare Players
                </button>

            </form>

            <?php if ($comparisonError !== null): ?>

                <p class="achievement-error" role="alert">

                    <?= escapeHtml($comparisonError) ?>

                </p>

            <?php endif; ?>

            <?php if ($comparison !== null): ?>

                <?php

                $other = $comparison['other_player'];

                $yourCodes = array_column(
                    $summary['unlocked_achievements'],
                    'achievement_code'
                );

                $otherCodes = array_column(
                    $other['achievements'],
                    'achievement_code'
                );

                ?>

                <h3 class="achievement-comparison-heading">

                    You and

                    <?= escapeHtml($other['display_name']) ?>

                    (@<?= escapeHtml($other['username']) ?>)

                </h3>

                <div class="achievement-table-wrapper">

                    <table>

                        <caption>Player Progress Comparison</caption>

                        <thead>

                            <tr>
                                <th scope="col">Measurement</th>
                                <th scope="col">You</th>
                                <th scope="col">
                                    <?= escapeHtml(
                                        $other['display_name']
                                    ) ?>
                                </th>
                            </tr>

                        </thead>

                        <tbody>

                            <tr>

                                <th scope="row">Player Level</th>

                                <td>
                                    <?= $comparison['your_player_level'] ?>
                                </td>

                                <td>
                                    <?= $other['player_level'] ?>
                                </td>

                            </tr>

                            <tr>

                                <th scope="row">Achievements</th>

                                <td>
                                    <?= $comparison['your_achievement_count'] ?>
                                </td>

                                <td>
                                    <?= $other['achievement_count'] ?>
                                </td>

                            </tr>

                            <?php foreach (
                                $summary['achievements'] as $achievement
                            ): ?>

                                <?php

                                $code =
                                    $achievement['achievement_code'];

                                ?>

                                <tr>

                                    <th scope="row">

                                        <?= escapeHtml(
                                            $achievement['title']
                                        ) ?>

                                    </th>

                                    <td>

                                        <?= in_array(
                                            $code,
                                            $yourCodes,
                                            true
                                        ) ? 'Unlocked' : 'Locked' ?>

                                    </td>

                                    <td>

                                        <?= in_array(
                                            $code,
                                            $otherCodes,
                                            true
                                        ) ? 'Unlocked' : 'Locked' ?>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

                <p>

                    Shared achievements:

                    <strong>

                        <?= count(
                            $comparison['shared_achievements']
                        ) ?>

                    </strong>

                </p>

            <?php endif; ?>

        </section>

        <section class="panel">

            <h2>Gift Transaction History</h2>

            <p class="muted">
                Your 50 most recent gift transactions.
                All transaction dates are displayed in UTC.
            </p>

            <?php if (empty($history)): ?>

                <p>
                    You have not received any gifts yet.
                    Complete puzzles to unlock your first rewards.
                </p>

            <?php else: ?>

                <div class="achievement-table-wrapper">

                    <table>

                        <caption>Your Gift Transactions</caption>

                        <thead>

                            <tr>
                                <th scope="col">Reward</th>
                                <th scope="col">Amount</th>
                                <th scope="col">Date</th>
                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach ($history as $transaction): ?>

                                <tr>

                                    <td>

                                        <?= escapeHtml(
                                            $transaction['reason']
                                        ) ?>

                                    </td>

                                    <td>

                                        <?= $transaction['amount'] > 0
                                            ? '+' : '' ?>

                                        <?= number_format(
                                            $transaction['amount']
                                        ) ?>

                                    </td>

                                    <td>

                                        <?= escapeHtml(
                                            $transaction['created_at']
                                        ) ?>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php endif; ?>

        </section>

    </div>

<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>