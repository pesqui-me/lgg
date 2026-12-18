<?php

declare(strict_types=1);

use App\Modules\Access\Http\Controllers\KioskController;
use App\Modules\Access\Livewire\AccessSettings;
use App\Modules\Access\Livewire\RoomPage;
use Illuminate\Support\Facades\Route;

Route::middleware('admin')->prefix('admin')->group(function (): void {
    Route::livewire('/acces', RoomPage::class)->name('access.index');
    Route::livewire('/acces/reglages', AccessSettings::class)->name('settings.access');
});

// La borne libre-service : une tablette à l'entrée, sans compte, appairée par un code.
Route::middleware(['web', 'throttle:120,1'])->prefix('borne')->group(function (): void {
    Route::get('/', [KioskController::class, 'show'])->name('access.kiosk');
    Route::get('/appairer', [KioskController::class, 'pairForm'])->name('access.kiosk.pair');
    Route::post('/appairer', [KioskController::class, 'pair'])->middleware('throttle:10,1')->name('access.kiosk.pair.store');
    Route::post('/passage', [KioskController::class, 'pass'])->name('access.kiosk.pass');
});
