<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/player.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

// Send a JSON response with the appropriate status.
function sendPreferenceResponse(
    int $status,
    array $data
): never {
    http_response_code($status);

    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE
    );

    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {

    header('Allow: GET');

    sendPreferenceResponse(405, [
        'success' => false,
        'message' => 'Method not allowed.'
    ]);
}

if (!isLoggedIn()) {

    sendPreferenceResponse(401, [
        'success' => false,
        'message' => 'Authentication required.'
    ]);
}

// Account identity must come from the authenticated session.
if (
    array_key_exists('user_id', $_GET)
    || array_key_exists('player_id', $_GET)
) {
    sendPreferenceResponse(400, [
        'success' => false,
        'message' => 'Account identifiers are not accepted.'
    ]);
}

try {

    // Always use the authenticated session ID.
    $userId = currentUserId();

    session_write_close();

    $preferences = Player::getCompletePreferences(
        $userId
    );

    if ($preferences === null) {

        sendPreferenceResponse(403, [
            'success' => false,
            'message' => 'Player account is unavailable.'
        ]);
    }

    // Calculate effective settings for the preferred board size.
    $effectiveCustomization =
        ThemeCustomization::getEffectiveSettings(
            $preferences['customization'],
            $preferences['reduced_motion'],
            $preferences['preferred_board_size']
        );

    sendPreferenceResponse(200, [
        'success' => true,
        'preferences' => $preferences,
        'effective_customization' =>
            $effectiveCustomization
    ]);

} catch (Throwable $error) {

    error_log('Workshop preference API failed.');

    sendPreferenceResponse(503, [
        'success' => false,
        'message' => 'Preferences are temporarily unavailable.'
    ]);
}