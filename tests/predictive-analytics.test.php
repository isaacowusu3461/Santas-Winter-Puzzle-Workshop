<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/predictive-analytics.php';

$passed = 0;
$failed = 0;
$total = 0;

function test(
    string $description,
    callable $callback
): void {
    global $passed, $failed, $total;

    $total++;

    try {

        if ($callback() !== true) {
            throw new RuntimeException(
                'Unexpected test result.'
            );
        }

        $passed++;

        echo "PASS T{$total}: {$description}\n";

    } catch (Throwable $error) {

        $failed++;

        echo "FAIL T{$total}: {$description} - " .
            $error->getMessage() . "\n";
    }
}

function rejects(callable $callback): bool
{
    try {
        $callback();
    } catch (InvalidArgumentException $error) {
        return true;
    }

    return false;
}

function game(
    int $id,
    int $time = 60000,
    int $size = 4,
    int $moves = 40,
    string $status = 'completed'
): array {
    return [
        'id' => $id,
        'board_size' => $size,
        'elapsed_ms' => $time,
        'moves' => $moves,
        'invalid_moves' => 0,
        'hints_used' => 0,
        'undos_used' => 0,
        'status' => $status,
        'challenge_id' => null
    ];
}

function approximately(
    float $actual,
    float $expected
): bool {
    return abs($actual - $expected) < 0.001;
}

$games = [
    game(3, 60000),
    game(2, 90000),
    game(1, 120000)
];

test(
    'Predictive analytics service loads',
    fn () => class_exists('PredictiveAnalytics')
);

test(
    'Model version is correct',
    fn () => PredictiveAnalytics::MODEL_VERSION
        === 'weighted-performance-v1'
);

test(
    'Three completed games are required',
    fn () => PredictiveAnalytics::REQUIRED_GAMES === 3
);

test(
    'Three valid games accepted',
    fn () => count(
        PredictiveAnalytics::prepareGames($games)
    ) === 3
);

test(
    'Empty history accepted',
    fn () => PredictiveAnalytics::prepareGames([]) === []
);

test(
    'Abandoned game excluded',
    fn () => PredictiveAnalytics::prepareGames([
        game(1, 60000, 4, 40, 'abandoned')
    ]) === []
);

test(
    'Playing game excluded',
    fn () => PredictiveAnalytics::prepareGames([
        game(1, 60000, 4, 40, 'playing')
    ]) === []
);

test(
    'Duplicate session excluded',
    fn () => count(
        PredictiveAnalytics::prepareGames([
            game(1),
            game(1)
        ])
    ) === 1
);

test(
    'Competitive session excluded',
    fn () => PredictiveAnalytics::prepareGames([
        array_merge(game(1), ['challenge_id' => 5])
    ]) === []
);

test(
    'Invalid board size excluded',
    fn () => PredictiveAnalytics::prepareGames([
        game(1, 60000, 5)
    ]) === []
);

test(
    'Negative elapsed time excluded',
    fn () => PredictiveAnalytics::prepareGames([
        game(1, -1)
    ]) === []
);

test(
    'Zero move session excluded',
    fn () => PredictiveAnalytics::prepareGames([
        game(1, 60000, 4, 0)
    ]) === []
);

test(
    'Invalid session identifier excluded',
    fn () => PredictiveAnalytics::prepareGames([
        game(0)
    ]) === []
);

test(
    'Malformed game excluded',
    fn () => PredictiveAnalytics::prepareGames([
        ['id' => 1]
    ]) === []
);

test(
    'Non-array game excluded',
    fn () => PredictiveAnalytics::prepareGames([
        'invalid'
    ]) === []
);

test(
    'History limited to three valid sessions',
    fn () => count(
        PredictiveAnalytics::prepareGames([
            game(4),
            game(3),
            game(2),
            game(1)
        ])
    ) === 3
);

test(
    'Same-size normalization preserves time',
    fn () => PredictiveAnalytics::normalizeTime(
        60000, 4, 4
    ) === 60000
);

