<?php
$pageTitle = "Profile";
require_once "includes/header.php";
?>

<section class="page-heading">

    <h1>Player Profile</h1>

    <p>
        Track your progress, rewards, and achievements.
    </p>

</section>

<section class="panel profile-summary">

    <h2>Guest Player</h2>

    <p>
        Create an account or log in to save your progress.
    </p>

    <div class="game-actions">

        <a href="login.php" class="button">
            Login
        </a>

        <a href="register.php" class="button secondary">
            Register
        </a>

    </div>

</section>

<div class="profile-grid">

    <section class="panel">

        <h2>Performance Statistics</h2>

        <div class="progress-item">
            <span>Games Played</span>
            <strong>0</strong>
        </div>

        <div class="progress-item">
            <span>Games Completed</span>
            <strong>0</strong>
        </div>

        <div class="progress-item">
            <span>Average Completion Time</span>
            <strong>--:--</strong>
        </div>

        <div class="progress-item">
            <span>Average Moves</span>
            <strong>0</strong>
        </div>

        <div class="progress-item">
            <span>Recommended Difficulty</span>
            <strong>Normal</strong>
        </div>

    </section>

    <section class="panel">

        <h2>Achievements and Gifts</h2>

        <p>No achievements unlocked yet.</p>

        <div class="progress-item">
            <span>Total Gifts</span>
            <strong>0</strong>
        </div>

        <div class="progress-item">
            <span>Magic Resources</span>
            <strong>0</strong>
        </div>

    </section>

    <section class="panel">

        <h2>Story Progress</h2>

        <h3>Chapter 1: The Missing Gifts</h3>

        <p>
            Complete puzzles to unlock the next chapter.
        </p>

        <progress value="0" max="100">
            0%
        </progress>

        <p>0% completed</p>

    </section>

    <section class="panel">

        <h2>Friends and Challenges</h2>

        <p>
            Log in to connect with friends, share
            challenges, and solve puzzles together.
        </p>

    </section>

    <section class="panel">

        <h2>Predictive Analytics</h2>

        <p>
            Complete more games to receive personalized
            performance predictions.
        </p>

        <div class="progress-item">
            <span>Predicted Completion Time</span>
            <strong>Unavailable</strong>
        </div>

        <div class="progress-item">
            <span>Predicted Moves</span>
            <strong>Unavailable</strong>
        </div>

    </section>

    <section class="panel">

        <h2>Recent Games</h2>

        <p>No game history available yet.</p>

    </section>

</div>

<?php require_once "includes/footer.php"; ?>