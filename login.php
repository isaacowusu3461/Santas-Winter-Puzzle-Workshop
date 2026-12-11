<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/auth.php';

if (isLoggedIn()) {
    redirectTo('profile.php');
}

$pageTitle = 'Login';

$error = '';
$email = '';

// Allow five failed attempts within a five-minute window.
$attemptLimit = 5;
$lockDuration = 300;

$attempts = $_SESSION['login_attempts'] ?? [
    'count' => 0,
    'started_at' => time()
];

// Reset the attempt counter after the waiting period.
if (
    time() - $attempts['started_at'] >= $lockDuration
) {
    $attempts = [
        'count' => 0,
        'started_at' => time()
    ];

    $_SESSION['login_attempts'] = $attempts;
}

// Process the login form.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $email = is_string($_POST['email'] ?? null)
        ? trim($_POST['email'])
        : '';

    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {

        $error =
            'Your form session expired. Please try again.';

    } elseif ($attempts['count'] >= $attemptLimit) {

        $error =
            'Too many login attempts. Please wait before trying again.';

    } else {

        $result = Auth::login(
            $_POST['email'] ?? null,
            $_POST['password'] ?? null
        );

        if ($result['success']) {

            $user = $result['user'];

            // Prevent session fixation after authentication.
            session_regenerate_id(true);

            $_SESSION = [
                'user_id' => $user['id'],
                'username' => $user['username'],
                'display_name' => $user['display_name'],
                'last_activity' => time()
            ];

            setFlashMessage(
                'success',
                'Welcome back, ' . $user['display_name'] . '!'
            );

            redirectTo('profile.php');

        } else {

            if ($attempts['count'] === 0) {
                $attempts['started_at'] = time();
            }

            $attempts['count']++;

            $_SESSION['login_attempts'] = $attempts;

            $error = $result['message'];
        }
    }
}

require_once __DIR__ . '/includes/header.php';

?>

<section class="auth-layout">

    <div class="panel auth-panel">

        <p class="eyebrow">Welcome Back</p>

        <h1>Workshop Login</h1>

        <p class="muted">
            Log in to access your player account
            and continue your Christmas adventure.
        </p>

        <?php if ($error !== ''): ?>

            <div class="auth-alert auth-error" role="alert">

                <?= escapeHtml($error) ?>

            </div>

        <?php endif; ?>

        <form action="login.php" method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= escapeHtml(csrfToken()) ?>"
            >

            <div class="form-group">

                <label for="email">
                    Email Address
                </label>

                <input
                    type="email"
                    id="email"
                    name="email"
                    maxlength="255"
                    autocomplete="username"
                    value="<?= escapeHtml($email) ?>"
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
                    maxlength="72"
                    autocomplete="current-password"
                    required
                >

            </div>

            <button
                type="submit"
                class="button full-width"
            >
                Log In
            </button>

        </form>

        <p class="auth-footer">

            New to the workshop?

            <a href="register.php">Create an account</a>.

        </p>

    </div>

    <aside class="panel auth-benefits">

        <h2>Your Christmas Adventure</h2>

        <p>
            Restore festive pictures, solve challenging
            puzzles and help Santa prepare for Christmas.
        </p>

        <p>
            Your account will be used to save your
            achievements, preferences and story progress.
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