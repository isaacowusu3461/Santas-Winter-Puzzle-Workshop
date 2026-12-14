<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/social.php';

requireLogin();

header('Cache-Control: no-store');

$pageTitle = 'Friends';

$userId = currentUserId();

$error = null;
$searchResult = null;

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

        $otherId = filter_var(
            $_POST['player_id'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        if ($otherId === false) {
            throw new InvalidArgumentException(
                'Invalid player identifier.'
            );
        }

        $action = $_POST['action'] ?? '';

        switch ($action) {

            case 'send':

                Social::sendRequest(
                    $userId,
                    $otherId
                );

                $message = 'Friend request sent.';

                break;

            case 'accept':

                Social::respond(
                    $userId,
                    $otherId,
                    'accepted'
                );

                $message = 'Friend request accepted.';

                break;

            case 'reject':

                Social::respond(
                    $userId,
                    $otherId,
                    'rejected'
                );

                $message = 'Friend request rejected.';

                break;

            case 'remove':

                Social::remove(
                    $userId,
                    $otherId
                );

                $message = 'Friend removed.';

                break;

            default:

                throw new InvalidArgumentException(
                    'Unsupported social action.'
                );
        }

        setFlashMessage('success', $message);

        redirectTo('social.php');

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
            'Social action: ' .
            $exception->getMessage()
        );

        http_response_code(503);

        $error = 'Social services are temporarily unavailable.';
    }
}

$connections = [
    'friends' => [],
    'incoming' => [],
    'outgoing' => []
];

$search = $_GET['username'] ?? '';

try {

    $connections = Social::getConnections($userId);

    if ($search !== '') {

        if (!is_string($search)) {
            throw new InvalidArgumentException(
                'Invalid username.'
            );
        }

        $searchResult = Social::search(
            $userId,
            $search
        );
    }

} catch (InvalidArgumentException $exception) {

    $error = $exception->getMessage();

} catch (Throwable $exception) {

    error_log(
        'Social dashboard: ' .
        $exception->getMessage()
    );

    $error = 'Could not load player connections.';
}

// Reuse the same protected form for friendship actions.
function friendshipButton(
    int $playerId,
    string $action,
    string $label
): void {
    ?>
    <form method="post" action="social.php">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= escapeHtml(csrfToken()) ?>"
        >

        <input
            type="hidden"
            name="player_id"
            value="<?= $playerId ?>"
        >

        <button
            class="button"
            type="submit"
            name="action"
            value="<?= escapeHtml($action) ?>"
        >
            <?= escapeHtml($label) ?>
        </button>

    </form>
    <?php
}

require_once __DIR__ . '/includes/header.php';

?>

<section class="hero">

    <p class="eyebrow">Christmas Community</p>

    <h1>Friends</h1>

    <p>
        Connect with other puzzle players and
        challenge your friends.
    </p>

    <a href="challenges.php" class="button">
        View Puzzle Challenges
    </a>

</section>

<?php if ($error !== null): ?>

    <div class="social-message" role="alert">
        <?= escapeHtml($error) ?>
    </div>

<?php endif; ?>

<section class="panel social-panel">

    <h2>Find a Player</h2>

    <form method="get" action="social.php">

        <label for="username">Username</label>

        <input
            id="username"
            name="username"
            type="text"
            minlength="3"
            maxlength="30"
            required
            value="<?= escapeHtml(
                is_string($search) ? $search : ''
            ) ?>"
        >

        <button type="submit" class="button">
            Search
        </button>

    </form>

    <?php if ($searchResult !== null): ?>

        <article class="social-card">

            <h3>
                <?= escapeHtml(
                    $searchResult['display_name']
                ) ?>
            </h3>

            <p>
                @<?= escapeHtml(
                    $searchResult['username']
                ) ?>
            </p>

            <p>
                Level <?= (int)
                    $searchResult['player_level'] ?>
            </p>

            <?php
            $relationship =
                $searchResult['relationship'];
            ?>

            <?php if (
                $relationship === null ||
                $relationship['status'] === 'rejected'
            ): ?>

                <?php friendshipButton(
                    $searchResult['id'],
                    'send',
                    'Send Friend Request'
                ); ?>

            <?php else: ?>

                <p>
                    Friendship status:
                    <?= escapeHtml(
                        $relationship['status']
                    ) ?>
                </p>

            <?php endif; ?>

        </article>

    <?php elseif ($search !== '' && $error === null): ?>

        <p>No matching player found.</p>

    <?php endif; ?>

</section>

<section class="panel social-panel">

    <h2>
        My Friends
        (<?= count($connections['friends']) ?>)
    </h2>

    <?php if (empty($connections['friends'])): ?>

        <p>You have not added any friends yet.</p>

    <?php endif; ?>

    <div class="social-grid">

        <?php foreach (
            $connections['friends'] as $friend
        ): ?>

            <article class="social-card">

                <h3>
                    <?= escapeHtml(
                        $friend['display_name']
                    ) ?>
                </h3>

                <p>
                    @<?= escapeHtml(
                        $friend['username']
                    ) ?>
                </p>

                <p>
                    Level <?= (int)
                        $friend['player_level'] ?>
                </p>

                <div class="social-actions">

                    <a
                        class="button"
                        href="challenges.php?friend=<?= $friend['player_id'] ?>"
                    >
                        Challenge Friend
                    </a>

                    <?php friendshipButton(
                        $friend['player_id'],
                        'remove',
                        'Remove Friend'
                    ); ?>

                </div>

            </article>

        <?php endforeach; ?>

    </div>

</section>

<section class="panel social-panel">

    <h2>
        Incoming Requests
        (<?= count($connections['incoming']) ?>)
    </h2>

    <?php if (empty($connections['incoming'])): ?>

        <p>No incoming friend requests.</p>

    <?php endif; ?>

    <div class="social-grid">

        <?php foreach (
            $connections['incoming'] as $request
        ): ?>

            <article class="social-card">

                <h3>
                    <?= escapeHtml(
                        $request['display_name']
                    ) ?>
                </h3>

                <p>
                    @<?= escapeHtml(
                        $request['username']
                    ) ?>
                </p>

                <div class="social-actions">

                    <?php friendshipButton(
                        $request['player_id'],
                        'accept',
                        'Accept'
                    ); ?>

                    <?php friendshipButton(
                        $request['player_id'],
                        'reject',
                        'Reject'
                    ); ?>

                </div>

            </article>

        <?php endforeach; ?>

    </div>

</section>

<section class="panel social-panel">

    <h2>
        Sent Requests
        (<?= count($connections['outgoing']) ?>)
    </h2>

    <?php if (empty($connections['outgoing'])): ?>

        <p>No outgoing friend requests.</p>

    <?php endif; ?>

    <div class="social-grid">

        <?php foreach (
            $connections['outgoing'] as $request
        ): ?>

            <article class="social-card">

                <h3>
                    <?= escapeHtml(
                        $request['display_name']
                    ) ?>
                </h3>

                <p>
                    @<?= escapeHtml(
                        $request['username']
                    ) ?>
                </p>

                <p>Waiting for a response.</p>

            </article>

        <?php endforeach; ?>

    </div>

</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>