<?php
$pageTitle = "Login";
require_once "includes/header.php";
?>

<section class="auth-container panel">

    <h1>Welcome Back</h1>

    <p>Log in to continue your Christmas adventure.</p>

    <form method="post" action="login.php">

        <div class="form-group">

            <label for="email">Email Address</label>

            <input type="email"
                   id="email"
                   name="email"
                   autocomplete="email"
                   required>

        </div>

        <div class="form-group">

            <label for="password">Password</label>

            <input type="password"
                   id="password"
                   name="password"
                   autocomplete="current-password"
                   required>

        </div>

        <button type="submit"
                class="button full-width"
                disabled>
            Login
        </button>

    </form>

    <p class="muted">
        Authentication will be available after
        database integration.
    </p>

    <p class="auth-link">
        Don't have an account?
        <a href="register.php">Register here</a>
    </p>

</section>

<?php require_once "includes/footer.php"; ?>