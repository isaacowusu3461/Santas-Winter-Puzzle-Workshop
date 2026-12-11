<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/player-statistics.php';

header('Content-Type: application/json; charset=utf-8');

header('Cache-Control: no-store');

header('X-Content-Type-Options: nosniff');

/**
 * Return a consistent JSON response.
 */
function statisticsResponse(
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
 * Return an error without exposing internal
 * database or application information.
 */
function statisticsError(
    string $message,
    int $status = 400
): never {

    statisticsResponse([
        'success' => false,
        'message' => $message
    ], $status);
}

// This endpoint only supports reading statistics.
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {

    header('Allow: GET');

    statisticsError(
        'Method not allowed.',
        405
    );
}

// Personal statistics require authentication.
if (!isLoggedIn()) {

    statisticsError(
        'You must log in to view player statistics.',
        401
    );
}

$userId = currentUserId();

if ($userId === null || $userId < 1) {

    statisticsError(
        'Your account session is unavailable.',
        401
    );
}

try {

    // Make sure the authenticated account is still active.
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

        statisticsError(
            'Your account session is unavailable.',
            401
        );
    }

    // Player identifiers must come from the session.
    // Reject attempts to request another player's data.
    if (
        array_key_exists('user_id', $_GET) ||
        array_key_exists('player_id', $_GET)
    ) {

        statisticsError(
            'Player identifiers cannot be supplied.',
            400
        );
    }

    $action = $_GET['action'] ?? 'report';

    if (!is_string($action)) {

        statisticsError(
            'Invalid statistics action.',
            400
        );
    }

    $supportedActions = [
        'report',
        'overview',
        'difficulty',
        'board_sizes',
        'recent'
    ];

    if (!in_array(
        $action,
        $supportedActions,
        true
    )) {

        statisticsError(
            'Invalid statistics action.',
            400
        );
    }

    // Validate the history limit before using it.
    $historyLimit = PlayerStatistics::validateHistoryLimit(
        $_GET['limit'] ?? 10
    );

    // Release the session lock before retrieving statistics.
    if (session_status() === PHP_SESSION_ACTIVE) {

        session_write_close();
    }

    switch ($action) {

        case 'overview':

            statisticsResponse([
                'success' => true,
                'action' => 'overview',
                'overview' =>
                    PlayerStatistics::getOverview(
                        $userId
                    )
            ]);

        case 'difficulty':

            statisticsResponse([
                'success' => true,
                'action' => 'difficulty',
                'difficulty_breakdown' =>
                    PlayerStatistics::getDifficultyBreakdown(
                        $userId
                    )
            ]);

        case 'board_sizes':

            statisticsResponse([
                'success' => true,
                'action' => 'board_sizes',
                'board_size_breakdown' =>
                    PlayerStatistics::getBoardSizeBreakdown(
                        $userId
                    )
            ]);

        case 'recent':

            $games = PlayerStatistics::getRecentGames(
                $userId,
                $historyLimit
            );

            // Internal session identifiers are not
            // required by the statistics interface.
            foreach ($games as &$game) {

                unset($game['id']);
            }

            unset($game);

            statisticsResponse([
                'success' => true,
                'action' => 'recent',
                'games' => $games
            ]);

        case 'report':

            $report = PlayerStatistics::getReport(
                $userId,
                $historyLimit
            );

            foreach ($report['recent_games'] as &$game) {

                unset($game['id']);
            }

            unset($game);

            statisticsResponse([
                'success' => true,
                'action' => 'report',
                'statistics' => $report
            ]);

        default:

            statisticsError(
                'Invalid statistics action.',
                400
            );
    }

} catch (InvalidArgumentException $error) {

    statisticsError(
        $error->getMessage(),
        400
    );

} catch (Throwable $error) {

    error_log(
        'Player statistics API error: ' .
        $error->getMessage()
    );

    statisticsError(
        'Player statistics are temporarily unavailable.',
        503
    );
}