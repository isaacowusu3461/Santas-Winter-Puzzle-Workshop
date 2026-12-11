<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/session.php';

require_once __DIR__ . '/../includes/gameplay.php';

header('Content-Type: application/json; charset=UTF-8');

header('Cache-Control: no-store');

header('X-Content-Type-Options: nosniff');

// Return a consistent JSON response.
function gameplayResponse(
    array $data,
    int $status = 200
): never {
    http_response_code($status);

    echo json_encode(
        $data,
        JSON_UNESCAPED_SLASHES |
        JSON_INVALID_UTF8_SUBSTITUTE
    );

    exit;
}

// Return a gameplay error without exposing database details.
function gameplayError(
    string $message,
    int $status = 400
): never {
    gameplayResponse(
        [
            'success' => false,
            'message' => $message
        ],
        $status
    );
}

// Validate an integer supplied through a GET parameter.
function gameplayQueryInteger(string $name): int
{
    $value = $_GET[$name] ?? null;

    if (!is_string($value)) {
        throw new GameplayException(
            'Invalid ' . $name . '.'
        );
    }

    $number = filter_var(
        $value,
        FILTER_VALIDATE_INT,
        [
            'options' => [
                'min_range' => 1
            ]
        ]
    );

    if ($number === false) {
        throw new GameplayException(
            'Invalid ' . $name . '.'
        );
    }

    return $number;
}

// Validate an integer supplied through JSON.
function gameplayBodyInteger(
    array $data,
    string $name
): int {
    $value = $data[$name] ?? null;

    if (!is_int($value) || $value < 1) {
        throw new GameplayException(
            'Invalid ' . $name . '.'
        );
    }

    return $value;
}

// Only GET and POST requests are supported.
$method = $_SERVER['REQUEST_METHOD'] ?? '';

if (!in_array($method, ['GET', 'POST'], true)) {

    header('Allow: GET, POST');

    gameplayError(
        'Method not allowed.',
        405
    );
}

// Guests cannot use persistent gameplay endpoints.
if (!isLoggedIn()) {

    gameplayError(
        'Please log in to continue.',
        401
    );
}

$userId = currentUserId();

try {

    // Verify that the account is still active.
    $player = Database::query(
        'SELECT id
         FROM users
         WHERE id = ?
         AND account_status = ?',
        [$userId, 'active']
    )->fetch();

    if (!$player) {

        $_SESSION = [];

        session_regenerate_id(true);

        gameplayError(
            'Your account is unavailable.',
            401
        );
    }

    // Handle read-only requests.
    if ($method === 'GET') {

        $action = $_GET['action'] ?? '';

        if (!is_string($action)) {

            gameplayError(
                'Invalid gameplay action.'
            );
        }

        // Release the PHP session lock during database work.
        session_write_close();

        switch ($action) {

            case 'state':

                $sessionId = gameplayQueryInteger(
                    'session_id'
                );

                $game = Gameplay::state(
                    $userId,
                    $sessionId
                );

                gameplayResponse([
                    'success' => true,
                    'game' => $game
                ]);

            case 'statistics':

                $statistics = Gameplay::statistics(
                    $userId
                );

                gameplayResponse([
                    'success' => true,
                    'statistics' => $statistics
                ]);

            case 'recent':

                $games = Gameplay::recentCompleted(
                    $userId,
                    3
                );

                gameplayResponse([
                    'success' => true,
                    'games' => $games
                ]);

            default:

                gameplayError(
                    'Unsupported gameplay action.'
                );
        }
    }

    // Only accept JSON for gameplay changes.
    $contentType = strtolower(
        trim(
            explode(
                ';',
                $_SERVER['CONTENT_TYPE'] ?? ''
            )[0]
        )
    );

    if ($contentType !== 'application/json') {

        gameplayError(
            'JSON content is required.',
            415
        );
    }

    // Read a limited request body.
    $raw = file_get_contents(
        'php://input',
        false,
        null,
        0,
        16385
    );

    if ($raw === false || $raw === '') {

        gameplayError(
            'Request body is required.'
        );
    }

    if (strlen($raw) > 16384) {

        gameplayError(
            'Request body is too large.',
            413
        );
    }

    try {

        $data = json_decode(
            $raw,
            true,
            512,
            JSON_THROW_ON_ERROR
        );

    } catch (JsonException $error) {

        gameplayError(
            'Invalid JSON request.'
        );
    }

    if (
        !is_array($data) ||
        array_is_list($data)
    ) {

        gameplayError(
            'Invalid gameplay request.'
        );
    }

    // Protect every gameplay modification against CSRF.
    if (
        !verifyCsrfToken(
            $data['csrf_token'] ?? null
        )
    ) {

        gameplayError(
            'Invalid security token.',
            403
        );
    }

    $action = $data['action'] ?? '';

    if (!is_string($action)) {

        gameplayError(
            'Invalid gameplay action.'
        );
    }

    // Database transactions protect concurrent game actions.
    session_write_close();

    switch ($action) {

        case 'start':

            $game = Gameplay::start(
                $userId,
                $data
            );

            gameplayResponse([
                'success' => true,
                'game' => $game
            ]);

        case 'record':

            $game = Gameplay::record(
                $userId,
                $data
            );

            gameplayResponse([
                'success' => true,
                'game' => $game
            ]);

        case 'abandon':

            $sessionId = gameplayBodyInteger(
                $data,
                'session_id'
            );

            $reason = $data['reason'] ?? 'left-page';

            if (!is_string($reason)) {

                gameplayError(
                    'Invalid abandonment reason.'
                );
            }

            $game = Gameplay::abandon(
                $userId,
                $sessionId,
                $reason
            );

            gameplayResponse([
                'success' => true,
                'game' => $game
            ]);

        default:

            gameplayError(
                'Unsupported gameplay action.'
            );
    }

} catch (GameplayException $error) {

    gameplayError(
        $error->getMessage(),
        $error->httpStatus
    );

} catch (Throwable $error) {

    // Log technical errors without exposing them to the browser.
    error_log(
        'Gameplay API error: ' .
        $error->getMessage()
    );

    gameplayError(
        'Gameplay service is temporarily unavailable.',
        503
    );
}