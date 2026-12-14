<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/predictive-analytics.php';
require_once __DIR__ . '/../includes/gameplay.php';

$passed = 0;
$failed = 0;
$total = 0;

function test(
    string $description,
    callable $callback
): void {
    global $passed, $failed, $total;

    $total++;

    try {

        if ($callback() !== true) {
            throw new RuntimeException(
                'Unexpected test result.'
            );
        }

        $passed++;

        echo "PASS T{$total}: {$description}\n";

    } catch (Throwable $error) {

        $failed++;

        echo "FAIL T{$total}: {$description} - " .
            $error->getMessage() . "\n";
    }
}

function query(
    PDO $connection,
    string $sql,
    array $parameters = []
): PDOStatement {
    $statement = $connection->prepare($sql);

    $statement->execute($parameters);

    return $statement;
}

function getPrediction(
    PDO $connection,
    int $sessionId
): array {
    return query(
        $connection,
        "SELECT *
         FROM difficulty_predictions
         WHERE session_id = ?",
        [$sessionId]
    )->fetch() ?: [];
}

function createSession(
    PDO $connection,
    int $userId,
    int $puzzleId,
    array $board,
    string $difficulty,
    string $status = 'playing',
    int $elapsed = 0
): int {
    $endedAt = $status === 'playing'
        ? null
        : gmdate('Y-m-d H:i:s');

    $finalBoard = $status === 'completed'
        ? json_encode(Gameplay::createSolvedBoard(4))
        : null;

    query(
        $connection,
        "INSERT INTO game_sessions (
            client_session_id,
            user_id,
            puzzle_id,
            board_size,
            theme,
            visual_mode,
            difficulty,
            status,
            initial_board,
            final_board,
            elapsed_ms,
            moves,
            invalid_moves,
            hints_used,
            undos_used,
            started_at,
            ended_at
         ) VALUES (
            ?, ?, ?, 4, 'workshop', 'numbers',
            ?, ?, ?, ?, ?, ?, 0, 0, 0,
            UTC_TIMESTAMP(), ?
         )",
        [
            'prediction-test-' . bin2hex(random_bytes(12)),
            $userId,
            $puzzleId,
            $difficulty,
            $status,
            json_encode($board),
            $finalBoard,
            $elapsed,
            $status === 'completed' ? 40 : 0,
            $endedAt
        ]
    );

    return (int) $connection->lastInsertId();
}

$connection = Database::connect();

test(
    'Database connection available',
    fn () => Database::isConnected()
);

test(
    'Difficulty predictions table exists',
    fn () => $connection->query(
        "SHOW TABLES LIKE 'difficulty_predictions'"
    )->fetch() !== false
);

test(
    'Source session column exists',
    fn () => $connection->query(
        "SHOW COLUMNS FROM difficulty_predictions
         LIKE 'source_sessions'"
    )->fetch() !== false
);

test(
    'Prediction evaluation timestamp exists',
    fn () => $connection->query(
        "SHOW COLUMNS FROM difficulty_predictions
         LIKE 'evaluated_at'"
    )->fetch() !== false
);

test(
    'Prediction session identifier has a unique index',
    function () use ($connection) {

        $rows = $connection->query(
            "SHOW INDEX FROM difficulty_predictions"
        )->fetchAll();

        foreach ($rows as $row) {

            if (
                $row['Column_name'] === 'session_id' &&
                (int) $row['Non_unique'] === 0
            ) {
                return true;
            }
        }

        return false;
    }
);

test(
    'Prediction storage requires a transaction',
    function () use ($connection) {

        try {

            PredictiveAnalytics::savePrediction(
                $connection,
                1,
                1,
                []
            );

        } catch (LogicException $error) {
            return true;
        }

        return false;
    }
);

test(
    'Prediction evaluation requires a transaction',
    function () use ($connection) {

        try {

            PredictiveAnalytics::evaluateCompletion(
                $connection,
                1,
                1
            );

        } catch (LogicException $error) {
            return true;
        }

        return false;
    }
);

