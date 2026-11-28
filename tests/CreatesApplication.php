<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;

trait CreatesApplication
{
    /**
     * Creates the application.
     */
    public function createApplication(): Application
    {
        $app = require __DIR__.'/../bootstrap/app.php';

        $app->make(Kernel::class)->bootstrap();

        if ($app->environment('testing')) {
            // Unset unused boilerplate connections (pgsql, sqlsrv) in test environment
            $connections = $app['config']->get('database.connections', []);
            unset($connections['pgsql'], $connections['sqlsrv']);

            // If mysql connection database inherited :memory: from DB_DATABASE, set to approved test DB
            if (isset($connections['mysql']) && $connections['mysql']['database'] === ':memory:') {
                $connections['mysql']['database'] = 'digital_inventory_pos_test';
            }
            $app['config']->set('database.connections', $connections);
        }

        TestDatabaseGuard::enforce($app);

        return $app;
    }
}
