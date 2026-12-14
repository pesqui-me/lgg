<?php

declare(strict_types=1);

use App\Modules\Shell\Http\Controllers\AppController;
use App\Modules\Shell\Http\Controllers\SettingsController;
use App\Modules\Shell\Livewire\Home;
use Illuminate\Support\Facades\Route;

Route::middleware('admin')->group(function (): void {
    Route::livewire('/admin', Home::class)->name('admin.home');
    Route::get('/admin/reglages', SettingsController::class)->name('settings.index');
});

// Application installable : manifeste, icônes, service worker et page hors connexion. Sans session.
Route::get('/manifest.webmanifest', [AppController::class, 'manifest'])->name('app.manifest');
Route::get('/app-icon/{variant}.png', [AppController::class, 'icon'])->where('variant', '(maskable-)?\d+')->name('app.icon');
Route::get('/sw.js', [AppController::class, 'serviceWorker'])->name('app.service-worker');
Route::get('/hors-ligne', [AppController::class, 'offline'])->name('app.offline');
