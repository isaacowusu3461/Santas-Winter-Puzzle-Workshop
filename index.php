<?php
$pageTitle = "Home";
require_once "includes/header.php";
?>

<section class="hero">

    <p class="eyebrow">Santa's Workshop</p>

    <h1>Santa's Winter Puzzle Workshop</h1>

    <p>
        Help Santa restore festive pictures by arranging
        the puzzle tiles in the correct order.
    </p>

    <p>
        Complete puzzles, earn gifts, unlock achievements,
        and improve your puzzle-solving skills.
    </p>

</section>

<div class="game-layout">

    <!-- Puzzle settings -->
    <aside class="panel settings-panel">

        <h2>Puzzle Settings</h2>

        <div class="form-group">

            <label for="board-size">Board Size</label>

            <select id="board-size">
                <option value="3">3 x 3</option>
                <option value="4" selected>4 x 4</option>
                <option value="6">6 x 6</option>
                <option value="8">8 x 8</option>
                <option value="10">10 x 10</option>
            </select>

        </div>

        <div class="form-group">

            <label for="theme">Puzzle Theme</label>

            <select id="theme">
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

            <label for="visual-mode">Visual Mode</label>

            <select id="visual-mode">
                <option value="numbers">
                    Numbers Only
                </option>

                <option value="image">
                    Image Only
                </option>

                <option value="combined">
                    Image and Numbers
                </option>
            </select>

        </div>

        <hr>

        <h2>Assistance</h2>

        <div class="assistance-counter">
            <span>Hints Remaining</span>
            <strong id="hints-remaining">3</strong>
        </div>

        <button class="button secondary full-width"
                id="hint-button"
                type="button"
                disabled>
            Get Hint
        </button>

        <div class="assistance-counter">
            <span>Undos Remaining</span>
            <strong id="undos-remaining">3</strong>
        </div>

        <button class="button secondary full-width"
                id="undo-button"
                type="button"
                disabled>
            Undo Move
        </button>

        <p class="assistance-note">
            Each puzzle currently includes three hints
            and three undo actions.
        </p>

        <hr>

        <h2>Audio and Display</h2>

        <label class="checkbox-label">
            <input type="checkbox" id="music-toggle">
            Background Music
        </label>

        <label class="checkbox-label">
            <input type="checkbox" id="sound-toggle" checked>
            Sound Effects
        </label>

        <label class="checkbox-label">
            <input type="checkbox" id="motion-toggle">
            Reduced Motion
        </label>

    </aside>

    <!-- Main puzzle board -->
    <section class="panel puzzle-panel">

        <h2>Sliding Puzzle</h2>

        <p class="muted">
            Arrange the tiles in the correct order.
        </p>

        <div class="gameplay-connection">

            <span id="gameplay-mode">
                <?= isLoggedIn()
                    ? 'Account Gameplay'
                    : 'Guest Gameplay' ?>
            </span>

            <span id="connection-status"
                  role="status"
                  aria-live="polite"
                  data-state="ready">
                <?= isLoggedIn()
                    ? 'Connecting...'
                    : 'Local gameplay' ?>
            </span>

        </div>

        <div class="game-stats">

            <div class="stat">
                <span>Time</span>
                <strong id="timer">00:00</strong>
            </div>

            <div class="stat">
                <span>Moves</span>
                <strong id="move-count">0</strong>
            </div>

            <div class="stat">
                <span>Difficulty</span>
                <strong id="difficulty">Normal</strong>
            </div>

        </div>

        <p class="session-status">
            Game Status:
            <strong id="session-status">Ready</strong>
        </p>

        <!-- Temporary board before JavaScript initializes -->
        <div id="puzzle-board"
             class="puzzle-board"
             role="group"
             aria-label="Sliding puzzle board">

            <?php for ($i = 1; $i <= 16; $i++): ?>

                <?php if ($i === 16): ?>

                    <div class="tile empty"
                         aria-label="Empty space">
                    </div>

                <?php else: ?>

                    <button class="tile"
                            type="button"
                            aria-label="Tile <?= $i ?>"
                            disabled>
                        <?= $i ?>
                    </button>

                <?php endif; ?>

            <?php endfor; ?>

        </div>

        <div class="game-actions">

            <button class="button"
                    id="shuffle-button"
                    type="button"
                    disabled>
                Shuffle
            </button>

            <button class="button secondary"
                    id="reset-button"
                    type="button"
                    disabled>
                Reset
            </button>

            <button class="button secondary"
                    id="new-game-button"
                    type="button"
                    disabled>
                New Puzzle
            </button>

        </div>

        <p id="game-message"
           class="game-message"
           role="status"
           aria-live="polite">
            Select Shuffle or New Puzzle to begin.
        </p>

        <button id="retry-gameplay-button"
                class="button secondary"
                type="button"
                hidden>
            Retry Connection
        </button>

        <div class="assistance-summary">

            <span>
                Hints Used:
                <strong id="hints-used">0</strong>
            </span>

            <span>
                Undos Used:
                <strong id="undos-used">0</strong>
            </span>

        </div>

    </section>

    <!-- Player progress -->
    <aside class="panel progress-panel">

        <h2>Player Progress</h2>

        <div class="progress-item">
            <span>Games Played</span>
            <strong id="games-played">0</strong>
        </div>

        <div class="progress-item">
            <span>Games Completed</span>
            <strong id="games-completed">0</strong>
        </div>

        <div class="progress-item">
            <span>Games Abandoned</span>
            <strong id="games-abandoned">0</strong>
        </div>

        <div class="progress-item">
            <span>Best Time</span>
            <strong id="best-time">--:--</strong>
        </div>

        <div class="progress-item">
            <span>Completion Rate</span>
            <strong id="completion-rate">0%</strong>
        </div>

        <div class="progress-item">
            <span>Gifts Earned</span>
            <strong>0</strong>
        </div>

        <div class="progress-item">
            <span>Magic Resources</span>
            <strong>0</strong>
        </div>

        <div class="progress-item">
            <span>Achievements</span>
            <strong>0</strong>
        </div>

        <p class="muted">

            <?php if (isLoggedIn()): ?>

                Your completed and abandoned attempts
                are saved to your account.

            <?php else: ?>

                Guest progress is temporarily saved in
                this browser. Log in to save your progress
                to your account.

            <?php endif; ?>

        </p>

        <hr>

        <h2>Christmas Story</h2>

        <h3>Chapter 1: The Missing Gifts</h3>

        <p>
            Santa's gifts have been scattered across
            the workshop. Solve puzzles to help recover them.
        </p>

        <hr>

        <a class="button secondary full-width"
           href="<?= isLoggedIn()
               ? 'profile.php'
               : 'login.php' ?>">
            <?= isLoggedIn()
                ? 'View Profile'
                : 'Log In' ?>
        </a>

        <a class="button secondary full-width"
           href="leaderboard.php">
            View Leaderboard
        </a>

    </aside>

</div>

<section class="panel instructions">

    <h2>How to Play</h2>

    <ol>
        <li>Select your preferred board size and theme.</li>
        <li>Shuffle the puzzle to begin a new game.</li>
        <li>Move tiles adjacent to the empty space.</li>
        <li>Use hints when you need assistance.</li>
        <li>Undo a move to restore the previous board.</li>
        <li>Arrange all tiles in the correct order.</li>
        <li>Complete puzzles to earn rewards.</li>
    </ol>

    <p>
        The timer starts when a puzzle begins and stops
        when the puzzle is completed.
    </p>

    <p>
        Undoing a move does not reset your timer or
        cumulative move count.
    </p>

    <p>
        Resetting or leaving an unfinished puzzle records
        the current attempt as abandoned when possible.
    </p>

    <p>
        Future puzzles will adapt to your performance
        as you complete more games.
    </p>

</section>

<?php require_once "includes/footer.php"; ?>