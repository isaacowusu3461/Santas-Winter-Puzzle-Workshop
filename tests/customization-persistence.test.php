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
        'username' => 'theme_' . $suffix,
        'email' => $suffix . '@example.test',
        'display_name' => 'Theme Test Player',
        'password' => 'WorkshopTest123!',
        'confirm_password' => 'WorkshopTest123!'
    ]);

    expect(
        $result['success'] === true,
        'Temporary registration failed.'
    );

    $userId = (int) $result['user_id'];

    $testUsers[] = $userId;

    return $userId;
}

// Generate a customized appearance.
function customSettings(): array
{
    return [
        'accent_color' => 'gold',
        'snow_intensity' => 'moderate',
        'tile_style' => 'festive',
        'decorations_enabled' => false,
        'transitions_enabled' => true
    ];
}

// Generate a second appearance for isolation tests.
function alternativeSettings(): array
{
    return [
        'accent_color' => 'ice',
        'snow_intensity' => 'off',
        'tile_style' => 'classic',
        'decorations_enabled' => true,
        'transitions_enabled' => false
    ];
}

// Read the original customization value from MySQL.
function getStoredCustomization(int $userId): ?string
{
    $record = Database::query(
        'SELECT customization_json
         FROM user_preferences
         WHERE user_id = ?',
        [$userId]
    )->fetch();

    expect(
        $record !== false,
        'Preference record was not found.'
    );

    return $record['customization_json'];
}

// Save customization and verify success.
function saveSettings(
    int $userId,
    array $settings
): void {
    $result = Player::saveCustomization(
        $userId,
        $settings
    );

    expect(
        $result['success'] === true,
        'Customization could not be saved.'
    );
}

// T1: Verify that new accounts have customization defaults.
test('T1 - New accounts receive default customization', function () {

    $userId = createPlayer();

    expect(
        Player::getCustomization($userId) ===
        ThemeCustomization::defaults()
    );
});

// T2: Verify the original database default.
test('T2 - New accounts have a null customization column', function () {

    $userId = createPlayer();

    expect(
        getStoredCustomization($userId) === null
    );
});

// T3: Preserve the original preference format.
test('T3 - Original preference structure remains unchanged', function () {

    $userId = createPlayer();

    $preferences = Player::getPreferences($userId);

    expect($preferences === Player::defaults());

    expect(
        !array_key_exists(
            'customization',
            $preferences
        )
    );
});

// T4: Retrieve complete preferences.
test('T4 - Complete preferences include customization', function () {

    $userId = createPlayer();

    $preferences = Player::getCompletePreferences(
        $userId
    );

    expect($preferences !== null);

    expect(
        $preferences['customization'] ===
        ThemeCustomization::defaults()
    );

    unset($preferences['customization']);

    expect($preferences === Player::defaults());
});

// T5: Reading defaults must not modify the database.
test('T5 - Default retrieval does not write to MySQL', function () {

    $userId = createPlayer();

    Player::getCustomization($userId);

    Player::getCompletePreferences($userId);

    Player::getEffectiveCustomization($userId);

    expect(
        getStoredCustomization($userId) === null
    );
});

// T6: Save a valid customization configuration.
test('T6 - Valid customization can be saved', function () {

    $userId = createPlayer();

    $data = customSettings();

    $result = Player::saveCustomization(
        $userId,
        $data
    );

    expect($result['success'] === true);

    expect($result['customization'] === $data);
});

// T7: Retrieve saved customization.
test('T7 - Saved customization can be retrieved', function () {

    $userId = createPlayer();

    saveSettings($userId, customSettings());

    expect(
        Player::getCustomization($userId) ===
        customSettings()
    );
});

// T8: Update existing customization.
test('T8 - Existing customization can be replaced', function () {

    $userId = createPlayer();

    saveSettings($userId, customSettings());

    saveSettings($userId, alternativeSettings());

    expect(
        Player::getCustomization($userId) ===
        alternativeSettings()
    );
});

// T9: Normalize boolean form values before saving.
test('T9 - Boolean form values persist correctly', function () {

    $userId = createPlayer();

    $data = customSettings();

    $data['decorations_enabled'] = '1';

    $data['transitions_enabled'] = '0';

    saveSettings($userId, $data);

    $saved = Player::getCustomization($userId);

    expect($saved['decorations_enabled'] === true);

    expect($saved['transitions_enabled'] === false);
});

// T10: Saving identical settings should succeed.
test('T10 - Repeated customization saves are supported', function () {

    $userId = createPlayer();

    saveSettings($userId, customSettings());

    $original = getStoredCustomization($userId);

    saveSettings($userId, customSettings());

    expect(
        getStoredCustomization($userId) === $original
    );
});

// T11: Reject an invalid accent color.
test('T11 - Invalid accent colors cannot be saved', function () {

    $userId = createPlayer();

    $data = customSettings();

    $data['accent_color'] = 'invalid';

    $result = Player::saveCustomization(
        $userId,
        $data
    );

    expect($result['success'] === false);

    expect(isset($result['errors']['accent_color']));

    expect(getStoredCustomization($userId) === null);
});

