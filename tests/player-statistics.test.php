<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../includes/player-statistics.php';

if (PHP_SAPI !== 'cli') {

    http_response_code(403);

    exit('CLI access only.');
}

$passed = 0;
$failed = 0;
$total = 0;

$testUsers = [];
$testPuzzles = [];

function expect(
    bool $condition,
    string $message = 'Assertion failed.'
): void {

    if (!$condition) {

        throw new RuntimeException($message);
    }
}

function expectRejected(callable $callback): void
{
    try {

        $callback();

    } catch (InvalidArgumentException $error) {

        return;
    }

    throw new RuntimeException(
        'Expected an invalid argument exception.'
    );
}

function test(
    string $name,
    callable $callback
): void {

    global $passed, $failed, $total;

    $total++;

    try {

        $callback();

        $passed++;

        echo "PASS T{$total}: {$name}\n";

    } catch (Throwable $error) {

        $failed++;

        echo "FAIL T{$total}: {$name}\n";

        echo '  ' . $error->getMessage() . "\n";
    }
}

/**
 * Create a temporary statistics test account.
 */
function createTestPlayer(
    string $label,
    string $status = 'active'
): int {

    global $testUsers;

    $username = 'stats_' .
        bin2hex(random_bytes(8));

    $userId = Database::transaction(
        function (PDO $pdo) use (
            $username,
            $label,
            $status
        ): int {

            $statement = $pdo->prepare(
                'INSERT INTO users (
                    username,
                    email,
                    password_hash,
                    account_status
                ) VALUES (?, ?, ?, ?)'
            );

            $statement->execute([
                $username,
                $username . '@example.test',
                password_hash(
                    'StatisticsTest123!',
                    PASSWORD_DEFAULT
                ),
                $status
            ]);

            $id = (int) $pdo->lastInsertId();

            $statement = $pdo->prepare(
                'INSERT INTO user_profiles (
                    user_id,
                    display_name
                ) VALUES (?, ?)'
            );

            $statement->execute([
                $id,
                $label
            ]);

            return $id;
        }
    );

    $testUsers[] = $userId;

    return $userId;
}

/**
 * Create a temporary puzzle configuration.
 */
function createTestPuzzle(
    int $size,
    string $difficulty
): int {

    global $testPuzzles;

    $solved = range(
        1,
        ($size * $size) - 1
    );

    $solved[] = 0;

    $initial = $solved;

    $last = count($initial) - 1;

    $initial[$last] = $initial[$last - 1];

    $initial[$last - 1] = 0;

    $multipliers = [
        'easy' => 4,
        'normal' => 10,
        'hard' => 20,
        'expert' => 30
    ];

    $puzzleId = Database::transaction(
        function (PDO $pdo) use (
            $size,
            $difficulty,
            $initial,
            $solved,
            $multipliers
        ): int {

            $statement = $pdo->prepare(
                'INSERT INTO puzzle_configurations (
                    board_size,
                    theme,
                    difficulty,
                    initial_board,
                    solution_board,
                    shuffle_steps
                ) VALUES (?, ?, ?, ?, ?, ?)'
            );

            $statement->execute([
                $size,
                'workshop',
                $difficulty,
                json_encode(
                    $initial,
                    JSON_THROW_ON_ERROR
                ),
                json_encode(
                    $solved,
                    JSON_THROW_ON_ERROR
                ),
                $size * $size *
                    $multipliers[$difficulty]
            ]);

            return (int) $pdo->lastInsertId();
        }
    );

    $testPuzzles[] = $puzzleId;

    return $puzzleId;
}

/**
 * Insert controlled gameplay records so that
 * statistics have predictable expected values.
 */
