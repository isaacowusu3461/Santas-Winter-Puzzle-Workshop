<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/adaptive-difficulty.php';

// Predict future puzzle performance using recent completed games.
final class PredictiveAnalytics
{
    public const MODEL_VERSION = 'weighted-performance-v1';

    public const REQUIRED_GAMES = 3;

    private const WEIGHTS = [0.50, 0.30, 0.20];

    private const BOARD_SIZES = [3, 4, 6, 8, 10];

    private static function query(
        PDO $connection,
        string $sql,
        array $parameters = []
    ): PDOStatement {
        $statement = $connection->prepare($sql);

        $statement->execute($parameters);

        return $statement;
    }

    // Make sure the player has an active account.
    private static function validatePlayer(
        PDO $connection,
        int $userId
    ): void {
        if ($userId < 1) {
            throw new InvalidArgumentException(
                'Invalid player identifier.'
            );
        }

        $player = self::query(
            $connection,
            "SELECT id
             FROM users
             WHERE id = ?
             AND account_status = 'active'",
            [$userId]
        )->fetch();

        if (!$player) {
            throw new InvalidArgumentException(
                'Player account is unavailable.'
            );
        }
    }

    private static function validateBoardSize(
        int $size
    ): void {
        if (!in_array($size, self::BOARD_SIZES, true)) {
            throw new InvalidArgumentException(
                'Invalid board size.'
            );
        }
    }

    // Validate and normalize historical gameplay records.
    public static function prepareGames(
        array $games
    ): array {
        $validGames = [];

        $seen = [];

        foreach ($games as $game) {

            if (
                !is_array($game) ||
                ($game['status'] ?? 'completed') !== 'completed' ||
                ($game['challenge_id'] ?? null) !== null
            ) {
                continue;
            }

            $fields = [
                'id',
                'board_size',
                'elapsed_ms',
                'moves',
                'invalid_moves',
                'hints_used',
                'undos_used'
            ];

            $valid = true;

            foreach ($fields as $field) {

                if (
                    !isset($game[$field]) ||
                    !is_int($game[$field]) ||
                    $game[$field] < 0
                ) {
                    $valid = false;
                    break;
                }
            }

            if (
                !$valid ||
                $game['id'] < 1 ||
                $game['moves'] < 1 ||
                !in_array(
                    $game['board_size'],
                    self::BOARD_SIZES,
                    true
                )
            ) {
                continue;
            }

            if (isset($seen[$game['id']])) {
                continue;
            }

            $seen[$game['id']] = true;

            $validGames[] = $game;

            if (count($validGames) === self::REQUIRED_GAMES) {
                break;
            }
        }

        return $validGames;
    }

    // Adjust historical completion time for the next board size.
    public static function normalizeTime(
        int $elapsedMs,
        int $previousSize,
        int $nextSize
    ): int {
        self::validateBoardSize($previousSize);
        self::validateBoardSize($nextSize);

        if ($elapsedMs < 0) {
            throw new InvalidArgumentException(
                'Invalid completion time.'
            );
        }

        $previousTiles = $previousSize * $previousSize;

        $nextTiles = $nextSize * $nextSize;

        return (int) round(
            $elapsedMs * ($nextTiles / $previousTiles)
        );
    }

    // Calculate a recency-weighted average.
    public static function weightedAverage(
        array $values
    ): float {
        if (
            !array_is_list($values) ||
            count($values) !== self::REQUIRED_GAMES
        ) {
            throw new InvalidArgumentException(
                'Three historical values are required.'
            );
        }

        $total = 0.0;

        foreach ($values as $index => $value) {

            if (
                (!is_int($value) && !is_float($value)) ||
                !is_finite((float) $value) ||
                $value < 0
            ) {
                throw new InvalidArgumentException(
                    'Invalid historical value.'
                );
            }

            $total += $value * self::WEIGHTS[$index];
        }

        return $total;
    }

    // Calculate the historical-average baseline.
    public static function baselineAverage(
        array $values
    ): float {
        if (
            !array_is_list($values) ||
            count($values) !== self::REQUIRED_GAMES
        ) {
            throw new InvalidArgumentException(
                'Three historical values are required.'
            );
        }

        foreach ($values as $value) {

            if (
                (!is_int($value) && !is_float($value)) ||
                !is_finite((float) $value) ||
                $value < 0
            ) {
                throw new InvalidArgumentException(
                    'Invalid historical value.'
                );
            }
        }

        return array_sum($values) / count($values);
    }

