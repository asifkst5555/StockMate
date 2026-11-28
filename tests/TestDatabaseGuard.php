<?php

namespace Tests;

use Illuminate\Contracts\Foundation\Application;
use RuntimeException;

class TestDatabaseGuard
{
    /**
     * Strictly approved local Docker MySQL hostnames.
     */
    public const APPROVED_MYSQL_HOSTS = [
        '127.0.0.1',
        'localhost',
        'mysql',
        'mysql_shadow',
    ];

    /**
     * Strictly approved disposable MySQL test database names.
     */
    public const APPROVED_MYSQL_DATABASES = [
        'digital_inventory_pos_restore_test',
        'digital_inventory_pos_test',
        'digital_inventory_pos_testing',
        'digital_inventory_pos_shadow_test',
    ];

    /**
     * Strictly required parameters for the isolated shadow MySQL connection.
     */
    public const SHADOW_CONNECTION_REQUIREMENTS = [
        'driver' => 'mysql',
        'host' => 'mysql_shadow',
        'port' => 3306,
        'database' => 'digital_inventory_pos_shadow_test',
        'username' => 'shadow_tester',
    ];

    /**
     * Enforce strict fail-closed database isolation guard across all connections.
     * Prevents test execution against shared development or production databases.
     *
     * @param Application|null $app
     * @throws RuntimeException
     */
    public static function enforce(?Application $app = null): void
    {
        // Guard only applies when running under PHPUnit or testing environment
        $isTesting = (
            (defined('PHPUNIT_COMPOSER_INSTALL') || defined('__PHPUNIT_PHAR__')) ||
            (function_exists('app') && app()->runningUnitTests()) ||
            getenv('APP_ENV') === 'testing' ||
            ($_ENV['APP_ENV'] ?? null) === 'testing'
        );

        if (!$isTesting) {
            return;
        }

        // 1. Validate environment-level DATABASE_URL override if present
        $envDatabaseUrl = getenv('DATABASE_URL') ?: ($_ENV['DATABASE_URL'] ?? ($_SERVER['DATABASE_URL'] ?? null));
        if (!empty($envDatabaseUrl)) {
            self::validateDatabaseUrl((string) $envDatabaseUrl, 'Environment DATABASE_URL');
        }

        // 2. Resolve config repository without performing database queries
        $config = null;
        if ($app && method_exists($app, 'make') && $app->bound('config')) {
            $config = $app->make('config');
        } elseif (function_exists('config')) {
            try {
                $config = config();
            } catch (\Throwable $e) {
                // Container not yet initialized; config cannot be resolved
                $config = null;
            }
        }

        if (!$config) {
            throw new RuntimeException("CRITICAL TEST SECURITY ERROR: Application configuration repository cannot be resolved for database isolation verification.");
        }

        // 3. Inspect default connection name
        $defaultConn = (string) $config->get('database.default', '');
        if (empty($defaultConn)) {
            throw new RuntimeException("CRITICAL TEST SECURITY ERROR: Default database connection is empty or unconfigured.");
        }

        // 4. Inspect EVERY configured connection under database.connections
        $connections = $config->get('database.connections');
        if (!is_array($connections) || empty($connections)) {
            throw new RuntimeException("CRITICAL TEST SECURITY ERROR: No database connections configured.");
        }

        if (!array_key_exists($defaultConn, $connections)) {
            throw new RuntimeException("CRITICAL TEST SECURITY ERROR: Default connection '{$defaultConn}' is not defined in database.connections.");
        }

        foreach ($connections as $connName => $connConfig) {
            if (!is_array($connConfig)) {
                throw new RuntimeException("CRITICAL TEST SECURITY ERROR: Database configuration for connection '{$connName}' is invalid.");
            }

            self::validateSingleConnection($connConfig, (string) $connName);
        }
    }

