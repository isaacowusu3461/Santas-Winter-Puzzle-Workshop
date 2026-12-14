<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

// Manage story chapters, player decisions and chapter rewards.
final class Story
{
    public const ROOT_CHAPTER = 'missing_gifts';

    public const CHAPTERS = [
        'missing_gifts',
        'village_rescue',
        'winter_journey',
        'final_delivery'
    ];

    // Each decision determines the next available chapter.
    public const ROUTES = [
        'missing_gifts' => [
            'visit_village' => 'village_rescue',
            'explore_forest' => 'winter_journey'
        ],

        'village_rescue' => [
            'return_workshop' => 'final_delivery'
        ],

        'winter_journey' => [
            'return_workshop' => 'final_delivery'
        ],

        'final_delivery' => []
    ];

    public const CHOICE_LABELS = [
        'visit_village' => 'Travel to the Christmas Village',
        'explore_forest' => 'Explore the Winter Forest',
        'return_workshop' => 'Return to Santa’s Workshop'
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

    public static function validateChapter(
        string $chapter
    ): void {
        if (!in_array(
            $chapter,
            self::CHAPTERS,
            true
        )) {
            throw new InvalidArgumentException(
                'Unknown story chapter.'
            );
        }
    }

    public static function getNextChapter(
        string $chapter,
        ?string $choice
    ): ?string {
        self::validateChapter($chapter);

        $routes = self::ROUTES[$chapter];

        if (empty($routes)) {

            if ($choice !== null && $choice !== '') {
                throw new InvalidArgumentException(
                    'The final chapter has no additional choices.'
                );
            }

            return null;
        }

        if (
            $choice === null ||
            !array_key_exists($choice, $routes)
        ) {
            throw new InvalidArgumentException(
                'Select a valid story decision.'
            );
        }

        return $routes[$choice];
    }

    public static function isEligible(
        int $completedGames,
        int $requiredGames
    ): bool {
        if (
            $completedGames < 0 ||
            $requiredGames < 1
        ) {
            throw new InvalidArgumentException(
                'Invalid story progression values.'
            );
        }

        return $completedGames >= $requiredGames;
    }

    public static function calculateProgress(
        int $completedGames,
        int $requiredGames
    ): float {
        self::isEligible(
            $completedGames,
            $requiredGames
        );

        return round(
            min(
                100,
                ($completedGames / $requiredGames) * 100
            ),
            1
        );
    }

    public static function getTransactionKey(
        int $userId,
        string $chapter
    ): string {
        if ($userId < 1) {
            throw new InvalidArgumentException(
                'Invalid player identifier.'
            );
        }

        self::validateChapter($chapter);

        return "story:$userId:$chapter";
    }

    private static function lockPlayer(
        PDO $connection,
        int $userId
    ): void {
        if ($userId < 1) {
            throw new InvalidArgumentException(
                'Invalid player identifier.'
            );
        }

        if (!$connection->inTransaction()) {
            throw new LogicException(
                'Story progression requires a transaction.'
            );
        }

        $player = self::query(
            $connection,
            'SELECT id FROM users
             WHERE id = ?
             AND account_status = ?
             FOR UPDATE',
            [$userId, 'active']
        )->fetch();

        if (!$player) {
            throw new DomainException(
                'Player account unavailable.'
            );
        }
    }

    private static function getChapter(
        PDO $connection,
        string $chapter
    ): array {
        self::validateChapter($chapter);

        $result = self::query(
            $connection,
            'SELECT id, chapter_code, title,
                    description, required_completions,
                    gift_reward
             FROM story_chapters
             WHERE chapter_code = ?',
            [$chapter]
        )->fetch();

        if (!$result) {
            throw new RuntimeException(
                'Story chapter configuration is missing.'
            );
        }

        return $result;
    }

    private static function countCompletedGames(
        PDO $connection,
        int $userId
    ): int {
        return (int) self::query(
            $connection,
            'SELECT COUNT(*)
             FROM game_sessions
             WHERE user_id = ?
             AND status = ?
             AND ended_at IS NOT NULL',
            [$userId, 'completed']
        )->fetchColumn();
    }

    private static function unlockChapter(
        PDO $connection,
        int $userId,
        string $chapter
    ): void {
        $definition = self::getChapter(
            $connection,
            $chapter
        );

        // Never overwrite a completed chapter.
        self::query(
            $connection,
            'INSERT INTO user_story_progress (
                user_id,
                chapter_id,
                status,
                unlocked_at
             ) VALUES (?, ?, ?, UTC_TIMESTAMP())
             ON DUPLICATE KEY UPDATE
                unlocked_at = CASE
                    WHEN status = "locked"
                    THEN UTC_TIMESTAMP()
                    ELSE unlocked_at
                END,
                status = CASE
                    WHEN status = "locked"
                    THEN "unlocked"
                    ELSE status
                END',
            [
                $userId,
                $definition['id'],
                'unlocked'
            ]
        );
    }

    private static function initialize(
        PDO $connection,
        int $userId
    ): void {
        self::lockPlayer(
            $connection,
            $userId
        );

        self::unlockChapter(
            $connection,
            $userId,
            self::ROOT_CHAPTER
        );
    }

