<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('This test must be run from the command line.');
}

$passed = 0;
$failed = 0;

// Run a test and record its result.
function test(string $name, callable $callback): void
{
    global $passed, $failed;

    try {
        $callback();

        $passed++;

        echo "PASS: {$name}\n";

    } catch (Throwable $error) {
        $failed++;

        echo "FAIL: {$name}\n";
        echo $error->getMessage() . "\n";
    }
}

// Check whether a condition is true.
function expect(
    bool $condition,
    string $message = 'Assertion failed.'
): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

// Check whether a database operation is rejected.
function expectDatabaseError(callable $callback): void
{
    try {
        $callback();

    } catch (PDOException $error) {

        return;
    }

    throw new RuntimeException(
        'Expected a database constraint error.'
    );
}

// Create a unique temporary user.
function createTestUser(): int
{
    $suffix = bin2hex(random_bytes(8));

    Database::query(
        'INSERT INTO users
            (username, email, password_hash)
         VALUES (?, ?, ?)',
        [
            'test_' . $suffix,
            $suffix . '@example.test',
            password_hash(
                'TemporaryPassword123!',
                PASSWORD_DEFAULT
            )
        ]
    );

    return (int) Database::connect()->lastInsertId();
}

// Run a database test inside a rolled-back transaction.
function temporaryTest(callable $callback): void
{
    $connection = Database::connect();

    $connection->beginTransaction();

    try {
        $callback($connection);

    } finally {
        if ($connection->inTransaction()) {
            $connection->rollBack();
        }
    }
}

// Create a valid temporary puzzle configuration.
function createTestPuzzle(): int
{
    $initial = [
        1, 2, 3, 4,
        5, 6, 7, 8,
        9, 10, 11, 12,
        13, 14, 0, 15
    ];

    $solution = [
        1, 2, 3, 4,
        5, 6, 7, 8,
        9, 10, 11, 12,
        13, 14, 15, 0
    ];

    Database::query(
        'INSERT INTO puzzle_configurations
            (
                board_size,
                theme,
                difficulty,
                initial_board,
                solution_board,
                shuffle_steps
            )
         VALUES (?, ?, ?, ?, ?, ?)',
        [
            4,
            'workshop',
            'normal',
            json_encode($initial),
            json_encode($solution),
            1
        ]
    );

    return (int) Database::connect()->lastInsertId();
}

// T1: Verify the PDO MySQL driver.
test('T1 - PDO MySQL driver is available', function () {

    expect(
        in_array('mysql', PDO::getAvailableDrivers(), true)
    );
});

// T2: Verify database connectivity.
test('T2 - Database connection succeeds', function () {

    expect(Database::isConnected());
});

// T3: Verify the shared connection.
test('T3 - PDO connection is reused', function () {

    expect(
        Database::connect() === Database::connect()
    );
});

// T4: Verify native prepared statements.
test('T4 - Native prepared statements are enabled', function () {

    $value = Database::connect()->getAttribute(
        PDO::ATTR_EMULATE_PREPARES
    );

    expect((bool) $value === false);
});

// T5: Verify database character encoding.
test('T5 - Database connection uses utf8mb4', function () {

    $result = Database::query(
        'SELECT @@character_set_connection AS charset'
    )->fetch();

    expect($result['charset'] === 'utf8mb4');
});

// T6: Verify all required tables.
test('T6 - All 17 required tables exist', function () {

    $expected = [
        'users',
        'user_profiles',
        'user_preferences',
        'puzzle_configurations',
        'game_sessions',
        'game_moves',
        'achievements',
        'user_achievements',
        'gift_transactions',
        'magic_transactions',
        'story_chapters',
        'user_story_progress',
        'friendships',
        'challenges',
        'collaborative_games',
        'collaborative_members',
        'difficulty_predictions'
    ];

    $tables = Database::query(
        'SHOW TABLES'
    )->fetchAll(PDO::FETCH_COLUMN);

    foreach ($expected as $table) {
        expect(
            in_array($table, $tables, true),
            "Missing table: {$table}"
        );
    }
});

// T7: Verify seeded achievements.
test('T7 - Initial achievements exist', function () {

    $result = Database::query(
        'SELECT COUNT(*) AS total FROM achievements'
    )->fetch();

    expect((int) $result['total'] >= 8);
});

