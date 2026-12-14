<?php

declare(strict_types=1);

// Apply security headers before returning an application response.
function sendSecurityHeaders(): void
{
    if (headers_sent()) {
        return;
    }

    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');

    header(
        'Referrer-Policy: strict-origin-when-cross-origin'
    );

    header(
        'Permissions-Policy: camera=(), microphone=(), geolocation=()'
    );

    // Prevent authenticated pages and tokens from being cached.
    header('Cache-Control: no-store, private');

    header('Pragma: no-cache');
}

// Start a secure session before displaying any HTML.
function startSecureSession(): void
{
    sendSecurityHeaders();

    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $secure = !empty($_SERVER['HTTPS'])
        && strtolower((string) $_SERVER['HTTPS']) !== 'off'
        && $_SERVER['HTTPS'] !== '0';

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    // Never include session identifiers in page URLs.
    ini_set('session.use_trans_sid', '0');

    // Use the application's explicit cache-control headers.
    session_cache_limiter('');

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
    $token = $_SESSION['csrf_token'] ?? null;

    // Replace missing or malformed session tokens.
    if (
        !is_string($token)
        || strlen($token) !== 64
        || !ctype_xdigit($token)
    ) {
        $_SESSION['csrf_token'] = bin2hex(
            random_bytes(32)
        );
    }

    return $_SESSION['csrf_token'];
}

// Check whether a submitted CSRF token is valid.
function verifyCsrfToken(mixed $token): bool
{
    $expected = $_SESSION['csrf_token'] ?? null;

    return is_string($token)
        && is_string($expected)
        && strlen($token) === 64
        && strlen($expected) === 64
        && ctype_xdigit($token)
        && ctype_xdigit($expected)
        && hash_equals($expected, $token);
}

// Check whether the player is logged in.
function isLoggedIn(): bool
{
    $userId = $_SESSION['user_id'] ?? null;

    return is_int($userId) && $userId > 0;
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

    return is_array($message) ? $message : null;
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
            'Please log in to access this page.'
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