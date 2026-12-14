<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/achievements.php';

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

// Compare expected and actual values.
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

// Verify that invalid input is rejected.
function expectException(callable $callback): void
{
    try {

        $callback();

    } catch (InvalidArgumentException $error) {

        return;
    }

    throw new RuntimeException(
        'Expected InvalidArgumentException.'
    );
}

// Create a sample completed game.
function completedGame(array $overrides = []): array
{
    return array_replace(
        [
            'id' => 1,
            'status' => 'completed',
            'board_size' => 4,
            'theme' => 'workshop',
            'elapsed_ms' => 90000,
            'moves' => 50,
            'hints_used' => 1,
            'undos_used' => 0,
            'magic_used' => 0
        ],
        $overrides
    );
}

// Create several unique completed games.
function completedGames(int $count): array
{
    $games = [];

    for ($i = 1; $i <= $count; $i++) {

        $games[] = completedGame([
            'id' => $i
        ]);
    }

    return $games;
}

// Check whether an achievement is eligible.
function hasAchievement(
    array $games,
    string $code
): bool {
    return in_array(
        $code,
        Achievements::evaluate($games)['eligible_codes'],
        true
    );
}

echo "\nAchievement Engine Tests\n";
echo "========================\n\n";

// Completion and input validation.

test('T1: Valid completed game is accepted', function () {

    expect(
        true,
        Achievements::isValidCompletedGame(completedGame())
    );
});

test('T2: Playing game is rejected', function () {

    expect(
        false,
        Achievements::isValidCompletedGame(
            completedGame(['status' => 'playing'])
        )
    );
});

test('T3: Abandoned game is rejected', function () {

    expect(
        false,
        Achievements::isValidCompletedGame(
            completedGame(['status' => 'abandoned'])
        )
    );
});

test('T4: Unsupported board size is rejected', function () {

    expect(
        false,
        Achievements::isValidCompletedGame(
            completedGame(['board_size' => 5])
        )
    );
});

test('T5: Unsupported theme is rejected', function () {

    expect(
        false,
        Achievements::isValidCompletedGame(
            completedGame(['theme' => 'unknown'])
        )
    );
});

test('T6: Negative elapsed time is rejected', function () {

    expect(
        false,
        Achievements::isValidCompletedGame(
            completedGame(['elapsed_ms' => -1])
        )
    );
});

test('T7: Zero moves are rejected', function () {

    expect(
        false,
        Achievements::isValidCompletedGame(
            completedGame(['moves' => 0])
        )
    );
});

test('T8: String counters are rejected', function () {

    expect(
        false,
        Achievements::isValidCompletedGame(
            completedGame(['hints_used' => '1'])
        )
    );
});

test('T9: Missing assistance data is rejected', function () {

    $game = completedGame();

    unset($game['magic_used']);

    expect(
        false,
        Achievements::isValidCompletedGame($game)
    );
});

test('T10: Empty history unlocks nothing', function () {

    expect(
        [],
        Achievements::evaluate([])['eligible_codes']
    );
});

// Completion milestones.

test('T11: First completed puzzle unlocks First Gift', function () {

    expect(
        true,
        hasAchievement(
            completedGames(1),
            'first_puzzle'
        )
    );
});

test('T12: Two puzzles do not unlock Workshop Helper', function () {

    expect(
        false,
        hasAchievement(
            completedGames(2),
            'three_puzzles'
        )
    );
});

test('T13: Three puzzles unlock Workshop Helper', function () {

    expect(
        true,
        hasAchievement(
            completedGames(3),
            'three_puzzles'
        )
    );
});

test('T14: Nine puzzles do not unlock Master Elf', function () {

    expect(
        false,
        hasAchievement(
            completedGames(9),
            'ten_puzzles'
        )
    );
});

test('T15: Ten puzzles unlock Master Elf', function () {

    expect(
        true,
        hasAchievement(
            completedGames(10),
            'ten_puzzles'
        )
    );
});

test('T16: Duplicate sessions are counted once', function () {

    $game = completedGame();

    $progress = Achievements::calculateProgress([
        $game,
        $game,
        $game
    ]);

    expect(1, $progress['completed_games']);
});

