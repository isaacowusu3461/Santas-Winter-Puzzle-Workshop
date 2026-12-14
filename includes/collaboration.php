<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/gameplay.php';
require_once __DIR__ . '/rewards.php';

// Return an appropriate HTTP status for collaboration errors.
class CollaborationException extends RuntimeException
{
    public int $httpStatus;

    public function __construct(
        string $message,
        int $httpStatus = 400
    ) {
        parent::__construct($message);

        $this->httpStatus = $httpStatus;
    }
}

// Manage shared puzzle rooms and synchronized gameplay.
final class Collaboration
{
    public const MIN_PLAYERS = 2;
    public const MAX_PLAYERS = 4;
    public const ROOM_CODE_LENGTH = 12;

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

    // Validate the configuration selected by the host.
    public static function validateConfiguration(
        int $size,
        string $theme,
        string $difficulty
    ): void {

        if (!in_array($size, self::BOARD_SIZES, true)) {

            throw new InvalidArgumentException(
                'Unsupported board size.'
            );
        }

        if (!in_array($theme, self::THEMES, true)) {

            throw new InvalidArgumentException(
                'Unsupported puzzle theme.'
            );
        }

        if (
            !in_array(
                $difficulty,
                self::DIFFICULTIES,
                true
            )
        ) {

            throw new InvalidArgumentException(
                'Unsupported difficulty.'
            );
        }
    }

    // Generate a room code that is difficult to guess.
    public static function generateRoomCode(): string
    {
        return strtoupper(
            bin2hex(random_bytes(6))
        );
    }

    public static function normalizeRoomCode(
        string $code
    ): string {

        $code = strtoupper(trim($code));

        if (!preg_match('/^[A-F0-9]{12}$/D', $code)) {

            throw new InvalidArgumentException(
                'Invalid room code.'
            );
        }

        return $code;
    }

    // Only active accounts can participate.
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

