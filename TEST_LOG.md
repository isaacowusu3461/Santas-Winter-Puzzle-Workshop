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

## Overall Test Summary

| Commit | Passed | Failed |
|---|---:|---:|
| Commit 1 | 6 | 0 |
| Commit 2 | 9 | 0 |
| Commit 3 | 24 | 0 |
| Commit 4 | 30 | 0 |
| Total | 69 | 0 |

Unique automated tests: 35

Setup and manual tests: 34

Regression tests are not counted twice.

All tests completed so far have passed.