// T12: Reject invalid snowfall settings.
test('T12 - Invalid snowfall cannot be saved', function () {

    $userId = createPlayer();

    $data = customSettings();

    $data['snow_intensity'] = 'extreme';

    $result = Player::saveCustomization(
        $userId,
        $data
    );

    expect($result['success'] === false);

    expect(isset($result['errors']['snow_intensity']));
});

// T13: Reject invalid tile styles.
test('T13 - Invalid tile styles cannot be saved', function () {

    $userId = createPlayer();

    $data = customSettings();

    $data['tile_style'] = ['invalid'];

    $result = Player::saveCustomization(
        $userId,
        $data
    );

    expect($result['success'] === false);

    expect(isset($result['errors']['tile_style']));
});

// T14: Reject unknown fields and unsafe values.
test('T14 - Unknown customization fields are rejected', function () {

    $userId = createPlayer();

    $data = customSettings();

    $data['custom_css'] = 'body { display: none; }';

    $data['user_id'] = 99999;

    $result = Player::saveCustomization(
        $userId,
        $data
    );

    expect($result['success'] === false);

    expect(isset($result['errors']['general']));

    expect(getStoredCustomization($userId) === null);
});

// T15: Invalid updates must preserve the saved configuration.
test('T15 - Invalid updates preserve existing customization', function () {

    $userId = createPlayer();

    saveSettings($userId, customSettings());

    $original = getStoredCustomization($userId);

    $data = alternativeSettings();

    $data['decorations_enabled'] = 'invalid';

    $result = Player::saveCustomization(
        $userId,
        $data
    );

    expect($result['success'] === false);

    expect(
        getStoredCustomization($userId) === $original
    );

    expect(
        Player::getCustomization($userId) ===
        customSettings()
    );
});

// T16: Verify that customization is isolated by account.
test('T16 - Player customization remains independent', function () {

    $firstUser = createPlayer();

    $secondUser = createPlayer();

    saveSettings($firstUser, customSettings());

    saveSettings($secondUser, alternativeSettings());

    expect(
        Player::getCustomization($firstUser) ===
        customSettings()
    );

    expect(
        Player::getCustomization($secondUser) ===
        alternativeSettings()
    );
});

// T17: Updating one account must not change another account.
test('T17 - Customization updates affect only the selected account', function () {

    $firstUser = createPlayer();

    $secondUser = createPlayer();

    saveSettings($firstUser, customSettings());

    expect(
        Player::getCustomization($secondUser) ===
        ThemeCustomization::defaults()
    );

    expect(
        getStoredCustomization($secondUser) === null
    );
});

// T18: Reject nonexistent accounts.
test('T18 - Nonexistent accounts cannot access customization', function () {

    expect(Player::getCustomization(0) === null);

    expect(Player::getCompletePreferences(0) === null);

    expect(Player::getEffectiveCustomization(0) === null);

    $result = Player::saveCustomization(
        0,
        customSettings()
    );

    expect($result['success'] === false);

    $reset = Player::resetCustomization(0);

    expect($reset['success'] === false);
});

// T19: Disabled accounts cannot retrieve customization.
test('T19 - Disabled accounts cannot retrieve customization', function () {

    $userId = createPlayer();

    saveSettings($userId, customSettings());

    Database::query(
        'UPDATE users
         SET account_status = ?
         WHERE id = ?',
        ['disabled', $userId]
    );

    expect(
        Player::getCustomization($userId) === null
    );

    expect(
        Player::getCompletePreferences($userId) === null
    );

    expect(
        Player::getEffectiveCustomization($userId) === null
    );
});

// T20: Disabled accounts cannot modify customization.
test('T20 - Disabled accounts cannot modify customization', function () {

    $userId = createPlayer();

    saveSettings($userId, customSettings());

    $original = getStoredCustomization($userId);

    Database::query(
        'UPDATE users
         SET account_status = ?
         WHERE id = ?',
        ['disabled', $userId]
    );

    $result = Player::saveCustomization(
        $userId,
        alternativeSettings()
    );

    expect($result['success'] === false);

    $reset = Player::resetCustomization($userId);

    expect($reset['success'] === false);

    expect(
        getStoredCustomization($userId) === $original
    );
});

// T21: Restore the default customization.
test('T21 - Customization can be restored to defaults', function () {

    $userId = createPlayer();

    saveSettings($userId, customSettings());

    $result = Player::resetCustomization($userId);

    expect($result['success'] === true);

    expect(
        Player::getCustomization($userId) ===
        ThemeCustomization::defaults()
    );
});

// T22: Customization reset must preserve original preferences.
test('T22 - Customization reset preserves original preferences', function () {

    $userId = createPlayer();

    $preferences = Player::defaults();

    $preferences['theme'] = 'winter';

    $preferences['display_mode'] = 'night';

    $preferences['volume'] = 85;

    $result = Player::savePreferences(
        $userId,
        $preferences
    );

    expect($result['success'] === true);

    saveSettings($userId, customSettings());

    $reset = Player::resetCustomization($userId);

    expect($reset['success'] === true);

    expect(
        Player::getPreferences($userId) ===
        $preferences
    );
});

