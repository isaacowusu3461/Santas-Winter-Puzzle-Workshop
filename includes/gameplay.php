<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/adaptive-difficulty.php';
require_once __DIR__ . '/rewards.php';
require_once __DIR__ . '/magic.php';
require_once __DIR__ . '/challenges.php';
require_once __DIR__ . '/predictive-analytics.php';

// Handle errors that can safely be returned to the player.
class GameplayException extends RuntimeException
{
    public function __construct(
        string $message,
        public int $httpStatus = 400
    ) {
        parent::__construct($message);
    }
}

// Manage authenticated puzzle sessions.
final class Gameplay
{
    private const BOARD_SIZES = [3, 4, 6, 8, 10];

    private const THEMES = [
        'workshop',
        'village',
        'winter'
    ];

    private const VISUAL_MODES = [
        'numbers',
        'image',
        'combined'
    ];

    // Create the solved version of a puzzle.
    public static function createSolvedBoard(int $size): array
    {
        if (!in_array($size, self::BOARD_SIZES, true)) {
            throw new GameplayException('Invalid board size.');
        }

        $board = range(1, $size * $size - 1);
        $board[] = 0;

        return $board;
    }

    // Make sure every tile appears exactly once.
    public static function isValidBoard(
        array $board,
        int $size
    ): bool {
        if (!in_array($size, self::BOARD_SIZES, true)) {
            return false;
        }

        if (
            !array_is_list($board) ||
            count($board) !== $size * $size
        ) {
            return false;
        }

        foreach ($board as $tile) {
            if (!is_int($tile)) {
                return false;
            }
        }

        $sorted = $board;

        sort($sorted, SORT_NUMERIC);

        return $sorted === range(0, $size * $size - 1);
    }

    // Check whether a puzzle has been completed.
    public static function isSolved(
        array $board,
        int $size
    ): bool {
        return $board === self::createSolvedBoard($size);
    }

    // Count inversions to determine puzzle solvability.
    public static function countInversions(array $board): int
    {
        $inversions = 0;
        $length = count($board);

        for ($i = 0; $i < $length; $i++) {

            if ($board[$i] === 0) {
                continue;
            }

            for ($j = $i + 1; $j < $length; $j++) {

                if (
                    $board[$j] !== 0 &&
                    $board[$i] > $board[$j]
                ) {
                    $inversions++;
                }
            }
        }

        return $inversions;
    }

    // Check whether the board can reach its solved state.
    public static function isSolvable(
        array $board,
        int $size
    ): bool {
        if (!self::isValidBoard($board, $size)) {
            return false;
        }

        $inversions = self::countInversions($board);

        if ($size % 2 !== 0) {
            return $inversions % 2 === 0;
        }

        $blank = array_search(0, $board, true);

        $blankRowFromBottom =
            $size - intdiv($blank, $size);

        return (
            $inversions + $blankRowFromBottom
        ) % 2 === 1;
    }

    // Find all tiles adjacent to the empty space.
    public static function getLegalMoves(
        array $board,
        int $size
    ): array {
        $blank = array_search(0, $board, true);

        if ($blank === false) {
            return [];
        }

        $row = intdiv($blank, $size);
        $column = $blank % $size;

        $moves = [];

        if ($row > 0) {
            $moves[] = $blank - $size;
        }

        if ($row < $size - 1) {
            $moves[] = $blank + $size;
        }

        if ($column > 0) {
            $moves[] = $blank - 1;
        }

        if ($column < $size - 1) {
            $moves[] = $blank + 1;
        }

        return $moves;
    }

    // Determine whether a selected tile can move.
    public static function canMove(
        array $board,
        int $size,
        int $index
    ): bool {
        return in_array(
            $index,
            self::getLegalMoves($board, $size),
            true
        );
    }

    // Move a tile into the empty space.
    public static function moveTile(
        array $board,
        int $size,
        int $index
    ): array {
        if (!self::canMove($board, $size, $index)) {
            throw new GameplayException('Invalid tile move.');
        }

        $blank = array_search(0, $board, true);

        $board[$blank] = $board[$index];
        $board[$index] = 0;

        return $board;
    }

    // Generate a solvable puzzle using legal moves.
    public static function generateBoard(
        int $size,
        ?int $steps = null
    ): array {
        $board = self::createSolvedBoard($size);

        $steps = $steps ?? $size * $size * 10;

        if ($steps < 1 || $steps > 10000) {
            throw new GameplayException(
                'Invalid shuffle step count.'
            );
        }

        $previousBlank = null;

        for ($i = 0; $i < $steps; $i++) {

            $blank = array_search(0, $board, true);

            $moves = self::getLegalMoves(
                $board,
                $size
            );

            // Avoid immediately reversing the previous move.
            if ($previousBlank !== null) {

                $filtered = array_values(
                    array_filter(
                        $moves,
                        fn ($index) =>
                            $index !== $previousBlank
                    )
                );

                if (!empty($filtered)) {
                    $moves = $filtered;
                }
            }

            $selected = $moves[
                random_int(0, count($moves) - 1)
            ];

            $board = self::moveTile(
                $board,
                $size,
                $selected
            );

            $previousBlank = $blank;
        }

        // Do not return a puzzle that is already solved.
        if (self::isSolved($board, $size)) {

            $moves = self::getLegalMoves(
                $board,
                $size
            );

            $board = self::moveTile(
                $board,
                $size,
                $moves[0]
            );
        }

        return $board;
    }

