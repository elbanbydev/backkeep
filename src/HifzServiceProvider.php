<?php

declare(strict_types=1);

namespace Hifz;

use Hifz\Archives\ZipArchiver;
use Hifz\Console\CleanCommand;
use Hifz\Console\DeleteCommand;
use Hifz\Console\DestinationsCommand;
use Hifz\Console\DoctorCommand;
use Hifz\Console\ListCommand;
use Hifz\Console\NotifyTestCommand;
use Hifz\Console\ProtectedCommand;
use Hifz\Console\RecoverCommand;
use Hifz\Console\RestoreCommand;
use Hifz\Console\RunCommand;
use Hifz\Console\StatsCommand;
use Hifz\Console\TestCommand;
use Hifz\Console\UnlockCommand;
use Hifz\Console\VerifyCommand;
use Hifz\Contracts\Archiver;
use Hifz\Support\PathResolver;
use Hifz\Ui\SettingsStore;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class HifzServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/hifz.php', 'hifz');

        // Settings saved from the UI sit on top of the config file, so the file
        // stays the source of truth and a saved value is an override.
        (new SettingsStore($this->app->make('config')))->apply();

        $this->app->singleton(
            PathResolver::class,
            static fn (Application $app): PathResolver => new PathResolver($app->basePath()),
        );

        $this->app->singleton(Archiver::class, ZipArchiver::class);
        $this->app->singleton(BackupRunner::class);
        $this->app->singleton(HifzManager::class);
        $this->app->alias(HifzManager::class, 'hifz');
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'hifz');

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/hifz.php' => config_path('hifz.php'),
            ], 'hifz-config');

            $this->publishes([
                __DIR__.'/../database/migrations' => database_path('migrations'),
            ], 'hifz-migrations');

            $this->publishes([
                __DIR__.'/../resources/views' => resource_path('views/vendor/hifz'),
            ], 'hifz-views');

            $this->commands([
                RunCommand::class,
                ListCommand::class,
                StatsCommand::class,
                RestoreCommand::class,
                DeleteCommand::class,
                CleanCommand::class,
                DestinationsCommand::class,
                DoctorCommand::class,
                TestCommand::class,
                NotifyTestCommand::class,
                VerifyCommand::class,
                RecoverCommand::class,
                ProtectedCommand::class,
                UnlockCommand::class,
            ]);
        }

        $this->registerRoutes();
        $this->registerUi();
        $this->registerSchedule();
    }

    private function registerRoutes(): void
    {
        if (! (bool) config('hifz.download.enabled', false)) {
            return;
        }

        $middleware = config('hifz.download.middleware', ['web', 'signed']);
        $prefix = (string) config('hifz.download.prefix', 'hifz');

        Route::middleware(is_array($middleware) ? $middleware : ['web', 'signed'])
            ->prefix($prefix)
            ->group(__DIR__.'/../routes/hifz.php');
    }

    private function registerUi(): void
    {
        if (! (bool) config('hifz.ui.enabled', false)) {
            return;
        }

        $middleware = config('hifz.ui.middleware', ['web', 'auth']);
        $prefix = (string) config('hifz.ui.prefix', 'hifz');

        Route::middleware(is_array($middleware) ? $middleware : ['web', 'auth'])
            ->prefix($prefix)
            ->group(__DIR__.'/../routes/hifz-ui.php');
    }

    private function registerSchedule(): void
    {
        if (! (bool) config('hifz.schedule.enabled', false)) {
            return;
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $type = (string) config('hifz.schedule.type', 'full');
            $environment = config('hifz.schedule.environment');

            $arguments = [$type];

            if (is_string($environment) && trim($environment) !== '') {
                $arguments['--environment'] = trim($environment);
            }

            $event = $schedule->command('hifz:run', $arguments);

            $hour = (int) config('hifz.schedule.hour', 22);
            $minute = (int) config('hifz.schedule.minute', 15);
            $time = sprintf('%02d:%02d', $hour, $minute);
            $frequency = (string) config('hifz.schedule.frequency', 'daily');

            match ($frequency) {
                'weekly' => $event->weeklyOn(0, $time),
                'monthly' => $event->monthlyOn(1, $time),
                default => $event->dailyAt($time),
            };
        });
    }
}
