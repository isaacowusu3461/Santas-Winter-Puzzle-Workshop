<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('This test must be run from the command line.');
}

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/player.php';

$passed = 0;
$failed = 0;
$testUsers = [];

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

// Create a temporary player account.
function createPlayer(): int
{
    global $testUsers;

    $suffix = bin2hex(random_bytes(8));

    $result = Auth::register([
        'username' => 'player_' . $suffix,
        'email' => $suffix . '@example.test',
        'display_name' => 'Temporary Player',
        'password' => 'WorkshopTest123!',
        'confirm_password' => 'WorkshopTest123!'
    ]);

    expect(
        $result['success'] === true,
        'Temporary registration failed.'
    );

    $userId = $result['user_id'];

    $testUsers[] = $userId;

    return $userId;
}

// Generate a customized preference configuration.
function customPreferences(): array
{
    return [
        'theme' => 'winter',
        'visual_mode' => 'combined',
        'display_mode' => 'night',
        'preferred_board_size' => 6,
        'music_enabled' => true,
        'sound_enabled' => false,
        'reduced_motion' => true,
        'volume' => 75
    ];
}

// T1: Verify default preferences.
test('T1 - Default preferences are correct', function () {

    $defaults = Player::defaults();

    expect($defaults['theme'] === 'workshop');
    expect($defaults['visual_mode'] === 'numbers');
    expect($defaults['display_mode'] === 'day');
    expect($defaults['preferred_board_size'] === 4);
    expect($defaults['music_enabled'] === false);
    expect($defaults['sound_enabled'] === true);
    expect($defaults['reduced_motion'] === false);
    expect($defaults['volume'] === 40);
});

// T2: Accept valid profile data.
test('T2 - Valid profile information is accepted', function () {

    expect(
        Player::validateProfile([
            'display_name' => 'Christmas Helper',
            'bio' => 'I enjoy solving festive puzzles.'
        ]) === []
    );
});

// T3: Reject empty display names.
test('T3 - Empty display names are rejected', function () {

    $errors = Player::validateProfile([
        'display_name' => '   ',
        'bio' => ''
    ]);

    expect(isset($errors['display_name']));
});

// T4: Reject oversized display names.
test('T4 - Oversized display names are rejected', function () {

    $errors = Player::validateProfile([
        'display_name' => str_repeat('a', 81),
        'bio' => ''
    ]);

    expect(isset($errors['display_name']));
});

// T5: Reject oversized biographies.
test('T5 - Oversized biographies are rejected', function () {

    $errors = Player::validateProfile([
        'display_name' => 'Player',
        'bio' => str_repeat('a', 501)
    ]);

    expect(isset($errors['bio']));
});

// T6: Allow an empty biography.
test('T6 - Empty biographies are accepted', function () {

    expect(
        Player::validateProfile([
            'display_name' => 'Player',
            'bio' => ''
        ]) === []
    );
});

// T7: Reject invalid profile input types.
test('T7 - Invalid profile input types are rejected', function () {

    $errors = Player::validateProfile([
        'display_name' => ['invalid'],
        'bio' => ['invalid']
    ]);

    expect(isset($errors['display_name']));
    expect(isset($errors['bio']));
});

// T8: Update a player profile.
test('T8 - Profile changes are saved', function () {

    $userId = createPlayer();

    $result = Player::updateProfile($userId, [
        'display_name' => 'Updated Player',
        'bio' => 'My favorite theme is Winter Wonderland.'
    ]);

    expect($result['success'] === true);

    $user = Auth::getUser($userId);

    expect($user['display_name'] === 'Updated Player');

    expect(
        $user['bio'] ===
            'My favorite theme is Winter Wonderland.'
    );
});

