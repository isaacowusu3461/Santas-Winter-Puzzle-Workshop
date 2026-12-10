<?php

declare(strict_types=1);

// Manage the application's database connection.

final class Database
{
    private static ?PDO $connection = null;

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

    // Run related database operations as one transaction.
    public static function transaction(
        callable $callback
    ): mixed {
        $connection = self::connect();

        $connection->beginTransaction();

        try {
            $result = $callback($connection);

            $connection->commit();

            return $result;

        } catch (Throwable $error) {
            if ($connection->inTransaction()) {
                $connection->rollBack();
            }

            throw $error;
        }
    }

    // Release the shared connection.
    public static function disconnect(): void
    {
        self::$connection = null;
    }
}