<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

require_once __DIR__ . '/../includes/gameplay.php';

require_once __DIR__ . '/../includes/auth.php';

$passed = 0;

$failed = 0;

$testUsers = [];

$testPuzzles = [];

// Run an individual test.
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

        echo $error->getMessage() . "\n";
    }
}

// Verify a test condition.
function expect(
    bool $condition,
    string $message = 'Unexpected test result.'
): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

// Verify that an invalid operation is rejected.
function expectRejected(callable $callback): void
{
    try {

        $callback();

    } catch (GameplayException $error) {

        return;
    }

    throw new RuntimeException(
        'Expected the operation to be rejected.'
    );
}

// Create a temporary player.
function createTestPlayer(): int
{
    global $testUsers;

    $suffix = bin2hex(random_bytes(8));

    $result = Auth::register([
        'username' => 'game_' . $suffix,

        'email' =>
            $suffix . '@example.test',

        'display_name' =>
            'Gameplay Test Player',

        'password' =>
            'WorkshopTest123!',

        'confirm_password' =>
            'WorkshopTest123!'
    ]);

    expect(
        !empty($result['success']),
        'Unable to create test account: ' .
        json_encode($result)
    );

    $id = (int) $result['user_id'];

    $testUsers[] = $id;

    return $id;
}

// Create a unique game configuration.
function configuration(
    int $size = 4,
    string $theme = 'workshop',
    string $mode = 'numbers'
): array {
    return [
        'client_session_id' =>
            'test_' . bin2hex(random_bytes(16)),

        'board_size' => $size,

        'theme' => $theme,

        'visual_mode' => $mode
    ];
}

// Start a game and track its puzzle configuration.
function startTestGame(
    int $userId,
    ?array $config = null
): array {
    global $testPuzzles;

    $game = Gameplay::start(
        $userId,
        $config ?? configuration()
    );

    $row = Database::query(
        'SELECT puzzle_id
         FROM game_sessions
         WHERE id = ?',
        [$game['id']]
    )->fetch();

    $testPuzzles[] = (int) $row['puzzle_id'];

    return $game;
}

// Submit the next gameplay action.
function recordAction(
    int $userId,
    array $game,
    string $type,
    array $details = []
): array {
    return Gameplay::record(
        $userId,
        array_merge(
            $details,
            [
                'session_id' => $game['id'],

                'sequence' =>
                    $game['sequence'] + 1,

                'type' => $type
            ]
        )
    );
}

// Prepare a game that is one legal move from completion.
// This is a database fixture used only during CLI testing.
function nearSolvedGame(int $userId): array
{
    $game = startTestGame($userId);

    $board = [
        1, 2, 3, 4,
        5, 6, 7, 8,
        9, 10, 11, 12,
        13, 14, 0, 15
    ];

    $json = json_encode(
        $board,
        JSON_THROW_ON_ERROR
    );

    Database::query(
        'UPDATE game_sessions
         SET initial_board = ?
         WHERE id = ?
         AND user_id = ?',
        [
            $json,
            $game['id'],
            $userId
        ]
    );

    Database::query(
        'UPDATE puzzle_configurations
         SET initial_board = ?
         WHERE id = (
            SELECT puzzle_id
            FROM game_sessions
            WHERE id = ?
         )',
        [$json, $game['id']]
    );

    return Gameplay::state(
        $userId,
        $game['id']
    );
}

// -------------------------
// Puzzle logic tests
// -------------------------

test('T1 - Solved 4x4 board', function () {

    expect(
        Gameplay::createSolvedBoard(4) === [
            1, 2, 3, 4,
            5, 6, 7, 8,
            9, 10, 11, 12,
            13, 14, 15, 0
        ]
    );
});

test('T2 - All supported board sizes', function () {

    foreach ([3, 4, 6, 8, 10] as $size) {

        expect(
            count(
                Gameplay::createSolvedBoard($size)
            ) === $size * $size
        );
    }
});

test('T3 - Unsupported board size rejected', function () {

    expectRejected(
        fn () => Gameplay::createSolvedBoard(5)
    );
});

test('T4 - Valid board accepted', function () {

    expect(
        Gameplay::isValidBoard(
            Gameplay::createSolvedBoard(4),
            4
        )
    );
});

