<?php

declare(strict_types=1);

// Select puzzle difficulty using recent player performance.
final class AdaptiveDifficulty
{
    private const REQUIRED_GAMES = 3;

    private const SETTINGS = [
        'easy' => [
            'shuffle_multiplier' => 4,
            'max_hints' => 5,
            'max_undos' => 5
        ],
        'normal' => [
            'shuffle_multiplier' => 10,
            'max_hints' => 3,
            'max_undos' => 3
        ],
        'hard' => [
            'shuffle_multiplier' => 20,
            'max_hints' => 2,
            'max_undos' => 2
        ],
        'expert' => [
            'shuffle_multiplier' => 30,
            'max_hints' => 1,
            'max_undos' => 1
        ]
    ];

    // Keep performance scores between 0 and 100.
    private static function clamp(float $score): float
    {
        return max(0.0, min(100.0, $score));
    }

    // Return the settings associated with a difficulty.
    public static function getSettings(
        string $difficulty,
        int $size
    ): array {
        if (!isset(self::SETTINGS[$difficulty])) {
            throw new InvalidArgumentException(
                'Unsupported difficulty.'
            );
        }

        if (!in_array($size, [3, 4, 6, 8, 10], true)) {
            throw new InvalidArgumentException(
                'Unsupported board size.'
            );
        }

        $settings = self::SETTINGS[$difficulty];

        return [
            'difficulty' => $difficulty,

            'shuffle_steps' =>
                $size * $size *
                $settings['shuffle_multiplier'],

            'max_hints' => $settings['max_hints'],

            'max_undos' => $settings['max_undos']
        ];
    }

    // Check whether a completed game contains usable metrics.
    private static function isValidGame(array $game): bool
    {
        if (
            isset($game['status']) &&
            $game['status'] !== 'completed'
        ) {
            return false;
        }

        if (
            !isset($game['board_size']) ||
            !in_array(
                $game['board_size'],
                [3, 4, 6, 8, 10],
                true
            )
        ) {
            return false;
        }

        $fields = [
            'elapsed_ms',
            'moves',
            'invalid_moves',
            'hints_used',
            'undos_used'
        ];

        foreach ($fields as $field) {

            if (
                !isset($game[$field]) ||
                !is_int($game[$field]) ||
                $game[$field] < 0
            ) {
                return false;
            }
        }

        return $game['moves'] > 0;
    }

    // Calculate the performance score for one completed game.
    public static function scoreGame(array $game): array
    {
        if (!self::isValidGame($game)) {
            throw new InvalidArgumentException(
                'Invalid completed game data.'
            );
        }

        $size = $game['board_size'];

        $tileCount = $size * $size;

        $moves = $game['moves'];

        $invalidMoves = $game['invalid_moves'];

        $elapsedSeconds = max(
            1,
            $game['elapsed_ms'] / 1000
        );

        // Larger boards receive higher time and move targets.
        $targetTime = $tileCount * 10;

        $targetMoves = $tileCount * 4;

        $timeScore = self::clamp(
            ($targetTime / $elapsedSeconds) * 100
        );

        $moveScore = self::clamp(
            ($targetMoves / $moves) * 100
        );

        // Measure the percentage of successful move attempts.
        $totalAttempts = $moves + $invalidMoves;

        $accuracyScore = self::clamp(
            ($moves / max(1, $totalAttempts)) * 100
        );

        // Frequent assistance reduces the independence score.
        $hintScore = self::clamp(
            100 - $game['hints_used'] * 20
        );

        $undoScore = self::clamp(
            100 - $game['undos_used'] * 20
        );

        // Combine the individual performance measurements.
        $performanceScore =
            $timeScore * 0.30 +
            $moveScore * 0.30 +
            $accuracyScore * 0.20 +
            $hintScore * 0.10 +
            $undoScore * 0.10;

        return [
            'time_score' => round($timeScore, 2),

            'move_score' => round($moveScore, 2),

            'accuracy_score' => round($accuracyScore, 2),

            'hint_score' => round($hintScore, 2),

            'undo_score' => round($undoScore, 2),

            'performance_score' =>
                round($performanceScore, 2)
        ];
    }

