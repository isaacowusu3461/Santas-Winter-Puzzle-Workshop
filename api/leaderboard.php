<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/leaderboard.php';

header('Content-Type: application/json; charset=utf-8');

header('Cache-Control: no-store');

header('X-Content-Type-Options: nosniff');

/**
 * Send a consistent JSON response.
 */
function leaderboardResponse(
    array $data,
    int $status = 200
): never {

    http_response_code($status);

    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE |
        JSON_INVALID_UTF8_SUBSTITUTE
    );

    exit;
}

/**
 * Send an error without exposing internal
 * database information.
 */
function leaderboardError(
    string $message,
    int $status = 400
): never {

    leaderboardResponse([
        'success' => false,
        'message' => $message
    ], $status);
}

// The leaderboard API only supports reading data.
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {

    header('Allow: GET');

    leaderboardError(
        'Method not allowed.',
        405
    );
}

try {

    // Validate all supported filters.
    $filters = Leaderboard::validateFilters([
        'board_size' => $_GET['board_size'] ?? 4,
        'difficulty' => $_GET['difficulty'] ?? 'normal',
        'ranking' => $_GET['ranking'] ?? 'score',
        'limit' => $_GET['limit'] ?? 50
    ]);

    // Personal ranking must come from the session,
    // not a player identifier supplied by the client.
    $userId = isLoggedIn()
        ? currentUserId()
        : null;

    if ($userId !== null) {

        $statement = Database::query(
            "SELECT id
             FROM users
             WHERE id = ?
             AND account_status = 'active'",
            [$userId]
        );

        if ($statement->fetch() === false) {

            $_SESSION = [];

            session_regenerate_id(true);

            leaderboardError(
                'Your account session is unavailable.',
                401
            );
        }
    }

    // Release the session lock before ranking queries.
    if (session_status() === PHP_SESSION_ACTIVE) {

        session_write_close();
    }

    $result = Leaderboard::getLeaderboard(
        $filters,
        $userId
    );

    // Internal database identifiers are not needed
    // by clients consuming public ranking data.
    foreach ($result['rankings'] as &$entry) {

        unset(
            $entry['user_id'],
            $entry['session_id']
        );
    }

    unset($entry);

    if ($result['player_rank'] !== null) {

        unset(
            $result['player_rank']['user_id'],
            $result['player_rank']['session_id']
        );
    }

    leaderboardResponse([
        'success' => true,
        'filters' => $result['filters'],
        'rankings' => $result['rankings'],
        'summary' => $result['summary'],
        'player_rank' => $result['player_rank']
    ]);

} catch (InvalidArgumentException $exception) {

    leaderboardError(
        $exception->getMessage(),
        400
    );

} catch (Throwable $exception) {

    error_log(
        'Leaderboard API error: ' .
        $exception->getMessage()
    );

    leaderboardError(
        'The leaderboard is temporarily unavailable.',
        503
    );
}