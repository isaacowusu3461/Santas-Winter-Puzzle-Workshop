<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/social.php';

final class Challenges
{
    public const VALIDITY_DAYS = 7;

    public const BOARD_SIZES = [3, 4, 6, 8, 10];

    public const THEMES = [
        'workshop',
        'village',
        'winter'
    ];

    public const DIFFICULTIES = [
        'easy',
        'normal',
        'hard',
        'expert'
    ];

    private static function query(
        PDO $connection,
        string $sql,
        array $parameters = []
    ): PDOStatement {
        $statement = $connection->prepare($sql);
        $statement->execute($parameters);

        return $statement;
    }

    public static function validateConfiguration(
        int $size,
        string $theme,
        string $difficulty
    ): void {
        if (!in_array($size, self::BOARD_SIZES, true)) {
            throw new InvalidArgumentException(
                'Invalid challenge board size.'
            );
        }

        if (!in_array($theme, self::THEMES, true)) {
            throw new InvalidArgumentException(
                'Invalid challenge theme.'
            );
        }

        if (!in_array(
            $difficulty,
            self::DIFFICULTIES,
            true
        )) {
            throw new InvalidArgumentException(
                'Invalid challenge difficulty.'
            );
        }
    }

    public static function determineWinner(
        int $creatorId,
        int $receiverId,
        int $creatorScore,
        int $receiverScore
    ): ?int {
        Social::validatePlayers(
            $creatorId,
            $receiverId
        );

        if ($creatorScore < 0 || $receiverScore < 0) {
            throw new InvalidArgumentException(
                'Invalid challenge score.'
            );
        }

        if ($creatorScore === $receiverScore) {
            return null;
        }

        return $creatorScore > $receiverScore
            ? $creatorId
            : $receiverId;
    }

    // Expire challenges that have passed their deadline.
    public static function expire(
        PDO $connection
    ): void {
        self::query(
            $connection,
            "UPDATE challenges
             SET status = 'expired'
             WHERE status IN ('pending', 'accepted')
             AND expires_at <= UTC_TIMESTAMP()"
        );
    }

