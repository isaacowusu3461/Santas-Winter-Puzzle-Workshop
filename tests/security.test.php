<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('This test must be run from the command line.');
}

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/database.php';

$passed = 0;
$failed = 0;

// Run each security test independently.
function check(string $name, callable $callback): void
{
    global $passed, $failed;

    try {
        if ($callback() !== true) {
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

// Create a simulated database driver error.
function databaseError(int $code): PDOException
{
    $error = new PDOException('Test database error');

    $error->errorInfo = [
        'HY000',
        $code,
        'Simulated database error'
    ];

    return $error;
}

check(
    'Strict session mode enabled',
    fn () => ini_get('session.use_strict_mode') === '1'
);

check(
    'Cookie-only sessions enabled',
    fn () => ini_get('session.use_only_cookies') === '1'
);

check(
    'Session identifiers disabled in URLs',
    fn () => ini_get('session.use_trans_sid') === '0'
);

check(
    'Custom session name configured',
    fn () => session_name() === 'santa_workshop_session'
);

check(
    'Session cookie uses HttpOnly',
    fn () => session_get_cookie_params()['httponly'] === true
);

check(
    'Session cookie uses SameSite Lax',
    fn () => session_get_cookie_params()['samesite'] === 'Lax'
);

check(
    'Session cookie expires when browser session ends',
    fn () => session_get_cookie_params()['lifetime'] === 0
);

check(
    'Security header function exists',
    fn () => function_exists('sendSecurityHeaders')
);

check(
    'CSRF token has 64 hexadecimal characters',
    function () {
        $token = csrfToken();

        return strlen($token) === 64 &&
            ctype_xdigit($token);
    }
);

check(
    'Valid CSRF token accepted',
    fn () => verifyCsrfToken(csrfToken())
);

check(
    'Empty CSRF token rejected',
    fn () => !verifyCsrfToken('')
);

check(
    'Short CSRF token rejected',
    fn () => !verifyCsrfToken('abc123')
);

check(
    'Oversized CSRF token rejected',
    fn () => !verifyCsrfToken(str_repeat('a', 65))
);

check(
    'Non-hexadecimal CSRF token rejected',
    fn () => !verifyCsrfToken(str_repeat('z', 64))
);

check(
    'Array CSRF token rejected',
    fn () => !verifyCsrfToken(['token'])
);

check(
    'Null CSRF token rejected',
    fn () => !verifyCsrfToken(null)
);

check(
    'Incorrect CSRF token rejected',
    function () {
        $token = csrfToken();

        $incorrect = (
            $token[0] === 'a' ? 'b' : 'a'
        ) . substr($token, 1);

        return !verifyCsrfToken($incorrect);
    }
);

check(
    'Malformed stored CSRF token replaced',
    function () {
        $_SESSION['csrf_token'] = ['invalid'];

        $token = csrfToken();

        return strlen($token) === 64 &&
            ctype_xdigit($token);
    }
);

check(
    'Malformed stored CSRF token rejected',
    function () {
        $_SESSION['csrf_token'] = ['invalid'];

        $result = !verifyCsrfToken(
            str_repeat('a', 64)
        );

        csrfToken();

        return $result;
    }
);

check(
    'Guest session is not authenticated',
    function () {
        unset($_SESSION['user_id']);

        return !isLoggedIn() &&
            currentUserId() === null;
    }
);

check(
    'Positive integer user identifier accepted',
    function () {
        $_SESSION['user_id'] = 10;

        return isLoggedIn() &&
            currentUserId() === 10;
    }
);

foreach (
    [0, -1, '10', [], true, null] as $invalidId
) {
    check(
        'Invalid session identifier rejected: ' .
            json_encode($invalidId),

        function () use ($invalidId) {
            $_SESSION['user_id'] = $invalidId;

            return !isLoggedIn() &&
                currentUserId() === null;
        }
    );
}

unset($_SESSION['user_id']);

check(
    'HTML script tags escaped',
    fn () => escapeHtml('<script>') ===
        '&lt;script&gt;'
);

check(
    'HTML attribute quotes escaped',
    fn () => escapeHtml('"') === '&quot;'
);

check(
    'HTML ampersands escaped',
    fn () => escapeHtml('&') === '&amp;'
);

check(
    'Flash message retrieved once',
    function () {
        setFlashMessage('success', 'Test message');

        $message = getFlashMessage();

        return $message['message'] === 'Test message' &&
            getFlashMessage() === null;
    }
);

check(
    'Malformed flash message rejected',
    function () {
        $_SESSION['flash'] = 'invalid';

        return getFlashMessage() === null;
    }
);

check(
    'Database deadlock can be retried',
    fn () => Database::isRetryableTransactionError(
        databaseError(1213)
    )
);

check(
    'Database lock timeout can be retried',
    fn () => Database::isRetryableTransactionError(
        databaseError(1205)
    )
);

check(
    'Duplicate database entry is not retried',
    fn () => !Database::isRetryableTransactionError(
        databaseError(1062)
    )
);

check(
    'Foreign key violation is not retried',
    fn () => !Database::isRetryableTransactionError(
        databaseError(1452)
    )
);

check(
    'Database syntax error is not retried',
    fn () => !Database::isRetryableTransactionError(
        databaseError(1064)
    )
);

check(
    'Application validation error is not retried',
    fn () => !Database::isRetryableTransactionError(
        new InvalidArgumentException('Invalid input')
    )
);

check(
    'Database transaction retries a locking conflict',
    function () {
        $attempts = 0;

        $result = Database::transaction(
            function (PDO $connection) use (&$attempts) {
                $attempts++;

                if ($attempts === 1) {
                    throw databaseError(1213);
                }

                return 'success';
            }
        );

        return $result === 'success' &&
            $attempts === 2;
    }
);

check(
    'Database retries are limited to three attempts',
    function () {
        $attempts = 0;

        try {
            Database::transaction(
                function (PDO $connection) use (&$attempts) {
                    $attempts++;

                    throw databaseError(1213);
                }
            );

            return false;

        } catch (PDOException $error) {
            return $attempts === 3 &&
                !Database::connect()->inTransaction();
        }
    }
);

check(
    'Non-retryable errors execute only once',
    function () {
        $attempts = 0;

        try {
            Database::transaction(
                function (PDO $connection) use (&$attempts) {
                    $attempts++;

                    throw new DomainException(
                        'Test validation error'
                    );
                }
            );

            return false;

        } catch (DomainException $error) {
            return $attempts === 1 &&
                !Database::connect()->inTransaction();
        }
    }
);

check(
    'Nested transactions are rejected',
    function () {
        $connection = Database::connect();

        $connection->beginTransaction();

        try {
            Database::transaction(
                fn (PDO $connection) => true
            );

            return false;

        } catch (LogicException $error) {
            return $connection->inTransaction();

        } finally {
            $connection->rollBack();
        }
    }
);

$_SESSION = [];

session_destroy();

Database::disconnect();

echo "\n========================================\n";
echo "Security Test Summary\n";
echo "Passed: $passed\n";
echo "Failed: $failed\n";
echo "Total: " . ($passed + $failed) . "\n";
echo "========================================\n";

exit($failed === 0 ? 0 : 1);