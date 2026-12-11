<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('This test must be run from the command line.');
}

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/session.php';

$passed = 0;
$failed = 0;
$testUsers = [];

// Run a test and record the result.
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

// Verify a test condition.
function expect(
    bool $condition,
    string $message = 'Assertion failed.'
): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

// Generate unique registration data.
function validData(): array
{
    $suffix = bin2hex(random_bytes(8));

    return [
        'username' => 'auth_' . $suffix,
        'email' => $suffix . '@example.test',
        'display_name' => 'Workshop Test Player',
        'password' => 'WorkshopTest123!',
        'confirm_password' => 'WorkshopTest123!'
    ];
}

// Register a temporary player.
function registerTestUser(?array $data = null): array
{
    global $testUsers;

    $data = $data ?? validData();

    $result = Auth::register($data);

    expect(
        $result['success'] === true,
        json_encode($result)
    );

    $testUsers[] = $result['user_id'];

    return [
        'id' => $result['user_id'],
        'data' => $data
    ];
}

// T1: Accept valid registration data.
test('T1 - Valid registration data is accepted', function () {

    expect(
        Auth::validateRegistration(validData()) === []
    );
});

// T2: Reject missing fields.
test('T2 - Missing registration fields are rejected', function () {

    $errors = Auth::validateRegistration([]);

    expect(isset($errors['username']));
    expect(isset($errors['email']));
    expect(isset($errors['display_name']));
    expect(isset($errors['password']));
});

// T3: Reject invalid usernames.
test('T3 - Invalid usernames are rejected', function () {

    $data = validData();

    $data['username'] = 'bad username!';

    expect(
        isset(
            Auth::validateRegistration($data)['username']
        )
    );
});

// T4: Reject short usernames.
test('T4 - Short usernames are rejected', function () {

    $data = validData();

    $data['username'] = 'ab';

    expect(
        isset(
            Auth::validateRegistration($data)['username']
        )
    );
});

// T5: Reject long usernames.
test('T5 - Long usernames are rejected', function () {

    $data = validData();

    $data['username'] = str_repeat('a', 31);

    expect(
        isset(
            Auth::validateRegistration($data)['username']
        )
    );
});

// T6: Reject invalid email addresses.
test('T6 - Invalid email addresses are rejected', function () {

    $data = validData();

    $data['email'] = 'invalid-email';

    expect(
        isset(
            Auth::validateRegistration($data)['email']
        )
    );
});

// T7: Reject empty display names.
test('T7 - Empty display names are rejected', function () {

    $data = validData();

    $data['display_name'] = '   ';

    expect(
        isset(
            Auth::validateRegistration($data)['display_name']
        )
    );
});

// T8: Reject long display names.
test('T8 - Long display names are rejected', function () {

    $data = validData();

    $data['display_name'] = str_repeat('a', 81);

    expect(
        isset(
            Auth::validateRegistration($data)['display_name']
        )
    );
});

// T9: Reject short passwords.
test('T9 - Short passwords are rejected', function () {

    $data = validData();

    $data['password'] = '1234567';
    $data['confirm_password'] = '1234567';

    expect(
        isset(
            Auth::validateRegistration($data)['password']
        )
    );
});

// T10: Reject passwords above the supported length.
test('T10 - Oversized passwords are rejected', function () {

    $data = validData();

    $data['password'] = str_repeat('a', 73);

    $data['confirm_password'] = $data['password'];

    expect(
        isset(
            Auth::validateRegistration($data)['password']
        )
    );
});

// T11: Reject mismatched passwords.
test('T11 - Password confirmation is validated', function () {

    $data = validData();

    $data['confirm_password'] = 'DifferentPassword123!';

    expect(
        isset(
            Auth::validateRegistration($data)['confirm_password']
        )
    );
});

// T12: Reject unexpected array input.
test('T12 - Invalid input types are rejected', function () {

    $data = validData();

    $data['email'] = ['invalid'];

    expect(
        isset(
            Auth::validateRegistration($data)['email']
        )
    );
});

// T13: Verify successful registration.
test('T13 - Registration creates a user account', function () {

    $player = registerTestUser();

    $user = Database::query(
        'SELECT id FROM users WHERE id = ?',
        [$player['id']]
    )->fetch();

    expect($user !== false);
});

// T14: Verify password hashing.
test('T14 - Passwords are stored securely', function () {

    $player = registerTestUser();

    $user = Database::query(
        'SELECT password_hash FROM users WHERE id = ?',
        [$player['id']]
    )->fetch();

    expect(
        $user['password_hash']
            !== $player['data']['password']
    );

    expect(
        password_verify(
            $player['data']['password'],
            $user['password_hash']
        )
    );
});

// T15: Verify automatic profile creation.
test('T15 - Registration creates a player profile', function () {

    $player = registerTestUser();

    $profile = Database::query(
        'SELECT * FROM user_profiles WHERE user_id = ?',
        [$player['id']]
    )->fetch();

    expect($profile !== false);

    expect(
        $profile['display_name']
            === $player['data']['display_name']
    );

    expect((int) $profile['player_level'] === 1);

    expect((int) $profile['gifts_balance'] === 0);
});

