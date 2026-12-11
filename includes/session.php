<?php

declare(strict_types=1);

// Start a secure session before displaying any HTML.
function startSecureSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $secure = !empty($_SERVER['HTTPS'])
        && $_SERVER['HTTPS'] !== 'off';

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    session_name('santa_workshop_session');

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    session_start();

    // Expire authenticated sessions after 30 minutes of inactivity.
    if (
        isset($_SESSION['user_id'], $_SESSION['last_activity'])
        && time() - $_SESSION['last_activity'] >= 1800
    ) {
        $_SESSION = [];

        session_regenerate_id(true);

        $_SESSION['flash'] = [
            'type' => 'error',
            'message' => 'Your session expired. Please log in again.'
        ];
    }

    if (isset($_SESSION['user_id'])) {
        $_SESSION['last_activity'] = time();
    }
}

// Generate a token to protect forms against CSRF.
function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(
            random_bytes(32)
        );
    }

    return $_SESSION['csrf_token'];
}

// Check whether a submitted CSRF token is valid.
function verifyCsrfToken(mixed $token): bool
{
    return is_string($token)
        && isset($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

// Check whether the player is logged in.
function isLoggedIn(): bool
{
    return isset($_SESSION['user_id']);
}

// Return the current player's ID.
function currentUserId(): ?int
{
    return isLoggedIn()
        ? (int) $_SESSION['user_id']
        : null;
}

// Save a message for the next page.
function setFlashMessage(
    string $type,
    string $message
): void {
    $_SESSION['flash'] = [
        'type' => $type,
        'message' => $message
    ];
}

// Retrieve a message and remove it from the session.
function getFlashMessage(): ?array
{
    $message = $_SESSION['flash'] ?? null;

    unset($_SESSION['flash']);

    return $message;
}

// Redirect to another application page.
function redirectTo(string $page): never
{
    header('Location: ' . $page, true, 303);

    exit;
}

// Prevent guests from accessing protected pages.
function requireLogin(): void
{
    if (!isLoggedIn()) {
        setFlashMessage(
            'error',
            'Please log in to access your player profile.'
        );

        redirectTo('login.php');
    }
}

// Escape content before displaying it in HTML.
function escapeHtml(mixed $value): string
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

startSecureSession();