<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/achievement-rewards.php';
require_once __DIR__ . '/../includes/gameplay.php';

$passed = 0;
$failed = 0;

// Run an individual test.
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
        echo "      {$error->getMessage()}\n";
    }
}

// Compare expected and actual results.
function expect(mixed $expected, mixed $actual): void
{
    if ($expected !== $actual) {

        throw new RuntimeException(
            'Expected ' . var_export($expected, true)
            . ', received '
            . var_export($actual, true)
        );
    }
}

// Verify that an operation throws an exception.
function expectException(
    callable $callback,
    string $exceptionClass
): void {
    try {

        $callback();

    } catch (Throwable $error) {

        if ($error instanceof $exceptionClass) {
            return;
        }

        throw $error;
    }

    throw new RuntimeException(
        'Expected exception: ' . $exceptionClass
    );
}

// Execute a prepared statement.
function query(
    PDO $connection,
    string $sql,
    array $parameters = []
): PDOStatement {
    $statement = $connection->prepare($sql);

    $statement->execute($parameters);

    return $statement;
}

// Create an isolated temporary player.
function createPlayer(
    PDO $connection,
    string $status = 'active'
): int {
    $username = 'reward_' . bin2hex(
        random_bytes(8)
    );

    query(
        $connection,
        'INSERT INTO users (
            username,
            email,
            password_hash,
            account_status
         ) VALUES (?, ?, ?, ?)',
        [
            $username,
            $username . '@example.test',
            password_hash(
                'TemporaryPassword123',
                PASSWORD_DEFAULT
            ),
            $status
        ]
    );

    $userId = (int) $connection->lastInsertId();

    query(
        $connection,
        'INSERT INTO user_profiles (
            user_id,
            display_name
         ) VALUES (?, ?)',
        [$userId, 'Reward Test Player']
    );

    query(
        $connection,
        'INSERT INTO user_preferences (user_id)
         VALUES (?)',
        [$userId]
    );

    return $userId;
}

// Create a temporary game with controlled completion information.
function createGame(
    PDO $connection,
    int $userId,
    array $overrides = []
): int {
    $game = array_replace(
        [
            'board_size' => 4,
            'theme' => 'workshop',
            'status' => 'completed',
            'elapsed_ms' => 90000,
            'moves' => 50,
            'hints_used' => 1,
            'undos_used' => 0,
            'magic_used' => 0
        ],
        $overrides
    );

    $size = $game['board_size'];

    $solution = Gameplay::createSolvedBoard(
        $size
    );

    $initial = Gameplay::moveTile(
        $solution,
        $size,
        count($solution) - 2
    );

    query(
        $connection,
        'INSERT INTO puzzle_configurations (
            board_size,
            theme,
            difficulty,
            initial_board,
            solution_board,
            shuffle_steps
         ) VALUES (?, ?, ?, ?, ?, ?)',
        [
            $size,
            $game['theme'],
            'normal',
            json_encode($initial),
            json_encode($solution),
            1
        ]
    );

    $puzzleId = (int) $connection->lastInsertId();

    $completed =
        $game['status'] === 'completed';

    $playing =
        $game['status'] === 'playing';

    query(
        $connection,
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
            hints_used,
            undos_used,
            magic_used,
            score,
            started_at,
            ended_at,
            end_reason
         ) VALUES (
            ?, ?, ?, ?, ?, ?, ?, ?, ?, ?,
            ?, ?, ?, ?, ?, ?, ?, ?, ?
         )',
        [
            'reward-test-' . bin2hex(random_bytes(12)),
            $userId,
            $puzzleId,
            $size,
            $game['theme'],
            'numbers',
            'normal',
            $game['status'],
            json_encode($initial),

            $playing
                ? null
                : json_encode(
                    $completed ? $solution : $initial
                ),

            $game['elapsed_ms'],
            $game['moves'],
            $game['hints_used'],
            $game['undos_used'],
            $game['magic_used'],

            $completed ? 800 : 0,

            gmdate(
                'Y-m-d H:i:s',
                time() - 120
            ),

            $playing
                ? null
                : gmdate('Y-m-d H:i:s'),

            $playing
                ? null
                : ($completed ? 'solved' : 'left-page')
        ]
    );

    return (int) $connection->lastInsertId();
}

// Retrieve persistent player balances.
function getProfile(
    PDO $connection,
    int $userId
): array {
    $profile = query(
        $connection,
        'SELECT
            gifts_balance,
            experience_points,
            player_level,
            magic_balance
         FROM user_profiles
         WHERE user_id = ?',
        [$userId]
    )->fetch();

    return array_map(
        'intval',
        $profile
    );
}

