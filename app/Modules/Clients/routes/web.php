<?php

declare(strict_types=1);

use App\Modules\Clients\Http\Controllers\ClientPhotoController;
use App\Modules\Clients\Livewire\ClientForm;
use App\Modules\Clients\Livewire\ClientList;
use App\Modules\Clients\Livewire\ClientRegister;
use Illuminate\Support\Facades\Route;

Route::middleware('admin')->prefix('admin')->group(function (): void {
    Route::livewire('/clients', ClientList::class)->name('clients.index');
    Route::livewire('/clients/nouveau', ClientRegister::class)->name('clients.create');
    Route::get('/clients/{client}/photo', ClientPhotoController::class)->name('clients.photo');
    Route::livewire('/clients/{client}', ClientForm::class)->name('clients.show');
});
