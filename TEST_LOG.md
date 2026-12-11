# Project 3 - Test Log

## Santa's Winter Puzzle Workshop

Student: Isaac Owusu

Course: CSC 6370 - Web Programming

Academic Track: Graduate

Project Version: Santa's Workshop (Adaptive Play)

Team: Individual Project

## Testing Approach

Each feature is tested after implementation.
Test results are recorded before moving to the
next development phase.

## Commit 1 - Initial Project Setup

| Test | Description | Result |
|---|---|---|
| T1 | GitHub repository created successfully | PASS |
| T2 | Local project directory created | PASS |
| T3 | Required folders and files created | PASS |
| T4 | PHP installed and working | PASS |
| T5 | Initial Git commit created | PASS |
| T6 | Initial commit pushed to GitHub | PASS |

Total: 6/6 passed.

## Commit 2 - Website Layout and Navigation

| Test | Description | Result |
|---|---|---|
| T1 | Home page displays all required interface sections | PASS |
| T2 | Login page displays email and password fields | PASS |
| T3 | Registration page displays all required fields | PASS |
| T4 | Leaderboard displays filters and rankings table | PASS |
| T5 | Profile displays all planned feature sections | PASS |
| T6 | Navigation works and highlights the current page | PASS |
| T7 | Responsive layout and mobile navigation work | PASS |
| T8 | Keyboard navigation and reduced motion work | PASS |
| T9 | PHP syntax checks and JavaScript console checks pass | PASS |

Total: 9/9 passed.

## Commit 3 - Puzzle Engine and Legal Tile Movement

### Automated Tests

| Test | Description | Result |
|---|---|---|
| T1 | Default 4x4 board is valid | PASS |
| T2 | Unsupported board sizes are rejected | PASS |
| T3 | Legal move completes the puzzle | PASS |
| T4 | Illegal move does not change the board | PASS |
| T5 | Diagonal movement is rejected | PASS |
| T6 | Row wrapping is rejected | PASS |
| T7 | Invalid tile indices are rejected | PASS |
| T8 | Invalid board configurations are rejected | PASS |
| T9 | Unsolvable 4x4 board is rejected | PASS |
| T10 | Unsolvable 3x3 board is rejected | PASS |
| T11 | All supported board sizes generate solvable puzzles | PASS |
| T12 | Reset restores the original puzzle | PASS |
| T13 | Completed puzzles reject further moves | PASS |
| T14 | Game state returns an independent board copy | PASS |
| T15 | Legal moves preserve the puzzle invariant | PASS |

Automated tests: 15/15 passed.

A total of 500 shuffled puzzle configurations were
verified across the five supported board sizes.

### Manual Browser Tests

| Test | Description | Result |
|---|---|---|
| B1 | Default 4x4 puzzle board displays correctly | PASS |
| B2 | Shuffle generates a new puzzle | PASS |
| B3 | Legal moves update the board and move counter | PASS |
| B4 | Illegal moves are rejected | PASS |
| B5 | Reset restores the original puzzle | PASS |
| B6 | New Puzzle generates another puzzle | PASS |
| B7 | All five board sizes display correctly | PASS |
| B8 | Keyboard arrow controls work | PASS |
| B9 | Browser console contains no JavaScript errors | PASS |

Manual browser tests: 9/9 passed.

Total: 24/24 passed.

## Commit 4 - Timer and Game Session Management

### Automated Tests

