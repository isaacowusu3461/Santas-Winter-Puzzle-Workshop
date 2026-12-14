<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('This test must be run from the command line.');
}

require_once __DIR__ . '/../includes/theme-customization.php';

$passed = 0;
$failed = 0;

// Run an individual test.
function test(string $name, callable $callback): void
{
    global $passed, $failed;

    try {
        $callback();

        $passed++;

        echo "PASS: {$name}\n";

    } catch (Throwable $error) {

        $failed++;

        echo "FAIL: {$name}\n";
        echo $error->getMessage() . "\n";
    }
}

// Verify a test condition.
function expect(
    bool $condition,
    string $message = 'Assertion failed.'
): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

// Verify that invalid input is rejected.
function expectRejected(callable $callback): void
{
    try {
        $callback();

    } catch (InvalidArgumentException $error) {
        return;
    }

    throw new RuntimeException(
        'Expected an InvalidArgumentException.'
    );
}

// Generate a customized configuration.
function customSettings(): array
{
    return [
        'accent_color' => 'gold',
        'snow_intensity' => 'moderate',
        'tile_style' => 'festive',
        'decorations_enabled' => false,
        'transitions_enabled' => true
    ];
}

// T1: Verify the default settings.
test('T1 - Default customization settings', function () {

    expect(
        ThemeCustomization::defaults() === [
            'accent_color' => 'evergreen',
            'snow_intensity' => 'light',
            'tile_style' => 'rounded',
            'decorations_enabled' => true,
            'transitions_enabled' => true
        ]
    );
});

// T2: Verify that the defaults are valid.
test('T2 - Default settings pass validation', function () {

    expect(
        ThemeCustomization::validate(
            ThemeCustomization::defaults()
        ) === []
    );
});

// T3: Accept a customized configuration.
test('T3 - Valid customization is accepted', function () {

    expect(
        ThemeCustomization::validate(
            customSettings()
        ) === []
    );
});

// T4: Accept every supported accent color.
test('T4 - All accent colors are accepted', function () {

    foreach (ThemeCustomization::ACCENT_COLORS as $color) {

        $data = customSettings();

        $data['accent_color'] = $color;

        expect(
            ThemeCustomization::validate($data) === []
        );
    }
});

// T5: Reject unsupported accent colors.
test('T5 - Invalid accent colors are rejected', function () {

    foreach (['unknown', '#ffffff', '', null, []] as $color) {

        $data = customSettings();

        $data['accent_color'] = $color;

        expect(
            isset(
                ThemeCustomization::validate(
                    $data
                )['accent_color']
            )
        );
    }
});

// T6: Accept every snowfall intensity.
test('T6 - All snowfall intensities are accepted', function () {

    foreach (
        ThemeCustomization::SNOW_INTENSITIES as $intensity
    ) {
        $data = customSettings();

        $data['snow_intensity'] = $intensity;

        expect(
            ThemeCustomization::validate($data) === []
        );
    }
});

// T7: Reject unsupported snowfall intensities.
test('T7 - Invalid snowfall intensities are rejected', function () {

    foreach (['heavy', 'extreme', '', null, []] as $intensity) {

        $data = customSettings();

        $data['snow_intensity'] = $intensity;

        expect(
            isset(
                ThemeCustomization::validate(
                    $data
                )['snow_intensity']
            )
        );
    }
});

// T8: Accept every supported tile style.
test('T8 - All tile styles are accepted', function () {

    foreach (ThemeCustomization::TILE_STYLES as $style) {

        $data = customSettings();

        $data['tile_style'] = $style;

        expect(
            ThemeCustomization::validate($data) === []
        );
    }
});

// T9: Reject unsupported tile styles.
test('T9 - Invalid tile styles are rejected', function () {

    foreach (['unknown', '', null, []] as $style) {

        $data = customSettings();

        $data['tile_style'] = $style;

        expect(
            isset(
                ThemeCustomization::validate(
                    $data
                )['tile_style']
            )
        );
    }
});

// T10: Accept supported decoration values.
test('T10 - Decoration boolean values are accepted', function () {

    foreach ([true, false, 1, 0, '1', '0'] as $value) {

        $data = customSettings();

        $data['decorations_enabled'] = $value;

        expect(
            ThemeCustomization::validate($data) === []
        );
    }
});

// T11: Reject invalid decoration values.
test('T11 - Invalid decoration values are rejected', function () {

    foreach (['yes', 'no', 2, -1, null, []] as $value) {

        $data = customSettings();

        $data['decorations_enabled'] = $value;

        expect(
            isset(
                ThemeCustomization::validate(
                    $data
                )['decorations_enabled']
            )
        );
    }
});

// T12: Accept supported transition values.
test('T12 - Transition boolean values are accepted', function () {

    foreach ([true, false, 1, 0, '1', '0'] as $value) {

        $data = customSettings();

        $data['transitions_enabled'] = $value;

        expect(
            ThemeCustomization::validate($data) === []
        );
    }
});

