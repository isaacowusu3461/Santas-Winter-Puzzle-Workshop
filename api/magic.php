<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/magic.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function magicResponse(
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

if (!isLoggedIn()) {
    magicResponse(401, [
        'success' => false,
        'message' => 'Please log in to use magic.'
    ]);
}

$userId = currentUserId();

try {
    $method = $_SERVER['REQUEST_METHOD'];

    if ($method === 'GET') {

        if (
            isset($_GET['user_id']) ||
            isset($_GET['player_id'])
        ) {
            throw new InvalidArgumentException(
                'Account identifiers are not accepted.'
            );
        }

        session_write_close();

        magicResponse(200, [
            'success' => true,
            'magic_balance' => Magic::getBalance(
                Database::connect(),
                $userId
            ),
            'history' => Magic::getHistory($userId)
        ]);
    }

    if ($method !== 'POST') {
        header('Allow: GET, POST');

        magicResponse(405, [
            'success' => false,
            'message' => 'Unsupported request method.'
        ]);
    }

    $raw = file_get_contents(
        'php://input',
        false,
        null,
        0,
        4097
    );

    if ($raw === false || strlen($raw) > 4096) {
        magicResponse(413, [
            'success' => false,
            'message' => 'Request is too large.'
        ]);
    }

    $data = json_decode($raw, true);

    if (!is_array($data)) {
        throw new InvalidArgumentException(
            'Invalid request data.'
        );
    }

    $token = $data['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !verifyCsrfToken($token)
    ) {
        magicResponse(403, [
            'success' => false,
            'message' => 'Invalid security token.'
        ]);
    }

    if (
        array_diff(
            array_keys($data),
            ['action', 'request_id', 'csrf_token']
        )
    ) {
        throw new InvalidArgumentException(
            'Unexpected purchase parameters.'
        );
    }

    if (
        ($data['action'] ?? '') !== 'purchase' ||
        !is_string($data['request_id'] ?? null)
    ) {
        throw new InvalidArgumentException(
            'Invalid purchase request.'
        );
    }

    session_write_close();

    magicResponse(200, [
        'success' => true,
        'purchase' => Magic::purchase(
            $userId,
            $data['request_id']
        )
    ]);

} catch (InvalidArgumentException $error) {

    magicResponse(400, [
        'success' => false,
        'message' => $error->getMessage()
    ]);

} catch (DomainException $error) {

    magicResponse(409, [
        'success' => false,
        'message' => $error->getMessage()
    ]);

} catch (Throwable $error) {

    error_log('Magic API: ' . $error->getMessage());

    magicResponse(503, [
        'success' => false,
        'message' => 'Magic resources are temporarily unavailable.'
    ]);
}