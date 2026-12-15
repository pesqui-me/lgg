<?php

declare(strict_types=1);

use App\Modules\Entitlements\Http\Controllers\EntitlementImportReportController;
use App\Modules\Entitlements\Http\Controllers\EntitlementImportStepController;
use App\Modules\Entitlements\Http\Controllers\EntitlementImportTemplateController;
use App\Modules\Entitlements\Livewire\EntitlementImportPage;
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
    // Reprendre les abonnements de l'ancien logiciel (direction) : fichier, vérification, paquets, rapport.
    Route::livewire('/abonnements/import', EntitlementImportPage::class)->name('settings.entitlements-import');
    Route::get('/abonnements/import/modele', EntitlementImportTemplateController::class)->name('settings.entitlements-import.template');
    Route::post('/abonnements/import/{import}/paquet', EntitlementImportStepController::class)->name('settings.entitlements-import.step');
    Route::get('/abonnements/import/{import}/rapport', EntitlementImportReportController::class)->name('settings.entitlements-import.report');
});
