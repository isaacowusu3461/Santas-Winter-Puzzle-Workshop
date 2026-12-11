<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/player.php';

requireLogin();

header('Cache-Control: no-store');

$pageTitle = 'Player Profile';

try {

    $user = Auth::getUser(currentUserId());

    $preferences = Player::getPreferences(
        currentUserId()
    );

} catch (Throwable $error) {

    error_log('Workshop profile could not be loaded.');

    http_response_code(503);

    exit('Your profile is temporarily unavailable.');
}

if ($user === null || $preferences === null) {

    $_SESSION = [];

    session_regenerate_id(true);

    setFlashMessage(
        'error',
        'Your account is unavailable. Please log in again.'
    );

    redirectTo('login.php');
}

$themeNames = [
    'workshop' => "Santa's Workshop",
    'village' => 'Christmas Village',
    'winter' => 'Winter Wonderland'
];

require_once __DIR__ . '/includes/header.php';

?>

<section class="hero">

    <p class="eyebrow">Workshop Player Profile</p>

    <h1>
        Welcome, <?= escapeHtml($user['display_name']) ?>!
    </h1>

    <p>
        Manage your account, personalize your workshop
        and follow your Christmas adventure.
    </p>

</section>

<div class="profile-layout">

    <section class="panel">

        <h2>Account Information</h2>

        <div class="profile-avatar" aria-hidden="true">

            <?= escapeHtml(
                strtoupper(
                    substr($user['username'], 0, 1)
                )
            ) ?>

        </div>

        <dl class="profile-details">

            <dt>Display Name</dt>

            <dd>
                <?= escapeHtml($user['display_name']) ?>
            </dd>

            <dt>Username</dt>

            <dd>
                <?= escapeHtml($user['username']) ?>
            </dd>

            <dt>Email Address</dt>

            <dd>
                <?= escapeHtml($user['email']) ?>
            </dd>

            <dt>Member Since</dt>

            <dd>
                <?= escapeHtml(
                    date(
                        'F j, Y',
                        strtotime($user['created_at'])
                    )
                ) ?>
            </dd>

            <dt>Biography</dt>

            <dd class="profile-bio">

                <?= trim($user['bio'] ?? '') !== ''
                    ? escapeHtml($user['bio'])
                    : 'No biography added yet.' ?>

            </dd>

        </dl>

        <div class="settings-actions">

            <a
                href="edit-profile.php"
                class="button"
            >
                Edit Profile
            </a>

            <a
                href="index.php"
                class="button secondary"
            >
                Play a Puzzle
            </a>

        </div>

    </section>

    <section class="panel">

        <h2>Player Progress</h2>

        <div class="progress-item">

            <span>Player Level</span>

            <strong>
                <?= escapeHtml($user['player_level']) ?>
            </strong>

        </div>

        <div class="progress-item">

            <span>Experience Points</span>

            <strong>
                <?= escapeHtml($user['experience_points']) ?>
            </strong>

        </div>

        <div class="progress-item">

            <span>Gifts Earned</span>

            <strong>
                <?= escapeHtml($user['gifts_balance']) ?>
            </strong>

        </div>

        <div class="progress-item">

            <span>Magic Resources</span>

            <strong>
                <?= escapeHtml($user['magic_balance']) ?>
            </strong>

        </div>

        <p class="muted">
            Online puzzle statistics and rewards
            will be connected in upcoming updates.
        </p>

    </section>

    <section class="panel">

        <h2>Player Preferences</h2>

        <dl class="profile-details">

            <dt>Festive Theme</dt>

            <dd>
                <?= escapeHtml(
                    $themeNames[$preferences['theme']]
                    ?? 'Workshop'
                ) ?>
            </dd>

            <dt>Visual Mode</dt>

            <dd>
                <?= escapeHtml(
                    ucfirst($preferences['visual_mode'])
                ) ?>
            </dd>

            <dt>Display Mode</dt>

            <dd>
                <?= escapeHtml(
                    ucfirst($preferences['display_mode'])
                ) ?>
            </dd>

            <dt>Preferred Board Size</dt>

            <dd>
                <?= $preferences['preferred_board_size'] ?>
                ×
                <?= $preferences['preferred_board_size'] ?>
            </dd>

            <dt>Background Music Preference</dt>

            <dd>
                <?= $preferences['music_enabled']
                    ? 'Enabled' : 'Disabled' ?>
            </dd>

            <dt>Sound Effects</dt>

            <dd>
                <?= $preferences['sound_enabled']
                    ? 'Enabled' : 'Disabled' ?>
            </dd>

            <dt>Audio Volume</dt>

            <dd>
                <?= $preferences['volume'] ?>%
            </dd>

            <dt>Reduced Motion</dt>

            <dd>
                <?= $preferences['reduced_motion']
                    ? 'Enabled' : 'Disabled' ?>
            </dd>

        </dl>

        <a
            href="preferences.php"
            class="button full-width"
        >
            Edit Preferences
        </a>

    </section>

    <section class="panel">

        <h2>Christmas Story</h2>

        <h3>Chapter 1: The Missing Gifts</h3>

        <p>
            Santa needs your help recovering the gifts
            scattered across his workshop.
        </p>

        <p class="muted">
            Story progression will be unlocked
            as the workshop expands.
        </p>

    </section>

    <section class="panel">

        <h2>Achievements</h2>

        <p>
            Complete puzzles to earn festive achievements.
        </p>

        <p class="muted">
            Achievement tracking is coming in a future update.
        </p>

    </section>

    <section class="panel">

        <h2>Friends and Challenges</h2>

        <p>
            Connect with other workshop players
            and solve Christmas puzzles together.
        </p>

        <p class="muted">
            Social features will be introduced
            in a later update.
        </p>

    </section>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>