// T23: Saving original preferences preserves customization.
test('T23 - Original preference updates preserve customization', function () {

    $userId = createPlayer();

    saveSettings($userId, customSettings());

    $preferences = Player::defaults();

    $preferences['preferred_board_size'] = 10;

    $preferences['reduced_motion'] = true;

    $result = Player::savePreferences(
        $userId,
        $preferences
    );

    expect($result['success'] === true);

    expect(
        Player::getCustomization($userId) ===
        customSettings()
    );
});

// T24: Resetting original preferences preserves customization.
test('T24 - Original preference reset preserves customization', function () {

    $userId = createPlayer();

    saveSettings($userId, customSettings());

    $preferences = Player::defaults();

    $preferences['theme'] = 'village';

    $preferences['volume'] = 90;

    $result = Player::savePreferences(
        $userId,
        $preferences
    );

    expect($result['success'] === true);

    $reset = Player::resetPreferences($userId);

    expect($reset['success'] === true);

    expect(
        Player::getPreferences($userId) ===
        Player::defaults()
    );

    expect(
        Player::getCustomization($userId) ===
        customSettings()
    );
});

// T25: Saving customization preserves original preferences.
test('T25 - Customization updates preserve all original preferences', function () {

    $userId = createPlayer();

    $preferences = [
        'theme' => 'winter',
        'visual_mode' => 'combined',
        'display_mode' => 'night',
        'preferred_board_size' => 8,
        'music_enabled' => true,
        'sound_enabled' => false,
        'reduced_motion' => true,
        'volume' => 75
    ];

    $result = Player::savePreferences(
        $userId,
        $preferences
    );

    expect($result['success'] === true);

    saveSettings($userId, alternativeSettings());

    expect(
        Player::getPreferences($userId) ===
        $preferences
    );
});

// T26: Verify the actual JSON stored in MySQL.
test('T26 - MySQL stores valid customization JSON', function () {

    $userId = createPlayer();

    saveSettings($userId, customSettings());

    $json = getStoredCustomization($userId);

    expect(is_string($json));

    $decoded = json_decode(
        $json,
        true,
        16,
        JSON_THROW_ON_ERROR
    );

    expect(is_array($decoded));

    expect(
        ThemeCustomization::normalize($decoded) ===
        customSettings()
    );

    expect(count($decoded) === 5);
});

// T27: Verify compatibility with older partial records.
test('T27 - Partial saved records receive missing defaults', function () {

    $userId = createPlayer();

    Database::query(
        'UPDATE user_preferences
         SET customization_json = ?
         WHERE user_id = ?',
        [
            '{"accent_color":"cranberry"}',
            $userId
        ]
    );

    $saved = Player::getCustomization($userId);

    $expected = ThemeCustomization::defaults();

    $expected['accent_color'] = 'cranberry';

    expect($saved === $expected);
});

// T28: Recover from unsupported stored values.
test('T28 - Invalid stored values recover safely', function () {

    $userId = createPlayer();

    Database::query(
        'UPDATE user_preferences
         SET customization_json = ?
         WHERE user_id = ?',
        [
            '{"tile_style":"invalid"}',
            $userId
        ]
    );

    expect(
        Player::getCustomization($userId) ===
        ThemeCustomization::defaults()
    );

    // The invalid legacy record can be replaced.
    saveSettings($userId, customSettings());

    expect(
        Player::getCustomization($userId) ===
        customSettings()
    );
});

// T29: Verify effective settings for different board sizes.
test('T29 - Effective settings respect board size limits', function () {

    $userId = createPlayer();

    saveSettings($userId, customSettings());

    $normal = Player::getEffectiveCustomization(
        $userId,
        4
    );

    expect($normal['snow_intensity'] === 'moderate');

    expect($normal['max_snow_particles'] === 24);

    $large = Player::getEffectiveCustomization(
        $userId,
        10
    );

    expect($large['snow_intensity'] === 'light');

    expect($large['max_snow_particles'] === 8);

    expect(
        Player::getCustomization($userId) ===
        customSettings()
    );
});

// T30: Verify reduced-motion preferences take priority.
test('T30 - Effective customization respects reduced motion', function () {

    $userId = createPlayer();

    saveSettings($userId, customSettings());

    $preferences = Player::defaults();

    $preferences['reduced_motion'] = true;

    $preferences['preferred_board_size'] = 10;

    $result = Player::savePreferences(
        $userId,
        $preferences
    );

    expect($result['success'] === true);

    $effective = Player::getEffectiveCustomization(
        $userId
    );

    expect($effective['snow_intensity'] === 'off');

    expect($effective['transitions_enabled'] === false);

    expect($effective['max_snow_particles'] === 0);

    expect($effective['accent_color'] === 'gold');

    expect($effective['tile_style'] === 'festive');

    expect(
        Player::getCustomization($userId) ===
        customSettings()
    );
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