<?php

namespace Tests\Unit;

use RuntimeException;
use Tests\TestCase;
use Tests\TestDatabaseGuard;

class DatabaseIsolationGuardTest extends TestCase
{
    /**
     * Test that the isolation guard allows approved SQLite :memory: database.
     */
    public function test_guard_allows_approved_sqlite_memory(): void
    {
        config([
            'database.default' => 'sqlite',
            'database.connections' => [
                'sqlite' => [
                    'driver' => 'sqlite',
                    'database' => ':memory:',
                    'prefix' => '',
                ],
            ],
        ]);

        TestDatabaseGuard::enforce($this->app);
        $this->assertTrue(true, 'Approved SQLite :memory: connection successfully passed.');
    }

    /**
     * Test that the isolation guard allows approved local disposable MySQL connection.
     */
    public function test_guard_allows_approved_disposable_mysql_connection(): void
    {
        config([
            'database.default' => 'mysql',
            'database.connections' => [
                'mysql' => [
                    'driver' => 'mysql',
                    'host' => 'mysql',
                    'database' => 'digital_inventory_pos_restore_test',
                ],
            ],
        ]);

        TestDatabaseGuard::enforce($this->app);
        $this->assertTrue(true, 'Approved dedicated test database successfully passed.');
    }

    /**
     * Test that the isolation guard strictly rejects persistent file-based SQLite databases.
     */
    public function test_guard_strictly_rejects_persistent_sqlite_files(): void
    {
        config([
            'database.default' => 'sqlite',
            'database.connections' => [
                'sqlite' => [
                    'driver' => 'sqlite',
                    'database' => '/var/www/html/database/test.sqlite',
                    'prefix' => '',
                ],
            ],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("CRITICAL TEST DATABASE ISOLATION GUARD: SQLite connection 'sqlite' database must strictly be ':memory:'. Persistent file database '/var/www/html/database/test.sqlite' is strictly prohibited.");

        TestDatabaseGuard::enforce($this->app);
    }

    /**
     * Test that the isolation guard strictly rejects shared development database on MySQL.
     */
    public function test_guard_strictly_rejects_shared_development_database(): void
    {
        config([
            'database.default' => 'mysql',
            'database.connections' => [
                'mysql' => [
                    'driver' => 'mysql',
                    'host' => 'mysql',
                    'database' => 'digital_inventory_pos',
                ],
            ],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("CRITICAL TEST DATABASE ISOLATION GUARD: MySQL connection 'mysql' specifies shared development database 'digital_inventory_pos'.");

        TestDatabaseGuard::enforce($this->app);
    }

    /**
     * Test that an unapproved secondary MySQL connection is rejected even when not default.
     */
    public function test_guard_rejects_unapproved_secondary_mysql_connection(): void
    {
        config([
            'database.default' => 'sqlite',
            'database.connections' => [
                'sqlite' => [
                    'driver' => 'sqlite',
                    'database' => ':memory:',
                ],
                'secondary_mysql' => [
                    'driver' => 'mysql',
                    'host' => 'mysql',
                    'database' => 'digital_inventory_pos', // Shared DB on secondary connection!
                ],
            ],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("CRITICAL TEST DATABASE ISOLATION GUARD: MySQL connection 'secondary_mysql' specifies shared development database 'digital_inventory_pos'.");

        TestDatabaseGuard::enforce($this->app);
    }

    /**
     * Test that a secondary connection with an external host is rejected.
     */
    public function test_guard_rejects_secondary_connection_with_external_host(): void
    {
        config([
            'database.default' => 'sqlite',
            'database.connections' => [
                'sqlite' => [
                    'driver' => 'sqlite',
                    'database' => ':memory:',
                ],
                'external_conn' => [
                    'driver' => 'mysql',
                    'host' => 'stockmate.pnextmedia.com',
                    'database' => 'digital_inventory_pos_test',
                ],
            ],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("CRITICAL SECURITY VIOLATION: MySQL connection 'external_conn' uses unapproved host 'stockmate.pnextmedia.com'.");

        TestDatabaseGuard::enforce($this->app);
    }

    /**
     * Test that nested read host bypass is detected and rejected.
     */
    public function test_guard_rejects_nested_read_host_bypass(): void
    {
        config([
            'database.default' => 'mysql',
            'database.connections' => [
                'mysql' => [
                    'driver' => 'mysql',
                    'host' => '127.0.0.1', // Top-level looks safe
                    'read' => [
                        'host' => ['127.0.0.1', 'db-read.external-cloud.com'], // Remote read host!
                    ],
                    'write' => [
                        'host' => ['127.0.0.1'],
                    ],
                    'database' => 'digital_inventory_pos_test',
                ],
            ],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("CRITICAL SECURITY VIOLATION: MySQL connection 'mysql' uses unapproved host 'db-read.external-cloud.com'.");

        TestDatabaseGuard::enforce($this->app);
    }

    /**
     * Test that nested write host bypass is detected and rejected.
     */
    public function test_guard_rejects_nested_write_host_bypass(): void
    {
        config([
            'database.default' => 'mysql',
            'database.connections' => [
                'mysql' => [
                    'driver' => 'mysql',
                    'host' => '127.0.0.1',
                    'write' => [
                        'host' => 'primary.hostinger.com', // Remote write host!
                    ],
                    'database' => 'digital_inventory_pos_test',
                ],
            ],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("CRITICAL SECURITY VIOLATION: MySQL connection 'mysql' uses unapproved host 'primary.hostinger.com'.");

        TestDatabaseGuard::enforce($this->app);
    }

    /**
     * Test that unapproved remote DATABASE_URL is rejected.
     */
    public function test_guard_rejects_unapproved_database_url_remote_host(): void
    {
        config([
            'database.default' => 'mysql',
            'database.connections' => [
                'mysql' => [
                    'driver' => 'mysql',
                    'url' => 'mysql://root:pass@rds.us-east-1.amazonaws.com:3306/digital_inventory_pos_test',
                    'host' => '127.0.0.1',
                    'database' => 'digital_inventory_pos_test',
                ],
            ],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("CRITICAL SECURITY VIOLATION: Connection 'mysql' URL MySQL DATABASE_URL uses unapproved host 'rds.us-east-1.amazonaws.com'.");

        TestDatabaseGuard::enforce($this->app);
    }

    /**
     * Test that DATABASE_URL targeting the shared development database is rejected.
     */
    public function test_guard_rejects_unapproved_database_url_shared_database(): void
    {
        config([
            'database.default' => 'mysql',
            'database.connections' => [
                'mysql' => [
                    'driver' => 'mysql',
                    'url' => 'mysql://root:pass@mysql:3306/digital_inventory_pos',
                    'host' => 'mysql',
                    'database' => 'digital_inventory_pos_test',
                ],
            ],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("CRITICAL TEST DATABASE ISOLATION GUARD: Connection 'mysql' URL DATABASE_URL specifies shared development database 'digital_inventory_pos'. Prohibited.");

        TestDatabaseGuard::enforce($this->app);
    }

    /**
     * Test that an approved local DATABASE_URL passes verification.
     */
    public function test_guard_allows_approved_database_url(): void
    {
        config([
            'database.default' => 'mysql',
            'database.connections' => [
                'mysql' => [
                    'driver' => 'mysql',
                    'url' => 'mysql://root:pass@mysql:3306/digital_inventory_pos_test',
                    'host' => 'mysql',
                    'database' => 'digital_inventory_pos_test',
                ],
            ],
        ]);

        TestDatabaseGuard::enforce($this->app);
        $this->assertTrue(true, 'Approved DATABASE_URL successfully passed validation.');
    }

    /**
     * Test that unapproved database drivers fail closed.
     */
    public function test_guard_strictly_rejects_unsupported_drivers(): void
    {
        config([
            'database.default' => 'pgsql',
            'database.connections' => [
                'pgsql' => [
                    'driver' => 'pgsql',
                    'host' => '127.0.0.1',
                    'database' => 'test_db',
                ],
            ],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("TEST DATABASE ISOLATION GUARD: Connection 'pgsql' specifies unsupported database driver 'pgsql' for testing.");

        TestDatabaseGuard::enforce($this->app);
    }

    /**
     * Test that the isolation guard approves valid shadow MySQL connection matching all 5 attributes.
     */
    public function test_guard_allows_valid_shadow_connection(): void
    {
        config([
            'database.default' => 'mysql_shadow',
            'database.connections' => [
                'mysql_shadow' => [
                    'driver' => 'mysql',
                    'host' => 'mysql_shadow',
                    'port' => 3306,
                    'database' => 'digital_inventory_pos_shadow_test',
                    'username' => 'shadow_tester',
                ],
            ],
        ]);

        TestDatabaseGuard::enforce($this->app);
        $this->assertTrue(true, 'Approved shadow connection successfully passed.');
    }

    /**
     * Test that the shadow connection with wrong host fails closed.
     */
    public function test_guard_rejects_shadow_connection_with_wrong_host(): void
    {
        config([
            'database.default' => 'mysql_shadow',
            'database.connections' => [
                'mysql_shadow' => [
                    'driver' => 'mysql',
                    'host' => 'mysql', // Live host!
                    'port' => 3306,
                    'database' => 'digital_inventory_pos_shadow_test',
                    'username' => 'shadow_tester',
                ],
            ],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("CRITICAL SHADOW GUARD: Connection 'mysql_shadow' host must strictly be 'mysql_shadow'. Provided: 'mysql'.");

        TestDatabaseGuard::enforce($this->app);
    }

    /**
     * Test that the shadow connection with wrong port fails closed.
     */
    public function test_guard_rejects_shadow_connection_with_wrong_port(): void
    {
        config([
            'database.default' => 'mysql_shadow',
            'database.connections' => [
                'mysql_shadow' => [
                    'driver' => 'mysql',
                    'host' => 'mysql_shadow',
                    'port' => 3307, // Host-side port inside container!
                    'database' => 'digital_inventory_pos_shadow_test',
                    'username' => 'shadow_tester',
                ],
            ],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("CRITICAL SHADOW GUARD: Connection 'mysql_shadow' port must strictly be 3306. Provided: '3307'.");

        TestDatabaseGuard::enforce($this->app);
    }

    /**
     * Test that the shadow connection with wrong username fails closed.
     */
    public function test_guard_rejects_shadow_connection_with_wrong_username(): void
    {
        config([
            'database.default' => 'mysql_shadow',
            'database.connections' => [
                'mysql_shadow' => [
                    'driver' => 'mysql',
                    'host' => 'mysql_shadow',
                    'port' => 3306,
                    'database' => 'digital_inventory_pos_shadow_test',
                    'username' => 'root', // Forbidden root user!
                ],
            ],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("CRITICAL SHADOW GUARD: Connection 'mysql_shadow' username must strictly be 'shadow_tester'. Provided: 'root'.");

        TestDatabaseGuard::enforce($this->app);
    }

    /**
     * Test that the shadow connection with nested host override fails closed.
     */
    public function test_guard_rejects_shadow_connection_with_nested_host_override(): void
    {
        config([
            'database.default' => 'mysql_shadow',
            'database.connections' => [
                'mysql_shadow' => [
                    'driver' => 'mysql',
                    'host' => 'mysql_shadow',
                    'port' => 3306,
                    'database' => 'digital_inventory_pos_shadow_test',
                    'username' => 'shadow_tester',
                    'read' => [
                        'host' => 'mysql', // Live host leak!
                    ],
                ],
            ],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("CRITICAL SHADOW GUARD: Nested read host must strictly be 'mysql_shadow'. Provided: 'mysql'.");

        TestDatabaseGuard::enforce($this->app);
    }
}
