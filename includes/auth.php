<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

// Handle registration and authentication operations.
final class Auth
{
    // Validate the registration form.
    public static function validateRegistration(
        array $data
    ): array {
        $errors = [];

        $username = trim(
            is_string($data['username'] ?? null)
                ? $data['username']
                : ''
        );

        $email = trim(
            is_string($data['email'] ?? null)
                ? $data['email']
                : ''
        );

        $displayName = trim(
            is_string($data['display_name'] ?? null)
                ? $data['display_name']
                : ''
        );

        $password = is_string($data['password'] ?? null)
            ? $data['password']
            : '';

        $confirmation = is_string(
            $data['confirm_password'] ?? null
        ) ? $data['confirm_password'] : '';

        if (
            !preg_match(
                '/^[a-zA-Z0-9_]{3,30}$/',
                $username
            )
        ) {
            $errors['username'] =
                'Username must contain 3 to 30 letters, numbers or underscores.';
        }

        if (
            strlen($email) > 255
            || !filter_var($email, FILTER_VALIDATE_EMAIL)
        ) {
            $errors['email'] =
                'Please enter a valid email address.';
        }

        if (
            $displayName === ''
            || strlen($displayName) > 80
        ) {
            $errors['display_name'] =
                'Display name must contain 1 to 80 bytes.';
        }

        // Limit password length to avoid bcrypt truncation.
        if (
            strlen($password) < 8
            || strlen($password) > 72
            || str_contains($password, "\0")
        ) {
            $errors['password'] =
                'Password must contain between 8 and 72 bytes.';
        }

        if ($password !== $confirmation) {
            $errors['confirm_password'] =
                'The passwords do not match.';
        }

        return $errors;
    }

    // Register a player and create the related records.
    public static function register(array $data): array
    {
        $errors = self::validateRegistration($data);

        if (!empty($errors)) {
            return [
                'success' => false,
                'errors' => $errors
            ];
        }

        $username = trim($data['username']);
        $email = strtolower(trim($data['email']));
        $displayName = trim($data['display_name']);

        try {
            $existing = Database::query(
                'SELECT id
                 FROM users
                 WHERE username = ? OR email = ?
                 LIMIT 1',
                [$username, $email]
            )->fetch();

            if ($existing !== false) {
                return [
                    'success' => false,
                    'errors' => [
                        'general' =>
                            'The username or email is already registered.'
                    ]
                ];
            }

            $passwordHash = password_hash(
                $data['password'],
                PASSWORD_DEFAULT
            );

            $userId = Database::transaction(
                function (PDO $connection) use (
                    $username,
                    $email,
                    $displayName,
                    $passwordHash
                ) {
                    Database::query(
                        'INSERT INTO users
                            (username, email, password_hash)
                         VALUES (?, ?, ?)',
                        [
                            $username,
                            $email,
                            $passwordHash
                        ]
                    );

                    $userId = (int)
                        $connection->lastInsertId();

                    Database::query(
                        'INSERT INTO user_profiles
                            (user_id, display_name)
                         VALUES (?, ?)',
                        [$userId, $displayName]
                    );

                    Database::query(
                        'INSERT INTO user_preferences
                            (user_id)
                         VALUES (?)',
                        [$userId]
                    );

                    return $userId;
                }
            );

            return [
                'success' => true,
                'user_id' => $userId
            ];

        } catch (PDOException $error) {

            // Handle simultaneous duplicate registrations.
            if (
                (int) ($error->errorInfo[1] ?? 0)
                    === 1062
            ) {
                return [
                    'success' => false,
                    'errors' => [
                        'general' =>
                            'The username or email is already registered.'
                    ]
                ];
            }

            error_log('Workshop registration database error.');

        } catch (Throwable $error) {

            error_log('Workshop registration failed.');
        }

        return [
            'success' => false,
            'errors' => [
                'general' =>
                    'Registration is temporarily unavailable. Please try again.'
            ]
        ];
    }

    // Authenticate a player using an email and password.
    public static function login(
        mixed $email,
        mixed $password
    ): array {
        $invalid = [
            'success' => false,
            'message' => 'Invalid email or password.'
        ];

        if (
            !is_string($email)
            || !is_string($password)
        ) {
            return $invalid;
        }

        $email = strtolower(trim($email));

        if (
            !filter_var($email, FILTER_VALIDATE_EMAIL)
            || strlen($email) > 255
            || strlen($password) < 1
            || strlen($password) > 72
            || str_contains($password, "\0")
        ) {
            return $invalid;
        }

        try {
            $user = Database::query(
                'SELECT
                    u.id,
                    u.username,
                    u.email,
                    u.password_hash,
                    u.account_status,
                    p.display_name
                 FROM users u
                 INNER JOIN user_profiles p
                    ON p.user_id = u.id
                 WHERE u.email = ?
                 LIMIT 1',
                [$email]
            )->fetch();

            // Perform password verification even when no user exists.
            $dummyHash =
                '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';

            $hash = $user !== false
                ? $user['password_hash']
                : $dummyHash;

            $validPassword = password_verify(
                $password,
                $hash
            );

            if (
                $user === false
                || !$validPassword
                || $user['account_status'] !== 'active'
            ) {
                return $invalid;
            }

            // Upgrade old password hashes when necessary.
            if (
                password_needs_rehash(
                    $user['password_hash'],
                    PASSWORD_DEFAULT
                )
            ) {
                Database::query(
                    'UPDATE users
                     SET password_hash = ?
                     WHERE id = ?
                     AND password_hash = ?',
                    [
                        password_hash(
                            $password,
                            PASSWORD_DEFAULT
                        ),
                        $user['id'],
                        $user['password_hash']
                    ]
                );
            }

            return [
                'success' => true,
                'user' => [
                    'id' => (int) $user['id'],
                    'username' => $user['username'],
                    'email' => $user['email'],
                    'display_name' => $user['display_name']
                ]
            ];

        } catch (Throwable $error) {

            error_log('Workshop authentication failed.');

            return [
                'success' => false,
                'message' =>
                    'Login is temporarily unavailable. Please try again.'
            ];
        }
    }

    // Retrieve the current player's account and profile.
    public static function getUser(int $userId): ?array
    {
        $user = Database::query(
            'SELECT
                u.id,
                u.username,
                u.email,
                u.created_at,
                p.display_name,
                p.bio,
                p.experience_points,
                p.player_level,
                p.gifts_balance,
                p.magic_balance
             FROM users u
             INNER JOIN user_profiles p
                ON p.user_id = u.id
             WHERE u.id = ?
             AND u.account_status = ?
             LIMIT 1',
            [$userId, 'active']
        )->fetch();

        return $user === false ? null : $user;
    }
}