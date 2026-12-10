<?php

declare(strict_types=1);

use App\Modules\Clients\Livewire\ClientForm;
use App\Modules\Clients\Livewire\ClientList;
use Illuminate\Support\Facades\Route;

Route::middleware('admin')->prefix('admin')->group(function (): void {
    Route::livewire('/clients', ClientList::class)->name('clients.index');
    Route::livewire('/clients/nouveau', ClientForm::class)->name('clients.create');
    Route::livewire('/clients/{client}', ClientForm::class)->name('clients.show');
});
