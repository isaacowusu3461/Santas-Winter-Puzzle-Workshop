<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/player.php';

requireLogin();

header('Cache-Control: no-store');

$pageTitle = 'Player Preferences';

$errors = [];

try {

    $preferences = Player::getPreferences(
        currentUserId()
    );

    if ($preferences === null) {
        $_SESSION = [];

        session_regenerate_id(true);

        redirectTo('login.php');
    }

    // Save or reset the player's preferences.
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {

        if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {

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

</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>