// T16: Verify automatic preference creation.
test('T16 - Registration creates default preferences', function () {

    $player = registerTestUser();

    $preferences = Database::query(
        'SELECT * FROM user_preferences WHERE user_id = ?',
        [$player['id']]
    )->fetch();

    expect($preferences !== false);

    expect($preferences['theme'] === 'workshop');

    expect(
        (int) $preferences['preferred_board_size'] === 4
    );
});

// T17: Prevent duplicate email registration.
test('T17 - Duplicate email registration is rejected', function () {

    $player = registerTestUser();

    $data = validData();

    $data['email'] = $player['data']['email'];

    $result = Auth::register($data);

    expect($result['success'] === false);
});

// T18: Prevent duplicate username registration.
test('T18 - Duplicate username registration is rejected', function () {

    $player = registerTestUser();

    $data = validData();

    $data['username'] = $player['data']['username'];

    $result = Auth::register($data);

    expect($result['success'] === false);
});

// T19: Verify successful authentication.
test('T19 - Correct credentials authenticate the player', function () {

    $player = registerTestUser();

    $result = Auth::login(
        $player['data']['email'],
        $player['data']['password']
    );

    expect($result['success'] === true);

    expect(
        $result['user']['id'] === $player['id']
    );
});

// T20: Reject incorrect passwords.
test('T20 - Incorrect passwords are rejected', function () {

    $player = registerTestUser();

    $result = Auth::login(
        $player['data']['email'],
        'IncorrectPassword!'
    );

    expect($result['success'] === false);
});

// T21: Reject unknown email addresses.
test('T21 - Unknown accounts are rejected', function () {

    $data = validData();

    $result = Auth::login(
        $data['email'],
        $data['password']
    );

    expect($result['success'] === false);
});

// T22: Normalize email addresses.
test('T22 - Email login is case insensitive', function () {

    $player = registerTestUser();

    $result = Auth::login(
        strtoupper($player['data']['email']),
        $player['data']['password']
    );

    expect($result['success'] === true);
});

// T23: Reject disabled accounts.
test('T23 - Disabled accounts cannot log in', function () {

    $player = registerTestUser();

    Database::query(
        'UPDATE users SET account_status = ? WHERE id = ?',
        ['disabled', $player['id']]
    );

    $result = Auth::login(
        $player['data']['email'],
        $player['data']['password']
    );

    expect($result['success'] === false);

    expect(Auth::getUser($player['id']) === null);
});

// T24: Reject SQL injection login attempts.
test('T24 - SQL injection login attempts fail', function () {

    $result = Auth::login(
        "' OR 1=1 -- ",
        'password'
    );

    expect($result['success'] === false);
});

// T25: Verify that login responses do not expose passwords.
test('T25 - Login responses exclude password hashes', function () {

    $player = registerTestUser();

    $result = Auth::login(
        $player['data']['email'],
        $player['data']['password']
    );

    expect($result['success'] === true);

    expect(
        !array_key_exists(
            'password_hash',
            $result['user']
        )
    );
});

// T26: Retrieve player profile information.
test('T26 - Registered player profiles can be retrieved', function () {

    $player = registerTestUser();

    $user = Auth::getUser($player['id']);

    expect($user !== null);

    expect(
        $user['username']
            === $player['data']['username']
    );

    expect(
        !array_key_exists('password_hash', $user)
    );
});

// T27: Verify CSRF token generation.
test('T27 - CSRF tokens are generated correctly', function () {

    $token = csrfToken();

    expect(strlen($token) === 64);

    expect(ctype_xdigit($token));

    expect(csrfToken() === $token);
});

// T28: Accept valid CSRF tokens.
test('T28 - Valid CSRF tokens are accepted', function () {

    expect(verifyCsrfToken(csrfToken()));
});

// T29: Reject invalid CSRF tokens.
test('T29 - Invalid CSRF tokens are rejected', function () {

    expect(!verifyCsrfToken('invalid-token'));

    expect(!verifyCsrfToken(null));

    expect(!verifyCsrfToken(['invalid']));
});

// T30: Verify HTML output escaping.
test('T30 - HTML output is escaped safely', function () {

    $input = '<script>alert("test")</script>';

    $escaped = escapeHtml($input);

    expect(!str_contains($escaped, '<script>'));

    expect(str_contains($escaped, '&lt;script&gt;'));
});

// Remove all temporary accounts created by the tests.
echo "\nCleaning up temporary accounts...\n";

foreach ($testUsers as $userId) {

    try {

        Database::query(
            'DELETE FROM users WHERE id = ?',
            [$userId]
        );

    } catch (Throwable $error) {

        $failed++;

        echo "FAIL: Could not remove test user {$userId}\n";
    }
}

$_SESSION = [];

session_destroy();

Database::disconnect();

echo "\n------------------------------\n";

echo "Passed: {$passed}\n";
echo "Failed: {$failed}\n";
echo "Total: " . ($passed + $failed) . "\n";

echo "------------------------------\n";

exit($failed > 0 ? 1 : 0);