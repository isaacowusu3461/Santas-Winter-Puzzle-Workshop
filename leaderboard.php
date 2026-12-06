<?php
$pageTitle = "Leaderboard";
require_once "includes/header.php";
?>

<section class="page-heading">

    <h1>Workshop Leaderboard</h1>

    <p>
        Compare your puzzle-solving performance
        with other players.
    </p>

</section>

<section class="panel">

    <div class="filter-row">

        <div class="form-group">

            <label for="leaderboard-size">Board Size</label>

            <select id="leaderboard-size">
                <option value="all">All Sizes</option>
                <option value="3">3 x 3</option>
                <option value="4">4 x 4</option>
                <option value="6">6 x 6</option>
                <option value="8">8 x 8</option>
                <option value="10">10 x 10</option>
            </select>

        </div>

        <div class="form-group">

            <label for="ranking-type">Rank By</label>

            <select id="ranking-type">
                <option value="score">Highest Score</option>
                <option value="time">Fastest Time</option>
                <option value="moves">Fewest Moves</option>
            </select>

        </div>

    </div>

    <div class="table-wrapper">

        <table>

            <caption>Player Rankings</caption>

            <thead>

                <tr>
                    <th scope="col">Rank</th>
                    <th scope="col">Player</th>
                    <th scope="col">Board Size</th>
                    <th scope="col">Time</th>
                    <th scope="col">Moves</th>
                    <th scope="col">Score</th>
                </tr>

            </thead>

            <tbody>

                <tr>
                    <td colspan="6" class="empty-state">
                        No completed games available yet.
                    </td>
                </tr>

            </tbody>

        </table>

    </div>

</section>

<?php require_once "includes/footer.php"; ?>