// T9: Trim unnecessary whitespace.
test('T9 - Profile whitespace is normalized', function () {

    $userId = createPlayer();

    Player::updateProfile($userId, [
        'display_name' => '  Santa Helper  ',
        'bio' => '  Hello workshop!  '
    ]);

    $user = Auth::getUser($userId);

    expect($user['display_name'] === 'Santa Helper');
    expect($user['bio'] === 'Hello workshop!');
});

// T10: Protect immutable account information.
test('T10 - Profile editing cannot change account identity', function () {

    $userId = createPlayer();

    $original = Auth::getUser($userId);

    Player::updateProfile($userId, [
        'display_name' => 'Updated',
        'bio' => '',
        'username' => 'unauthorized_username',
        'email' => 'unauthorized@example.test',
        'gifts_balance' => 99999,
        'player_level' => 999
    ]);

    $updated = Auth::getUser($userId);

    expect($updated['username'] === $original['username']);
    expect($updated['email'] === $original['email']);

    expect(
        (int) $updated['gifts_balance'] ===
        (int) $original['gifts_balance']
    );

    expect(
        (int) $updated['player_level'] ===
        (int) $original['player_level']
    );
});

// T11: Accept valid preferences.
test('T11 - Valid custom preferences are accepted', function () {

    expect(
        Player::validatePreferences(
            customPreferences()
        ) === []
    );
});

// T12: Accept every supported theme.
test('T12 - All three festive themes are accepted', function () {

    foreach (Player::THEMES as $theme) {

        $data = customPreferences();

        $data['theme'] = $theme;

        expect(
            Player::validatePreferences($data) === []
        );
    }
});

// T13: Reject invalid themes.
test('T13 - Invalid themes are rejected', function () {

    $data = customPreferences();

    $data['theme'] = 'unknown';

    expect(
        isset(
            Player::validatePreferences($data)['theme']
        )
    );
});

// T14: Accept every visual mode.
test('T14 - All visual modes are accepted', function () {

    foreach (Player::VISUAL_MODES as $mode) {

        $data = customPreferences();

        $data['visual_mode'] = $mode;

        expect(
            Player::validatePreferences($data) === []
        );
    }
});

// T15: Reject invalid visual modes.
test('T15 - Invalid visual modes are rejected', function () {

    $data = customPreferences();

    $data['visual_mode'] = 'invalid';

    expect(
        isset(
            Player::validatePreferences($data)['visual_mode']
        )
    );
});

// T16: Accept day and night display modes.
test('T16 - Day and night modes are accepted', function () {

    foreach (Player::DISPLAY_MODES as $mode) {

        $data = customPreferences();

        $data['display_mode'] = $mode;

        expect(
            Player::validatePreferences($data) === []
        );
    }
});

// T17: Reject invalid display modes.
test('T17 - Invalid display modes are rejected', function () {

    $data = customPreferences();

    $data['display_mode'] = 'invalid';

    expect(
        isset(
            Player::validatePreferences($data)['display_mode']
        )
    );
});

// T18: Accept all supported board sizes.
test('T18 - All five board sizes are accepted', function () {

    foreach (Player::BOARD_SIZES as $size) {

        $data = customPreferences();

        $data['preferred_board_size'] = $size;

        expect(
            Player::validatePreferences($data) === []
        );
    }
});

// T19: Reject unsupported board sizes.
test('T19 - Unsupported board sizes are rejected', function () {

    foreach ([0, 5, 7, 11, -4, '4abc', []] as $size) {

        $data = customPreferences();

        $data['preferred_board_size'] = $size;

        expect(
            isset(
                Player::validatePreferences(
                    $data
                )['preferred_board_size']
            )
        );
    }
});

// T20: Validate volume boundaries.
test('T20 - Volume boundaries are accepted', function () {

    foreach ([0, 1, 40, 99, 100] as $volume) {

        $data = customPreferences();

        $data['volume'] = $volume;

        expect(
            Player::validatePreferences($data) === []
        );
    }
});

