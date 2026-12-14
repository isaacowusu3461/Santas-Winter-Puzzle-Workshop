<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/rewards.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

// Send a consistent JSON response.
function achievementResponse(
    int $status,
    array $data
): never {

    http_response_code($status);

    echo json_encode(
        $data,
        JSON_INVALID_UTF8_SUBSTITUTE
    );

    exit;
}

// Achievement information is read-only through this API.
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {

    header('Allow: GET');

    achievementResponse(405, [
        'success' => false,
        'message' => 'Only GET requests are supported.'
    ]);
}

if (!isLoggedIn()) {

    achievementResponse(401, [
        'success' => false,
        'message' => 'Please log in to view achievements.'
    ]);
}

// Never allow clients to select another account's private data.
if (
    isset($_GET['user_id']) ||
    isset($_GET['player_id'])
) {

    achievementResponse(400, [
        'success' => false,
        'message' => 'Account identifiers are not accepted.'
    ]);
}

$userId = currentUserId();

$action = $_GET['action'] ?? 'summary';

if (!is_string($action)) {

    achievementResponse(400, [
        'success' => false,
        'message' => 'Invalid achievement action.'
    ]);
}

session_write_close();

try {

    // Confirm that the authenticated account is still active.
    $player = Database::query(
        "SELECT id
         FROM users
         WHERE id = ?
           AND account_status = 'active'",
        [$userId]
    )->fetch();

    if (!$player) {

        achievementResponse(401, [
            'success' => false,
            'message' => 'Your account is unavailable.'
        ]);
    }

    switch ($action) {

        case 'summary':

            achievementResponse(200, [
                'success' => true,
                'summary' => Rewards::getSummary($userId)
            ]);

        case 'history':

            $limit = $_GET['limit'] ?? '20';

            if (
                !is_string($limit) ||
                !ctype_digit($limit) ||
                (int) $limit < 1 ||
                (int) $limit > 100
            ) {

                throw new InvalidArgumentException(
                    'History limit must be between 1 and 100.'
                );
            }

            achievementResponse(200, [
                'success' => true,
                'transactions' => Rewards::getGiftHistory(
                    $userId,
                    (int) $limit
                )
            ]);

        case 'showcase':
        case 'compare':

            $username = $_GET['username'] ?? '';

            if (!is_string($username)) {

                throw new InvalidArgumentException(
                    'Invalid username.'
                );
            }

            $result = $action === 'showcase'
                ? Rewards::getPublicShowcase($username)
                : Rewards::comparePlayers(
                    $userId,
                    $username
                );

            if ($result === null) {

                achievementResponse(404, [
                    'success' => false,
                    'message' => 'Player not found.'
                ]);
            }

            achievementResponse(200, [
                'success' => true,
                $action => $result
            ]);

        default:

            achievementResponse(400, [
                'success' => false,
                'message' => 'Unknown achievement action.'
            ]);
    }

} catch (InvalidArgumentException $error) {

    achievementResponse(400, [
        'success' => false,
        'message' => $error->getMessage()
    ]);

} catch (Throwable $error) {

    error_log(
        'Achievement API error: ' .
        $error->getMessage()
    );

    achievementResponse(503, [
        'success' => false,
        'message' => 'Achievement information is temporarily unavailable.'
    ]);
}