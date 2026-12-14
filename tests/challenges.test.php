<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/challenges.php';
require_once __DIR__ . '/../includes/gameplay.php';

$passed = 0;
$failed = 0;

function check(string $name, callable $test): void
{
    global $passed, $failed;

    try {

        if ($test() !== true) {
            throw new RuntimeException(
                'Unexpected test result.'
            );
        }

        $passed++;

        echo "PASS T" . ($passed + $failed)
            . ": $name\n";

    } catch (Throwable $error) {

        $failed++;

        echo "FAIL T" . ($passed + $failed)
            . ": $name - "
            . $error->getMessage() . "\n";
    }
}

function rejects(
    callable $callback,
    string $expected = InvalidArgumentException::class
): bool {
    try {

        $callback();

        return false;

    } catch (Throwable $error) {

        return $error instanceof $expected;
    }
}

check(
    'Challenge service loads',
    fn () => class_exists('Challenges')
);

check(
    'Gameplay service loads',
    fn () => class_exists('Gameplay')
);

check(
    'Challenge validity is seven days',
    fn () => Challenges::VALIDITY_DAYS === 7
);

foreach ([3, 4, 6, 8, 10] as $size) {

    check(
        "Board size $size accepted",
        function () use ($size) {

            Challenges::validateConfiguration(
                $size,
                'workshop',
                'normal'
            );

            return true;
        }
    );
}

foreach ([0, 2, 5, 12] as $size) {

    check(
        "Invalid board size $size rejected",
        fn () => rejects(
            fn () => Challenges::validateConfiguration(
                $size,
                'workshop',
                'normal'
            )
        )
    );
}

foreach (
    ['workshop', 'village', 'winter'] as $theme
) {

    check(
        "Theme $theme accepted",
        function () use ($theme) {

            Challenges::validateConfiguration(
                4,
                $theme,
                'normal'
            );

            return true;
        }
    );
}

check(
    'Unknown theme rejected',
    fn () => rejects(
        fn () => Challenges::validateConfiguration(
            4,
            'unknown',
            'normal'
        )
    )
);

check(
    'Empty theme rejected',
    fn () => rejects(
        fn () => Challenges::validateConfiguration(
            4,
            '',
            'normal'
        )
    )
);

foreach (
    ['easy', 'normal', 'hard', 'expert']
    as $difficulty
) {

    check(
        "Difficulty $difficulty accepted",
        function () use ($difficulty) {

            Challenges::validateConfiguration(
                4,
                'workshop',
                $difficulty
            );

            return true;
        }
    );
}

check(
    'Unknown difficulty rejected',
    fn () => rejects(
        fn () => Challenges::validateConfiguration(
            4,
            'workshop',
            'impossible'
        )
    )
);

check(
    'Empty difficulty rejected',
    fn () => rejects(
        fn () => Challenges::validateConfiguration(
            4,
            'workshop',
            ''
        )
    )
);

check(
    'Creator wins with higher score',
    fn () =>
        Challenges::determineWinner(
            1, 2, 900, 800
        ) === 1
);

check(
    'Receiver wins with higher score',
    fn () =>
        Challenges::determineWinner(
            1, 2, 800, 900
        ) === 2
);

check(
    'Equal scores produce a draw',
    fn () =>
        Challenges::determineWinner(
            1, 2, 800, 800
        ) === null
);

check(
    'Two zero scores produce a draw',
    fn () =>
        Challenges::determineWinner(
            1, 2, 0, 0
        ) === null
);

check(
    'Positive creator score beats zero',
    fn () =>
        Challenges::determineWinner(
            1, 2, 1, 0
        ) === 1
);

check(
    'Positive receiver score beats zero',
    fn () =>
        Challenges::determineWinner(
            1, 2, 0, 1
        ) === 2
);

check(
    'Negative creator score rejected',
    fn () => rejects(
        fn () => Challenges::determineWinner(
            1, 2, -1, 100
        )
    )
);

