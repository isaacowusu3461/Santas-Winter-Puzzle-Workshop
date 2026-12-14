<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/social.php';
require_once __DIR__ . '/includes/challenges.php';

requireLogin();

header('Cache-Control: no-store');

$pageTitle = 'Puzzle Challenges';

$userId = currentUserId();

$error = null;

function challengeInteger(string $name): int
{
    $value = filter_var(
        $_POST[$name] ?? null,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    if ($value === false) {
        throw new InvalidArgumentException(
            'Invalid ' . $name . '.'
        );
    }

    return $value;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {

        if (!verifyCsrfToken(
            $_POST['csrf_token'] ?? null
        )) {
            http_response_code(403);

            throw new DomainException(
                'Invalid security token.'
            );
        }

        $action = $_POST['action'] ?? '';

        switch ($action) {

            case 'create':

                $theme = $_POST['theme'] ?? '';

                $difficulty = $_POST['difficulty'] ?? '';

                if (
                    !is_string($theme) ||
                    !is_string($difficulty)
                ) {
                    throw new InvalidArgumentException(
                        'Invalid challenge configuration.'
                    );
                }

                Challenges::create(
                    $userId,
                    challengeInteger('player_id'),
                    challengeInteger('board_size'),
                    $theme,
                    $difficulty
                );

                $message = 'Puzzle challenge sent.';

                break;

            case 'accept':
            case 'decline':

                Challenges::respond(
                    $userId,
                    challengeInteger('challenge_id'),
                    $action === 'accept'
                        ? 'accepted'
                        : 'declined'
                );

                $message = $action === 'accept'
                    ? 'Challenge accepted.'
                    : 'Challenge declined.';

                break;

            default:

                throw new InvalidArgumentException(
                    'Unsupported challenge action.'
                );
        }

        setFlashMessage('success', $message);

        redirectTo('challenges.php');

    } catch (
        InvalidArgumentException |
        DomainException $exception
    ) {

        if (http_response_code() !== 403) {
            http_response_code(400);
        }

        $error = $exception->getMessage();

    } catch (Throwable $exception) {

        error_log(
            'Challenge action: ' .
            $exception->getMessage()
        );

        http_response_code(503);

        $error = 'Challenge services are temporarily unavailable.';
    }
}

$friends = [];
$challenges = [];

$selectedFriend = filter_var(
    $_GET['friend'] ?? null,
    FILTER_VALIDATE_INT
);

try {

    $friends = Social::getConnections(
        $userId
    )['friends'];

    $challenges = Challenges::getHistory(
        $userId
    );

} catch (Throwable $exception) {

    error_log(
        'Challenge dashboard: ' .
        $exception->getMessage()
    );

    $error = 'Could not load puzzle challenges.';
}

require_once __DIR__ . '/includes/header.php';

?>

<section class="hero">

    <p class="eyebrow">Christmas Competition</p>

    <h1>Puzzle Challenges</h1>

    <p>
        Compete against friends using identical puzzles
        and compare your server-verified scores.
    </p>

    <a href="social.php" class="button">
        Manage Friends
    </a>

</section>

<?php if ($error !== null): ?>

    <div class="social-message" role="alert">
        <?= escapeHtml($error) ?>
    </div>

<?php endif; ?>

<section class="panel social-panel">

    <h2>Create a Challenge</h2>

    <?php if (empty($friends)): ?>

        <p>Add a friend before creating a challenge.</p>

        <a href="social.php" class="button">
            Find Friends
        </a>

    <?php else: ?>

        <form
            method="post"
            action="challenges.php"
            class="challenge-form"
        >

            <input
                type="hidden"
                name="csrf_token"
                value="<?= escapeHtml(csrfToken()) ?>"
            >

            <div>

                <label for="player-id">Opponent</label>

                <select
                    id="player-id"
                    name="player_id"
                    required
                >

                    <?php foreach ($friends as $friend): ?>

                        <option
                            value="<?= $friend['player_id'] ?>"
                            <?= $selectedFriend ===
                                $friend['player_id']
                                ? 'selected' : '' ?>
                        >
                            <?= escapeHtml(
                                $friend['display_name']
                            ) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div>

                <label for="challenge-size">
                    Board Size
                </label>

                <select
                    id="challenge-size"
                    name="board_size"
                >

                    <?php foreach (
                        Challenges::BOARD_SIZES as $size
                    ): ?>

                        <option
                            value="<?= $size ?>"
                            <?= $size === 4
                                ? 'selected' : '' ?>
                        >
                            <?= $size ?> x <?= $size ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div>

                <label for="challenge-theme">
                    Puzzle Theme
                </label>

                <select
                    id="challenge-theme"
                    name="theme"
                >

                    <?php foreach (
                        Challenges::THEMES as $theme
                    ): ?>

                        <option
                            value="<?= escapeHtml($theme) ?>"
                        >
                            <?= escapeHtml(ucfirst($theme)) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div>

                <label for="challenge-difficulty">
                    Difficulty
                </label>

                <select
                    id="challenge-difficulty"
                    name="difficulty"
                >

                    <?php foreach (
                        Challenges::DIFFICULTIES as $difficulty
                    ): ?>

                        <option
                            value="<?= escapeHtml($difficulty) ?>"
                            <?= $difficulty === 'normal'
                                ? 'selected' : '' ?>
                        >
                            <?= escapeHtml(
                                ucfirst($difficulty)
                            ) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <button
                type="submit"
                name="action"
                value="create"
                class="button"
            >
                Send Challenge
            </button>

        </form>

    <?php endif; ?>

    <p class="social-note">
        Both players receive the same starting puzzle.
        Challenges expire after seven days.
        Magic assistance is disabled during competition.
    </p>

</section>

<section class="panel social-panel">

    <h2>My Challenges</h2>

    <?php if (empty($challenges)): ?>

        <p>You have no puzzle challenges yet.</p>

    <?php endif; ?>

    <div class="social-grid">

        <?php foreach ($challenges as $challenge): ?>

            <?php

            $isCreator =
                (int) $challenge['creator_id'] === $userId;

            $opponent = $isCreator
                ? $challenge['receiver_name']
                : $challenge['creator_name'];

            $yourFinished = (bool) (
                $isCreator
                    ? $challenge['creator_finished']
                    : $challenge['receiver_finished']
            );

            $opponentFinished = (bool) (
                $isCreator
                    ? $challenge['receiver_finished']
                    : $challenge['creator_finished']
            );

            $yourScore = (int) (
                $isCreator
                    ? $challenge['creator_score']
                    : $challenge['receiver_score']
            );

            $opponentScore = (int) (
                $isCreator
                    ? $challenge['receiver_score']
                    : $challenge['creator_score']
            );

            ?>

            <article class="social-card">

                <h3>
                    Challenge #<?= (int) $challenge['id'] ?>
                </h3>

                <p>
                    Opponent:
                    @<?= escapeHtml($opponent) ?>
                </p>

                <p>
                    Status:
                    <?= escapeHtml(
                        ucfirst($challenge['status'])
                    ) ?>
                </p>

                <p>
                    <?= (int) $challenge['board_size'] ?>
                    x
                    <?= (int) $challenge['board_size'] ?>

                    |

                    <?= escapeHtml(
                        ucfirst($challenge['theme'])
                    ) ?>

                    |

                    <?= escapeHtml(
                        ucfirst($challenge['difficulty'])
                    ) ?>
                </p>

                <p>
                    Deadline:
                    <?= escapeHtml(
                        $challenge['expires_at']
                    ) ?> UTC
                </p>

                <?php if (
                    $challenge['status'] === 'pending' &&
                    !$isCreator
                ): ?>

                    <form
                        method="post"
                        action="challenges.php"
                        class="social-actions"
                    >

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= escapeHtml(csrfToken()) ?>"
                        >

                        <input
                            type="hidden"
                            name="challenge_id"
                            value="<?= (int) $challenge['id'] ?>"
                        >

                        <button
                            class="button"
                            name="action"
                            value="accept"
                            type="submit"
                        >
                            Accept
                        </button>

                        <button
                            class="button"
                            name="action"
                            value="decline"
                            type="submit"
                        >
                            Decline
                        </button>

                    </form>

                <?php elseif (
                    $challenge['status'] === 'pending'
                ): ?>

                    <p>Waiting for your friend's response.</p>

                <?php elseif (
                    $challenge['status'] === 'accepted' ||
                    $challenge['status'] === 'completed'
                ): ?>

                    <div class="challenge-scores">

                        <div>

                            <span>Your Score</span>

                            <strong>
                                <?= $yourFinished
                                    ? $yourScore
                                    : 'Pending' ?>
                            </strong>

                        </div>

                        <div>

                            <span>Opponent Score</span>

                            <strong>
                                <?= $opponentFinished
                                    ? $opponentScore
                                    : 'Pending' ?>
                            </strong>

                        </div>

                    </div>

                    <?php if (
                        $challenge['status'] === 'accepted' &&
                        !$yourFinished
                    ): ?>

                        <a
                            class="button"
                            href="index.php?challenge=<?= (int) $challenge['id'] ?>"
                        >
                            Play Challenge
                        </a>

                    <?php elseif (
                        $challenge['status'] === 'accepted'
                    ): ?>

                        <p>
                            Your result is saved.
                            Waiting for your opponent.
                        </p>

                    <?php else: ?>

                        <p class="challenge-result">

                            <?php if (
                                $challenge['winner_id'] === null
                            ): ?>

                                Draw! Both players earned
                                the same score.

                            <?php elseif (
                                (int) $challenge['winner_id']
                                    === $userId
                            ): ?>

                                You won this challenge!

                            <?php else: ?>

                                Your opponent won this challenge.

                            <?php endif; ?>

                        </p>

                    <?php endif; ?>

                <?php endif; ?>

            </article>

        <?php endforeach; ?>

    </div>

</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>