function createTestGame(
    int $userId,
    int $puzzleId,
    array $values = []
): int {

    $defaults = [
        'status' => 'completed',
        'elapsed_ms' => 60000,
        'moves' => 20,
        'invalid_moves' => 0,
        'hints_used' => 0,
        'undos_used' => 0,
        'magic_used' => 0,
        'score' => 800,
        'ended_at' => gmdate('Y-m-d H:i:s')
    ];

    $game = array_merge(
        $defaults,
        $values
    );

    $puzzle = Database::query(
        'SELECT *
         FROM puzzle_configurations
         WHERE id = ?',
        [$puzzleId]
    )->fetch();

    if ($puzzle === false) {

        throw new RuntimeException(
            'Test puzzle was not found.'
        );
    }

    $status = $game['status'];

    $endedAt = $status === 'playing'
        ? null
        : $game['ended_at'];

    $referenceTime = $endedAt === null
        ? time()
        : strtotime($endedAt . ' UTC');

    $startedAt = gmdate(
        'Y-m-d H:i:s',
        $referenceTime - max(
            1,
            (int) ceil(
                $game['elapsed_ms'] / 1000
            )
        )
    );

    $finalBoard = match ($status) {

        'completed' => $puzzle['solution_board'],

        'abandoned' => $puzzle['initial_board'],

        default => null
    };

    $endReason = match ($status) {

        'completed' => 'solved',

        'abandoned' => 'new-game',

        default => null
    };

    return Database::transaction(
        function (PDO $pdo) use (
            $userId,
            $puzzleId,
            $puzzle,
            $game,
            $status,
            $startedAt,
            $endedAt,
            $finalBoard,
            $endReason
        ): int {

            $statement = $pdo->prepare(
                'INSERT INTO game_sessions (
                    client_session_id,
                    user_id,
                    puzzle_id,
                    board_size,
                    theme,
                    visual_mode,
                    difficulty,
                    status,
                    initial_board,
                    final_board,
                    elapsed_ms,
                    moves,
                    invalid_moves,
                    hints_used,
                    undos_used,
                    magic_used,
                    score,
                    difficulty_reason,
                    started_at,
                    ended_at,
                    end_reason
                ) VALUES (
                    ?, ?, ?, ?, ?, ?, ?,
                    ?, ?, ?, ?, ?, ?, ?,
                    ?, ?, ?, ?, ?, ?, ?
                )'
            );

            $statement->execute([
                'stats_' .
                    bin2hex(random_bytes(16)),

                $userId,

                $puzzleId,

                $puzzle['board_size'],

                'workshop',

                'numbers',

                $puzzle['difficulty'],

                $status,

                $puzzle['initial_board'],

                $finalBoard,

                $game['elapsed_ms'],

                $game['moves'],

                $game['invalid_moves'],

                $game['hints_used'],

                $game['undos_used'],

                $game['magic_used'],

                $game['score'],

                'Player statistics test fixture.',

                $startedAt,

                $endedAt,

                $endReason
            ]);

            return (int) $pdo->lastInsertId();
        }
    );
}

/**
 * Remove temporary test records.
 */
function cleanupTestData(): void
{
    global $testUsers, $testPuzzles;

    foreach ($testUsers as $userId) {

        Database::query(
            'DELETE FROM users WHERE id = ?',
            [$userId]
        );
    }

    foreach ($testPuzzles as $puzzleId) {

        Database::query(
            'DELETE FROM puzzle_configurations
             WHERE id = ?',
            [$puzzleId]
        );
    }

    Database::disconnect();
}

echo "Santa's Workshop Player Statistics Tests\n";

echo "========================================\n\n";

// Percentage and validation tests.

test('Zero denominator returns zero', function () {

    expect(
        PlayerStatistics::calculatePercentage(
            0,
            0
        ) === 0.0
    );
});

test('Completion percentage is calculated', function () {

    expect(
        PlayerStatistics::calculatePercentage(
            4,
            5
        ) === 80.0
    );
});

test('Percentage is rounded to one decimal', function () {

    expect(
        PlayerStatistics::calculatePercentage(
            2,
            3
        ) === 66.7
    );
});

test('Perfect percentage returns 100', function () {

    expect(
        PlayerStatistics::calculatePercentage(
            5,
            5
        ) === 100.0
    );
});

test('Negative percentage values are rejected', function () {

    expectRejected(function () {

        PlayerStatistics::calculatePercentage(
            -1,
            5
        );
    });
});

test('Numerator cannot exceed denominator', function () {

    expectRejected(function () {

        PlayerStatistics::calculatePercentage(
            6,
            5
        );
    });
});