| Test | Description | Result |
|---|---|---|
| T1 | Initial session state is ready | PASS |
| T2 | New session starts correctly | PASS |
| T3 | Timer measures elapsed time correctly | PASS |
| T4 | Timer formatting is correct | PASS |
| T5 | Valid moves are recorded | PASS |
| T6 | Invalid moves are counted separately | PASS |
| T7 | Assistance usage is tracked | PASS |
| T8 | Completion stops the timer | PASS |
| T9 | Abandoned games are recorded correctly | PASS |
| T10 | New games close unfinished sessions | PASS |
| T11 | Reset clears time and move counts | PASS |
| T12 | Completed sessions cannot be saved twice | PASS |
| T13 | Inactive sessions reject actions | PASS |
| T14 | Session history survives manager recreation | PASS |
| T15 | Corrupted history is handled safely | PASS |
| T16 | Abandoned fourth game is excluded | PASS |
| T17 | Performance statistics are calculated correctly | PASS |
| T18 | Solving a puzzle completes its game session | PASS |
| T19 | Session history returns independent copies | PASS |
| T20 | Storage failures do not stop gameplay | PASS |

Automated tests: 20/20 passed.

### Manual Browser Tests

| Test | Description | Result |
|---|---|---|
| B1 | Initial timer and Ready status display correctly | PASS |
| B2 | Timer starts when a puzzle begins | PASS |
| B3 | Legal and illegal moves are tracked correctly | PASS |
| B4 | Reset abandons the old session and starts a new one | PASS |
| B5 | New Puzzle closes the previous session | PASS |
| B6 | Board size changes start a new session | PASS |
| B7 | Game history survives page refreshes | PASS |
| B8 | Navigation records unfinished games as abandoned | PASS |
| B9 | Timer remains accurate in background tabs | PASS |
| B10 | PHP syntax and browser console checks pass | PASS |

Manual browser tests: 10/10 passed.

### Regression Testing

All 15 previous puzzle engine tests passed again.

Total new tests: 30/30 passed.

### Architecture Anchor Evidence

Three completed sessions were recorded during
automated testing. A fourth abandoned session was
excluded from the recent completed game history.

The completed game average remained unchanged
after the abandoned attempt.

This verifies the completed-session filtering
required for the upcoming adaptive difficulty system.

## Commit 5 - Hints and Undo Functionality

### Automated Tests

| Test | Description | Result |
|---|---|---|
| T1 | Initial assistance allowances are correct | PASS |
| T2 | Inactive puzzles reject assistance | PASS |
| T3 | Solved board has zero Manhattan distance | PASS |
| T4 | Near-solved board has Manhattan distance one | PASS |
| T5 | Hint identifies the solving move | PASS |
| T6 | Hint does not modify the puzzle | PASS |
| T7 | Hint usage is recorded correctly | PASS |
| T8 | Hint limit is enforced | PASS |
| T9 | Hints are legal for every board size | PASS |
| T10 | Hint selects the best legal heuristic move | PASS |
| T11 | Undo requires a previous move | PASS |
| T12 | Undo restores the previous puzzle state | PASS |
| T13 | Undo preserves cumulative move counts | PASS |
| T14 | Undo updates session state correctly | PASS |
| T15 | Undo limit is enforced | PASS |
| T16 | Assistance preserves elapsed time | PASS |
| T17 | Completed puzzles disable assistance | PASS |
| T18 | New attempts reset assistance allowances | PASS |
| T19 | Successful moves clear previous hints | PASS |
| T20 | Completed history preserves assistance usage | PASS |

Automated tests: 20/20 passed.

Hint recommendations were also verified across
100 randomly generated puzzles covering all five
supported board sizes.

### Manual Browser Tests

| Test | Description | Result |
|---|---|---|
| B1 | Initial assistance buttons and counters are correct | PASS |
| B2 | Hint highlights a legal tile | PASS |
| B3 | Hint counters update without changing the board | PASS |
| B4 | Hint limit disables the hint button | PASS |
| B5 | Legal movement removes the previous highlight | PASS |
| B6 | Undo restores the previous board | PASS |
| B7 | Undo counters and limits work correctly | PASS |
| B8 | Assistance preserves the timer and move count | PASS |
| B9 | Reset and New Puzzle restore assistance allowances | PASS |
| B10 | Hints work across all five board sizes | PASS |
| B11 | Reduced motion disables hint animation | PASS |
| B12 | Assistance usage persists in session history | PASS |
| B13 | PHP syntax and browser console checks pass | PASS |

