<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../includes/adaptive-difficulty.php';

// Prevent the test suite from running through the browser.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Command-line access only.');
}

$passed = 0;

$failed = 0;

// Run an individual automated test.
function test(string $name, callable $callback): void
{
    global $passed, $failed;

    try {

        $callback();

        $passed++;

        echo "PASS: $name\n";

    } catch (Throwable $error) {

        $failed++;

        echo "FAIL: $name\n";

        echo "      " .
            $error->getMessage() .
            "\n";
    }
}

// Verify an expected condition.
function expect(
    bool $condition,
    string $message = 'Unexpected result.'
): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

// Verify that invalid input is rejected.
function expectError(callable $callback): void
{
    try {

        $callback();

    } catch (InvalidArgumentException $error) {

        return;
    }

    throw new RuntimeException(
        'Expected an InvalidArgumentException.'
    );
}

// Create a completed game for testing.
function game(
    int $id = 1,
    array $changes = []
): array {
    return array_merge(
        [
            'id' => $id,
            'board_size' => 4,
            'difficulty' => 'normal',
            'status' => 'completed',
            'elapsed_ms' => 120000,
            'moves' => 50,
            'invalid_moves' => 0,
            'hints_used' => 0,
            'undos_used' => 0
        ],
        $changes
    );
}

// Create three different completed game records.
function history(array $changes = []): array
{
    return [
        game(3, $changes),
        game(2, $changes),
        game(1, $changes)
    ];
}

echo "\n";
echo "Adaptive Difficulty Automated Tests\n";
echo "===================================\n\n";

// Test difficulty settings.

test('T1 - Easy difficulty settings', function () {

    $settings = AdaptiveDifficulty::getSettings(
        'easy',
        4
    );

    expect($settings['shuffle_steps'] === 64);
    expect($settings['max_hints'] === 5);
    expect($settings['max_undos'] === 5);
});

test('T2 - Normal difficulty settings', function () {

    $settings = AdaptiveDifficulty::getSettings(
        'normal',
        4
    );

    expect($settings['shuffle_steps'] === 160);
    expect($settings['max_hints'] === 3);
    expect($settings['max_undos'] === 3);
});

test('T3 - Hard difficulty settings', function () {

    $settings = AdaptiveDifficulty::getSettings(
        'hard',
        4
    );

    expect($settings['shuffle_steps'] === 320);
    expect($settings['max_hints'] === 2);
    expect($settings['max_undos'] === 2);
});

test('T4 - Expert difficulty settings', function () {

    $settings = AdaptiveDifficulty::getSettings(
        'expert',
        4
    );

    expect($settings['shuffle_steps'] === 480);
    expect($settings['max_hints'] === 1);
    expect($settings['max_undos'] === 1);
});

test('T5 - All supported board sizes', function () {

    foreach ([3, 4, 6, 8, 10] as $size) {

        $settings = AdaptiveDifficulty::getSettings(
            'normal',
            $size
        );

        expect(
            $settings['shuffle_steps'] ===
            $size * $size * 10
        );
    }
});

test('T6 - Invalid difficulty rejected', function () {

    expectError(function () {

        AdaptiveDifficulty::getSettings(
            'impossible',
            4
        );
    });
});

test('T7 - Invalid board size rejected', function () {

    expectError(function () {

        AdaptiveDifficulty::getSettings(
            'normal',
            5
        );
    });
});

// Test difficulty score boundaries.

test('T8 - Easy score boundary', function () {

    expect(
        AdaptiveDifficulty::difficultyForScore(
            39.99
        ) === 'easy'
    );
});

test('T9 - Normal score boundary', function () {

    expect(
        AdaptiveDifficulty::difficultyForScore(
            40
        ) === 'normal'
    );
});

test('T10 - Hard score boundary', function () {

    expect(
        AdaptiveDifficulty::difficultyForScore(
            70
        ) === 'hard'
    );
});

test('T11 - Expert score boundary', function () {

    expect(
        AdaptiveDifficulty::difficultyForScore(
            85
        ) === 'expert'
    );
});

test('T12 - Maximum performance score', function () {

    expect(
        AdaptiveDifficulty::difficultyForScore(
            100
        ) === 'expert'
    );
});

test('T13 - Negative score is bounded', function () {

    expect(
        AdaptiveDifficulty::difficultyForScore(
            -10
        ) === 'easy'
    );
});

