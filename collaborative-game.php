<?php

require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/collaboration.php';

requireLogin();

header('Cache-Control: no-store');

$gameId = filter_var(
    $_GET['id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

if ($gameId === false) {

    setFlashMessage(
        'error',
        'Invalid collaborative room.'
    );

    redirectTo('collaboration.php');
}

try {

    $room = Collaboration::state(
        currentUserId(),
        $gameId
    );

} catch (CollaborationException $error) {

    setFlashMessage(
        'error',
        $error->getMessage()
    );

    redirectTo('collaboration.php');

} catch (Throwable $error) {

    error_log(
        'Collaborative room: ' . $error->getMessage()
    );

    setFlashMessage(
        'error',
        'Unable to open the collaborative room.'
    );

    redirectTo('collaboration.php');
}

$pageTitle = 'Collaborative Puzzle';

require_once __DIR__ . '/includes/header.php';

?>

<script
    id="collaborative-room-context"
    type="application/json"
><?= json_encode(
    $room,
    JSON_HEX_TAG |
    JSON_HEX_AMP |
    JSON_HEX_APOS |
    JSON_HEX_QUOT
) ?></script>

<section class="hero">

    <p class="eyebrow">Christmas Teamwork</p>

    <h1>Collaborative Puzzle</h1>

    <p>
        Work together to arrange the shared puzzle board.
        Every accepted move is synchronized with the team.
    </p>

    <a
        href="collaboration.php"
        class="button secondary"
    >
        Return to Rooms
    </a>

</section>

<div
    id="collaborative-game"
    class="collaborative-layout"
>

    <aside class="panel">

        <h2>Room Information</h2>

        <p>Invitation code:</p>

        <strong id="shared-room-code">
            <?= escapeHtml($room['room_code']) ?>
        </strong>

        <button
            id="copy-room-code"
            class="button secondary"
            type="button"
        >
            Copy Room Code
        </button>

        <dl class="collaboration-details">

            <dt>Status</dt>

            <dd id="shared-room-status">--</dd>

            <dt>Difficulty</dt>

            <dd>
                <?= escapeHtml(
                    ucfirst($room['difficulty'])
                ) ?>
            </dd>

            <dt>Theme</dt>

            <dd>
                <?= escapeHtml(
                    ucfirst($room['theme'])
                ) ?>
            </dd>

            <dt>Team Moves</dt>

            <dd id="shared-move-count">0</dd>

            <dt>State Version</dt>

            <dd id="shared-state-version">0</dd>

        </dl>

        <h3>Team Members</h3>

        <ul id="shared-member-list"></ul>

        <button
            id="start-shared-puzzle"
            class="button full-width"
            type="button"
            hidden
            disabled
        >
            Start Shared Puzzle
        </button>

        <button
            id="abandon-shared-puzzle"
            class="button secondary full-width"
            type="button"
            hidden
        >
            Close Room
        </button>

    </aside>

    <section class="panel">

        <h2>Shared Puzzle Board</h2>

        <p id="shared-connection-status">
            Connecting...
        </p>

        <div
            id="shared-puzzle-board"
            class="shared-puzzle-board"
            role="group"
            aria-label="Collaborative puzzle board"
        ></div>

        <p
            id="shared-game-message"
            role="status"
            aria-live="polite"
        >
            Waiting for the room state.
        </p>

        <button
            id="retry-shared-connection"
            class="button secondary"
            type="button"
            hidden
        >
            Refresh Connection
        </button>

        <section
            id="shared-completion"
            class="shared-completion"
            hidden
        >

            <h3>Puzzle Completed!</h3>

            <p>
                Your team successfully restored the
                festive puzzle.
            </p>

            <p>
                Eligible contributors unlock the
                Christmas Teamwork achievement once,
                earning 35 gifts and 100 XP.
            </p>

            <a
                href="achievements.php"
                class="button"
            >
                View Achievements
            </a>

        </section>

    </section>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>