Manual browser tests: 13/13 passed.

### Regression Testing

All 15 puzzle engine tests and all 20 game session
tests passed again.

Total regression tests: 35/35 passed.

Total new tests: 33/33 passed.

### Implementation Notes

Hints use Manhattan distance to recommend a legal
move without automatically changing the puzzle.

Undo restores the previous board while preserving
the cumulative successful move count.

Each attempt currently allows three hints and
three undo actions.

Assistance usage is recorded in game session
history for future adaptive difficulty calculations.

## Commit 6 - Festive Image Tiles and Visual Modes

### Automated Tests

| Test | Description | Result |
|---|---|---|
| T1 | Default visual preferences are correct | PASS |
| T2 | All three festive themes are supported | PASS |
| T3 | Invalid themes are rejected | PASS |
| T4 | All visual modes are supported | PASS |
| T5 | Invalid visual modes are rejected | PASS |
| T6 | All local theme assets exist | PASS |
| T7 | First tile uses the top-left image section | PASS |
| T8 | Top-right tile uses the correct image section | PASS |
| T9 | Final numbered tile uses the correct image section | PASS |
| T10 | Image scaling supports every board size | PASS |
| T11 | Every tile has valid image coordinates | PASS |
| T12 | Invalid tile values are rejected | PASS |
| T13 | Unsupported board sizes are rejected | PASS |
| T14 | Numbers mode hides image portions | PASS |
| T15 | Image mode hides visible numbers | PASS |
| T16 | Combined mode displays images and numbers | PASS |
| T17 | Visual preferences survive recreation | PASS |
| T18 | Corrupted preferences are handled safely | PASS |
| T19 | Visual settings work without storage | PASS |
| T20 | Visual changes preserve puzzle state | PASS |

Automated tests: 20/20 passed.

### Manual Browser Tests

| Test | Description | Result |
|---|---|---|
| B1 | Default visual mode displays correctly | PASS |
| B2 | Santa's Workshop image displays correctly | PASS |
| B3 | Christmas Village theme displays correctly | PASS |
| B4 | Winter Wonderland theme displays correctly | PASS |
| B5 | Combined mode displays images and numbers | PASS |
| B6 | Image-only mode hides visible numbers | PASS |
| B7 | Numbers-only mode removes image portions | PASS |
| B8 | Image portions move with their corresponding tiles | PASS |
| B9 | Visual changes preserve board, timer and moves | PASS |
| B10 | Images scale across all five board sizes | PASS |
| B11 | Hints and undo work with image tiles | PASS |
| B12 | Visual preferences survive page refreshes | PASS |
| B13 | Images display correctly on narrow screens | PASS |
| B14 | Reduced motion disables theme transitions | PASS |
| B15 | Missing images trigger numbers-only fallback | PASS |
| B16 | PHP and JavaScript syntax checks pass | PASS |

Manual browser tests: 16/16 passed.

### Regression Testing

Puzzle engine: 15/15 passed.
Game session: 20/20 passed.
Puzzle assistance: 20/20 passed.

Total regression tests: 55/55 passed.

Total new tests: 36/36 passed.

### Issues Encountered and Resolved

During initial regression testing, the assistance
test file could not be located. One or more SVG
assets were also empty, causing the local asset
validation test to fail.

The required files were corrected and all automated
and manual tests subsequently passed.

### Implementation Notes

Three original festive SVG illustrations are stored
locally within the project.

CSS background positioning assigns image sections
according to each tile's correct position.

The visual controller updates tile presentation
without modifying the underlying puzzle state.

Theme and visual mode preferences are saved using
local storage.

## Commit 7 - Audio and Victory Animations

### Automated Tests

