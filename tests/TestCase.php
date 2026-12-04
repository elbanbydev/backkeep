<?php

declare(strict_types=1);

namespace Hifz\Tests;

use Hifz\HifzServiceProvider;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Orchestra\Testbench\TestCase as OrchestraTestCase;

abstract class TestCase extends OrchestraTestCase
{
    // Migrations rather than a wrapping transaction: a backup reads the
    // database as another process would, and it cannot see data that is still
    // inside an open test transaction.
    use DatabaseMigrations;

    protected string $databaseFile = '';

    protected string $backupDirectory = '';

    protected string $restoreStateFile = '';

    protected string $protectedDirectory = '';

    /**
     * @param  Application  $app
     */
    protected function defineEnvironment($app): void
    {
        if ($this->databaseFile === '') {
            $suffix = bin2hex(random_bytes(6));

            $this->databaseFile = sys_get_temp_dir().'/hifz-test-'.$suffix.'.sqlite';
            $this->backupDirectory = sys_get_temp_dir().'/hifz-backups-'.$suffix;
            $this->restoreStateFile = sys_get_temp_dir().'/hifz-restore-'.$suffix.'.json';
            $this->protectedDirectory = sys_get_temp_dir().'/hifz-protected-'.$suffix;

            if (! is_file($this->databaseFile)) {
                touch($this->databaseFile);
            }
        }

        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => $this->databaseFile,
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);

        $app['config']->set('hifz.destinations.local.path', $this->backupDirectory);
        $app['config']->set('hifz.restore.state_path', $this->restoreStateFile);
        $app['config']->set('hifz.restore.safety_path', $this->protectedDirectory);
        $app['config']->set('hifz.archive.temporary_path', sys_get_temp_dir());
        $app['config']->set('hifz.notifications.mail.enabled', false);
        $app['config']->set('hifz.retention.max_count', 10);
        $app['config']->set('mail.default', 'array');
    }

    /**
     * @param  Application  $app
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [HifzServiceProvider::class];
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
    }

    protected function tearDown(): void
    {
        // The framework rolls the schema back on the very database file this
        // test used, so the file has to outlive that call.
        parent::tearDown();

        if ($this->databaseFile !== '' && is_file($this->databaseFile)) {
            @unlink($this->databaseFile);
        }

        if ($this->restoreStateFile !== '' && is_file($this->restoreStateFile)) {
            @unlink($this->restoreStateFile);
        }

        $this->removeDirectory($this->backupDirectory);
        $this->removeDirectory($this->protectedDirectory);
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
