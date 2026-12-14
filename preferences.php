<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/player.php';

requireLogin();

header('Cache-Control: no-store');

$pageTitle = 'Player Preferences';

$errors = [];

try {

    $preferences = Player::getCompletePreferences(
        currentUserId()
    );

    if ($preferences === null) {
        $_SESSION = [];

        session_regenerate_id(true);

        redirectTo('login.php');
    }

    $customization = $preferences['customization'];

    // Save or reset the player's preferences.
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {

        $token = $_POST['csrf_token'] ?? null;

        if (
            !is_string($token)
            || !verifyCsrfToken($token)
        ) {

            $errors['general'] =
                'Your form session expired. Please try again.';

        } else {

            $action = $_POST['action'] ?? 'save';

            if ($action === 'reset') {

                $result = Player::resetPreferences(
                    currentUserId()
                );

                $message =
                    'Your preferences were restored to their defaults.';

            } elseif ($action === 'save') {

                $data = [
                    'theme' => $_POST['theme'] ?? null,

                    'visual_mode' =>
                        $_POST['visual_mode'] ?? null,

                    'display_mode' =>
                        $_POST['display_mode'] ?? null,

                    'preferred_board_size' =>
                        $_POST['preferred_board_size'] ?? null,

                    'music_enabled' =>
                        $_POST['music_enabled'] ?? '0',

                    'sound_enabled' =>
                        $_POST['sound_enabled'] ?? '0',

                    'reduced_motion' =>
                        $_POST['reduced_motion'] ?? '0',

                    'volume' => $_POST['volume'] ?? null
                ];

                $result = Player::savePreferences(
                    currentUserId(),
                    $data
                );

                $message =
                    'Your preferences were saved successfully.';

            } elseif ($action === 'save_customization') {

                // Only accept the supported customization fields.
                $data = [
                    'accent_color' =>
                        $_POST['accent_color'] ?? null,

                    'snow_intensity' =>
                        $_POST['snow_intensity'] ?? null,

                    'tile_style' =>
                        $_POST['tile_style'] ?? null,

                    'decorations_enabled' =>
                        $_POST['decorations_enabled'] ?? '0',

                    'transitions_enabled' =>
                        $_POST['transitions_enabled'] ?? '0'
                ];

                $result = Player::saveCustomization(
                    currentUserId(),
                    $data
                );

                $message =
                    'Your workshop appearance was saved successfully.';

            } elseif ($action === 'reset_customization') {

                $result = Player::resetCustomization(
                    currentUserId()
                );

                $message =
                    'Your workshop appearance was restored to its defaults.';

            } else {

                $result = [
                    'success' => false,
                    'errors' => [
                        'general' => 'Invalid preference action.'
                    ]
                ];

                $message = '';
            }

            if ($result['success']) {

                setFlashMessage('success', $message);

                redirectTo('preferences.php');
            }

            $errors = $result['errors'];
        }
    }

} catch (Throwable $error) {

    error_log('Workshop preference operation failed.');

    http_response_code(503);

    exit('Your preferences are temporarily unavailable.');
}

require_once __DIR__ . '/includes/header.php';

?>