    // Calculate how far the tiles are from their goals.
    public static function manhattanDistance(
        array $board,
        int $size
    ): int {
        $distance = 0;

        foreach ($board as $index => $tile) {

            if ($tile === 0) {
                continue;
            }

            $target = $tile - 1;

            $distance += abs(
                intdiv($index, $size) -
                intdiv($target, $size)
            );

            $distance += abs(
                ($index % $size) -
                ($target % $size)
            );
        }

        return $distance;
    }

    // Find a useful legal move for the hint system.
    public static function findHint(
        array $board,
        int $size
    ): ?int {
        $bestIndex = null;
        $bestDistance = PHP_INT_MAX;

        foreach (
            self::getLegalMoves($board, $size)
            as $index
        ) {

            $candidate = self::moveTile(
                $board,
                $size,
                $index
            );

            $distance = self::manhattanDistance(
                $candidate,
                $size
            );

            if ($distance < $bestDistance) {
                $bestDistance = $distance;
                $bestIndex = $index;
            }
        }

        return $bestIndex;
    }

    // Convert database JSON into a PHP board.
    private static function decodeBoard(string $json): array
    {
        return json_decode(
            $json,
            true,
            512,
            JSON_THROW_ON_ERROR
        );
    }

    // Convert a board into JSON for database storage.
    private static function encodeBoard(array $board): string
    {
        return json_encode(
            array_values($board),
            JSON_THROW_ON_ERROR
        );
    }

    // Execute a prepared statement using the current connection.
    private static function query(
        PDO $connection,
        string $sql,
        array $parameters = []
    ): PDOStatement {
        $statement = $connection->prepare($sql);

        $statement->execute($parameters);

        return $statement;
    }

    // Verify that the player still has an active account.
    private static function lockPlayer(
        PDO $connection,
        int $userId
    ): void {
        $player = self::query(
            $connection,
            'SELECT id
             FROM users
             WHERE id = ?
             AND account_status = ?
             FOR UPDATE',
            [$userId, 'active']
        )->fetch();

        if (!$player) {
            throw new GameplayException(
                'Your account is unavailable.',
                401
            );
        }
    }

    // Lock competitive players in a consistent order.
    private static function lockChallengePlayers(
        PDO $connection,
        int $userId,
        int $challengeId
    ): void {
        $challenge = self::query(
            $connection,
            'SELECT creator_id, receiver_id
             FROM challenges
             WHERE id = ?
             AND (creator_id = ? OR receiver_id = ?)',
            [$challengeId, $userId, $userId]
        )->fetch();

        if (!$challenge) {
            throw new GameplayException(
                'Challenge not found.',
                404
            );
        }

        $players = [
            (int) $challenge['creator_id'],
            (int) $challenge['receiver_id']
        ];

        sort($players, SORT_NUMERIC);

        foreach ($players as $playerId) {
            self::lockPlayer(
                $connection,
                $playerId
            );
        }
    }

    // Retrieve a game owned by the authenticated player.
    private static function getSession(
        PDO $connection,
        int $userId,
        int $sessionId,
        bool $lock = false
    ): array {
        $sql = '
            SELECT *
            FROM game_sessions
            WHERE id = ?
            AND user_id = ?
        ';

        if ($lock) {
            $sql .= ' FOR UPDATE';
        }

        $session = self::query(
            $connection,
            $sql,
            [$sessionId, $userId]
        )->fetch();

        if (!$session) {
            throw new GameplayException(
                'Game session not found.',
                404
            );
        }

        return $session;
    }

    // Retrieve the current server-owned puzzle board.
    private static function getCurrentBoard(
        PDO $connection,
        array $session
    ): array {
        $latest = self::query(
            $connection,
            'SELECT board_after
             FROM game_moves
             WHERE session_id = ?
             ORDER BY sequence_number DESC
             LIMIT 1',
            [$session['id']]
        )->fetch();

        if ($latest) {
            return self::decodeBoard(
                $latest['board_after']
            );
        }

        return self::decodeBoard(
            $session['initial_board']
        );
    }

