<?php

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/player.php';

$pageTitle = $pageTitle ?? 'Home';

$currentPage = basename($_SERVER['PHP_SELF']);

$flash = getFlashMessage();

$accountPreferences = null;

if (isLoggedIn()) {

    header('Cache-Control: no-store');

    try {

        $accountPreferences = Player::getCompletePreferences(
            currentUserId()
        );

        if ($accountPreferences === null) {

            $_SESSION = [];

            session_regenerate_id(true);

            setFlashMessage(
                'error',
                'Your account is unavailable. Please log in again.'
            );

            redirectTo('login.php');
        }

    } catch (Throwable $error) {

        error_log('Account preferences could not be loaded.');
    }
}

$pages = [
    'index.php' => 'Home',
    'leaderboard.php' => 'Leaderboard'
];

if (isLoggedIn()) {

    $pages['profile.php'] = 'Profile';

    $pages['achievements.php'] = 'Achievements';
    $pages['magic.php'] = 'Magic';
    $pages['story.php'] = 'Story';
    $pages['social.php'] = 'Friends';
    $pages['challenges.php'] = 'Challenges';
    $pages['collaboration.php'] = 'Collaboration';
    $pages['analytics.php'] = 'Analytics';

    $pages['preferences.php'] = 'Preferences';

} else {

    $pages['login.php'] = 'Login';

    $pages['register.php'] = 'Register';
}

// Supply the gameplay controller with authentication information.
$gameplayContext = [
    'authenticated' => isLoggedIn(),
    'csrf_token' => isLoggedIn() ? csrfToken() : ''
];

?>
<!DOCTYPE html>
<html lang="en">
<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>
        <?= escapeHtml($pageTitle) ?>
        | Santa's Winter Puzzle Workshop
    </title>

    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/game.css">
    <link rel="stylesheet" href="assets/css/assistance.css">
    <link rel="stylesheet" href="assets/css/themes.css">
    <link rel="stylesheet" href="assets/css/effects.css">
    <link rel="stylesheet" href="assets/css/auth.css">
    <link rel="stylesheet" href="assets/css/preferences.css">
    <link rel="stylesheet" href="assets/css/gameplay.css">
    <link rel="stylesheet" href="assets/css/leaderboard.css">
    <link rel="stylesheet" href="assets/css/player-statistics.css">
    <link rel="stylesheet" href="assets/css/customization.css">
    <link rel="stylesheet" href="assets/css/workshop-customization.css">
    <link rel="stylesheet" href="assets/css/achievements.css">
    <link rel="stylesheet" href="assets/css/story.css">
    <link rel="stylesheet" href="assets/css/social.css">
    <link rel="stylesheet" href="assets/css/collaboration.css">
    <link rel="stylesheet" href="assets/css/predictive-analytics.css">

    <script src="assets/js/player-preferences.js" defer></script>
    <script src="assets/js/main.js" defer></script>
    <script src="assets/js/puzzle-engine.js" defer></script>
    <script src="assets/js/game-session.js" defer></script>
    <script src="assets/js/puzzle-assistance.js" defer></script>
    <script src="assets/js/puzzle-visuals.js" defer></script>
    <script src="assets/js/visual-controller.js" defer></script>
    <script src="assets/js/gameplay-api.js" defer></script>
    <script src="assets/js/game.js" defer></script>
    <script src="assets/js/game-audio.js" defer></script>
    <script src="assets/js/effects-controller.js" defer></script>
    <script src="assets/js/customization-preview.js" defer></script>
    <script src="assets/js/theme-customization.js" defer></script>
    <script src="assets/js/achievements.js" defer></script>
    <script src="assets/js/magic.js" defer></script>
    <script src="assets/js/collaboration-api.js" defer></script>
    <script src="assets/js/collaboration.js" defer></script>
    <script src="assets/js/predictive-analytics.js" defer></script>

</head>

<body
    data-display-mode="<?= escapeHtml(
        $accountPreferences['display_mode'] ?? 'day'
    ) ?>"
    data-theme="<?= escapeHtml(
        $accountPreferences['theme'] ?? 'workshop'
    ) ?>"
>

<script
    id="gameplay-context"
    type="application/json"
><?= json_encode(
    $gameplayContext,
    JSON_HEX_TAG |
    JSON_HEX_AMP |
    JSON_HEX_APOS |
    JSON_HEX_QUOT
) ?></script>

<?php if ($accountPreferences !== null): ?>

    <script
        id="account-preferences-data"
        type="application/json"
    ><?= json_encode(
        $accountPreferences,
        JSON_HEX_TAG |
        JSON_HEX_AMP |
        JSON_HEX_APOS |
        JSON_HEX_QUOT
    ) ?></script>

<?php endif; ?>

<a class="skip-link" href="#main-content">
    Skip to main content
</a>

<header class="site-header">

    <div class="header-container">

        <a href="index.php" class="brand">
            Santa's Winter Puzzle Workshop
        </a>

        <button
            id="menu-toggle"
            class="menu-toggle"
            type="button"
            aria-label="Toggle navigation"
            aria-controls="main-nav"
            aria-expanded="false"
        >
            Menu
        </button>

        <nav id="main-nav" aria-label="Main navigation">

            <?php foreach ($pages as $file => $label): ?>

                <?php $active = $currentPage === $file; ?>

                <a
                    href="<?= escapeHtml($file) ?>"
                    class="<?= $active ? 'active' : '' ?>"
                    <?= $active ? 'aria-current="page"' : '' ?>
                >
                    <?= escapeHtml($label) ?>
                </a>

            <?php endforeach; ?>

            <?php if (isLoggedIn()): ?>

                <span class="nav-player">
                    Hello,
                    <?= escapeHtml(
                        $_SESSION['display_name'] ?? 'Player'
                    ) ?>
                </span>

                <form
                    action="logout.php"
                    method="POST"
                    class="logout-form"
                >

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= escapeHtml(csrfToken()) ?>"
                    >

                    <button
                        type="submit"
                        class="nav-logout"
                    >
                        Logout
                    </button>

                </form>

            <?php endif; ?>

        </nav>

    </div>

</header>

<main id="main-content" class="container" tabindex="-1">

    <?php if ($flash !== null): ?>

        <div
            class="auth-alert <?= $flash['type'] === 'success'
                ? 'auth-success'
                : 'auth-error' ?>"
            role="status"
        >
            <?= escapeHtml($flash['message']) ?>
        </div>

    <?php endif; ?>