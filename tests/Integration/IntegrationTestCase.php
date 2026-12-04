<?php

declare(strict_types=1);

namespace Backkeep\Tests\Integration;

use Backkeep\Tests\TestCase;

/**
 * Runs against a real MySQL, MariaDB or PostgreSQL server named by
 * BACKKEEP_IT_DRIVER, BACKKEEP_IT_HOST, BACKKEEP_IT_PORT, BACKKEEP_IT_DATABASE,
 * BACKKEEP_IT_USERNAME and BACKKEEP_IT_PASSWORD. CI starts one as a service.
 */
abstract class IntegrationTestCase extends TestCase
{
    protected function setUp(): void
    {
        if (! is_string(getenv('BACKKEEP_IT_DRIVER')) || getenv('BACKKEEP_IT_DRIVER') === '') {
            $this->markTestSkipped('Set BACKKEEP_IT_DRIVER to run against a real database server.');
        }

        parent::setUp();
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('database.connections.testing', [
            'driver' => getenv('BACKKEEP_IT_DRIVER') ?: 'mysql',
            'host' => getenv('BACKKEEP_IT_HOST') ?: '127.0.0.1',
            'port' => getenv('BACKKEEP_IT_PORT') ?: '3306',
            'database' => getenv('BACKKEEP_IT_DATABASE') ?: 'backkeep',
            'username' => getenv('BACKKEEP_IT_USERNAME') ?: 'root',
            'password' => getenv('BACKKEEP_IT_PASSWORD') ?: '',
            'charset' => getenv('BACKKEEP_IT_DRIVER') === 'pgsql' ? 'utf8' : 'utf8mb4',
            'prefix' => '',
        ]);
    }
}
