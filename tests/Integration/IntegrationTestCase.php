<?php

declare(strict_types=1);

namespace Hifz\Tests\Integration;

use Hifz\Tests\TestCase;

/**
 * Runs against a real MySQL, MariaDB or PostgreSQL server named by
 * HIFZ_IT_DRIVER, HIFZ_IT_HOST, HIFZ_IT_PORT, HIFZ_IT_DATABASE,
 * HIFZ_IT_USERNAME and HIFZ_IT_PASSWORD. CI starts one as a service.
 */
abstract class IntegrationTestCase extends TestCase
{
    protected function setUp(): void
    {
        if (! is_string(getenv('HIFZ_IT_DRIVER')) || getenv('HIFZ_IT_DRIVER') === '') {
            $this->markTestSkipped('Set HIFZ_IT_DRIVER to run against a real database server.');
        }

        parent::setUp();
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('database.connections.testing', [
            'driver' => getenv('HIFZ_IT_DRIVER') ?: 'mysql',
            'host' => getenv('HIFZ_IT_HOST') ?: '127.0.0.1',
            'port' => getenv('HIFZ_IT_PORT') ?: '3306',
            'database' => getenv('HIFZ_IT_DATABASE') ?: 'hifz',
            'username' => getenv('HIFZ_IT_USERNAME') ?: 'root',
            'password' => getenv('HIFZ_IT_PASSWORD') ?: '',
            'charset' => getenv('HIFZ_IT_DRIVER') === 'pgsql' ? 'utf8' : 'utf8mb4',
            'prefix' => '',
        ]);
    }
}