// T8: Verify seeded story chapters.
test('T8 - Initial story chapters exist', function () {

    $result = Database::query(
        'SELECT COUNT(*) AS total FROM story_chapters'
    )->fetch();

    expect((int) $result['total'] >= 4);
});

// T9: Verify branching story choices.
test('T9 - Story branching choices are stored', function () {

    $chapter = Database::query(
        'SELECT choices_json
         FROM story_chapters
         WHERE chapter_code = ?',
        ['missing_gifts']
    )->fetch();

    expect($chapter !== false);

    $choices = json_decode(
        $chapter['choices_json'],
        true,
        512,
        JSON_THROW_ON_ERROR
    );

    expect(count($choices) === 2);

    expect(
        $choices[0]['next'] === 'village_rescue'
    );

    expect(
        $choices[1]['next'] === 'winter_journey'
    );
});

// T10: Verify user creation.
test('T10 - User records can be created', function () {

    temporaryTest(function () {

        $userId = createTestUser();

        expect($userId > 0);

        $user = Database::query(
            'SELECT * FROM users WHERE id = ?',
            [$userId]
        )->fetch();

        expect($user !== false);

        expect(
            password_verify(
                'TemporaryPassword123!',
                $user['password_hash']
            )
        );
    });
});

// T11: Reject duplicate email addresses.
test('T11 - Duplicate emails are rejected', function () {

    temporaryTest(function () {

        $userId = createTestUser();

        $user = Database::query(
            'SELECT email FROM users WHERE id = ?',
            [$userId]
        )->fetch();

        expectDatabaseError(function () use ($user) {

            Database::query(
                'INSERT INTO users
                    (username, email, password_hash)
                 VALUES (?, ?, ?)',
                [
                    'duplicate_' . bin2hex(random_bytes(5)),
                    $user['email'],
                    'temporary_hash'
                ]
            );
        });
    });
});

// T12: Reject duplicate usernames.
test('T12 - Duplicate usernames are rejected', function () {

    temporaryTest(function () {

        $userId = createTestUser();

        $user = Database::query(
            'SELECT username FROM users WHERE id = ?',
            [$userId]
        )->fetch();

        expectDatabaseError(function () use ($user) {

            Database::query(
                'INSERT INTO users
                    (username, email, password_hash)
                 VALUES (?, ?, ?)',
                [
                    $user['username'],
                    bin2hex(random_bytes(8)) . '@example.test',
                    'temporary_hash'
                ]
            );
        });
    });
});

// T13: Verify profile creation.
test('T13 - Player profiles can be created', function () {

    temporaryTest(function () {

        $userId = createTestUser();

        Database::query(
            'INSERT INTO user_profiles
                (user_id, display_name)
             VALUES (?, ?)',
            [$userId, 'Test Player']
        );

        $profile = Database::query(
            'SELECT * FROM user_profiles WHERE user_id = ?',
            [$userId]
        )->fetch();

        expect($profile !== false);

        expect((int) $profile['player_level'] === 1);

        expect((int) $profile['experience_points'] === 0);
    });
});

// T14: Verify default player preferences.
test('T14 - Default player preferences are correct', function () {

    temporaryTest(function () {

        $userId = createTestUser();

        Database::query(
            'INSERT INTO user_preferences (user_id)
             VALUES (?)',
            [$userId]
        );

        $preferences = Database::query(
            'SELECT * FROM user_preferences
             WHERE user_id = ?',
            [$userId]
        )->fetch();

        expect($preferences['theme'] === 'workshop');

        expect($preferences['visual_mode'] === 'numbers');

        expect($preferences['display_mode'] === 'day');

        expect((int) $preferences['preferred_board_size'] === 4);

        expect((int) $preferences['music_enabled'] === 0);

        expect((int) $preferences['volume'] === 40);
    });
});

// T15: Verify foreign key enforcement.
test('T15 - Invalid profile references are rejected', function () {

    temporaryTest(function () {

        expectDatabaseError(function () {

            Database::query(
                'INSERT INTO user_profiles
                    (user_id, display_name)
                 VALUES (?, ?)',
                [0, 'Invalid Player']
            );
        });
    });
});