    // Convert a performance score into a difficulty level.
    public static function difficultyForScore(
        float $score
    ): string {
        $score = self::clamp($score);

        if ($score < 40) {
            return 'easy';
        }

        if ($score < 70) {
            return 'normal';
        }

        if ($score < 85) {
            return 'hard';
        }

        return 'expert';
    }

    // Explain the selected difficulty to the player.
    private static function buildReason(
        string $difficulty,
        float $score
    ): string {
        $formattedScore = number_format(
            $score,
            1,
            '.',
            ''
        );

        $reasons = [
            'easy' =>
                'Your recent games were challenging. ' .
                'The next puzzle has been simplified ' .
                'and includes additional assistance.',

            'normal' =>
                'Your recent performance indicates that ' .
                'the standard puzzle difficulty is appropriate.',

            'hard' =>
                'You performed well in your recent games. ' .
                'The next puzzle provides a greater challenge.',

            'expert' =>
                'You demonstrated excellent performance ' .
                'in your recent games. The next puzzle ' .
                'provides the highest difficulty level.'
        ];

        return $reasons[$difficulty] .
            ' Average performance score: ' .
            $formattedScore .
            '/100.';
    }

    // Select the next difficulty from recent completed games.
    // Games must be supplied in newest-to-oldest order.
    public static function evaluate(
        array $games,
        int $nextBoardSize
    ): array {
        $validGames = [];

        $seenIds = [];

        // Ignore abandoned, unfinished and invalid games.
        foreach ($games as $game) {

            if (
                !is_array($game) ||
                !self::isValidGame($game)
            ) {
                continue;
            }

            // Do not count the same session more than once.
            if (isset($game['id'])) {

                $id = (string) $game['id'];

                if (isset($seenIds[$id])) {
                    continue;
                }

                $seenIds[$id] = true;
            }

            $validGames[] = $game;

            if (
                count($validGames) ===
                self::REQUIRED_GAMES
            ) {
                break;
            }
        }

        $gamesAnalyzed = count($validGames);

        $sourceSessions = [];

        foreach ($validGames as $game) {

            if (isset($game['id'])) {
                $sourceSessions[] = (int) $game['id'];
            }
        }

        // New players need three completed games before adaptation.
        if ($gamesAnalyzed < self::REQUIRED_GAMES) {

            return array_merge(
                self::getSettings(
                    'normal',
                    $nextBoardSize
                ),
                [
                    'performance_score' => null,

                    'games_analyzed' => $gamesAnalyzed,

                    'source_sessions' => $sourceSessions,

                    'reason' =>
                        'Complete at least three puzzles ' .
                        'to unlock personalized difficulty. ' .
                        'You have completed ' .
                        $gamesAnalyzed .
                        ' of the required 3 puzzles.',

                    'model_version' => 'adaptive-rules-v1'
                ]
            );
        }

        $totalScore = 0.0;

        $gameScores = [];

        foreach ($validGames as $game) {

            $metrics = self::scoreGame($game);

            $totalScore +=
                $metrics['performance_score'];

            $gameScores[] = [
                'session_id' => $game['id'] ?? null,
                ...$metrics
            ];
        }

        $averageScore = round(
            $totalScore / self::REQUIRED_GAMES,
            2
        );

        $difficulty = self::difficultyForScore(
            $averageScore
        );

        return array_merge(
            self::getSettings(
                $difficulty,
                $nextBoardSize
            ),
            [
                'performance_score' => $averageScore,

                'games_analyzed' => $gamesAnalyzed,

                'source_sessions' => $sourceSessions,

                'game_scores' => $gameScores,

                'reason' => self::buildReason(
                    $difficulty,
                    $averageScore
                ),

                'model_version' => 'adaptive-rules-v1'
            ]
        );
    }
}