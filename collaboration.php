<?php

require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/collaboration.php';

requireLogin();

header('Cache-Control: no-store');

$rooms = [];
$loadError = null;

try {

    $rooms = Collaboration::getHistory(
        currentUserId()
    );

} catch (Throwable $error) {

    error_log(
        'Collaborative dashboard: ' .
        $error->getMessage()
    );

    $loadError = 'Unable to load your collaborative rooms.';
}

$pageTitle = 'Collaboration';

require_once __DIR__ . '/includes/header.php';

?>

<section class="hero">

    <p class="eyebrow">Christmas Teamwork</p>

    <h1>Collaborative Puzzle Rooms</h1>

    <p>
        Invite other players to help restore Santa's festive
        pictures. Work together on one synchronized puzzle
        and celebrate your shared achievements.
    </p>

</section>

<div id="collaboration-dashboard">

    <div
        id="collaboration-message"
        class="collaboration-message"
        role="status"
        aria-live="polite"
    ></div>

    <div class="collaboration-grid">

        <section class="panel">

            <h2>Create a Room</h2>

            <p>
                Choose a puzzle configuration and share
                your invitation code with other players.
            </p>

            <form id="create-room-form">

                <div class="form-group">

                    <label for="collaboration-size">
                        Board Size
                    </label>

                    <select id="collaboration-size">

                        <?php foreach (
                            Collaboration::BOARD_SIZES
                            as $size
                        ): ?>

                            <option
                                value="<?= $size ?>"
                                <?= $size === 4
                                    ? 'selected'
                                    : '' ?>
                            >
                                <?= $size ?> x <?= $size ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="form-group">

                    <label for="collaboration-theme">
                        Puzzle Theme
                    </label>

                    <select id="collaboration-theme">

                        <option value="workshop">
                            Santa's Workshop
                        </option>

                        <option value="village">
                            Christmas Village
                        </option>

                        <option value="winter">
                            Winter Wonderland
                        </option>

                    </select>

                </div>

                <div class="form-group">

                    <label for="collaboration-difficulty">
                        Difficulty
                    </label>

                    <select id="collaboration-difficulty">

                        <?php foreach (
                            Collaboration::DIFFICULTIES
                            as $difficulty
                        ): ?>

                            <option
                                value="<?= escapeHtml(
                                    $difficulty
                                ) ?>"
                                <?= $difficulty === 'normal'
                                    ? 'selected'
                                    : '' ?>
                            >
                                <?= escapeHtml(
                                    ucfirst($difficulty)
                                ) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <button
                    class="button"
                    type="submit"
                >
                    Create Room
                </button>

            </form>

        </section>

        <section class="panel">

            <h2>Join a Room</h2>

            <p>
                Enter the invitation code provided
                by the room host.
            </p>

            <form id="join-room-form">

                <div class="form-group">

                    <label for="collaboration-room-code">
                        Room Code
                    </label>

                    <input
                        id="collaboration-room-code"
                        type="text"
                        minlength="12"
                        maxlength="12"
                        autocomplete="off"
                        spellcheck="false"
                        required
                    >

                </div>

                <button
                    class="button"
                    type="submit"
                >
                    Join Room
                </button>

            </form>

            <p class="muted">

                Rooms support two to four players.
                The host starts the puzzle after
                everyone has joined.

            </p>

        </section>

    </div>

    <section class="panel collaboration-history">

        <h2>My Collaborative Rooms</h2>

        <?php if ($loadError !== null): ?>

            <p role="alert">
                <?= escapeHtml($loadError) ?>
            </p>

        <?php elseif (empty($rooms)): ?>

            <p>
                You have not joined any collaborative
                puzzle rooms yet.
            </p>

        <?php else: ?>

            <div class="collaboration-grid">

                <?php foreach ($rooms as $room): ?>

                    <article class="collaboration-room-card">

                        <h3>
                            Room
                            <?= escapeHtml(
                                $room['room_code']
                            ) ?>
                        </h3>

                        <p>
                            Status:
                            <?= escapeHtml(
                                ucfirst($room['status'])
                            ) ?>
                        </p>

                        <p>
                            <?= (int) $room['board_size'] ?>
                            x
                            <?= (int) $room['board_size'] ?>

                            |

                            <?= escapeHtml(
                                ucfirst($room['difficulty'])
                            ) ?>
                        </p>

                        <p>
                            Your role:
                            <?= escapeHtml(
                                ucfirst($room['member_role'])
                            ) ?>
                        </p>

                        <p>
                            Your moves:
                            <?= (int) $room['moves_made'] ?>
                        </p>

                        <p>
                            Team moves:
                            <?= (int) $room['moves'] ?>
                        </p>

                        <a
                            class="button secondary"
                            href="collaborative-game.php?id=<?= (int) $room['id'] ?>"
                        >
                            <?= in_array(
                                $room['status'],
                                ['completed', 'abandoned'],
                                true
                            )
                                ? 'View Results'
                                : 'Open Room' ?>
                        </a>

                    </article>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

    </section>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>