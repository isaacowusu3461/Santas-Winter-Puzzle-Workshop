<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

// Manage persistent magic resources and power-up costs.
final class Magic
{
    public const COMPLETION_REWARD = 1;
    public const PURCHASE_COST = 10;
    public const HINT_COST = 1;
    public const MOVE_COST = 2;
    public const HINT_DURATION_MS = 5000;

    public static function getCost(string $power): int
    {
        return match ($power) {
            'magic' => self::HINT_COST,
            'magic_move' => self::MOVE_COST,
            default => throw new InvalidArgumentException(
                'Unknown magic power.'
            )
        };
    }

    private static function query(
        PDO $connection,
        string $sql,
        array $parameters = []
    ): PDOStatement {
        $statement = $connection->prepare($sql);
        $statement->execute($parameters);

        return $statement;
    }

    private static function requireTransaction(
        PDO $connection
    ): void {
        if (!$connection->inTransaction()) {
            throw new LogicException(
                'Magic operations require an active transaction.'
            );
        }
    }

    public static function getBalance(
        PDO $connection,
        int $userId
    ): int {
        $profile = self::query(
            $connection,
            'SELECT p.magic_balance
             FROM user_profiles p
             INNER JOIN users u ON u.id = p.user_id
             WHERE p.user_id = ?
             AND u.account_status = ?',
            [$userId, 'active']
        )->fetch();

        if (!$profile) {
            throw new RuntimeException(
                'Player profile unavailable.'
            );
        }

        return (int) $profile['magic_balance'];
    }

    private static function lockProfile(
        PDO $connection,
        int $userId
    ): array {
        self::requireTransaction($connection);

        $user = self::query(
            $connection,
            'SELECT id FROM users
             WHERE id = ?
             AND account_status = ?
             FOR UPDATE',
            [$userId, 'active']
        )->fetch();

        if (!$user) {
            throw new RuntimeException(
                'Player account unavailable.'
            );
        }

        $profile = self::query(
            $connection,
            'SELECT magic_balance, gifts_balance
             FROM user_profiles
             WHERE user_id = ?
             FOR UPDATE',
            [$userId]
        )->fetch();

        if (!$profile) {
            throw new RuntimeException(
                'Player profile unavailable.'
            );
        }

        return $profile;
    }

    private static function hasTransaction(
        PDO $connection,
        int $userId,
        string $key
    ): bool {
        return (bool) self::query(
            $connection,
            'SELECT id FROM magic_transactions
             WHERE user_id = ?
             AND transaction_key = ?',
            [$userId, $key]
        )->fetch();
    }

    private static function changeBalance(
        PDO $connection,
        int $userId,
        ?int $sessionId,
        int $balance,
        int $amount,
        string $reason,
        string $key
    ): int {
        $newBalance = $balance + $amount;

        if ($newBalance < 0) {
            throw new DomainException(
                'Not enough magic resources.'
            );
        }

        if ($newBalance > 4294967295) {
            throw new OverflowException(
                'Magic balance limit exceeded.'
            );
        }

        self::query(
            $connection,
            'INSERT INTO magic_transactions (
                user_id,
                session_id,
                amount,
                reason,
                transaction_key
             ) VALUES (?, ?, ?, ?, ?)',
            [
                $userId,
                $sessionId,
                $amount,
                $reason,
                $key
            ]
        );

        self::query(
            $connection,
            'UPDATE user_profiles
             SET magic_balance = ?
             WHERE user_id = ?',
            [$newBalance, $userId]
        );

