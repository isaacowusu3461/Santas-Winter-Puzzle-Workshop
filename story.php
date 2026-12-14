<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/story.php';

requireLogin();

header('Cache-Control: no-store');

$pageTitle = 'Christmas Story';

$userId = currentUserId();

$error = null;

$story = null;

// Process story decisions before rendering the page.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {

        $token = $_POST['csrf_token'] ?? '';

        if (
            !is_string($token) ||
            !verifyCsrfToken($token)
        ) {
            http_response_code(403);

            throw new DomainException(
                'Invalid security token. Please refresh the page.'
            );
        }

        if (
            array_diff(
                array_keys($_POST),
                ['csrf_token', 'chapter', 'choice']
            )
        ) {
            throw new InvalidArgumentException(
                'Unexpected story parameters.'
            );
        }

        $chapter = $_POST['chapter'] ?? '';

        $choice = $_POST['choice'] ?? null;

        if (
            !is_string($chapter) ||
            ($choice !== null && !is_string($choice))
        ) {
            throw new InvalidArgumentException(
                'Invalid story decision.'
            );
        }

        $result = Story::completeChapter(
            $userId,
            $chapter,
            $choice
        );

        if ($result['duplicate']) {

            $message =
                'This chapter has already been completed.';

        } elseif ($result['finished']) {

            $message =
                'Christmas has been saved! You earned ' .
                $result['gifts_earned'] .
                ' gifts for completing the final chapter.';

        } else {

            $message =
                'Chapter completed! You earned ' .
                $result['gifts_earned'] .
                ' gifts and unlocked the next chapter.';
        }

        $_SESSION['story_message'] = $message;

        header('Location: story.php', true, 303);

        exit;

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
            'Story completion: ' .
            $exception->getMessage()
        );

        http_response_code(503);

        $error =
            'Story progression is temporarily unavailable.';
    }
}

$message = $_SESSION['story_message'] ?? null;

unset($_SESSION['story_message']);

try {

    $story = Story::getProgress($userId);

} catch (Throwable $exception) {

    error_log(
        'Story progress: ' .
        $exception->getMessage()
    );

    $error =
        'Your story progress could not be loaded.';
}

$chapterNarratives = [

    'missing_gifts' => [
        'introduction' =>
            'Santa discovers that several important gifts
             have disappeared from the workshop. The elves
             need your puzzle-solving skills to recover
             clues before Christmas Eve.',

        'decision' =>
            'The clues lead toward the Christmas Village
             and the Winter Forest. Which route will you take?'
    ],

    'village_rescue' => [
        'introduction' =>
            'You arrive at the Christmas Village, where
             the residents are preparing for the holidays.
             A broken delivery cart has scattered gifts
             throughout the village.',

        'decision' =>
            'The villagers help recover the missing gifts.
             Return to the workshop to prepare the final delivery.'
    ],

    'winter_journey' => [
        'introduction' =>
            'You travel through the snowy forest and
             discover a trail of missing presents.
             The winter weather makes the journey difficult,
             but every solved puzzle brings you closer.',

        'decision' =>
            'You recover the missing presents from the forest.
             Return to the workshop with your discoveries.'
    ],

    'final_delivery' => [
        'introduction' =>
            'The missing gifts have been recovered.
             Santa and the elves are preparing the sleigh
             for the final Christmas delivery.',

        'decision' =>
            'Complete the final chapter to help Santa
             deliver the gifts and save Christmas.'
    ]
];

require_once __DIR__ . '/includes/header.php';

?>

<section class="hero story-hero">

    <p class="eyebrow">Christmas Adventure</p>

    <h1>Save Christmas</h1>

    <p>
        Solve puzzles, choose your own adventure,
        unlock chapters and help Santa recover
        the missing Christmas gifts.
    </p>

</section>

<?php if ($message !== null): ?>

    <div class="story-message" role="status">

        <?= escapeHtml($message) ?>

    </div>

<?php endif; ?>

<?php if ($error !== null): ?>

    <div class="story-error" role="alert">

        <?= escapeHtml($error) ?>

    </div>

<?php endif; ?>