test(
    'Invalid player cannot retrieve analytics',
    function () {

        try {
            PredictiveAnalytics::getSummary(0);
        } catch (InvalidArgumentException $error) {
            return true;
        }

        return false;
    }
);

test(
    'Invalid history limit rejected',
    function () {

        try {
            PredictiveAnalytics::getHistory(1, 0);
        } catch (InvalidArgumentException $error) {
            return true;
        }

        return false;
    }
);

test(
    'Excessive history limit rejected',
    function () {

        try {
            PredictiveAnalytics::getHistory(1, 51);
        } catch (InvalidArgumentException $error) {
            return true;
        }

        return false;
    }
);

try {

    $connection->beginTransaction();

    // Create temporary players using the existing user table.
    $suffix = bin2hex(random_bytes(5));

    $username = 'prediction_' . $suffix;

    $password = password_hash(
        'TemporaryTestPassword123!',
        PASSWORD_DEFAULT
    );

    query(
        $connection,
        "INSERT INTO users (
            username,
            email,
            password_hash,
            account_status
         ) VALUES (?, ?, ?, 'active')",
        [
            $username,
            $username . '@example.com',
            $password
        ]
    );

    $userId = (int) $connection->lastInsertId();

    query(
        $connection,
        "INSERT INTO users (
            username,
            email,
            password_hash,
            account_status
         ) VALUES (?, ?, ?, 'active')",
        [
            'other_' . $suffix,
            'other_' . $suffix . '@example.com',
            $password
        ]
    );

    $otherUserId = (int) $connection->lastInsertId();

    $board = Gameplay::moveTile(
        Gameplay::createSolvedBoard(4),
        4,
        14
    );

    query(
        $connection,
        "INSERT INTO puzzle_configurations (
            board_size,
            theme,
            difficulty,
            initial_board,
            solution_board,
            shuffle_steps
         ) VALUES (
            4, 'workshop', 'normal', ?, ?, 1
         )",
        [
            json_encode($board),
            json_encode(Gameplay::createSolvedBoard(4))
        ]
    );

    $puzzleId = (int) $connection->lastInsertId();

    test(
        'New player has no prediction history',
        fn () => PredictiveAnalytics::getHistory(
            $userId
        ) === []
    );

    test(
        'New player has zero recorded predictions',
        fn () => PredictiveAnalytics::getSummary(
            $userId
        )['total_predictions'] === 0
    );

    test(
        'New player has no measured MAE',
        fn () => PredictiveAnalytics::getSummary(
            $userId
        )['model_mae_ms'] === null
    );

    test(
        'New player preview uses normal difficulty',
        fn () => PredictiveAnalytics::preview(
            $userId, 4
        )['difficulty'] === 'normal'
    );

    test(
        'Preview does not create prediction records',
        fn () => PredictiveAnalytics::getSummary(
            $userId
        )['total_predictions'] === 0
    );

    $first = createSession(
        $connection,
        $userId,
        $puzzleId,
        $board,
        'normal',
        'completed',
        120000
    );

    $second = createSession(
        $connection,
        $userId,
        $puzzleId,
        $board,
        'normal',
        'completed',
        90000
    );

    $third = createSession(
        $connection,
        $userId,
        $puzzleId,
        $board,
        'normal',
        'completed',
        60000
    );

    createSession(
        $connection,
        $userId,
        $puzzleId,
        $board,
        'normal',
        'abandoned',
        999999
    );

    $sources = PredictiveAnalytics::getSourceGames(
        $connection,
        $userId
    );

    test(
        'Exactly three completed source games retrieved',
        fn () => count($sources) === 3
    );

    test(
        'Source games are ordered newest first',
        fn () => array_column($sources, 'id') === [
            $third,
            $second,
            $first
        ]
    );

    test(
        'Abandoned session excluded from source games',
        fn () => array_column(
            $sources,
            'elapsed_ms'
        ) === [60000, 90000, 120000]
    );

    test(
        'Other player has no access to source games',
        fn () => PredictiveAnalytics::getSourceGames(
            $connection,
            $otherUserId
        ) === []
    );

    $prediction = PredictiveAnalytics::predict(
        $sources,
        4
    );

    test(
        'Database history unlocks personalized prediction',
        fn () => $prediction['personalized'] === true
    );

    test(
        'Database prediction time is correct',
        fn () => $prediction['predicted_time_ms'] === 81000
    );

    test(
        'Database baseline time is correct',
        fn () => $prediction['baseline_time_ms'] === 90000
    );

    $sessionId = createSession(
        $connection,
        $userId,
        $puzzleId,
        $board,
        $prediction['difficulty']
    );

    PredictiveAnalytics::savePrediction(
        $connection,
        $userId,
        $sessionId,
        $prediction
    );

    $stored = getPrediction(
        $connection,
        $sessionId
    );

    test(
        'Prediction saved successfully',
        fn () => !empty($stored)
    );

    test(
        'Prediction belongs to the correct player',
        fn () => (int) $stored['user_id'] === $userId
    );

    test(
        'Prediction linked to the correct session',
        fn () => (int) $stored['session_id'] === $sessionId
    );

    test(
        'Prediction source sessions persisted',
        fn () => json_decode(
            $stored['source_sessions'],
            true
        ) === [$third, $second, $first]
    );

    test(
        'Prediction model version persisted',
        fn () => $stored['model_version']
            === PredictiveAnalytics::MODEL_VERSION
    );

    test(
        'Predicted time persisted',
        fn () => (int) $stored['predicted_time_ms']
            === 81000
    );

    test(
        'Baseline time persisted',
        fn () => (int) $stored['baseline_time_ms']
            === 90000
    );

    test(
        'Prediction initially has no actual time',
        fn () => $stored['actual_time_ms'] === null
    );

    test(
        'Prediction initially has no evaluation timestamp',
        fn () => $stored['evaluated_at'] === null
    );

    PredictiveAnalytics::savePrediction(
        $connection,
        $userId,
        $sessionId,
        $prediction
    );

    test(
        'Repeated prediction storage does not duplicate records',
        fn () => (int) query(
            $connection,
            "SELECT COUNT(*)
             FROM difficulty_predictions
             WHERE session_id = ?",
            [$sessionId]
        )->fetchColumn() === 1
    );

    PredictiveAnalytics::evaluateCompletion(
        $connection,
        $userId,
        $sessionId
    );

    test(
        'Playing session cannot be evaluated',
        fn () => getPrediction(
            $connection,
            $sessionId
        )['evaluated_at'] === null
    );

    test(
        'Playing prediction counted as pending',
        fn () => PredictiveAnalytics::getSummary(
            $userId
        )['pending_predictions'] === 1
    );

    test(
        'Pending prediction excluded from MAE',
        fn () => PredictiveAnalytics::getSummary(
            $userId
        )['model_mae_ms'] === null
    );

    test(
        'Other player cannot save prediction for owned session',
        function () use (
            $connection,
            $otherUserId,
            $sessionId,
            $prediction
        ) {

            try {

                PredictiveAnalytics::savePrediction(
                    $connection,
                    $otherUserId,
                    $sessionId,
                    $prediction
                );

            } catch (DomainException $error) {
                return true;
            }

            return false;
        }
    );

    query(
        $connection,
        "UPDATE game_sessions
         SET status = 'completed',
             elapsed_ms = 85000,
             moves = 40,
             final_board = ?,
             ended_at = UTC_TIMESTAMP()
         WHERE id = ?",
        [
            json_encode(Gameplay::createSolvedBoard(4)),
            $sessionId
        ]
    );

    PredictiveAnalytics::evaluateCompletion(
        $connection,
        $otherUserId,
        $sessionId
    );

    test(
        'Other player cannot evaluate owned prediction',
        fn () => getPrediction(
            $connection,
            $sessionId
        )['evaluated_at'] === null
    );

    PredictiveAnalytics::evaluateCompletion(
        $connection,
        $userId,
        $sessionId
    );

    $evaluated = getPrediction(
        $connection,
        $sessionId
    );

    test(
        'Completed session prediction evaluated',
        fn () => $evaluated['evaluated_at'] !== null
    );

    test(
        'Actual completion time persisted',
        fn () => (int) $evaluated['actual_time_ms']
            === 85000
    );

    test(
        'Model absolute error persisted',
        fn () => (int) $evaluated['prediction_error_ms']
            === 4000
    );

    test(
        'Baseline absolute error persisted',
        fn () => (int) $evaluated['baseline_error_ms']
            === 5000
    );

    PredictiveAnalytics::evaluateCompletion(
        $connection,
        $userId,
        $sessionId
    );

    test(
        'Repeated evaluation preserves saved result',
        fn () => getPrediction(
            $connection,
            $sessionId
        ) === $evaluated
    );

    $summary = PredictiveAnalytics::getSummary(
        $userId
    );

    test(
        'Evaluated prediction count is correct',
        fn () => $summary['evaluated_predictions'] === 1
    );

    test(
        'Model MAE is correct',
        fn () => (float) $summary['model_mae_ms']
            === 4000.0
    );

    test(
        'Baseline MAE is correct',
        fn () => (float) $summary['baseline_mae_ms']
            === 5000.0
    );

    test(
        'Measured improvement is twenty percent',
        fn () => (float) $summary['improvement_percentage']
            === 20.0
    );

    test(
        'Lower-error model identified correctly',
        fn () => $summary['better_model']
            === 'predictive-model'
    );

    test(
        'Prediction history returns completed record',
        fn () => PredictiveAnalytics::getHistory(
            $userId
        )[0]['status'] === 'completed'
    );

    test(
        'Prediction history decodes source session JSON',
        fn () => PredictiveAnalytics::getHistory(
            $userId
        )[0]['source_sessions'] === [
            $third,
            $second,
            $first
        ]
    );

    test(
        'Other player cannot retrieve prediction history',
        fn () => PredictiveAnalytics::getHistory(
            $otherUserId
        ) === []
    );

    $abandonedId = createSession(
        $connection,
        $userId,
        $puzzleId,
        $board,
        $prediction['difficulty']
    );

    PredictiveAnalytics::savePrediction(
        $connection,
        $userId,
        $abandonedId,
        $prediction
    );

    query(
        $connection,
        "UPDATE game_sessions
         SET status = 'abandoned',
             ended_at = UTC_TIMESTAMP()
         WHERE id = ?",
        [$abandonedId]
    );

    PredictiveAnalytics::evaluateCompletion(
        $connection,
        $userId,
        $abandonedId
    );

    test(
        'Abandoned prediction remains unevaluated',
        fn () => getPrediction(
            $connection,
            $abandonedId
        )['evaluated_at'] === null
    );

    test(
        'Abandoned prediction count is correct',
        fn () => PredictiveAnalytics::getSummary(
            $userId
        )['abandoned_predictions'] === 1
    );

    test(
        'Abandoned prediction does not change MAE',
        fn () => (float) PredictiveAnalytics::getSummary(
            $userId
        )['model_mae_ms'] === 4000.0
    );

    test(
        'Abandoned prediction excluded from evaluated count',
        fn () => PredictiveAnalytics::getSummary(
            $userId
        )['evaluated_predictions'] === 1
    );

    query(
        $connection,
        "UPDATE users
         SET account_status = 'disabled'
         WHERE id = ?",
        [$otherUserId]
    );

    test(
        'Disabled account cannot retrieve analytics',
        function () use ($otherUserId) {

            try {

                PredictiveAnalytics::getSummary(
                    $otherUserId
                );

            } catch (InvalidArgumentException $error) {
                return true;
            }

            return false;
        }
    );

} catch (Throwable $error) {

    $total++;
    $failed++;

    echo "FAIL: Integration setup or execution - " .
        $error->getMessage() . "\n";

} finally {

    if ($connection->inTransaction()) {

        $connection->rollBack();

        echo "\nTemporary test records rolled back.\n";
    }
}

echo "\n========================================\n";
echo "Predictive Analytics Integration Summary\n";
echo "Passed: {$passed}\n";
echo "Failed: {$failed}\n";
echo "Total: {$total}\n";
echo "========================================\n";

exit($failed > 0 ? 1 : 0);