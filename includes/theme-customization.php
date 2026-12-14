<?php

declare(strict_types=1);

// Manage advanced festive theme customization.
final class ThemeCustomization
{
    public const ACCENT_COLORS = [
        'cranberry',
        'evergreen',
        'gold',
        'ice'
    ];

    public const SNOW_INTENSITIES = [
        'off',
        'light',
        'moderate'
    ];

    public const TILE_STYLES = [
        'classic',
        'rounded',
        'festive'
    ];

    // Return the default customization settings.
    public static function defaults(): array
    {
        return [
            'accent_color' => 'evergreen',
            'snow_intensity' => 'light',
            'tile_style' => 'rounded',
            'decorations_enabled' => true,
            'transitions_enabled' => true
        ];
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

    // Validate submitted customization settings.
    public static function validate(array $data): array
    {
        $errors = [];

        if (
            !in_array(
                $data['accent_color'] ?? null,
                self::ACCENT_COLORS,
                true
            )
        ) {
            $errors['accent_color'] =
                'Invalid festive accent color.';
        }

        if (
            !in_array(
                $data['snow_intensity'] ?? null,
                self::SNOW_INTENSITIES,
                true
            )
        ) {
            $errors['snow_intensity'] =
                'Invalid snowfall intensity.';
        }

        if (
            !in_array(
                $data['tile_style'] ?? null,
                self::TILE_STYLES,
                true
            )
        ) {
            $errors['tile_style'] =
                'Invalid puzzle tile style.';
        }

        $booleanFields = [
            'decorations_enabled',
            'transitions_enabled'
        ];

        foreach ($booleanFields as $field) {
            if (
                self::normalizeBoolean(
                    $data[$field] ?? null
                ) === null
            ) {
                $errors[$field] =
                    'Invalid customization preference.';
            }
        }

        // Only recognized customization fields are allowed.
        $allowedFields = array_keys(self::defaults());

        foreach (array_keys($data) as $field) {
            if (!in_array($field, $allowedFields, true)) {
                $errors['general'] =
                    'Unknown customization setting.';
            }
        }

        return $errors;
    }

    // Convert valid customization values to consistent types.
    public static function normalize(array $data): array
    {
        $errors = self::validate($data);

        if (!empty($errors)) {
            throw new InvalidArgumentException(
                implode(' ', array_values($errors))
            );
        }

        return [
            'accent_color' => $data['accent_color'],
            'snow_intensity' => $data['snow_intensity'],
            'tile_style' => $data['tile_style'],
            'decorations_enabled' =>
                self::normalizeBoolean(
                    $data['decorations_enabled']
                ),
            'transitions_enabled' =>
                self::normalizeBoolean(
                    $data['transitions_enabled']
                )
        ];
    }

    // Prepare customization settings for database storage.
    public static function encode(array $data): string
    {
        return json_encode(
            self::normalize($data),
            JSON_THROW_ON_ERROR
        );
    }

    // Restore saved customization settings from the database.
    public static function decode(?string $json): array
    {
        if ($json === null || trim($json) === '') {
            return self::defaults();
        }

        try {
            $decoded = json_decode(
                $json,
                true,
                16,
                JSON_THROW_ON_ERROR
            );

            if (!is_array($decoded)) {
                return self::defaults();
            }

            // Older accounts may not contain every setting.
            $settings = self::defaults();

            foreach ($settings as $field => $value) {
                if (array_key_exists($field, $decoded)) {
                    $settings[$field] = $decoded[$field];
                }
            }

            return self::normalize($settings);

        } catch (
            JsonException | InvalidArgumentException $error
        ) {
            // Invalid saved settings should not break the page.
            return self::defaults();
        }
    }

    // Determine the visual effects allowed during gameplay.
    public static function getEffectiveSettings(
        array $data,
        bool $reducedMotion,
        int $boardSize
    ): array {
        $settings = self::normalize($data);

        if (
            !in_array(
                $boardSize,
                [3, 4, 6, 8, 10],
                true
            )
        ) {
            throw new InvalidArgumentException(
                'Invalid puzzle board size.'
            );
        }

        // Reduced motion always takes priority.
        if ($reducedMotion) {
            $settings['snow_intensity'] = 'off';
            $settings['transitions_enabled'] = false;
        }

        // Reduce decorative animation on larger boards.
        if (
            $boardSize >= 8
            && $settings['snow_intensity'] === 'moderate'
        ) {
            $settings['snow_intensity'] = 'light';
        }

        // Limit the number of animated snow particles.
        $particleLimits = [
            'off' => 0,
            'light' => 12,
            'moderate' => 24
        ];

        $settings['max_snow_particles'] =
            $particleLimits[$settings['snow_intensity']];

        if ($boardSize >= 8) {
            $settings['max_snow_particles'] = min(
                $settings['max_snow_particles'],
                8
            );
        }

        return $settings;
    }
}