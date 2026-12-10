<?php

declare(strict_types=1);

use App\Modules\Site\Http\SetSiteLocale;
use App\Modules\Site\Http\SiteController;
use App\Modules\Site\Livewire\OrderList;
use App\Modules\Site\Livewire\Purchase;
use App\Modules\Site\Livewire\Studio;
use Illuminate\Support\Facades\Route;

// Site public : une seule vitrine pour toute l'entreprise, un page par club.
Route::middleware(['web', SetSiteLocale::class])->group(function (): void {
    Route::get('/', [SiteController::class, 'home'])->name('home');
    Route::get('/clubs/{code}', [SiteController::class, 'club'])->name('site.club');
    Route::livewire('/clubs/{club}/acheter/{offer}', Purchase::class)->name('site.purchase');
    Route::get('/commande/{order}', [SiteController::class, 'order'])->name('site.order');
});

Route::middleware('admin')->prefix('admin')->group(function (): void {
    Route::livewire('/site', Studio::class)->name('site.studio');
    Route::livewire('/ventes-en-ligne', OrderList::class)->name('site.orders');
});
