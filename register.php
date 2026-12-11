<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/auth.php';

if (isLoggedIn()) {
    redirectTo('profile.php');
}

$pageTitle = 'Register';

$errors = [];

$values = [
    'username' => '',
    'email' => '',
    'display_name' => ''
];

// Process the registration form.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    foreach ($values as $field => $value) {
        $values[$field] = is_string($_POST[$field] ?? null)
            ? trim($_POST[$field])
            : '';
    }

    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {

        $errors['general'] =
            'Your form session expired. Please try again.';

    } else {

        $result = Auth::register($_POST);

        if ($result['success']) {

            unset($_SESSION['csrf_token']);

            setFlashMessage(
                'success',
                'Your workshop account was created successfully. Please log in.'
            );

            redirectTo('login.php');
        }

        $errors = $result['errors'];
    }
}

require_once __DIR__ . '/includes/header.php';

?>

<section class="auth-layout">

    <div class="panel auth-panel">

        <p class="eyebrow">Join Santa's Workshop</p>

        <h1>Create Your Account</h1>

        <p class="muted">
            Become a workshop helper, earn gifts and
            track your puzzle progress.
        </p>

        <?php if (!empty($errors)): ?>

            <div class="auth-alert auth-error" role="alert">

                <strong>
                    Please correct the following errors:
                </strong>

                <ul>
                    <?php foreach ($errors as $error): ?>

                        <li><?= escapeHtml($error) ?></li>

                    <?php endforeach; ?>
                </ul>

            </div>

        <?php endif; ?>

        <form method="POST" action="register.php">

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

                <label for="username">
                    Username
                </label>

                <input
                    type="text"
                    id="username"
                    name="username"
                    minlength="3"
                    maxlength="30"
                    pattern="[a-zA-Z0-9_]{3,30}"
                    autocomplete="username"
                    aria-describedby="username-help"
                    value="<?= escapeHtml(
                        $values['username']
                    ) ?>"
                    required
                >

                <small id="username-help">
                    Use 3 to 30 letters, numbers or underscores.
                </small>

            </div>

            <div class="form-group">

                <label for="email">
                    Email Address
                </label>

                <input
                    type="email"
                    id="email"
                    name="email"
                    maxlength="255"
                    autocomplete="email"
                    value="<?= escapeHtml(
                        $values['email']
                    ) ?>"
                    required
                >

            </div>

            <div class="form-group">

                <label for="password">
                    Password
                </label>

                <input
                    type="password"
                    id="password"
                    name="password"
                    minlength="8"
                    maxlength="72"
                    autocomplete="new-password"
                    aria-describedby="password-help"
                    required
                >

                <small id="password-help">
                    Use at least eight characters.
                    Longer, unique passwords are recommended.
                </small>

            </div>

            <div class="form-group">

                <label for="confirm-password">
                    Confirm Password
                </label>

                <input
                    type="password"
                    id="confirm-password"
                    name="confirm_password"
                    maxlength="72"
                    autocomplete="new-password"
                    required
                >

            </div>

            <button
                type="submit"
                class="button full-width"
            >
                Create Account
            </button>

        </form>

        <p class="auth-footer">

            Already have an account?

            <a href="login.php">Log in here</a>.

        </p>

    </div>

    <aside class="panel auth-benefits">

        <h2>Why Join the Workshop?</h2>

        <ul>
            <li>Save your puzzle progress.</li>
            <li>Earn Christmas gifts and achievements.</li>
            <li>Unlock new story chapters.</li>
            <li>Receive personalized puzzle difficulty.</li>
            <li>Challenge friends and compare scores.</li>
        </ul>

        <p class="muted">
            Online progression and social features
            will become available as the workshop expands.
        </p>

        <a
            href="index.php"
            class="button secondary full-width"
        >
            Continue as Guest
        </a>

    </aside>

</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>