<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/leaderboard.php';

final class PlayerStatistics
{
    private const DIFFICULTIES = [
        'easy',
        'normal',
        'hard',
        'expert'
    ];

    private const BOARD_SIZES = [
        3, 4, 6, 8, 10
    ];

    private const DEFAULT_HISTORY_LIMIT = 10;

    private const MAX_HISTORY_LIMIT = 50;

    /**
     * Make sure the requested player exists
     * and has an active account.
     */
    private static function validatePlayer(
        int $userId
    ): void {

        if ($userId < 1) {

            throw new InvalidArgumentException(
                'Invalid player identifier.'
            );
        }

        $statement = Database::query(
            "SELECT id
             FROM users
             WHERE id = ?
             AND account_status = 'active'",
            [$userId]
        );

        if ($statement->fetch() === false) {

            throw new InvalidArgumentException(
                'Player account is unavailable.'
            );
        }
    }

    /**
     * Calculate a percentage without dividing by zero.
     */
    public static function calculatePercentage(
        int $numerator,
        int $denominator
    ): float {

        if (
            $numerator < 0 ||
            $denominator < 0 ||
            $numerator > $denominator
        ) {

            throw new InvalidArgumentException(
                'Invalid percentage values.'
            );
        }

        if ($denominator === 0) {

            return 0.0;
        }

        return round(
            ($numerator / $denominator) * 100,
            1
        );
    }

    /**
     * Convert nullable database values into integers.
     */
    private static function nullableInteger(
        mixed $value
    ): ?int {

        return $value === null
            ? null
            : (int) $value;
    }

    /**
     * Convert nullable average values.
     */
    private static function nullableAverage(
        mixed $value
    ): ?float {

        return $value === null
            ? null
            : round((float) $value, 1);
    }

    /**
     * Retrieve the player's overall gameplay statistics.
     *
     * Only completed and abandoned attempts count
     * toward finished gameplay statistics.
     */
    public static function getOverview(
        int $userId
    ): array {

        self::validatePlayer($userId);

        $statement = Database::query(
            "SELECT

                COUNT(*) AS games_played,

                COALESCE(SUM(
                    CASE
                        WHEN status = 'completed'
                        THEN 1 ELSE 0
                    END
                ), 0) AS games_completed,

                COALESCE(SUM(
                    CASE
                        WHEN status = 'abandoned'
                        THEN 1 ELSE 0
                    END
                ), 0) AS games_abandoned,

                MIN(
                    CASE
                        WHEN status = 'completed'
                        THEN elapsed_ms
                    END
                ) AS best_time,

                AVG(
                    CASE
                        WHEN status = 'completed'
                        THEN elapsed_ms
                    END
                ) AS average_time,

                MAX(
                    CASE
                        WHEN status = 'completed'
                        THEN score
                    END
                ) AS best_score,

                AVG(
                    CASE
                        WHEN status = 'completed'
                        THEN score
                    END
                ) AS average_score,

                MIN(
                    CASE
                        WHEN status = 'completed'
                        THEN moves
                    END
                ) AS fewest_moves,

                AVG(
                    CASE
                        WHEN status = 'completed'
                        THEN moves
                    END
                ) AS average_moves,

                COALESCE(SUM(moves), 0)
                    AS total_moves,

                COALESCE(SUM(invalid_moves), 0)
                    AS total_invalid_moves,

                COALESCE(SUM(hints_used), 0)
                    AS total_hints,

                COALESCE(SUM(undos_used), 0)
                    AS total_undos,

                COALESCE(SUM(magic_used), 0)
                    AS total_magic_used,

                COALESCE(SUM(elapsed_ms), 0)
                    AS total_play_time

             FROM game_sessions

             WHERE user_id = ?

             AND status IN (
                'completed',
                'abandoned'
             )",
            [$userId]
        );

        $row = $statement->fetch();

        $played = (int) $row['games_played'];

        $completed = (int) $row['games_completed'];

        $abandoned = (int) $row['games_abandoned'];

        $moves = (int) $row['total_moves'];

        $invalidMoves =
            (int) $row['total_invalid_moves'];

        $bestTime = self::nullableInteger(
            $row['best_time']
        );

        $averageTime = $row['average_time'] === null
            ? null
            : (int) round(
                (float) $row['average_time']
            );

        $totalPlayTime =
            (int) $row['total_play_time'];

        return [
            'games_played' => $played,

            'games_completed' => $completed,

            'games_abandoned' => $abandoned,

            'completion_rate' =>
                self::calculatePercentage(
                    $completed,
                    $played
                ),

            'best_time' => $bestTime,

            'formatted_best_time' =>
                Leaderboard::formatTime($bestTime),

            'average_time' => $averageTime,

            'formatted_average_time' =>
                Leaderboard::formatTime($averageTime),

            'best_score' =>
                self::nullableInteger(
                    $row['best_score']
                ),

            'average_score' =>
                self::nullableAverage(
                    $row['average_score']
                ),

            'fewest_moves' =>
                self::nullableInteger(
                    $row['fewest_moves']
                ),

            'average_moves' =>
                self::nullableAverage(
                    $row['average_moves']
                ),

            'total_moves' => $moves,

            'total_invalid_moves' => $invalidMoves,

            'move_accuracy' =>
                self::calculatePercentage(
                    $moves,
                    $moves + $invalidMoves
                ),

            'total_hints' =>
                (int) $row['total_hints'],

            'total_undos' =>
                (int) $row['total_undos'],

            'total_magic_used' =>
                (int) $row['total_magic_used'],

            'total_play_time' => $totalPlayTime,

            'formatted_total_play_time' =>
                Leaderboard::formatTime(
                    $totalPlayTime
                )
        ];
    }