test('T5 - Duplicate tile rejected', function () {

    $board = Gameplay::createSolvedBoard(4);

    $board[0] = 2;

    expect(
        !Gameplay::isValidBoard($board, 4)
    );
});

test('T6 - Missing tile rejected', function () {

    $board = Gameplay::createSolvedBoard(4);

    array_pop($board);

    expect(
        !Gameplay::isValidBoard($board, 4)
    );
});

test('T7 - Noninteger tile rejected', function () {

    $board = Gameplay::createSolvedBoard(4);

    $board[0] = '1';

    expect(
        !Gameplay::isValidBoard($board, 4)
    );
});

test('T8 - Solved board is recognized', function () {

    expect(
        Gameplay::isSolved(
            Gameplay::createSolvedBoard(4),
            4
        )
    );
});

test('T9 - Solved board is solvable', function () {

    expect(
        Gameplay::isSolvable(
            Gameplay::createSolvedBoard(4),
            4
        )
    );
});

test('T10 - Unsolvable board rejected', function () {

    $board = Gameplay::createSolvedBoard(4);

    [$board[0], $board[1]] = [
        $board[1],
        $board[0]
    ];

    expect(
        !Gameplay::isSolvable($board, 4)
    );
});

test('T11 - Generated boards are solvable', function () {

    foreach ([3, 4, 6, 8, 10] as $size) {

        for ($i = 0; $i < 5; $i++) {

            $board = Gameplay::generateBoard(
                $size
            );

            expect(
                Gameplay::isSolvable(
                    $board,
                    $size
                )
            );
        }
    }
});

test('T12 - Generated boards are not solved', function () {

    foreach ([3, 4, 6, 8, 10] as $size) {

        expect(
            !Gameplay::isSolved(
                Gameplay::generateBoard($size),
                $size
            )
        );
    }
});

test('T13 - Legal moves are identified', function () {

    $board = Gameplay::createSolvedBoard(4);

    $moves = Gameplay::getLegalMoves(
        $board,
        4
    );

    sort($moves);

    expect($moves === [11, 14]);
});

test('T14 - Nonadjacent move rejected', function () {

    $board = Gameplay::createSolvedBoard(4);

    expect(
        !Gameplay::canMove($board, 4, 0)
    );
});

test('T15 - Legal move swaps the blank', function () {

    $board = Gameplay::createSolvedBoard(4);

    $board = Gameplay::moveTile(
        $board,
        4,
        14
    );

    expect($board[14] === 0);

    expect($board[15] === 15);
});

test('T16 - Illegal move throws an error', function () {

    expectRejected(
        fn () => Gameplay::moveTile(
            Gameplay::createSolvedBoard(4),
            4,
            0
        )
    );
});

test('T17 - Manhattan distance of solved board', function () {

    expect(
        Gameplay::manhattanDistance(
            Gameplay::createSolvedBoard(4),
            4
        ) === 0
    );
});

test('T18 - Hint identifies the completing move', function () {

    $board = [
        1, 2, 3, 4,
        5, 6, 7, 8,
        9, 10, 11, 12,
        13, 14, 0, 15
    ];

    expect(
        Gameplay::findHint($board, 4) === 15
    );
});

// -------------------------
// Database gameplay tests
// -------------------------

