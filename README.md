# Santa's Winter Puzzle Workshop

## Project Information

- Student: Isaac Owusu
- Course: CSC 6370 - Web Programming
- Semester: Fall 2026
- Project Type: Individual Graduate Project

## Project Overview

Santa's Winter Puzzle Workshop is an interactive Christmas-themed sliding puzzle application that combines adaptive gameplay, festive visual experiences, player progression, social interaction, collaborative gameplay, and predictive analytics.

The application adjusts puzzle difficulty based on previous player performance and stores gameplay information in a relational database. Players can complete puzzles, earn rewards, unlock achievements, use strategic magic resources, progress through a branching Christmas story, challenge friends, and solve puzzles collaboratively.

## Live Application

https://codd.cs.gsu.edu/~iowusu2/WP/PW/Santas-Winter-Puzzle-Workshop/

## GitHub Repository

https://github.com/isaacowusu3461/Santas-Winter-Puzzle-Workshop

## Main Features

### Core Gameplay

- Solvable sliding puzzles
- 3x3, 4x4, 6x6, 8x8, and 10x10 board sizes
- Number, image, and combined visual modes
- Three festive puzzle themes
- Legal move validation
- Puzzle timer and move tracking
- Hint and undo assistance
- Adaptive difficulty
- Puzzle previews
- Victory animations and sound effects
- Server-authoritative gameplay sessions

### Player Accounts

- User registration and authentication
- Secure password hashing
- Player profiles
- Persistent player preferences
- Day and night display modes
- Reduced-motion accessibility settings
- Customizable festive appearance
- Gameplay history and statistics

### Graduate Features

1. Advanced festive theme customization
2. Gifts, achievements, and player progression
3. Strategic magic resources and competing power-up choices
4. Branching Christmas story progression
5. Friendships, competitive challenges, and collaborative puzzles
6. Predictive gameplay analytics with baseline comparison

### Social Gameplay

- Friend requests and accepted friendships
- Competitive puzzle challenges
- Server-owned challenge results
- Collaborative puzzle rooms
- Synchronized collaborative board state
- Version-based conflict detection
- Contributor rewards

### Predictive Analytics

The application uses the player's three most recent eligible completed individual puzzles to generate a personalized prediction.

The weighted performance model is compared against a simple historical-average baseline. Predictions are recorded before gameplay completion and evaluated using actual completion times and absolute prediction errors.

Mean absolute error is used to compare the models over eligible evaluated predictions.

The predictive model is a lightweight heuristic rather than a trained machine learning model.

## Technologies Used

- HTML5
- CSS3
- JavaScript
- PHP
- MySQL
- MariaDB
- PDO
- Apache
- Git and GitHub
- Node.js for automated JavaScript testing

## Project Structure

    Santas-Winter-Puzzle-Workshop/
    ├── api/
    ├── assets/
    │   ├── audio/
    │   ├── css/
    │   └── js/
    ├── config/
    ├── database/
    │   ├── migrations/
    │   ├── schema.sql
    │   └── seed.sql
    ├── includes/
    ├── tests/
    ├── index.php
    ├── login.php
    ├── register.php
    ├── profile.php
    ├── preferences.php
    ├── leaderboard.php
    ├── achievements.php
    ├── magic.php
    ├── story.php
    ├── social.php
    ├── challenges.php
    ├── collaboration.php
    ├── collaborative-game.php
    ├── analytics.php
    ├── README.md
    ├── DEPLOYMENT.md
    └── TEST_LOG.md

## Local Installation

### Requirements

- PHP 8.1 or later
- PDO MySQL extension
- MySQL or a compatible MariaDB installation
- Node.js
- Git

### Setup

Clone the repository:

    git clone https://github.com/isaacowusu3461/Santas-Winter-Puzzle-Workshop.git

    cd Santas-Winter-Puzzle-Workshop

Create a dedicated local database.

Import the database files in the following order:

1. database/schema.sql
2. database/migrations/018_social_challenges.sql
3. database/seed.sql

Apply the migration only once to a fresh base schema.

Create a local database configuration:

    cp config/database.example.php config/database.local.php

Update the configuration with your local database credentials.

Start the PHP development server:

    php -S localhost:8000

Open:

    http://localhost:8000

The local PHP development server is intended for development and testing, not public production hosting.

## Production Deployment

The application is deployed on the Georgia State University Codd server using Apache, PHP, and MariaDB 10.3.39.

Production database credentials are stored outside the public website directory. Database installation files, automated tests, development documentation, and backups are excluded from the public deployment.

A separate Codd-compatible Apache configuration is provided in config/deployment/codd.htaccess.

See DEPLOYMENT.md for installation instructions and production configuration details.

## Security

The application implements:

- Password hashing and verification
- Prepared database statements
- CSRF protection
- Secure session management
- Session expiration
- Authentication and ownership validation
- Server-side gameplay validation
- Output escaping
- Transaction-based database operations
- Bounded transaction retries
- Duplicate action prevention
- Protected internal application directories
- Private production database credentials

## Accessibility

The application supports:

- Keyboard navigation
- Visible focus indicators
- Responsive layouts
- Day and night display modes
- Reduced-motion preferences
- Accessible gameplay controls
- Configurable sound and music

## Testing

Testing was completed throughout the development process using automated JavaScript tests, PHP tests, database integration tests, API verification, manual browser testing, security testing, and production deployment testing.

As of Commit 22:

- Automated test executions: 1,065
- Manual and other verification checks: 1,039
- Total recorded successful test executions and checks: 2,104
- Production deployment and regression checks: 86

The detailed testing history is available in TEST_LOG.md.

## Known Limitations

- Predictive analytics uses a heuristic model and does not guarantee better predictions than the baseline.
- Collaborative gameplay uses periodic polling rather than WebSocket communication.
- Competitive gameplay is designed for casual competition rather than a fully cheat-proof environment.
- Login throttling is session-based.
- Accessibility testing does not represent formal WCAG certification.
- Codd requires a simplified Apache configuration because the original configuration caused an HTTP 500 error.

## Author

Isaac Owusu

Georgia State University

Master of Science in Computer Science

CSC 6370 - Web Programming

Fall 2026
