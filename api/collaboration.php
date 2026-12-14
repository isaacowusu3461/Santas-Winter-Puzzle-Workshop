<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/collaboration.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function respond(
    array $data,
    int $status = 200
): void {

    http_response_code($status);

    echo json_encode(
        $data,
        JSON_THROW_ON_ERROR
    );

    exit;
}

function integerField(
    array $data,
    string $field,
    int $minimum = 1
): int {

    $value = $data[$field] ?? null;

    if (!is_int($value) || $value < $minimum) {

        throw new InvalidArgumentException(
            'Invalid ' . $field . '.'
        );
    }

    return $value;
}

function stringField(
    array $data,
    string $field
): string {

    $value = $data[$field] ?? null;

    if (!is_string($value)) {

        throw new InvalidArgumentException(
            'Invalid ' . $field . '.'
        );
    }

    return $value;
}

if (!isLoggedIn()) {

    respond([
        'success' => false,
        'error' => 'Authentication required.'
    ], 401);
}

$userId = currentUserId();

$method = $_SERVER['REQUEST_METHOD'] ?? '';

try {

    if ($method === 'GET') {

        $action = $_GET['action'] ?? '';

        session_write_close();

        if ($action === 'state') {

            $gameId = filter_var(
                $_GET['game_id'] ?? null,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            );

            if ($gameId === false) {

                throw new InvalidArgumentException(
                    'Invalid game identifier.'
                );
            }

            respond([
                'success' => true,
                'state' => Collaboration::state(
                    $userId,
                    $gameId
                )
            ]);
        }

        if ($action === 'history') {

            respond([
                'success' => true,
                'rooms' => Collaboration::getHistory(
                    $userId
                )
            ]);
        }

        throw new InvalidArgumentException(
            'Unsupported action.'
        );
    }

    if ($method !== 'POST') {

        header('Allow: GET, POST');

        respond([
            'success' => false,
            'error' => 'Method not allowed.'
        ], 405);
    }

    $contentType = strtolower(
        trim(
            explode(
                ';',
                $_SERVER['CONTENT_TYPE'] ?? ''
            )[0]
        )
    );

    if ($contentType !== 'application/json') {

        respond([
            'success' => false,
            'error' => 'JSON content is required.'
        ], 415);
    }

    $body = file_get_contents(
        'php://input',
        false,
        null,
        0,
        8193
    );

    if ($body === false || strlen($body) > 8192) {

        respond([
            'success' => false,
            'error' => 'Request is too large.'
        ], 413);
    }

    $data = json_decode(
        $body,
        true,
        512,
        JSON_THROW_ON_ERROR
    );

    if (!is_array($data)) {

        throw new InvalidArgumentException(
            'Invalid request.'
        );
    }

    $token = $data['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals(csrfToken(), $token)
    ) {

        respond([
            'success' => false,
            'error' => 'Invalid security token.'
        ], 403);
    }

    // Release the session lock before database operations.
    session_write_close();

    $action = stringField($data, 'action');

    switch ($action) {

        case 'create':

            $state = Collaboration::create(
                $userId,
                integerField($data, 'board_size'),
                stringField($data, 'theme'),
                stringField($data, 'difficulty')
            );

            break;

        case 'join':

            $state = Collaboration::join(
                $userId,
                stringField($data, 'room_code')
            );

            break;

        case 'start':

            $state = Collaboration::start(
                $userId,
                integerField($data, 'game_id')
            );

            break;

        case 'move':

            $state = Collaboration::move(
                $userId,
                integerField($data, 'game_id'),
                integerField($data, 'state_version', 0),
                integerField($data, 'from_index', 0)
            );

            break;

        case 'abandon':

            $state = Collaboration::abandon(
                $userId,
                integerField($data, 'game_id')
            );

            break;

        default:

            throw new InvalidArgumentException(
                'Unsupported action.'
            );
    }

    respond([
        'success' => true,
        'state' => $state
    ]);

} catch (CollaborationException $error) {

    respond([
        'success' => false,
        'error' => $error->getMessage()
    ], $error->httpStatus);

} catch (InvalidArgumentException | JsonException $error) {

    respond([
        'success' => false,
        'error' => $error instanceof JsonException
            ? 'Invalid JSON request.'
            : $error->getMessage()
    ], 400);

} catch (Throwable $error) {

    error_log(
        'Collaboration API: ' . $error->getMessage()
    );

    respond([
        'success' => false,
        'error' => 'Collaborative gameplay is temporarily unavailable.'
    ], 503);
}