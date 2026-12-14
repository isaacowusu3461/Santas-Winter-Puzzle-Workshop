<?php

declare(strict_types=1);

// Manage achievement eligibility and player progression.
final class Achievements
{
    public const THEMES = [
        'workshop',
        'village',
        'winter'
    ];

    public const BOARD_SIZES = [
        3, 4, 6, 8, 10
    ];

    public const XP_PER_LEVEL = 100;

    public const SPEED_LIMIT_MS = 60000;

    public const CODES = [
        'first_puzzle',
        'three_puzzles',
        'ten_puzzles',
        'speed_solver',
        'no_assistance',
        'large_board',
        'all_themes',
        'collaborative_win'
    ];

    // Make sure a game contains valid completion information.
    public static function isValidCompletedGame(
        array $game
    ): bool {
        if (
            ($game['status'] ?? null) !== 'completed'
        ) {
            return false;
        }

        if (
            !in_array(
                $game['board_size'] ?? null,
                self::BOARD_SIZES,
                true
            )
        ) {
            return false;
        }

        if (
            !in_array(
                $game['theme'] ?? null,
                self::THEMES,
                true
            )
        ) {
            return false;
        }

        $numericFields = [
            'elapsed_ms',
            'moves',
            'hints_used',
            'undos_used',
            'magic_used'
        ];

        foreach ($numericFields as $field) {

            $value = $game[$field] ?? null;

            if (!is_int($value) || $value < 0) {
                return false;
            }
        }

        return $game['moves'] > 0;
    }

    // Calculate achievement progress from completed games.
    public static function calculateProgress(
        array $games
    ): array {
        $completedGames = 0;

        $fastestTime = null;

        $independentGames = 0;

        $largestBoard = 0;

        $completedThemes = [];

        $processedSessions = [];

        foreach ($games as $game) {

            if (
                !is_array($game) ||
                !self::isValidCompletedGame($game)
            ) {
                continue;
            }

            // Avoid counting the same session more than once.
            if (array_key_exists('id', $game)) {

                $sessionId = $game['id'];

                if (
                    !is_int($sessionId) ||
                    $sessionId < 1 ||
                    isset($processedSessions[$sessionId])
                ) {
                    continue;
                }

                $processedSessions[$sessionId] = true;
            }

            $completedGames++;

            $elapsed = $game['elapsed_ms'];

            if (
                $fastestTime === null ||
                $elapsed < $fastestTime
            ) {
                $fastestTime = $elapsed;
            }

            // Magic assistance also prevents an independent solve.
            if (
                $game['hints_used'] === 0 &&
                $game['undos_used'] === 0 &&
                $game['magic_used'] === 0
            ) {
                $independentGames++;
            }

            $largestBoard = max(
                $largestBoard,
                $game['board_size']
            );

            $completedThemes[$game['theme']] = true;
        }

        // Keep theme progress in a consistent order.
        $themes = array_values(
            array_filter(
                self::THEMES,
                fn ($theme) =>
                    isset($completedThemes[$theme])
            )
        );

        return [
            'completed_games' => $completedGames,

            'fastest_time_ms' => $fastestTime,

            'independent_games' => $independentGames,

            'largest_board' => $largestBoard,

            'completed_themes' => $themes,

            'completed_theme_count' => count($themes)
        ];
    }

    // Determine which achievements the player has earned.
    public static function evaluate(
        array $games
    ): array {
        $progress = self::calculateProgress($games);

        $eligible = [];

        if ($progress['completed_games'] >= 1) {
            $eligible[] = 'first_puzzle';
        }

        if ($progress['completed_games'] >= 3) {
            $eligible[] = 'three_puzzles';
        }

        if ($progress['completed_games'] >= 10) {
            $eligible[] = 'ten_puzzles';
        }

        if (
            $progress['fastest_time_ms'] !== null &&
            $progress['fastest_time_ms']
                < self::SPEED_LIMIT_MS
        ) {
            $eligible[] = 'speed_solver';
        }

        if ($progress['independent_games'] >= 1) {
            $eligible[] = 'no_assistance';
        }

        if ($progress['largest_board'] >= 8) {
            $eligible[] = 'large_board';
        }

        if (
            $progress['completed_theme_count']
                === count(self::THEMES)
        ) {
            $eligible[] = 'all_themes';
        }

        // Collaborative achievements will be handled
        // by the collaborative gameplay system.

        return [
            'eligible_codes' => $eligible,
            'progress' => $progress
        ];
    }

    // Remove achievements that were previously unlocked.
    public static function getNewAchievementCodes(
        array $eligibleCodes,
        array $unlockedCodes
    ): array {
        $newCodes = [];

        foreach (self::CODES as $code) {

            if (
                in_array($code, $eligibleCodes, true) &&
                !in_array($code, $unlockedCodes, true)
            ) {
                $newCodes[] = $code;
            }
        }

        return $newCodes;
    }

    // Calculate rewards using trusted achievement definitions.
    public static function calculateRewards(
        array $definitions
    ): array {
        $gifts = 0;

        $experience = 0;

        $processedCodes = [];

        foreach ($definitions as $definition) {

            if (!is_array($definition)) {
                throw new InvalidArgumentException(
                    'Invalid achievement definition.'
                );
            }

            $code =
                $definition['achievement_code'] ?? null;

            if (
                !in_array($code, self::CODES, true)
            ) {
                throw new InvalidArgumentException(
                    'Unknown achievement code.'
                );
            }

            $giftReward =
                $definition['gift_reward'] ?? null;

            $xpReward =
                $definition['xp_reward'] ?? null;

            if (
                !is_int($giftReward) ||
                $giftReward < 0 ||
                $giftReward > 2147483647 ||
                !is_int($xpReward) ||
                $xpReward < 0 ||
                $xpReward > 4294967295
            ) {
                throw new InvalidArgumentException(
                    'Invalid achievement reward.'
                );
            }

            // A reward can only be counted once.
            if (isset($processedCodes[$code])) {
                continue;
            }

            $processedCodes[$code] = true;

            $gifts += $giftReward;

            $experience += $xpReward;
        }

        return [
            'gifts' => $gifts,

            'experience_points' => $experience,

            'achievement_count' =>
                count($processedCodes)
        ];
    }

    // Calculate the player's level from total experience.
    public static function calculateLevel(
        int $experience
    ): int {
        if ($experience < 0) {
            throw new InvalidArgumentException(
                'Experience cannot be negative.'
            );
        }

        return intdiv(
            $experience,
            self::XP_PER_LEVEL
        ) + 1;
    }

    // Calculate progress toward the next player level.
    public static function getLevelProgress(
        int $experience
    ): array {
        $level = self::calculateLevel($experience);

        $currentProgress =
            $experience % self::XP_PER_LEVEL;

        return [
            'level' => $level,

            'total_experience' => $experience,

            'current_level_experience' =>
                $currentProgress,

            'experience_for_next_level' =>
                self::XP_PER_LEVEL - $currentProgress,

            'progress_percentage' =>
                round(
                    $currentProgress /
                    self::XP_PER_LEVEL * 100,
                    1
                )
        ];
    }

    // Create a unique transaction key for an achievement reward.
    public static function getTransactionKey(
        int $userId,
        string $code
    ): string {
        if ($userId < 1) {
            throw new InvalidArgumentException(
                'Invalid player identifier.'
            );
        }

        if (!in_array($code, self::CODES, true)) {
            throw new InvalidArgumentException(
                'Unknown achievement code.'
            );
        }

        return 'achievement:' . $userId . ':' . $code;
    }
}