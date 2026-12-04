<?php

declare(strict_types=1);

namespace Backkeep\Tests;

use Illuminate\Foundation\Application;

/**
 * The same application, with the UI switched on and its saved settings going
 * to a throwaway file instead of the real storage path.
 */
abstract class UiTestCase extends TestCase
{
    protected string $settingsFile = '';

    /**
     * @param  Application  $app
     */
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $this->settingsFile = sys_get_temp_dir().'/backkeep-settings-'.bin2hex(random_bytes(6)).'.json';

        // Sessions and the web middleware group need a key the package has no
        // business shipping one for.
        $app['config']->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        $app['config']->set('app.cipher', 'AES-256-CBC');

        $app['config']->set('backkeep.ui.enabled', true);
        $app['config']->set('backkeep.ui.middleware', ['web']);
        $app['config']->set('backkeep.ui.prefix', 'backkeep');
        $app['config']->set('backkeep.ui.per_page', 5);
        $app['config']->set('backkeep.ui.settings_path', $this->settingsFile);
    }

    protected function tearDown(): void
    {
        if ($this->settingsFile !== '' && is_file($this->settingsFile)) {
            @unlink($this->settingsFile);
        }

        parent::tearDown();
    }
}