    // Generate predictions without using future gameplay results.
    public static function predict(
        array $games,
        int $nextBoardSize
    ): array {
        self::validateBoardSize($nextBoardSize);

        $games = self::prepareGames($games);

        $sourceSessions = array_column($games, 'id');

        $baseline = AdaptiveDifficulty::evaluate(
            $games,
            $nextBoardSize
        );

        if (count($games) < self::REQUIRED_GAMES) {

            return array_merge(
                $baseline,
                [
                    'model_version' => self::MODEL_VERSION,
                    'personalized' => false,
                    'predicted_difficulty' => 'normal',
                    'baseline_difficulty' => 'normal',
                    'predicted_time_ms' => null,
                    'baseline_time_ms' => null,
                    'baseline_performance_score' => null,
                    'source_sessions' => $sourceSessions
                ]
            );
        }

        $scores = [];

        $times = [];

        foreach ($games as $game) {

            $metrics = AdaptiveDifficulty::scoreGame(
                $game
            );

            $scores[] = $metrics['performance_score'];

            $times[] = self::normalizeTime(
                $game['elapsed_ms'],
                $game['board_size'],
                $nextBoardSize
            );
        }

        $weightedScore = round(
            self::weightedAverage($scores),
            2
        );

        $baselineScore = round(
            self::baselineAverage($scores),
            2
        );

        $difficulty = AdaptiveDifficulty::difficultyForScore(
            $weightedScore
        );

        $baselineDifficulty =
            AdaptiveDifficulty::difficultyForScore(
                $baselineScore
            );

        $predictedTime = (int) round(
            self::weightedAverage($times)
        );

        $baselineTime = (int) round(
            self::baselineAverage($times)
        );

        $reason = sprintf(
            'Predicted %s difficulty using the last three completed ' .
            'puzzles. Weighted performance: %.2f/100. ' .
            'Baseline performance: %.2f/100 (%s). ' .
            'Estimated completion time: %.1f seconds.',
            $difficulty,
            $weightedScore,
            $baselineScore,
            $baselineDifficulty,
            $predictedTime / 1000
        );

        return array_merge(
            AdaptiveDifficulty::getSettings(
                $difficulty,
                $nextBoardSize
            ),
            [
                'model_version' => self::MODEL_VERSION,
                'personalized' => true,
                'performance_score' => $weightedScore,
                'baseline_performance_score' => $baselineScore,
                'games_analyzed' => count($games),
                'source_sessions' => $sourceSessions,
                'predicted_difficulty' => $difficulty,
                'baseline_difficulty' => $baselineDifficulty,
                'predicted_time_ms' => $predictedTime,
                'baseline_time_ms' => $baselineTime,
                'reason' => $reason
            ]
        );
    }

    // Retrieve only completed individual gameplay sessions.
    public static function getSourceGames(
        PDO $connection,
        int $userId
    ): array {
        self::validatePlayer($connection, $userId);

        $rows = self::query(
            $connection,
            "SELECT
                id,
                board_size,
                elapsed_ms,
                moves,
                invalid_moves,
                hints_used,
                undos_used,
                status,
                challenge_id
             FROM game_sessions
             WHERE user_id = ?
             AND status = 'completed'
             AND challenge_id IS NULL
             AND moves > 0
             AND elapsed_ms IS NOT NULL
             ORDER BY ended_at DESC, id DESC
             LIMIT 3",
            [$userId]
        )->fetchAll();

        foreach ($rows as &$row) {

            foreach ([
                'id',
                'board_size',
                'elapsed_ms',
                'moves',
                'invalid_moves',
                'hints_used',
                'undos_used'
            ] as $field) {

                if ($row[$field] !== null) {
                    $row[$field] = (int) $row[$field];
                }
            }
        }

        unset($row);

        return self::prepareGames($rows);
    }

