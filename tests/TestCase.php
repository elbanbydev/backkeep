<?php

declare(strict_types=1);

namespace Hifz\Tests;

use Hifz\HifzServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Orchestra\Testbench\TestCase as OrchestraTestCase;

abstract class TestCase extends OrchestraTestCase
{
    use RefreshDatabase;

    protected string $databaseFile = '';

    protected string $backupDirectory = '';

    /**
     * @param \Illuminate\Foundation\Application $app
     */
    protected function defineEnvironment($app): void
    {
        $suffix = bin2hex(random_bytes(6));

        $this->databaseFile = sys_get_temp_dir() . '/hifz-test-' . $suffix . '.sqlite';
        $this->backupDirectory = sys_get_temp_dir() . '/hifz-backups-' . $suffix;

        if (! is_file($this->databaseFile)) {
            touch($this->databaseFile);
        }

        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => $this->databaseFile,
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);

        $app['config']->set('hifz.destinations.local.path', $this->backupDirectory);
        $app['config']->set('hifz.archive.temporary_path', sys_get_temp_dir());
        $app['config']->set('hifz.notifications.mail.enabled', false);
        $app['config']->set('hifz.retention.max_count', 10);
        $app['config']->set('mail.default', 'array');
    }

    /**
     * @param \Illuminate\Foundation\Application $app
     *
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [HifzServiceProvider::class];
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
    }

    protected function tearDown(): void
    {
        if ($this->databaseFile !== '' && is_file($this->databaseFile)) {
            @unlink($this->databaseFile);
        }

        $this->removeDirectory($this->backupDirectory);

        parent::tearDown();
    }

    protected function removeDirectory(string $directory): void
    {
        if ($directory === '' || ! is_dir($directory)) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($iterator as $item) {
            if (! $item instanceof \SplFileInfo) {
                continue;
            }

            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }

        @rmdir($directory);
    }
}
