# Production Deployment Guide

## Project

Santa's Winter Puzzle Workshop

Isaac Owusu

CSC 6370 - Web Programming

Fall 2026

## Deployment Information

- Hosting platform: Georgia State University Codd
- Deployment date: December 14, 2026
- Web server: Apache
- PHP CLI version: 8.5.13
- Database server: MariaDB 10.3.39
- Database: iowusu2

## Production URL

https://codd.cs.gsu.edu/~iowusu2/WP/PW/Santas-Winter-Puzzle-Workshop/

## Deployment Directory

    ~/public_html/WP/PW/Santas-Winter-Puzzle-Workshop

## Private Configuration Directory

    ~/.santa-workshop/

The private directory stores production database credentials, database installation files, deployment archives, staging files, and database backups.

These files are not published through the website.

## 1. Connect to Codd

    ssh iowusu2@codd.cs.gsu.edu

## 2. Prepare Deployment Directories

    mkdir -p ~/public_html/WP/PW/Santas-Winter-Puzzle-Workshop

    mkdir -p ~/.santa-workshop/backups

    chmod 755 ~/public_html/WP/PW

    chmod 755 ~/public_html/WP/PW/Santas-Winter-Puzzle-Workshop

    chmod 700 ~/.santa-workshop

    chmod 700 ~/.santa-workshop/backups

## 3. Back Up the Existing Database

Before installing the application database, create a backup of the existing database.

    mysqldump -u iowusu2 -p --single-transaction --no-tablespaces iowusu2 > ~/.santa-workshop/backups/pre_deployment.sql

    chmod 600 ~/.santa-workshop/backups/pre_deployment.sql

Verify that the backup completed successfully before continuing.

Existing coursework tables must not be deleted or modified.

## 4. Upload Database Files

From the local project directory:

    scp -r database iowusu2@codd.cs.gsu.edu:~/.santa-workshop/

## 5. Install the Database

For a fresh application installation, import the files in the following order:

    mysql -u iowusu2 -p iowusu2 < ~/.santa-workshop/database/schema.sql

    mysql -u iowusu2 -p iowusu2 < ~/.santa-workshop/database/migrations/018_social_challenges.sql

    mysql -u iowusu2 -p iowusu2 < ~/.santa-workshop/database/seed.sql

Stop if any import fails.

The migration adds the challenge_id column, its index, and its foreign key. It must not be applied repeatedly.

The production installation created 17 application tables while preserving the existing employees table.

The seed data contains eight achievements and four story chapters.

## 6. Package the Application

From the local project directory:

    git archive --format=tar.gz --output=/tmp/santa-workshop-deployment.tar.gz HEAD

    scp /tmp/santa-workshop-deployment.tar.gz iowusu2@codd.cs.gsu.edu:~/.santa-workshop/

Only committed files are included in the deployment archive.

## 7. Extract the Application

On Codd:

    mkdir -p ~/.santa-workshop/staging

    tar -xzf ~/.santa-workshop/santa-workshop-deployment.tar.gz -C ~/.santa-workshop/staging

For subsequent deployments, use a fresh staging directory to avoid retaining outdated files.