// T13: Reject invalid transition values.
test('T13 - Invalid transition values are rejected', function () {

    foreach (['yes', 'no', 2, -1, null, []] as $value) {

        $data = customSettings();

        $data['transitions_enabled'] = $value;

        expect(
            isset(
                ThemeCustomization::validate(
                    $data
                )['transitions_enabled']
            )
        );
    }
});

// T14: Reject missing customization fields.
test('T14 - Missing settings are rejected', function () {

    foreach (
        array_keys(ThemeCustomization::defaults()) as $field
    ) {
        $data = customSettings();

        unset($data[$field]);

        expect(
            isset(
                ThemeCustomization::validate($data)[$field]
            )
        );
    }
});

// T15: Reject unrecognized settings.
test('T15 - Unknown settings are rejected', function () {

    $data = customSettings();

    $data['custom_css'] = 'body { display: none; }';

    expect(
        isset(
            ThemeCustomization::validate($data)['general']
        )
    );
});

// T16: Reject HTML and script input.
test('T16 - HTML and script input are rejected', function () {

    $data = customSettings();

    $data['accent_color'] = '<script>alert(1)</script>';

    $data['tile_style'] = '<img src=x onerror=alert(1)>';

    $errors = ThemeCustomization::validate($data);

    expect(isset($errors['accent_color']));
    expect(isset($errors['tile_style']));
});

// T17: Reject nested array input.
test('T17 - Nested array input is rejected', function () {

    $data = customSettings();

    $data['accent_color'] = ['gold'];

    $data['snow_intensity'] = ['light'];

    $data['tile_style'] = ['classic'];

    $errors = ThemeCustomization::validate($data);

    expect(isset($errors['accent_color']));
    expect(isset($errors['snow_intensity']));
    expect(isset($errors['tile_style']));
});

// T18: Normalize submitted boolean values.
test('T18 - Form values are normalized', function () {

    $data = customSettings();

    $data['decorations_enabled'] = '0';

    $data['transitions_enabled'] = '1';

    $normalized = ThemeCustomization::normalize($data);

    expect($normalized['decorations_enabled'] === false);

    expect($normalized['transitions_enabled'] === true);
});

// T19: Reject invalid normalization requests.
test('T19 - Invalid normalization is rejected', function () {

    $data = customSettings();

    $data['tile_style'] = 'invalid';

    expectRejected(function () use ($data) {

        ThemeCustomization::normalize($data);
    });
});

// T20: Encode valid customization settings.
test('T20 - Settings can be encoded as JSON', function () {

    $data = customSettings();

    $json = ThemeCustomization::encode($data);

    expect(is_string($json));

    expect(
        json_decode($json, true) === $data
    );
});

// T21: Restore encoded customization settings.
test('T21 - JSON round trip preserves customization', function () {

    $data = customSettings();

    expect(
        ThemeCustomization::decode(
            ThemeCustomization::encode($data)
        ) === $data
    );
});

// T22: Reject invalid settings before encoding.
test('T22 - Invalid settings cannot be encoded', function () {

    $data = customSettings();

    $data['snow_intensity'] = 'invalid';

    expectRejected(function () use ($data) {

        ThemeCustomization::encode($data);
    });
});

// T23: Handle accounts without saved customization.
test('T23 - Null customization restores defaults', function () {

    expect(
        ThemeCustomization::decode(null) ===
        ThemeCustomization::defaults()
    );
});

// T24: Handle empty customization values.
test('T24 - Empty customization restores defaults', function () {

    foreach (['', '   ', '{}', '[]'] as $json) {

        expect(
            ThemeCustomization::decode($json) ===
            ThemeCustomization::defaults()
        );
    }
});

// T25: Handle malformed JSON.
test('T25 - Malformed JSON restores defaults', function () {

    foreach (['{invalid}', '{"accent_color":', '['] as $json) {

        expect(
            ThemeCustomization::decode($json) ===
            ThemeCustomization::defaults()
        );
    }
});

// T26: Handle JSON values that are not objects.
test('T26 - Scalar JSON restores defaults', function () {

    foreach (['null', 'true', '123', '"gold"'] as $json) {

        expect(
            ThemeCustomization::decode($json) ===
            ThemeCustomization::defaults()
        );
    }
});

// T27: Handle older partial customization records.
test('T27 - Missing saved fields receive defaults', function () {

    $settings = ThemeCustomization::decode(
        '{"accent_color":"cranberry"}'
    );

    expect($settings['accent_color'] === 'cranberry');

    expect($settings['snow_intensity'] === 'light');

    expect($settings['tile_style'] === 'rounded');

    expect($settings['decorations_enabled'] === true);

    expect($settings['transitions_enabled'] === true);
});

// T28: Ignore unknown fields in saved records.
test('T28 - Unknown saved fields are ignored', function () {

    $settings = ThemeCustomization::decode(
        '{"accent_color":"ice","custom_css":"invalid"}'
    );

    expect($settings['accent_color'] === 'ice');

    expect(!array_key_exists('custom_css', $settings));

    expect(count($settings) === 5);
});

