<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/collaboration.php';

$passed = 0;
$failed = 0;
$total = 0;

// Run a test and record its result.
function test(string $name, callable $callback): void
{
    global $passed, $failed, $total;

    $total++;

    try {

        if ($callback() !== true) {

            throw new RuntimeException(
                'Unexpected test result.'
            );
        }

        $passed++;

        echo "PASS T{$total}: {$name}\n";

    } catch (Throwable $error) {

        $failed++;

        echo "FAIL T{$total}: {$name} - ";
        echo $error->getMessage() . "\n";
    }
}

// Check whether an operation throws the expected exception.
function rejects(
    callable $callback,
    string $exceptionClass,
    ?int $status = null
): bool {

    try {

        $callback();

        return false;

    } catch (Throwable $error) {

        if (!$error instanceof $exceptionClass) {

            return false;
        }

        if ($status !== null) {

            return $error instanceof CollaborationException &&
                $error->httpStatus === $status;
        }

        return true;
    }
}

// Service and configuration tests.

test(
    'Collaboration service loads',
    fn () => class_exists('Collaboration')
);

test(
    'Gameplay service loads',
    fn () => class_exists('Gameplay')
);

test(
    'Collaborative reward method exists',
    fn () => method_exists(
        'Rewards',
        'awardCollaborativeCompletion'
    )
);

test(
    'Minimum room capacity is two players',
    fn () => Collaboration::MIN_PLAYERS === 2
);

test(
    'Maximum room capacity is four players',
    fn () => Collaboration::MAX_PLAYERS === 4
);

foreach ([3, 4, 6, 8, 10] as $size) {

    test(
        "Board size {$size} accepted",
        function () use ($size): bool {

            Collaboration::validateConfiguration(
                $size,
                'workshop',
                'normal'
            );

            return true;
        }
    );
}

foreach ([0, 2, 5, 12] as $size) {

    test(
        "Invalid board size {$size} rejected",
        fn () => rejects(
            fn () => Collaboration::validateConfiguration(
                $size,
                'workshop',
                'normal'
            ),
            InvalidArgumentException::class
        )
    );
}

foreach (['workshop', 'village', 'winter'] as $theme) {

    test(
        "Theme {$theme} accepted",
        function () use ($theme): bool {

            Collaboration::validateConfiguration(
                4,
                $theme,
                'normal'
            );

            return true;
        }
    );
}

test(
    'Unknown theme rejected',
    fn () => rejects(
        fn () => Collaboration::validateConfiguration(
            4,
            'unknown',
            'normal'
        ),
        InvalidArgumentException::class
    )
);

test(
    'Empty theme rejected',
    fn () => rejects(
        fn () => Collaboration::validateConfiguration(
            4,
            '',
            'normal'
        ),
        InvalidArgumentException::class
    )
);

foreach (
    ['easy', 'normal', 'hard', 'expert']
    as $difficulty
) {

    test(
        "Difficulty {$difficulty} accepted",
        function () use ($difficulty): bool {

            Collaboration::validateConfiguration(
                4,
                'workshop',
                $difficulty
            );

            return true;
        }
    );
}

test(
    'Unknown difficulty rejected',
    fn () => rejects(
        fn () => Collaboration::validateConfiguration(
            4,
            'workshop',
            'impossible'
        ),
        InvalidArgumentException::class
    )
);

test(
    'Empty difficulty rejected',
    fn () => rejects(
        fn () => Collaboration::validateConfiguration(
            4,
            'workshop',
            ''
        ),
        InvalidArgumentException::class
    )
);

// Room code generation and validation.

test(
    'Generated room code contains twelve characters',
    fn () => strlen(
        Collaboration::generateRoomCode()
    ) === 12
);

test(
    'Generated room code uses hexadecimal characters',
    fn () => preg_match(
        '/^[A-F0-9]{12}$/D',
        Collaboration::generateRoomCode()
    ) === 1
);

test(
    'Generated room codes differ across a sample',
    function (): bool {

        $codes = [];

        for ($i = 0; $i < 100; $i++) {

            $codes[] =
                Collaboration::generateRoomCode();
        }

        return count(array_unique($codes)) === 100;
    }
);

test(
    'Valid room code accepted',
    fn () => Collaboration::normalizeRoomCode(
        'ABCDEF123456'
    ) === 'ABCDEF123456'
);

test(
    'Lowercase room code normalized',
    fn () => Collaboration::normalizeRoomCode(
        'abcdef123456'
    ) === 'ABCDEF123456'
);

test(
    'Room code whitespace trimmed',
    fn () => Collaboration::normalizeRoomCode(
        '  ABCDEF123456  '
    ) === 'ABCDEF123456'
);

$invalidCodes = [
    'Short room code' => 'ABC123',
    'Long room code' => 'ABCDEF12345678',
    'Empty room code' => '',
    'Whitespace-only room code' => '   ',
    'Non-hexadecimal room code' => 'ZZZZZZ123456',
    'Room code with internal spaces' => 'ABCDEF 12345',
    'SQL injection room code' => "' OR 1=1 --",
    'HTML injection room code' => '<script>'
];

foreach ($invalidCodes as $name => $code) {

    test(
        "{$name} rejected",
        fn () => rejects(
            fn () => Collaboration::normalizeRoomCode(
                $code
            ),
            InvalidArgumentException::class
        )
    );
}

// Shared state version validation.

test(
    'Initial state version accepted',
    function (): bool {

        Collaboration::validateVersion(0, 0);

        return true;
    }
);

test(
    'Matching positive state versions accepted',
    function (): bool {

        Collaboration::validateVersion(10, 10);

        return true;
    }
);