test(
    'Larger board increases normalized time',
    fn () => PredictiveAnalytics::normalizeTime(
        60000, 4, 8
    ) === 240000
);

test(
    'Smaller board reduces normalized time',
    fn () => PredictiveAnalytics::normalizeTime(
        240000, 8, 4
    ) === 60000
);

test(
    'Zero elapsed time remains zero',
    fn () => PredictiveAnalytics::normalizeTime(
        0, 4, 6
    ) === 0
);

test(
    'Invalid source board size rejected',
    fn () => rejects(
        fn () => PredictiveAnalytics::normalizeTime(
            60000, 5, 4
        )
    )
);

test(
    'Invalid target board size rejected',
    fn () => rejects(
        fn () => PredictiveAnalytics::normalizeTime(
            60000, 4, 5
        )
    )
);

test(
    'Negative normalization time rejected',
    fn () => rejects(
        fn () => PredictiveAnalytics::normalizeTime(
            -1, 4, 4
        )
    )
);

test(
    'Weighted average uses correct recency weights',
    fn () => approximately(
        PredictiveAnalytics::weightedAverage([
            60, 90, 120
        ]),
        81
    )
);

test(
    'Weighted average preserves equal values',
    fn () => approximately(
        PredictiveAnalytics::weightedAverage([
            100, 100, 100
        ]),
        100
    )
);

test(
    'Newest value receives highest weight',
    fn () => approximately(
        PredictiveAnalytics::weightedAverage([
            100, 0, 0
        ]),
        50
    )
);

test(
    'Second newest value receives thirty percent weight',
    fn () => approximately(
        PredictiveAnalytics::weightedAverage([
            0, 100, 0
        ]),
        30
    )
);

test(
    'Oldest value receives twenty percent weight',
    fn () => approximately(
        PredictiveAnalytics::weightedAverage([
            0, 0, 100
        ]),
        20
    )
);

test(
    'Insufficient weighted values rejected',
    fn () => rejects(
        fn () => PredictiveAnalytics::weightedAverage([
            10, 20
        ])
    )
);

test(
    'Negative weighted value rejected',
    fn () => rejects(
        fn () => PredictiveAnalytics::weightedAverage([
            10, -20, 30
        ])
    )
);

test(
    'Non-numeric weighted value rejected',
    fn () => rejects(
        fn () => PredictiveAnalytics::weightedAverage([
            10, '20', 30
        ])
    )
);

test(
    'Infinite weighted value rejected',
    fn () => rejects(
        fn () => PredictiveAnalytics::weightedAverage([
            INF, 20, 30
        ])
    )
);

test(
    'Baseline uses arithmetic mean',
    fn () => approximately(
        PredictiveAnalytics::baselineAverage([
            60, 90, 120
        ]),
        90
    )
);

test(
    'Baseline preserves equal values',
    fn () => approximately(
        PredictiveAnalytics::baselineAverage([
            50, 50, 50
        ]),
        50
    )
);

test(
    'Insufficient baseline values rejected',
    fn () => rejects(
        fn () => PredictiveAnalytics::baselineAverage([
            10
        ])
    )
);

test(
    'Negative baseline value rejected',
    fn () => rejects(
        fn () => PredictiveAnalytics::baselineAverage([
            10, -20, 30
        ])
    )
);

test(
    'New player receives normal difficulty',
    fn () => PredictiveAnalytics::predict(
        [], 4
    )['difficulty'] === 'normal'
);

test(
    'New player has no personalized time estimate',
    fn () => PredictiveAnalytics::predict(
        [], 4
    )['predicted_time_ms'] === null
);

test(
    'Two games do not unlock personalized predictions',
    fn () => PredictiveAnalytics::predict(
        [game(2), game(1)], 4
    )['personalized'] === false
);

test(
    'Three games unlock personalized predictions',
    fn () => PredictiveAnalytics::predict(
        $games, 4
    )['personalized'] === true
);

test(
    'Prediction records the correct source sessions',
    fn () => PredictiveAnalytics::predict(
        $games, 4
    )['source_sessions'] === [3, 2, 1]
);

