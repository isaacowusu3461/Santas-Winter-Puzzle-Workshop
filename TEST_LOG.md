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

## Overall Test Summary

| Commit | Passed | Failed |
|---|---:|---:|
| Commit 1 | 6 | 0 |
| Commit 2 | 9 | 0 |
| Commit 3 | 24 | 0 |
| Total | 39 | 0 |

All tests completed so far have passed.