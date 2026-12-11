<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/player.php';

requireLogin();

header('Cache-Control: no-store');

$pageTitle = 'Edit Profile';

$errors = [];

try {
    $user = Auth::getUser(currentUserId());

    if ($user === null) {
        $_SESSION = [];

        session_regenerate_id(true);

        redirectTo('login.php');
    }

    $values = [
        'display_name' => $user['display_name'],
        'bio' => $user['bio'] ?? ''
    ];

    // Process changes to the player's profile.
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {

        foreach ($values as $field => $value) {
            $values[$field] =
                is_string($_POST[$field] ?? null)
                    ? trim($_POST[$field])
                    : '';
        }

        if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {

            $errors['general'] =
                'Your form session expired. Please try again.';

        } else {

            $result = Player::updateProfile(
                currentUserId(),
                $_POST
            );

            if ($result['success']) {

                // Update the name displayed in the navigation.
                $_SESSION['display_name'] =
                    $values['display_name'];

                setFlashMessage(
                    'success',
                    'Your player profile was updated successfully.'
                );

                redirectTo('profile.php');
            }

            $errors = $result['errors'];
        }
    }

} catch (Throwable $error) {

    error_log('Workshop profile update failed.');

    http_response_code(503);

    exit('Your profile is temporarily unavailable.');
}

require_once __DIR__ . '/includes/header.php';

?>

<section class="panel settings-page">

    <p class="eyebrow">Personalize Your Account</p>

    <h1>Edit Player Profile</h1>

    <p class="muted">
        Update your public display name and biography.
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
        action="edit-profile.php"
        method="POST"
        class="settings-form"
    >

        <input
            type="hidden"
            name="csrf_token"
            value="<?= escapeHtml(csrfToken()) ?>"
        >

        <div class="form-group">

            <label for="display-name">
                Display Name
            </label>

            <input
                type="text"
                id="display-name"
                name="display_name"
                maxlength="80"
                autocomplete="nickname"
                value="<?= escapeHtml(
                    $values['display_name']
                ) ?>"
                required
            >

        </div>

        <div class="form-group">

            <label for="bio">Biography</label>

            <textarea
                id="bio"
                name="bio"
                maxlength="500"
                rows="6"
                aria-describedby="bio-help"
            ><?= escapeHtml($values['bio']) ?></textarea>

            <small id="bio-help">
                Tell other workshop players a little
                about yourself. Maximum 500 bytes.
            </small>

        </div>

        <div class="form-group">

            <label for="username">Username</label>

            <input
                id="username"
                type="text"
                value="<?= escapeHtml($user['username']) ?>"
                readonly
            >

        </div>

        <div class="form-group">

            <label for="email">Email Address</label>

            <input
                id="email"
                type="email"
                value="<?= escapeHtml($user['email']) ?>"
                readonly
            >

        </div>

        <p class="muted">
            Your username and email address cannot
            be changed on this page.
        </p>

        <div class="settings-actions">

            <button type="submit" class="button">
                Save Profile
            </button>

            <a
                href="profile.php"
                class="button secondary"
            >
                Cancel
            </a>

        </div>

    </form>

</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>