test('T14 - Excessive score is bounded', function () {

    expect(
        AdaptiveDifficulty::difficultyForScore(
            150
        ) === 'expert'
    );
});

// Test insufficient gameplay history.

test('T15 - New player starts at normal', function () {

    $result = AdaptiveDifficulty::evaluate([], 4);

    expect($result['difficulty'] === 'normal');
    expect($result['games_analyzed'] === 0);
    expect($result['performance_score'] === null);
});

test('T16 - One completed game', function () {

    $result = AdaptiveDifficulty::evaluate(
        [game(1)],
        4
    );

    expect($result['difficulty'] === 'normal');
    expect($result['games_analyzed'] === 1);
});

test('T17 - Two completed games', function () {

    $result = AdaptiveDifficulty::evaluate(
        [game(2), game(1)],
        4
    );

    expect($result['difficulty'] === 'normal');
    expect($result['games_analyzed'] === 2);
});

test('T18 - Three games activate adaptation', function () {

    $result = AdaptiveDifficulty::evaluate(
        history(),
        4
    );

    expect($result['games_analyzed'] === 3);
    expect($result['performance_score'] !== null);
});

// Test different player performance levels.

test('T19 - Struggling player receives easy', function () {

    $result = AdaptiveDifficulty::evaluate(
        history([
            'elapsed_ms' => 1600000,
            'moves' => 640,
            'invalid_moves' => 640,
            'hints_used' => 5,
            'undos_used' => 5
        ]),
        4
    );

    expect($result['difficulty'] === 'easy');
});

test('T20 - Average player receives normal', function () {

    $result = AdaptiveDifficulty::evaluate(
        history([
            'elapsed_ms' => 320000,
            'moves' => 128,
            'invalid_moves' => 32,
            'hints_used' => 2,
            'undos_used' => 2
        ]),
        4
    );

    expect($result['difficulty'] === 'normal');
});

test('T21 - Strong player receives hard', function () {

    $result = AdaptiveDifficulty::evaluate(
        history([
            'elapsed_ms' => 200000,
            'moves' => 80,
            'invalid_moves' => 10,
            'hints_used' => 1,
            'undos_used' => 1
        ]),
        4
    );

    expect($result['difficulty'] === 'hard');
});

test('T22 - Excellent player receives expert', function () {

    $result = AdaptiveDifficulty::evaluate(
        history(),
        4
    );

    expect($result['difficulty'] === 'expert');
    expect($result['performance_score'] === 100.0);
});

// Test history filtering.

test('T23 - Abandoned game excluded', function () {

    $games = [
        game(4, ['status' => 'abandoned']),
        ...history()
    ];

    $result = AdaptiveDifficulty::evaluate(
        $games,
        4
    );

    expect(
        $result['source_sessions'] === [3, 2, 1]
    );
});

test('T24 - Unfinished game excluded', function () {

    $games = [
        game(4, ['status' => 'playing']),
        ...history()
    ];

    $result = AdaptiveDifficulty::evaluate(
        $games,
        4
    );

    expect(
        $result['source_sessions'] === [3, 2, 1]
    );
});

test('T25 - Only three latest games analyzed', function () {

    $games = [
        game(5),
        game(4),
        game(3),
        game(2),
        game(1)
    ];

    $result = AdaptiveDifficulty::evaluate(
        $games,
        4
    );

    expect($result['games_analyzed'] === 3);

    expect(
        $result['source_sessions'] === [5, 4, 3]
    );
});

test('T26 - Duplicate session excluded', function () {

    $games = [
        game(3),
        game(3),
        game(2),
        game(1)
    ];

    $result = AdaptiveDifficulty::evaluate(
        $games,
        4
    );

    expect(
        $result['source_sessions'] === [3, 2, 1]
    );
});

test('T27 - Invalid history record excluded', function () {

    $games = [
        game(4, ['moves' => -10]),
        ...history()
    ];

    $result = AdaptiveDifficulty::evaluate(
        $games,
        4
    );

    expect(
        $result['source_sessions'] === [3, 2, 1]
    );
});

test('T28 - Abandoned games cannot unlock adaptation',
    function () {

        $games = [
            game(3, ['status' => 'abandoned']),
            game(2, ['status' => 'abandoned']),
            game(1)
        ];

        $result = AdaptiveDifficulty::evaluate(
            $games,
            4
        );

        expect($result['difficulty'] === 'normal');
        expect($result['games_analyzed'] === 1);
    }
);

