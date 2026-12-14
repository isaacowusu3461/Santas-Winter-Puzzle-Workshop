<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/story.php';

$passed = 0;
$failed = 0;

function storyTest(
    string $name,
    callable $callback
): void {
    global $passed, $failed;

    try {

        if ($callback() !== true) {
            throw new RuntimeException(
                'Unexpected test result.'
            );
        }

        echo "PASS: $name\n";

        $passed++;

    } catch (Throwable $exception) {

        echo "FAIL: $name\n";

        echo $exception->getMessage() . "\n";

        $failed++;
    }
}

function storyRejects(
    callable $callback
): bool {
    try {

        $callback();

        return false;

    } catch (
        InvalidArgumentException |
        DomainException $exception
    ) {

        return true;
    }
}

echo "\nChristmas Story Tests\n";
echo "================================\n";

if (
    !class_exists('Story') ||
    !class_exists('Database')
) {
    exit("FAIL: Required classes could not be loaded.\n");
}

storyTest(
    'T1 - Story service loads',
    fn () => class_exists('Story')
);

storyTest(
    'T2 - Four chapters configured',
    fn () => count(Story::CHAPTERS) === 4
);

storyTest(
    'T3 - Correct starting chapter',
    fn () => Story::ROOT_CHAPTER === 'missing_gifts'
);

storyTest(
    'T4 - Starting chapter has two choices',
    fn () => count(
        Story::ROUTES['missing_gifts']
    ) === 2
);

storyTest(
    'T5 - Village decision unlocks village chapter',
    fn () => Story::getNextChapter(
        'missing_gifts',
        'visit_village'
    ) === 'village_rescue'
);

storyTest(
    'T6 - Forest decision unlocks winter chapter',
    fn () => Story::getNextChapter(
        'missing_gifts',
        'explore_forest'
    ) === 'winter_journey'
);

storyTest(
    'T7 - Village chapter leads to final delivery',
    fn () => Story::getNextChapter(
        'village_rescue',
        'return_workshop'
    ) === 'final_delivery'
);

storyTest(
    'T8 - Winter chapter leads to final delivery',
    fn () => Story::getNextChapter(
        'winter_journey',
        'return_workshop'
    ) === 'final_delivery'
);

storyTest(
    'T9 - Final chapter ends story',
    fn () => Story::getNextChapter(
        'final_delivery',
        null
    ) === null
);

storyTest(
    'T10 - Empty final choice accepted',
    fn () => Story::getNextChapter(
        'final_delivery',
        ''
    ) === null
);

storyTest(
    'T11 - Unknown chapter rejected',
    fn () => storyRejects(
        fn () => Story::getNextChapter(
            'unknown',
            null
        )
    )
);

storyTest(
    'T12 - Unknown choice rejected',
    fn () => storyRejects(
        fn () => Story::getNextChapter(
            'missing_gifts',
            'unknown'
        )
    )
);

storyTest(
    'T13 - Missing branch choice rejected',
    fn () => storyRejects(
        fn () => Story::getNextChapter(
            'missing_gifts',
            null
        )
    )
);

storyTest(
    'T14 - Skipping directly to final chapter rejected',
    fn () => storyRejects(
        fn () => Story::getNextChapter(
            'missing_gifts',
            'final_delivery'
        )
    )
);

storyTest(
    'T15 - Switching from village to forest rejected',
    fn () => storyRejects(
        fn () => Story::getNextChapter(
            'village_rescue',
            'explore_forest'
        )
    )
);

storyTest(
    'T16 - Additional final chapter choice rejected',
    fn () => storyRejects(
        fn () => Story::getNextChapter(
            'final_delivery',
            'return_workshop'
        )
    )
);

storyTest(
    'T17 - Zero completions cannot finish first chapter',
    fn () => Story::isEligible(0, 1) === false
);

storyTest(
    'T18 - First puzzle meets first milestone',
    fn () => Story::isEligible(1, 1) === true
);

storyTest(
    'T19 - Two puzzles do not meet branch milestone',
    fn () => Story::isEligible(2, 3) === false
);

storyTest(
    'T20 - Three puzzles meet branch milestone',
    fn () => Story::isEligible(3, 3) === true
);

storyTest(
    'T21 - Four puzzles do not meet final milestone',
    fn () => Story::isEligible(4, 5) === false
);

storyTest(
    'T22 - Five puzzles meet final milestone',
    fn () => Story::isEligible(5, 5) === true
);

storyTest(
    'T23 - Additional completions remain eligible',
    fn () => Story::isEligible(10, 5) === true
);

storyTest(
    'T24 - Negative completion count rejected',
    fn () => storyRejects(
        fn () => Story::isEligible(-1, 3)
    )
);

storyTest(
    'T25 - Zero milestone rejected',
    fn () => storyRejects(
        fn () => Story::isEligible(1, 0)
    )
);

storyTest(
    'T26 - Negative milestone rejected',
    fn () => storyRejects(
        fn () => Story::isEligible(1, -1)
    )
);