    /**
     * Create an empty performance category.
     *
     * This allows categories without gameplay history
     * to appear in the player profile.
     */
    private static function emptyCategory(): array
    {
        return [
            'games_played' => 0,
            'games_completed' => 0,
            'games_abandoned' => 0,
            'completion_rate' => 0.0,
            'best_time' => null,
            'formatted_best_time' => '--:--',
            'average_time' => null,
            'formatted_average_time' => '--:--',
            'best_score' => null,
            'average_score' => null,
            'fewest_moves' => null,
            'average_moves' => null
        ];
    }

    /**
     * Normalize a grouped performance record.
     */
    private static function normalizeCategory(
        array $row
    ): array {

        $played = (int) $row['games_played'];

        $completed = (int) $row['games_completed'];

        $bestTime = self::nullableInteger(
            $row['best_time']
        );

        $averageTime = $row['average_time'] === null
            ? null
            : (int) round(
                (float) $row['average_time']
            );

        return [
            'games_played' => $played,

            'games_completed' => $completed,

            'games_abandoned' =>
                (int) $row['games_abandoned'],

            'completion_rate' =>
                self::calculatePercentage(
                    $completed,
                    $played
                ),

            'best_time' => $bestTime,

            'formatted_best_time' =>
                Leaderboard::formatTime($bestTime),

            'average_time' => $averageTime,

            'formatted_average_time' =>
                Leaderboard::formatTime($averageTime),

            'best_score' =>
                self::nullableInteger(
                    $row['best_score']
                ),

            'average_score' =>
                self::nullableAverage(
                    $row['average_score']
                ),

            'fewest_moves' =>
                self::nullableInteger(
                    $row['fewest_moves']
                ),

            'average_moves' =>
                self::nullableAverage(
                    $row['average_moves']
                )
        ];
    }

    /**
     * Retrieve statistics grouped by difficulty
     * or board size.
     */
    private static function getGroupedStatistics(
        int $userId,
        string $group
    ): array {

        self::validatePlayer($userId);

        // Only application-defined column names
        // can be included in the SQL statement.
        if (!in_array(
            $group,
            ['difficulty', 'board_size'],
            true
        )) {

            throw new InvalidArgumentException(
                'Invalid statistics category.'
            );
        }

        $statement = Database::query(
            "SELECT

                {$group} AS category,

                COUNT(*) AS games_played,

                SUM(
                    CASE
                        WHEN status = 'completed'
                        THEN 1 ELSE 0
                    END
                ) AS games_completed,

                SUM(
                    CASE
                        WHEN status = 'abandoned'
                        THEN 1 ELSE 0
                    END
                ) AS games_abandoned,

                MIN(
                    CASE
                        WHEN status = 'completed'
                        THEN elapsed_ms
                    END
                ) AS best_time,

                AVG(
                    CASE
                        WHEN status = 'completed'
                        THEN elapsed_ms
                    END
                ) AS average_time,

                MAX(
                    CASE
                        WHEN status = 'completed'
                        THEN score
                    END
                ) AS best_score,

                AVG(
                    CASE
                        WHEN status = 'completed'
                        THEN score
                    END
                ) AS average_score,

                MIN(
                    CASE
                        WHEN status = 'completed'
                        THEN moves
                    END
                ) AS fewest_moves,

                AVG(
                    CASE
                        WHEN status = 'completed'
                        THEN moves
                    END
                ) AS average_moves

             FROM game_sessions

             WHERE user_id = ?

             AND status IN (
                'completed',
                'abandoned'
             )

             GROUP BY {$group}",
            [$userId]
        );

        return $statement->fetchAll();
    }

