<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/theme-customization.php';

// Manage player profiles and account preferences.
final class Player
{
    public const THEMES = [
        'workshop',
        'village',
        'winter'
    ];

    public const VISUAL_MODES = [
        'numbers',
        'image',
        'combined'
    ];

    public const DISPLAY_MODES = [
        'day',
        'night'
    ];

    public const BOARD_SIZES = [
        3, 4, 6, 8, 10
    ];

    // Return the original workshop preferences.
    public static function defaults(): array
    {
        return [
            'theme' => 'workshop',
            'visual_mode' => 'numbers',
            'display_mode' => 'day',
            'preferred_board_size' => 4,
            'music_enabled' => false,
            'sound_enabled' => true,
            'reduced_motion' => false,
            'volume' => 40
        ];
    }

    // Validate editable profile information.
    public static function validateProfile(array $data): array
    {
        $errors = [];

        $displayName = is_string($data['display_name'] ?? null)
            ? trim($data['display_name'])
            : '';

        $bio = is_string($data['bio'] ?? null)
            ? trim($data['bio'])
            : '';

        if (
            $displayName === ''
            || strlen($displayName) > 80
        ) {
            $errors['display_name'] =
                'Display name must contain 1 to 80 bytes.';
        }

        if (
            !is_string($data['bio'] ?? null)
            || strlen($bio) > 500
        ) {
            $errors['bio'] =
                'Biography must contain no more than 500 bytes.';
        }

        return $errors;
    }

    // Update the current player's profile.
    public static function updateProfile(
        int $userId,
        array $data
    ): array {
        $errors = self::validateProfile($data);

        if (!empty($errors)) {
            return [
                'success' => false,
                'errors' => $errors
            ];
        }

        if (!self::isActivePlayer($userId)) {
            return [
                'success' => false,
                'errors' => [
                    'general' => 'Player account is unavailable.'
                ]
            ];
        }

        Database::query(
            'UPDATE user_profiles
             SET display_name = ?, bio = ?
             WHERE user_id = ?',
            [
                trim($data['display_name']),
                trim($data['bio']),
                $userId
            ]
        );

        return [
            'success' => true
        ];
    }

    // Check that the account exists and is active.
    private static function isActivePlayer(int $userId): bool
    {
        $result = Database::query(
            'SELECT id
             FROM users
             WHERE id = ?
             AND account_status = ?',
            [$userId, 'active']
        )->fetch();

        return $result !== false;
    }

    // Convert supported boolean form values.
    private static function normalizeBoolean(
        mixed $value
    ): ?bool {
        if (in_array($value, [true, 1, '1'], true)) {
            return true;
        }

        if (in_array($value, [false, 0, '0'], true)) {
            return false;
        }

        return null;
    }

    // Validate all submitted preferences.
    public static function validatePreferences(
        array $data
    ): array {
        $errors = [];

        if (
            !in_array(
                $data['theme'] ?? null,
                self::THEMES,
                true
            )
        ) {
            $errors['theme'] = 'Invalid puzzle theme.';
        }

        if (
            !in_array(
                $data['visual_mode'] ?? null,
                self::VISUAL_MODES,
                true
            )
        ) {
            $errors['visual_mode'] = 'Invalid visual mode.';
        }

        if (
            !in_array(
                $data['display_mode'] ?? null,
                self::DISPLAY_MODES,
                true
            )
        ) {
            $errors['display_mode'] = 'Invalid display mode.';
        }

        $size = $data['preferred_board_size'] ?? null;

        if (
            (!is_int($size) && !is_string($size))
            || !in_array(
                (string) $size,
                ['3', '4', '6', '8', '10'],
                true
            )
        ) {
            $errors['preferred_board_size'] =
                'Invalid puzzle board size.';
        }

        $booleanFields = [
            'music_enabled',
            'sound_enabled',
            'reduced_motion'
        ];

        foreach ($booleanFields as $field) {
            if (
                self::normalizeBoolean(
                    $data[$field] ?? null
                ) === null
            ) {
                $errors[$field] =
                    'Invalid preference value.';
            }
        }

        $volume = $data['volume'] ?? null;

        if (
            (!is_int($volume) && !is_string($volume))
            || !preg_match(
                '/^(100|[0-9]{1,2})$/',
                (string) $volume
            )
        ) {
            $errors['volume'] =
                'Volume must be between 0 and 100.';
        }

        return $errors;
    }

    // Retrieve the saved account preferences.
    public static function getPreferences(
        int $userId
    ): ?array {
        $preferences = Database::query(
            'SELECT
                p.theme,
                p.visual_mode,
                p.display_mode,
                p.preferred_board_size,
                p.music_enabled,
                p.sound_enabled,
                p.reduced_motion,
                p.volume
             FROM user_preferences p
             INNER JOIN users u
                ON u.id = p.user_id
             WHERE p.user_id = ?
             AND u.account_status = ?',
            [$userId, 'active']
        )->fetch();

        if ($preferences === false) {
            return null;
        }

        $preferences['preferred_board_size'] =
            (int) $preferences['preferred_board_size'];

        $preferences['volume'] =
            (int) $preferences['volume'];

        foreach (
            [
                'music_enabled',
                'sound_enabled',
                'reduced_motion'
            ] as $field
        ) {
            $preferences[$field] =
                (bool) $preferences[$field];
        }

        return $preferences;
    }

