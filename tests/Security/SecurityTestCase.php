<?php

declare(strict_types=1);

namespace Backkeep\Tests\Security;

use Backkeep\Tests\TestCase;
use Illuminate\Foundation\Application;

/**
 * The package with its real defaults: the UI behind ['web', 'auth'], the
 * signed download route switched on, and a login route to redirect to. The
 * security tests ask the same code a real install runs.
 */
abstract class SecurityTestCase extends TestCase
{
    protected string $settingsFile = '';

    /**
     * @param  Application  $app
     */
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $this->settingsFile = sys_get_temp_dir().'/backkeep-security-settings-'.bin2hex(random_bytes(6)).'.json';

        $app['config']->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        $app['config']->set('app.cipher', 'AES-256-CBC');

        $app['config']->set('backkeep.ui.enabled', true);
        $app['config']->set('backkeep.ui.middleware', ['web', 'auth']);
        $app['config']->set('backkeep.ui.prefix', 'backkeep');
        $app['config']->set('backkeep.ui.settings_path', $this->settingsFile);

        $app['config']->set('backkeep.download.enabled', true);
        $app['config']->set('backkeep.download.prefix', 'backkeep-download');
        $app['config']->set('backkeep.download.middleware', ['web', 'signed']);
    }

    protected function defineRoutes($router): void
    {
        $router->middleware('web')->get('/login', fn (): string => 'login')->name('login');
    }

    protected function tearDown(): void
    {
        if ($this->settingsFile !== '' && is_file($this->settingsFile)) {
            @unlink($this->settingsFile);
        }

        parent::tearDown();
    }
}
