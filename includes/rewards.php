<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/achievements.php';

// Manage persistent achievement rewards and player progression.
final class Rewards
{
    // Execute a query using the current database connection.
    private static function query(
        PDO $connection,
        string $sql,
        array $parameters = []
    ): PDOStatement {

        $statement = $connection->prepare($sql);

        $statement->execute($parameters);

        return $statement;
    }

    // Validate the player and lock the account when awarding rewards.
    private static function validatePlayer(
        PDO $connection,
        int $userId,
        bool $lock = false
    ): void {

        if ($userId < 1) {

            throw new InvalidArgumentException(
                'Invalid player identifier.'
            );
        }

        $sql = '
            SELECT id
            FROM users
            WHERE id = ?
              AND account_status = \'active\'
        ';

        if ($lock) {
            $sql .= ' FOR UPDATE';
        }

        $player = self::query(
            $connection,
            $sql,
            [$userId]
        )->fetch();

        if (!$player) {

            throw new RuntimeException(
                'Player account is unavailable.'
            );
        }
    }

    // Retrieve completed games belonging to the player.
    private static function getCompletedGames(
        PDO $connection,
        int $userId
    ): array {

        $games = self::query(
            $connection,
            '
                SELECT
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
                  AND status = ?
                  AND ended_at IS NOT NULL
                ORDER BY ended_at ASC, id ASC
            ',
            [$userId, 'completed']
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

        // Normalize database values before evaluating achievements.
        foreach ($games as &$game) {

            foreach ($numericFields as $field) {

                if ($game[$field] !== null) {

                    $game[$field] = (int) $game[$field];
                }
            }
        }

        unset($game);

        return $games;
    }

    // Retrieve the achievement definitions stored in MySQL.
    private static function getDefinitions(
        PDO $connection
    ): array {

        $definitions = self::query(
            $connection,
            '
                SELECT
                    id,
                    achievement_code,
                    title,
                    description,
                    gift_reward,
                    xp_reward
                FROM achievements
                ORDER BY id ASC
            '
        )->fetchAll();

        foreach ($definitions as &$definition) {

            $definition['id'] =
                (int) $definition['id'];

            $definition['gift_reward'] =
                (int) $definition['gift_reward'];

            $definition['xp_reward'] =
                (int) $definition['xp_reward'];
        }

        unset($definition);

        return $definitions;
    }

    // Retrieve the achievement codes already earned by the player.
    private static function getUnlockedCodes(
        PDO $connection,
        int $userId
    ): array {

        return self::query(
            $connection,
            '
                SELECT a.achievement_code
                FROM user_achievements ua
                INNER JOIN achievements a
                    ON a.id = ua.achievement_id
                WHERE ua.user_id = ?
            ',
            [$userId]
        )->fetchAll(PDO::FETCH_COLUMN);
    }

    // Retrieve the player's current reward balances.
    private static function getBalances(
        PDO $connection,
        int $userId,
        bool $lock = false
    ): array {

        $sql = '
            SELECT
                experience_points,
                player_level,
                gifts_balance,
                magic_balance
            FROM user_profiles
            WHERE user_id = ?
        ';

        if ($lock) {
            $sql .= ' FOR UPDATE';
        }

        $profile = self::query(
            $connection,
            $sql,
            [$userId]
        )->fetch();

        if (!$profile) {

            throw new RuntimeException(
                'Player profile is unavailable.'
            );
        }

        return [
            'experience_points' =>
                (int) $profile['experience_points'],

            'player_level' =>
                (int) $profile['player_level'],

            'gifts_balance' =>
                (int) $profile['gifts_balance'],

            'magic_balance' =>
                (int) $profile['magic_balance']
        ];
    }

    // Make sure the completion belongs to the correct player.
    private static function validateCompletedSession(
        PDO $connection,
        int $userId,
        int $sessionId
    ): void {

        if ($sessionId < 1) {

            throw new InvalidArgumentException(
                'Invalid gameplay session.'
            );
        }

        $session = self::query(
            $connection,
            '
                SELECT id
                FROM game_sessions
                WHERE id = ?
                  AND user_id = ?
                  AND status = ?
                  AND ended_at IS NOT NULL
            ',
            [
                $sessionId,
                $userId,
                'completed'
            ]
        )->fetch();

        if (!$session) {

            throw new RuntimeException(
                'A valid completed puzzle is required.'
            );
        }
    }

    // Award achievements using an existing gameplay transaction.
    // This method must not start another database transaction.
    public static function awardForCompletion(
        PDO $connection,
        int $userId,
        int $sessionId
    ): array {

        if (!$connection->inTransaction()) {

            throw new LogicException(
                'Achievement rewards require an active transaction.'
            );
        }

        self::validatePlayer(
            $connection,
            $userId,
            true
        );

        self::validateCompletedSession(
            $connection,
            $userId,
            $sessionId
        );

        $balances = self::getBalances(
            $connection,
            $userId,
            true
        );

        $games = self::getCompletedGames(
            $connection,
            $userId
        );

        $evaluation = Achievements::evaluate($games);

        $unlockedCodes = self::getUnlockedCodes(
            $connection,
            $userId
        );

        $newCodes = Achievements::getNewAchievementCodes(
            $evaluation['eligible_codes'],
            $unlockedCodes
        );

        $definitions = self::getDefinitions(
            $connection
        );

        $newDefinitions = array_values(
            array_filter(
                $definitions,
                fn ($definition) =>
                    in_array(
                        $definition['achievement_code'],
                        $newCodes,
                        true
                    )
            )
        );

        // Missing definitions indicate an incomplete database setup.
        if (count($newDefinitions) !== count($newCodes)) {

            throw new RuntimeException(
                'Achievement definitions are incomplete.'
            );
        }

        $rewardTotals = Achievements::calculateRewards(
            $newDefinitions
        );

        $newExperience =
            $balances['experience_points'] +
            $rewardTotals['experience_points'];

        $newGiftBalance =
            $balances['gifts_balance'] +
            $rewardTotals['gifts'];

        // Prevent values from exceeding the database column limits.
        if (
            $newExperience > 4294967295 ||
            $newGiftBalance > 4294967295
        ) {

            throw new OverflowException(
                'Player reward balance exceeds the supported limit.'
            );
        }

        $newLevel = Achievements::calculateLevel(
            $newExperience
        );

        $awardedAchievements = [];

        foreach ($newDefinitions as $definition) {

            $code = $definition['achievement_code'];

            // The composite primary key prevents duplicate unlocks.
            self::query(
                $connection,
                '
                    INSERT INTO user_achievements (
                        user_id,
                        achievement_id,
                        session_id,
                        unlocked_at
                    )
                    VALUES (?, ?, ?, UTC_TIMESTAMP())
                ',
                [
                    $userId,
                    $definition['id'],
                    $sessionId
                ]
            );

            // Record each gift reward in the transaction history.
            if ($definition['gift_reward'] > 0) {

                self::query(
                    $connection,
                    '
                        INSERT INTO gift_transactions (
                            user_id,
                            session_id,
                            amount,
                            reason,
                            transaction_key,
                            created_at
                        )
                        VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP())
                    ',
                    [
                        $userId,
                        $sessionId,
                        $definition['gift_reward'],
                        'Achievement: ' . $definition['title'],
                        Achievements::getTransactionKey(
                            $userId,
                            $code
                        )
                    ]
                );
            }

            $awardedAchievements[] = [
                'achievement_code' => $code,

                'title' => $definition['title'],

                'description' => $definition['description'],

                'gift_reward' => $definition['gift_reward'],

                'xp_reward' => $definition['xp_reward']
            ];
        }

        // Only update the profile when new achievements are earned.
        if (!empty($awardedAchievements)) {

            self::query(
                $connection,
                '
                    UPDATE user_profiles
                    SET
                        experience_points = ?,
                        player_level = ?,
                        gifts_balance = ?
                    WHERE user_id = ?
                ',
                [
                    $newExperience,
                    $newLevel,
                    $newGiftBalance,
                    $userId
                ]
            );
        }

        return [
            'new_achievements' => $awardedAchievements,

            'gifts_earned' => $rewardTotals['gifts'],

            'experience_earned' =>
                $rewardTotals['experience_points'],

            'previous_level' => $balances['player_level'],

            'player_level' => empty($awardedAchievements)
                ? $balances['player_level']
                : $newLevel,

            'level_increased' =>
                !empty($awardedAchievements) &&
                $newLevel > $balances['player_level'],

            'gifts_balance' => $newGiftBalance,

            'experience_points' => $newExperience,

            'magic_balance' => $balances['magic_balance'],

            'achievement_count' =>
                count($unlockedCodes) +
                count($awardedAchievements)
        ];
    }

