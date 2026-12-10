-- Santa's Winter Puzzle Workshop
-- Isaac Owusu
-- CSC 6370 - Web Programming
-- Database schema

SET NAMES utf8mb4;

-- Store registered user accounts.
CREATE TABLE IF NOT EXISTS users (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    email VARCHAR(255) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    account_status ENUM('active', 'disabled')
        NOT NULL DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- Store player profile information.
CREATE TABLE IF NOT EXISTS user_profiles (
    user_id BIGINT UNSIGNED PRIMARY KEY,
    display_name VARCHAR(80) NOT NULL,
    bio VARCHAR(500) DEFAULT '',
    experience_points INT UNSIGNED DEFAULT 0,
    player_level INT UNSIGNED DEFAULT 1,
    gifts_balance INT UNSIGNED DEFAULT 0,
    magic_balance INT UNSIGNED DEFAULT 0,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    FOREIGN KEY (user_id)
        REFERENCES users(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- Store player customization and accessibility settings.
CREATE TABLE IF NOT EXISTS user_preferences (
    user_id BIGINT UNSIGNED PRIMARY KEY,

    theme ENUM('workshop', 'village', 'winter')
        NOT NULL DEFAULT 'workshop',

    visual_mode ENUM('numbers', 'image', 'combined')
        NOT NULL DEFAULT 'numbers',

    display_mode ENUM('day', 'night')
        NOT NULL DEFAULT 'day',

    preferred_board_size TINYINT UNSIGNED
        NOT NULL DEFAULT 4,

    music_enabled BOOLEAN NOT NULL DEFAULT FALSE,
    sound_enabled BOOLEAN NOT NULL DEFAULT TRUE,
    reduced_motion BOOLEAN NOT NULL DEFAULT FALSE,

    volume TINYINT UNSIGNED NOT NULL DEFAULT 40,

    customization_json JSON,

    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    CHECK (preferred_board_size IN (3, 4, 6, 8, 10)),
    CHECK (volume <= 100),

    FOREIGN KEY (user_id)
        REFERENCES users(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- Store puzzle configurations and their solutions.
CREATE TABLE IF NOT EXISTS puzzle_configurations (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    board_size TINYINT UNSIGNED NOT NULL,

    theme ENUM('workshop', 'village', 'winter')
        NOT NULL DEFAULT 'workshop',

    difficulty ENUM('easy', 'normal', 'hard', 'expert')
        NOT NULL DEFAULT 'normal',

    initial_board JSON NOT NULL,
    solution_board JSON NOT NULL,

    shuffle_steps INT UNSIGNED NOT NULL,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    CHECK (board_size IN (3, 4, 6, 8, 10))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- Store individual game attempts.
CREATE TABLE IF NOT EXISTS game_sessions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    client_session_id VARCHAR(100) NOT NULL UNIQUE,

    user_id BIGINT UNSIGNED NOT NULL,

    puzzle_id BIGINT UNSIGNED NOT NULL,

    board_size TINYINT UNSIGNED NOT NULL,

    theme ENUM('workshop', 'village', 'winter')
        NOT NULL DEFAULT 'workshop',

    visual_mode ENUM('numbers', 'image', 'combined')
        NOT NULL DEFAULT 'numbers',

    difficulty ENUM('easy', 'normal', 'hard', 'expert')
        NOT NULL DEFAULT 'normal',

    status ENUM('playing', 'completed', 'abandoned')
        NOT NULL DEFAULT 'playing',

    initial_board JSON NOT NULL,
    final_board JSON,

    elapsed_ms BIGINT UNSIGNED DEFAULT 0,
    moves INT UNSIGNED DEFAULT 0,
    invalid_moves INT UNSIGNED DEFAULT 0,
    hints_used INT UNSIGNED DEFAULT 0,
    undos_used INT UNSIGNED DEFAULT 0,
    magic_used INT UNSIGNED DEFAULT 0,

    score INT UNSIGNED DEFAULT 0,

    difficulty_reason VARCHAR(500),

    started_at DATETIME NOT NULL
        DEFAULT CURRENT_TIMESTAMP,

    ended_at DATETIME NULL,

    end_reason VARCHAR(100),

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    CHECK (board_size IN (3, 4, 6, 8, 10)),

    CHECK (
        (status = 'playing' AND ended_at IS NULL)
        OR
        (status IN ('completed', 'abandoned')
            AND ended_at IS NOT NULL)
    ),

    FOREIGN KEY (user_id)
        REFERENCES users(id)
        ON DELETE CASCADE,

    FOREIGN KEY (puzzle_id)
        REFERENCES puzzle_configurations(id)
        ON DELETE RESTRICT,

    INDEX idx_user_completed (
        user_id, status, ended_at
    ),

    INDEX idx_leaderboard_score (
        status, board_size, score
    ),

    INDEX idx_leaderboard_time (
        status, board_size, elapsed_ms
    ),

    INDEX idx_leaderboard_moves (
        status, board_size, moves
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- Record moves for replay and performance analysis.
CREATE TABLE IF NOT EXISTS game_moves (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    session_id BIGINT UNSIGNED NOT NULL,

    sequence_number INT UNSIGNED NOT NULL,

    action_type ENUM(
        'move',
        'invalid',
        'hint',
        'undo',
        'magic'
    ) NOT NULL,

    tile_value SMALLINT UNSIGNED,

    from_index SMALLINT UNSIGNED,
    to_index SMALLINT UNSIGNED,

    board_after JSON,

    elapsed_ms BIGINT UNSIGNED NOT NULL,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY unique_session_action (
        session_id, sequence_number
    ),

    FOREIGN KEY (session_id)
        REFERENCES game_sessions(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- Define the achievements available in the workshop.
CREATE TABLE IF NOT EXISTS achievements (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    achievement_code VARCHAR(80) NOT NULL UNIQUE,

    title VARCHAR(100) NOT NULL,
    description VARCHAR(500) NOT NULL,

    gift_reward INT UNSIGNED DEFAULT 0,
    xp_reward INT UNSIGNED DEFAULT 0,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- Record achievements unlocked by players.
CREATE TABLE IF NOT EXISTS user_achievements (
    user_id BIGINT UNSIGNED NOT NULL,

    achievement_id INT UNSIGNED NOT NULL,

    session_id BIGINT UNSIGNED NULL,

    unlocked_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (user_id, achievement_id),

    FOREIGN KEY (user_id)
        REFERENCES users(id)
        ON DELETE CASCADE,

    FOREIGN KEY (achievement_id)
        REFERENCES achievements(id)
        ON DELETE CASCADE,

    FOREIGN KEY (session_id)
        REFERENCES game_sessions(id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- Keep a history of earned and spent gifts.
CREATE TABLE IF NOT EXISTS gift_transactions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    user_id BIGINT UNSIGNED NOT NULL,

    session_id BIGINT UNSIGNED NULL,

    amount INT NOT NULL,

    reason VARCHAR(150) NOT NULL,

    transaction_key VARCHAR(150) NOT NULL UNIQUE,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    CHECK (amount <> 0),

    FOREIGN KEY (user_id)
        REFERENCES users(id)
        ON DELETE CASCADE,

    FOREIGN KEY (session_id)
        REFERENCES game_sessions(id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- Keep a history of earned and spent magic resources.
CREATE TABLE IF NOT EXISTS magic_transactions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    user_id BIGINT UNSIGNED NOT NULL,

    session_id BIGINT UNSIGNED NULL,

    amount INT NOT NULL,

    reason VARCHAR(150) NOT NULL,

    transaction_key VARCHAR(150) NOT NULL UNIQUE,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    CHECK (amount <> 0),

    FOREIGN KEY (user_id)
        REFERENCES users(id)
        ON DELETE CASCADE,

    FOREIGN KEY (session_id)
        REFERENCES game_sessions(id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- Define the Christmas storyline.
CREATE TABLE IF NOT EXISTS story_chapters (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    chapter_code VARCHAR(80) NOT NULL UNIQUE,

    title VARCHAR(150) NOT NULL,

    description TEXT NOT NULL,

    required_completions INT UNSIGNED DEFAULT 0,

    choices_json JSON,

    gift_reward INT UNSIGNED DEFAULT 0,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- Store each player's story progress and choices.
CREATE TABLE IF NOT EXISTS user_story_progress (
    user_id BIGINT UNSIGNED NOT NULL,

    chapter_id INT UNSIGNED NOT NULL,

    status ENUM('locked', 'unlocked', 'completed')
        NOT NULL DEFAULT 'locked',

    selected_choice VARCHAR(100),

    unlocked_at DATETIME NULL,
    completed_at DATETIME NULL,

    PRIMARY KEY (user_id, chapter_id),

    FOREIGN KEY (user_id)
        REFERENCES users(id)
        ON DELETE CASCADE,

    FOREIGN KEY (chapter_id)
        REFERENCES story_chapters(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- Store friend requests and accepted friendships.
CREATE TABLE IF NOT EXISTS friendships (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    requester_id BIGINT UNSIGNED NOT NULL,

    receiver_id BIGINT UNSIGNED NOT NULL,

    status ENUM('pending', 'accepted', 'rejected')
        NOT NULL DEFAULT 'pending',

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    UNIQUE KEY unique_friend_request (
        requester_id, receiver_id
    ),

    CHECK (requester_id <> receiver_id),

    FOREIGN KEY (requester_id)
        REFERENCES users(id)
        ON DELETE CASCADE,

    FOREIGN KEY (receiver_id)
        REFERENCES users(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- Store challenges shared between players.
CREATE TABLE IF NOT EXISTS challenges (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    creator_id BIGINT UNSIGNED NOT NULL,

    receiver_id BIGINT UNSIGNED NOT NULL,

    puzzle_id BIGINT UNSIGNED NOT NULL,

    status ENUM(
        'pending',
        'accepted',
        'completed',
        'declined',
        'expired'
    ) NOT NULL DEFAULT 'pending',

    creator_score INT UNSIGNED DEFAULT 0,
    receiver_score INT UNSIGNED DEFAULT 0,

    winner_id BIGINT UNSIGNED NULL,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    expires_at DATETIME NULL,

    CHECK (creator_id <> receiver_id),

    FOREIGN KEY (creator_id)
        REFERENCES users(id)
        ON DELETE CASCADE,

    FOREIGN KEY (receiver_id)
        REFERENCES users(id)
        ON DELETE CASCADE,

    FOREIGN KEY (puzzle_id)
        REFERENCES puzzle_configurations(id)
        ON DELETE RESTRICT,

    FOREIGN KEY (winner_id)
        REFERENCES users(id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- Store the server-owned collaborative puzzle state.
CREATE TABLE IF NOT EXISTS collaborative_games (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    room_code VARCHAR(30) NOT NULL UNIQUE,

    host_id BIGINT UNSIGNED NOT NULL,

    puzzle_id BIGINT UNSIGNED NOT NULL,

    current_board JSON NOT NULL,

    state_version INT UNSIGNED NOT NULL DEFAULT 0,

    moves INT UNSIGNED DEFAULT 0,

    status ENUM(
        'waiting',
        'playing',
        'completed',
        'abandoned'
    ) NOT NULL DEFAULT 'waiting',

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    completed_at DATETIME NULL,

    FOREIGN KEY (host_id)
        REFERENCES users(id)
        ON DELETE CASCADE,

    FOREIGN KEY (puzzle_id)
        REFERENCES puzzle_configurations(id)
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- Store players participating in collaborative games.
CREATE TABLE IF NOT EXISTS collaborative_members (
    game_id BIGINT UNSIGNED NOT NULL,

    user_id BIGINT UNSIGNED NOT NULL,

    member_role ENUM('host', 'player')
        NOT NULL DEFAULT 'player',

    moves_made INT UNSIGNED DEFAULT 0,

    joined_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    last_seen_at DATETIME NULL,

    PRIMARY KEY (game_id, user_id),

    FOREIGN KEY (game_id)
        REFERENCES collaborative_games(id)
        ON DELETE CASCADE,

    FOREIGN KEY (user_id)
        REFERENCES users(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- Store adaptive predictions and baseline measurements.
CREATE TABLE IF NOT EXISTS difficulty_predictions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    user_id BIGINT UNSIGNED NOT NULL,

    session_id BIGINT UNSIGNED NULL UNIQUE,

    source_sessions JSON NOT NULL,

    model_version VARCHAR(50) NOT NULL,

    predicted_difficulty ENUM(
        'easy',
        'normal',
        'hard',
        'expert'
    ) NOT NULL,

    baseline_difficulty ENUM(
        'easy',
        'normal',
        'hard',
        'expert'
    ) NOT NULL,

    predicted_time_ms BIGINT UNSIGNED,

    baseline_time_ms BIGINT UNSIGNED,

    actual_time_ms BIGINT UNSIGNED,

    prediction_error_ms BIGINT UNSIGNED,

    baseline_error_ms BIGINT UNSIGNED,

    prediction_reason VARCHAR(500),

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    evaluated_at DATETIME NULL,

    FOREIGN KEY (user_id)
        REFERENCES users(id)
        ON DELETE CASCADE,

    FOREIGN KEY (session_id)
        REFERENCES game_sessions(id)
        ON DELETE SET NULL,

    INDEX idx_user_predictions (
        user_id, created_at
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;