    // Save the player's preferences.
    public static function savePreferences(
        int $userId,
        array $data
    ): array {
        $errors = self::validatePreferences($data);

        if (!empty($errors)) {
            return [
                'success' => false,
                'errors' => $errors
            ];
        }

        if (self::getPreferences($userId) === null) {
            return [
                'success' => false,
                'errors' => [
                    'general' => 'Player preferences are unavailable.'
                ]
            ];
        }

        Database::query(
            'UPDATE user_preferences
             SET
                theme = ?,
                visual_mode = ?,
                display_mode = ?,
                preferred_board_size = ?,
                music_enabled = ?,
                sound_enabled = ?,
                reduced_motion = ?,
                volume = ?
             WHERE user_id = ?',
            [
                $data['theme'],
                $data['visual_mode'],
                $data['display_mode'],
                (int) $data['preferred_board_size'],
                (int) self::normalizeBoolean(
                    $data['music_enabled']
                ),
                (int) self::normalizeBoolean(
                    $data['sound_enabled']
                ),
                (int) self::normalizeBoolean(
                    $data['reduced_motion']
                ),
                (int) $data['volume'],
                $userId
            ]
        );

        return [
            'success' => true,
            'preferences' => self::getPreferences($userId)
        ];
    }

    // Restore the default workshop settings.
    public static function resetPreferences(
        int $userId
    ): array {
        return self::savePreferences(
            $userId,
            self::defaults()
        );
    }

    // Retrieve the player's advanced theme customization.
    public static function getCustomization(
        int $userId
    ): ?array {
        $record = Database::query(
            'SELECT p.customization_json
             FROM user_preferences p
             INNER JOIN users u
                ON u.id = p.user_id
             WHERE p.user_id = ?
             AND u.account_status = ?',
            [$userId, 'active']
        )->fetch();

        if ($record === false) {
            return null;
        }

        // Older accounts receive defaults automatically.
        return ThemeCustomization::decode(
            $record['customization_json']
        );
    }

    // Save advanced customization without changing other preferences.
    public static function saveCustomization(
        int $userId,
        array $data
    ): array {
        $errors = ThemeCustomization::validate($data);

        if (!empty($errors)) {
            return [
                'success' => false,
                'errors' => $errors
            ];
        }

        $json = ThemeCustomization::encode($data);

        return Database::transaction(
            function (PDO $pdo) use ($userId, $json): array {

                // Lock the account before modifying its settings.
                $statement = $pdo->prepare(
                    'SELECT id
                     FROM users
                     WHERE id = ?
                     AND account_status = ?
                     FOR UPDATE'
                );

                $statement->execute([
                    $userId,
                    'active'
                ]);

                if ($statement->fetch() === false) {
                    return [
                        'success' => false,
                        'errors' => [
                            'general' =>
                                'Player account is unavailable.'
                        ]
                    ];
                }

                // Confirm that the preference record exists.
                $statement = $pdo->prepare(
                    'SELECT user_id
                     FROM user_preferences
                     WHERE user_id = ?
                     FOR UPDATE'
                );

                $statement->execute([$userId]);

                if ($statement->fetch() === false) {
                    return [
                        'success' => false,
                        'errors' => [
                            'general' =>
                                'Player preferences are unavailable.'
                        ]
                    ];
                }

                // Only update the customization column.
                $statement = $pdo->prepare(
                    'UPDATE user_preferences
                     SET customization_json = ?
                     WHERE user_id = ?'
                );

                $statement->execute([
                    $json,
                    $userId
                ]);

                return [
                    'success' => true,
                    'customization' =>
                        ThemeCustomization::decode($json)
                ];
            }
        );
    }

    // Restore only the advanced customization settings.
    public static function resetCustomization(
        int $userId
    ): array {
        return self::saveCustomization(
            $userId,
            ThemeCustomization::defaults()
        );
    }

    // Retrieve the original and advanced preferences together.
    public static function getCompletePreferences(
        int $userId
    ): ?array {
        $preferences = self::getPreferences($userId);

        if ($preferences === null) {
            return null;
        }

        $customization = self::getCustomization($userId);

        if ($customization === null) {
            return null;
        }

        $preferences['customization'] = $customization;

        return $preferences;
    }

    // Calculate effects without modifying the saved customization.
    public static function getEffectiveCustomization(
        int $userId,
        ?int $boardSize = null
    ): ?array {
        $preferences = self::getCompletePreferences(
            $userId
        );

        if ($preferences === null) {
            return null;
        }

        $size = $boardSize
            ?? $preferences['preferred_board_size'];

        return ThemeCustomization::getEffectiveSettings(
            $preferences['customization'],
            $preferences['reduced_motion'],
            $size
        );
    }
}