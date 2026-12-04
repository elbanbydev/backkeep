<?php

declare(strict_types=1);

namespace Backkeep\Http\Controllers;

use Backkeep\Contracts\Destination;
use Backkeep\Destinations\DestinationResolver;
use Backkeep\Models\Backup;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Serves a stored backup through a signed, expiring link.
 *
 * The route is off unless backkeep.download.enabled is true, and the link is
 * signed, so a guessed id cannot pull someone's database off the server.
 */
final class DownloadBackupController
{
    public function __invoke(Request $request, int $backup, DestinationResolver $destinations): BinaryFileResponse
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
}
