<?php

declare(strict_types=1);

use App\Modules\Catalog\Livewire\OfferList;
use App\Modules\Catalog\Livewire\OfferPage;
use App\Modules\Catalog\Livewire\OfferWizard;
use Illuminate\Support\Facades\Route;

Route::middleware('admin')->prefix('admin')->group(function (): void {
    Route::livewire('/offres', OfferList::class)->name('catalog.offers');
    Route::livewire('/offres/nouvelle', OfferWizard::class)->name('catalog.offers.create');
    Route::livewire('/offres/{offer}', OfferPage::class)->name('catalog.offers.show');
    Route::livewire('/offres/{offer}/modifier', OfferWizard::class)->name('catalog.offers.edit');
});