## 8. Deploy Required Application Files

    STAGING="$HOME/.santa-workshop/staging"

    DEPLOY="$HOME/public_html/WP/PW/Santas-Winter-Puzzle-Workshop"

    mkdir -p "$DEPLOY"

    cp "$STAGING"/*.php "$DEPLOY/"

    cp -R "$STAGING/assets" "$DEPLOY/"

    cp -R "$STAGING/api" "$DEPLOY/"

    cp -R "$STAGING/includes" "$DEPLOY/"

    mkdir -p "$DEPLOY/config"

    cp "$STAGING/config/database.php" "$DEPLOY/config/"

    cp "$STAGING/config/.htaccess" "$DEPLOY/config/"

    cp "$STAGING/config/deployment/codd.htaccess" "$DEPLOY/.htaccess"

Database installation files, tests, documentation, Git metadata, and private credentials are excluded from the public deployment.

## 9. Configure Database Credentials

Create the following private file:

    ~/.santa-workshop/database.local.php

The configuration must return a PHP array containing:

- host
- port
- database
- username
- password
- charset

Use the database credentials provided for the Codd account.

Do not commit this file or place its credentials inside public_html.

Create the public application's configuration loader:

    <?php

    // Load production credentials from outside public_html.
    return require '/home/iowusu2/.santa-workshop/database.local.php';

Save the loader as:

    config/database.local.php

## 10. Configure File Permissions

    find "$DEPLOY" -type d -exec chmod 755 {} \;

    find "$DEPLOY" -type f -exec chmod 644 {} \;

    chmod 600 ~/.santa-workshop/database.local.php

Grant Apache narrowly scoped access to the private configuration:

    setfacl -m u:apache:--x ~/.santa-workshop

    setfacl -m u:apache:r-- ~/.santa-workshop/database.local.php

The private configuration directory should not be generally readable.

## 11. Configure Apache Security

Use the Codd-compatible configuration provided in:

    config/deployment/codd.htaccess

The original development configuration caused an HTTP 500 error on Codd.

Replacing it with a simplified FilesMatch configuration resolved the error.

The exact unsupported Apache directive was not identified because the system-wide Apache error log was inaccessible to the student account.

The config and includes directories also contain individual .htaccess files with:

    Require all denied

These restrictions prevent direct HTTP access to internal application files.

Application-level PHP security headers remain enabled.

## 12. Verify PHP and Database Connectivity

Navigate to the deployed application:

    cd ~/public_html/WP/PW/Santas-Winter-Puzzle-Workshop

Check PHP extensions:

    php -m | grep -Ei 'PDO|pdo_mysql|json|session|mbstring'

Check PHP syntax:

    find . -type f -name "*.php" -exec php -l {} \;

Test the database connection:

    php -r 'require "config/database.php"; echo Database::isConnected() ? "PASS\n" : "FAIL\n";'

The production connection was verified successfully using MariaDB 10.3.39.

## 13. Production Verification

The following verification categories were completed:

| Category | Passed |
| --- | ---: |
| Database and staging verification | 10 |
| Production database connection | 6 |
| Production security | 10 |
| Initial website functionality | 10 |
| Authentication and preferences | 10 |
| Gameplay and adaptive difficulty | 10 |
| Rewards, magic and story | 10 |
| Social and collaborative gameplay | 10 |
| Analytics and production quality | 10 |
| Total | 86 |

All 86 recorded production checks passed.

Production testing included authentication, persistent preferences, server-authoritative gameplay, adaptive difficulty, rewards, magic resources, story progression, competitive challenges, collaborative synchronization, predictive analytics, accessibility, and session security.

## 14. Deployment Troubleshooting

### HTTP 500 Internal Server Error

Check whether the Apache configuration contains directives that are unsupported by the hosting environment.

Use the verified Codd-compatible configuration.

Do not remove internal directory protections or expose private database credentials.

### Database Connection Failure

Verify:

- The private database configuration exists.
- The configuration loader references the correct path.
- The database credentials are correct.
- Apache has the required file access.
- PDO MySQL is available.

### Missing Assets

Verify that the assets directory was copied successfully and that the application is using paths relative to its deployment directory.

## 15. Future Updates

For subsequent deployments:

1. Back up the production database.
2. Prepare an archive from the latest committed application.
3. Extract the archive into a fresh private staging directory.
4. Deploy the required application files.
5. Apply only new database migrations when necessary.
6. Preserve the private database configuration.
7. Verify the Apache security configuration.
8. Repeat production smoke and regression testing.

Do not reinstall the database or repeat existing migrations during routine application updates.

## Deployment Status

Successfully deployed and verified on December 14, 2026.