check(
    'Negative receiver score rejected',
    fn () => rejects(
        fn () => Challenges::determineWinner(
            1, 2, 100, -1
        )
    )
);

check(
    'Identical competitors rejected',
    fn () => rejects(
        fn () => Challenges::determineWinner(
            1, 1, 100, 200
        )
    )
);

check(
    'Invalid creator identifier rejected',
    fn () => rejects(
        fn () => Challenges::determineWinner(
            0, 2, 100, 200
        )
    )
);

check(
    'Invalid receiver identifier rejected',
    fn () => rejects(
        fn () => Challenges::determineWinner(
            1, 0, 100, 200
        )
    )
);

check(
    'Accept decision supported',
    function () {

        Challenges::validateDecision('accepted');

        return true;
    }
);

check(
    'Decline decision supported',
    function () {

        Challenges::validateDecision('declined');

        return true;
    }
);

check(
    'Completed decision rejected',
    fn () => rejects(
        fn () => Challenges::validateDecision('completed')
    )
);

check(
    'Pending decision rejected',
    fn () => rejects(
        fn () => Challenges::validateDecision('pending')
    )
);

check(
    'Expired decision rejected',
    fn () => rejects(
        fn () => Challenges::validateDecision('expired')
    )
);

check(
    'Unknown decision rejected',
    fn () => rejects(
        fn () => Challenges::validateDecision('unknown')
    )
);

check(
    'Empty decision rejected',
    fn () => rejects(
        fn () => Challenges::validateDecision('')
    )
);

check(
    'Invalid challenge response identifier rejected',
    fn () => rejects(
        fn () => Challenges::respond(
            1,
            0,
            'accepted'
        )
    )
);

$connection = Database::connect();

check(
    'Result recording requires transaction',
    fn () => rejects(
        fn () => Challenges::recordCompletion(
            $connection,
            1,
            1
        ),
        LogicException::class
    )
);

check(
    'Challenge session column exists',
    function () use ($connection) {

        $column = $connection->query(
            "SHOW COLUMNS FROM game_sessions
             LIKE 'challenge_id'"
        )->fetch();

        return $column !== false;
    }
);

check(
    'Challenge association is nullable',
    function () use ($connection) {

        $column = $connection->query(
            "SHOW COLUMNS FROM game_sessions
             LIKE 'challenge_id'"
        )->fetch();

        return $column &&
            $column['Null'] === 'YES';
    }
);

check(
    'Challenge session index exists',
    function () use ($connection) {

        $index = $connection->query(
            "SHOW INDEX FROM game_sessions
             WHERE Key_name = 'idx_challenge_player'"
        )->fetch();

        return $index !== false;
    }
);

check(
    'Challenge session foreign key exists',
    function () use ($connection) {

        $statement = $connection->prepare(
            'SELECT COUNT(*)
             FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE()
             AND TABLE_NAME = ?
             AND COLUMN_NAME = ?
             AND REFERENCED_TABLE_NAME = ?'
        );

        $statement->execute([
            'game_sessions',
            'challenge_id',
            'challenges'
        ]);

        return (int) $statement->fetchColumn() === 1;
    }
);

check(
    'Generated competitive board is solvable',
    function () {

        $board = Gameplay::generateBoard(3, 20);

        return Gameplay::isSolvable($board, 3);
    }
);

check(
    'Generated competitive board is not solved',
    function () {

        $board = Gameplay::generateBoard(3, 20);

        return !Gameplay::isSolved($board, 3);
    }
);

check(
    'Missing challenge cannot be played',
    function () use ($connection) {

        $connection->beginTransaction();

        try {

            return rejects(
                fn () => Challenges::getPlayable(
                    $connection,
                    1,
                    0
                ),
                DomainException::class
            );

        } finally {

            $connection->rollBack();
        }
    }
);

echo "\n========================================\n";
echo "Challenge Test Summary\n";
echo "Passed: $passed\n";
echo "Failed: $failed\n";
echo "Total: " . ($passed + $failed) . "\n";
echo "========================================\n";

exit($failed === 0 ? 0 : 1);