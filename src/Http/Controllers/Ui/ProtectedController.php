<?php

declare(strict_types=1);

namespace Backkeep\Http\Controllers\Ui;

use Backkeep\BackkeepManager;
use Backkeep\Support\ProtectedCopy;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View as ViewFactory;

/**
 * The protected copies taken before restores: see them, keep them, roll back
 * to one, or delete one. Nothing here deletes on its own. A copy goes only when
 * the admin types its name and confirms.
 */
final class ProtectedController
{
    public function __construct(
        private readonly ProtectedCopy $protected,
        private readonly BackkeepManager $backkeep,
    ) {}

    public function index(Request $request): View
    {
        $highlight = $request->query('copy');

        /** @var view-string $view */
        $view = 'backkeep::protected';

        return ViewFactory::make($view, [
            'copies' => $this->protected->all(),
            'directory' => $this->protected->directory(),
            'highlight' => is_string($highlight) ? $highlight : null,
        ]);
    }

    public function rollback(Request $request, string $copy): RedirectResponse
    {
        $data = $request->validate(['confirm' => ['required', 'string']]);

        if ($this->protected->find($copy) === null) {
            return back()->with('backkeep_error', sprintf('There is no protected copy called %s.', $copy));
        }

        if (trim($data['confirm']) !== $copy) {
            return back()->with('backkeep_error', sprintf('Type the copy name exactly (%s) to roll back.', $copy));
        }

        try {
            $outcome = $this->backkeep->rollbackToProtected($copy);
        } catch (\Throwable $exception) {
            return back()->with('backkeep_error', $exception->getMessage());
        }

        return redirect()
            ->route('backkeep.ui.protected')
            ->with('backkeep_status', sprintf(
                'Rolled back to %s on attempt %d (%d statement(s), %d file(s)). The protected copy itself is untouched.',
                $copy,
                $outcome['attempts'],
                $outcome['result']->statements,
                $outcome['result']->files,
            ));
    }

    public function destroy(Request $request, string $copy): RedirectResponse
    {
        $data = $request->validate(['confirm' => ['required', 'string']]);

        if ($this->protected->find($copy) === null) {
            return back()->with('backkeep_error', sprintf('There is no protected copy called %s.', $copy));
        }

        if (trim($data['confirm']) !== $copy) {
            return back()->with('backkeep_error', sprintf('Type the copy name exactly (%s) to delete it.', $copy));
        }

        if (! $this->protected->delete($copy)) {
            return back()->with('backkeep_error', sprintf('Could not delete %s. Check the permissions on %s.', $copy, $this->protected->directory()));
        }

        return redirect()
            ->route('backkeep.ui.protected')
            ->with('backkeep_status', sprintf('Deleted %s. The state it held can no longer be restored.', $copy));
    }
}