    /**
     * Return performance across all four
     * difficulty classifications.
     */
    public static function getDifficultyBreakdown(
        int $userId
    ): array {

        $rows = self::getGroupedStatistics(
            $userId,
            'difficulty'
        );

        $breakdown = [];

        foreach (self::DIFFICULTIES as $difficulty) {

            $breakdown[$difficulty] =
                self::emptyCategory();
        }

        foreach ($rows as $row) {

            $difficulty = $row['category'];

            if (array_key_exists(
                $difficulty,
                $breakdown
            )) {

                $breakdown[$difficulty] =
                    self::normalizeCategory($row);
            }
        }

        return $breakdown;
    }

    /**
     * Return performance across all five
     * supported board sizes.
     */
    public static function getBoardSizeBreakdown(
        int $userId
    ): array {

        $rows = self::getGroupedStatistics(
            $userId,
            'board_size'
        );

        $breakdown = [];

        foreach (self::BOARD_SIZES as $size) {

            $breakdown[$size] =
                self::emptyCategory();
        }

        foreach ($rows as $row) {

            $size = (int) $row['category'];

            if (array_key_exists(
                $size,
                $breakdown
            )) {

                $breakdown[$size] =
                    self::normalizeCategory($row);
            }
        }

        return $breakdown;
    }

    /**
     * Validate the number of recent games requested.
     */
    public static function validateHistoryLimit(
        mixed $limit
    ): int {

        if (
            !is_int($limit) &&
            !(
                is_string($limit) &&
                preg_match('/^\d+$/D', $limit)
            )
        ) {

            throw new InvalidArgumentException(
                'Invalid history limit.'
            );
        }

        $limit = (int) $limit;

        if (
            $limit < 1 ||
            $limit > self::MAX_HISTORY_LIMIT
        ) {

            throw new InvalidArgumentException(
                'History limit must be between 1 and 50.'
            );
        }

        return $limit;
    }

    /**
     * Retrieve the player's most recent
     * completed puzzles.
     */
    public static function getRecentGames(
        int $userId,
        mixed $limit = self::DEFAULT_HISTORY_LIMIT
    ): array {

        self::validatePlayer($userId);

        $limit = self::validateHistoryLimit(
            $limit
        );

        $statement = Database::query(
            "SELECT

                id,
                board_size,
                theme,
                visual_mode,
                difficulty,
                elapsed_ms,
                moves,
                invalid_moves,
                hints_used,
                undos_used,
                magic_used,
                score,
                difficulty_reason,
                started_at,
                ended_at

             FROM game_sessions

             WHERE user_id = ?

             AND status = 'completed'

             ORDER BY ended_at DESC, id DESC

             LIMIT {$limit}",
            [$userId]
        );

        $games = [];

        foreach ($statement->fetchAll() as $row) {

            $elapsed = self::nullableInteger(
                $row['elapsed_ms']
            );

            $moves = (int) $row['moves'];

            $invalidMoves =
                (int) $row['invalid_moves'];

            $games[] = [
                'id' => (int) $row['id'],

                'board_size' =>
                    (int) $row['board_size'],

                'theme' => $row['theme'],

                'visual_mode' => $row['visual_mode'],

                'difficulty' => $row['difficulty'],

                'elapsed_ms' => $elapsed,

                'formatted_time' =>
                    Leaderboard::formatTime($elapsed),

                'moves' => $moves,

                'invalid_moves' => $invalidMoves,

                'move_accuracy' =>
                    self::calculatePercentage(
                        $moves,
                        $moves + $invalidMoves
                    ),

                'hints_used' =>
                    (int) $row['hints_used'],

                'undos_used' =>
                    (int) $row['undos_used'],

                'magic_used' =>
                    (int) $row['magic_used'],

                'score' =>
                    self::nullableInteger(
                        $row['score']
                    ),

                'difficulty_reason' =>
                    $row['difficulty_reason'],

                'started_at' => $row['started_at'],

                'completed_at' => $row['ended_at']
            ];
        }

        return $games;
    }

    /**
     * Retrieve the player's complete performance
     * report for the profile page.
     */
    public static function getReport(
        int $userId,
        mixed $historyLimit =
            self::DEFAULT_HISTORY_LIMIT
    ): array {

        $historyLimit = self::validateHistoryLimit(
            $historyLimit
        );

        return [
            'overview' =>
                self::getOverview($userId),

            'difficulty_breakdown' =>
                self::getDifficultyBreakdown(
                    $userId
                ),

            'board_size_breakdown' =>
                self::getBoardSizeBreakdown(
                    $userId
                ),

            'recent_games' =>
                self::getRecentGames(
                    $userId,
                    $historyLimit
                )
        ];
    }
}