    // Award Christmas Teamwork after a valid shared puzzle completion.
    public static function awardCollaborativeCompletion(
        PDO $connection,
        int $userId,
        int $gameId
    ): bool {

        if (!$connection->inTransaction()) {

            throw new LogicException(
                'Collaborative rewards require an active transaction.'
            );
        }

        self::validatePlayer(
            $connection,
            $userId,
            true
        );

        // Only players who contributed to a completed room qualify.
        $completion = self::query(
            $connection,
            "SELECT g.id
             FROM collaborative_games g
             INNER JOIN collaborative_members m
                 ON m.game_id = g.id
             WHERE g.id = ?
               AND g.status = 'completed'
               AND g.completed_at IS NOT NULL
               AND m.user_id = ?
               AND m.moves_made > 0",
            [$gameId, $userId]
        )->fetch();

        if (!$completion) {

            throw new DomainException(
                'A valid collaborative contribution is required.'
            );
        }

        $balances = self::getBalances(
            $connection,
            $userId,
            true
        );

        $definition = self::query(
            $connection,
            "SELECT
                id,
                title,
                gift_reward,
                xp_reward
             FROM achievements
             WHERE achievement_code = 'collaborative_win'"
        )->fetch();

        if (!$definition) {

            throw new RuntimeException(
                'Collaborative achievement is missing.'
            );
        }

        // Check the unlock while holding the player's account lock.
        $existing = self::query(
            $connection,
            'SELECT user_id
             FROM user_achievements
             WHERE user_id = ?
               AND achievement_id = ?
             FOR UPDATE',
            [
                $userId,
                $definition['id']
            ]
        )->fetch();

        if ($existing) {

            return false;
        }

        $giftReward = (int) $definition['gift_reward'];

        $xpReward = (int) $definition['xp_reward'];

        $newGifts =
            $balances['gifts_balance'] + $giftReward;

        $newExperience =
            $balances['experience_points'] + $xpReward;

        if (
            $newGifts > 4294967295 ||
            $newExperience > 4294967295
        ) {

            throw new OverflowException(
                'Player reward balance exceeds the supported limit.'
            );
        }

        $newLevel = Achievements::calculateLevel(
            $newExperience
        );

        // Collaborative rooms are not individual gameplay sessions.
        self::query(
            $connection,
            'INSERT INTO user_achievements (
                user_id,
                achievement_id,
                session_id,
                unlocked_at
             )
             VALUES (?, ?, NULL, UTC_TIMESTAMP())',
            [
                $userId,
                $definition['id']
            ]
        );