        return $newBalance;
    }

    // Award magic once for each successfully completed puzzle.
    public static function awardCompletion(
        PDO $connection,
        int $userId,
        int $sessionId
    ): int {
        $profile = self::lockProfile(
            $connection,
            $userId
        );

        $session = self::query(
            $connection,
            'SELECT id FROM game_sessions
             WHERE id = ?
             AND user_id = ?
             AND status = ?
             AND ended_at IS NOT NULL
             FOR UPDATE',
            [$sessionId, $userId, 'completed']
        )->fetch();

        if (!$session) {
            throw new DomainException(
                'A completed puzzle is required.'
            );
        }

        $balance = (int) $profile['magic_balance'];

        $key = "magic:completion:$userId:$sessionId";

        if (self::hasTransaction(
            $connection,
            $userId,
            $key
        )) {
            return $balance;
        }

        return self::changeBalance(
            $connection,
            $userId,
            $sessionId,
            $balance,
            self::COMPLETION_REWARD,
            'Completed puzzle',
            $key
        );
    }

    // Spend magic as part of an accepted gameplay action.
    public static function spend(
        PDO $connection,
        int $userId,
        int $sessionId,
        int $sequence,
        string $power
    ): int {
        $cost = self::getCost($power);

        if ($sequence < 1) {
            throw new InvalidArgumentException(
                'Invalid action sequence.'
            );
        }

        $profile = self::lockProfile(
            $connection,
            $userId
        );

        $session = self::query(
            $connection,
            'SELECT id FROM game_sessions
             WHERE id = ?
             AND user_id = ?
             AND status = ?
             FOR UPDATE',
            [$sessionId, $userId, 'playing']
        )->fetch();

        if (!$session) {
            throw new DomainException(
                'An active puzzle is required.'
            );
        }

        $key = "magic:spend:$userId:$sessionId:$sequence";

        if (self::hasTransaction(
            $connection,
            $userId,
            $key
        )) {
            throw new DomainException(
                'Magic has already been spent for this action.'
            );
        }

        return self::changeBalance(
            $connection,
            $userId,
            $sessionId,
            (int) $profile['magic_balance'],
            -$cost,
            $power === 'magic'
                ? 'Magic hint'
                : 'Magic move',
            $key
        );
    }

    // Exchange gifts for magic using a unique purchase identifier.
    public static function purchase(
        int $userId,
        string $requestId
    ): array {
        if (!preg_match(
            '/^[a-zA-Z0-9-]{16,64}$/D',
            $requestId
        )) {
            throw new InvalidArgumentException(
                'Invalid purchase identifier.'
            );
        }

        return Database::transaction(
            function (PDO $connection) use (
                $userId,
                $requestId
            ): array {
                $profile = self::lockProfile(
                    $connection,
                    $userId
                );

                $magic = (int) $profile['magic_balance'];
                $gifts = (int) $profile['gifts_balance'];

                $key = "magic:purchase:$userId:$requestId";

                if (self::hasTransaction(
                    $connection,
                    $userId,
                    $key
                )) {
                    return [
                        'magic_balance' => $magic,
                        'gifts_balance' => $gifts,
                        'duplicate' => true
                    ];
                }

                if ($gifts < self::PURCHASE_COST) {
                    throw new DomainException(
                        'You need at least 10 gifts.'
                    );
                }

                $magic = self::changeBalance(
                    $connection,
                    $userId,
                    null,
                    $magic,
                    1,
                    'Purchased magic',
                    $key
                );

                $gifts -= self::PURCHASE_COST;

                self::query(
                    $connection,
                    'INSERT INTO gift_transactions (
                        user_id,
                        session_id,
                        amount,
                        reason,
                        transaction_key
                     ) VALUES (?, NULL, ?, ?, ?)',
                    [
                        $userId,
                        -self::PURCHASE_COST,
                        'Purchased magic',
                        $key
                    ]
                );

                self::query(
                    $connection,
                    'UPDATE user_profiles
                     SET gifts_balance = ?
                     WHERE user_id = ?',
                    [$gifts, $userId]
                );

                return [
                    'magic_balance' => $magic,
                    'gifts_balance' => $gifts,
                    'duplicate' => false
                ];
            }
        );
    }

    public static function getHistory(
        int $userId
    ): array {
        $connection = Database::connect();

        self::getBalance($connection, $userId);

        return self::query(
            $connection,
            'SELECT amount, reason, created_at
             FROM magic_transactions
             WHERE user_id = ?
             ORDER BY id DESC
             LIMIT 50',
            [$userId]
        )->fetchAll();
    }
}