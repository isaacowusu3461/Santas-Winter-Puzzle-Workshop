<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/rewards.php';

$connection = Database::connect();

$passed = 0;
$failed = 0;

// Execute an individual test.
function testReward(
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

    } catch (Throwable $error) {

        echo "FAIL: $name\n";

        echo $error->getMessage() . "\n";

        $failed++;
    }
}

// Verify that an operation rejects invalid input.
function rewardRejects(callable $callback): bool {

    try {

        $callback();

        return false;

    } catch (
        InvalidArgumentException |
        LogicException |
        RuntimeException $error
    ) {

        return true;
    }
}

echo "\nReward Integration Tests\n";
echo "==============================\n\n";

testReward(
    'T1 - Rewards service loads',
    fn () => class_exists('Rewards')
);

testReward(
    'T2 - Achievement definitions contain eight codes',
    fn () => count(Achievements::CODES) === 8
);

testReward(
    'T3 - Level one starts at zero XP',
    fn () => Achievements::calculateLevel(0) === 1
);

testReward(
    'T4 - Level increases at 100 XP',
    fn () => Achievements::calculateLevel(100) === 2
);

testReward(
    'T5 - Reward transaction is required',
    fn () => rewardRejects(
        fn () => Rewards::awardForCompletion(
            $connection,
            1,
            1
        )
    )
);

testReward(
    'T6 - Invalid player identifier rejected',
    fn () => rewardRejects(
        fn () => Rewards::getSummary(0)
    )
);

testReward(
    'T7 - Invalid history limit rejected',
    fn () => rewardRejects(
        fn () => Rewards::getGiftHistory(1, 0)
    )
);

testReward(
    'T8 - Excessive history limit rejected',
    fn () => rewardRejects(
        fn () => Rewards::getGiftHistory(1, 101)
    )
);

testReward(
    'T9 - Invalid showcase username rejected',
    fn () => rewardRejects(
        fn () => Rewards::getPublicShowcase('!')
    )
);

testReward(
    'T10 - SQL injection username rejected',
    fn () => rewardRejects(
        fn () => Rewards::getPublicShowcase("' OR 1=1")
    )
);

$connection->beginTransaction();

try {

    $suffix = bin2hex(random_bytes(6));

    $username = 'reward_' . $suffix;

    $statement = $connection->prepare(
        "INSERT INTO users (
            username,
            email,
            password_hash,
            account_status
        )
        VALUES (?, ?, ?, 'active')"
    );

    $statement->execute([
        $username,
        $username . '@example.com',
        password_hash('RewardTest123!', PASSWORD_DEFAULT)
    ]);

    $userId = (int) $connection->lastInsertId();

    $statement = $connection->prepare(
        'INSERT INTO user_profiles (
            user_id,
            display_name
        )
        VALUES (?, ?)'
    );

    $statement->execute([
        $userId,
        'Reward Integration Test'
    ]);

    testReward(
        'T11 - New player starts with zero gifts',
        fn () =>
            Rewards::getSummary($userId)['gifts_balance']
                === 0
    );

    testReward(
        'T12 - New player starts with zero XP',
        fn () =>
            Rewards::getSummary($userId)['experience_points']
                === 0
    );

    testReward(
        'T13 - New player starts at level one',
        fn () =>
            Rewards::getSummary($userId)['player_level']
                === 1
    );

    testReward(
        'T14 - New player has no unlocked achievements',
        fn () =>
            Rewards::getSummary($userId)['achievement_count']
                === 0
    );

    testReward(
        'T15 - All eight achievement definitions returned',
        fn () =>
            Rewards::getSummary($userId)['total_achievements']
                === 8
    );

    testReward(
        'T16 - Seven solo achievements available',
        fn () =>
            Rewards::getSummary($userId)['available_achievements']
                === 7
    );

    testReward(
        'T17 - Initial collection progress is zero',
        fn () =>
            Rewards::getSummary($userId)['completion_percentage']
                === 0.0
    );

    testReward(
        'T18 - Initial gift history is empty',
        fn () =>
            Rewards::getGiftHistory($userId) === []
    );

    testReward(
        'T19 - Invalid completion session rejected',
        fn () => rewardRejects(
            fn () => Rewards::awardForCompletion(
                $connection,
                $userId,
                0
            )
        )
    );

    testReward(
        'T20 - Missing completion session rejected',
        fn () => rewardRejects(
            fn () => Rewards::awardForCompletion(
                $connection,
                $userId,
                PHP_INT_MAX
            )
        )
    );

    testReward(
        'T21 - Public showcase can be retrieved',
        fn () =>
            Rewards::getPublicShowcase($username)['username']
                === $username
    );

    testReward(
        'T22 - Showcase excludes email address',
        fn () => !array_key_exists(
            'email',
            Rewards::getPublicShowcase($username)
        )
    );

    testReward(
        'T23 - Showcase excludes private gift balance',
        fn () => !array_key_exists(
            'gifts_balance',
            Rewards::getPublicShowcase($username)
        )
    );

    testReward(
        'T24 - Showcase excludes internal account ID',
        fn () => !array_key_exists(
            'id',
            Rewards::getPublicShowcase($username)
        )
    );

    testReward(
        'T25 - Showcase excludes transaction history',
        fn () => !array_key_exists(
            'transactions',
            Rewards::getPublicShowcase($username)
        )
    );

    testReward(
        'T26 - Player comparison returns both levels',
        function () use ($userId, $username): bool {

            $comparison = Rewards::comparePlayers(
                $userId,
                $username
            );

            return
                $comparison['your_player_level'] === 1 &&
                $comparison['other_player']['player_level'] === 1;
        }
    );

    testReward(
        'T27 - New player has no shared achievements',
        fn () =>
            Rewards::comparePlayers(
                $userId,
                $username
            )['shared_achievements'] === []
    );

    testReward(
        'T28 - Unknown showcase returns null',
        fn () =>
            Rewards::getPublicShowcase(
                'missing_' . $suffix
            ) === null
    );

    testReward(
        'T29 - Unknown comparison returns null',
        fn () =>
            Rewards::comparePlayers(
                $userId,
                'missing_' . $suffix
            ) === null
    );

    $statement = $connection->prepare(
        "UPDATE users
         SET account_status = 'disabled'
         WHERE id = ?"
    );

    $statement->execute([$userId]);

    testReward(
        'T30 - Disabled account cannot retrieve rewards',
        fn () => rewardRejects(
            fn () => Rewards::getSummary($userId)
        )
    );

    testReward(
        'T31 - Disabled account showcase is unavailable',
        fn () =>
            Rewards::getPublicShowcase($username) === null
    );

    testReward(
        'T32 - Disabled account cannot retrieve gift history',
        fn () => rewardRejects(
            fn () => Rewards::getGiftHistory($userId)
        )
    );

} catch (Throwable $error) {

    echo "\nTest setup failed: ";
    echo $error->getMessage() . "\n";

    $failed++;

} finally {

    if ($connection->inTransaction()) {

        $connection->rollBack();
    }

    echo "\nTemporary test records rolled back.\n";
}

echo "\n==============================\n";
echo "Reward Integration Test Summary\n";
echo "Passed: $passed\n";
echo "Failed: $failed\n";
echo "Total: " . ($passed + $failed) . "\n";
echo "==============================\n";

exit($failed > 0 ? 1 : 0);