    /**
     * Validate an individual connection configuration.
     *
     * @param array $config
     * @param string $connName
     * @throws RuntimeException
     */
    public static function validateSingleConnection(array $config, string $connName): void
    {
        // 1. Connection-level URL override validation
        if (!empty($config['url'])) {
            self::validateDatabaseUrl((string) $config['url'], "Connection '{$connName}' URL");
        }

        $driver = strtolower((string) ($config['driver'] ?? $connName));
        $dbName = (string) ($config['database'] ?? '');

        // ==========================================
        // 2. SQLite Allowlist Verification
        // ==========================================
        if ($driver === 'sqlite') {
            if ($dbName !== ':memory:') {
                throw new RuntimeException(
                    "CRITICAL TEST DATABASE ISOLATION GUARD: SQLite connection '{$connName}' database must strictly be ':memory:'. Persistent file database '{$dbName}' is strictly prohibited."
                );
            }
            return;
        }

        // ==========================================
        // 3. MySQL Allowlist Verification
        // ==========================================
        if ($driver === 'mysql') {
            // 3a. Reject shared development database unconditionally
            if (strcasecmp($dbName, 'digital_inventory_pos') === 0) {
                throw new RuntimeException(
                    "CRITICAL TEST DATABASE ISOLATION GUARD: MySQL connection '{$connName}' specifies shared development database 'digital_inventory_pos'. " .
                    "Running tests against the development database causes record pollution, capacity exhaustion, and violates data safety rules."
                );
            }

            // 3b. Validate all hosts (top-level, read, write)
            self::validateMysqlHosts($config, $connName);

            // 3c. Strict multi-attribute validation for shadow database connection
            if (strtolower($dbName) === 'digital_inventory_pos_shadow_test') {
                self::validateShadowConnectionAttributes($config, $connName);
                return;
            }

            // 3d. Strict positive database allowlist (Disposable test DBs only)
            if (!in_array(strtolower($dbName), self::APPROVED_MYSQL_DATABASES, true)) {
                throw new RuntimeException(
                    "TEST DATABASE ISOLATION GUARD: MySQL connection '{$connName}' database '{$dbName}' is not an approved disposable test database. " .
                    "Approved test databases: " . implode(', ', self::APPROVED_MYSQL_DATABASES)
                );
            }

            return;
        }

        // ==========================================
        // 4. Reject Any Other Driver
        // ==========================================
        throw new RuntimeException(
            "TEST DATABASE ISOLATION GUARD: Connection '{$connName}' specifies unsupported database driver '{$driver}' for testing. " .
            "Tests must strictly run against SQLite (:memory:) or approved local Docker MySQL test databases."
        );
    }

    /**
     * Validate exact multi-attribute requirements for the isolated shadow MySQL connection.
     *
     * @param array $config
     * @param string $connName
     * @throws RuntimeException
     */
    public static function validateShadowConnectionAttributes(array $config, string $connName): void
    {
        $driver = strtolower((string) ($config['driver'] ?? ''));
        if ($driver !== 'mysql') {
            throw new RuntimeException("CRITICAL SHADOW GUARD: Connection '{$connName}' driver must be 'mysql'.");
        }

        $host = (string) ($config['host'] ?? '');
        if ($host !== 'mysql_shadow') {
            throw new RuntimeException("CRITICAL SHADOW GUARD: Connection '{$connName}' host must strictly be 'mysql_shadow'. Provided: '{$host}'.");
        }

        $port = isset($config['port']) ? (int) $config['port'] : 3306;
        if ($port !== 3306) {
            throw new RuntimeException("CRITICAL SHADOW GUARD: Connection '{$connName}' port must strictly be 3306. Provided: '{$port}'.");
        }

        $database = (string) ($config['database'] ?? '');
        if ($database !== 'digital_inventory_pos_shadow_test') {
            throw new RuntimeException("CRITICAL SHADOW GUARD: Connection '{$connName}' database must strictly be 'digital_inventory_pos_shadow_test'. Provided: '{$database}'.");
        }

        $username = (string) ($config['username'] ?? '');
        if ($username !== 'shadow_tester') {
            throw new RuntimeException("CRITICAL SHADOW GUARD: Connection '{$connName}' username must strictly be 'shadow_tester'. Provided: '{$username}'.");
        }

        // Validate nested read/write hosts if configured
        if (isset($config['read']['host'])) {
            $readHosts = (array) $config['read']['host'];
            foreach ($readHosts as $rh) {
                if ($rh !== 'mysql_shadow') {
                    throw new RuntimeException("CRITICAL SHADOW GUARD: Nested read host must strictly be 'mysql_shadow'. Provided: '{$rh}'.");
                }
            }
        }

        if (isset($config['write']['host'])) {
            $writeHosts = (array) $config['write']['host'];
            foreach ($writeHosts as $wh) {
                if ($wh !== 'mysql_shadow') {
                    throw new RuntimeException("CRITICAL SHADOW GUARD: Nested write host must strictly be 'mysql_shadow'. Provided: '{$wh}'.");
                }
            }
        }
    }