<?php if ($story !== null): ?>

    <section class="panel story-overview">

        <h2>Your Christmas Adventure</h2>

        <div class="story-summary-grid">

            <div class="story-summary-item">

                <span>Completed Puzzles</span>

                <strong>
                    <?= $story['completed_games'] ?>
                </strong>

            </div>

            <div class="story-summary-item">

                <span>Chapters Completed</span>

                <strong>
                    <?= $story['completed_chapters'] ?>
                    /
                    <?= $story['required_chapters'] ?>
                </strong>

            </div>

            <div class="story-summary-item">

                <span>Story Gifts Earned</span>

                <strong>
                    <?= $story['story_gifts_earned'] ?>
                </strong>

            </div>

        </div>

        <label for="story-overall-progress">

            Overall story progress:
            <?= $story['story_progress'] ?>%

        </label>

        <progress
            id="story-overall-progress"
            class="story-progress"
            value="<?= $story['story_progress'] ?>"
            max="100"
        ></progress>

        <?php if ($story['selected_route'] !== null): ?>

            <p>

                <strong>Your chosen route:</strong>

                <?= escapeHtml(
                    Story::CHOICE_LABELS[
                        $story['selected_route']
                    ] ?? 'Unknown route'
                ) ?>

            </p>

        <?php else: ?>

            <p>
                Your adventure route has not been selected yet.
            </p>

        <?php endif; ?>

        <?php if ($story['finished']): ?>

            <div class="story-victory" role="status">

                <h3>Christmas Saved!</h3>

                <p>
                    You completed your Christmas adventure.
                    Your chapter rewards have been added
                    to your account.
                </p>

                <a href="magic.php" class="button">

                    Spend Your Gifts

                </a>

            </div>

        <?php endif; ?>

    </section>

    <section class="panel">

        <h2>Adventure Chapters</h2>

        <p>
            Puzzle milestones use your total completed
            online puzzles. Guest and abandoned puzzles
            do not count.
        </p>

        <div class="story-chapter-grid">

            <?php foreach (
                $story['chapters'] as $code => $chapter
            ): ?>

                <?php

                $status = $chapter['status'];

                $alternateRoute =

                    (
                        $code === 'village_rescue' &&
                        $story['selected_route'] ===
                            'explore_forest'
                    ) ||

                    (
                        $code === 'winter_journey' &&
                        $story['selected_route'] ===
                            'visit_village'
                    );

                $narrative = $chapterNarratives[$code];

                ?>

                <article class="story-chapter story-<?= escapeHtml(
                    $status
                ) ?>">

                    <div class="story-chapter-heading">

                        <h3>
                            <?= escapeHtml($chapter['title']) ?>
                        </h3>

                        <span class="story-state">

                            <?= $alternateRoute
                                ? 'Alternate Route'
                                : escapeHtml(ucfirst($status)) ?>

                        </span>

                    </div>

                    <?php if ($status !== 'locked'): ?>

                        <p>
                            <?= escapeHtml(
                                $narrative['introduction']
                            ) ?>
                        </p>

                    <?php else: ?>

                        <p>
                            <?= escapeHtml(
                                $chapter['description']
                            ) ?>
                        </p>

                    <?php endif; ?>

                    <p>

                        <strong>Required puzzles:</strong>

                        <?= $chapter['required_completions'] ?>

                    </p>

                    <p>

                        <strong>Chapter reward:</strong>

                        <?= $chapter['gift_reward'] ?> gifts

                    </p>

                    <?php if ($alternateRoute): ?>

                        <p class="story-note">

                            This chapter belongs to the
                            alternate adventure route.

                        </p>

                    <?php elseif ($status === 'locked'): ?>

                        <p class="story-note">

                            Complete the previous story chapter
                            to unlock this part of the adventure.

                        </p>

                    <?php elseif ($status === 'completed'): ?>

                        <p class="story-completed-label">

                            Chapter completed. Reward collected.

                        </p>

                        <?php if (
                            $chapter['selected_choice'] !== null
                        ): ?>

                            <p>

                                Your decision:

                                <?= escapeHtml(
                                    Story::CHOICE_LABELS[
                                        $chapter['selected_choice']
                                    ] ?? 'Completed'
                                ) ?>

                            </p>

                        <?php endif; ?>

                    <?php else: ?>

                        <label for="progress-<?= escapeHtml($code) ?>">

                            Puzzle milestone:
                            <?= $chapter['progress_percentage'] ?>%

                        </label>

                        <progress
                            id="progress-<?= escapeHtml($code) ?>"
                            class="story-progress"
                            value="<?= $chapter['progress_percentage'] ?>"
                            max="100"
                        ></progress>

                        <?php if ($chapter['can_complete']): ?>

                            <p>
                                <?= escapeHtml(
                                    $narrative['decision']
                                ) ?>
                            </p>

                            <form
                                action="story.php"
                                method="post"
                                class="story-choice-form"
                            >

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= escapeHtml(csrfToken()) ?>"
                                >

                                <input
                                    type="hidden"
                                    name="chapter"
                                    value="<?= escapeHtml($code) ?>"
                                >

                                <?php if (
                                    !empty($chapter['choices'])
                                ): ?>

                                    <fieldset>

                                        <legend>
                                            Choose your next step
                                        </legend>

                                        <?php foreach (
                                            $chapter['choices']
                                            as $choice => $next
                                        ): ?>

                                            <label class="story-choice">

                                                <input
                                                    type="radio"
                                                    name="choice"
                                                    value="<?= escapeHtml(
                                                        $choice
                                                    ) ?>"
                                                    required
                                                >

                                                <span>

                                                    <?= escapeHtml(
                                                        Story::CHOICE_LABELS[
                                                            $choice
                                                        ]
                                                    ) ?>

                                                </span>

                                            </label>

                                        <?php endforeach; ?>

                                    </fieldset>

                                    <p class="story-note">

                                        Your decision is permanent
                                        once confirmed.

                                    </p>

                                <?php endif; ?>

                                <button
                                    type="submit"
                                    class="button"
                                >

                                    <?= $code === 'final_delivery'
                                        ? 'Complete Christmas Adventure'
                                        : 'Confirm Decision' ?>

                                </button>

                            </form>

                        <?php else: ?>

                            <p>

                                Complete

                                <?= max(
                                    0,
                                    $chapter['required_completions'] -
                                    $story['completed_games']
                                ) ?>

                                more puzzle(s) to continue.

                            </p>

                            <a href="index.php" class="button">

                                Solve More Puzzles

                            </a>

                        <?php endif; ?>

                    <?php endif; ?>

                </article>

            <?php endforeach; ?>

        </div>

    </section>

<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>