test(
    'Predicted time uses weighted average',
    fn () => PredictiveAnalytics::predict(
        $games, 4
    )['predicted_time_ms'] === 81000
);

test(
    'Baseline time uses arithmetic average',
    fn () => PredictiveAnalytics::predict(
        $games, 4
    )['baseline_time_ms'] === 90000
);

test(
    'Prediction adjusts to larger board',
    fn () => PredictiveAnalytics::predict(
        $games, 8
    )['predicted_time_ms'] === 324000
);

test(
    'Baseline adjusts to larger board',
    fn () => PredictiveAnalytics::predict(
        $games, 8
    )['baseline_time_ms'] === 360000
);

test(
    'Strong performance predicts expert difficulty',
    fn () => PredictiveAnalytics::predict(
        $games, 4
    )['difficulty'] === 'expert'
);

test(
    'Predicted difficulty includes matching settings',
    fn () => PredictiveAnalytics::predict(
        $games, 4
    )['max_hints'] === 1
);

test(
    'Prediction contains an explanation',
    fn () => strlen(
        PredictiveAnalytics::predict(
            $games, 4
        )['reason']
    ) > 20
);

test(
    'Invalid prediction board size rejected',
    fn () => rejects(
        fn () => PredictiveAnalytics::predict(
            $games, 5
        )
    )
);

test(
    'Abandoned fourth game does not change prediction',
    fn () => PredictiveAnalytics::predict(
        [
            game(4, 999999, 4, 100, 'abandoned'),
            ...$games
        ],
        4
    )['predicted_time_ms'] === 81000
);

test(
    'Absolute error handles underprediction',
    fn () => PredictiveAnalytics::absoluteError(
        80000, 90000
    ) === 10000
);

test(
    'Absolute error handles overprediction',
    fn () => PredictiveAnalytics::absoluteError(
        90000, 80000
    ) === 10000
);

test(
    'Perfect prediction has zero error',
    fn () => PredictiveAnalytics::absoluteError(
        80000, 80000
    ) === 0
);

test(
    'Negative predicted time rejected',
    fn () => rejects(
        fn () => PredictiveAnalytics::absoluteError(
            -1, 80000
        )
    )
);

test(
    'Negative actual time rejected',
    fn () => rejects(
        fn () => PredictiveAnalytics::absoluteError(
            80000, -1
        )
    )
);

test(
    'Empty evaluation has no MAE',
    fn () => PredictiveAnalytics::calculateMAE(
        []
    ) === null
);

test(
    'MAE calculation is correct',
    fn () => approximately(
        PredictiveAnalytics::calculateMAE([
            10000, 20000, 30000
        ]),
        20000
    )
);

test(
    'Perfect predictions have zero MAE',
    fn () => approximately(
        PredictiveAnalytics::calculateMAE([
            0, 0, 0
        ]),
        0
    )
);

test(
    'Negative MAE input rejected',
    fn () => rejects(
        fn () => PredictiveAnalytics::calculateMAE([
            10, -1
        ])
    )
);

test(
    'Better model reports positive improvement',
    fn () => approximately(
        PredictiveAnalytics::calculateImprovement(
            15000, 20000
        ),
        25
    )
);

test(
    'Worse model reports negative improvement',
    fn () => approximately(
        PredictiveAnalytics::calculateImprovement(
            25000, 20000
        ),
        -25
    )
);

test(
    'Equal models report zero improvement',
    fn () => approximately(
        PredictiveAnalytics::calculateImprovement(
            20000, 20000
        ),
        0
    )
);

test(
    'Zero baseline error avoids division by zero',
    fn () => PredictiveAnalytics::calculateImprovement(
        10000, 0
    ) === null
);

test(
    'Missing evaluation returns no improvement',
    fn () => PredictiveAnalytics::calculateImprovement(
        null, null
    ) === null
);

echo "\n========================================\n";
echo "Predictive Analytics Test Summary\n";
echo "Passed: {$passed}\n";
echo "Failed: {$failed}\n";
echo "Total: {$total}\n";
echo "========================================\n";

exit($failed > 0 ? 1 : 0);