    /**
     * Extract and validate all hosts defined for a MySQL connection.
     * Evaluates top-level host as well as nested read and write configurations.
     *
     * @param array $config
     * @param string $connName
     * @throws RuntimeException
     */
    protected static function validateMysqlHosts(array $config, string $connName): void
    {
        $hosts = [];

        // 1. Top-level host
        if (isset($config['host'])) {
            $hosts = array_merge($hosts, (array) $config['host']);
        }

        // 2. Nested read hosts
        if (isset($config['read']['host'])) {
            $hosts = array_merge($hosts, (array) $config['read']['host']);
        }

        // 3. Nested write hosts
        if (isset($config['write']['host'])) {
            $hosts = array_merge($hosts, (array) $config['write']['host']);
        }

        if (empty($hosts)) {
            throw new RuntimeException("CRITICAL SECURITY VIOLATION: MySQL connection '{$connName}' defines no host. Host must be explicitly configured.");
        }

        foreach ($hosts as $host) {
            $normalizedHost = strtolower(trim((string) $host));
            if (!in_array($normalizedHost, self::APPROVED_MYSQL_HOSTS, true)) {
                throw new RuntimeException(
                    "CRITICAL SECURITY VIOLATION: MySQL connection '{$connName}' uses unapproved host '{$host}'. " .
                    "Tests are strictly restricted to local hosts: " . implode(', ', self::APPROVED_MYSQL_HOSTS)
                );
            }
        }
    }

    /**
     * Validate DATABASE_URL string against strict allowlists.
     *
     * @param string $url
     * @param string $context
     * @throws RuntimeException
     */
    public static function validateDatabaseUrl(string $url, string $context): void
    {
        $parsed = parse_url($url);
        if ($parsed === false || !isset($parsed['scheme'])) {
            throw new RuntimeException("CRITICAL SECURITY VIOLATION: {$context} has malformed DATABASE_URL: '{$url}'.");
        }

        $scheme = strtolower((string) $parsed['scheme']);
        $host = strtolower((string) ($parsed['host'] ?? ''));
        $path = (string) ($parsed['path'] ?? '');
        $dbName = ltrim($path, '/');

        if ($scheme === 'sqlite') {
            if ($path !== '/:memory:' && $dbName !== ':memory:') {
                throw new RuntimeException(
                    "CRITICAL TEST DATABASE ISOLATION GUARD: {$context} SQLite DATABASE_URL must strictly be ':memory:'. Provided: '{$url}'."
                );
            }
            return;
        }

        if ($scheme === 'mysql') {
            if (!in_array($host, self::APPROVED_MYSQL_HOSTS, true)) {
                throw new RuntimeException(
                    "CRITICAL SECURITY VIOLATION: {$context} MySQL DATABASE_URL uses unapproved host '{$host}'. " .
                    "Restricted to: " . implode(', ', self::APPROVED_MYSQL_HOSTS)
                );
            }

            if (strcasecmp($dbName, 'digital_inventory_pos') === 0) {
                throw new RuntimeException(
                    "CRITICAL TEST DATABASE ISOLATION GUARD: {$context} DATABASE_URL specifies shared development database 'digital_inventory_pos'. Prohibited."
                );
            }

            if (!in_array(strtolower($dbName), self::APPROVED_MYSQL_DATABASES, true)) {
                throw new RuntimeException(
                    "TEST DATABASE ISOLATION GUARD: {$context} DATABASE_URL specifies unapproved database '{$dbName}'. " .
                    "Approved: " . implode(', ', self::APPROVED_MYSQL_DATABASES)
                );
            }

            return;
        }

        throw new RuntimeException("TEST DATABASE ISOLATION GUARD: {$context} DATABASE_URL specifies unsupported scheme '{$scheme}'.");
    }
}
