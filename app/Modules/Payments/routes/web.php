<?php

declare(strict_types=1);

use App\Modules\Payments\Http\ReturnController;
use App\Modules\Payments\Http\WebhookController;
use App\Modules\Payments\Livewire\Checkout;
use App\Modules\Payments\Livewire\ProviderSettings;
use Illuminate\Support\Facades\Route;

// Notifications des fournisseurs : sans session ni CSRF, authentifiées par leur signature.
Route::post('/paiement/notifications/{provider}', WebhookController::class)
    ->middleware('throttle:120,1')
    ->name('payments.webhook');

Route::middleware('web')->group(function (): void {
    Route::livewire('/paiement/{payment}', Checkout::class)->name('payments.checkout');
    Route::get('/paiement/{payment}/retour', ReturnController::class)->name('payments.return');
});

Route::middleware('admin')->prefix('admin')->group(function (): void {
    Route::livewire('/paiement-en-ligne', ProviderSettings::class)->name('payments.settings');
});