storyTest(
    'T27 - Initial progress is zero',
    fn () => Story::calculateProgress(
        0, 5
    ) === 0.0
);

storyTest(
    'T28 - One of five puzzles is twenty percent',
    fn () => Story::calculateProgress(
        1, 5
    ) === 20.0
);

storyTest(
    'T29 - One of three puzzles is 33.3 percent',
    fn () => Story::calculateProgress(
        1, 3
    ) === 33.3
);

storyTest(
    'T30 - Completed milestone is one hundred percent',
    fn () => Story::calculateProgress(
        5, 5
    ) === 100.0
);

storyTest(
    'T31 - Progress capped at one hundred percent',
    fn () => Story::calculateProgress(
        20, 5
    ) === 100.0
);

storyTest(
    'T32 - Invalid progress values rejected',
    fn () => storyRejects(
        fn () => Story::calculateProgress(
            -1, 5
        )
    )
);

storyTest(
    'T33 - Deterministic reward transaction key',
    fn () => Story::getTransactionKey(
        10,
        'missing_gifts'
    ) === 'story:10:missing_gifts'
);

storyTest(
    'T34 - Repeated reward key remains identical',
    fn () => Story::getTransactionKey(
        10,
        'missing_gifts'
    ) === Story::getTransactionKey(
        10,
        'missing_gifts'
    )
);

storyTest(
    'T35 - Different players have different reward keys',
    fn () => Story::getTransactionKey(
        10,
        'missing_gifts'
    ) !== Story::getTransactionKey(
        11,
        'missing_gifts'
    )
);

storyTest(
    'T36 - Different chapters have different reward keys',
    fn () => Story::getTransactionKey(
        10,
        'missing_gifts'
    ) !== Story::getTransactionKey(
        10,
        'village_rescue'
    )
);

storyTest(
    'T37 - Invalid reward account rejected',
    fn () => storyRejects(
        fn () => Story::getTransactionKey(
            0,
            'missing_gifts'
        )
    )
);

storyTest(
    'T38 - Invalid reward chapter rejected',
    fn () => storyRejects(
        fn () => Story::getTransactionKey(
            10,
            'unknown'
        )
    )
);

storyTest(
    'T39 - Invalid account progress rejected',
    fn () => storyRejects(
        fn () => Story::getProgress(0)
    )
);

storyTest(
    'T40 - Invalid account completion rejected',
    fn () => storyRejects(
        fn () => Story::completeChapter(
            0,
            'missing_gifts',
            'visit_village'
        )
    )
);

$connection = Database::connect();

$definitions = $connection->query(
    'SELECT chapter_code,
            required_completions,
            gift_reward
     FROM story_chapters'
)->fetchAll();

$chapters = [];

foreach ($definitions as $definition) {

    $chapters[$definition['chapter_code']] = [
        'required' =>
            (int) $definition['required_completions'],

        'reward' =>
            (int) $definition['gift_reward']
    ];
}

storyTest(
    'T41 - All four story chapters seeded',
    fn () => empty(
        array_diff(
            Story::CHAPTERS,
            array_keys($chapters)
        )
    )
);

storyTest(
    'T42 - First chapter requires one puzzle',
    fn () =>
        $chapters['missing_gifts']['required'] === 1
);

storyTest(
    'T43 - Village chapter requires three puzzles',
    fn () =>
        $chapters['village_rescue']['required'] === 3
);

storyTest(
    'T44 - Winter chapter requires three puzzles',
    fn () =>
        $chapters['winter_journey']['required'] === 3
);

storyTest(
    'T45 - Final chapter requires five puzzles',
    fn () =>
        $chapters['final_delivery']['required'] === 5
);

storyTest(
    'T46 - First chapter awards ten gifts',
    fn () =>
        $chapters['missing_gifts']['reward'] === 10
);

storyTest(
    'T47 - Village chapter awards twenty-five gifts',
    fn () =>
        $chapters['village_rescue']['reward'] === 25
);

storyTest(
    'T48 - Winter chapter awards twenty-five gifts',
    fn () =>
        $chapters['winter_journey']['reward'] === 25
);

storyTest(
    'T49 - Final chapter awards fifty gifts',
    fn () =>
        $chapters['final_delivery']['reward'] === 50
);

storyTest(
    'T50 - Both story routes have equal total rewards',
    fn () =>
        $chapters['missing_gifts']['reward'] +
        $chapters['village_rescue']['reward'] +
        $chapters['final_delivery']['reward'] === 85
        &&
        $chapters['missing_gifts']['reward'] +
        $chapters['winter_journey']['reward'] +
        $chapters['final_delivery']['reward'] === 85
);

echo "\n================================\n";
echo "Christmas Story Test Summary\n";
echo "Passed: $passed\n";
echo "Failed: $failed\n";
echo "Total: " . ($passed + $failed) . "\n";

exit($failed > 0 ? 1 : 0);