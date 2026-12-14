<?php

require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/challenges.php';

$pageTitle = "Home";
$challengeContext = null;

// Validate competitive puzzle access before displaying the game.
if (isset($_GET['challenge'])) {

    requireLogin();

    $challengeId = filter_var(
        $_GET['challenge'],
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    if ($challengeId === false) {

        setFlashMessage(
            'error',
            'Invalid challenge identifier.'
        );

        redirectTo('challenges.php');
    }

    try {

        $challenge = Database::transaction(
            function (PDO $connection) use ($challengeId) {

                return Challenges::getPlayable(
                    $connection,
                    currentUserId(),
                    $challengeId
                );
            }
        );

        $challengeContext = [
            'id' => (int) $challenge['id'],
            'board_size' => (int) $challenge['board_size'],
            'theme' => $challenge['theme'],
            'difficulty' => $challenge['difficulty'],
            'visual_mode' => 'numbers'
        ];

        $pageTitle = "Competitive Puzzle";

    } catch (DomainException $error) {

        setFlashMessage(
            'error',
            $error->getMessage()
        );

        redirectTo('challenges.php');

    } catch (Throwable $error) {

        error_log(
            'Challenge access: ' .
            $error->getMessage()
        );

        setFlashMessage(
            'error',
            'Challenge gameplay is temporarily unavailable.'
        );

        redirectTo('challenges.php');
    }
}

require_once __DIR__ . '/includes/header.php';

?>

<script
    id="challenge-context"
    type="application/json"
><?= json_encode(
    $challengeContext,
    JSON_HEX_TAG |
    JSON_HEX_AMP |
    JSON_HEX_APOS |
    JSON_HEX_QUOT
) ?></script>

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

<?php if ($challengeContext !== null): ?>

    <section class="panel social-panel">

        <h2>
            Competitive Challenge
            #<?= $challengeContext['id'] ?>
        </h2>

        <p>
            You and your opponent receive the same starting
            board, difficulty and assistance allowances.
        </p>

        <p>
            Board size:
            <?= $challengeContext['board_size'] ?>
            x
            <?= $challengeContext['board_size'] ?>

            |

            Difficulty:
            <?= escapeHtml(
                ucfirst($challengeContext['difficulty'])
            ) ?>
        </p>

        <p>
            Magic assistance and puzzle configuration changes
            are disabled during competitive gameplay.
        </p>

        <p>
            Your completed score is recorded automatically.
            An abandoned attempt can be restarted from
            the Challenges page.
        </p>

        <a href="challenges.php" class="button">
            Return to Challenges
        </a>

    </section>

<?php endif; ?>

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

        <?php if (isLoggedIn()): ?>

            <p class="muted">
                Theme and visual mode are selected before
                starting a puzzle and remain fixed during
                the active attempt.
            </p>

        <?php endif; ?>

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

        <?php if (isLoggedIn()): ?>

            <hr>

            <h3>Magic Power-Ups</h3>

            <?php if ($challengeContext !== null): ?>

                <p class="assistance-note">
                    Magic power-ups are unavailable during
                    competitive challenges.
                </p>

            <?php endif; ?>

            <div class="assistance-counter">
                <span>Available Magic</span>
                <strong id="available-magic">--</strong>
            </div>

            <button
                id="magic-hint-button"
                class="button secondary full-width"
                type="button"
                disabled
            >
                Magic Hint (1 Magic)
            </button>

            <button
                id="magic-move-button"
                class="button secondary full-width"
                type="button"
                disabled
            >
                Magic Move (2 Magic)
            </button>

            <p class="assistance-note">
                Magic hints last five seconds.
                Magic moves perform a recommended legal move.
            </p>

            <a href="magic.php" class="button secondary full-width">
                Manage Magic Resources
            </a>

        <?php endif; ?>

        <!-- Assistance allowances depend on gameplay mode. -->
        <p class="assistance-note">

            <?php if (isLoggedIn()): ?>

                Your hint and undo allowances depend on
                the difficulty selected for your puzzle.
                Easier puzzles provide more assistance,
                while harder puzzles provide less.

            <?php else: ?>

                Guest puzzles include three hints and
                three undo actions. Log in to unlock
                personalized difficulty and assistance.

            <?php endif; ?>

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
                <strong id="difficulty"
                        data-difficulty="normal">
                    Normal
                </strong>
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

        <!-- Display rewards confirmed by the gameplay server. -->
        <div
            id="achievement-notification"
            class="achievement-notification"
            role="status"
            aria-live="polite"
        ></div>

        <!-- JavaScript updates this explanation using server data. -->
        <p id="difficulty-reason"
           class="difficulty-reason muted"
           role="status"
           aria-live="polite">

            <?php if (isLoggedIn()): ?>

                Your difficulty will be selected when
                you start a new puzzle.

            <?php else: ?>

                Guest puzzles use Normal difficulty.
                Log in to unlock personalized difficulty.

            <?php endif; ?>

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

        <?php if (isLoggedIn()): ?>

            <div class="progress-item">
                <span>Player Level</span>
                <strong id="player-level">--</strong>
            </div>

            <div class="progress-item">
                <span>Experience Points</span>
                <strong id="experience-points">--</strong>
            </div>

        <?php endif; ?>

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
            <span>Gift Balance</span>
            <strong id="gifts-balance"><?= isLoggedIn() ? '--' : '0' ?></strong>
        </div>

        <div class="progress-item">
            <span>Magic Resources</span>
            <strong id="magic-balance"><?= isLoggedIn() ? '--' : '0' ?></strong>
        </div>

        <div class="progress-item">
            <span>Achievements</span>
            <strong id="achievement-count"><?= isLoggedIn() ? '--' : '0' ?></strong>
        </div>

        <p class="muted">

            <?php if (isLoggedIn()): ?>

                Your completed and abandoned attempts
                are saved to your account.

            <?php else: ?>

                Guest progress is saved locally in
                this browser when storage is available.
                Log in to save your future progress
                to your account.

            <?php endif; ?>

        </p>

        <hr>

        <!-- Explain how completed games influence future puzzles. -->
        <?php if (isLoggedIn()): ?>

            <p
                id="reward-connection-status"
                class="muted"
                role="status"
            >
                Loading account rewards...
            </p>

            <a
                href="achievements.php"
                class="button secondary full-width"
            >
                View Achievements
            </a>

            <hr>

        <?php endif; ?>

        <?php if (isLoggedIn()): ?>

        <div class="story-home-entry">

            <h3>Christmas Adventure</h3>

            <p>
                Complete puzzles, choose your story route
                and earn additional Christmas gifts.
            </p>

            <a href="story.php" class="button secondary">
                Continue Christmas Story
            </a>

        </div>

    <?php endif; ?>

    <h2>Adaptive Play</h2>

        <?php if (isLoggedIn()): ?>

            <p>
                Complete at least three puzzles to unlock
                personalized difficulty.
            </p>

            <p class="muted">
                Your three most recent completed puzzles
                determine the difficulty of your next
                new puzzle.
            </p>

            <p class="muted">
                Abandoned attempts do not affect
                your adaptive difficulty.
            </p>

        <?php else: ?>

            <p>
                Create an account to unlock puzzles
                that adapt to your performance.
            </p>

            <p class="muted">
                Guest gameplay remains at Normal
                difficulty.
            </p>

        <?php endif; ?>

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
        <li>
            Select your preferred board size,
            theme and visual mode.
        </li>

        <li>
            Select Shuffle or New Puzzle
            to begin a new game.
        </li>

        <li>
            Move tiles adjacent to the empty space.
        </li>

        <li>
            Use hints when you need assistance.
            A suggested tile is highlighted for
            five seconds.
        </li>

        <li>
            Undo a move to restore the previous board.
        </li>

        <li>
            Arrange all tiles in the correct order.
        </li>

        <li>
            Complete puzzles to improve your
            performance history.
        </li>
    </ol>

    <h3>Timer and Gameplay Actions</h3>

    <p>
        The timer starts when a puzzle begins and stops
        when the puzzle is completed or abandoned.
    </p>

    <p>
        Undoing a move does not reset your timer or
        cumulative move count.
    </p>

    <p>
        You can move tiles using your mouse or
        the arrow keys when the puzzle board
        has keyboard focus.
    </p>

    <h3>Resetting and Starting New Puzzles</h3>

    <p>
        Reset restores the original shuffled board
        and starts a new attempt. Your timer,
        move counter and assistance usage are reset.
    </p>

    <p>
        For authenticated players, resetting also
        preserves the original puzzle difficulty,
        theme and visual mode.
    </p>

    <p>
        Shuffle and New Puzzle generate a new
        solvable puzzle. Changing the board size
        also starts a new puzzle.
    </p>

    <p>
        Resetting, starting another puzzle or leaving
        an unfinished puzzle records the current
        attempt as abandoned when possible.
    </p>

</section>

<!-- Explain the adaptive difficulty rules to the player. -->
<section class="panel instructions">

    <h2>How Adaptive Difficulty Works</h2>

    <p>
        Santa's Winter Puzzle Workshop adjusts the
        difficulty of authenticated gameplay based
        on previous puzzle-solving performance.
    </p>

    <p>
        New players begin at Normal difficulty.
        After completing at least three puzzles,
        the system evaluates their three most
        recent completed attempts.
    </p>

    <h3>Performance Factors</h3>

    <ul>
        <li>
            Completion time relative to board size.
        </li>

        <li>
            Move efficiency relative to board size.
        </li>

        <li>
            Accuracy based on valid and invalid moves.
        </li>

        <li>
            Number of hints used.
        </li>

        <li>
            Number of undo actions used.
        </li>
    </ul>

    <p>
        These factors are combined into a performance
        score between 0 and 100. The average score
        from the three completed puzzles determines
        the next new puzzle's difficulty.
    </p>

    <h3>Difficulty Levels</h3>

    <div style="overflow-x: auto;">

        <table style="width: 100%;
                      border-collapse: collapse;
                      text-align: left;">

            <caption>
                Difficulty levels and assistance allowances
            </caption>

            <thead>

                <tr>
                    <th scope="col">Difficulty</th>
                    <th scope="col">Performance Score</th>
                    <th scope="col">Hints</th>
                    <th scope="col">Undos</th>
                    <th scope="col">Shuffle Multiplier</th>
                </tr>

            </thead>

            <tbody>

                <tr>
                    <th scope="row">Easy</th>
                    <td>Below 40</td>
                    <td>5</td>
                    <td>5</td>
                    <td>4</td>
                </tr>

                <tr>
                    <th scope="row">Normal</th>
                    <td>40 to below 70</td>
                    <td>3</td>
                    <td>3</td>
                    <td>10</td>
                </tr>

                <tr>
                    <th scope="row">Hard</th>
                    <td>70 to below 85</td>
                    <td>2</td>
                    <td>2</td>
                    <td>20</td>
                </tr>

                <tr>
                    <th scope="row">Expert</th>
                    <td>85 to 100</td>
                    <td>1</td>
                    <td>1</td>
                    <td>30</td>
                </tr>

            </tbody>

        </table>

    </div>

    <p>
        The number of shuffle steps is calculated
        by multiplying the total number of board
        positions by the difficulty's shuffle
        multiplier.
    </p>

    <p>
        All puzzles are generated using legal moves
        to ensure they remain solvable. More shuffle
        steps generally provide a more mixed board,
        but they do not guarantee a longer minimum
        solution path.
    </p>

    <h3>When Difficulty Changes</h3>

    <p>
        Difficulty is selected before a new puzzle
        begins and remains unchanged throughout
        that attempt.
    </p>

    <p>
        Abandoned and unfinished attempts are excluded
        from the adaptive difficulty calculation.
        Resetting an existing puzzle preserves its
        original difficulty instead of calculating
        a new one.
    </p>

    <p>
        Guest players continue to use Normal difficulty
        with three hints and three undo actions.
        Personalized difficulty is available to
        authenticated players.
    </p>

    <p class="muted">
        The current adaptive system uses rule-based
        performance analysis. Its difficulty thresholds
        are predefined rather than learned from a
        trained prediction model.
    </p>

</section>

<?php require_once "includes/footer.php"; ?>