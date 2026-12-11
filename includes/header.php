<?php

require_once __DIR__ . '/session.php';

$pageTitle = $pageTitle ?? 'Home';

$currentPage = basename($_SERVER['PHP_SELF']);

$flash = getFlashMessage();

$pages = [
    'index.php' => 'Home',
    'leaderboard.php' => 'Leaderboard'
];

if (isLoggedIn()) {
    $pages['profile.php'] = 'Profile';
} else {
    $pages['login.php'] = 'Login';
    $pages['register.php'] = 'Register';
}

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

    <script src="assets/js/main.js" defer></script>
    <script src="assets/js/puzzle-engine.js" defer></script>
    <script src="assets/js/game-session.js" defer></script>
    <script src="assets/js/puzzle-assistance.js" defer></script>
    <script src="assets/js/puzzle-visuals.js" defer></script>
    <script src="assets/js/visual-controller.js" defer></script>
    <script src="assets/js/game.js" defer></script>
    <script src="assets/js/game-audio.js" defer></script>
    <script src="assets/js/effects-controller.js" defer></script>
</head>

<body>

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

<main id="main-content" class="container">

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