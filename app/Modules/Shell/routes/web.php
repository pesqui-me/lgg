<?php

declare(strict_types=1);

use App\Modules\Shell\Http\Controllers\SettingsController;
use Illuminate\Support\Facades\Route;

Route::middleware('admin')->group(function (): void {
    Route::view('/admin', 'shell::home')->name('admin.home');
    Route::get('/admin/reglages', SettingsController::class)->name('settings.index');
});
