<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

final class Leaderboard
{
    private const BOARD_SIZES = [3, 4, 6, 8, 10];

    private const DIFFICULTIES = [
        'easy',
        'normal',
        'hard',
        'expert'
    ];

    private const RANKING_TYPES = [
        'score',
        'time',
        'moves'
    ];

    private const DEFAULT_LIMIT = 50;

    private const MAX_LIMIT = 100;

    /**
     * Validate the filters before using them in a query.
     */
    public static function validateFilters(
        array $filters = []
    ): array {

        $size = $filters['board_size'] ?? 4;

        $difficulty = $filters['difficulty'] ?? 'normal';

        $ranking = $filters['ranking'] ?? 'score';

        $limit = $filters['limit'] ?? self::DEFAULT_LIMIT;

        // Allow all board sizes or one supported size.
        if ($size !== 'all') {

            if (
                !is_int($size) &&
                !(
                    is_string($size) &&
                    preg_match('/^\d+$/D', $size)
                )
            ) {
                throw new InvalidArgumentException(
                    'Invalid board size.'
                );
            }

            $size = (int) $size;

            if (!in_array(
                $size,
                self::BOARD_SIZES,
                true
            )) {
                throw new InvalidArgumentException(
                    'Unsupported board size.'
                );
            }
        }

        // Only allow supported difficulty values.
        if (
            $difficulty !== 'all' &&
            !in_array(
                $difficulty,
                self::DIFFICULTIES,
                true
            )
        ) {
            throw new InvalidArgumentException(
                'Invalid difficulty.'
            );
        }

        // Ranking types are restricted to a fixed list.
        if (!in_array(
            $ranking,
            self::RANKING_TYPES,
            true
        )) {
            throw new InvalidArgumentException(
                'Invalid ranking type.'
            );
        }

        if (
            !is_int($limit) &&
            !(
                is_string($limit) &&
                preg_match('/^\d+$/D', $limit)
            )
        ) {
            throw new InvalidArgumentException(
                'Invalid leaderboard limit.'
            );
        }

        $limit = (int) $limit;

        if (
            $limit < 1 ||
            $limit > self::MAX_LIMIT
        ) {
            throw new InvalidArgumentException(
                'Leaderboard limit must be between 1 and 100.'
            );
        }

        return [
            'board_size' => $size,
            'difficulty' => $difficulty,
            'ranking' => $ranking,
            'limit' => $limit
        ];
    }

    /**
     * Return a safe SQL ordering expression.
     *
     * These expressions are defined by the application
     * rather than supplied directly by the user.
     */
    public static function getRankingOrder(
        string $ranking
    ): string {

        return match ($ranking) {

            'score' =>
                'score DESC,
                 elapsed_ms ASC,
                 moves ASC,
                 ended_at ASC,
                 session_id ASC',

            'time' =>
                'elapsed_ms ASC,
                 moves ASC,
                 score DESC,
                 ended_at ASC,
                 session_id ASC',

            'moves' =>
                'moves ASC,
                 elapsed_ms ASC,
                 score DESC,
                 ended_at ASC,
                 session_id ASC',

            default => throw new InvalidArgumentException(
                'Invalid ranking type.'
            )
        };
    }

    /**
     * Build the shared leaderboard query.
     *
     * First select eligible completed games, then
     * select each player's best qualifying attempt.
     */
    private static function buildRankingQuery(
        array $filters
    ): array {

        $conditions = [
            "gs.status = 'completed'",
            "u.account_status = 'active'",
            'gs.ended_at IS NOT NULL',
            'gs.elapsed_ms IS NOT NULL',
            'gs.elapsed_ms >= 0',
            'gs.moves IS NOT NULL',
            'gs.moves > 0',
            'gs.score IS NOT NULL'
        ];

        $parameters = [];

        if ($filters['board_size'] !== 'all') {

            $conditions[] = 'gs.board_size = :board_size';

            $parameters['board_size'] =
                $filters['board_size'];
        }

        if ($filters['difficulty'] !== 'all') {

            $conditions[] = 'gs.difficulty = :difficulty';

            $parameters['difficulty'] =
                $filters['difficulty'];
        }

        $where = implode(' AND ', $conditions);

        $order = self::getRankingOrder(
            $filters['ranking']
        );

        $sql = "
            WITH eligible_games AS (

                SELECT
                    gs.id AS session_id,
                    gs.user_id,
                    u.username,
                    p.display_name,
                    gs.board_size,
                    gs.theme,
                    gs.visual_mode,
                    gs.difficulty,
                    gs.elapsed_ms,
                    gs.moves,
                    gs.invalid_moves,
                    gs.hints_used,
                    gs.undos_used,
                    gs.score,
                    gs.ended_at

                FROM game_sessions gs

                INNER JOIN users u
                    ON u.id = gs.user_id

                INNER JOIN user_profiles p
                    ON p.user_id = gs.user_id

                WHERE {$where}

            ),

            player_attempts AS (

                SELECT
                    eligible_games.*,

                    ROW_NUMBER() OVER (
                        PARTITION BY user_id
                        ORDER BY {$order}
                    ) AS player_attempt_rank

                FROM eligible_games

            ),

            best_attempts AS (

                SELECT *

                FROM player_attempts

                WHERE player_attempt_rank = 1

            ),

            ranked_players AS (

                SELECT
                    best_attempts.*,

                    ROW_NUMBER() OVER (
                        ORDER BY {$order}
                    ) AS ranking_position

                FROM best_attempts

            )
        ";

        return [
            'sql' => $sql,
            'parameters' => $parameters
        ];
    }