| Test | Description | Result |
|---|---|---|
| T1 | Default audio settings are correct | PASS |
| T2 | Initial music tempo is calm | PASS |
| T3 | Music intensifies after 30 seconds | PASS |
| T4 | Music intensifies after 60 seconds | PASS |
| T5 | Music reaches maximum tempo after 120 seconds | PASS |
| T6 | Invalid elapsed time uses the default tempo | PASS |
| T7 | Music intensity labels are correct | PASS |
| T8 | Valid volume settings are accepted | PASS |
| T9 | Invalid volume settings are rejected | PASS |
| T10 | All required sound effects are supported | PASS |
| T11 | Invalid sound effects are rejected | PASS |
| T12 | Audio cannot play before initialization | PASS |
| T13 | Audio initialization resumes the context | PASS |
| T14 | Unsupported audio does not crash the game | PASS |
| T15 | Sound and volume preferences persist | PASS |
| T16 | Music remains disabled after recreation | PASS |
| T17 | Corrupted audio preferences are handled safely | PASS |
| T18 | Audio works when storage is unavailable | PASS |
| T19 | Background music starts and stops correctly | PASS |
| T20 | Disabled sound effects do not play | PASS |
| T21 | Victory effect schedules the correct notes | PASS |
| T22 | Volume changes update both audio channels | PASS |
| T23 | Music tempo updates without restarting audio | PASS |
| T24 | Shutdown stops music and sound effects | PASS |

Automated tests: 24/24 passed.

### Manual Browser Tests

| Test | Description | Result |
|---|---|---|
| B1 | Audio does not autoplay after page refresh | PASS |
| B2 | Background music plays after user interaction | PASS |
| B3 | Disabling music immediately stops playback | PASS |
| B4 | Volume control adjusts audio correctly | PASS |
| B5 | Legal moves produce the correct sound | PASS |
| B6 | Illegal moves produce the error sound | PASS |
| B7 | Hints produce a magical chime | PASS |
| B8 | Undo produces a descending chime | PASS |
| B9 | Sound effects can be disabled | PASS |
| B10 | Music intensity increases during gameplay | PASS |
| B11 | Tiles animate smoothly during movement | PASS |
| B12 | Tile animations work with image modes | PASS |
| B13 | Victory melody, confetti and completion panel work | PASS |
| B14 | Background music stops when a puzzle is completed | PASS |
| B15 | Starting another puzzle clears the celebration | PASS |
| B16 | Reduced motion disables movement and confetti | PASS |
| B17 | Audio preferences persist without music autoplay | PASS |
| B18 | Navigation stops active game audio | PASS |
| B19 | PHP and JavaScript syntax checks pass | PASS |

Manual browser tests: 19/19 passed.

### Regression Testing

Puzzle engine: 15/15 passed.
Game session: 20/20 passed.
Puzzle assistance: 20/20 passed.
Puzzle visuals: 20/20 passed.

Total regression tests: 75/75 passed.

Total new tests: 43/43 passed.

### Issues Encountered and Resolved

An unexpected closing parenthesis initially caused
a JavaScript syntax error in effects-controller.js.

The issue was resolved before final browser testing.

### Implementation Notes

The Web Audio API generates an original festive
melody and six different sound effects.

Background music increases in tempo according to
the elapsed game time.

Audio requires user interaction before playback.

Tile movement animations use the Web Animations API.

Victory celebrations include a completion panel,
victory melody and temporary confetti animation.

Reduced motion preferences disable movement
animations while preserving completion feedback.

The near-solved architecture anchor board was
used to verify the victory completion boundary.

## Commit 8 - MySQL Database Schema and PHP Connection

### Automated Database Tests

