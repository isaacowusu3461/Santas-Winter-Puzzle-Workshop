-- Initial achievement and story data.
-- Safe to execute more than once.

INSERT INTO achievements (
    achievement_code,
    title,
    description,
    gift_reward,
    xp_reward
)
VALUES
(
    'first_puzzle',
    'First Gift',
    'Complete your first puzzle.',
    10,
    25
),
(
    'three_puzzles',
    'Workshop Helper',
    'Complete three puzzles.',
    20,
    50
),
(
    'ten_puzzles',
    'Master Elf',
    'Complete ten puzzles.',
    50,
    100
),
(
    'speed_solver',
    'Christmas Express',
    'Complete a puzzle in less than 60 seconds.',
    25,
    75
),
(
    'no_assistance',
    'Independent Solver',
    'Complete a puzzle without using hints or undo.',
    30,
    75
),
(
    'large_board',
    'Winter Champion',
    'Complete a puzzle with a board size of 8 or larger.',
    50,
    150
),
(
    'all_themes',
    'Festive Explorer',
    'Complete a puzzle in every festive theme.',
    40,
    100
),
(
    'collaborative_win',
    'Christmas Teamwork',
    'Complete a collaborative puzzle.',
    35,
    100
)
ON DUPLICATE KEY UPDATE
    achievement_code = VALUES(achievement_code);


INSERT INTO story_chapters (
    chapter_code,
    title,
    description,
    required_completions,
    choices_json,
    gift_reward
)
VALUES
(
    'missing_gifts',
    'Chapter 1: The Missing Gifts',
    'Santa needs help recovering gifts scattered across the workshop.',
    1,
    '[
        {
            "id": "visit_village",
            "label": "Visit Christmas Village",
            "next": "village_rescue"
        },
        {
            "id": "explore_forest",
            "label": "Explore the Winter Forest",
            "next": "winter_journey"
        }
    ]',
    10
),
(
    'village_rescue',
    'Chapter 2A: Christmas Village Rescue',
    'Help the villagers restore their missing Christmas decorations.',
    3,
    '[
        {
            "id": "return_workshop",
            "label": "Return to the Workshop",
            "next": "final_delivery"
        }
    ]',
    25
),
(
    'winter_journey',
    'Chapter 2B: The Winter Journey',
    'Travel through the snowy forest to recover lost magical resources.',
    3,
    '[
        {
            "id": "return_workshop",
            "label": "Return to the Workshop",
            "next": "final_delivery"
        }
    ]',
    25
),
(
    'final_delivery',
    'Chapter 3: The Final Delivery',
    'Restore the remaining gifts and prepare Santa for Christmas Eve.',
    5,
    '[]',
    50
)
ON DUPLICATE KEY UPDATE
    chapter_code = VALUES(chapter_code);