test('T17: Abandoned games do not increase progress', function () {

    $games = [
        completedGame(),
        completedGame([
            'id' => 2,
            'status' => 'abandoned'
        ])
    ];

    expect(
        1,
        Achievements::calculateProgress(
            $games
        )['completed_games']
    );
});

// Speed achievements.

test('T18: Completion below 60 seconds qualifies', function () {

    expect(
        true,
        hasAchievement(
            [completedGame(['elapsed_ms' => 59999])],
            'speed_solver'
        )
    );
});

test('T19: Exactly 60 seconds does not qualify', function () {

    expect(
        false,
        hasAchievement(
            [completedGame(['elapsed_ms' => 60000])],
            'speed_solver'
        )
    );
});

test('T20: Fastest completed game is selected', function () {

    $games = [
        completedGame([
            'id' => 1,
            'elapsed_ms' => 90000
        ]),
        completedGame([
            'id' => 2,
            'elapsed_ms' => 45000
        ])
    ];

    expect(
        45000,
        Achievements::calculateProgress(
            $games
        )['fastest_time_ms']
    );
});

// Assistance achievements.

test('T21: Unassisted completion qualifies', function () {

    expect(
        true,
        hasAchievement(
            [completedGame(['hints_used' => 0])],
            'no_assistance'
        )
    );
});

test('T22: Using a hint prevents independent achievement', function () {

    expect(
        false,
        hasAchievement(
            [completedGame(['hints_used' => 1])],
            'no_assistance'
        )
    );
});

test('T23: Using undo prevents independent achievement', function () {

    expect(
        false,
        hasAchievement(
            [completedGame([
                'hints_used' => 0,
                'undos_used' => 1
            ])],
            'no_assistance'
        )
    );
});

test('T24: Using magic prevents independent achievement', function () {

    expect(
        false,
        hasAchievement(
            [completedGame([
                'hints_used' => 0,
                'magic_used' => 1
            ])],
            'no_assistance'
        )
    );
});

// Board size achievements.

test('T25: Six by six board does not qualify', function () {

    expect(
        false,
        hasAchievement(
            [completedGame(['board_size' => 6])],
            'large_board'
        )
    );
});

test('T26: Eight by eight board qualifies', function () {

    expect(
        true,
        hasAchievement(
            [completedGame(['board_size' => 8])],
            'large_board'
        )
    );
});

test('T27: Ten by ten board qualifies', function () {

    expect(
        true,
        hasAchievement(
            [completedGame(['board_size' => 10])],
            'large_board'
        )
    );
});

// Theme achievements.

test('T28: One theme does not unlock Festive Explorer', function () {

    expect(
        false,
        hasAchievement(
            completedGames(3),
            'all_themes'
        )
    );
});

test('T29: Two themes do not unlock Festive Explorer', function () {

    $games = [
        completedGame(),
        completedGame([
            'id' => 2,
            'theme' => 'village'
        ])
    ];

    expect(
        false,
        hasAchievement($games, 'all_themes')
    );
});

test('T30: All three themes unlock Festive Explorer', function () {

    $games = [
        completedGame(),
        completedGame([
            'id' => 2,
            'theme' => 'village'
        ]),
        completedGame([
            'id' => 3,
            'theme' => 'winter'
        ])
    ];

    expect(
        true,
        hasAchievement($games, 'all_themes')
    );
});

test('T31: Abandoned theme does not count', function () {

    $games = [
        completedGame(),
        completedGame([
            'id' => 2,
            'theme' => 'village'
        ]),
        completedGame([
            'id' => 3,
            'theme' => 'winter',
            'status' => 'abandoned'
        ])
    ];

    expect(
        false,
        hasAchievement($games, 'all_themes')
    );
});

test('T32: Solo games cannot unlock collaborative achievement', function () {

    expect(
        false,
        hasAchievement(
            completedGames(20),
            'collaborative_win'
        )
    );
});

// Duplicate reward protection.

test('T33: Previously unlocked achievements are excluded', function () {

    expect(
        ['three_puzzles'],
        Achievements::getNewAchievementCodes(
            ['first_puzzle', 'three_puzzles'],
            ['first_puzzle']
        )
    );
});

test('T34: Duplicate and unknown codes are ignored', function () {

    expect(
        ['first_puzzle'],
        Achievements::getNewAchievementCodes(
            [
                'first_puzzle',
                'first_puzzle',
                'unknown'
            ],
            []
        )
    );
});

