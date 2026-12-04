<?php

declare(strict_types=1);

namespace Backkeep;

use Backkeep\Archives\ZipArchiver;
use Backkeep\Console\CleanCommand;
use Backkeep\Console\DeleteCommand;
use Backkeep\Console\DestinationsCommand;
use Backkeep\Console\DoctorCommand;
use Backkeep\Console\ListCommand;
use Backkeep\Console\NotifyTestCommand;
use Backkeep\Console\ProtectedCommand;
use Backkeep\Console\RecoverCommand;
use Backkeep\Console\RestoreCommand;
use Backkeep\Console\RunCommand;
use Backkeep\Console\StatsCommand;
use Backkeep\Console\TestCommand;
use Backkeep\Console\UnlockCommand;
use Backkeep\Console\VerifyCommand;
use Backkeep\Contracts\Archiver;
use Backkeep\Support\PathResolver;
use Backkeep\Ui\SettingsStore;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class BackkeepServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/backkeep.php', 'backkeep');

        // Settings saved from the UI sit on top of the config file, so the file
        // stays the source of truth and a saved value is an override.
        (new SettingsStore($this->app->make('config')))->apply();

        $this->app->singleton(
            PathResolver::class,
            static fn (Application $app): PathResolver => new PathResolver($app->basePath()),
        );

        $this->app->singleton(Archiver::class, ZipArchiver::class);
        $this->app->singleton(BackupRunner::class);
        $this->app->singleton(BackkeepManager::class);
        $this->app->alias(BackkeepManager::class, 'backkeep');
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'backkeep');

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/backkeep.php' => config_path('backkeep.php'),
            ], 'backkeep-config');

            $this->publishes([
                __DIR__.'/../database/migrations' => database_path('migrations'),
            ], 'backkeep-migrations');

            $this->publishes([
                __DIR__.'/../resources/views' => resource_path('views/vendor/backkeep'),
            ], 'backkeep-views');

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
        if (! (bool) config('backkeep.download.enabled', false)) {
            return;
        }

        $middleware = config('backkeep.download.middleware', ['web', 'signed']);
        $prefix = (string) config('backkeep.download.prefix', 'backkeep');

        Route::middleware(is_array($middleware) ? $middleware : ['web', 'signed'])
            ->prefix($prefix)
            ->group(__DIR__.'/../routes/backkeep.php');
    }

    private function registerUi(): void
    {
        if (! (bool) config('backkeep.ui.enabled', false)) {
            return;
        }

        $middleware = config('backkeep.ui.middleware', ['web', 'auth']);
        $prefix = (string) config('backkeep.ui.prefix', 'backkeep');

        Route::middleware(is_array($middleware) ? $middleware : ['web', 'auth'])
            ->prefix($prefix)
            ->group(__DIR__.'/../routes/backkeep-ui.php');
    }

    private function registerSchedule(): void
    {
        if (! (bool) config('backkeep.schedule.enabled', false)) {
            return;
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $type = (string) config('backkeep.schedule.type', 'full');
            $environment = config('backkeep.schedule.environment');

            $arguments = [$type];

            if (is_string($environment) && trim($environment) !== '') {
                $arguments['--environment'] = trim($environment);
            }

            $event = $schedule->command('backkeep:run', $arguments);

            $hour = (int) config('backkeep.schedule.hour', 22);
            $minute = (int) config('backkeep.schedule.minute', 15);
            $time = sprintf('%02d:%02d', $hour, $minute);
            $frequency = (string) config('backkeep.schedule.frequency', 'daily');

            match ($frequency) {
                'weekly' => $event->weeklyOn(0, $time),
                'monthly' => $event->monthlyOn(1, $time),
                default => $event->dailyAt($time),
            };
        });
    }
}