            throw new CollaborationException(
                'Player account is unavailable.',
                403
            );
        }
    }

    // Lock the room before modifying its shared state.
    private static function getRoom(
        PDO $connection,
        int $gameId,
        bool $lock = false
    ): array {

        $sql = '
            SELECT
                g.*,
                p.board_size,
                p.theme,
                p.difficulty
            FROM collaborative_games g
            INNER JOIN puzzle_configurations p
                ON p.id = g.puzzle_id
            WHERE g.id = ?
        ';

        if ($lock) {

            $sql .= ' FOR UPDATE';
        }

        $room = self::query(
            $connection,
            $sql,
            [$gameId]
        )->fetch();

        if (!$room) {

            throw new CollaborationException(
                'Collaborative room not found.',
                404
            );
        }

        return $room;
    }

    // Verify that a player belongs to the requested room.
    private static function requireMember(
        PDO $connection,
        int $gameId,
        int $userId
    ): array {

        $member = self::query(
            $connection,
            'SELECT *
             FROM collaborative_members
             WHERE game_id = ?
               AND user_id = ?',
            [$gameId, $userId]
        )->fetch();

        if (!$member) {

            throw new CollaborationException(
                'You are not a member of this room.',
                403
            );
        }

        return $member;
    }

    private static function requireHost(
        array $room,
        int $userId
    ): void {

        if ((int) $room['host_id'] !== $userId) {

            throw new CollaborationException(
                'Only the host can perform this action.',
                403
            );
        }
    }

    private static function getMembers(
        PDO $connection,
        int $gameId
    ): array {

        $members = self::query(
            $connection,
            'SELECT
                m.user_id,
                m.member_role,
                m.moves_made,
                m.joined_at,
                m.last_seen_at,
                u.username,
                u.account_status,
                p.display_name
             FROM collaborative_members m
             INNER JOIN users u
                 ON u.id = m.user_id
             INNER JOIN user_profiles p
                 ON p.user_id = m.user_id
             WHERE m.game_id = ?
             ORDER BY m.joined_at ASC, m.user_id ASC',
            [$gameId]
        )->fetchAll();

        foreach ($members as &$member) {

            $member['user_id'] =
                (int) $member['user_id'];

            $member['moves_made'] =
                (int) $member['moves_made'];
        }

        unset($member);

        return $members;
    }

    // Build the authoritative state returned to each member.
    private static function buildState(
        PDO $connection,
        array $room,
        int $userId
    ): array {

        $members = self::getMembers(
            $connection,
            (int) $room['id']
        );

        $activeMembers = array_filter(
            $members,
            fn ($member) =>
                $member['account_status'] === 'active'
        );

        return [
            'id' => (int) $room['id'],

            'room_code' => $room['room_code'],

            'host_id' => (int) $room['host_id'],

            'current_user_id' => $userId,

            'is_host' =>
                (int) $room['host_id'] === $userId,

            'board_size' => (int) $room['board_size'],

            'theme' => $room['theme'],

            'difficulty' => $room['difficulty'],

            'board' => json_decode(
                $room['current_board'],
                true,
                512,
                JSON_THROW_ON_ERROR
            ),

            'state_version' =>
                (int) $room['state_version'],

            'moves' => (int) $room['moves'],

            'status' => $room['status'],

            'members' => $members,

            'member_count' => count($members),

            'max_players' => self::MAX_PLAYERS,

            'can_start' =>
                (int) $room['host_id'] === $userId &&
                $room['status'] === 'waiting' &&
                count($activeMembers) >= self::MIN_PLAYERS,

            'created_at' => $room['created_at'],

            'completed_at' => $room['completed_at']
        ];
    }

    // Create a room with a new solvable puzzle.
    public static function create(
        int $userId,
        int $size,
        string $theme,
        string $difficulty
    ): array {

        self::validateConfiguration(
            $size,
            $theme,
            $difficulty
        );

        return Database::transaction(
            function (PDO $connection) use (
                $userId,
                $size,
                $theme,
                $difficulty
            ): array {

                self::validatePlayer(
                    $connection,
                    $userId
                );

                $settings = AdaptiveDifficulty::getSettings(
                    $difficulty,
                    $size
                );

                $steps = (int) $settings['shuffle_steps'];

                $board = Gameplay::generateBoard(
                    $size,
                    $steps
                );

                $solution = Gameplay::createSolvedBoard(
                    $size
                );

                if (
                    !Gameplay::isSolvable($board, $size) ||
                    Gameplay::isSolved($board, $size)
                ) {

                    throw new RuntimeException(
                        'Unable to generate a valid puzzle.'
                    );
                }

                self::query(
                    $connection,
                    'INSERT INTO puzzle_configurations (
                        board_size,
                        theme,
                        difficulty,
                        initial_board,
                        solution_board,
                        shuffle_steps
                     )
                     VALUES (?, ?, ?, ?, ?, ?)',
                    [
                        $size,
                        $theme,
                        $difficulty,
                        json_encode($board, JSON_THROW_ON_ERROR),
                        json_encode($solution, JSON_THROW_ON_ERROR),
                        $steps
                    ]
                );

                $puzzleId = (int)
                    $connection->lastInsertId();

                $code = self::generateRoomCode();

                self::query(
                    $connection,
                    "INSERT INTO collaborative_games (
                        room_code,
                        host_id,
                        puzzle_id,
                        current_board,
                        state_version,
                        moves,
                        status
                     )
                     VALUES (?, ?, ?, ?, 0, 0, 'waiting')",
                    [
                        $code,
                        $userId,
                        $puzzleId,
                        json_encode(
                            $board,
                            JSON_THROW_ON_ERROR
                        )
                    ]
                );

                $gameId = (int)
                    $connection->lastInsertId();

                self::query(
                    $connection,
                    "INSERT INTO collaborative_members (
                        game_id,
                        user_id,
                        member_role,
                        moves_made,
                        last_seen_at
                     )
                     VALUES (
                        ?, ?, 'host', 0, UTC_TIMESTAMP()
                     )",
                    [$gameId, $userId]
                );

                return self::buildState(
                    $connection,
                    self::getRoom($connection, $gameId),
                    $userId
                );
            }
        );
    }

    // Join an existing room using its invitation code.
    public static function join(
        int $userId,
        string $code
    ): array {

        $code = self::normalizeRoomCode($code);

        return Database::transaction(
            function (PDO $connection) use (
                $userId,
                $code
            ): array {

                self::validatePlayer(
                    $connection,
                    $userId
                );

                $gameId = self::query(
                    $connection,
                    'SELECT id
                     FROM collaborative_games
                     WHERE room_code = ?
                     FOR UPDATE',
                    [$code]
                )->fetchColumn();

                if (!$gameId) {

                    throw new CollaborationException(
                        'Room code was not found.',
                        404
                    );
                }

                $gameId = (int) $gameId;

                $room = self::getRoom(
                    $connection,
                    $gameId,
                    true
                );

                $existing = self::query(
                    $connection,
                    'SELECT user_id
                     FROM collaborative_members
                     WHERE game_id = ?
                       AND user_id = ?
                     FOR UPDATE',
                    [$gameId, $userId]
                )->fetchColumn();

                // Existing members can reopen their rooms.
                if ($existing) {

                    return self::buildState(
                        $connection,
                        $room,
                        $userId
                    );
                }

                if ($room['status'] !== 'waiting') {

                    throw new CollaborationException(
                        'This room is no longer accepting players.',
                        409
                    );
                }

                $members = self::query(
                    $connection,
                    'SELECT user_id
                     FROM collaborative_members
                     WHERE game_id = ?
                     FOR UPDATE',
                    [$gameId]
                )->fetchAll();

                if (count($members) >= self::MAX_PLAYERS) {

                    throw new CollaborationException(
                        'This room is full.',
                        409
                    );
                }

                self::query(
                    $connection,
                    "INSERT INTO collaborative_members (
                        game_id,
                        user_id,
                        member_role,
                        moves_made,
                        last_seen_at
                     )
                     VALUES (
                        ?, ?, 'player', 0, UTC_TIMESTAMP()
                     )",
                    [$gameId, $userId]
                );

                return self::buildState(
                    $connection,
                    $room,
                    $userId
                );
            }
        );
    }

    // Retrieve the current room state for an authorized member.
    public static function state(
        int $userId,
        int $gameId
    ): array {

        return Database::transaction(
            function (PDO $connection) use (
                $userId,
                $gameId
            ): array {

                self::validatePlayer(
                    $connection,
                    $userId
                );

                $room = self::getRoom(
                    $connection,
                    $gameId,
                    true
                );

                self::requireMember(
                    $connection,
                    $gameId,
                    $userId
                );

                self::query(
                    $connection,
                    'UPDATE collaborative_members
                     SET last_seen_at = UTC_TIMESTAMP()
                     WHERE game_id = ?
                       AND user_id = ?',
                    [$gameId, $userId]
                );

                return self::buildState(
                    $connection,
                    $room,
                    $userId
                );
            }
        );
    }

    // Start the puzzle once enough players have joined.
    public static function start(
        int $userId,
        int $gameId
    ): array {

        return Database::transaction(
            function (PDO $connection) use (
                $userId,
                $gameId
            ): array {

                self::validatePlayer(
                    $connection,
                    $userId
                );

                $room = self::getRoom(
                    $connection,
                    $gameId,
                    true
                );

                self::requireMember(
                    $connection,
                    $gameId,
                    $userId
                );

                self::requireHost($room, $userId);

                if ($room['status'] !== 'waiting') {

                    throw new CollaborationException(
                        'This room has already started or ended.',
                        409
                    );
                }

                $members = self::getMembers(
                    $connection,
                    $gameId
                );

                $activeMembers = array_filter(
                    $members,
                    fn ($member) =>
                        $member['account_status'] === 'active'
                );

                if (
                    count($activeMembers) <
                    self::MIN_PLAYERS
                ) {

                    throw new CollaborationException(
                        'At least two active players are required.',
                        409
                    );
                }

                self::query(
                    $connection,
                    "UPDATE collaborative_games
                     SET status = 'playing',
                         state_version = state_version + 1
                     WHERE id = ?",
                    [$gameId]
                );

                return self::buildState(
                    $connection,
                    self::getRoom($connection, $gameId),
                    $userId
                );
            }
        );
    }

    // Reject moves based on an outdated shared board.
    public static function validateVersion(
        int $expected,
        int $current
    ): void {

        if ($expected < 0 || $current < 0) {

            throw new InvalidArgumentException(
                'Invalid state version.'
            );
        }

        if ($expected !== $current) {

            throw new CollaborationException(
                'The board has changed. Refresh and try again.',
                409
            );
        }
    }

    // Apply one legal move to the shared board.
    public static function move(
        int $userId,
        int $gameId,
        int $expectedVersion,
        int $fromIndex
    ): array {

        return Database::transaction(
            function (PDO $connection) use (
                $userId,
                $gameId,
                $expectedVersion,
                $fromIndex
            ): array {

                self::validatePlayer(
                    $connection,
                    $userId
                );

                $room = self::getRoom(
                    $connection,
                    $gameId,
                    true
                );

                self::requireMember(
                    $connection,
                    $gameId,
                    $userId
                );

                if ($room['status'] !== 'playing') {

                    throw new CollaborationException(
                        'This puzzle is not active.',
                        409
                    );
                }

                self::validateVersion(
                    $expectedVersion,
                    (int) $room['state_version']
                );

                $size = (int) $room['board_size'];

                $board = json_decode(
                    $room['current_board'],
                    true,
                    512,
                    JSON_THROW_ON_ERROR
                );

                if (
                    $fromIndex < 0 ||
                    $fromIndex >= $size * $size
                ) {

                    throw new InvalidArgumentException(
                        'Invalid tile position.'
                    );
                }

                $emptyIndex = array_search(
                    0,
                    $board,
                    true
                );

                if ($emptyIndex === false) {

                    throw new RuntimeException(
                        'The saved puzzle board is invalid.'
                    );
                }

                $distance =
                    abs(
                        intdiv($fromIndex, $size) -
                        intdiv($emptyIndex, $size)
                    ) +
                    abs(
                        ($fromIndex % $size) -
                        ($emptyIndex % $size)
                    );

                if ($distance !== 1) {

                    throw new CollaborationException(
                        'That tile cannot be moved.',
                        422
                    );
                }

                // Swap the selected tile with the empty space.
                $board[$emptyIndex] = $board[$fromIndex];

                $board[$fromIndex] = 0;

                $completed = Gameplay::isSolved(
                    $board,
                    $size
                );

                self::query(
                    $connection,
                    'UPDATE collaborative_games
                     SET current_board = ?,
                         state_version = state_version + 1,
                         moves = moves + 1,
                         status = ?,
                         completed_at = ?
                     WHERE id = ?',
                    [
                        json_encode(
                            $board,
                            JSON_THROW_ON_ERROR
                        ),
                        $completed
                            ? 'completed'
                            : 'playing',
                        $completed
                            ? gmdate('Y-m-d H:i:s')
                            : null,
                        $gameId
                    ]
                );

                self::query(
                    $connection,
                    'UPDATE collaborative_members
                     SET moves_made = moves_made + 1,
                         last_seen_at = UTC_TIMESTAMP()
                     WHERE game_id = ?
                       AND user_id = ?',
                    [$gameId, $userId]
                );

                if ($completed) {

                    // Lock and reward contributors in a consistent order.
                    $contributors = self::query(
                        $connection,
                        "SELECT m.user_id
                         FROM collaborative_members m
                         INNER JOIN users u
                             ON u.id = m.user_id
                         WHERE m.game_id = ?
                           AND m.moves_made > 0
                           AND u.account_status = 'active'
                         ORDER BY m.user_id ASC",
                        [$gameId]
                    )->fetchAll(PDO::FETCH_COLUMN);

                    foreach ($contributors as $contributor) {

                        Rewards::awardCollaborativeCompletion(
                            $connection,
                            (int) $contributor,
                            $gameId
                        );
                    }
                }

                return self::buildState(
                    $connection,
                    self::getRoom($connection, $gameId),
                    $userId
                );
            }
        );
    }

    // Allow the host to close an unfinished room.
    public static function abandon(
        int $userId,
        int $gameId
    ): array {

        return Database::transaction(
            function (PDO $connection) use (
                $userId,
                $gameId
            ): array {

                self::validatePlayer(
                    $connection,
                    $userId
                );

                $room = self::getRoom(
                    $connection,
                    $gameId,
                    true
                );

                self::requireMember(
                    $connection,
                    $gameId,
                    $userId
                );

                self::requireHost($room, $userId);

                if (
                    !in_array(
                        $room['status'],
                        ['waiting', 'playing'],
                        true
                    )
                ) {

                    throw new CollaborationException(
                        'This room has already ended.',
                        409
                    );
                }

                self::query(
                    $connection,
                    "UPDATE collaborative_games
                     SET status = 'abandoned',
                         state_version = state_version + 1
                     WHERE id = ?",
                    [$gameId]
                );

                return self::buildState(
                    $connection,
                    self::getRoom($connection, $gameId),
                    $userId
                );
            }
        );
    }

    // Retrieve rooms that the current player has joined.
    public static function getHistory(
        int $userId
    ): array {

        $connection = Database::connect();

        self::validatePlayer(
            $connection,
            $userId
        );

        return self::query(
            $connection,
            'SELECT
                g.id,
                g.room_code,
                g.host_id,
                g.status,
                g.moves,
                g.created_at,
                g.completed_at,
                p.board_size,
                p.theme,
                p.difficulty,
                m.member_role,
                m.moves_made
             FROM collaborative_members m
             INNER JOIN collaborative_games g
                 ON g.id = m.game_id
             INNER JOIN puzzle_configurations p
                 ON p.id = g.puzzle_id
             WHERE m.user_id = ?
             ORDER BY g.id DESC
             LIMIT 100',
            [$userId]
        )->fetchAll();
    }
}