test('T35: Fully unlocked achievements return no new codes', function () {

    expect(
        [],
        Achievements::getNewAchievementCodes(
            Achievements::CODES,
            Achievements::CODES
        )
    );
});

// Reward calculations.

test('T36: Empty rewards return zero totals', function () {

    expect(
        [
            'gifts' => 0,
            'experience_points' => 0,
            'achievement_count' => 0
        ],
        Achievements::calculateRewards([])
    );
});

test('T37: First achievement reward is calculated correctly', function () {

    expect(
        [
            'gifts' => 10,
            'experience_points' => 25,
            'achievement_count' => 1
        ],
        Achievements::calculateRewards([
            [
                'achievement_code' => 'first_puzzle',
                'gift_reward' => 10,
                'xp_reward' => 25
            ]
        ])
    );
});

test('T38: Multiple rewards are added correctly', function () {

    expect(
        [
            'gifts' => 30,
            'experience_points' => 75,
            'achievement_count' => 2
        ],
        Achievements::calculateRewards([
            [
                'achievement_code' => 'first_puzzle',
                'gift_reward' => 10,
                'xp_reward' => 25
            ],
            [
                'achievement_code' => 'three_puzzles',
                'gift_reward' => 20,
                'xp_reward' => 50
            ]
        ])
    );
});

test('T39: Duplicate rewards are counted once', function () {

    $definition = [
        'achievement_code' => 'first_puzzle',
        'gift_reward' => 10,
        'xp_reward' => 25
    ];

    expect(
        [
            'gifts' => 10,
            'experience_points' => 25,
            'achievement_count' => 1
        ],
        Achievements::calculateRewards([
            $definition,
            $definition
        ])
    );
});

test('T40: Negative rewards are rejected', function () {

    expectException(function () {

        Achievements::calculateRewards([
            [
                'achievement_code' => 'first_puzzle',
                'gift_reward' => -10,
                'xp_reward' => 25
            ]
        ]);
    });
});

test('T41: Unknown achievement rewards are rejected', function () {

    expectException(function () {

        Achievements::calculateRewards([
            [
                'achievement_code' => 'unknown',
                'gift_reward' => 10,
                'xp_reward' => 25
            ]
        ]);
    });
});

test('T42: Noninteger rewards are rejected', function () {

    expectException(function () {

        Achievements::calculateRewards([
            [
                'achievement_code' => 'first_puzzle',
                'gift_reward' => '10',
                'xp_reward' => 25
            ]
        ]);
    });
});

// Player level progression.

test('T43: Zero experience starts at level one', function () {

    expect(1, Achievements::calculateLevel(0));
});

test('T44: Ninety-nine experience remains level one', function () {

    expect(1, Achievements::calculateLevel(99));
});

test('T45: One hundred experience unlocks level two', function () {

    expect(2, Achievements::calculateLevel(100));
});

test('T46: Multiple levels are calculated correctly', function () {

    expect(7, Achievements::calculateLevel(675));
});

test('T47: Level progress is calculated correctly', function () {

    expect(
        [
            'level' => 3,
            'total_experience' => 250,
            'current_level_experience' => 50,
            'experience_for_next_level' => 50,
            'progress_percentage' => 50.0
        ],
        Achievements::getLevelProgress(250)
    );
});

test('T48: Negative experience is rejected', function () {

    expectException(function () {

        Achievements::calculateLevel(-1);
    });
});

// Transaction identifiers.

test('T49: Transaction key is deterministic', function () {

    expect(
        'achievement:15:first_puzzle',
        Achievements::getTransactionKey(
            15,
            'first_puzzle'
        )
    );
});

test('T50: Different accounts receive different transaction keys', function () {

    expect(
        false,
        Achievements::getTransactionKey(
            1,
            'first_puzzle'
        ) === Achievements::getTransactionKey(
            2,
            'first_puzzle'
        )
    );
});

echo "\n========================\n";
echo "Passed: {$passed}\n";
echo "Failed: {$failed}\n";
echo "Total: " . ($passed + $failed) . "\n";

if ($failed > 0) {

    echo "\nSome achievement tests failed.\n";

    exit(1);
}

echo "\nAll achievement engine tests passed.\n";

exit(0);