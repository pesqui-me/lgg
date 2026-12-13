<?php

declare(strict_types=1);

use App\Modules\Entitlements\Livewire\Renewals;
use Illuminate\Support\Facades\Route;

Route::middleware('admin')->prefix('admin')->group(function (): void {
    Route::livewire('/relances', Renewals::class)->name('entitlements.renewals');
});