// T21: Reject invalid volume values.
test('T21 - Invalid volume values are rejected', function () {

    foreach ([-1, 101, 1.5, 'invalid', []] as $volume) {

        $data = customPreferences();

        $data['volume'] = $volume;

        expect(
            isset(
                Player::validatePreferences($data)['volume']
            )
        );
    }
});

// T22: Accept supported boolean values.
test('T22 - Boolean form values are accepted', function () {

    foreach ([true, false, 1, 0, '1', '0'] as $value) {

        $data = customPreferences();

        $data['music_enabled'] = $value;

        expect(
            Player::validatePreferences($data) === []
        );
    }
});

// T23: Reject invalid boolean values.
test('T23 - Invalid boolean values are rejected', function () {

    foreach (['yes', 'no', 2, -1, null, []] as $value) {

        $data = customPreferences();

        $data['sound_enabled'] = $value;

        expect(
            isset(
                Player::validatePreferences(
                    $data
                )['sound_enabled']
            )
        );
    }
});

// T24: Verify database defaults.
test('T24 - Registered players have default preferences', function () {

    $userId = createPlayer();

    expect(
        Player::getPreferences($userId) ===
        Player::defaults()
    );
});

// T25: Save customized preferences.
test('T25 - Custom preferences persist in MySQL', function () {

    $userId = createPlayer();

    $data = customPreferences();

    $result = Player::savePreferences($userId, $data);

    expect($result['success'] === true);

    expect(
        Player::getPreferences($userId) === $data
    );
});

// T26: Reject invalid updates without modifying saved data.
test('T26 - Invalid updates preserve existing preferences', function () {

    $userId = createPlayer();

    $original = Player::getPreferences($userId);

    $data = customPreferences();

    $data['volume'] = 150;

    $result = Player::savePreferences($userId, $data);

    expect($result['success'] === false);

    expect(
        Player::getPreferences($userId) === $original
    );
});

// T27: Restore default preferences.
test('T27 - Preferences can be reset', function () {

    $userId = createPlayer();

    Player::savePreferences(
        $userId,
        customPreferences()
    );

    $result = Player::resetPreferences($userId);

    expect($result['success'] === true);

    expect(
        Player::getPreferences($userId) ===
        Player::defaults()
    );
});

// T28: Verify account isolation.
test('T28 - Player preferences remain independent', function () {

    $firstUser = createPlayer();

    $secondUser = createPlayer();

    Player::savePreferences(
        $firstUser,
        customPreferences()
    );

    expect(
        Player::getPreferences($firstUser) ===
        customPreferences()
    );

    expect(
        Player::getPreferences($secondUser) ===
        Player::defaults()
    );
});

// T29: Reject nonexistent accounts.
test('T29 - Nonexistent accounts cannot be updated', function () {

    expect(Player::getPreferences(0) === null);

    $result = Player::savePreferences(
        0,
        customPreferences()
    );

    expect($result['success'] === false);

    $profileResult = Player::updateProfile(0, [
        'display_name' => 'Invalid Player',
        'bio' => ''
    ]);

    expect($profileResult['success'] === false);
});

// T30: Reject disabled accounts.
test('T30 - Disabled accounts cannot modify preferences', function () {

    $userId = createPlayer();

    Database::query(
        'UPDATE users
         SET account_status = ?
         WHERE id = ?',
        ['disabled', $userId]
    );

    expect(Player::getPreferences($userId) === null);

    $result = Player::savePreferences(
        $userId,
        customPreferences()
    );

    expect($result['success'] === false);

    $profileResult = Player::updateProfile($userId, [
        'display_name' => 'Disabled Player',
        'bio' => ''
    ]);

    expect($profileResult['success'] === false);
});

// Remove the temporary accounts.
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

Database::disconnect();

echo "\n------------------------------\n";

echo "Passed: {$passed}\n";
echo "Failed: {$failed}\n";
echo "Total: " . ($passed + $failed) . "\n";

echo "------------------------------\n";

exit($failed > 0 ? 1 : 0);