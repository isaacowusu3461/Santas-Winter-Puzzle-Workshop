<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/player.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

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

try {

    // Always use the authenticated session ID.
    $preferences = Player::getPreferences(
        currentUserId()
    );

    if ($preferences === null) {

        sendPreferenceResponse(403, [
            'success' => false,
            'message' => 'Player account is unavailable.'
        ]);
    }

    sendPreferenceResponse(200, [
        'success' => true,
        'preferences' => $preferences
    ]);

} catch (Throwable $error) {

    error_log('Workshop preference API failed.');

    sendPreferenceResponse(503, [
        'success' => false,
        'message' => 'Preferences are temporarily unavailable.'
    ]);
}