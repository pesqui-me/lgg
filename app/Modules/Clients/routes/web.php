<?php

declare(strict_types=1);

use App\Modules\Clients\Http\Controllers\ClientPhotoController;
use App\Modules\Clients\Http\Controllers\PhotoRelayController;
use App\Modules\Clients\Http\Controllers\RelayPhoneController;
use App\Modules\Clients\Livewire\ClientForm;
use App\Modules\Clients\Livewire\ClientList;
use App\Modules\Clients\Livewire\ClientRegister;
use Illuminate\Support\Facades\Route;

Route::middleware('admin')->prefix('admin')->group(function (): void {
    Route::livewire('/clients', ClientList::class)->name('clients.index');
    Route::livewire('/clients/nouveau', ClientRegister::class)->name('clients.create');
    Route::post('/clients/photo-relais', [PhotoRelayController::class, 'store'])->name('clients.relay.open');
    Route::get('/clients/photo-relais/{relay}', [PhotoRelayController::class, 'show'])->name('clients.relay.show');
    Route::get('/clients/photo-relais/{relay}/image', [PhotoRelayController::class, 'image'])->name('clients.relay.image');
    Route::delete('/clients/photo-relais/{relay}', [PhotoRelayController::class, 'destroy'])->name('clients.relay.close');
    Route::get('/clients/{client}/photo', ClientPhotoController::class)->name('clients.photo');
    Route::livewire('/clients/{client}', ClientForm::class)->name('clients.show');
});

// Téléphone d'un collègue : page sans compte, ouverte par le QR code du poste (lien de 10 minutes).
Route::middleware(['web', 'throttle:30,1'])->group(function (): void {
    Route::get('/photo/{token}', [RelayPhoneController::class, 'show'])->name('clients.relay.phone')->where('token', '[A-Za-z0-9]{40}');
    Route::post('/photo/{token}', [RelayPhoneController::class, 'store'])->name('clients.relay.send')->where('token', '[A-Za-z0-9]{40}');
});