    public static function create(
        int $userId,
        int $otherId,
        int $size,
        string $theme,
        string $difficulty
    ): int {
        self::validateConfiguration(
            $size,
            $theme,
            $difficulty
        );

        require_once __DIR__ . '/gameplay.php';

        return Database::transaction(
            function (PDO $connection) use (
                $userId,
                $otherId,
                $size,
                $theme,
                $difficulty
            ): int {

                Social::lockPlayers(
                    $connection,
                    $userId,
                    $otherId
                );

                if (!Social::areFriends(
                    $connection,
                    $userId,
                    $otherId
                )) {
                    throw new DomainException(
                        'You can only challenge accepted friends.'
                    );
                }

                $existing = self::query(
                    $connection,
                    "SELECT id FROM challenges
                     WHERE status IN ('pending', 'accepted')
                     AND expires_at > UTC_TIMESTAMP()
                     AND (
                        (creator_id = ? AND receiver_id = ?)
                        OR
                        (creator_id = ? AND receiver_id = ?)
                     )
                     LIMIT 1",
                    [
                        $userId,
                        $otherId,
                        $otherId,
                        $userId
                    ]
                )->fetch();

                if ($existing) {
                    throw new DomainException(
                        'An active challenge already exists.'
                    );
                }

                $settings = AdaptiveDifficulty::getSettings(
                    $difficulty,
                    $size
                );

                $steps = $settings['shuffle_steps'];

                $board = Gameplay::generateBoard(
                    $size,
                    $steps
                );

                $solution = Gameplay::createSolvedBoard(
                    $size
                );

                self::query(
                    $connection,
                    'INSERT INTO puzzle_configurations (
                        board_size,
                        theme,
                        difficulty,
                        initial_board,
                        solution_board,
                        shuffle_steps
                     ) VALUES (?, ?, ?, ?, ?, ?)',
                    [
                        $size,
                        $theme,
                        $difficulty,
                        json_encode(
                            $board,
                            JSON_THROW_ON_ERROR
                        ),
                        json_encode(
                            $solution,
                            JSON_THROW_ON_ERROR
                        ),
                        $steps
                    ]
                );

                $puzzleId = (int)
                    $connection->lastInsertId();

                self::query(
                    $connection,
                    "INSERT INTO challenges (
                        creator_id,
                        receiver_id,
                        puzzle_id,
                        status,
                        expires_at
                     ) VALUES (
                        ?, ?, ?, 'pending',
                        DATE_ADD(
                            UTC_TIMESTAMP(),
                            INTERVAL 7 DAY
                        )
                     )",
                    [$userId, $otherId, $puzzleId]
                );

                return (int)
                    $connection->lastInsertId();
            }
        );
    }

    public static function validateDecision(
        string $decision
    ): void {
        if (!in_array(
            $decision,
            ['accepted', 'declined'],
            true
        )) {
            throw new InvalidArgumentException(
                'Invalid challenge decision.'
            );
        }
    }

    public static function respond(
        int $userId,
        int $challengeId,
        string $decision
    ): void {
        self::validateDecision($decision);

        if ($challengeId < 1) {
            throw new InvalidArgumentException(
                'Invalid challenge identifier.'
            );
        }

        Database::transaction(
            function (PDO $connection) use (
                $userId,
                $challengeId,
                $decision
            ): void {

                $challenge = self::query(
                    $connection,
                    'SELECT creator_id, receiver_id
                     FROM challenges
                     WHERE id = ?
                     AND receiver_id = ?',
                    [$challengeId, $userId]
                )->fetch();

                if (!$challenge) {
                    throw new DomainException(
                        'Challenge not found.'
                    );
                }

                Social::lockPlayers(
                    $connection,
                    $userId,
                    (int) $challenge['creator_id']
                );

                if (
                    $decision === 'accepted' &&
                    !Social::areFriends(
                        $connection,
                        $userId,
                        (int) $challenge['creator_id']
                    )
                ) {
                    throw new DomainException(
                        'The friendship is no longer active.'
                    );
                }

                $statement = self::query(
                    $connection,
                    "UPDATE challenges
                     SET status = ?
                     WHERE id = ?
                     AND receiver_id = ?
                     AND status = 'pending'
                     AND expires_at > UTC_TIMESTAMP()",
                    [
                        $decision,
                        $challengeId,
                        $userId
                    ]
                );

                if ($statement->rowCount() !== 1) {
                    throw new DomainException(
                        'Challenge is no longer available.'
                    );
                }
            }
        );
    }

    // Retrieve an authorized challenge and its fixed puzzle.
    public static function getPlayable(
        PDO $connection,
        int $userId,
        int $challengeId
    ): array {
        $challenge = self::query(
            $connection,
            "SELECT
                c.*,
                p.board_size,
                p.theme,
                p.difficulty,
                p.initial_board
             FROM challenges c
             JOIN puzzle_configurations p
                ON p.id = c.puzzle_id
             WHERE c.id = ?
             AND (
                c.creator_id = ?
                OR c.receiver_id = ?
             )
             AND c.status = 'accepted'
             AND c.expires_at > UTC_TIMESTAMP()
             FOR UPDATE",
            [$challengeId, $userId, $userId]
        )->fetch();

        if (!$challenge) {
            throw new DomainException(
                'This challenge is not available.'
            );
        }

        $completed = self::query(
            $connection,
            "SELECT id FROM game_sessions
             WHERE challenge_id = ?
             AND user_id = ?
             AND status = 'completed'
             LIMIT 1",
            [$challengeId, $userId]
        )->fetch();

        if ($completed) {
            throw new DomainException(
                'You have already completed this challenge.'
            );
        }

        return $challenge;
    }

    // Check the deadline before accepting new puzzle actions.
    public static function assertActive(
        PDO $connection,
        int $userId,
        int $challengeId
    ): void {
        $challenge = self::query(
            $connection,
            "SELECT id FROM challenges
             WHERE id = ?
             AND (
                creator_id = ?
                OR receiver_id = ?
             )
             AND status = 'accepted'
             AND expires_at > UTC_TIMESTAMP()
             FOR UPDATE",
            [$challengeId, $userId, $userId]
        )->fetch();

        if (!$challenge) {
            throw new DomainException(
                'This challenge is no longer active.'
            );
        }
    }

    // Record results using completed server-owned sessions.
    public static function recordCompletion(
        PDO $connection,
        int $userId,
        int $sessionId
    ): void {
        if (!$connection->inTransaction()) {
            throw new LogicException(
                'Challenge results require a transaction.'
            );
        }

        $session = self::query(
            $connection,
            "SELECT *
             FROM game_sessions
             WHERE id = ?
             AND user_id = ?
             AND status = 'completed'
             AND ended_at IS NOT NULL",
            [$sessionId, $userId]
        )->fetch();

        if (!$session) {
            throw new DomainException(
                'Completed game session not found.'
            );
        }

        if ($session['challenge_id'] === null) {
            return;
        }

        $challengeId = (int)
            $session['challenge_id'];

        $challenge = self::query(
            $connection,
            'SELECT *
             FROM challenges
             WHERE id = ?
             FOR UPDATE',
            [$challengeId]
        )->fetch();

        if (
            !$challenge ||
            !in_array(
                $userId,
                [
                    (int) $challenge['creator_id'],
                    (int) $challenge['receiver_id']
                ],
                true
            ) ||
            (int) $challenge['puzzle_id'] !==
                (int) $session['puzzle_id'] ||
            (int) $session['magic_used'] !== 0
        ) {
            throw new DomainException(
                'Invalid competitive result.'
            );
        }

        if ($challenge['status'] === 'completed') {
            return;
        }

        if ($challenge['status'] !== 'accepted') {
            throw new DomainException(
                'Challenge is no longer active.'
            );
        }

        if (
            $challenge['expires_at'] === null ||
            $session['ended_at'] > $challenge['expires_at']
        ) {
            throw new DomainException(
                'The challenge deadline has passed.'
            );
        }

        if (
            $challenge['expires_at'] === null ||
            $session['ended_at'] > $challenge['expires_at']
        ) {
            throw new DomainException(
                'The challenge deadline has passed.'
            );
        }

        // Read both completed results. Zero is a valid score.
        $results = self::query(
            $connection,
            "SELECT user_id, score
             FROM game_sessions
             WHERE challenge_id = ?
             AND puzzle_id = ?
             AND status = 'completed'
             AND magic_used = 0
             AND ended_at <= ?
             ORDER BY id
             FOR UPDATE",
            [
                $challengeId,
                $challenge['puzzle_id'],
                $challenge['expires_at']
            ]
        )->fetchAll();

        $scores = [];

        foreach ($results as $result) {

            $playerId = (int) $result['user_id'];

            if (!array_key_exists($playerId, $scores)) {
                $scores[$playerId] =
                    (int) $result['score'];
            }
        }

        $creatorId = (int) $challenge['creator_id'];

        $receiverId = (int) $challenge['receiver_id'];

        $creatorFinished =
            array_key_exists($creatorId, $scores);

        $receiverFinished =
            array_key_exists($receiverId, $scores);

        $creatorScore = $scores[$creatorId] ?? 0;

        $receiverScore = $scores[$receiverId] ?? 0;

        $finished =
            $creatorFinished && $receiverFinished;

        $winner = $finished
            ? self::determineWinner(
                $creatorId,
                $receiverId,
                $creatorScore,
                $receiverScore
            )
            : null;

        self::query(
            $connection,
            'UPDATE challenges
             SET creator_score = ?,
                 receiver_score = ?,
                 winner_id = ?,
                 status = ?
             WHERE id = ?',
            [
                $creatorScore,
                $receiverScore,
                $winner,
                $finished ? 'completed' : 'accepted',
                $challengeId
            ]
        );
    }

    public static function getHistory(
        int $userId
    ): array {
        $connection = Database::connect();

        self::expire($connection);

        return self::query(
            $connection,
            "SELECT
                c.*,
                p.board_size,
                p.theme,
                p.difficulty,
                creator.username AS creator_name,
                receiver.username AS receiver_name,

                EXISTS (
                    SELECT 1 FROM game_sessions s
                    WHERE s.challenge_id = c.id
                    AND s.user_id = c.creator_id
                    AND s.status = 'completed'
                ) AS creator_finished,

                EXISTS (
                    SELECT 1 FROM game_sessions s
                    WHERE s.challenge_id = c.id
                    AND s.user_id = c.receiver_id
                    AND s.status = 'completed'
                ) AS receiver_finished

             FROM challenges c
             JOIN puzzle_configurations p
                ON p.id = c.puzzle_id
             JOIN users creator
                ON creator.id = c.creator_id
             JOIN users receiver
                ON receiver.id = c.receiver_id
             WHERE c.creator_id = ?
             OR c.receiver_id = ?
             ORDER BY c.id DESC
             LIMIT 100",
            [$userId, $userId]
        )->fetchAll();
    }
}