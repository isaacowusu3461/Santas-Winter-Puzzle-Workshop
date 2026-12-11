<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/leaderboard.php';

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
 * Create temporary accounts for leaderboard testing.
 */
function createTestPlayer(
    string $label,
    string $status = 'active'
): int {

    global $testUsers;

    $suffix = bin2hex(random_bytes(8));

    $username = 'lb_' . $suffix;

    $email = $username . '@example.test';

    $userId = Database::transaction(
        function (PDO $pdo) use (
            $username,
            $email,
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
                $email,
                password_hash(
                    'LeaderboardTest123!',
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

    // Move the last numbered tile into the empty space.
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
 * Insert controlled gameplay records.
 *
 * These are test fixtures rather than actual
 * gameplay attempts.
 */
function createTestGame(
    int $userId,
    int $puzzleId,
    int $size,
    string $difficulty,
    int $score,
    int $time,
    int $moves,
    string $status = 'completed'
): int {

    $puzzle = Database::query(
        'SELECT initial_board, solution_board
         FROM puzzle_configurations
         WHERE id = ?',
        [$puzzleId]
    )->fetch();

    if ($puzzle === false) {

        throw new RuntimeException(
            'Test puzzle does not exist.'
        );
    }

    $startedAt = gmdate(
        'Y-m-d H:i:s',
        time() - max(1, (int) ceil($time / 1000))
    );

    $endedAt = $status === 'playing'
        ? null
        : gmdate('Y-m-d H:i:s');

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
            $size,
            $difficulty,
            $score,
            $time,
            $moves,
            $status,
            $puzzle,
            $finalBoard,
            $startedAt,
            $endedAt,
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
                    score,
                    difficulty_reason,
                    started_at,
                    ended_at,
                    end_reason
                ) VALUES (
                    ?, ?, ?, ?, ?, ?,
                    ?, ?, ?, ?, ?, ?,
                    ?, ?, ?, ?, ?, ?,
                    ?, ?
                )'
            );

            $statement->execute([
                'lb_' . bin2hex(random_bytes(16)),
                $userId,
                $puzzleId,
                $size,
                'workshop',
                'numbers',
                $difficulty,
                $status,
                $puzzle['initial_board'],
                $finalBoard,
                $time,
                $moves,
                0,
                0,
                0,
                $score,
                'Leaderboard test fixture.',
                $startedAt,
                $endedAt,
                $endReason
            ]);

            return (int) $pdo->lastInsertId();
        }
    );
}

function findPlayer(
    array $rankings,
    int $userId
): ?array {

    foreach ($rankings as $entry) {

        if ($entry['user_id'] === $userId) {

            return $entry;
        }
    }

    return null;
}

