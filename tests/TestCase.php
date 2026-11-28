<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    /**
     * Override setUpTraits to enforce fail-closed database isolation BEFORE
     * database traits (RefreshDatabase, DatabaseMigrations, DatabaseTransactions) execute.
     */
    protected function setUpTraits()
    {
        TestDatabaseGuard::enforce($this->app);
        return parent::setUpTraits();
    }

    /**
     * Set up the test environment with fail-closed database isolation protection.
     */
    protected function setUp(): void
    {
        parent::setUp();
        TestDatabaseGuard::enforce($this->app);
    }

    /**
     * Enforce strict test database isolation guard (Gate 3.3.4 Remediation A).
     * Prevents PHPUnit from executing against the shared development or production database.
     * Fails closed before any test can write data if the connection is not explicitly approved.
     *
     * @throws RuntimeException
     */
    public function enforceTestDatabaseIsolationGuard(): void
    {
        TestDatabaseGuard::enforce($this->app);
    }
}

