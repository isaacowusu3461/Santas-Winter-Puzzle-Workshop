-- Santa's Winter Puzzle Workshop
-- Isaac Owusu
-- CSC 6370 - Web Programming
-- Associate individual gameplay sessions with competitive challenges.

ALTER TABLE game_sessions
    ADD COLUMN challenge_id BIGINT UNSIGNED NULL
        AFTER puzzle_id,

    ADD INDEX idx_challenge_player (
        challenge_id,
        user_id,
        status
    ),

    ADD CONSTRAINT fk_game_sessions_challenge
        FOREIGN KEY (challenge_id)
        REFERENCES challenges(id)
        ON DELETE RESTRICT;