// T16: Verify puzzle configuration storage.
test('T16 - Puzzle configurations can be stored', function () {

    temporaryTest(function () {

        $puzzleId = createTestPuzzle();

        $puzzle = Database::query(
            'SELECT * FROM puzzle_configurations
             WHERE id = ?',
            [$puzzleId]
        )->fetch();

        $board = json_decode(
            $puzzle['initial_board'],
            true
        );

        expect((int) $puzzle['board_size'] === 4);

        expect(count($board) === 16);

        expect($board[14] === 0);

        expect($board[15] === 15);
    });
});

// T17: Reject unsupported board sizes.
test('T17 - Unsupported board sizes are rejected', function () {

    temporaryTest(function () {

        $userId = createTestUser();

        expectDatabaseError(function () use ($userId) {

            Database::query(
                'INSERT INTO user_preferences
                    (user_id, preferred_board_size)
                 VALUES (?, ?)',
                [$userId, 5]
            );
        });
    });
});

// T18: Verify completed and abandoned session filtering.
test('T18 - Abandoned games are excluded from completed history',
    function () {

        temporaryTest(function () {

            $userId = createTestUser();

            $puzzleId = createTestPuzzle();

            $board = json_encode([
                1, 2, 3, 4,
                5, 6, 7, 8,
                9, 10, 11, 12,
                13, 14, 0, 15
            ]);

            $solution = json_encode([
                1, 2, 3, 4,
                5, 6, 7, 8,
                9, 10, 11, 12,
                13, 14, 15, 0
            ]);

            for ($i = 1; $i <= 4; $i++) {

                $status = $i <= 3
                    ? 'completed'
                    : 'abandoned';

                Database::query(
                    'INSERT INTO game_sessions
                        (
                            client_session_id,
                            user_id,
                            puzzle_id,
                            board_size,
                            status,
                            initial_board,
                            final_board,
                            elapsed_ms,
                            moves,
                            ended_at
                        )
                     VALUES (
                        ?, ?, ?, ?, ?, ?, ?, ?, ?,
                        CURRENT_TIMESTAMP
                     )',
                    [
                        bin2hex(random_bytes(16)),
                        $userId,
                        $puzzleId,
                        4,
                        $status,
                        $board,
                        $status === 'completed'
                            ? $solution
                            : $board,
                        $i * 10000,
                        $i <= 3 ? 1 : 0
                    ]
                );
            }

            $result = Database::query(
                "SELECT COUNT(*) AS total,
                        AVG(elapsed_ms) AS average_time
                 FROM game_sessions
                 WHERE user_id = ?
                 AND status = 'completed'",
                [$userId]
            )->fetch();

            expect((int) $result['total'] === 3);

            expect(
                (float) $result['average_time'] === 20000.0
            );
        });
    }
);

// T19: Verify prepared statement injection protection.
test('T19 - Prepared statements treat SQL input as data',
    function () {

        temporaryTest(function () {

            $userId = createTestUser();

            $result = Database::query(
                'SELECT id FROM users WHERE email = ?',
                ["' OR 1=1 -- "]
            )->fetchAll();

            expect(count($result) === 0);

            $user = Database::query(
                'SELECT id FROM users WHERE id = ?',
                [$userId]
            )->fetch();

            expect($user !== false);
        });
    }
);

// T20: Verify automatic transaction rollback.
test('T20 - Failed transactions are rolled back', function () {

    $userId = null;

    try {

        Database::transaction(
            function () use (&$userId) {

                $userId = createTestUser();

                throw new RuntimeException(
                    'Intentional rollback test.'
                );
            }
        );

    } catch (RuntimeException $error) {

        expect(
            $error->getMessage() ===
                'Intentional rollback test.'
        );
    }

    expect($userId !== null);

    $result = Database::query(
        'SELECT id FROM users WHERE id = ?',
        [$userId]
    )->fetch();

    expect($result === false);
});

// T21: Verify cascading profile deletion.
test('T21 - Deleting a user removes the related profile',
    function () {

        temporaryTest(function () {

            $userId = createTestUser();

            Database::query(
                'INSERT INTO user_profiles
                    (user_id, display_name)
                 VALUES (?, ?)',
                [$userId, 'Temporary Player']
            );

            Database::query(
                'DELETE FROM users WHERE id = ?',
                [$userId]
            );

            $profile = Database::query(
                'SELECT user_id FROM user_profiles
                 WHERE user_id = ?',
                [$userId]
            )->fetch();

            expect($profile === false);
        });
    }
);