    public static function getProgress(
        int $userId
    ): array {
        return Database::transaction(
            function (PDO $connection) use (
                $userId
            ): array {

                self::initialize(
                    $connection,
                    $userId
                );

                $completedGames =
                    self::countCompletedGames(
                        $connection,
                        $userId
                    );

                $rows = self::query(
                    $connection,
                    'SELECT
                        c.chapter_code,
                        c.title,
                        c.description,
                        c.required_completions,
                        c.gift_reward,
                        p.status,
                        p.selected_choice,
                        p.unlocked_at,
                        p.completed_at
                     FROM story_chapters c
                     LEFT JOIN user_story_progress p
                        ON p.chapter_id = c.id
                        AND p.user_id = ?
                     ORDER BY c.id',
                    [$userId]
                )->fetchAll();

                $chapters = [];

                $completedChapters = 0;

                $giftsEarned = 0;

                $selectedRoute = null;

                $finished = false;

                foreach ($rows as $row) {

                    $code = $row['chapter_code'];

                    if (!in_array(
                        $code,
                        self::CHAPTERS,
                        true
                    )) {
                        continue;
                    }

                    $status = $row['status'] ?? 'locked';

                    $required = (int)
                        $row['required_completions'];

                    $reward = (int)
                        $row['gift_reward'];

                    if ($status === 'completed') {

                        $completedChapters++;

                        $giftsEarned += $reward;
                    }

                    if ($code === self::ROOT_CHAPTER) {
                        $selectedRoute =
                            $row['selected_choice'];
                    }

                    if (
                        $code === 'final_delivery' &&
                        $status === 'completed'
                    ) {
                        $finished = true;
                    }

                    $chapters[$code] = [
                        'chapter_code' => $code,

                        'title' => $row['title'],

                        'description' => $row['description'],

                        'required_completions' => $required,

                        'gift_reward' => $reward,

                        'status' => $status,

                        'selected_choice' =>
                            $row['selected_choice'],

                        'unlocked_at' =>
                            $row['unlocked_at'],

                        'completed_at' =>
                            $row['completed_at'],

                        'progress_percentage' =>
                            self::calculateProgress(
                                $completedGames,
                                $required
                            ),

                        'can_complete' =>
                            $status === 'unlocked' &&
                            self::isEligible(
                                $completedGames,
                                $required
                            ),

                        'choices' => self::ROUTES[$code]
                    ];
                }

                return [
                    'completed_games' => $completedGames,

                    'completed_chapters' =>
                        $completedChapters,

                    'required_chapters' => 3,

                    'story_progress' => round(
                        min(
                            100,
                            ($completedChapters / 3) * 100
                        ),
                        1
                    ),

                    'story_gifts_earned' => $giftsEarned,

                    'selected_route' => $selectedRoute,

                    'finished' => $finished,

                    'chapters' => $chapters
                ];
            }
        );
    }

    // Complete a chapter and distribute its reward atomically.
    public static function completeChapter(
        int $userId,
        string $chapter,
        ?string $choice = null
    ): array {
        self::validateChapter($chapter);

        $nextChapter = self::getNextChapter(
            $chapter,
            $choice
        );

        return Database::transaction(
            function (PDO $connection) use (
                $userId,
                $chapter,
                $choice,
                $nextChapter
            ): array {

                self::initialize(
                    $connection,
                    $userId
                );

                $definition = self::getChapter(
                    $connection,
                    $chapter
                );

                $chapterId = (int) $definition['id'];

                $progress = self::query(
                    $connection,
                    'SELECT status, selected_choice
                     FROM user_story_progress
                     WHERE user_id = ?
                     AND chapter_id = ?
                     FOR UPDATE',
                    [$userId, $chapterId]
                )->fetch();

                if (
                    !$progress ||
                    $progress['status'] === 'locked'
                ) {
                    throw new DomainException(
                        'This story chapter is locked.'
                    );
                }

                if ($progress['status'] === 'completed') {

                    if (
                        ($progress['selected_choice'] ?? '') !==
                        ($choice ?? '')
                    ) {
                        throw new DomainException(
                            'Your previous story decision cannot be changed.'
                        );
                    }

                    return [
                        'chapter' => $chapter,
                        'gifts_earned' => 0,
                        'duplicate' => true,
                        'next_chapter' => $nextChapter,
                        'finished' =>
                            $chapter === 'final_delivery'
                    ];
                }

                $completedGames =
                    self::countCompletedGames(
                        $connection,
                        $userId
                    );

                if (!self::isEligible(
                    $completedGames,
                    (int) $definition['required_completions']
                )) {
                    throw new DomainException(
                        'Complete more puzzles to continue this chapter.'
                    );
                }

                $profile = self::query(
                    $connection,
                    'SELECT gifts_balance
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

                $reward = (int) $definition['gift_reward'];

                if ($reward < 0) {
                    throw new RuntimeException(
                        'Invalid chapter reward.'
                    );
                }

                $newBalance =
                    (int) $profile['gifts_balance'] +
                    $reward;

                if ($newBalance > 4294967295) {
                    throw new OverflowException(
                        'Gift balance limit exceeded.'
                    );
                }

                if ($reward > 0) {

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
                            $reward,
                            'Story: ' . $definition['title'],
                            self::getTransactionKey(
                                $userId,
                                $chapter
                            )
                        ]
                    );

                    self::query(
                        $connection,
                        'UPDATE user_profiles
                         SET gifts_balance = ?
                         WHERE user_id = ?',
                        [$newBalance, $userId]
                    );
                }

                self::query(
                    $connection,
                    'UPDATE user_story_progress
                     SET status = ?,
                         selected_choice = ?,
                         completed_at = UTC_TIMESTAMP()
                     WHERE user_id = ?
                     AND chapter_id = ?',
                    [
                        'completed',
                        $choice === '' ? null : $choice,
                        $userId,
                        $chapterId
                    ]
                );

                if ($nextChapter !== null) {

                    self::unlockChapter(
                        $connection,
                        $userId,
                        $nextChapter
                    );
                }

                return [
                    'chapter' => $chapter,

                    'gifts_earned' => $reward,

                    'gifts_balance' => $newBalance,

                    'duplicate' => false,

                    'next_chapter' => $nextChapter,

                    'finished' =>
                        $chapter === 'final_delivery'
                ];
            }
        );
    }
}