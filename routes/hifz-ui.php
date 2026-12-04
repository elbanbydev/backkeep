<?php

declare(strict_types=1);

use Hifz\Http\Controllers\Ui\BackupController;
use Hifz\Http\Controllers\Ui\HealthController;
use Hifz\Http\Controllers\Ui\ProtectedController;
use Hifz\Http\Controllers\Ui\SettingsController;
use Illuminate\Support\Facades\Route;

Route::get('/', [BackupController::class, 'index'])->name('hifz.ui.index');
Route::post('backups', [BackupController::class, 'store'])->name('hifz.ui.run');
Route::get('backups/{backup}', [BackupController::class, 'show'])->whereNumber('backup')->name('hifz.ui.show');
Route::delete('backups/{backup}', [BackupController::class, 'destroy'])->whereNumber('backup')->name('hifz.ui.destroy');
Route::post('backups/{backup}/restore', [BackupController::class, 'restore'])->whereNumber('backup')->name('hifz.ui.restore');
Route::get('backups/{backup}/download', [BackupController::class, 'download'])->whereNumber('backup')->name('hifz.ui.download');

Route::get('health', [HealthController::class, 'show'])->name('hifz.ui.health');
Route::post('health/destinations', [HealthController::class, 'probe'])->name('hifz.ui.health.probe');

Route::get('protected', [ProtectedController::class, 'index'])->name('hifz.ui.protected');
Route::post('protected/{copy}/rollback', [ProtectedController::class, 'rollback'])->where('copy', '[A-Za-z0-9._-]+')->name('hifz.ui.protected.rollback');
Route::delete('protected/{copy}', [ProtectedController::class, 'destroy'])->where('copy', '[A-Za-z0-9._-]+')->name('hifz.ui.protected.destroy');

Route::get('settings/{tab?}', [SettingsController::class, 'show'])->name('hifz.ui.settings');
Route::put('settings', [SettingsController::class, 'update'])->name('hifz.ui.settings.update');
Route::post('settings/reset', [SettingsController::class, 'reset'])->name('hifz.ui.settings.reset');