// Test performance calculations.

test('T29 - Board size normalization', function () {

    $small = AdaptiveDifficulty::scoreGame(
        game(1, [
            'board_size' => 4,
            'elapsed_ms' => 320000,
            'moves' => 128
        ])
    );

    $large = AdaptiveDifficulty::scoreGame(
        game(2, [
            'board_size' => 8,
            'elapsed_ms' => 1280000,
            'moves' => 512
        ])
    );

    expect(
        $small['performance_score'] ===
        $large['performance_score']
    );
});

test('T30 - Slow completion reduces score', function () {

    $fast = AdaptiveDifficulty::scoreGame(game());

    $slow = AdaptiveDifficulty::scoreGame(
        game(2, ['elapsed_ms' => 900000])
    );

    expect(
        $slow['performance_score'] <
        $fast['performance_score']
    );
});

test('T31 - Excessive moves reduce score', function () {

    $efficient = AdaptiveDifficulty::scoreGame(
        game()
    );

    $inefficient = AdaptiveDifficulty::scoreGame(
        game(2, ['moves' => 500])
    );

    expect(
        $inefficient['performance_score'] <
        $efficient['performance_score']
    );
});

test('T32 - Invalid moves reduce score', function () {

    $accurate = AdaptiveDifficulty::scoreGame(
        game()
    );

    $inaccurate = AdaptiveDifficulty::scoreGame(
        game(2, ['invalid_moves' => 50])
    );

    expect(
        $inaccurate['performance_score'] <
        $accurate['performance_score']
    );
});

test('T33 - Hint usage reduces score', function () {

    $independent = AdaptiveDifficulty::scoreGame(
        game()
    );

    $assisted = AdaptiveDifficulty::scoreGame(
        game(2, ['hints_used' => 3])
    );

    expect(
        $assisted['performance_score'] <
        $independent['performance_score']
    );
});

test('T34 - Undo usage reduces score', function () {

    $independent = AdaptiveDifficulty::scoreGame(
        game()
    );

    $assisted = AdaptiveDifficulty::scoreGame(
        game(2, ['undos_used' => 3])
    );

    expect(
        $assisted['performance_score'] <
        $independent['performance_score']
    );
});

test('T35 - Zero elapsed time handled safely', function () {

    $result = AdaptiveDifficulty::scoreGame(
        game(1, ['elapsed_ms' => 0])
    );

    expect(is_finite($result['performance_score']));

    expect(
        $result['performance_score'] <= 100
    );
});

test('T36 - Negative metrics rejected', function () {

    expectError(function () {

        AdaptiveDifficulty::scoreGame(
            game(1, ['hints_used' => -1])
        );
    });
});

test('T37 - Missing metrics rejected', function () {

    $record = game();

    unset($record['elapsed_ms']);

    expectError(function () use ($record) {

        AdaptiveDifficulty::scoreGame($record);
    });
});

test('T38 - Difficulty explanation generated', function () {

    $result = AdaptiveDifficulty::evaluate(
        history(),
        4
    );

    expect(strlen($result['reason']) > 20);

    expect(strlen($result['reason']) <= 500);

    expect(
        str_contains(
            $result['reason'],
            'performance score'
        )
    );
});

test('T39 - Model version and source sessions',
    function () {

        $result = AdaptiveDifficulty::evaluate(
            history(),
            4
        );

        expect(
            $result['model_version'] ===
            'adaptive-rules-v1'
        );

        expect(
            $result['source_sessions'] === [3, 2, 1]
        );

        expect(count($result['game_scores']) === 3);
    }
);

test('T40 - Consistent difficulty decisions', function () {

    $games = history();

    $first = AdaptiveDifficulty::evaluate(
        $games,
        4
    );

    $second = AdaptiveDifficulty::evaluate(
        $games,
        4
    );

    expect($first === $second);
});

echo "\n";
echo "===================================\n";
echo "Adaptive Difficulty Test Summary\n";
echo "Passed: $passed\n";
echo "Failed: $failed\n";
echo "Total: " . ($passed + $failed) . "\n";
echo "===================================\n";

exit($failed > 0 ? 1 : 0);