    // Determine the last recorded action sequence.
    private static function getSequence(
        PDO $connection,
        int $sessionId
    ): int {
        $result = self::query(
            $connection,
            'SELECT COALESCE(
                MAX(sequence_number), 0
             ) AS sequence_number
             FROM game_moves
             WHERE session_id = ?',
            [$sessionId]
        )->fetch();

        return (int) $result['sequence_number'];
    }

    // Calculate elapsed time using server timestamps.
    private static function getElapsedMs(array $session): int
    {
        if ($session['status'] !== 'playing') {
            return (int) $session['elapsed_ms'];
        }

        $startedAt = new DateTimeImmutable(
            $session['started_at'],
            new DateTimeZone('UTC')
        );

        $started = (float) $startedAt->format('U.u');

        $elapsed = (int) floor(
            (microtime(true) - $started) * 1000
        );

        return max(
            0,
            (int) $session['elapsed_ms'],
            $elapsed
        );
    }

    // Retrieve the assistance settings for an existing session.
    private static function getSessionSettings(
        array $session
    ): array {
        return AdaptiveDifficulty::getSettings(
            $session['difficulty'],
            (int) $session['board_size']
        );
    }

    // Prepare the public game state expected by JavaScript.
    private static function buildState(
        PDO $connection,
        array $session,
        ?int $hintIndex = null
    ): array {
        $settings = self::getSessionSettings($session);

        $hintsUsed = (int) $session['hints_used'];
        $undosUsed = (int) $session['undos_used'];

        return [
            // Recover saved rewards even when a request is retried.
            'rewards' => $session['status'] === 'completed'
                ? Rewards::getSessionRewards(
                    $connection,
                    (int) $session['user_id'],
                    (int) $session['id']
                )
                : null,

            'id' => (int) $session['id'],

            'challenge_id' =>
                $session['challenge_id'] === null
                    ? null
                    : (int) $session['challenge_id'],

            'client_session_id' =>
                $session['client_session_id'],

            'board_size' =>
                (int) $session['board_size'],

            'theme' => $session['theme'],

            'visual_mode' => $session['visual_mode'],

            'difficulty' => $session['difficulty'],

            'status' => $session['status'],

            'initial_board' => self::decodeBoard(
                $session['initial_board']
            ),

            'board' => self::getCurrentBoard(
                $connection,
                $session
            ),

            'moves' => (int) $session['moves'],

            'invalid_moves' =>
                (int) $session['invalid_moves'],

            'hints_used' => $hintsUsed,

            'undos_used' => $undosUsed,

            'max_hints' => $settings['max_hints'],

            'max_undos' => $settings['max_undos'],

            'hints_remaining' => max(
                0,
                $settings['max_hints'] - $hintsUsed
            ),

            'undos_remaining' => max(
                0,
                $settings['max_undos'] - $undosUsed
            ),

            'elapsed_ms' =>
                self::getElapsedMs($session),

            'sequence' => self::getSequence(
                $connection,
                (int) $session['id']
            ),

            'score' => (int) $session['score'],

            'difficulty_reason' =>
                $session['difficulty_reason'],

            'end_reason' => $session['end_reason'],

            'magic_balance' => Magic::getBalance(
                $connection,
                (int) $session['user_id']
            ),

            'magic_used' => (int) $session['magic_used'],

            'hint_index' => $hintIndex
        ];
    }

    // Finish a game without accepting client-supplied results.
    private static function finishSession(
        PDO $connection,
        array $session,
        string $status,
        string $reason,
        array $board
    ): void {
        $elapsed = self::getElapsedMs($session);

        $score = 0;

        if ($status === 'completed') {

            $score = max(
                0,
                1000
                - (int) $session['moves'] * 2
                - (int) $session['hints_used'] * 25
                - (int) $session['undos_used'] * 15
                - intdiv($elapsed, 1000)
            );
        }

        self::query(
            $connection,
            'UPDATE game_sessions
             SET status = ?,
                 final_board = ?,
                 elapsed_ms = ?,
                 score = ?,
                 ended_at = UTC_TIMESTAMP(),
                 end_reason = ?
             WHERE id = ?
             AND status = ?',
            [
                $status,
                self::encodeBoard($board),
                $elapsed,
                $score,
                $reason,
                $session['id'],
                'playing'
            ]
        );
    }

    // Abandon unfinished sessions before starting a new game.
    private static function abandonExistingGames(
        PDO $connection,
        int $userId,
        string $reason
    ): void {
        $sessions = self::query(
            $connection,
            'SELECT *
             FROM game_sessions
             WHERE user_id = ?
             AND status = ?
             FOR UPDATE',
            [$userId, 'playing']
        )->fetchAll();

        foreach ($sessions as $session) {

            $board = self::getCurrentBoard(
                $connection,
                $session
            );

            self::finishSession(
                $connection,
                $session,
                'abandoned',
                $reason,
                $board
            );
        }
    }

    // Validate the settings submitted when starting a game.
    private static function validateConfiguration(
        array $data
    ): void {
        if (
            !isset($data['board_size']) ||
            !is_int($data['board_size']) ||
            !in_array(
                $data['board_size'],
                self::BOARD_SIZES,
                true
            )
        ) {
            throw new GameplayException(
                'Invalid board size.'
            );
        }

        if (
            !in_array(
                $data['theme'] ?? null,
                self::THEMES,
                true
            )
        ) {
            throw new GameplayException(
                'Invalid puzzle theme.'
            );
        }

        if (
            !in_array(
                $data['visual_mode'] ?? null,
                self::VISUAL_MODES,
                true
            )
        ) {
            throw new GameplayException(
                'Invalid visual mode.'
            );
        }

        $challengeId = $data['challenge_id'] ?? null;

        if (
            $challengeId !== null &&
            (!is_int($challengeId) || $challengeId < 1)
        ) {
            throw new GameplayException(
                'Invalid challenge identifier.'
            );
        }

        if (
            $challengeId !== null &&
            ($data['reason'] ?? 'new-game') !== 'new-game'
        ) {
            throw new GameplayException(
                'Competitive puzzles use fixed settings.'
            );
        }

        $clientId = $data['client_session_id'] ?? null;

        if (
            !is_string($clientId) ||
            !preg_match(
                '/^[a-zA-Z0-9_-]{8,100}$/',
                $clientId
            )
        ) {
            throw new GameplayException(
                'Invalid client session identifier.'
            );
        }

        // Validate why the new attempt is being created.
        $reason = $data['reason'] ?? 'new-game';

        if (
            !in_array(
                $reason,
                ['new-game', 'reset', 'size-change'],
                true
            )
        ) {
            throw new GameplayException(
                'Invalid game start reason.'
            );
        }

        // A reset must reference an existing server session.
        if ($reason === 'reset') {

            $resetFrom = $data['reset_from'] ?? null;

            if (
                !is_int($resetFrom) ||
                $resetFrom < 1
            ) {
                throw new GameplayException(
                    'Invalid reset session.'
                );
            }

        } elseif (isset($data['reset_from'])) {

            throw new GameplayException(
                'Reset session is only allowed for a reset.'
            );
        }
    }

    // Create a new authenticated game.
    public static function start(
        int $userId,
        array $data
    ): array {
        self::validateConfiguration($data);

        return Database::transaction(
            function (PDO $connection) use (
                $userId,
                $data
            ) {

                // Competitive starts follow the same player locking order.
                $requestedChallenge = $data['challenge_id'] ?? null;

                if ($requestedChallenge !== null) {
                    self::lockChallengePlayers(
                        $connection,
                        $userId,
                        $requestedChallenge
                    );
                } else {
                    self::lockPlayer(
                        $connection,
                        $userId
                    );
                }

                // Return the existing game when a start is retried.
                $existing = self::query(
                    $connection,
                    'SELECT *
                     FROM game_sessions
                     WHERE client_session_id = ?
                     FOR UPDATE',
                    [$data['client_session_id']]
                )->fetch();

                if ($existing) {

                    if (
                        (int) $existing['user_id']
                        !== $userId
                    ) {
                        throw new GameplayException(
                            'Session identifier unavailable.',
                            409
                        );
                    }

                    if (
                        (int) $existing['board_size']
                            !== $data['board_size'] ||
                        $existing['theme']
                            !== $data['theme'] ||
                        $existing['visual_mode']
                            !== $data['visual_mode']
                    ) {
                        throw new GameplayException(
                            'Session identifier already used.',
                            409
                        );
                    }

                    $existingChallenge =
                        $existing['challenge_id'] === null
                            ? null
                            : (int) $existing['challenge_id'];

                    if (
                        $existingChallenge !==
                        ($data['challenge_id'] ?? null)
                    ) {
                        throw new GameplayException(
                            'Session identifier already used.',
                            409
                        );
                    }

                    if (($data['reason'] ?? '') === 'reset') {

                        $original = self::getSession(
                            $connection,
                            $userId,
                            $data['reset_from'],
                            true
                        );

                        if (
                            (int) $existing['puzzle_id']
                            !== (int) $original['puzzle_id']
                        ) {
                            throw new GameplayException(
                                'Session identifier already used.',
                                409
                            );
                        }
                    }

                    return self::buildState(
                        $connection,
                        $existing
                    );
                }

                $size = $data['board_size'];
                $theme = $data['theme'];
                $visualMode = $data['visual_mode'];

                $startReason =
                    $data['reason'] ?? 'new-game';

                $challengeId = $data['challenge_id'] ?? null;

                // Only newly generated individual puzzles receive predictions.
                $prediction = null;

                if ($challengeId !== null) {

                    try {

                        $challenge = Challenges::getPlayable(
                            $connection,
                            $userId,
                            $challengeId
                        );

                    } catch (DomainException $error) {

                        throw new GameplayException(
                            $error->getMessage(),
                            409
                        );
                    }

                    if (
                        (int) $challenge['board_size'] !== $size ||
                        $challenge['theme'] !== $theme ||
                        $visualMode !== 'numbers'
                    ) {
                        throw new GameplayException(
                            'Challenge settings cannot be changed.',
                            409
                        );
                    }

                    $puzzleId = (int) $challenge['puzzle_id'];

                    $difficulty = $challenge['difficulty'];

                    $reason =
                        'Competitive challenge: fixed puzzle and difficulty.';

                    $board = self::decodeBoard(
                        $challenge['initial_board']
                    );

                    if (
                        !self::isSolvable($board, $size) ||
                        self::isSolved($board, $size)
                    ) {
                        throw new GameplayException(
                            'Challenge puzzle unavailable.',
                            409
                        );
                    }

                    self::abandonExistingGames(
                        $connection,
                        $userId,
                        'new-game'
                    );

                } elseif ($startReason === 'reset') {

                    // Restore the original server-owned puzzle.
                    $original = self::getSession(
                        $connection,
                        $userId,
                        $data['reset_from'],
                        true
                    );

                    if ($original['challenge_id'] !== null) {
                        throw new GameplayException(
                            'Restart competitive puzzles from Challenges.',
                            409
                        );
                    }

                    if (
                        (int) $original['board_size'] !== $size ||
                        $original['theme'] !== $theme ||
                        $original['visual_mode'] !== $visualMode
                    ) {
                        throw new GameplayException(
                            'Reset settings must match the original puzzle.'
                        );
                    }

                    $puzzleId =
                        (int) $original['puzzle_id'];

                    $difficulty =
                        $original['difficulty'];

                    $reason =
                        $original['difficulty_reason'];

                    $board = self::decodeBoard(
                        $original['initial_board']
                    );

                    if (
                        !self::isSolvable($board, $size) ||
                        self::isSolved($board, $size)
                    ) {
                        throw new GameplayException(
                            'The original puzzle is unavailable.',
                            409
                        );
                    }

                    // Reset keeps the original difficulty and board.
                    self::abandonExistingGames(
                        $connection,
                        $userId,
                        'reset'
                    );

                } else {

                    // Retrieve only completed individual gameplay sessions.
                    $recentGames = PredictiveAnalytics::getSourceGames(
                        $connection,
                        $userId
                    );

                    // Predict difficulty before generating the next board.
                    $prediction = PredictiveAnalytics::predict(
                        $recentGames,
                        $size
                    );

                    $decision = $prediction;

                    $difficulty =
                        $decision['difficulty'];

                    $reason =
                        $decision['reason'];

                    $shuffleSteps =
                        $decision['shuffle_steps'];

                    // Generate a solvable board using adaptive settings.
                    $board = self::generateBoard(
                        $size,
                        $shuffleSteps
                    );

                    $solution = self::createSolvedBoard(
                        $size
                    );

                    self::abandonExistingGames(
                        $connection,
                        $userId,
                        $startReason
                    );

                    // Store the server-generated puzzle configuration.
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
                            self::encodeBoard($board),
                            self::encodeBoard($solution),
                            $shuffleSteps
                        ]
                    );

                    $puzzleId = (int)
                        $connection->lastInsertId();
                }

                // Create the gameplay session.
                self::query(
                    $connection,
                    'INSERT INTO game_sessions (
                        client_session_id,
                        user_id,
                        puzzle_id,
                        challenge_id,
                        board_size,
                        theme,
                        visual_mode,
                        difficulty,
                        status,
                        initial_board,
                        difficulty_reason,
                        started_at
                     ) VALUES (
                        ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?,
                        UTC_TIMESTAMP()
                     )',
                    [
                        $data['client_session_id'],
                        $userId,
                        $puzzleId,
                        $challengeId,
                        $size,
                        $theme,
                        $visualMode,
                        $difficulty,
                        'playing',
                        self::encodeBoard($board),
                        $reason
                    ]
                );

                $sessionId = (int)
                    $connection->lastInsertId();

                // Save the prediction before returning the playable board.
                if ($prediction !== null) {

                    PredictiveAnalytics::savePrediction(
                        $connection,
                        $userId,
                        $sessionId,
                        $prediction
                    );
                }

                $session = self::getSession(
                    $connection,
                    $userId,
                    $sessionId
                );

                return self::buildState(
                    $connection,
                    $session
                );
            }
        );
    }

    // Rebuild the undo history from accepted server actions.
    private static function getUndoBoard(
        PDO $connection,
        array $session
    ): ?array {
        $history = [];

        $current = self::decodeBoard(
            $session['initial_board']
        );

        $actions = self::query(
            $connection,
            'SELECT action_type, board_after
             FROM game_moves
             WHERE session_id = ?
             ORDER BY sequence_number ASC',
            [$session['id']]
        )->fetchAll();

        foreach ($actions as $action) {

            if ($action['action_type'] === 'move') {

                $history[] = $current;

            } elseif (
                $action['action_type'] === 'undo'
            ) {

                array_pop($history);
            }

            $current = self::decodeBoard(
                $action['board_after']
            );
        }

        return empty($history)
            ? null
            : $history[count($history) - 1];
    }

    // Record an authenticated gameplay action.
    public static function record(
        int $userId,
        array $data
    ): array {
        $sessionId = $data['session_id'] ?? null;
        $sequence = $data['sequence'] ?? null;
        $type = $data['type'] ?? null;

        if (
            !is_int($sessionId) ||
            $sessionId < 1 ||
            !is_int($sequence) ||
            $sequence < 1
        ) {
            throw new GameplayException(
                'Invalid session or action sequence.'
            );
        }

        if (
            !in_array(
                $type,
                ['move', 'invalid', 'hint', 'undo', 'magic', 'magic_move'],
                true
            )
        ) {
            throw new GameplayException(
                'Unsupported gameplay action.'
            );
        }

        return Database::transaction(
            function (PDO $connection) use (
                $userId,
                $sessionId,
                $sequence,
                $type,
                $data
            ) {

                // Read the session association before acquiring player locks.
                $sessionReference = self::query(
                    $connection,
                    'SELECT challenge_id
                     FROM game_sessions
                     WHERE id = ?
                     AND user_id = ?',
                    [$sessionId, $userId]
                )->fetch();

                if (!$sessionReference) {
                    throw new GameplayException(
                        'Game session not found.',
                        404
                    );
                }

                if ($sessionReference['challenge_id'] !== null) {
                    self::lockChallengePlayers(
                        $connection,
                        $userId,
                        (int) $sessionReference['challenge_id']
                    );
                } else {
                    self::lockPlayer(
                        $connection,
                        $userId
                    );
                }

                $session = self::getSession(
                    $connection,
                    $userId,
                    $sessionId,
                    true
                );

                // Check whether this action was already recorded.
                $duplicate = self::query(
                    $connection,
                    'SELECT *
                     FROM game_moves
                     WHERE session_id = ?
                     AND sequence_number = ?',
                    [$sessionId, $sequence]
                )->fetch();

                if ($duplicate) {

                    $magicKey =
                        "magic:spend:$userId:$sessionId:$sequence";

                    $magicTransaction = self::query(
                        $connection,
                        'SELECT reason FROM magic_transactions
                         WHERE user_id = ?
                         AND transaction_key = ?',
                        [$userId, $magicKey]
                    )->fetch();

                    $wasMagicMove = $magicTransaction &&
                        $magicTransaction['reason'] === 'Magic move';

                    if (
                        ($type === 'magic_move' && !$wasMagicMove) ||
                        ($type === 'move' && $wasMagicMove)
                    ) {
                        throw new GameplayException(
                            'Action sequence already used.',
                            409
                        );
                    }


                    if (
                        $duplicate['action_type'] !==
                            ($type === 'magic_move' ? 'move' : $type)
                    ) {
                        throw new GameplayException(
                            'Action sequence already used.',
                            409
                        );
                    }

                    if (
                        $type === 'move' &&
                        (int) $duplicate['from_index']
                            !== ($data['index'] ?? null)
                    ) {
                        throw new GameplayException(
                            'Action sequence already used.',
                            409
                        );
                    }

                    $hintIndex = in_array($type, ['hint', 'magic'], true)
                        ? (int) $duplicate['from_index']
                        : null;

                    return self::buildState(
                        $connection,
                        $session,
                        $hintIndex
                    );
                }

                if ($session['status'] !== 'playing') {
                    throw new GameplayException(
                        'This game is no longer active.',
                        409
                    );
                }

                if ($session['challenge_id'] !== null) {

                    try {

                        Challenges::assertActive(
                            $connection,
                            $userId,
                            (int) $session['challenge_id']
                        );

                    } catch (DomainException $error) {

                        throw new GameplayException(
                            $error->getMessage(),
                            409
                        );
                    }

                    if (in_array(
                        $type,
                        ['magic', 'magic_move'],
                        true
                    )) {
                        throw new GameplayException(
                            'Magic is disabled during challenges.',
                            409
                        );
                    }
                }

                $lastSequence = self::getSequence(
                    $connection,
                    $sessionId
                );

                if ($sequence !== $lastSequence + 1) {
                    throw new GameplayException(
                        'Incorrect action sequence.',
                        409
                    );
                }

                $board = self::getCurrentBoard(
                    $connection,
                    $session
                );

                $size = (int) $session['board_size'];

                // Use the difficulty selected when the game started.
                $settings = self::getSessionSettings(
                    $session
                );

                $tileValue = null;
                $fromIndex = null;
                $toIndex = null;
                $hintIndex = null;

                $moves = (int) $session['moves'];

                $invalidMoves =
                    (int) $session['invalid_moves'];

                $hintsUsed =
                    (int) $session['hints_used'];

                $undosUsed =
                    (int) $session['undos_used'];

                $magicUsed = (int) $session['magic_used'];

                $storedType = $type;

                switch ($type) {

                    case 'move':

                        $index = $data['index'] ?? null;

                        if (
                            !is_int($index) ||
                            !self::canMove(
                                $board,
                                $size,
                                $index
                            )
                        ) {
                            throw new GameplayException(
                                'Invalid tile move.'
                            );
                        }

                        $tileValue = $board[$index];

                        $fromIndex = $index;

                        $toIndex = array_search(
                            0,
                            $board,
                            true
                        );

                        $board = self::moveTile(
                            $board,
                            $size,
                            $index
                        );

                        $moves++;

                        break;

                    case 'invalid':

                        $invalidMoves++;

                        break;

                    case 'hint':

                        // Enforce the difficulty-specific hint limit.
                        if (
                            $hintsUsed >=
                            $settings['max_hints']
                        ) {
                            throw new GameplayException(
                                'No hints remaining.',
                                409
                            );
                        }

                        $hintIndex = self::findHint(
                            $board,
                            $size
                        );

                        if ($hintIndex === null) {
                            throw new GameplayException(
                                'No hint is available.',
                                409
                            );
                        }

                        $tileValue = $board[$hintIndex];

                        // Save the hint index for duplicate recovery.
                        $fromIndex = $hintIndex;

                        $toIndex = array_search(
                            0,
                            $board,
                            true
                        );

                        $hintsUsed++;

                        break;

                    case 'magic':
                    case 'magic_move':

                        $hintIndex = self::findHint(
                            $board,
                            $size
                        );

                        if ($hintIndex === null) {
                            throw new GameplayException(
                                'No magic assistance is available.',
                                409
                            );
                        }

                        try {

                            Magic::spend(
                                $connection,
                                $userId,
                                $sessionId,
                                $sequence,
                                $type
                            );

                        } catch (DomainException $error) {

                            throw new GameplayException(
                                $error->getMessage(),
                                409
                            );
                        }

                        $magicUsed += Magic::getCost($type);

                        $tileValue = $board[$hintIndex];

                        $fromIndex = $hintIndex;

                        $toIndex = array_search(
                            0,
                            $board,
                            true
                        );

                        if ($type === 'magic_move') {

                            $board = self::moveTile(
                                $board,
                                $size,
                                $hintIndex
                            );

                            $moves++;

                            // Preserve compatibility with undo history.
                            $storedType = 'move';

                            $hintIndex = null;
                        }

                        break;

                    case 'undo':

                        // Enforce the difficulty-specific undo limit.
                        if (
                            $undosUsed >=
                            $settings['max_undos']
                        ) {
                            throw new GameplayException(
                                'No undo actions remaining.',
                                409
                            );
                        }

                        $previous = self::getUndoBoard(
                            $connection,
                            $session
                        );

                        if ($previous === null) {
                            throw new GameplayException(
                                'No moves available to undo.',
                                409
                            );
                        }

                        $board = $previous;

                        // Undo does not reduce cumulative moves.
                        $undosUsed++;

                        break;
                }

                $elapsed = self::getElapsedMs(
                    $session
                );

                // Store the accepted action.
                self::query(
                    $connection,
                    'INSERT INTO game_moves (
                        session_id,
                        sequence_number,
                        action_type,
                        tile_value,
                        from_index,
                        to_index,
                        board_after,
                        elapsed_ms
                     ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                    [
                        $sessionId,
                        $sequence,
                        $storedType,
                        $tileValue,
                        $fromIndex,
                        $toIndex,
                        self::encodeBoard($board),
                        $elapsed
                    ]
                );

                // Update the persistent session counters.
                self::query(
                    $connection,
                    'UPDATE game_sessions
                     SET moves = ?,
                         invalid_moves = ?,
                         hints_used = ?,
                         undos_used = ?,
                         magic_used = ?,
                         elapsed_ms = ?
                     WHERE id = ?',
                    [
                        $moves,
                        $invalidMoves,
                        $hintsUsed,
                        $undosUsed,
                        $magicUsed,
                        $elapsed,
                        $sessionId
                    ]
                );

                $session = self::getSession(
                    $connection,
                    $userId,
                    $sessionId
                );

                // Only the server determines completion.
                if (
                    self::isSolved($board, $size)
                ) {

                    self::finishSession(
                        $connection,
                        $session,
                        'completed',
                        'solved',
                        $board
                    );

                // Evaluate predictions using the saved completion time.
                PredictiveAnalytics::evaluateCompletion(
                    $connection,
                    $userId,
                    $sessionId
                );

                // Save the competitive result before awarding achievements.
                if ($session['challenge_id'] !== null) {

                    Challenges::recordCompletion(
                        $connection,
                        $userId,
                        $sessionId
                    );
                }

                // Award achievements within the gameplay transaction.
                Rewards::awardForCompletion(
                    $connection,
                    (int) $session['user_id'],
                    (int) $session['id']
                );

                    // Reward completed puzzles with magic.
                    Magic::awardCompletion(
                        $connection,
                        $userId,
                        $sessionId
                    );
                }

                $session = self::getSession(
                    $connection,
                    $userId,
                    $sessionId
                );

                return self::buildState(
                    $connection,
                    $session,
                    $hintIndex
                );
            }
        );
    }

    // Retrieve the authoritative state of an existing game.
    public static function state(
        int $userId,
        int $sessionId
    ): array {
        return Database::transaction(
            function (PDO $connection) use (
                $userId,
                $sessionId
            ) {

                self::lockPlayer(
                    $connection,
                    $userId
                );

                $session = self::getSession(
                    $connection,
                    $userId,
                    $sessionId,
                    true
                );

                return self::buildState(
                    $connection,
                    $session
                );
            }
        );
    }

    // Abandon an unfinished game.
    public static function abandon(
        int $userId,
        int $sessionId,
        string $reason = 'left-page'
    ): array {
        $allowedReasons = [
            'left-page',
            'new-game',
            'reset',
            'size-change',
            'logout'
        ];

        if (
            !in_array(
                $reason,
                $allowedReasons,
                true
            )
        ) {
            throw new GameplayException(
                'Invalid abandonment reason.'
            );
        }

        return Database::transaction(
            function (PDO $connection) use (
                $userId,
                $sessionId,
                $reason
            ) {

                self::lockPlayer(
                    $connection,
                    $userId
                );

                $session = self::getSession(
                    $connection,
                    $userId,
                    $sessionId,
                    true
                );

                if ($session['status'] === 'playing') {

                    $board = self::getCurrentBoard(
                        $connection,
                        $session
                    );

                    self::finishSession(
                        $connection,
                        $session,
                        'abandoned',
                        $reason,
                        $board
                    );
                }

                $session = self::getSession(
                    $connection,
                    $userId,
                    $sessionId
                );

                return self::buildState(
                    $connection,
                    $session
                );
            }
        );
    }

    // Retrieve persistent statistics for a player.
    public static function statistics(
        int $userId
    ): array {
        $result = Database::query(
            "SELECT
                COUNT(*) AS games_played,

                COALESCE(SUM(
                    status = 'completed'
                ), 0) AS games_completed,

                COALESCE(SUM(
                    status = 'abandoned'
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

                AVG(
                    CASE
                        WHEN status = 'completed'
                        THEN moves
                    END
                ) AS average_moves

             FROM game_sessions
             WHERE user_id = ?
             AND status IN ('completed', 'abandoned')",
            [$userId]
        )->fetch();

        $played = (int) $result['games_played'];

        $completed = (int) $result['games_completed'];

        $abandoned = (int) $result['games_abandoned'];

        $completionRate = $played > 0
            ? round($completed / $played * 100, 1)
            : 0;

        return [
            'games_played' => $played,

            'games_completed' => $completed,

            'games_abandoned' => $abandoned,

            'best_time' =>
                $result['best_time'] === null
                    ? null
                    : (int) $result['best_time'],

            'average_time' =>
                $result['average_time'] === null
                    ? null
                    : (int) round(
                        (float) $result['average_time']
                    ),

            'average_moves' =>
                $result['average_moves'] === null
                    ? null
                    : round(
                        (float) $result['average_moves'],
                        1
                    ),

            'completion_rate' => $completionRate
        ];
    }

    // Retrieve completed games for adaptive difficulty.
    public static function recentCompleted(
        int $userId,
        int $limit = 3
    ): array {
        $limit = max(1, min(20, $limit));

        // Abandoned and unfinished games must not affect difficulty.
        $games = Database::query(
            "SELECT
                id,
                board_size,
                theme,
                difficulty,
                status,
                moves,
                invalid_moves,
                hints_used,
                undos_used,
                elapsed_ms,
                score,
                ended_at
             FROM game_sessions
             WHERE user_id = ?
             AND status = 'completed'
             ORDER BY ended_at DESC, id DESC
             LIMIT " . $limit,
            [$userId]
        )->fetchAll();

        $numericFields = [
            'id',
            'board_size',
            'moves',
            'invalid_moves',
            'hints_used',
            'undos_used',
            'elapsed_ms',
            'score'
        ];

        foreach ($games as &$game) {

            foreach ($numericFields as $field) {

                $game[$field] = (int) $game[$field];
            }
        }

        unset($game);

        return $games;
    }
}