    /**
     * Convert database values into consistent types.
     */
    private static function normalizeEntry(
        array $row
    ): array {

        return [
            'rank' => (int) $row['ranking_position'],

            'session_id' => (int) $row['session_id'],

            'user_id' => (int) $row['user_id'],

            'username' => $row['username'],

            'display_name' => $row['display_name'],

            'board_size' => (int) $row['board_size'],

            'theme' => $row['theme'],

            'visual_mode' => $row['visual_mode'],

            'difficulty' => $row['difficulty'],

            'elapsed_ms' => (int) $row['elapsed_ms'],

            'formatted_time' => self::formatTime(
                (int) $row['elapsed_ms']
            ),

            'moves' => (int) $row['moves'],

            'invalid_moves' =>
                (int) $row['invalid_moves'],

            'hints_used' => (int) $row['hints_used'],

            'undos_used' => (int) $row['undos_used'],

            'score' => (int) $row['score'],

            'completed_at' => $row['ended_at']
        ];
    }

    /**
     * Get the highest ranked players.
     */
    public static function getRankings(
        array $filters = []
    ): array {

        $filters = self::validateFilters($filters);

        $query = self::buildRankingQuery($filters);

        // The limit has already been validated as an integer.
        $limit = $filters['limit'];

        $sql = $query['sql'] . "

            SELECT *

            FROM ranked_players

            ORDER BY ranking_position ASC

            LIMIT {$limit}
        ";

        $statement = Database::query(
            $sql,
            $query['parameters']
        );

        $rows = $statement->fetchAll();

        return array_map(
            [self::class, 'normalizeEntry'],
            $rows
        );
    }

    /**
     * Get a player's position even when they are
     * outside the displayed leaderboard limit.
     */
    public static function getPlayerRank(
        int $userId,
        array $filters = []
    ): ?array {

        if ($userId < 1) {

            throw new InvalidArgumentException(
                'Invalid player identifier.'
            );
        }

        $filters = self::validateFilters($filters);

        $query = self::buildRankingQuery($filters);

        $parameters = $query['parameters'];

        $parameters['player_id'] = $userId;

        // Filter after ranking so the player's actual
        // position is preserved.
        $sql = $query['sql'] . "

            SELECT *

            FROM ranked_players

            WHERE user_id = :player_id
        ";

        $statement = Database::query(
            $sql,
            $parameters
        );

        $row = $statement->fetch();

        if ($row === false) {
            return null;
        }

        return self::normalizeEntry($row);
    }

    /**
     * Count eligible players and completed attempts.
     */
    public static function getSummary(
        array $filters = []
    ): array {

        $filters = self::validateFilters($filters);

        $query = self::buildRankingQuery($filters);

        $sql = $query['sql'] . "

            SELECT
                COUNT(*) AS completed_games,

                COUNT(DISTINCT user_id)
                    AS total_players,

                MAX(score) AS highest_score,

                MIN(elapsed_ms) AS fastest_time,

                MIN(moves) AS fewest_moves

            FROM eligible_games
        ";

        $statement = Database::query(
            $sql,
            $query['parameters']
        );

        $row = $statement->fetch();

        return [
            'completed_games' =>
                (int) $row['completed_games'],

            'total_players' =>
                (int) $row['total_players'],

            'highest_score' =>
                $row['highest_score'] === null
                    ? null
                    : (int) $row['highest_score'],

            'fastest_time' =>
                $row['fastest_time'] === null
                    ? null
                    : (int) $row['fastest_time'],

            'fewest_moves' =>
                $row['fewest_moves'] === null
                    ? null
                    : (int) $row['fewest_moves']
        ];
    }

    /**
     * Return everything needed by the leaderboard page.
     */
    public static function getLeaderboard(
        array $filters = [],
        ?int $userId = null
    ): array {

        $filters = self::validateFilters($filters);

        $rankings = self::getRankings($filters);

        $summary = self::getSummary($filters);

        $playerRank = null;

        if ($userId !== null) {

            $playerRank = self::getPlayerRank(
                $userId,
                $filters
            );
        }

        foreach ($rankings as &$entry) {

            $entry['is_current_player'] =
                $userId !== null &&
                $entry['user_id'] === $userId;
        }

        unset($entry);

        return [
            'filters' => $filters,

            'rankings' => $rankings,

            'summary' => $summary,

            'player_rank' => $playerRank
        ];
    }

    /**
     * Convert milliseconds to a readable duration.
     */
    public static function formatTime(
        ?int $milliseconds
    ): string {

        if ($milliseconds === null) {
            return '--:--';
        }

        if ($milliseconds < 0) {

            throw new InvalidArgumentException(
                'Elapsed time cannot be negative.'
            );
        }

        $totalSeconds = intdiv(
            $milliseconds,
            1000
        );

        $hours = intdiv(
            $totalSeconds,
            3600
        );

        $minutes = intdiv(
            $totalSeconds % 3600,
            60
        );

        $seconds = $totalSeconds % 60;

        if ($hours > 0) {

            return sprintf(
                '%02d:%02d:%02d',
                $hours,
                $minutes,
                $seconds
            );
        }

        return sprintf(
            '%02d:%02d',
            $minutes,
            $seconds
        );
    }
}