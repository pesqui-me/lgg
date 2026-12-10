<?php

declare(strict_types=1);

use App\Modules\Catalog\Livewire\OfferForm;
use App\Modules\Catalog\Livewire\OfferList;
use Illuminate\Support\Facades\Route;

Route::middleware('admin')->prefix('admin')->group(function (): void {
    Route::livewire('/offres', OfferList::class)->name('catalog.offers');
    Route::livewire('/offres/nouvelle', OfferForm::class)->name('catalog.offers.create');
    Route::livewire('/offres/{offer}', OfferForm::class)->name('catalog.offers.edit');
});