| Test | Description | Result |
|---|---|---|
| T1 | PDO MySQL driver is available | PASS |
| T2 | Database connection succeeds | PASS |
| T3 | PDO connection is reused | PASS |
| T4 | Native prepared statements are enabled | PASS |
| T5 | Database connection uses utf8mb4 | PASS |
| T6 | All 17 required tables exist | PASS |
| T7 | Initial achievements exist | PASS |
| T8 | Initial story chapters exist | PASS |
| T9 | Story branching choices are stored | PASS |
| T10 | User records can be created | PASS |
| T11 | Duplicate emails are rejected | PASS |
| T12 | Duplicate usernames are rejected | PASS |
| T13 | Player profiles can be created | PASS |
| T14 | Default player preferences are correct | PASS |
| T15 | Invalid profile references are rejected | PASS |
| T16 | Puzzle configurations can be stored | PASS |
| T17 | Unsupported board sizes are rejected | PASS |
| T18 | Abandoned games are excluded from completed history | PASS |
| T19 | Prepared statements treat SQL input as data | PASS |
| T20 | Failed transactions are rolled back | PASS |
| T21 | Deleting a user removes the related profile | PASS |
| T22 | Duplicate achievements are rejected | PASS |
| T23 | Duplicate gift transactions are rejected | PASS |
| T24 | Collaborative games have a state version | PASS |
| T25 | Predictions and baseline values can be stored | PASS |

Automated database tests: 25/25 passed.

### Manual Tests

| Test | Description | Result |
|---|---|---|
| B1 | MySQL installation and service verified | PASS |
| B2 | All 17 database tables exist | PASS |
| B3 | Eight achievements and four story chapters exist | PASS |
| B4 | Application uses a restricted database account | PASS |
| B5 | Health endpoint returns HTTP 200 | PASS |
| B6 | Unsupported HTTP method returns HTTP 405 | PASS |
| B7 | Database failure returns HTTP 503 | PASS |
| B8 | Database connection recovers after restart | PASS |
| B9 | Repeated imports do not duplicate seed data | PASS |
| B10 | Private database credentials are excluded from Git | PASS |
| B11 | Temporary database test records are cleaned up | PASS |
| B12 | Existing frontend gameplay remains functional | PASS |
| B13 | PHP syntax checks pass | PASS |

Manual tests: 13/13 passed.

### Regression Testing

Puzzle engine: 15/15 passed.
Game session: 20/20 passed.
Puzzle assistance: 20/20 passed.
Puzzle visuals: 20/20 passed.
Game audio: 24/24 passed.

Total regression tests: 99/99 passed.

Total new tests: 38/38 passed.

### Issues Encountered and Resolved

Two separate MySQL installations were running
or attempting to use the same ports and sockets.

The standalone MySQL service was stopped to
resolve the conflict with Homebrew MySQL.

The Homebrew MySQL root password was reset
without deleting existing database files.

An application account authentication error
was resolved by resetting the application
password and granting the required permissions.

### Implementation Notes

The database contains 17 relational tables
supporting authentication, player profiles,
preferences, gameplay, achievements, rewards,
story progression, social features and analytics.

PDO prepared statements protect parameterized
queries against SQL injection.

Database transactions support atomic operations
and automatic rollback on failure.

The application uses a restricted MySQL account
instead of the root account.

Private database credentials are excluded from Git.

Three completed sessions and one abandoned session
were used to verify the adaptive gameplay
architecture requirement.

Abandoned sessions are excluded from completed
game performance calculations.

The database schema and seed scripts can be
executed repeatedly without duplicating seed data.

## Commit 9 - User Registration, Login and Authentication

### Automated Authentication Tests

