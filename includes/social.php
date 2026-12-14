<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

// Manage friendships and registered player discovery.
final class Social
{
    private static function query(
        PDO $connection,
        string $sql,
        array $parameters = []
    ): PDOStatement {
        $statement = $connection->prepare($sql);
        $statement->execute($parameters);

        return $statement;
    }

    public static function validatePlayers(
        int $userId,
        int $otherId
    ): void {
        if ($userId < 1 || $otherId < 1) {
            throw new InvalidArgumentException(
                'Invalid player identifier.'
            );
        }

        if ($userId === $otherId) {
            throw new InvalidArgumentException(
                'You cannot perform this action on yourself.'
            );
        }
    }

    public static function validateUsername(
        string $username
    ): string {
        $username = trim($username);

        if (!preg_match(
            '/^[a-zA-Z0-9_]{3,30}$/',
            $username
        )) {
            throw new InvalidArgumentException(
                'Enter a valid username.'
            );
        }

        return $username;
    }

    // Lock both players in a consistent order.
    public static function lockPlayers(
        PDO $connection,
        int $userId,
        int $otherId
    ): void {
        self::validatePlayers($userId, $otherId);

        if (!$connection->inTransaction()) {
            throw new LogicException(
                'Social operations require a transaction.'
            );
        }

        $ids = [$userId, $otherId];

        sort($ids, SORT_NUMERIC);

        foreach ($ids as $id) {

            $player = self::query(
                $connection,
                'SELECT id FROM users
                 WHERE id = ?
                 AND account_status = ?
                 FOR UPDATE',
                [$id, 'active']
            )->fetch();

            if (!$player) {
                throw new DomainException(
                    'Player account unavailable.'
                );
            }
        }
    }

    public static function getRelationship(
        PDO $connection,
        int $userId,
        int $otherId
    ): ?array {
        self::validatePlayers($userId, $otherId);

        $relationship = self::query(
            $connection,
            'SELECT *
             FROM friendships
             WHERE
                (requester_id = ? AND receiver_id = ?)
                OR
                (requester_id = ? AND receiver_id = ?)
             ORDER BY id DESC
             LIMIT 1',
            [
                $userId,
                $otherId,
                $otherId,
                $userId
            ]
        )->fetch();

        return $relationship ?: null;
    }

    public static function areFriends(
        PDO $connection,
        int $userId,
        int $otherId
    ): bool {
        $relationship = self::getRelationship(
            $connection,
            $userId,
            $otherId
        );

        return $relationship !== null &&
            $relationship['status'] === 'accepted';
    }

    // Search by exact username without exposing private data.
    public static function search(
        int $userId,
        string $username
    ): ?array {
        $username = self::validateUsername($username);

        $connection = Database::connect();

        $player = self::query(
            $connection,
            'SELECT
                u.id,
                u.username,
                p.display_name,
                p.player_level
             FROM users u
             JOIN user_profiles p
                ON p.user_id = u.id
             WHERE u.username = ?
             AND u.id <> ?
             AND u.account_status = ?',
            [$username, $userId, 'active']
        )->fetch();

        if (!$player) {
            return null;
        }

        $player['id'] = (int) $player['id'];

        $player['relationship'] =
            self::getRelationship(
                $connection,
                $userId,
                $player['id']
            );

        return $player;
    }

    public static function sendRequest(
        int $userId,
        int $otherId
    ): void {
        Database::transaction(
            function (PDO $connection) use (
                $userId,
                $otherId
            ): void {

                self::lockPlayers(
                    $connection,
                    $userId,
                    $otherId
                );

                $relationship = self::getRelationship(
                    $connection,
                    $userId,
                    $otherId
                );

                if ($relationship !== null) {

                    if ($relationship['status'] === 'accepted') {
                        throw new DomainException(
                            'You are already friends.'
                        );
                    }

                    if ($relationship['status'] === 'pending') {
                        throw new DomainException(
                            'A friend request is already pending.'
                        );
                    }

                    // Allow a new request after rejection.
                    self::query(
                        $connection,
                        'DELETE FROM friendships
                         WHERE id = ?',
                        [$relationship['id']]
                    );
                }

                self::query(
                    $connection,
                    'INSERT INTO friendships (
                        requester_id,
                        receiver_id,
                        status
                     ) VALUES (?, ?, ?)',
                    [$userId, $otherId, 'pending']
                );
            }
        );
    }

    public static function validateDecision(
        string $decision
    ): void {
        if (!in_array(
            $decision,
            ['accepted', 'rejected'],
            true
        )) {
            throw new InvalidArgumentException(
                'Invalid friendship decision.'
            );
        }
    }

    public static function respond(
        int $userId,
        int $otherId,
        string $decision
    ): void {
        self::validateDecision($decision);

        Database::transaction(
            function (PDO $connection) use (
                $userId,
                $otherId,
                $decision
            ): void {

                self::lockPlayers(
                    $connection,
                    $userId,
                    $otherId
                );

                $statement = self::query(
                    $connection,
                    'UPDATE friendships
                     SET status = ?
                     WHERE requester_id = ?
                     AND receiver_id = ?
                     AND status = ?',
                    [
                        $decision,
                        $otherId,
                        $userId,
                        'pending'
                    ]
                );

                if ($statement->rowCount() !== 1) {
                    throw new DomainException(
                        'No incoming friend request is available.'
                    );
                }
            }
        );
    }

    public static function remove(
        int $userId,
        int $otherId
    ): void {
        Database::transaction(
            function (PDO $connection) use (
                $userId,
                $otherId
            ): void {

                self::lockPlayers(
                    $connection,
                    $userId,
                    $otherId
                );

                $statement = self::query(
                    $connection,
                    'DELETE FROM friendships
                     WHERE status = ?
                     AND (
                        (requester_id = ? AND receiver_id = ?)
                        OR
                        (requester_id = ? AND receiver_id = ?)
                     )',
                    [
                        'accepted',
                        $userId,
                        $otherId,
                        $otherId,
                        $userId
                    ]
                );

                if ($statement->rowCount() !== 1) {
                    throw new DomainException(
                        'Friendship not found.'
                    );
                }
            }
        );
    }

    // Return friends and requests belonging to this player.
    public static function getConnections(
        int $userId
    ): array {
        $connection = Database::connect();

        $rows = self::query(
            $connection,
            'SELECT
                f.id,
                f.requester_id,
                f.receiver_id,
                f.status,
                u.id AS player_id,
                u.username,
                p.display_name,
                p.player_level
             FROM friendships f
             JOIN users u
                ON u.id = CASE
                    WHEN f.requester_id = ?
                    THEN f.receiver_id
                    ELSE f.requester_id
                END
             JOIN user_profiles p
                ON p.user_id = u.id
             WHERE (
                f.requester_id = ?
                OR f.receiver_id = ?
             )
             AND u.account_status = ?
             ORDER BY p.display_name, f.id',
            [
                $userId,
                $userId,
                $userId,
                'active'
            ]
        )->fetchAll();

        $result = [
            'friends' => [],
            'incoming' => [],
            'outgoing' => []
        ];

        foreach ($rows as $row) {

            $row['player_id'] =
                (int) $row['player_id'];

            if ($row['status'] === 'accepted') {

                $result['friends'][] = $row;

            } elseif ($row['status'] === 'pending') {

                if ((int) $row['receiver_id'] === $userId) {
                    $result['incoming'][] = $row;
                } else {
                    $result['outgoing'][] = $row;
                }
            }
        }

        return $result;
    }
}