test(
    'Stale state version rejected',
    fn () => rejects(
        fn () => Collaboration::validateVersion(4, 5),
        CollaborationException::class,
        409
    )
);

test(
    'Future state version rejected',
    fn () => rejects(
        fn () => Collaboration::validateVersion(6, 5),
        CollaborationException::class,
        409
    )
);

test(
    'Negative expected version rejected',
    fn () => rejects(
        fn () => Collaboration::validateVersion(-1, 0),
        InvalidArgumentException::class
    )
);

test(
    'Negative current version rejected',
    fn () => rejects(
        fn () => Collaboration::validateVersion(0, -1),
        InvalidArgumentException::class
    )
);

// Database structure and achievement tests.

$connection = Database::connect();

test(
    'Database connection available',
    fn () => Database::isConnected()
);

test(
    'Collaborative games table exists',
    fn () => $connection->query(
        "SHOW TABLES LIKE 'collaborative_games'"
    )->fetchColumn() !== false
);

test(
    'Collaborative members table exists',
    fn () => $connection->query(
        "SHOW TABLES LIKE 'collaborative_members'"
    )->fetchColumn() !== false
);

test(
    'Shared board column exists',
    fn () => $connection->query(
        "SHOW COLUMNS FROM collaborative_games
         LIKE 'current_board'"
    )->fetch() !== false
);

test(
    'State version column exists',
    fn () => $connection->query(
        "SHOW COLUMNS FROM collaborative_games
         LIKE 'state_version'"
    )->fetch() !== false
);

test(
    'Room status column exists',
    fn () => $connection->query(
        "SHOW COLUMNS FROM collaborative_games
         LIKE 'status'"
    )->fetch() !== false
);

test(
    'Contribution tracking column exists',
    fn () => $connection->query(
        "SHOW COLUMNS FROM collaborative_members
         LIKE 'moves_made'"
    )->fetch() !== false
);

test(
    'Member role column exists',
    fn () => $connection->query(
        "SHOW COLUMNS FROM collaborative_members
         LIKE 'member_role'"
    )->fetch() !== false
);

test(
    'Member activity timestamp exists',
    fn () => $connection->query(
        "SHOW COLUMNS FROM collaborative_members
         LIKE 'last_seen_at'"
    )->fetch() !== false
);

test(
    'Room code has a unique index',
    function () use ($connection): bool {

        $index = $connection->query(
            "SHOW INDEX FROM collaborative_games
             WHERE Column_name = 'room_code'
               AND Non_unique = 0"
        )->fetch();

        return $index !== false;
    }
);

test(
    'Membership has a composite primary key',
    function () use ($connection): bool {

        $columns = $connection->query(
            "SHOW INDEX FROM collaborative_members
             WHERE Key_name = 'PRIMARY'"
        )->fetchAll();

        // Sort the primary key columns by their index position.
        usort(
            $columns,
            fn ($a, $b) =>
                (int) $a['Seq_in_index'] <=>
                (int) $b['Seq_in_index']
        );

        return array_column(
            $columns,
            'Column_name'
        ) === ['game_id', 'user_id'];
    }
);

$achievement = $connection->query(
    "SELECT *
     FROM achievements
     WHERE achievement_code = 'collaborative_win'"
)->fetch();

test(
    'Collaborative achievement exists',
    fn () => $achievement !== false
);

test(
    'Collaborative achievement title is correct',
    fn () => ($achievement['title'] ?? null)
        === 'Christmas Teamwork'
);

test(
    'Collaborative achievement awards 35 gifts',
    fn () => (int) ($achievement['gift_reward'] ?? 0)
        === 35
);

test(
    'Collaborative achievement awards 100 XP',
    fn () => (int) ($achievement['xp_reward'] ?? 0)
        === 100
);

test(
    'Collaborative reward requires a transaction',
    fn () => rejects(
        fn () => Rewards::awardCollaborativeCompletion(
            $connection,
            1,
            1
        ),
        LogicException::class
    )
);

// Invalid player operations.

test(
    'Invalid player cannot create a room',
    fn () => rejects(
        fn () => Collaboration::create(
            0,
            4,
            'workshop',
            'normal'
        ),
        InvalidArgumentException::class
    )
);

test(
    'Invalid player cannot join a room',
    fn () => rejects(
        fn () => Collaboration::join(
            0,
            'ABCDEF123456'
        ),
        InvalidArgumentException::class
    )
);

test(
    'Invalid player cannot retrieve room state',
    fn () => rejects(
        fn () => Collaboration::state(0, 1),
        InvalidArgumentException::class
    )
);

test(
    'Invalid player cannot start a room',
    fn () => rejects(
        fn () => Collaboration::start(0, 1),
        InvalidArgumentException::class
    )
);

test(
    'Invalid player cannot submit a move',
    fn () => rejects(
        fn () => Collaboration::move(0, 1, 0, 0),
        InvalidArgumentException::class
    )
);

test(
    'Invalid player cannot abandon a room',
    fn () => rejects(
        fn () => Collaboration::abandon(0, 1),
        InvalidArgumentException::class
    )
);

test(
    'Invalid player cannot retrieve room history',
    fn () => rejects(
        fn () => Collaboration::getHistory(0),
        InvalidArgumentException::class
    )
);

test(
    'Rejected operations leave no active transaction',
    fn () => !$connection->inTransaction()
);

echo "\n========================================\n";
echo "Collaboration Test Summary\n";
echo "Passed: {$passed}\n";
echo "Failed: {$failed}\n";
echo "Total: {$total}\n";
echo "========================================\n";

exit($failed > 0 ? 1 : 0);