// Count unlocked achievements.
function countAchievements(
    PDO $connection,
    int $userId
): int {
    return (int) query(
        $connection,
        'SELECT COUNT(*)
         FROM user_achievements
         WHERE user_id = ?',
        [$userId]
    )->fetchColumn();
}

// Count gift transactions.
function countTransactions(
    PDO $connection,
    int $userId
): int {
    return (int) query(
        $connection,
        'SELECT COUNT(*)
         FROM gift_transactions
         WHERE user_id = ?',
        [$userId]
    )->fetchColumn();
}

// Extract newly unlocked achievement codes.
function newCodes(array $result): array
{
    return array_column(
        $result['new_achievements'],
        'achievement_code'
    );
}

echo "\nAchievement Reward Persistence Tests\n";
echo "====================================\n\n";

$connection = Database::connect();

try {

    // Reward operations must run inside a transaction.
    test('T1: Active transaction is required', function () use (
        $connection
    ) {

        expectException(
            fn () => AchievementRewards::awardWithinTransaction(
                $connection,
                1
            ),
            LogicException::class
        );
    });

    $connection->beginTransaction();

    $playerA = createPlayer($connection);
    $playerB = createPlayer($connection);

    $disabledPlayer = createPlayer(
        $connection,
        'disabled'
    );

    test('T2: New player starts with zero gifts and XP', function () use (
        $connection,
        $playerA
    ) {

        expect(
            [
                'gifts_balance' => 0,
                'experience_points' => 0,
                'player_level' => 1,
                'magic_balance' => 0
            ],
            getProfile($connection, $playerA)
        );
    });

    test('T3: No completed games produce no rewards', function () use (
        $connection,
        $playerA
    ) {

        $result = AchievementRewards::awardWithinTransaction(
            $connection,
            $playerA
        );

        expect(0, $result['achievement_count']);
        expect(0, $result['gifts_earned']);
        expect(0, $result['experience_earned']);
    });

    test('T4: Abandoned games produce no rewards', function () use (
        $connection,
        $playerA
    ) {

        createGame(
            $connection,
            $playerA,
            ['status' => 'abandoned']
        );

        $result = AchievementRewards::awardWithinTransaction(
            $connection,
            $playerA
        );

        expect(0, $result['achievement_count']);
    });

    test('T5: Playing games produce no rewards', function () use (
        $connection,
        $playerA
    ) {

        createGame(
            $connection,
            $playerA,
            ['status' => 'playing']
        );

        $result = AchievementRewards::awardWithinTransaction(
            $connection,
            $playerA
        );

        expect(0, $result['achievement_count']);
    });

    $firstSession = createGame(
        $connection,
        $playerA
    );

    $firstReward = AchievementRewards::awardWithinTransaction(
        $connection,
        $playerA,
        $firstSession
    );

    test('T6: First completion unlocks First Gift', function () use (
        $firstReward
    ) {

        expect(
            ['first_puzzle'],
            newCodes($firstReward)
        );
    });

    test('T7: First completion awards ten gifts', function () use (
        $firstReward
    ) {

        expect(10, $firstReward['gifts_earned']);
    });

    test('T8: First completion awards twenty-five XP', function () use (
        $firstReward
    ) {

        expect(25, $firstReward['experience_earned']);
    });

    test('T9: Gift balance is persisted', function () use (
        $connection,
        $playerA
    ) {

        expect(
            10,
            getProfile(
                $connection,
                $playerA
            )['gifts_balance']
        );
    });

    test('T10: Experience is persisted', function () use (
        $connection,
        $playerA
    ) {

        expect(
            25,
            getProfile(
                $connection,
                $playerA
            )['experience_points']
        );
    });

    test('T11: Achievement unlock is persisted', function () use (
        $connection,
        $playerA
    ) {

        expect(
            1,
            countAchievements(
                $connection,
                $playerA
            )
        );
    });

    test('T12: Gift transaction is persisted', function () use (
        $connection,
        $playerA
    ) {

        expect(
            1,
            countTransactions(
                $connection,
                $playerA
            )
        );
    });

    test('T13: Reward references the qualifying game', function () use (
        $firstReward,
        $firstSession
    ) {

        expect(
            $firstSession,
            $firstReward['new_achievements'][0]['session_id']
        );
    });

    test('T14: Transaction key is unique and deterministic', function () use (
        $connection,
        $playerA
    ) {

        $key = query(
            $connection,
            'SELECT transaction_key
             FROM gift_transactions
             WHERE user_id = ?',
            [$playerA]
        )->fetchColumn();

        expect(
            Achievements::getTransactionKey(
                $playerA,
                'first_puzzle'
            ),
            $key
        );
    });

    test('T15: Retrying the same completion awards nothing', function () use (
        $connection,
        $playerA,
        $firstSession
    ) {

        $result = AchievementRewards::awardWithinTransaction(
            $connection,
            $playerA,
            $firstSession
        );

        expect(0, $result['achievement_count']);
        expect(0, $result['gifts_earned']);
        expect(0, $result['experience_earned']);
    });

    test('T16: Duplicate evaluation preserves balances', function () use (
        $connection,
        $playerA
    ) {

        expect(
            [
                'gifts_balance' => 10,
                'experience_points' => 25,
                'player_level' => 1,
                'magic_balance' => 0
            ],
            getProfile($connection, $playerA)
        );

        expect(
            1,
            countTransactions(
                $connection,
                $playerA
            )
        );
    });

    test('T17: Another player cannot claim the first session', function () use (
        $connection,
        $playerB,
        $firstSession
    ) {

        expectException(
            fn () => AchievementRewards::awardWithinTransaction(
                $connection,
                $playerB,
                $firstSession
            ),
            RuntimeException::class
        );
    });

    test('T18: Other player balances remain unchanged', function () use (
        $connection,
        $playerB
    ) {

        expect(
            0,
            getProfile(
                $connection,
                $playerB
            )['gifts_balance']
        );

        expect(
            0,
            countAchievements(
                $connection,
                $playerB
            )
        );
    });

    test('T19: Disabled accounts cannot receive rewards', function () use (
        $connection,
        $disabledPlayer
    ) {

        expectException(
            fn () => AchievementRewards::awardWithinTransaction(
                $connection,
                $disabledPlayer
            ),
            RuntimeException::class
        );
    });

    test('T20: Invalid player identifiers are rejected', function () use (
        $connection
    ) {

        expectException(
            fn () => AchievementRewards::awardWithinTransaction(
                $connection,
                0
            ),
            InvalidArgumentException::class
        );
    });

    $secondSession = createGame(
        $connection,
        $playerA,
        [
            'theme' => 'village',
            'elapsed_ms' => 45000,
            'hints_used' => 0
        ]
    );

    $secondReward = AchievementRewards::awardWithinTransaction(
        $connection,
        $playerA,
        $secondSession
    );

    test('T21: Fast independent completion unlocks two achievements', function () use (
        $secondReward
    ) {

        $codes = newCodes($secondReward);

        sort($codes);

        expect(
            ['no_assistance', 'speed_solver'],
            $codes
        );
    });

    test('T22: Multiple achievement gift rewards are combined', function () use (
        $secondReward
    ) {

        expect(55, $secondReward['gifts_earned']);
        expect(65, $secondReward['gifts_balance']);
    });

    test('T23: Multiple experience rewards are combined', function () use (
        $secondReward
    ) {

        expect(150, $secondReward['experience_earned']);
        expect(175, $secondReward['experience_points']);
    });

    test('T24: Experience automatically increases player level', function () use (
        $secondReward,
        $connection,
        $playerA
    ) {

        expect(true, $secondReward['level_up']);
        expect(1, $secondReward['previous_level']);
        expect(2, $secondReward['player_level']);

        expect(
            2,
            getProfile(
                $connection,
                $playerA
            )['player_level']
        );
    });

    $thirdSession = createGame(
        $connection,
        $playerA,
        [
            'board_size' => 8,
            'theme' => 'winter'
        ]
    );

    $thirdReward = AchievementRewards::awardWithinTransaction(
        $connection,
        $playerA,
        $thirdSession
    );

    test('T25: Third game unlocks milestone, board and theme achievements', function () use (
        $thirdReward
    ) {

        $codes = newCodes($thirdReward);

        sort($codes);

        expect(
            [
                'all_themes',
                'large_board',
                'three_puzzles'
            ],
            $codes
        );
    });

    test('T26: Third game produces correct cumulative rewards', function () use (
        $thirdReward
    ) {

        expect(110, $thirdReward['gifts_earned']);
        expect(300, $thirdReward['experience_earned']);
        expect(175, $thirdReward['gifts_balance']);
        expect(475, $thirdReward['experience_points']);
        expect(5, $thirdReward['player_level']);
    });

    test('T27: Achievement rewards do not modify magic balance', function () use (
        $connection,
        $playerA
    ) {

        expect(
            0,
            getProfile(
                $connection,
                $playerA
            )['magic_balance']
        );
    });

    test('T28: Achievement collection includes locked and unlocked records', function () use (
        $playerA
    ) {

        $achievements =
            AchievementRewards::getAchievements(
                $playerA
            );

        expect(8, count($achievements));

        $unlocked = array_filter(
            $achievements,
            fn ($achievement) =>
                $achievement['unlocked']
        );

        expect(6, count($unlocked));
    });

    test('T29: Gift history matches persistent gift balance', function () use (
        $playerA
    ) {

        $history =
            AchievementRewards::getGiftHistory(
                $playerA
            );

        expect(6, count($history));

        expect(
            175,
            array_sum(
                array_column($history, 'amount')
            )
        );
    });

    test('T30: Gift history limit is enforced', function () use (
        $playerA
    ) {

        expect(
            2,
            count(
                AchievementRewards::getGiftHistory(
                    $playerA,
                    2
                )
            )
        );

        expectException(
            fn () => AchievementRewards::getGiftHistory(
                $playerA,
                101
            ),
            InvalidArgumentException::class
        );
    });

    test('T31: Historical completion rewards are supported', function () use (
        $connection,
        $playerB
    ) {

        $sessionId = createGame(
            $connection,
            $playerB
        );

        $result = AchievementRewards::awardWithinTransaction(
            $connection,
            $playerB
        );

        expect(
            ['first_puzzle'],
            newCodes($result)
        );

        expect(
            $sessionId,
            $result['new_achievements'][0]['session_id']
        );
    });

    test('T32: Gift histories are isolated between players', function () use (
        $playerA,
        $playerB
    ) {

        expect(
            175,
            array_sum(
                array_column(
                    AchievementRewards::getGiftHistory(
                        $playerA
                    ),
                    'amount'
                )
            )
        );

        expect(
            10,
            array_sum(
                array_column(
                    AchievementRewards::getGiftHistory(
                        $playerB
                    ),
                    'amount'
                )
            )
        );
    });

    test('T33: Disabled accounts cannot retrieve reward history', function () use (
        $disabledPlayer
    ) {

        expectException(
            fn () => AchievementRewards::getGiftHistory(
                $disabledPlayer
            ),
            RuntimeException::class
        );

        expectException(
            fn () => AchievementRewards::getAchievements(
                $disabledPlayer
            ),
            RuntimeException::class
        );
    });

    test('T34: Reward writes can be rolled back together', function () use (
        $connection,
        $playerA
    ) {

        $before = getProfile(
            $connection,
            $playerA
        );

        $connection->exec(
            'SAVEPOINT reward_rollback_test'
        );

        try {

            // Reach ten completed games inside the savepoint.
            for ($i = 0; $i < 7; $i++) {

                createGame(
                    $connection,
                    $playerA
                );
            }

            $result =
                AchievementRewards::awardWithinTransaction(
                    $connection,
                    $playerA
                );

            expect(
                ['ten_puzzles'],
                newCodes($result)
            );

            expect(
                225,
                $result['gifts_balance']
            );

            expect(
                575,
                $result['experience_points']
            );

        } finally {

            $connection->exec(
                'ROLLBACK TO SAVEPOINT reward_rollback_test'
            );

            $connection->exec(
                'RELEASE SAVEPOINT reward_rollback_test'
            );
        }

        expect(
            $before,
            getProfile(
                $connection,
                $playerA
            )
        );

        expect(
            6,
            countAchievements(
                $connection,
                $playerA
            )
        );

        expect(
            6,
            countTransactions(
                $connection,
                $playerA
            )
        );
    });

    test('T35: Repeated reward evaluation remains idempotent', function () use (
        $connection,
        $playerA
    ) {

        for ($i = 0; $i < 5; $i++) {

            $result =
                AchievementRewards::awardWithinTransaction(
                    $connection,
                    $playerA
                );

            expect(0, $result['achievement_count']);
            expect(175, $result['gifts_balance']);
            expect(475, $result['experience_points']);
        }

        expect(
            6,
            countTransactions(
                $connection,
                $playerA
            )
        );
    });

} catch (Throwable $error) {

    $failed++;

    echo "\nUnexpected test setup or execution error:\n";
    echo $error->getMessage() . "\n";

} finally {

    // Remove all temporary accounts, games and reward records.
    if ($connection->inTransaction()) {

        $connection->rollBack();

        echo "\nTemporary database records rolled back.\n";
    }
}

echo "\n====================================\n";
echo "Passed: {$passed}\n";
echo "Failed: {$failed}\n";
echo "Total: " . ($passed + $failed) . "\n";

if ($failed > 0) {

    echo "\nSome reward persistence tests failed.\n";

    exit(1);
}

echo "\nAll achievement reward persistence tests passed.\n";

exit(0);