try {

    $userId = createTestPlayer();

    $otherUserId = createTestPlayer();

    test('T19 - Game session is created', function () use (
        $userId
    ) {

        $game = startTestGame($userId);

        expect($game['id'] > 0);

        expect($game['status'] === 'playing');

        expect($game['sequence'] === 0);
    });

    test('T20 - Game configuration is persisted', function () use (
        $userId
    ) {

        $game = startTestGame(
            $userId,
            configuration(
                6,
                'winter',
                'combined'
            )
        );

        expect($game['board_size'] === 6);

        expect($game['theme'] === 'winter');

        expect(
            $game['visual_mode'] === 'combined'
        );

        expect(count($game['board']) === 36);
    });

    test('T21 - Invalid configuration rejected', function () use (
        $userId
    ) {

        expectRejected(
            fn () => Gameplay::start(
                $userId,
                configuration(5)
            )
        );
    });

    test('T22 - Duplicate start returns the same game', function () use (
        $userId
    ) {

        $config = configuration();

        $first = startTestGame(
            $userId,
            $config
        );

        $second = Gameplay::start(
            $userId,
            $config
        );

        expect(
            $first['id'] === $second['id']
        );
    });

    test('T23 - New game abandons previous attempt', function () use (
        $userId
    ) {

        $first = startTestGame($userId);

        startTestGame($userId);

        $state = Gameplay::state(
            $userId,
            $first['id']
        );

        expect(
            $state['status'] === 'abandoned'
        );
    });

    test('T24 - Legal move is persisted', function () use (
        $userId
    ) {

        $game = startTestGame($userId);

        $index = Gameplay::getLegalMoves(
            $game['board'],
            4
        )[0];

        $updated = recordAction(
            $userId,
            $game,
            'move',
            ['index' => $index]
        );

        expect($updated['moves'] === 1);

        expect($updated['sequence'] === 1);

        expect(
            $updated['board'] !== $game['board']
        );
    });

    test('T25 - Illegal server move rejected', function () use (
        $userId
    ) {

        $game = startTestGame($userId);

        expectRejected(
            fn () => recordAction(
                $userId,
                $game,
                'move',
                ['index' => 999]
            )
        );

        $state = Gameplay::state(
            $userId,
            $game['id']
        );

        expect($state['moves'] === 0);

        expect($state['sequence'] === 0);
    });

    test('T26 - Invalid action preserves board', function () use (
        $userId
    ) {

        $game = startTestGame($userId);

        $updated = recordAction(
            $userId,
            $game,
            'invalid'
        );

        expect($updated['invalid_moves'] === 1);

        expect(
            $updated['board'] === $game['board']
        );
    });

    test('T27 - Duplicate move is not counted twice', function () use (
        $userId
    ) {

        $game = startTestGame($userId);

        $index = Gameplay::getLegalMoves(
            $game['board'],
            4
        )[0];

        $first = recordAction(
            $userId,
            $game,
            'move',
            ['index' => $index]
        );

        $second = recordAction(
            $userId,
            $game,
            'move',
            ['index' => $index]
        );

        expect($second['moves'] === 1);

        expect(
            $first['board'] === $second['board']
        );
    });

    test('T28 - Incorrect sequence rejected', function () use (
        $userId
    ) {

        $game = startTestGame($userId);

        expectRejected(
            fn () => Gameplay::record(
                $userId,
                [
                    'session_id' => $game['id'],
                    'sequence' => 10,
                    'type' => 'hint'
                ]
            )
        );
    });

    test('T29 - Hint is recorded', function () use (
        $userId
    ) {

        $game = startTestGame($userId);

        $updated = recordAction(
            $userId,
            $game,
            'hint'
        );

        expect($updated['hints_used'] === 1);

        expect(
            is_int($updated['hint_index'])
        );

        expect(
            Gameplay::canMove(
                $updated['board'],
                4,
                $updated['hint_index']
            )
        );
    });

    test('T30 - Hint limit is enforced', function () use (
        $userId
    ) {

        $game = startTestGame($userId);

        for ($i = 0; $i < 3; $i++) {

            $game = recordAction(
                $userId,
                $game,
                'hint'
            );
        }

        expect($game['hints_used'] === 3);

        expectRejected(
            fn () => recordAction(
                $userId,
                $game,
                'hint'
            )
        );
    });

    test('T31 - Duplicate hint retains original hint', function () use (
        $userId
    ) {

        $game = startTestGame($userId);

        $first = recordAction(
            $userId,
            $game,
            'hint'
        );

        $second = recordAction(
            $userId,
            $game,
            'hint'
        );

        expect($second['hints_used'] === 1);

        expect(
            $first['hint_index']
            === $second['hint_index']
        );
    });

    test('T32 - Undo restores previous board', function () use (
        $userId
    ) {

        $game = startTestGame($userId);

        $original = $game['board'];

        $index = Gameplay::getLegalMoves(
            $original,
            4
        )[0];

        $game = recordAction(
            $userId,
            $game,
            'move',
            ['index' => $index]
        );

        $game = recordAction(
            $userId,
            $game,
            'undo'
        );

        expect($game['board'] === $original);

        expect($game['moves'] === 1);

        expect($game['undos_used'] === 1);
    });

    test('T33 - Undo without moves rejected', function () use (
        $userId
    ) {

        $game = startTestGame($userId);

        expectRejected(
            fn () => recordAction(
                $userId,
                $game,
                'undo'
            )
        );
    });

    test('T34 - Undo limit is enforced', function () use (
        $userId
    ) {

        $game = startTestGame($userId);

        for ($i = 0; $i < 3; $i++) {

            $index = Gameplay::getLegalMoves(
                $game['board'],
                4
            )[0];

            $game = recordAction(
                $userId,
                $game,
                'move',
                ['index' => $index]
            );

            $game = recordAction(
                $userId,
                $game,
                'undo'
            );
        }

        $index = Gameplay::getLegalMoves(
            $game['board'],
            4
        )[0];

        $game = recordAction(
            $userId,
            $game,
            'move',
            ['index' => $index]
        );

        expectRejected(
            fn () => recordAction(
                $userId,
                $game,
                'undo'
            )
        );
    });

    test('T35 - Other players cannot read the game', function () use (
        $userId,
        $otherUserId
    ) {

        $game = startTestGame($userId);

        expectRejected(
            fn () => Gameplay::state(
                $otherUserId,
                $game['id']
            )
        );
    });

    test('T36 - Other players cannot modify the game', function () use (
        $userId,
        $otherUserId
    ) {

        $game = startTestGame($userId);

        expectRejected(
            fn () => recordAction(
                $otherUserId,
                $game,
                'hint'
            )
        );
    });

    test('T37 - Server validates puzzle completion', function () use (
        $userId
    ) {

        $game = nearSolvedGame($userId);

        $game = recordAction(
            $userId,
            $game,
            'move',
            ['index' => 15]
        );

        expect(
            $game['status'] === 'completed'
        );

        expect(
            Gameplay::isSolved(
                $game['board'],
                4
            )
        );

        expect($game['moves'] === 1);

        expect($game['end_reason'] === 'solved');
    });

    test('T38 - Completed game cannot accept new moves', function () use (
        $userId
    ) {

        $game = nearSolvedGame($userId);

        $game = recordAction(
            $userId,
            $game,
            'move',
            ['index' => 15]
        );

        expectRejected(
            fn () => recordAction(
                $userId,
                $game,
                'hint'
            )
        );
    });

    test('T39 - Abandonment and statistics persist', function () use (
        $userId
    ) {

        $before = Gameplay::statistics($userId);

        $game = startTestGame($userId);

        $game = Gameplay::abandon(
            $userId,
            $game['id'],
            'reset'
        );

        $after = Gameplay::statistics($userId);

        expect(
            $game['status'] === 'abandoned'
        );

        expect(
            $game['end_reason'] === 'reset'
        );

        expect(
            $after['games_abandoned']
            === $before['games_abandoned'] + 1
        );
    });

    test('T40 - Recent games exclude abandoned attempts', function () use (
        $userId
    ) {

        for ($i = 0; $i < 3; $i++) {

            $game = nearSolvedGame($userId);

            recordAction(
                $userId,
                $game,
                'move',
                ['index' => 15]
            );
        }

        $abandoned = startTestGame($userId);

        Gameplay::abandon(
            $userId,
            $abandoned['id']
        );

        $recent = Gameplay::recentCompleted(
            $userId,
            3
        );

        expect(count($recent) === 3);

        foreach ($recent as $game) {

            expect(
                $game['id'] !== $abandoned['id']
            );
        }
    });

} catch (Throwable $error) {

    $failed++;

    echo "\nTest setup failed:\n";

    echo $error->getMessage() . "\n";

} finally {

    // Remove temporary test users and their gameplay records.
    try {

        foreach ($testUsers as $userId) {

            Database::query(
                'DELETE FROM users
                 WHERE id = ?',
                [$userId]
            );
        }

        // Puzzle configurations are not removed by user deletion.
        foreach (
            array_unique($testPuzzles)
            as $puzzleId
        ) {

            Database::query(
                'DELETE FROM puzzle_configurations
                 WHERE id = ?',
                [$puzzleId]
            );
        }

        echo "\nTemporary test records removed.\n";

    } catch (Throwable $error) {

        $failed++;

        echo "\nTest cleanup failed:\n";

        echo $error->getMessage() . "\n";
    }

    Database::disconnect();
}

echo "\n------------------------------\n";

echo "Passed: $passed\n";

echo "Failed: $failed\n";

echo "Total: " . ($passed + $failed) . "\n";

echo "------------------------------\n";

exit($failed > 0 ? 1 : 0);