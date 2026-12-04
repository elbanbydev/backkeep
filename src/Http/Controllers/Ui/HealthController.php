<?php

declare(strict_types=1);

namespace Hifz\Http\Controllers\Ui;

use Hifz\Destinations\DestinationProbe;
use Hifz\Exceptions\HifzException;
use Hifz\Health\HealthChecker;
use Hifz\HifzManager;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\View as ViewFactory;

/**
 * Is the backup system working? Runs the health and setup checks on every
 * visit, and proves each destination accepts a file when asked to.
 */
final class HealthController
{
    public function __construct(
        private readonly HealthChecker $health,
        private readonly HifzManager $hifz,
        private readonly DestinationProbe $probe,
    ) {}

    public function show(): View
    {
        /** @var view-string $view */
        $view = 'hifz::health';

        return ViewFactory::make($view, [
            'health' => $this->health->check(),
            'system' => $this->hifz->check(),
            'probe' => session('hifz_probe'),
        ]);
    }

    public function probe(): RedirectResponse
    {
        try {
            $results = $this->probe->run();
        } catch (HifzException $exception) {
            return redirect()->route('hifz.ui.health')->with('hifz_error', $exception->getMessage());
        }

        return redirect()->route('hifz.ui.health')->with('hifz_probe', $results);
    }
}
