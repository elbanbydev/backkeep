<?php

declare(strict_types=1);

use Backkeep\Http\Controllers\Ui\BackupController;
use Backkeep\Http\Controllers\Ui\HealthController;
use Backkeep\Http\Controllers\Ui\ProtectedController;
use Backkeep\Http\Controllers\Ui\SettingsController;
use Illuminate\Support\Facades\Route;

Route::get('/', [BackupController::class, 'index'])->name('backkeep.ui.index');
Route::post('backups', [BackupController::class, 'store'])->name('backkeep.ui.run');
Route::get('backups/{backup}', [BackupController::class, 'show'])->whereNumber('backup')->name('backkeep.ui.show');
Route::delete('backups/{backup}', [BackupController::class, 'destroy'])->whereNumber('backup')->name('backkeep.ui.destroy');
Route::post('backups/{backup}/restore', [BackupController::class, 'restore'])->whereNumber('backup')->name('backkeep.ui.restore');
Route::get('backups/{backup}/download', [BackupController::class, 'download'])->whereNumber('backup')->name('backkeep.ui.download');

Route::get('health', [HealthController::class, 'show'])->name('backkeep.ui.health');
Route::post('health/destinations', [HealthController::class, 'probe'])->name('backkeep.ui.health.probe');

Route::get('protected', [ProtectedController::class, 'index'])->name('backkeep.ui.protected');
Route::post('protected/{copy}/rollback', [ProtectedController::class, 'rollback'])->where('copy', '[A-Za-z0-9._-]+')->name('backkeep.ui.protected.rollback');
Route::delete('protected/{copy}', [ProtectedController::class, 'destroy'])->where('copy', '[A-Za-z0-9._-]+')->name('backkeep.ui.protected.destroy');

Route::get('settings/{tab?}', [SettingsController::class, 'show'])->name('backkeep.ui.settings');
Route::put('settings', [SettingsController::class, 'update'])->name('backkeep.ui.settings.update');
Route::post('settings/reset', [SettingsController::class, 'reset'])->name('backkeep.ui.settings.reset');
