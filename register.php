<?php
$pageTitle = "Register";
require_once "includes/header.php";
?>

<section class="auth-container panel">

    <h1>Create an Account</h1>

    <p>Join Santa's Workshop and start solving puzzles.</p>

    <form method="post" action="register.php">

        <div class="form-group">

            <label for="username">Username</label>

            <input type="text"
                   id="username"
                   name="username"
                   autocomplete="username"
                   minlength="3"
                   maxlength="30"
                   required>

        </div>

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
                   autocomplete="new-password"
                   minlength="8"
                   required>

        </div>

        <div class="form-group">

            <label for="confirm-password">
                Confirm Password
            </label>

            <input type="password"
                   id="confirm-password"
                   name="confirm_password"
                   autocomplete="new-password"
                   minlength="8"
                   required>

        </div>

        <button type="submit"
                class="button full-width"
                disabled>
            Register
        </button>

    </form>

    <p class="muted">
        Account creation will be available after
        database integration.
    </p>

    <p class="auth-link">
        Already have an account?
        <a href="login.php">Login here</a>
    </p>

</section>

<?php require_once "includes/footer.php"; ?>