// T22: Prevent duplicate achievement rewards.
test('T22 - Duplicate achievements are rejected', function () {

    temporaryTest(function () {

        $userId = createTestUser();

        $achievement = Database::query(
            'SELECT id FROM achievements
             WHERE achievement_code = ?',
            ['first_puzzle']
        )->fetch();

        expect($achievement !== false);

        $achievementId = (int) $achievement['id'];

        Database::query(
            'INSERT INTO user_achievements
                (user_id, achievement_id)
             VALUES (?, ?)',
            [$userId, $achievementId]
        );

        expectDatabaseError(
            function () use ($userId, $achievementId) {

                Database::query(
                    'INSERT INTO user_achievements
                        (user_id, achievement_id)
                     VALUES (?, ?)',
                    [$userId, $achievementId]
                );
            }
        );
    });
});

// T23: Prevent duplicate gift transactions.
test('T23 - Duplicate gift transactions are rejected',
    function () {

        temporaryTest(function () {

            $userId = createTestUser();

            $key = bin2hex(random_bytes(16));

            $sql = 'INSERT INTO gift_transactions
                        (
                            user_id,
                            amount,
                            reason,
                            transaction_key
                        )
                    VALUES (?, ?, ?, ?)';

            $parameters = [
                $userId,
                10,
                'Test reward',
                $key
            ];

            Database::query($sql, $parameters);

            expectDatabaseError(
                function () use ($sql, $parameters) {

                    Database::query($sql, $parameters);
                }
            );
        });
    }
);

// T24: Verify collaborative state version.
test('T24 - Collaborative games have a state version',
    function () {

        temporaryTest(function () {

            $userId = createTestUser();

            $puzzleId = createTestPuzzle();

            $roomCode = bin2hex(random_bytes(8));

            Database::query(
                'INSERT INTO collaborative_games
                    (
                        room_code,
                        host_id,
                        puzzle_id,
                        current_board
                    )
                 VALUES (?, ?, ?, ?)',
                [
                    $roomCode,
                    $userId,
                    $puzzleId,
                    json_encode([
                        1, 2, 3, 4,
                        5, 6, 7, 8,
                        9, 10, 11, 12,
                        13, 14, 0, 15
                    ])
                ]
            );

            $game = Database::query(
                'SELECT state_version, status
                 FROM collaborative_games
                 WHERE room_code = ?',
                [$roomCode]
            )->fetch();

            expect((int) $game['state_version'] === 0);

            expect($game['status'] === 'waiting');
        });
    }
);

// T25: Verify prediction and baseline storage.
test('T25 - Predictions and baseline values can be stored',
    function () {

        temporaryTest(function () {

            $userId = createTestUser();

            Database::query(
                'INSERT INTO difficulty_predictions
                    (
                        user_id,
                        source_sessions,
                        model_version,
                        predicted_difficulty,
                        baseline_difficulty,
                        predicted_time_ms,
                        baseline_time_ms
                    )
                 VALUES (?, ?, ?, ?, ?, ?, ?)',
                [
                    $userId,
                    json_encode([]),
                    'test-v1',
                    'hard',
                    'normal',
                    45000,
                    60000
                ]
            );

            $prediction = Database::query(
                'SELECT * FROM difficulty_predictions
                 WHERE user_id = ?',
                [$userId]
            )->fetch();

            expect(
                $prediction['predicted_difficulty'] === 'hard'
            );

            expect(
                $prediction['baseline_difficulty'] === 'normal'
            );

            expect(
                (int) $prediction['predicted_time_ms'] === 45000
            );

            expect(
                (int) $prediction['baseline_time_ms'] === 60000
            );
        });
    }
);

echo "\n------------------------------\n";

echo "Passed: {$passed}\n";

echo "Failed: {$failed}\n";

echo "Total: " . ($passed + $failed) . "\n";

echo "------------------------------\n";

Database::disconnect();

exit($failed > 0 ? 1 : 0);