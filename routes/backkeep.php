<?php

declare(strict_types=1);

use Backkeep\Http\Controllers\DownloadBackupController;
use Illuminate\Support\Facades\Route;

Route::get('backups/{backup}', DownloadBackupController::class)
    ->whereNumber('backup')
    ->name('backkeep.download');
