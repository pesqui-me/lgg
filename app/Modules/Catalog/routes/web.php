<?php

declare(strict_types=1);

use App\Modules\Catalog\Http\Controllers\OfferPosterController;
use App\Modules\Catalog\Livewire\OfferList;
use App\Modules\Catalog\Livewire\OfferPage;
use App\Modules\Catalog\Livewire\OfferWizard;
use App\Modules\Catalog\Livewire\PromotionEditor;
use App\Modules\Catalog\Livewire\PromotionList;
use App\Modules\Catalog\Livewire\RegistrationFeeSettings;
use Illuminate\Support\Facades\Route;

Route::middleware('admin')->prefix('admin')->group(function (): void {
    Route::livewire('/offres', OfferList::class)->name('catalog.offers');
    Route::livewire('/offres/nouvelle', OfferWizard::class)->name('catalog.offers.create');
    // Avant /offres/{offer} : « promotions » n'est pas une offre.
    Route::livewire('/offres/promotions', PromotionList::class)->name('catalog.promotions');
    Route::livewire('/offres/promotions/nouvelle', PromotionEditor::class)->name('catalog.promotions.create');
    Route::livewire('/offres/promotions/{promotion}', PromotionEditor::class)->name('catalog.promotions.edit');
    // Un réglage de la direction (menu Réglages), rangé avec les offres qu'il touche.
    Route::livewire('/offres/frais-inscription', RegistrationFeeSettings::class)->name('settings.registration-fee');
    Route::livewire('/offres/{offer}', OfferPage::class)->name('catalog.offers.show');
    Route::livewire('/offres/{offer}/modifier', OfferWizard::class)->name('catalog.offers.edit');
    Route::get('/offres/{offer}/affiche/{club}', OfferPosterController::class)->name('catalog.offers.poster');
});