/**
 * Remove temporary test accounts and puzzles.
 *
 * Deleting users also removes their gameplay
 * sessions through the existing foreign keys.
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

echo "Santa's Workshop Leaderboard Tests\n";

echo "=================================\n\n";

// Filter validation tests.

test('Default leaderboard filters', function () {

    $filters = Leaderboard::validateFilters();

    expect($filters['board_size'] === 4);

    expect($filters['difficulty'] === 'normal');

    expect($filters['ranking'] === 'score');

    expect($filters['limit'] === 50);
});

test('All supported board sizes', function () {

    foreach ([3, 4, 6, 8, 10] as $size) {

        $filters = Leaderboard::validateFilters([
            'board_size' => $size
        ]);

        expect($filters['board_size'] === $size);
    }
});

test('String board size is normalized', function () {

    $filters = Leaderboard::validateFilters([
        'board_size' => '6'
    ]);

    expect($filters['board_size'] === 6);
});

test('All board sizes filter', function () {

    $filters = Leaderboard::validateFilters([
        'board_size' => 'all'
    ]);

    expect($filters['board_size'] === 'all');
});

test('Unsupported board size is rejected', function () {

    expectRejected(function () {

        Leaderboard::validateFilters([
            'board_size' => 5
        ]);
    });
});

test('Invalid board size type is rejected', function () {

    expectRejected(function () {

        Leaderboard::validateFilters([
            'board_size' => [4]
        ]);
    });
});

test('All supported difficulties', function () {

    foreach ([
        'easy',
        'normal',
        'hard',
        'expert'
    ] as $difficulty) {

        $filters = Leaderboard::validateFilters([
            'difficulty' => $difficulty
        ]);

        expect(
            $filters['difficulty'] === $difficulty
        );
    }
});

test('All difficulties filter', function () {

    $filters = Leaderboard::validateFilters([
        'difficulty' => 'all'
    ]);

    expect($filters['difficulty'] === 'all');
});

test('Invalid difficulty is rejected', function () {

    expectRejected(function () {

        Leaderboard::validateFilters([
            'difficulty' => 'impossible'
        ]);
    });
});

test('All supported ranking types', function () {

    foreach (['score', 'time', 'moves'] as $ranking) {

        $filters = Leaderboard::validateFilters([
            'ranking' => $ranking
        ]);

        expect($filters['ranking'] === $ranking);
    }
});

test('Invalid ranking type is rejected', function () {

    expectRejected(function () {

        Leaderboard::validateFilters([
            'ranking' => 'unknown'
        ]);
    });
});

test('SQL injection in board size is rejected', function () {

    expectRejected(function () {

        Leaderboard::validateFilters([
            'board_size' => '4 OR 1=1'
        ]);
    });
});

test('SQL injection in difficulty is rejected', function () {

    expectRejected(function () {

        Leaderboard::validateFilters([
            'difficulty' => "' OR '1'='1"
        ]);
    });
});

test('SQL injection in ranking is rejected', function () {

    expectRejected(function () {

        Leaderboard::validateFilters([
            'ranking' => 'score DESC; DROP TABLE users'
        ]);
    });
});

test('Minimum and maximum limits are accepted', function () {

    expect(
        Leaderboard::validateFilters([
            'limit' => 1
        ])['limit'] === 1
    );

    expect(
        Leaderboard::validateFilters([
            'limit' => 100
        ])['limit'] === 100
    );
});

test('Invalid limits are rejected', function () {

    foreach ([0, -1, 101, 'invalid', 2.5] as $limit) {

        expectRejected(function () use ($limit) {

            Leaderboard::validateFilters([
                'limit' => $limit
            ]);
        });
    }
});

// Ranking order and formatting tests.

test('Score ranking uses descending scores', function () {

    expect(
        str_starts_with(
            Leaderboard::getRankingOrder('score'),
            'score DESC'
        )
    );
});

test('Time ranking uses ascending elapsed time', function () {

    expect(
        str_starts_with(
            Leaderboard::getRankingOrder('time'),
            'elapsed_ms ASC'
        )
    );
});

test('Move ranking uses ascending move counts', function () {

    expect(
        str_starts_with(
            Leaderboard::getRankingOrder('moves'),
            'moves ASC'
        )
    );
});

test('Missing elapsed time is formatted', function () {

    expect(
        Leaderboard::formatTime(null) === '--:--'
    );
});

test('Zero elapsed time is formatted', function () {

    expect(
        Leaderboard::formatTime(0) === '00:00'
    );
});

test('Minutes and seconds are formatted', function () {

    expect(
        Leaderboard::formatTime(125000) === '02:05'
    );
});

test('Long durations include hours', function () {

    expect(
        Leaderboard::formatTime(3661000)
            === '01:01:01'
    );
});

test('Negative elapsed time is rejected', function () {

    expectRejected(function () {

        Leaderboard::formatTime(-1000);
    });
});

// Database integration tests.

try {

    $filters = [
        'board_size' => 4,
        'difficulty' => 'normal',
        'ranking' => 'score',
        'limit' => 100
    ];

    // Capture existing totals so tests work even when
    // the development database contains real players.
    $before = Leaderboard::getSummary($filters);

    $alice = createTestPlayer('Leaderboard Alice');

    $bob = createTestPlayer('Leaderboard Bob');

    $charlie = createTestPlayer('Leaderboard Charlie');

    $disabled = createTestPlayer(
        'Leaderboard Disabled',
        'disabled'
    );

    $abandoned = createTestPlayer(
        'Leaderboard Abandoned'
    );

    $playing = createTestPlayer(
        'Leaderboard Playing'
    );

    $empty = createTestPlayer(
        'Leaderboard Empty'
    );

    $normalPuzzle = createTestPuzzle(4, 'normal');

    $hardPuzzle = createTestPuzzle(4, 'hard');

    $smallPuzzle = createTestPuzzle(3, 'normal');

    $aliceScoreGame = createTestGame(
        $alice,
        $normalPuzzle,
        4,
        'normal',
        1000000,
        90000,
        40
    );

    $aliceTimeGame = createTestGame(
        $alice,
        $normalPuzzle,
        4,
        'normal',
        900000,
        1000,
        30
    );

    $aliceMoveGame = createTestGame(
        $alice,
        $normalPuzzle,
        4,
        'normal',
        800000,
        60000,
        1
    );

    createTestGame(
        $bob,
        $normalPuzzle,
        4,
        'normal',
        950000,
        2000,
        20
    );

    createTestGame(
        $charlie,
        $normalPuzzle,
        4,
        'normal',
        850000,
        3000,
        10
    );

    createTestGame(
        $disabled,
        $normalPuzzle,
        4,
        'normal',
        2000000,
        1000,
        1
    );

    createTestGame(
        $abandoned,
        $normalPuzzle,
        4,
        'normal',
        2000000,
        1000,
        1,
        'abandoned'
    );

    createTestGame(
        $playing,
        $normalPuzzle,
        4,
        'normal',
        2000000,
        1000,
        1,
        'playing'
    );

    createTestGame(
        $alice,
        $hardPuzzle,
        4,
        'hard',
        1100000,
        50000,
        25
    );

    createTestGame(
        $alice,
        $smallPuzzle,
        3,
        'normal',
        1200000,
        40000,
        15
    );

    test(
        'Completed games appear in leaderboard',
        function () use ($alice, $filters) {

            expect(
                Leaderboard::getPlayerRank(
                    $alice,
                    $filters
                ) !== null
            );
        }
    );

    test(
        'Abandoned games are excluded',
        function () use ($abandoned, $filters) {

            expect(
                Leaderboard::getPlayerRank(
                    $abandoned,
                    $filters
                ) === null
            );
        }
    );

    test(
        'Unfinished games are excluded',
        function () use ($playing, $filters) {

            expect(
                Leaderboard::getPlayerRank(
                    $playing,
                    $filters
                ) === null
            );
        }
    );

    test(
        'Disabled accounts are excluded',
        function () use ($disabled, $filters) {

            expect(
                Leaderboard::getPlayerRank(
                    $disabled,
                    $filters
                ) === null
            );
        }
    );

    test(
        'Players without completed games are unranked',
        function () use ($empty, $filters) {

            expect(
                Leaderboard::getPlayerRank(
                    $empty,
                    $filters
                ) === null
            );
        }
    );

    test(
        'Each player appears only once',
        function () use ($filters) {

            $rankings = Leaderboard::getRankings(
                $filters
            );

            $ids = array_column(
                $rankings,
                'user_id'
            );

            expect(
                count($ids) === count(
                    array_unique($ids)
                )
            );
        }
    );

    test(
        'Highest scoring attempt is selected',
        function () use (
            $alice,
            $aliceScoreGame,
            $filters
        ) {

            $entry = Leaderboard::getPlayerRank(
                $alice,
                $filters
            );

            expect(
                $entry['session_id'] === $aliceScoreGame
            );
        }
    );

    test(
        'Fastest attempt is selected',
        function () use (
            $alice,
            $aliceTimeGame,
            $filters
        ) {

            $filters['ranking'] = 'time';

            $entry = Leaderboard::getPlayerRank(
                $alice,
                $filters
            );

            expect(
                $entry['session_id'] === $aliceTimeGame
            );
        }
    );

    test(
        'Fewest-move attempt is selected',
        function () use (
            $alice,
            $aliceMoveGame,
            $filters
        ) {

            $filters['ranking'] = 'moves';

            $entry = Leaderboard::getPlayerRank(
                $alice,
                $filters
            );

            expect(
                $entry['session_id'] === $aliceMoveGame
            );
        }
    );

    test(
        'Players are ranked by score',
        function () use (
            $alice,
            $bob,
            $charlie,
            $filters
        ) {

            $a = Leaderboard::getPlayerRank(
                $alice,
                $filters
            );

            $b = Leaderboard::getPlayerRank(
                $bob,
                $filters
            );

            $c = Leaderboard::getPlayerRank(
                $charlie,
                $filters
            );

            expect($a['rank'] < $b['rank']);

            expect($b['rank'] < $c['rank']);
        }
    );

    test(
        'Players are ranked by completion time',
        function () use (
            $alice,
            $bob,
            $charlie,
            $filters
        ) {

            $filters['ranking'] = 'time';

            $a = Leaderboard::getPlayerRank(
                $alice,
                $filters
            );

            $b = Leaderboard::getPlayerRank(
                $bob,
                $filters
            );

            $c = Leaderboard::getPlayerRank(
                $charlie,
                $filters
            );

            expect($a['rank'] < $b['rank']);

            expect($b['rank'] < $c['rank']);
        }
    );

    test(
        'Players are ranked by fewest moves',
        function () use (
            $alice,
            $bob,
            $charlie,
            $filters
        ) {

            $filters['ranking'] = 'moves';

            $a = Leaderboard::getPlayerRank(
                $alice,
                $filters
            );

            $b = Leaderboard::getPlayerRank(
                $bob,
                $filters
            );

            $c = Leaderboard::getPlayerRank(
                $charlie,
                $filters
            );

            expect($a['rank'] < $c['rank']);

            expect($c['rank'] < $b['rank']);
        }
    );

    test(
        'Board size filter is applied',
        function () use ($alice, $filters) {

            $filters['board_size'] = 3;

            $entry = Leaderboard::getPlayerRank(
                $alice,
                $filters
            );

            expect($entry['board_size'] === 3);

            expect($entry['score'] === 1200000);
        }
    );

    test(
        'Difficulty filter is applied',
        function () use ($alice, $filters) {

            $filters['difficulty'] = 'hard';

            $entry = Leaderboard::getPlayerRank(
                $alice,
                $filters
            );

            expect($entry['difficulty'] === 'hard');

            expect($entry['score'] === 1100000);
        }
    );

    test(
        'All sizes and difficulties are supported',
        function () use ($alice, $filters) {

            $filters['board_size'] = 'all';

            $filters['difficulty'] = 'all';

            $entry = Leaderboard::getPlayerRank(
                $alice,
                $filters
            );

            expect($entry['score'] === 1200000);
        }
    );

    test(
        'Leaderboard limit is enforced',
        function () use ($filters) {

            $filters['limit'] = 1;

            $rankings = Leaderboard::getRankings(
                $filters
            );

            expect(count($rankings) === 1);
        }
    );

    test(
        'Player rank is independent of display limit',
        function () use ($bob, $filters) {

            $original = Leaderboard::getPlayerRank(
                $bob,
                $filters
            );

            $filters['limit'] = 1;

            $limited = Leaderboard::getPlayerRank(
                $bob,
                $filters
            );

            expect(
                $original['rank'] === $limited['rank']
            );

            expect($limited['rank'] > 1);
        }
    );

    test(
        'Summary counts distinct eligible players',
        function () use ($before, $filters) {

            $summary = Leaderboard::getSummary(
                $filters
            );

            expect(
                $summary['total_players'] ===
                $before['total_players'] + 3
            );
        }
    );

    test(
        'Summary counts eligible completed games',
        function () use ($before, $filters) {

            $summary = Leaderboard::getSummary(
                $filters
            );

            expect(
                $summary['completed_games'] ===
                $before['completed_games'] + 5
            );
        }
    );

    test(
        'Summary returns the highest score',
        function () use ($before, $filters) {

            $summary = Leaderboard::getSummary(
                $filters
            );

            expect(
                $summary['highest_score'] === max(
                    $before['highest_score'] ?? 0,
                    1000000
                )
            );
        }
    );

    test(
        'Summary returns the fastest completion time',
        function () use ($before, $filters) {

            $summary = Leaderboard::getSummary(
                $filters
            );

            expect(
                $summary['fastest_time'] === min(
                    $before['fastest_time'] ?? 1000,
                    1000
                )
            );
        }
    );

    test(
        'Summary returns the fewest moves',
        function () use ($filters) {

            $summary = Leaderboard::getSummary(
                $filters
            );

            expect($summary['fewest_moves'] === 1);
        }
    );

    test(
        'Private account information is not returned',
        function () use ($alice, $filters) {

            $entry = Leaderboard::getPlayerRank(
                $alice,
                $filters
            );

            expect(
                !array_key_exists('email', $entry)
            );

            expect(
                !array_key_exists(
                    'password_hash',
                    $entry
                )
            );

            expect(
                !array_key_exists(
                    'initial_board',
                    $entry
                )
            );

            expect(
                !array_key_exists(
                    'client_session_id',
                    $entry
                )
            );
        }
    );

    test(
        'Numeric leaderboard values are normalized',
        function () use ($alice, $filters) {

            $entry = Leaderboard::getPlayerRank(
                $alice,
                $filters
            );

            foreach ([
                'rank',
                'user_id',
                'session_id',
                'board_size',
                'elapsed_ms',
                'moves',
                'score'
            ] as $field) {

                expect(
                    is_int($entry[$field]),
                    "{$field} must be an integer."
                );
            }
        }
    );

    test(
        'Authenticated player entry is identified',
        function () use ($alice, $filters) {

            $result = Leaderboard::getLeaderboard(
                $filters,
                $alice
            );

            expect(
                $result['player_rank']['user_id']
                    === $alice
            );

            foreach ($result['rankings'] as $entry) {

                expect(
                    $entry['is_current_player'] ===
                    ($entry['user_id'] === $alice)
                );
            }
        }
    );

    test(
        'Guest leaderboard has no current player',
        function () use ($filters) {

            $result = Leaderboard::getLeaderboard(
                $filters
            );

            expect($result['player_rank'] === null);

            foreach ($result['rankings'] as $entry) {

                expect(
                    $entry['is_current_player'] === false
                );
            }
        }
    );

    test(
        'Equal scores are resolved using completion time',
        function () use (
            $alice,
            $bob,
            $normalPuzzle,
            $filters
        ) {

            createTestGame(
                $bob,
                $normalPuzzle,
                4,
                'normal',
                1000000,
                50000,
                50
            );

            $a = Leaderboard::getPlayerRank(
                $alice,
                $filters
            );

            $b = Leaderboard::getPlayerRank(
                $bob,
                $filters
            );

            expect($a['score'] === $b['score']);

            expect($b['rank'] < $a['rank']);
        }
    );

    test(
        'Identical performance uses deterministic ordering',
        function () use (
            $normalPuzzle,
            $filters
        ) {

            $first = createTestPlayer(
                'Leaderboard Tie First'
            );

            $second = createTestPlayer(
                'Leaderboard Tie Second'
            );

            createTestGame(
                $first,
                $normalPuzzle,
                4,
                'normal',
                1500000,
                15000,
                10
            );

            createTestGame(
                $second,
                $normalPuzzle,
                4,
                'normal',
                1500000,
                15000,
                10
            );

            $a = Leaderboard::getPlayerRank(
                $first,
                $filters
            );

            $b = Leaderboard::getPlayerRank(
                $second,
                $filters
            );

            expect($a['rank'] < $b['rank']);
        }
    );

    test(
        'Invalid player identifier is rejected',
        function () {

            expectRejected(function () {

                Leaderboard::getPlayerRank(0);
            });
        }
    );

    test(
        'Repeated leaderboard queries are consistent',
        function () use ($filters) {

            $first = Leaderboard::getRankings(
                $filters
            );

            $second = Leaderboard::getRankings(
                $filters
            );

            expect($first === $second);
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

echo "\n=================================\n";

echo "Tests executed: {$total}\n";

echo "Passed: {$passed}\n";

echo "Failed: {$failed}\n";

if ($failed === 0 && $total === 54) {

    echo "All leaderboard tests passed!\n";

    exit(0);
}

exit(1);