<?php

declare(strict_types=1);

use App\Modules\Inventory\Http\ProductPhotoController;
use App\Modules\Inventory\Livewire\StockPage;
use Illuminate\Support\Facades\Route;

Route::middleware('admin')->prefix('admin')->group(function (): void {
    Route::livewire('/produits', StockPage::class)->name('inventory.index');
    Route::get('/produits/{product}/photo', ProductPhotoController::class)->name('inventory.photo');
});
