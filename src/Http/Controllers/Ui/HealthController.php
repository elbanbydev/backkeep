<?php

declare(strict_types=1);

namespace Backkeep\Http\Controllers\Ui;

use Backkeep\BackkeepManager;
use Backkeep\Destinations\DestinationProbe;
use Backkeep\Exceptions\BackkeepException;
use Backkeep\Health\HealthChecker;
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
        private readonly BackkeepManager $backkeep,
        private readonly DestinationProbe $probe,
    ) {}

    public function show(): View
    {
        /** @var view-string $view */
        $view = 'backkeep::health';

        return ViewFactory::make($view, [
            'health' => $this->health->check(),
            'system' => $this->backkeep->check(),
            'probe' => session('backkeep_probe'),
        ]);
    }

    public function probe(): RedirectResponse
    {
        try {
            $results = $this->probe->run();
        } catch (BackkeepException $exception) {
            return redirect()->route('backkeep.ui.health')->with('backkeep_error', $exception->getMessage());
        }

        return redirect()->route('backkeep.ui.health')->with('backkeep_probe', $results);
    }
}