<section class="panel settings-page">

    <p class="eyebrow">Your Personal Workshop</p>

    <h1>Player Preferences</h1>

    <p class="muted">
        Customize your puzzle experience.
        Your saved settings follow your account.
    </p>

    <?php if (!empty($errors)): ?>

        <div class="auth-alert auth-error" role="alert">

            <ul>
                <?php foreach ($errors as $error): ?>

                    <li><?= escapeHtml($error) ?></li>

                <?php endforeach; ?>
            </ul>

        </div>

    <?php endif; ?>

    <form
        method="POST"
        action="preferences.php"
        class="settings-form"
        id="player-preferences-form"
    >

        <input
            type="hidden"
            name="csrf_token"
            value="<?= escapeHtml(csrfToken()) ?>"
        >

        <fieldset>

            <legend>Puzzle Settings</legend>

            <div class="form-group">

                <label for="preferred-theme">
                    Festive Theme
                </label>

                <select
                    id="preferred-theme"
                    name="theme"
                >

                    <?php
                    $themes = [
                        'workshop' => "Santa's Workshop",
                        'village' => 'Christmas Village',
                        'winter' => 'Winter Wonderland'
                    ];
                    ?>

                    <?php foreach ($themes as $value => $label): ?>

                        <option
                            value="<?= escapeHtml($value) ?>"
                            <?= $preferences['theme'] === $value
                                ? 'selected' : '' ?>
                        >
                            <?= escapeHtml($label) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="form-group">

                <label for="preferred-visual-mode">
                    Visual Mode
                </label>

                <select
                    id="preferred-visual-mode"
                    name="visual_mode"
                >

                    <?php foreach (Player::VISUAL_MODES as $mode): ?>

                        <option
                            value="<?= escapeHtml($mode) ?>"
                            <?= $preferences['visual_mode'] === $mode
                                ? 'selected' : '' ?>
                        >
                            <?= escapeHtml(ucfirst($mode)) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="form-group">

                <label for="preferred-board-size">
                    Preferred Board Size
                </label>

                <select
                    id="preferred-board-size"
                    name="preferred_board_size"
                >

                    <?php foreach (Player::BOARD_SIZES as $size): ?>

                        <option
                            value="<?= $size ?>"
                            <?= $preferences['preferred_board_size'] === $size
                                ? 'selected' : '' ?>
                        >
                            <?= $size ?> × <?= $size ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

        </fieldset>

        <fieldset>

            <legend>Display and Accessibility</legend>

            <div class="form-group">

                <label for="preferred-display-mode">
                    Display Mode
                </label>

                <select
                    id="preferred-display-mode"
                    name="display_mode"
                >

                    <?php foreach (Player::DISPLAY_MODES as $mode): ?>

                        <option
                            value="<?= escapeHtml($mode) ?>"
                            <?= $preferences['display_mode'] === $mode
                                ? 'selected' : '' ?>
                        >
                            <?= escapeHtml(ucfirst($mode)) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <label class="checkbox-label">

                <input
                    type="checkbox"
                    id="preferred-reduced-motion"
                    name="reduced_motion"
                    value="1"
                    <?= $preferences['reduced_motion']
                        ? 'checked' : '' ?>
                >

                Reduce animations and visual effects

            </label>

        </fieldset>

        <fieldset>

            <legend>Audio Settings</legend>

            <label class="checkbox-label">

                <input
                    type="checkbox"
                    name="music_enabled"
                    value="1"
                    <?= $preferences['music_enabled']
                        ? 'checked' : '' ?>
                >

                Prefer background music

            </label>

            <label class="checkbox-label">

                <input
                    type="checkbox"
                    name="sound_enabled"
                    value="1"
                    <?= $preferences['sound_enabled']
                        ? 'checked' : '' ?>
                >

                Enable sound effects

            </label>

            <div class="form-group">

                <label for="preferred-volume">
                    Audio Volume
                </label>

                <input
                    type="range"
                    id="preferred-volume"
                    name="volume"
                    min="0"
                    max="100"
                    value="<?= $preferences['volume'] ?>"
                >

                <output
                    id="preferred-volume-output"
                    for="preferred-volume"
                >
                    <?= $preferences['volume'] ?>%
                </output>

            </div>

            <p class="muted">
                Background music always requires
                manual activation on the game page.
            </p>

        </fieldset>

        <div class="settings-actions">

            <button
                type="submit"
                name="action"
                value="save"
                class="button"
            >
                Save Preferences
            </button>

            <button
                type="submit"
                name="action"
                value="reset"
                class="button secondary"
                formnovalidate
            >
                Restore Defaults
            </button>

            <a
                href="profile.php"
                class="button secondary"
            >
                Back to Profile
            </a>

        </div>

    </form>

    <!-- Advanced appearance settings are saved separately. -->
    <section
        class="customization-section"
        aria-labelledby="customization-heading"
    >

        <p class="eyebrow">Make It Your Own</p>

        <h2 id="customization-heading">
            Advanced Festive Customization
        </h2>

        <p class="muted">
            Personalize your workshop with festive colors,
            snowfall, tile styles and decorative effects.
            Preview your changes before saving them.
        </p>

        <form
            method="POST"
            action="preferences.php"
            class="settings-form customization-form"
            id="customization-form"
        >

            <input
                type="hidden"
                name="csrf_token"
                value="<?= escapeHtml(csrfToken()) ?>"
            >

            <div class="customization-layout">

                <fieldset class="customization-controls">

                    <legend>Workshop Appearance</legend>

                    <div class="form-group">

                        <label for="custom-accent-color">
                            Festive Accent Color
                        </label>

                        <select
                            id="custom-accent-color"
                            name="accent_color"
                        >

                            <?php foreach (
                                ThemeCustomization::ACCENT_COLORS
                                as $color
                            ): ?>

                                <option
                                    value="<?= escapeHtml($color) ?>"
                                    <?= $customization['accent_color'] === $color
                                        ? 'selected' : '' ?>
                                >
                                    <?= escapeHtml(ucfirst($color)) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="form-group">

                        <label for="custom-snow-intensity">
                            Snowfall Intensity
                        </label>

                        <select
                            id="custom-snow-intensity"
                            name="snow_intensity"
                        >

                            <?php foreach (
                                ThemeCustomization::SNOW_INTENSITIES
                                as $intensity
                            ): ?>

                                <option
                                    value="<?= escapeHtml($intensity) ?>"
                                    <?= $customization['snow_intensity'] === $intensity
                                        ? 'selected' : '' ?>
                                >
                                    <?= escapeHtml(ucfirst($intensity)) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                        <small class="muted">
                            Larger boards use fewer snow particles
                            to reduce unnecessary rendering work.
                        </small>

                    </div>

                    <div class="form-group">

                        <label for="custom-tile-style">
                            Puzzle Tile Style
                        </label>

                        <select
                            id="custom-tile-style"
                            name="tile_style"
                        >

                            <?php foreach (
                                ThemeCustomization::TILE_STYLES
                                as $style
                            ): ?>

                                <option
                                    value="<?= escapeHtml($style) ?>"
                                    <?= $customization['tile_style'] === $style
                                        ? 'selected' : '' ?>
                                >
                                    <?= escapeHtml(ucfirst($style)) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <label class="checkbox-label">

                        <input
                            type="checkbox"
                            id="custom-decorations"
                            name="decorations_enabled"
                            value="1"
                            <?= $customization['decorations_enabled']
                                ? 'checked' : '' ?>
                        >

                        Enable festive decorations

                    </label>

                    <label class="checkbox-label">

                        <input
                            type="checkbox"
                            id="custom-transitions"
                            name="transitions_enabled"
                            value="1"
                            <?= $customization['transitions_enabled']
                                ? 'checked' : '' ?>
                        >

                        Enable smooth theme transitions

                    </label>

                    <p class="muted customization-note">
                        Reduced-motion preferences always take
                        priority over animated visual effects.
                    </p>

                </fieldset>

                <section
                    class="customization-preview-panel"
                    aria-labelledby="preview-heading"
                >

                    <h3 id="preview-heading">
                        Live Appearance Preview
                    </h3>

                    <p class="muted">
                        Changes appear here immediately.
                    </p>

                    <div
                        id="customization-preview"
                        class="customization-preview"
                        data-accent="<?= escapeHtml(
                            $customization['accent_color']
                        ) ?>"
                        data-tile-style="<?= escapeHtml(
                            $customization['tile_style']
                        ) ?>"
                        data-display-mode="<?= escapeHtml(
                            $preferences['display_mode']
                        ) ?>"
                        data-theme="<?= escapeHtml(
                            $preferences['theme']
                        ) ?>"
                        data-decorations="<?= $customization['decorations_enabled']
                            ? 'true' : 'false' ?>"
                        data-transitions="<?= $customization['transitions_enabled']
                            ? 'true' : 'false' ?>"
                    >

                        <div
                            class="preview-snow"
                            id="preview-snow"
                            aria-hidden="true"
                        ></div>

                        <div
                            class="preview-decoration"
                            aria-hidden="true"
                        >
                            <span>★</span>
                            <span>❄</span>
                            <span>★</span>
                            <span>❄</span>
                            <span>★</span>
                        </div>

                        <div class="preview-title">

                            <strong id="preview-theme-name">
                                <?= escapeHtml(
                                    $themes[$preferences['theme']]
                                ) ?>
                            </strong>

                            <span>Festive Puzzle Preview</span>

                        </div>

                        <!-- This board is decorative, not playable. -->
                        <div
                            class="preview-board"
                            role="img"
                            aria-label="Sample puzzle tile appearance"
                        >

                            <?php foreach (
                                [1, 2, 3, 4, 5, 6, 7, 0, 8]
                                as $tile
                            ): ?>

                                <span
                                    class="preview-tile <?= $tile === 0
                                        ? 'preview-empty' : '' ?>"
                                    aria-hidden="true"
                                >
                                    <?= $tile === 0 ? '' : $tile ?>
                                </span>

                            <?php endforeach; ?>

                        </div>

                        <div class="preview-accent-sample">
                            Your Festive Accent
                        </div>

                    </div>

                    <p
                        id="preview-effects-status"
                        class="preview-effects-status muted"
                        role="status"
                        aria-live="polite"
                    >
                        Your saved appearance settings are displayed.
                    </p>

                    <p
                        id="customization-save-status"
                        class="customization-save-status"
                        role="status"
                        aria-live="polite"
                    >
                        Saved customization
                    </p>

                    <button
                        type="button"
                        id="discard-customization-preview"
                        class="button secondary"
                        hidden
                    >
                        Discard Preview Changes
                    </button>

                    <noscript>
                        <p class="muted">
                            Enable JavaScript to preview changes.
                            You can still save customization settings.
                        </p>
                    </noscript>

                </section>

            </div>

            <div class="settings-actions">

                <button
                    type="submit"
                    name="action"
                    value="save_customization"
                    class="button"
                >
                    Save Customization
                </button>

                <button
                    type="submit"
                    name="action"
                    value="reset_customization"
                    class="button secondary"
                    formnovalidate
                >
                    Restore Customization Defaults
                </button>

            </div>

        </form>

        <p class="muted customization-footer-note">
            Appearance settings are saved separately from your
            puzzle, audio and accessibility preferences.
            Changes to those preferences must be saved using
            the original Save Preferences button.
        </p>

    </section>

</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>