| Test | Description | Result |
|---|---|---|
| T1 | Valid registration data is accepted | PASS |
| T2 | Missing registration fields are rejected | PASS |
| T3 | Invalid usernames are rejected | PASS |
| T4 | Short usernames are rejected | PASS |
| T5 | Long usernames are rejected | PASS |
| T6 | Invalid email addresses are rejected | PASS |
| T7 | Empty display names are rejected | PASS |
| T8 | Long display names are rejected | PASS |
| T9 | Short passwords are rejected | PASS |
| T10 | Oversized passwords are rejected | PASS |
| T11 | Password confirmation is validated | PASS |
| T12 | Invalid input types are rejected | PASS |
| T13 | Registration creates a user account | PASS |
| T14 | Passwords are stored securely | PASS |
| T15 | Registration creates a player profile | PASS |
| T16 | Registration creates default preferences | PASS |
| T17 | Duplicate email registration is rejected | PASS |
| T18 | Duplicate username registration is rejected | PASS |
| T19 | Correct credentials authenticate the player | PASS |
| T20 | Incorrect passwords are rejected | PASS |
| T21 | Unknown accounts are rejected | PASS |
| T22 | Email login is case insensitive | PASS |
| T23 | Disabled accounts cannot log in | PASS |
| T24 | SQL injection login attempts fail | PASS |
| T25 | Login responses exclude password hashes | PASS |
| T26 | Registered player profiles can be retrieved | PASS |
| T27 | CSRF tokens are generated correctly | PASS |
| T28 | Valid CSRF tokens are accepted | PASS |
| T29 | Invalid CSRF tokens are rejected | PASS |
| T30 | HTML output is escaped safely | PASS |

Automated authentication tests: 30/30 passed.

### Manual Browser Tests

| Test | Description | Result |
|---|---|---|
| B1 | Guest navigation and gameplay work | PASS |
| B2 | Protected profile redirects guests | PASS |
| B3 | Successful registration redirects to login | PASS |
| B4 | Duplicate registration is prevented | PASS |
| B5 | Invalid registration is rejected | PASS |
| B6 | Incorrect login credentials are rejected | PASS |
| B7 | Successful login redirects to profile | PASS |
| B8 | Authenticated navigation displays correctly | PASS |
| B9 | Player profile information is correct | PASS |
| B10 | Authentication persists across pages | PASS |
| B11 | Session ID changes after authentication | PASS |
| B12 | Session cookie security attributes are correct | PASS |
| B13 | Authenticated gameplay remains functional | PASS |
| B14 | Logout removes authenticated access | PASS |
| B15 | Logout rejects unsupported HTTP methods | PASS |
| B16 | Logout rejects invalid CSRF tokens | PASS |
| B17 | Registration rejects invalid CSRF tokens | PASS |
| B18 | Login rejects invalid CSRF tokens | PASS |
| B19 | Login attempt throttling works | PASS |
| B20 | Responsive layout and keyboard accessibility work | PASS |
| B21 | Account, profile and preference records are verified | PASS |
| B22 | PHP syntax and browser console checks pass | PASS |

Manual browser tests: 22/22 passed.

### Regression Testing

Puzzle engine: 15/15 passed.
Game session: 20/20 passed.
Puzzle assistance: 20/20 passed.
Puzzle visuals: 20/20 passed.
Game audio: 24/24 passed.
Database: 25/25 passed.

Total regression tests: 124/124 passed.

Total new tests: 52/52 passed.

### Implementation Notes

Registration creates a user account, player profile
and default preferences in a single database transaction.

Passwords are hashed using PHP password_hash()
and verified using password_verify().

Authentication uses PHP sessions with session ID
regeneration after successful login.

Sessions expire after 30 minutes of inactivity.

Registration, login and logout forms use CSRF tokens.

Login attempts are limited to five failed attempts
within a five-minute browser session window.

Protected profile pages require authentication.

Navigation changes according to authentication status.

Guest gameplay remains available without registration.

Temporary automated test accounts are removed
after testing.

Persistent account preferences and online gameplay
history will be implemented in subsequent commits.

## Overall Test Summary

| Commit | Passed | Failed |
|---|---:|---:|
| Commit 1 | 6 | 0 |
| Commit 2 | 9 | 0 |
| Commit 3 | 24 | 0 |
| Commit 4 | 30 | 0 |
| Commit 5 | 33 | 0 |
| Commit 6 | 36 | 0 |
| Commit 7 | 43 | 0 |
| Commit 8 | 38 | 0 |
| Commit 9 | 52 | 0 |
| Total | 271 | 0 |

Unique automated tests: 154

Setup and manual tests: 117

Regression tests are not counted twice.

All tests completed so far have passed.