    // Store the prediction before the gameplay response is returned.
    public static function savePrediction(
        PDO $connection,
        int $userId,
        int $sessionId,
        array $prediction
    ): void {
        if (!$connection->inTransaction()) {
            throw new LogicException(
                'Prediction storage requires a transaction.'
            );
        }

        self::validatePlayer($connection, $userId);

        $session = self::query(
            $connection,
            "SELECT id, difficulty, status, challenge_id
             FROM game_sessions
             WHERE id = ?
             AND user_id = ?
             FOR UPDATE",
            [$sessionId, $userId]
        )->fetch();

        if (
            !$session ||
            $session['status'] !== 'playing' ||
            $session['challenge_id'] !== null
        ) {
            throw new DomainException(
                'Session is unavailable for prediction.'
            );
        }

        if (
            $session['difficulty'] !==
            $prediction['predicted_difficulty']
        ) {
            throw new DomainException(
                'Prediction difficulty does not match the session.'
            );
        }

        // Existing predictions must not be replaced during retries.
        $existing = self::query(
            $connection,
            "SELECT id
             FROM difficulty_predictions
             WHERE session_id = ?
             AND user_id = ?",
            [$sessionId, $userId]
        )->fetch();

        if ($existing) {
            return;
        }

        self::query(
            $connection,
            "INSERT INTO difficulty_predictions (
                user_id,
                session_id,
                source_sessions,
                model_version,
                predicted_difficulty,
                baseline_difficulty,
                predicted_time_ms,
                baseline_time_ms,
                prediction_reason
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $userId,
                $sessionId,
                json_encode(
                    $prediction['source_sessions'],
                    JSON_THROW_ON_ERROR
                ),
                self::MODEL_VERSION,
                $prediction['predicted_difficulty'],
                $prediction['baseline_difficulty'],
                $prediction['predicted_time_ms'],
                $prediction['baseline_time_ms'],
                $prediction['reason']
            ]
        );
    }

    // Measure the absolute difference between predicted and actual time.
    public static function absoluteError(
        int $predicted,
        int $actual
    ): int {
        if ($predicted < 0 || $actual < 0) {
            throw new InvalidArgumentException(
                'Completion times cannot be negative.'
            );
        }

        return abs($predicted - $actual);
    }

    // Evaluate a prediction only after successful completion.
    public static function evaluateCompletion(
        PDO $connection,
        int $userId,
        int $sessionId
    ): void {
        if (!$connection->inTransaction()) {
            throw new LogicException(
                'Prediction evaluation requires a transaction.'
            );
        }

        $session = self::query(
            $connection,
            "SELECT status, elapsed_ms, challenge_id
             FROM game_sessions
             WHERE id = ?
             AND user_id = ?
             FOR UPDATE",
            [$sessionId, $userId]
        )->fetch();

        if (
            !$session ||
            $session['status'] !== 'completed' ||
            $session['challenge_id'] !== null
        ) {
            return;
        }

        $prediction = self::query(
            $connection,
            "SELECT *
             FROM difficulty_predictions
             WHERE session_id = ?
             AND user_id = ?
             AND evaluated_at IS NULL
             FOR UPDATE",
            [$sessionId, $userId]
        )->fetch();

        if (!$prediction) {
            return;
        }

        $actual = (int) $session['elapsed_ms'];

        $modelError = $prediction['predicted_time_ms'] === null
            ? null
            : self::absoluteError(
                (int) $prediction['predicted_time_ms'],
                $actual
            );

        $baselineError = $prediction['baseline_time_ms'] === null
            ? null
            : self::absoluteError(
                (int) $prediction['baseline_time_ms'],
                $actual
            );

        self::query(
            $connection,
            "UPDATE difficulty_predictions
             SET actual_time_ms = ?,
                 prediction_error_ms = ?,
                 baseline_error_ms = ?,
                 evaluated_at = UTC_TIMESTAMP()
             WHERE id = ?
             AND evaluated_at IS NULL",
            [
                $actual,
                $modelError,
                $baselineError,
                $prediction['id']
            ]
        );
    }

    // Calculate mean absolute error from evaluated predictions.
    public static function calculateMAE(
        array $errors
    ): ?float {
        if (empty($errors)) {
            return null;
        }

        foreach ($errors as $error) {

            if (
                (!is_int($error) && !is_float($error)) ||
                !is_finite((float) $error) ||
                $error < 0
            ) {
                throw new InvalidArgumentException(
                    'Invalid prediction error.'
                );
            }
        }

        return round(
            array_sum($errors) / count($errors),
            2
        );
    }

    // Positive improvement means the predictive model has lower MAE.
    public static function calculateImprovement(
        ?float $modelMAE,
        ?float $baselineMAE
    ): ?float {
        if (
            $modelMAE === null ||
            $baselineMAE === null ||
            $baselineMAE <= 0
        ) {
            return null;
        }

        if ($modelMAE < 0) {
            throw new InvalidArgumentException(
                'Invalid mean absolute error.'
            );
        }

        return round(
            (($baselineMAE - $modelMAE) / $baselineMAE) * 100,
            2
        );
    }

    // Retrieve measured results using the same evaluation sample.
    public static function getSummary(
        int $userId
    ): array {
        $connection = Database::connect();

        self::validatePlayer($connection, $userId);

        $row = self::query(
            $connection,
            "SELECT
                COUNT(*) AS total_predictions,

                COALESCE(SUM(
                    CASE WHEN p.evaluated_at IS NOT NULL
                    AND g.status = 'completed'
                    THEN 1 ELSE 0 END
                ), 0) AS completed_predictions,

                COALESCE(SUM(
                    CASE WHEN g.status = 'playing'
                    THEN 1 ELSE 0 END
                ), 0) AS pending_predictions,

                COALESCE(SUM(
                    CASE WHEN g.status = 'abandoned'
                    THEN 1 ELSE 0 END
                ), 0) AS abandoned_predictions,

                COUNT(
                    CASE WHEN g.status = 'completed'
                    AND p.evaluated_at IS NOT NULL
                    AND p.prediction_error_ms IS NOT NULL
                    AND p.baseline_error_ms IS NOT NULL
                    THEN 1 END
                ) AS evaluated_predictions,

                AVG(
                    CASE WHEN g.status = 'completed'
                    AND p.evaluated_at IS NOT NULL
                    AND p.prediction_error_ms IS NOT NULL
                    AND p.baseline_error_ms IS NOT NULL
                    THEN p.prediction_error_ms END
                ) AS model_mae,

                AVG(
                    CASE WHEN g.status = 'completed'
                    AND p.evaluated_at IS NOT NULL
                    AND p.prediction_error_ms IS NOT NULL
                    AND p.baseline_error_ms IS NOT NULL
                    THEN p.baseline_error_ms END
                ) AS baseline_mae

             FROM difficulty_predictions p

             INNER JOIN game_sessions g
                 ON g.id = p.session_id
                 AND g.user_id = p.user_id

             WHERE p.user_id = ?
             AND p.model_version = ?",
            [$userId, self::MODEL_VERSION]
        )->fetch();

        $modelMAE = $row['model_mae'] === null
            ? null
            : round((float) $row['model_mae'], 2);

        $baselineMAE = $row['baseline_mae'] === null
            ? null
            : round((float) $row['baseline_mae'], 2);

        $winner = 'insufficient-data';

        if ($modelMAE !== null && $baselineMAE !== null) {

            if ($modelMAE < $baselineMAE) {
                $winner = 'predictive-model';
            } elseif ($modelMAE > $baselineMAE) {
                $winner = 'baseline';
            } else {
                $winner = 'tie';
            }
        }

        return [
            'model_version' => self::MODEL_VERSION,
            'total_predictions' =>
                (int) $row['total_predictions'],
            'completed_predictions' =>
                (int) $row['completed_predictions'],
            'pending_predictions' =>
                (int) $row['pending_predictions'],
            'abandoned_predictions' =>
                (int) $row['abandoned_predictions'],
            'evaluated_predictions' =>
                (int) $row['evaluated_predictions'],
            'model_mae_ms' => $modelMAE,
            'baseline_mae_ms' => $baselineMAE,
            'improvement_percentage' =>
                self::calculateImprovement(
                    $modelMAE,
                    $baselineMAE
                ),
            'better_model' => $winner
        ];
    }

    // Retrieve the player's recent prediction history.
    public static function getHistory(
        int $userId,
        int $limit = 20
    ): array {
        if ($limit < 1 || $limit > 50) {
            throw new InvalidArgumentException(
                'History limit must be between 1 and 50.'
            );
        }

        $connection = Database::connect();

        self::validatePlayer($connection, $userId);

        $rows = self::query(
            $connection,
            "SELECT
                p.id,
                p.session_id,
                p.source_sessions,
                p.model_version,
                p.predicted_difficulty,
                p.baseline_difficulty,
                p.predicted_time_ms,
                p.baseline_time_ms,
                p.actual_time_ms,
                p.prediction_error_ms,
                p.baseline_error_ms,
                p.prediction_reason,
                p.created_at,
                p.evaluated_at,
                g.board_size,
                g.status
             FROM difficulty_predictions p
             INNER JOIN game_sessions g
                 ON g.id = p.session_id
                 AND g.user_id = p.user_id
             WHERE p.user_id = ?
             AND p.model_version = ?
             ORDER BY p.id DESC
             LIMIT {$limit}",
            [$userId, self::MODEL_VERSION]
        )->fetchAll();

        foreach ($rows as &$row) {

            $row['source_sessions'] = json_decode(
                $row['source_sessions'],
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            foreach ([
                'id',
                'session_id',
                'board_size',
                'predicted_time_ms',
                'baseline_time_ms',
                'actual_time_ms',
                'prediction_error_ms',
                'baseline_error_ms'
            ] as $field) {

                $row[$field] = $row[$field] === null
                    ? null
                    : (int) $row[$field];
            }
        }

        unset($row);

        return $rows;
    }

    // Preview the next prediction without creating a database record.
    public static function preview(
        int $userId,
        int $boardSize
    ): array {
        return self::predict(
            self::getSourceGames(
                Database::connect(),
                $userId
            ),
            $boardSize
        );
    }
}