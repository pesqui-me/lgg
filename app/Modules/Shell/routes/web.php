<?php

declare(strict_types=1);

use App\Modules\Shell\Http\Controllers\SettingsController;
use App\Modules\Shell\Livewire\Home;
use Illuminate\Support\Facades\Route;

Route::middleware('admin')->group(function (): void {
    Route::livewire('/admin', Home::class)->name('admin.home');
    Route::get('/admin/reglages', SettingsController::class)->name('settings.index');
});
