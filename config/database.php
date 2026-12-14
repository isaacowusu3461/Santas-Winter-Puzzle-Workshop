<?php

declare(strict_types=1);

// Manage the application's database connection.

final class Database
{
    private static ?PDO $connection = null;

    private const MAX_TRANSACTION_ATTEMPTS = 3;

    // Load database credentials from the local configuration.
    private static function getConfig(): array
    {
        $configFile = __DIR__ . '/database.local.php';

        if (!is_file($configFile)) {
            throw new RuntimeException(
                'Database configuration is missing.'
            );
        }

        $config = require $configFile;

        if (!is_array($config)) {
            throw new RuntimeException(
                'Invalid database configuration.'
            );
        }

        $requiredFields = [
            'host',
            'port',
            'database',
            'username',
            'password',
            'charset'
        ];

        foreach ($requiredFields as $field) {
            if (!array_key_exists($field, $config)) {
                throw new RuntimeException(
                    'Incomplete database configuration.'
                );
            }
        }

        return $config;
    }

    // Return a shared PDO connection.
    public static function connect(): PDO
    {
        if (self::$connection !== null) {
            return self::$connection;
        }

        $config = self::getConfig();

        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $config['host'],
            $config['port'],
            $config['database'],
            $config['charset']
        );

        $options = [
            PDO::ATTR_ERRMODE =>
                PDO::ERRMODE_EXCEPTION,

            PDO::ATTR_DEFAULT_FETCH_MODE =>
                PDO::FETCH_ASSOC,

            PDO::ATTR_EMULATE_PREPARES =>
                false,

            PDO::ATTR_STRINGIFY_FETCHES =>
                false
        ];

        self::$connection = new PDO(
            $dsn,
            $config['username'],
            $config['password'],
            $options
        );

        // Use consistent timestamps throughout the application.
        self::$connection->exec(
            "SET time_zone = '+00:00'"
        );

        return self::$connection;
    }

    // Execute a prepared SQL statement.
    public static function query(
        string $sql,
        array $parameters = []
    ): PDOStatement {
        $statement = self::connect()->prepare($sql);

        $statement->execute($parameters);

        return $statement;
    }

    // Check whether the database is reachable.
    public static function isConnected(): bool
    {
        try {
            $statement = self::query(
                'SELECT 1 AS connected'
            );

            $result = $statement->fetch();

            return (int) $result['connected'] === 1;

        } catch (Throwable $error) {
            return false;
        }
    }

    // Only retry errors caused by database locking conflicts.
    public static function isRetryableTransactionError(
        Throwable $error
    ): bool {
        if (!$error instanceof PDOException) {
            return false;
        }

        $driverCode = (int) (
            $error->errorInfo[1] ?? 0
        );

        return in_array(
            $driverCode,
            [1205, 1213],
            true
        );
    }

    // Run related database operations as one transaction.
    public static function transaction(
        callable $callback
    ): mixed {
        $connection = self::connect();

        // Nested transactions are not supported.
        if ($connection->inTransaction()) {
            throw new LogicException(
                'A database transaction is already active.'
            );
        }

        for (
            $attempt = 1;
            $attempt <= self::MAX_TRANSACTION_ATTEMPTS;
            $attempt++
        ) {
            $connection->beginTransaction();

            try {
                $result = $callback($connection);

                $connection->commit();

                return $result;

            } catch (Throwable $error) {

                // Undo partial changes before attempting a retry.
                if ($connection->inTransaction()) {
                    $connection->rollBack();
                }

                if (
                    $attempt >= self::MAX_TRANSACTION_ATTEMPTS ||
                    !self::isRetryableTransactionError($error)
                ) {
                    throw $error;
                }

                // Give competing transactions time to finish.
                usleep(
                    random_int(20000, 60000) * $attempt
                );
            }
        }

        throw new RuntimeException(
            'Database transaction could not be completed.'
        );
    }

    // Release the shared connection.
    public static function disconnect(): void
    {
        self::$connection = null;
    }
}