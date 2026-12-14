<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/predictive-analytics.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

// Return a consistent JSON response.
function analyticsResponse(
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

if (!isLoggedIn()) {

    analyticsResponse(
        [
            'success' => false,
            'message' => 'Authentication required.'
        ],
        401
    );
}

// Analytics is a read-only API.
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {

    header('Allow: GET');

    analyticsResponse(
        [
            'success' => false,
            'message' => 'Method not allowed.'
        ],
        405
    );
}

$userId = currentUserId();

session_write_close();

try {

    $action = $_GET['action'] ?? 'summary';

    switch ($action) {

        case 'summary':

            $data = PredictiveAnalytics::getSummary(
                $userId
            );

            break;

        case 'history':

            $limit = filter_var(
                $_GET['limit'] ?? 20,
                FILTER_VALIDATE_INT
            );

            if ($limit === false) {
                throw new InvalidArgumentException(
                    'Invalid history limit.'
                );
            }

            $data = PredictiveAnalytics::getHistory(
                $userId,
                $limit
            );

            break;

        case 'preview':

            $size = filter_var(
                $_GET['board_size'] ?? 4,
                FILTER_VALIDATE_INT
            );

            if ($size === false) {
                throw new InvalidArgumentException(
                    'Invalid board size.'
                );
            }

            $data = PredictiveAnalytics::preview(
                $userId,
                $size
            );

            break;

        default:

            throw new InvalidArgumentException(
                'Unsupported analytics action.'
            );
    }

    analyticsResponse([
        'success' => true,
        'data' => $data
    ]);

} catch (InvalidArgumentException $error) {

    analyticsResponse(
        [
            'success' => false,
            'message' => $error->getMessage()
        ],
        400
    );

} catch (Throwable $error) {

    error_log(
        'Predictive analytics request failed: ' .
        $error->getMessage()
    );

    analyticsResponse(
        [
            'success' => false,
            'message' => 'Analytics is temporarily unavailable.'
        ],
        503
    );
}