test('History limit accepts valid integers', function () {

    expect(
        PlayerStatistics::validateHistoryLimit(1)
            === 1
    );

    expect(
        PlayerStatistics::validateHistoryLimit(50)
            === 50
    );
});

test('History limit accepts numeric strings', function () {

    expect(
        PlayerStatistics::validateHistoryLimit('10')
            === 10
    );
});

test('Invalid history limits are rejected', function () {

    foreach ([0, -1, 51, 1.5, [], 'invalid'] as $limit) {

        expectRejected(function () use ($limit) {

            PlayerStatistics::validateHistoryLimit(
                $limit
            );
        });
    }
});

test('History limit rejects SQL injection', function () {

    expectRejected(function () {

        PlayerStatistics::validateHistoryLimit(
            '10; DROP TABLE users'
        );
    });
});

// Database integration tests.

try {

    $player = createTestPlayer(
        'Statistics Main Player'
    );

    $other = createTestPlayer(
        'Statistics Other Player'
    );

    $empty = createTestPlayer(
        'Statistics Empty Player'
    );

    $disabled = createTestPlayer(
        'Statistics Disabled Player',
        'disabled'
    );

    $abandonedOnly = createTestPlayer(
        'Statistics Abandoned Player'
    );

    $normalPuzzle = createTestPuzzle(
        4,
        'normal'
    );

    $easyPuzzle = createTestPuzzle(
        3,
        'easy'
    );

    $hardPuzzle = createTestPuzzle(
        6,
        'hard'
    );

    $first = createTestGame(
        $player,
        $normalPuzzle,
        [
            'elapsed_ms' => 60000,
            'moves' => 20,
            'invalid_moves' => 2,
            'hints_used' => 1,
            'undos_used' => 0,
            'score' => 800,
            'ended_at' => gmdate(
                'Y-m-d H:i:s',
                time() - 600
            )
        ]
    );

    $second = createTestGame(
        $player,
        $normalPuzzle,
        [
            'elapsed_ms' => 120000,
            'moves' => 40,
            'invalid_moves' => 4,
            'hints_used' => 2,
            'undos_used' => 1,
            'score' => 600,
            'ended_at' => gmdate(
                'Y-m-d H:i:s',
                time() - 500
            )
        ]
    );

    $third = createTestGame(
        $player,
        $easyPuzzle,
        [
            'elapsed_ms' => 30000,
            'moves' => 10,
            'invalid_moves' => 0,
            'hints_used' => 0,
            'undos_used' => 0,
            'score' => 900,
            'ended_at' => gmdate(
                'Y-m-d H:i:s',
                time() - 400
            )
        ]
    );

    $fourth = createTestGame(
        $player,
        $hardPuzzle,
        [
            'elapsed_ms' => 180000,
            'moves' => 60,
            'invalid_moves' => 6,
            'hints_used' => 1,
            'undos_used' => 1,
            'score' => 500,
            'ended_at' => gmdate(
                'Y-m-d H:i:s',
                time() - 300
            )
        ]
    );

    createTestGame(
        $player,
        $normalPuzzle,
        [
            'status' => 'abandoned',
            'elapsed_ms' => 45000,
            'moves' => 15,
            'invalid_moves' => 3,
            'hints_used' => 1,
            'undos_used' => 1,
            'score' => 0,
            'ended_at' => gmdate(
                'Y-m-d H:i:s',
                time() - 200
            )
        ]
    );

    createTestGame(
        $player,
        $normalPuzzle,
        [
            'status' => 'playing',
            'elapsed_ms' => 10000,
            'moves' => 5,
            'invalid_moves' => 10,
            'hints_used' => 2,
            'undos_used' => 2,
            'score' => 0
        ]
    );

    createTestGame(
        $other,
        $normalPuzzle,
        [
            'elapsed_ms' => 1000,
            'moves' => 1,
            'score' => 999999
        ]
    );

    createTestGame(
        $abandonedOnly,
        $normalPuzzle,
        [
            'status' => 'abandoned',
            'elapsed_ms' => 20000,
            'moves' => 5,
            'score' => 0
        ]
    );

    $overview = PlayerStatistics::getOverview(
        $player
    );

    $difficulty =
        PlayerStatistics::getDifficultyBreakdown(
            $player
        );

    $sizes =
        PlayerStatistics::getBoardSizeBreakdown(
            $player
        );

    $recent = PlayerStatistics::getRecentGames(
        $player
    );

    test(
        'Finished gameplay count is correct',
        function () use ($overview) {

            expect(
                $overview['games_played'] === 5
            );
        }
    );

    test(
        'Completed gameplay count is correct',
        function () use ($overview) {

            expect(
                $overview['games_completed'] === 4
            );
        }
    );

    test(
        'Abandoned gameplay count is correct',
        function () use ($overview) {

            expect(
                $overview['games_abandoned'] === 1
            );
        }
    );

    test(
        'Active gameplay is excluded',
        function () use ($overview) {

            expect(
                $overview['games_played'] ===
                $overview['games_completed'] +
                $overview['games_abandoned']
            );
        }
    );

    test(
        'Completion rate is correct',
        function () use ($overview) {

            expect(
                $overview['completion_rate'] === 80.0
            );
        }
    );

    test(
        'Best completion time is correct',
        function () use ($overview) {

            expect(
                $overview['best_time'] === 30000
            );
        }
    );

    test(
        'Average completion time is correct',
        function () use ($overview) {

            expect(
                $overview['average_time'] === 97500
            );
        }
    );

    test(
        'Best score is correct',
        function () use ($overview) {

            expect(
                $overview['best_score'] === 900
            );
        }
    );

    test(
        'Average score is correct',
        function () use ($overview) {

            expect(
                $overview['average_score'] === 700.0
            );
        }
    );

    test(
        'Fewest completed moves is correct',
        function () use ($overview) {

            expect(
                $overview['fewest_moves'] === 10
            );
        }
    );

    test(
        'Average completed moves is correct',
        function () use ($overview) {

            expect(
                $overview['average_moves'] === 32.5
            );
        }
    );

    test(
        'Total valid moves are correct',
        function () use ($overview) {

            expect(
                $overview['total_moves'] === 145
            );
        }
    );

    test(
        'Total invalid moves are correct',
        function () use ($overview) {

            expect(
                $overview['total_invalid_moves'] === 15
            );
        }
    );

    test(
        'Overall move accuracy is correct',
        function () use ($overview) {

            expect(
                $overview['move_accuracy'] === 90.6
            );
        }
    );

    test(
        'Total hint usage is correct',
        function () use ($overview) {

            expect(
                $overview['total_hints'] === 5
            );
        }
    );

    test(
        'Total undo usage is correct',
        function () use ($overview) {

            expect(
                $overview['total_undos'] === 3
            );
        }
    );

    test(
        'Total magic usage is correct',
        function () use ($overview) {

            expect(
                $overview['total_magic_used'] === 0
            );
        }
    );

    test(
        'Total finished gameplay time is correct',
        function () use ($overview) {

            expect(
                $overview['total_play_time'] === 435000
            );
        }
    );

    test(
        'Best time is formatted correctly',
        function () use ($overview) {

            expect(
                $overview['formatted_best_time']
                    === '00:30'
            );
        }
    );

    test(
        'Average time is formatted correctly',
        function () use ($overview) {

            expect(
                $overview['formatted_average_time']
                    === '01:37'
            );
        }
    );

    test(
        'All four difficulty categories exist',
        function () use ($difficulty) {

            expect(
                array_keys($difficulty) === [
                    'easy',
                    'normal',
                    'hard',
                    'expert'
                ]
            );
        }
    );

    test(
        'Normal difficulty counts are correct',
        function () use ($difficulty) {

            expect(
                $difficulty['normal']['games_played']
                    === 3
            );

            expect(
                $difficulty['normal']['games_completed']
                    === 2
            );

            expect(
                $difficulty['normal']['games_abandoned']
                    === 1
            );
        }
    );

    test(
        'Normal completion rate is correct',
        function () use ($difficulty) {

            expect(
                $difficulty['normal']['completion_rate']
                    === 66.7
            );
        }
    );

    test(
        'Normal difficulty averages are correct',
        function () use ($difficulty) {

            expect(
                $difficulty['normal']['average_time']
                    === 90000
            );

            expect(
                $difficulty['normal']['average_moves']
                    === 30.0
            );

            expect(
                $difficulty['normal']['average_score']
                    === 700.0
            );
        }
    );

    test(
        'Easy difficulty statistics are correct',
        function () use ($difficulty) {

            expect(
                $difficulty['easy']['games_completed']
                    === 1
            );

            expect(
                $difficulty['easy']['best_score']
                    === 900
            );
        }
    );

    test(
        'Hard difficulty statistics are correct',
        function () use ($difficulty) {

            expect(
                $difficulty['hard']['games_completed']
                    === 1
            );

            expect(
                $difficulty['hard']['best_time']
                    === 180000
            );
        }
    );

    test(
        'Unused difficulty has an empty category',
        function () use ($difficulty) {

            expect(
                $difficulty['expert']['games_played']
                    === 0
            );

            expect(
                $difficulty['expert']['best_time']
                    === null
            );
        }
    );

    test(
        'All five board size categories exist',
        function () use ($sizes) {

            expect(
                array_keys($sizes) === [
                    3, 4, 6, 8, 10
                ]
            );
        }
    );

    test(
        'Three by three statistics are correct',
        function () use ($sizes) {

            expect(
                $sizes[3]['games_completed'] === 1
            );

            expect(
                $sizes[3]['best_time'] === 30000
            );
        }
    );

    test(
        'Four by four statistics are correct',
        function () use ($sizes) {

            expect(
                $sizes[4]['games_played'] === 3
            );

            expect(
                $sizes[4]['games_completed'] === 2
            );
        }
    );

    test(
        'Six by six statistics are correct',
        function () use ($sizes) {

            expect(
                $sizes[6]['games_completed'] === 1
            );

            expect(
                $sizes[6]['best_score'] === 500
            );
        }
    );

    test(
        'Unused board sizes have empty categories',
        function () use ($sizes) {

            expect(
                $sizes[8]['games_played'] === 0
            );

            expect(
                $sizes[10]['games_played'] === 0
            );
        }
    );

    test(
        'Recent history contains completed games only',
        function () use ($recent) {

            expect(count($recent) === 4);
        }
    );

    test(
        'Recent history is ordered newest first',
        function () use (
            $recent,
            $first,
            $second,
            $third,
            $fourth
        ) {

            expect(
                array_column($recent, 'id') === [
                    $fourth,
                    $third,
                    $second,
                    $first
                ]
            );
        }
    );

    test(
        'Recent history limit is enforced',
        function () use ($player) {

            $games =
                PlayerStatistics::getRecentGames(
                    $player,
                    2
                );

            expect(count($games) === 2);
        }
    );

    test(
        'Recent history includes gameplay details',
        function () use ($recent) {

            expect(
                $recent[0]['difficulty'] === 'hard'
            );

            expect(
                $recent[0]['board_size'] === 6
            );

            expect(
                $recent[0]['score'] === 500
            );

            expect(
                $recent[0]['formatted_time']
                    === '03:00'
            );
        }
    );

    test(
        'Recent game accuracy is calculated',
        function () use ($recent) {

            expect(
                $recent[0]['move_accuracy'] === 90.9
            );
        }
    );

    test(
        'Player statistics exclude other accounts',
        function () use ($overview, $other) {

            $otherOverview =
                PlayerStatistics::getOverview(
                    $other
                );

            expect(
                $overview['best_score'] === 900
            );

            expect(
                $otherOverview['best_score']
                    === 999999
            );

            expect(
                $otherOverview['games_played'] === 1
            );
        }
    );

    test(
        'Recent history excludes other accounts',
        function () use ($other) {

            $games =
                PlayerStatistics::getRecentGames(
                    $other
                );

            expect(count($games) === 1);

            expect(
                $games[0]['score'] === 999999
            );
        }
    );

    test(
        'New player receives zero gameplay counts',
        function () use ($empty) {

            $data = PlayerStatistics::getOverview(
                $empty
            );

            expect($data['games_played'] === 0);

            expect($data['games_completed'] === 0);

            expect($data['games_abandoned'] === 0);

            expect($data['completion_rate'] === 0.0);
        }
    );

    test(
        'New player has no completion records',
        function () use ($empty) {

            $data = PlayerStatistics::getOverview(
                $empty
            );

            expect($data['best_time'] === null);

            expect($data['average_time'] === null);

            expect($data['best_score'] === null);

            expect($data['average_moves'] === null);

            expect(
                $data['formatted_best_time'] === '--:--'
            );
        }
    );

    test(
        'New player has empty recent history',
        function () use ($empty) {

            expect(
                PlayerStatistics::getRecentGames(
                    $empty
                ) === []
            );
        }
    );

    test(
        'Abandoned-only player has zero completion rate',
        function () use ($abandonedOnly) {

            $data = PlayerStatistics::getOverview(
                $abandonedOnly
            );

            expect($data['games_played'] === 1);

            expect($data['games_completed'] === 0);

            expect($data['games_abandoned'] === 1);

            expect($data['completion_rate'] === 0.0);

            expect($data['best_time'] === null);
        }
    );

    test(
        'Disabled player account is rejected',
        function () use ($disabled) {

            expectRejected(function () use ($disabled) {

                PlayerStatistics::getOverview(
                    $disabled
                );
            });
        }
    );

    test(
        'Invalid player identifier is rejected',
        function () {

            expectRejected(function () {

                PlayerStatistics::getOverview(0);
            });
        }
    );

    test(
        'Complete statistics report is returned',
        function () use ($player) {

            $report = PlayerStatistics::getReport(
                $player
            );

            expect(isset($report['overview']));

            expect(
                count(
                    $report['difficulty_breakdown']
                ) === 4
            );

            expect(
                count(
                    $report['board_size_breakdown']
                ) === 5
            );

            expect(
                count($report['recent_games']) === 4
            );
        }
    );

    test(
        'Report respects the recent history limit',
        function () use ($player) {

            $report = PlayerStatistics::getReport(
                $player,
                1
            );

            expect(
                count($report['recent_games']) === 1
            );

            expect(
                $report['overview']['games_played']
                    === 5
            );
        }
    );

    test(
        'Private account information is not returned',
        function () use ($player) {

            $report = PlayerStatistics::getReport(
                $player
            );

            $game = $report['recent_games'][0];

            foreach ([
                'email',
                'password_hash',
                'client_session_id',
                'initial_board',
                'final_board'
            ] as $field) {

                expect(
                    !array_key_exists($field, $game)
                );
            }
        }
    );

    test(
        'Statistics remain consistent across queries',
        function () use ($player) {

            $first = PlayerStatistics::getReport(
                $player
            );

            $second = PlayerStatistics::getReport(
                $player
            );

            expect($first === $second);
        }
    );

    test(
        'Difficulty totals match overall statistics',
        function () use ($difficulty, $overview) {

            expect(
                array_sum(
                    array_column(
                        $difficulty,
                        'games_played'
                    )
                ) === $overview['games_played']
            );

            expect(
                array_sum(
                    array_column(
                        $difficulty,
                        'games_completed'
                    )
                ) === $overview['games_completed']
            );
        }
    );

    test(
        'Board size totals match overall statistics',
        function () use ($sizes, $overview) {

            expect(
                array_sum(
                    array_column(
                        $sizes,
                        'games_played'
                    )
                ) === $overview['games_played']
            );

            expect(
                array_sum(
                    array_column(
                        $sizes,
                        'games_completed'
                    )
                ) === $overview['games_completed']
            );
        }
    );

} catch (Throwable $error) {

    $failed++;

    echo "\nDatabase test setup failed:\n";

    echo $error->getMessage() . "\n";

} finally {

    try {

        cleanupTestData();

        echo "\nTemporary test data removed.\n";

    } catch (Throwable $error) {

        $failed++;

        echo "\nTest cleanup failed:\n";

        echo $error->getMessage() . "\n";
    }
}

echo "\n========================================\n";

echo "Tests executed: {$total}\n";

echo "Passed: {$passed}\n";

echo "Failed: {$failed}\n";

if ($failed === 0 && $total === 61) {

    echo "All player statistics tests passed!\n";

    exit(0);
}

exit(1);