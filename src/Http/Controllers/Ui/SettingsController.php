<?php

declare(strict_types=1);

namespace Hifz\Http\Controllers\Ui;

use Hifz\Exceptions\HifzException;
use Hifz\Ui\SettingsStore;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View as ViewFactory;

/**
 * Eight tabs over the configuration, with the parts that are safe to change from
 * a browser saved to a JSON file instead of rewritten into your .env.
 */
final class SettingsController
{
    /**
     * @var list<string>
     */
    public const TABS = ['general', 'database', 'files', 'destinations', 'retention', 'notifications', 'restore', 'advanced'];

    public function __construct(private readonly SettingsStore $settings) {}

    public function show(string $tab = 'general'): View
    {
        if (! in_array($tab, self::TABS, true)) {
            $tab = 'general';
        }

        /** @var view-string $view */
        $view = 'hifz::settings';

        return ViewFactory::make($view, [
            'tab' => $tab,
            'tabs' => self::TABS,
            'values' => $this->settings->effective(),
            'overrides' => $this->settings->overrides(),
            'path' => $this->settings->path(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $tab = (string) $request->input('tab', 'general');
        $input = [];

        // PHP rewrites dots in field names, so the form sends them as double underscores.
        foreach ($request->except(['_token', '_method', 'tab']) as $name => $value) {
            $input[str_replace('__', '.', (string) $name)] = $value;
        }

        try {
            $saved = $this->settings->save($input);
        } catch (HifzException $exception) {
            return back()->with('hifz_error', $exception->getMessage());
        }

        return redirect()
            ->route('hifz.ui.settings', ['tab' => $tab])
            ->with('hifz_status', sprintf('Saved %d setting(s).', count($saved)));
    }

    public function reset(): RedirectResponse
    {
        $this->settings->reset();

        return redirect()
            ->route('hifz.ui.settings')
            ->with('hifz_status', 'Saved settings cleared. The config file decides again.');
    }
}
