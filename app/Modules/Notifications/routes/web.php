<?php

declare(strict_types=1);

use App\Modules\Notifications\Livewire\Inbox;
use Illuminate\Support\Facades\Route;

Route::middleware('admin')->prefix('admin')->group(function (): void {
    Route::livewire('/notifications', Inbox::class)->name('notifications.inbox');
});
