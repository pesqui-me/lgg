<?php

declare(strict_types=1);

use App\Modules\Entitlements\Livewire\EntitlementRulesSettings;
use App\Modules\Entitlements\Livewire\Renewals;
use App\Modules\Entitlements\Livewire\WeeklyReport;
use Illuminate\Support\Facades\Route;

Route::middleware('admin')->prefix('admin')->group(function (): void {
    Route::livewire('/relances', Renewals::class)->name('entitlements.renewals');
    // Le point de la semaine : gérant et direction (lien de la notification du lundi).
    Route::livewire('/relances/semaine', WeeklyReport::class)->name('entitlements.weekly');
    // Un réglage de la direction (menu Réglages) : les règles des abonnements de chaque succursale.
    Route::livewire('/abonnements/regles', EntitlementRulesSettings::class)->name('settings.entitlements');
});
