<?php

declare(strict_types=1);

use App\Modules\Entitlements\Livewire\EntitlementRulesSettings;
use App\Modules\Entitlements\Livewire\Renewals;
use Illuminate\Support\Facades\Route;

Route::middleware('admin')->prefix('admin')->group(function (): void {
    Route::livewire('/relances', Renewals::class)->name('entitlements.renewals');
    // Un réglage de la direction (menu Réglages) : les règles des abonnements de chaque succursale.
    Route::livewire('/abonnements/regles', EntitlementRulesSettings::class)->name('settings.entitlements');
});
