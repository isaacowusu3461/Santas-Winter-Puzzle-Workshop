<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/rewards.php';
require_once __DIR__ . '/includes/magic.php';

requireLogin();

header('Cache-Control: no-store');

$pageTitle = 'Magic Resources';

$userId = currentUserId();

$summary = null;
$history = [];
$error = null;

try {

    $summary = Rewards::getSummary($userId);

    $history = Magic::getHistory($userId);

} catch (Throwable $exception) {

    error_log($exception->getMessage());

    $error = 'Magic resources are temporarily unavailable.';
}

require_once __DIR__ . '/includes/header.php';

?>

<section class="hero">

    <p class="eyebrow">Workshop Power-Ups</p>

    <h1>Magic Resources</h1>

    <p>
        Earn, save and spend Christmas magic
        to help solve difficult puzzles.
    </p>

</section>

<?php if ($error !== null): ?>

    <section class="panel" role="alert">
        <?= escapeHtml($error) ?>
    </section>

<?php else: ?>

    <section class="panel">

        <h2>Your Resources</h2>

        <div class="achievement-summary-grid">

            <div class="achievement-summary-item">

                <span>Magic Balance</span>

                <strong id="shop-magic-balance">
                    <?= $summary['magic_balance'] ?>
                </strong>

            </div>

            <div class="achievement-summary-item">

                <span>Gift Balance</span>

                <strong id="shop-gift-balance">
                    <?= $summary['gifts_balance'] ?>
                </strong>

            </div>

        </div>

        <p>
            Every completed online puzzle earns one magic resource.
            Abandoned puzzles do not earn magic.
        </p>

        <button
            id="purchase-magic"
            type="button"
            class="button"
        >
            Exchange 10 Gifts for 1 Magic
        </button>

        <p
            id="magic-shop-status"
            role="status"
            aria-live="polite"
        ></p>

    </section>

    <section class="panel">

        <h2>Available Power-Ups</h2>

        <div class="achievement-card-grid">

            <article class="achievement-card">

                <h3>Magic Hint</h3>

                <p>
                    Highlights a recommended legal move
                    for five seconds without consuming
                    your ordinary hint allowance.
                </p>

                <p><strong>Cost: 1 magic</strong></p>

            </article>

            <article class="achievement-card">

                <h3>Magic Move</h3>

                <p>
                    Automatically performs a recommended
                    legal move on your current puzzle.
                </p>

                <p><strong>Cost: 2 magic</strong></p>

            </article>

        </div>

        <p class="muted">
            Magic-assisted puzzles do not qualify as
            independent completions. Magic spent during
            a puzzle is not refunded when resetting or
            abandoning the puzzle.
        </p>

        <a href="index.php" class="button">
            Continue Playing
        </a>

    </section>

    <section class="panel">

        <h2>Magic Transaction History</h2>

        <?php if (empty($history)): ?>

            <p>No magic transactions yet.</p>

        <?php else: ?>

            <div class="achievement-table-wrapper">

                <table>

                    <caption>
                        Your most recent magic transactions
                    </caption>

                    <thead>
                        <tr>
                            <th scope="col">Transaction</th>
                            <th scope="col">Amount</th>
                            <th scope="col">Date (UTC)</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($history as $transaction): ?>

                            <tr>

                                <td>
                                    <?= escapeHtml(
                                        $transaction['reason']
                                    ) ?>
                                </td>

                                <td>
                                    <?= (int) $transaction['amount'] > 0
                                        ? '+' : '' ?>
                                    <?= (int) $transaction['amount'] ?>
                                </td>

                                <td>
                                    <?= escapeHtml(
                                        $transaction['created_at']
                                    ) ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php endif; ?>

    </section>

<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>