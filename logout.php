<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/session.php';

// Logout must be performed through a POST request.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    http_response_code(405);

    header('Allow: POST');

    exit('Method not allowed.');
}

// Prevent unauthorized logout requests.
if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {

    http_response_code(403);

    exit('Invalid security token.');
}

// Remove the authenticated session data.
$_SESSION = [];

// Replace the previous authenticated session ID.
session_regenerate_id(true);

setFlashMessage(
    'success',
    'You have been logged out successfully.'
);

redirectTo('login.php');