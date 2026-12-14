<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/social.php';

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
    'Social service loads',
    fn () => class_exists('Social')
);

check(
    'Valid player identifiers',
    function () {

        Social::validatePlayers(1, 2);

        return true;
    }
);

check(
    'Self friendship rejected',
    fn () => rejects(
        fn () => Social::validatePlayers(1, 1)
    )
);

check(
    'Zero requester rejected',
    fn () => rejects(
        fn () => Social::validatePlayers(0, 2)
    )
);

check(
    'Zero receiver rejected',
    fn () => rejects(
        fn () => Social::validatePlayers(1, 0)
    )
);

check(
    'Negative requester rejected',
    fn () => rejects(
        fn () => Social::validatePlayers(-1, 2)
    )
);

check(
    'Negative receiver rejected',
    fn () => rejects(
        fn () => Social::validatePlayers(1, -2)
    )
);

check(
    'Alphabetic username accepted',
    fn () =>
        Social::validateUsername('santa') === 'santa'
);

check(
    'Alphanumeric username accepted',
    fn () =>
        Social::validateUsername('player123') === 'player123'
);

check(
    'Underscore username accepted',
    fn () =>
        Social::validateUsername('winter_player')
        === 'winter_player'
);

check(
    'Username whitespace trimmed',
    fn () =>
        Social::validateUsername(' santa ') === 'santa'
);

check(
    'Three-character username accepted',
    fn () =>
        Social::validateUsername('elf') === 'elf'
);

check(
    'Thirty-character username accepted',
    fn () =>
        Social::validateUsername(str_repeat('a', 30))
        === str_repeat('a', 30)
);

check(
    'Short username rejected',
    fn () => rejects(
        fn () => Social::validateUsername('ab')
    )
);

check(
    'Long username rejected',
    fn () => rejects(
        fn () => Social::validateUsername(
            str_repeat('a', 31)
        )
    )
);

check(
    'Empty username rejected',
    fn () => rejects(
        fn () => Social::validateUsername('')
    )
);

check(
    'Whitespace-only username rejected',
    fn () => rejects(
        fn () => Social::validateUsername('   ')
    )
);

check(
    'Username with internal spaces rejected',
    fn () => rejects(
        fn () => Social::validateUsername('winter player')
    )
);

check(
    'SQL injection username rejected',
    fn () => rejects(
        fn () => Social::validateUsername("' OR 1=1 --")
    )
);

check(
    'HTML injection username rejected',
    fn () => rejects(
        fn () => Social::validateUsername('<script>')
    )
);

check(
    'Accepted friendship decision supported',
    function () {

        Social::validateDecision('accepted');

        return true;
    }
);

check(
    'Rejected friendship decision supported',
    function () {

        Social::validateDecision('rejected');

        return true;
    }
);

check(
    'Pending decision rejected',
    fn () => rejects(
        fn () => Social::validateDecision('pending')
    )
);

check(
    'Unknown friendship decision rejected',
    fn () => rejects(
        fn () => Social::validateDecision('approved')
    )
);

check(
    'Empty friendship decision rejected',
    fn () => rejects(
        fn () => Social::validateDecision('')
    )
);

$connection = Database::connect();

check(
    'Player locking requires a transaction',
    fn () => rejects(
        fn () => Social::lockPlayers(
            $connection,
            1,
            2
        ),
        LogicException::class
    )
);

check(
    'Nonexistent player search returns null',
    fn () => Social::search(
        1,
        'missing_' . bin2hex(random_bytes(8))
    ) === null
);

check(
    'Self request rejected by service',
    fn () => rejects(
        fn () => Social::sendRequest(1, 1)
    )
);

check(
    'Invalid response decision rejected by service',
    fn () => rejects(
        fn () => Social::respond(1, 2, 'unknown')
    )
);

check(
    'Invalid removal rejected by service',
    fn () => rejects(
        fn () => Social::remove(1, 1)
    )
);

echo "\n========================================\n";
echo "Social Test Summary\n";
echo "Passed: $passed\n";
echo "Failed: $failed\n";
echo "Total: " . ($passed + $failed) . "\n";
echo "========================================\n";

exit($failed === 0 ? 0 : 1);