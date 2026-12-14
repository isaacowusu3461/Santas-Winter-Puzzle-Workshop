<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/magic.php';

$passed = 0;
$failed = 0;

function magicTest(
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

function magicRejects(callable $callback): bool
{
    try {
        $callback();
        return false;
    } catch (Throwable $error) {
        return true;
    }
}

echo "\nMagic Resource Tests\n";
echo "==============================\n";

magicTest(
    'T1 - Magic service loads',
    fn () => class_exists('Magic')
);

magicTest(
    'T2 - Completion earns one magic',
    fn () => Magic::COMPLETION_REWARD === 1
);

magicTest(
    'T3 - Magic purchase costs ten gifts',
    fn () => Magic::PURCHASE_COST === 10
);

magicTest(
    'T4 - Magic hint costs one resource',
    fn () => Magic::getCost('magic') === 1
);

magicTest(
    'T5 - Magic move costs two resources',
    fn () => Magic::getCost('magic_move') === 2
);

magicTest(
    'T6 - Magic hint lasts five seconds',
    fn () => Magic::HINT_DURATION_MS === 5000
);

magicTest(
    'T7 - Unknown magic power rejected',
    fn () => magicRejects(
        fn () => Magic::getCost('unknown')
    )
);

magicTest(
    'T8 - Empty magic power rejected',
    fn () => magicRejects(
        fn () => Magic::getCost('')
    )
);

magicTest(
    'T9 - Invalid purchase identifier rejected',
    fn () => magicRejects(
        fn () => Magic::purchase(1, '')
    )
);

magicTest(
    'T10 - Injection purchase identifier rejected',
    fn () => magicRejects(
        fn () => Magic::purchase(1, "' OR 1=1")
    )
);

$connection = Database::connect();

magicTest(
    'T11 - Completion reward requires transaction',
    fn () => magicRejects(
        fn () => Magic::awardCompletion(
            $connection, 1, 1
        )
    )
);

magicTest(
    'T12 - Magic spending requires transaction',
    fn () => magicRejects(
        fn () => Magic::spend(
            $connection, 1, 1, 1, 'magic'
        )
    )
);

magicTest(
    'T13 - Invalid account balance rejected',
    fn () => magicRejects(
        fn () => Magic::getBalance(
            $connection, 0
        )
    )
);

magicTest(
    'T14 - Invalid account history rejected',
    fn () => magicRejects(
        fn () => Magic::getHistory(0)
    )
);

$connection->beginTransaction();

try {

    $username = 'magic_' . bin2hex(random_bytes(6));

    $statement = $connection->prepare(
        "INSERT INTO users (
            username,
            email,
            password_hash,
            account_status
        ) VALUES (?, ?, ?, 'active')"
    );

    $statement->execute([
        $username,
        $username . '@example.com',
        password_hash(
            'MagicTest123!',
            PASSWORD_DEFAULT
        )
    ]);

    $userId = (int) $connection->lastInsertId();

    $statement = $connection->prepare(
        'INSERT INTO user_profiles (
            user_id,
            display_name
        ) VALUES (?, ?)'
    );

    $statement->execute([
        $userId,
        'Magic Test Player'
    ]);

    magicTest(
        'T15 - New account starts with zero magic',
        fn () => Magic::getBalance(
            $connection,
            $userId
        ) === 0
    );

    magicTest(
        'T16 - New account has empty magic history',
        fn () => Magic::getHistory($userId) === []
    );

    magicTest(
        'T17 - Missing completion cannot earn magic',
        fn () => magicRejects(
            fn () => Magic::awardCompletion(
                $connection,
                $userId,
                PHP_INT_MAX
            )
        )
    );

    magicTest(
        'T18 - Missing gameplay cannot consume magic',
        fn () => magicRejects(
            fn () => Magic::spend(
                $connection,
                $userId,
                PHP_INT_MAX,
                1,
                'magic'
            )
        )
    );

    magicTest(
        'T19 - Invalid sequence rejected',
        fn () => magicRejects(
            fn () => Magic::spend(
                $connection,
                $userId,
                1,
                0,
                'magic'
            )
        )
    );

    magicTest(
        'T20 - Rejected operations preserve balance',
        fn () => Magic::getBalance(
            $connection,
            $userId
        ) === 0
    );

    $statement = $connection->prepare(
        "UPDATE users
         SET account_status = 'disabled'
         WHERE id = ?"
    );

    $statement->execute([$userId]);

    magicTest(
        'T21 - Disabled account balance rejected',
        fn () => magicRejects(
            fn () => Magic::getBalance(
                $connection,
                $userId
            )
        )
    );

    magicTest(
        'T22 - Disabled account history rejected',
        fn () => magicRejects(
            fn () => Magic::getHistory($userId)
        )
    );

    magicTest(
        'T23 - Disabled account reward rejected',
        fn () => magicRejects(
            fn () => Magic::awardCompletion(
                $connection,
                $userId,
                1
            )
        )
    );

    magicTest(
        'T24 - Disabled account spending rejected',
        fn () => magicRejects(
            fn () => Magic::spend(
                $connection,
                $userId,
                1,
                1,
                'magic'
            )
        )
    );

} catch (Throwable $error) {

    echo "Test setup failed: ";
    echo $error->getMessage() . "\n";
    $failed++;

} finally {

    if ($connection->inTransaction()) {
        $connection->rollBack();
    }

    echo "\nTemporary test records rolled back.\n";
}

echo "\n==============================\n";
echo "Magic Resource Test Summary\n";
echo "Passed: $passed\n";
echo "Failed: $failed\n";
echo "Total: " . ($passed + $failed) . "\n";

exit($failed > 0 ? 1 : 0);