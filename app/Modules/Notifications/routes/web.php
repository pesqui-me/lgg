<?php

declare(strict_types=1);

use App\Modules\Notifications\Livewire\Inbox;
use App\Modules\Notifications\Livewire\Preferences;
use App\Modules\Notifications\Livewire\Rules;
use Illuminate\Support\Facades\Route;

Route::middleware('admin')->prefix('admin')->group(function (): void {
    Route::livewire('/notifications', Inbox::class)->name('notifications.inbox');
    Route::livewire('/notifications/reglages', Preferences::class)->name('notifications.preferences');
    Route::livewire('/notifications/regles', Rules::class)->name('notifications.rules');
});