        if ($giftReward > 0) {

            self::query(
                $connection,
                'INSERT INTO gift_transactions (
                    user_id,
                    session_id,
                    amount,
                    reason,
                    transaction_key,
                    created_at
                 )
                 VALUES (
                    ?, NULL, ?, ?, ?, UTC_TIMESTAMP()
                 )',
                [
                    $userId,
                    $giftReward,
                    'Achievement: ' . $definition['title'],
                    Achievements::getTransactionKey(
                        $userId,
                        'collaborative_win'
                    )
                ]
            );
        }

        self::query(
            $connection,
            'UPDATE user_profiles
             SET gifts_balance = ?,
                 experience_points = ?,
                 player_level = ?
             WHERE user_id = ?',
            [
                $newGifts,
                $newExperience,
                $newLevel,
                $userId
            ]
        );

        return true;
    }

    // Award rewards independently when an existing transaction
    // is not already available.
    public static function processCompletion(
        int $userId,
        int $sessionId
    ): array {

        return Database::transaction(
            function (PDO $connection) use (
                $userId,
                $sessionId
            ): array {

                return self::awardForCompletion(
                    $connection,
                    $userId,
                    $sessionId
                );
            }
        );
    }

    // Retrieve achievements associated with a completed session.
    // This also allows retried gameplay responses to recover rewards.
    public static function getSessionRewards(
        PDO $connection,
        int $userId,
        int $sessionId
    ): array {

        $achievements = self::query(
            $connection,
            '
                SELECT
                    a.achievement_code,
                    a.title,
                    a.description,
                    a.gift_reward,
                    a.xp_reward,
                    ua.unlocked_at
                FROM user_achievements ua
                INNER JOIN achievements a
                    ON a.id = ua.achievement_id
                WHERE ua.user_id = ?
                  AND ua.session_id = ?
                ORDER BY a.id ASC
            ',
            [$userId, $sessionId]
        )->fetchAll();

        foreach ($achievements as &$achievement) {

            $achievement['gift_reward'] =
                (int) $achievement['gift_reward'];

            $achievement['xp_reward'] =
                (int) $achievement['xp_reward'];
        }

        unset($achievement);

        $totals = Achievements::calculateRewards(
            $achievements
        );

        return [
            'achievements' => $achievements,

            'gifts_earned' => $totals['gifts'],

            'experience_earned' =>
                $totals['experience_points'],

            'achievement_count' =>
                $totals['achievement_count']
        ];
    }

    // Retrieve all achievement definitions and unlock information.
    private static function getAchievementList(
        PDO $connection,
        int $userId
    ): array {

        $achievements = self::query(
            $connection,
            '
                SELECT
                    a.achievement_code,
                    a.title,
                    a.description,
                    a.gift_reward,
                    a.xp_reward,
                    ua.unlocked_at
                FROM achievements a
                LEFT JOIN user_achievements ua
                    ON ua.achievement_id = a.id
                    AND ua.user_id = ?
                ORDER BY a.id ASC
            ',
            [$userId]
        )->fetchAll();

        foreach ($achievements as &$achievement) {

            $achievement['gift_reward'] =
                (int) $achievement['gift_reward'];

            $achievement['xp_reward'] =
                (int) $achievement['xp_reward'];

            $achievement['unlocked'] =
                $achievement['unlocked_at'] !== null;

            // All eight achievements are now available.
            $achievement['available'] = true;
        }

        unset($achievement);

        return $achievements;
    }

    // Retrieve a summary of the player's achievement progress.
    public static function getSummary(
        int $userId
    ): array {

        $connection = Database::connect();

        self::validatePlayer(
            $connection,
            $userId
        );

        $balances = self::getBalances(
            $connection,
            $userId
        );

        $achievements = self::getAchievementList(
            $connection,
            $userId
        );

        $unlocked = array_values(
            array_filter(
                $achievements,
                fn ($achievement) =>
                    $achievement['unlocked']
            )
        );

        $available = array_values(
            array_filter(
                $achievements,
                fn ($achievement) =>
                    $achievement['available']
            )
        );

        $games = self::getCompletedGames(
            $connection,
            $userId
        );

        $progress = Achievements::calculateProgress(
            $games
        );

        $levelProgress = Achievements::getLevelProgress(
            $balances['experience_points']
        );

        $achievementCount = count($unlocked);

        $availableCount = count($available);

        $completionPercentage = $availableCount > 0
            ? round(
                $achievementCount /
                $availableCount * 100,
                1
            )
            : 0.0;

        return [
            'experience_points' =>
                $balances['experience_points'],

            'player_level' =>
                $balances['player_level'],

            'gifts_balance' =>
                $balances['gifts_balance'],

            'magic_balance' =>
                $balances['magic_balance'],

            'achievement_count' => $achievementCount,

            'total_achievements' => count($achievements),

            'available_achievements' => $availableCount,

            'completion_percentage' =>
                $completionPercentage,

            'level_progress' => $levelProgress,

            'progress' => $progress,

            'achievements' => $achievements,

            'unlocked_achievements' => $unlocked
        ];
    }

    // Retrieve the player's gift transaction history.
    public static function getGiftHistory(
        int $userId,
        int $limit = 20
    ): array {

        if ($limit < 1 || $limit > 100) {

            throw new InvalidArgumentException(
                'Gift history limit must be between 1 and 100.'
            );
        }

        $connection = Database::connect();

        self::validatePlayer(
            $connection,
            $userId
        );

        // The limit has already been validated as an integer.
        $transactions = self::query(
            $connection,
            '
                SELECT
                    amount,
                    reason,
                    created_at
                FROM gift_transactions
                WHERE user_id = ?
                ORDER BY created_at DESC, id DESC
                LIMIT ' . $limit,
            [$userId]
        )->fetchAll();

        foreach ($transactions as &$transaction) {

            $transaction['amount'] =
                (int) $transaction['amount'];
        }

        unset($transaction);

        return $transactions;
    }

    // Retrieve a public achievement showcase by username.
    // Private account information is not included.
    public static function getPublicShowcase(
        string $username
    ): ?array {

        if (
            !preg_match(
                '/^[A-Za-z0-9_]{3,30}$/D',
                $username
            )
        ) {

            throw new InvalidArgumentException(
                'Invalid username.'
            );
        }

        $connection = Database::connect();

        $player = self::query(
            $connection,
            '
                SELECT
                    u.id,
                    u.username,
                    p.display_name,
                    p.player_level
                FROM users u
                INNER JOIN user_profiles p
                    ON p.user_id = u.id
                WHERE u.username = ?
                  AND u.account_status = \'active\'
            ',
            [$username]
        )->fetch();

        if (!$player) {
            return null;
        }

        $achievements = self::getAchievementList(
            $connection,
            (int) $player['id']
        );

        $unlocked = array_values(
            array_filter(
                $achievements,
                fn ($achievement) =>
                    $achievement['unlocked']
            )
        );

        $publicAchievements = array_map(
            function (array $achievement): array {

                return [
                    'achievement_code' =>
                        $achievement['achievement_code'],

                    'title' => $achievement['title'],

                    'description' =>
                        $achievement['description']
                ];
            },
            $unlocked
        );

        return [
            'username' => $player['username'],

            'display_name' => $player['display_name'],

            'player_level' => (int) $player['player_level'],

            'achievement_count' => count($unlocked),

            'achievements' => $publicAchievements
        ];
    }

    // Compare the current player's achievements with another player.
    public static function comparePlayers(
        int $userId,
        string $username
    ): ?array {

        $currentPlayer = self::getSummary(
            $userId
        );

        $otherPlayer = self::getPublicShowcase(
            $username
        );

        if ($otherPlayer === null) {
            return null;
        }

        $currentCodes = array_column(
            $currentPlayer['unlocked_achievements'],
            'achievement_code'
        );

        $otherCodes = array_column(
            $otherPlayer['achievements'],
            'achievement_code'
        );

        $sharedCodes = array_values(
            array_intersect(
                $currentCodes,
                $otherCodes
            )
        );

        $currentOnly = array_values(
            array_diff(
                $currentCodes,
                $otherCodes
            )
        );

        $otherOnly = array_values(
            array_diff(
                $otherCodes,
                $currentCodes
            )
        );

        return [
            'your_achievement_count' =>
                $currentPlayer['achievement_count'],

            'your_player_level' =>
                $currentPlayer['player_level'],

            'other_player' => $otherPlayer,

            'shared_achievements' => $sharedCodes,

            'your_unique_achievements' => $currentOnly,

            'other_unique_achievements' => $otherOnly
        ];
    }
}