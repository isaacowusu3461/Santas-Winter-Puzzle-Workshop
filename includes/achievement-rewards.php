<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/achievements.php';

// Manage persistent achievement rewards and player progression.
final class AchievementRewards
{
    // Execute a prepared statement using the current transaction.
    private static function query(
        PDO $connection,
        string $sql,
        array $parameters = []
    ): PDOStatement {
        $statement = $connection->prepare($sql);

        $statement->execute($parameters);

        return $statement;
    }

    // Lock the account before distributing rewards.
    private static function lockPlayer(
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
            'SELECT id
             FROM users
             WHERE id = ?
             AND account_status = ?
             FOR UPDATE',
            [$userId, 'active']
        )->fetch();

        if ($player === false) {
            throw new RuntimeException(
                'Player account is unavailable.'
            );
        }
    }

    // Retrieve and lock the player's current reward balances.
    private static function lockProfile(
        PDO $connection,
        int $userId
    ): array {
        $profile = self::query(
            $connection,
            'SELECT
                gifts_balance,
                experience_points,
                player_level,
                magic_balance
             FROM user_profiles
             WHERE user_id = ?
             FOR UPDATE',
            [$userId]
        )->fetch();

        if ($profile === false) {
            throw new RuntimeException(
                'Player profile is unavailable.'
            );
        }

        foreach ($profile as $field => $value) {

            if ($value === null || (int) $value < 0) {
                throw new RuntimeException(
                    'Invalid player reward balance.'
                );
            }

            $profile[$field] = (int) $value;
        }

        return $profile;
    }

    // Retrieve completed games belonging to the current player.
    private static function getCompletedGames(
        PDO $connection,
        int $userId
    ): array {
        $games = self::query(
            $connection,
            "SELECT
                id,
                status,
                board_size,
                theme,
                elapsed_ms,
                moves,
                hints_used,
                undos_used,
                magic_used
             FROM game_sessions
             WHERE user_id = ?
             AND status = 'completed'
             AND ended_at IS NOT NULL
             ORDER BY ended_at ASC, id ASC",
            [$userId]
        )->fetchAll();

        $numericFields = [
            'id',
            'board_size',
            'elapsed_ms',
            'moves',
            'hints_used',
            'undos_used',
            'magic_used'
        ];

        foreach ($games as &$game) {

            foreach ($numericFields as $field) {

                // Preserve missing values so invalid games are rejected.
                if ($game[$field] !== null) {
                    $game[$field] = (int) $game[$field];
                }
            }
        }

        unset($game);

        return $games;
    }

    // Retrieve achievements already unlocked by the player.
    private static function getUnlockedCodes(
        PDO $connection,
        int $userId
    ): array {
        $records = self::query(
            $connection,
            'SELECT a.achievement_code
             FROM user_achievements ua
             INNER JOIN achievements a
                ON a.id = ua.achievement_id
             WHERE ua.user_id = ?',
            [$userId]
        )->fetchAll();

        return array_column(
            $records,
            'achievement_code'
        );
    }

    // Retrieve trusted reward definitions from the database.
    private static function getDefinitions(
        PDO $connection,
        array $codes
    ): array {
        if (empty($codes)) {
            return [];
        }

        $placeholders = implode(
            ', ',
            array_fill(0, count($codes), '?')
        );

        $definitions = self::query(
            $connection,
            "SELECT
                id,
                achievement_code,
                title,
                description,
                gift_reward,
                xp_reward
             FROM achievements
             WHERE achievement_code IN ($placeholders)
             ORDER BY id ASC",
            $codes
        )->fetchAll();

        if (count($definitions) !== count($codes)) {
            throw new RuntimeException(
                'An achievement definition is missing.'
            );
        }

        foreach ($definitions as &$definition) {

            foreach (
                ['id', 'gift_reward', 'xp_reward']
                as $field
            ) {
                if ($definition[$field] === null) {
                    throw new RuntimeException(
                        'Invalid achievement definition.'
                    );
                }

                $definition[$field] =
                    (int) $definition[$field];
            }
        }

        unset($definition);

        return $definitions;
    }

    // Confirm that the reward source belongs to the player.
    private static function validateSession(
        PDO $connection,
        int $userId,
        ?int $sessionId
    ): void {
        // Historical achievements do not require a new session.
        if ($sessionId === null) {
            return;
        }

        if ($sessionId < 1) {
            throw new InvalidArgumentException(
                'Invalid game session identifier.'
            );
        }

        $session = self::query(
            $connection,
            "SELECT id
             FROM game_sessions
             WHERE id = ?
             AND user_id = ?
             AND status = 'completed'
             AND ended_at IS NOT NULL
             FOR UPDATE",
            [$sessionId, $userId]
        )->fetch();

        if ($session === false) {
            throw new RuntimeException(
                'Completed game session is unavailable.'
            );
        }
    }

    // Find the historical session that first satisfied an achievement.
    private static function findQualifyingSession(
        array $games,
        string $code
    ): ?int {
        $completed = 0;
        $themes = [];

        foreach ($games as $game) {

            if (!Achievements::isValidCompletedGame($game)) {
                continue;
            }

            $completed++;

            $themes[$game['theme']] = true;

            $qualified = match ($code) {

                'first_puzzle' =>
                    $completed >= 1,

                'three_puzzles' =>
                    $completed >= 3,

                'ten_puzzles' =>
                    $completed >= 10,

                'speed_solver' =>
                    $game['elapsed_ms'] <
                    Achievements::SPEED_LIMIT_MS,

                'no_assistance' =>
                    $game['hints_used'] === 0 &&
                    $game['undos_used'] === 0 &&
                    $game['magic_used'] === 0,

                'large_board' =>
                    $game['board_size'] >= 8,

                'all_themes' =>
                    count($themes) ===
                    count(Achievements::THEMES),

                default => false
            };

            if ($qualified) {
                return (int) $game['id'];
            }
        }

        return null;
    }

    // Distribute rewards using a transaction owned by the caller.
    public static function awardWithinTransaction(
        PDO $connection,
        int $userId,
        ?int $sessionId = null
    ): array {
        if (!$connection->inTransaction()) {
            throw new LogicException(
                'Achievement rewards require an active transaction.'
            );
        }

        // Serialize reward changes for the same player.
        self::lockPlayer(
            $connection,
            $userId
        );

        self::validateSession(
            $connection,
            $userId,
            $sessionId
        );

        $profile = self::lockProfile(
            $connection,
            $userId
        );

        $games = self::getCompletedGames(
            $connection,
            $userId
        );

        $evaluation = Achievements::evaluate(
            $games
        );

        $unlockedCodes = self::getUnlockedCodes(
            $connection,
            $userId
        );

        $newCodes = Achievements::getNewAchievementCodes(
            $evaluation['eligible_codes'],
            $unlockedCodes
        );

        $definitions = self::getDefinitions(
            $connection,
            $newCodes
        );

        $rewards = Achievements::calculateRewards(
            $definitions
        );

        $newGiftBalance =
            $profile['gifts_balance'] +
            $rewards['gifts'];

        $newExperience =
            $profile['experience_points'] +
            $rewards['experience_points'];

        // Protect the unsigned integer columns from overflow.
        if (
            $newGiftBalance > 4294967295 ||
            $newExperience > 4294967295
        ) {
            throw new OverflowException(
                'Player reward balance exceeds its limit.'
            );
        }

        $newLevel = Achievements::calculateLevel(
            $newExperience
        );

        $newAchievements = [];

        foreach ($definitions as $definition) {

            $code = $definition['achievement_code'];

            $qualifyingSession =
                self::findQualifyingSession(
                    $games,
                    $code
                );

            if ($qualifyingSession === null) {
                throw new RuntimeException(
                    'Achievement qualification is unavailable.'
                );
            }

            // The composite primary key prevents duplicate unlocks.
            self::query(
                $connection,
                'INSERT INTO user_achievements (
                    user_id,
                    achievement_id,
                    session_id
                 ) VALUES (?, ?, ?)',
                [
                    $userId,
                    $definition['id'],
                    $qualifyingSession
                ]
            );

            // Only create a gift transaction for a positive reward.
            if ($definition['gift_reward'] > 0) {

                $transactionKey =
                    Achievements::getTransactionKey(
                        $userId,
                        $code
                    );

                self::query(
                    $connection,
                    'INSERT INTO gift_transactions (
                        user_id,
                        session_id,
                        amount,
                        reason,
                        transaction_key
                     ) VALUES (?, ?, ?, ?, ?)',
                    [
                        $userId,
                        $qualifyingSession,
                        $definition['gift_reward'],
                        'Achievement: ' . $definition['title'],
                        $transactionKey
                    ]
                );
            }

            $newAchievements[] = [
                'achievement_code' => $code,

                'title' =>
                    $definition['title'],

                'description' =>
                    $definition['description'],

                'gift_reward' =>
                    $definition['gift_reward'],

                'xp_reward' =>
                    $definition['xp_reward'],

                'session_id' =>
                    $qualifyingSession
            ];
        }

        // Update the profile only when new achievements are earned.
        if (!empty($newAchievements)) {

            self::query(
                $connection,
                'UPDATE user_profiles
                 SET gifts_balance = ?,
                     experience_points = ?,
                     player_level = ?
                 WHERE user_id = ?',
                [
                    $newGiftBalance,
                    $newExperience,
                    $newLevel,
                    $userId
                ]
            );
        }

        return [
            'new_achievements' => $newAchievements,

            'gifts_earned' => $rewards['gifts'],

            'experience_earned' =>
                $rewards['experience_points'],

            'achievement_count' =>
                $rewards['achievement_count'],

            'gifts_balance' => $newGiftBalance,

            'experience_points' => $newExperience,

            'previous_level' =>
                $profile['player_level'],

            'player_level' =>
                empty($newAchievements)
                    ? $profile['player_level']
                    : $newLevel,

            'level_up' =>
                !empty($newAchievements) &&
                $newLevel > $profile['player_level'],

            'magic_balance' =>
                $profile['magic_balance'],

            'level_progress' =>
                Achievements::getLevelProgress(
                    $newExperience
                ),

            'achievement_progress' =>
                $evaluation['progress']
        ];
    }

    // Evaluate rewards outside an existing gameplay transaction.
    public static function award(
        int $userId,
        ?int $sessionId = null
    ): array {
        return Database::transaction(
            function (PDO $connection) use (
                $userId,
                $sessionId
            ): array {

                return self::awardWithinTransaction(
                    $connection,
                    $userId,
                    $sessionId
                );
            }
        );
    }

    // Retrieve the player's achievement collection.
    public static function getAchievements(
        int $userId
    ): array {
        $player = Database::query(
            'SELECT id
             FROM users
             WHERE id = ?
             AND account_status = ?',
            [$userId, 'active']
        )->fetch();

        if ($player === false) {
            throw new RuntimeException(
                'Player account is unavailable.'
            );
        }

        $records = Database::query(
            'SELECT
                a.achievement_code,
                a.title,
                a.description,
                a.gift_reward,
                a.xp_reward,
                ua.unlocked_at,
                ua.session_id
             FROM achievements a
             LEFT JOIN user_achievements ua
                ON ua.achievement_id = a.id
                AND ua.user_id = ?
             ORDER BY a.id ASC',
            [$userId]
        )->fetchAll();

        foreach ($records as &$record) {

            $record['gift_reward'] =
                (int) $record['gift_reward'];

            $record['xp_reward'] =
                (int) $record['xp_reward'];

            $record['unlocked'] =
                $record['unlocked_at'] !== null;

            $record['session_id'] =
                $record['session_id'] === null
                    ? null
                    : (int) $record['session_id'];
        }

        unset($record);

        return $records;
    }

    // Retrieve recent gift transactions for the current player.
    public static function getGiftHistory(
        int $userId,
        int $limit = 20
    ): array {
        if ($limit < 1 || $limit > 100) {
            throw new InvalidArgumentException(
                'Gift history limit must be between 1 and 100.'
            );
        }

        $player = Database::query(
            'SELECT id
             FROM users
             WHERE id = ?
             AND account_status = ?',
            [$userId, 'active']
        )->fetch();

        if ($player === false) {
            throw new RuntimeException(
                'Player account is unavailable.'
            );
        }

        $records = Database::query(
            'SELECT
                amount,
                reason,
                session_id,
                created_at
             FROM gift_transactions
             WHERE user_id = ?
             ORDER BY created_at DESC, id DESC
             LIMIT ' . $limit,
            [$userId]
        )->fetchAll();

        foreach ($records as &$record) {

            $record['amount'] =
                (int) $record['amount'];

            $record['session_id'] =
                $record['session_id'] === null
                    ? null
                    : (int) $record['session_id'];
        }

        unset($record);

        return $records;
    }
}