// T29: Handle invalid saved customization values.
test('T29 - Invalid saved values restore defaults', function () {

    expect(
        ThemeCustomization::decode(
            '{"accent_color":"invalid"}'
        ) === ThemeCustomization::defaults()
    );
});

// T30: Preserve normal effects on standard boards.
test('T30 - Standard boards preserve selected effects', function () {

    $settings = ThemeCustomization::getEffectiveSettings(
        customSettings(),
        false,
        4
    );

    expect($settings['snow_intensity'] === 'moderate');

    expect($settings['transitions_enabled'] === true);

    expect($settings['max_snow_particles'] === 24);
});

// T31: Disable animation when reduced motion is enabled.
test('T31 - Reduced motion overrides animated effects', function () {

    $settings = ThemeCustomization::getEffectiveSettings(
        customSettings(),
        true,
        4
    );

    expect($settings['snow_intensity'] === 'off');

    expect($settings['transitions_enabled'] === false);

    expect($settings['max_snow_particles'] === 0);
});

// T32: Reduce effects on larger boards.
test('T32 - Large boards reduce snowfall intensity', function () {

    foreach ([8, 10] as $size) {

        $settings = ThemeCustomization::getEffectiveSettings(
            customSettings(),
            false,
            $size
        );

        expect($settings['snow_intensity'] === 'light');

        expect($settings['max_snow_particles'] === 8);
    }
});

// T33: Preserve disabled snowfall.
test('T33 - Disabled snowfall stays disabled', function () {

    $data = customSettings();

    $data['snow_intensity'] = 'off';

    foreach ([3, 4, 6, 8, 10] as $size) {

        $settings = ThemeCustomization::getEffectiveSettings(
            $data,
            false,
            $size
        );

        expect($settings['snow_intensity'] === 'off');

        expect($settings['max_snow_particles'] === 0);
    }
});

// T34: Preserve disabled transitions.
test('T34 - Disabled transitions stay disabled', function () {

    $data = customSettings();

    $data['transitions_enabled'] = false;

    $settings = ThemeCustomization::getEffectiveSettings(
        $data,
        false,
        4
    );

    expect($settings['transitions_enabled'] === false);
});

// T35: Verify light snowfall particle limits.
test('T35 - Light snowfall uses limited particles', function () {

    $data = customSettings();

    $data['snow_intensity'] = 'light';

    $settings = ThemeCustomization::getEffectiveSettings(
        $data,
        false,
        6
    );

    expect($settings['max_snow_particles'] === 12);

    $largeSettings = ThemeCustomization::getEffectiveSettings(
        $data,
        false,
        10
    );

    expect($largeSettings['max_snow_particles'] === 8);
});

// T36: Give reduced motion priority on large boards.
test('T36 - Reduced motion takes priority on large boards', function () {

    $settings = ThemeCustomization::getEffectiveSettings(
        customSettings(),
        true,
        10
    );

    expect($settings['snow_intensity'] === 'off');

    expect($settings['max_snow_particles'] === 0);

    expect($settings['transitions_enabled'] === false);
});

// T37: Preserve nonanimated customization settings.
test('T37 - Accessibility preserves static customization', function () {

    $data = customSettings();

    $data['decorations_enabled'] = true;

    $settings = ThemeCustomization::getEffectiveSettings(
        $data,
        true,
        10
    );

    expect($settings['accent_color'] === 'gold');

    expect($settings['tile_style'] === 'festive');

    expect($settings['decorations_enabled'] === true);
});

// T38: Reject unsupported board sizes.
test('T38 - Unsupported board sizes are rejected', function () {

    foreach ([0, 2, 5, 7, 9, 11, -4] as $size) {

        expectRejected(function () use ($size) {

            ThemeCustomization::getEffectiveSettings(
                customSettings(),
                false,
                $size
            );
        });
    }
});

// T39: Reject invalid settings before calculating effects.
test('T39 - Invalid effect settings are rejected', function () {

    $data = customSettings();

    $data['snow_intensity'] = 'invalid';

    expectRejected(function () use ($data) {

        ThemeCustomization::getEffectiveSettings(
            $data,
            false,
            4
        );
    });
});

// T40: Preserve original saved customization.
test('T40 - Effective settings do not modify saved settings', function () {

    $data = customSettings();

    $original = $data;

    ThemeCustomization::getEffectiveSettings(
        $data,
        true,
        10
    );

    expect($data === $original);

    expect($data['snow_intensity'] === 'moderate');

    expect($data['transitions_enabled'] === true);

    expect(!array_key_exists('max_snow_particles', $data));
});

echo "\n------------------------------\n";

echo "Passed: {$passed}\n";
echo "Failed: {$failed}\n";
echo "Total: " . ($passed + $failed) . "\n";

echo "------------------------------\n";

exit($failed > 0 ? 1 : 0);