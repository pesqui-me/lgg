<?php

declare(strict_types=1);

use App\Modules\Access\Livewire\AccessSettings;
use App\Modules\Access\Livewire\RoomPage;
use Illuminate\Support\Facades\Route;

Route::middleware('admin')->prefix('admin')->group(function (): void {
    Route::livewire('/acces', RoomPage::class)->name('access.index');
    Route::livewire('/acces/reglages', AccessSettings::class)->name('settings.access');
});
