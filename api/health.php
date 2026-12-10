<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

// Only allow GET requests for this endpoint.
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {

    http_response_code(405);

    header('Allow: GET');

    echo json_encode([
        'success' => false,
        'message' => 'Method not allowed.'
    ]);

    exit;
}

try {

    if (!Database::isConnected()) {

        throw new RuntimeException(
            'Database connection unavailable.'
        );
    }

    http_response_code(200);

    echo json_encode([
        'success' => true,
        'application' => "Santa's Winter Puzzle Workshop",
        'database' => 'connected',
        'message' => 'Database connection is working.'
    ]);

} catch (Throwable $error) {

    // Log the error without exposing database credentials.
    error_log(
        'Workshop database health check failed.'
    );

    http_response_code(503);

    echo json_encode([
        'success' => false,
        'database' => 'unavailable',
        'message' => 'Service temporarily unavailable.'
    ]);
}