<?php

declare(strict_types=1);

namespace Backkeep\Http\Controllers\Ui;

use Backkeep\BackkeepManager;
use Backkeep\Contracts\Destination;
use Backkeep\Destinations\DestinationResolver;
use Backkeep\Enums\BackupStatus;
use Backkeep\Enums\BackupType;
use Backkeep\Enums\RestoreType;
use Backkeep\Exceptions\BackkeepException;
use Backkeep\Models\Backup;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View as ViewFactory;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The pages behind the UI: the list, one backup, and the actions on it.
 *
 * Nothing here invents its own rules. A run, a restore and a delete all go
 * through BackkeepManager, so the UI and the Artisan commands do the same thing.
 */
final class BackupController
{
    public function __construct(private readonly BackkeepManager $backkeep) {}

    public function index(Request $request): View
    {
        $filters = [
            'type' => $this->filter($request, 'type'),
            'status' => $this->filter($request, 'status'),
            'environment' => $this->filter($request, 'environment'),
        ];

        $query = Backup::query()->orderByDesc('created_at')->orderByDesc('id');

        foreach ($filters as $column => $value) {
            if ($value !== null) {
                $query->where($column, $value);
            }
        }

        if (($search = $this->filter($request, 'q')) !== null) {
            $query->where('name', 'like', '%'.$search.'%');
        }

        if (($from = $this->filter($request, 'from')) !== null) {
            $query->whereDate('created_at', '>=', $from);
        }

        if (($to = $this->filter($request, 'to')) !== null) {
            $query->whereDate('created_at', '<=', $to);
        }

        $perPage = max(5, (int) config('backkeep.ui.per_page', 20));

        /** @var view-string $view */
        $view = 'backkeep::index';

        return ViewFactory::make($view, [
            'backups' => $query->paginate($perPage)->withQueryString(),
            'filters' => $filters + [
                'q' => $this->filter($request, 'q'),
                'from' => $this->filter($request, 'from'),
                'to' => $this->filter($request, 'to'),
            ],
            'stats' => $this->backkeep->stats(),
            'lastBackup' => Backup::query()->where('status', BackupStatus::Completed->value)->orderByDesc('id')->first(),
            'types' => BackupType::cases(),
            'statuses' => BackupStatus::cases(),
            'environments' => (array) config('backkeep.environments', []),
        ]);
    }

    public function show(int $backup): View
    {
        $model = Backup::query()->findOrFail($backup);

        /** @var view-string $view */
        $view = 'backkeep::show';

        return ViewFactory::make($view, [
            'backup' => $model,
            'logs' => $model->logs()->get(),
            'restoreTypes' => RestoreType::cases(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', 'string', 'in:database,files,full'],
            'environment' => ['nullable', 'string', 'max:40'],
        ]);

        try {
            $backup = $this->backkeep->run($data['type'], $data['environment'] ?? null);
        } catch (BackkeepException $exception) {
            return back()->with('backkeep_error', $exception->getMessage());
        }

        return redirect()
            ->route('backkeep.ui.show', $backup->getKey())
            ->with('backkeep_status', $backup->isCompleted()
                ? sprintf('%s is stored (%s).', $backup->name, $backup->humanSize())
                : sprintf('%s failed: %s', $backup->name, (string) $backup->error));
    }

    public function destroy(int $backup): RedirectResponse
    {
        $model = Backup::query()->findOrFail($backup);
        $name = $model->name;

        try {
            $this->backkeep->delete($backup);
        } catch (BackkeepException $exception) {
            return redirect()
                ->route('backkeep.ui.show', ['backup' => $backup])
                ->with('backkeep_error', $exception->getMessage());
        }

        return redirect()
            ->route('backkeep.ui.index')
            ->with('backkeep_status', sprintf('%s and its stored files were deleted.', $name));
    }

    public function restore(Request $request, int $backup): RedirectResponse
    {
        $model = Backup::query()->findOrFail($backup);

        $data = $request->validate([
            'type' => ['required', 'string', 'in:database,files,full'],
            'confirm' => ['required', 'string'],
        ]);

        // The typed name is the whole guard rail: a restore replaces live data,
        // and a modal that only says "are you sure" is too easy to click.
        if (trim($data['confirm']) !== $model->name) {
            return back()->with('backkeep_error', sprintf(
                'Type the backup name exactly (%s) to restore it.',
                $model->name,
            ));
        }

        try {
            $result = $this->backkeep->restore($backup, $data['type'], true);
        } catch (BackkeepException $exception) {
            return back()->with('backkeep_error', $exception->getMessage());
        }

        // A kept copy is the admin's call. Send them to the page that asks.
        if ($result->protectedCopy !== null) {
            return redirect()
                ->route('backkeep.ui.protected', ['copy' => $result->protectedCopy])
                ->with('backkeep_status', sprintf(
                    'Restored %s: %d statement(s), %d file(s). Keep or delete the protected copy below.',
                    $model->name,
                    $result->statements,
                    $result->files,
                ));
        }

        return redirect()
            ->route('backkeep.ui.show', $backup)
            ->with('backkeep_status', sprintf(
                'Restored %s: %d statement(s), %d file(s).',
                $model->name,
                $result->statements,
                $result->files,
            ));
    }

    public function download(int $backup, DestinationResolver $destinations): BinaryFileResponse
    {
        $model = Backup::query()->findOrFail($backup);
        $fileName = $model->fileName();

        $all = $destinations->all();
        $name = $model->destination ?? '';
        $destination = $all[$name] ?? ($all === [] ? false : reset($all));

        if (! $destination instanceof Destination) {
            abort(404, 'This backup is no longer stored anywhere.');
        }

        $temporary = tempnam(sys_get_temp_dir(), 'backkeep-download-');

        if ($temporary === false) {
            abort(500, 'Could not prepare the download.');
        }

        $destination->copyTo($fileName, $temporary);

        return response()->download($temporary, $fileName)->deleteFileAfterSend(true);
    }

    private function filter(Request $request, string $key): ?string
    {
        $value = $request->query($key);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
