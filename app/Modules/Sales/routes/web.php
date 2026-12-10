<?php

declare(strict_types=1);

use App\Modules\Sales\Http\ReceiptController;
use App\Modules\Sales\Livewire\SaleDesk;
use App\Modules\Sales\Livewire\SaleList;
use App\Modules\Sales\Livewire\SaleShow;
use Illuminate\Support\Facades\Route;

Route::middleware('admin')->prefix('admin')->group(function (): void {
    Route::livewire('/ventes', SaleList::class)->name('sales.index');
    Route::livewire('/ventes/nouvelle', SaleDesk::class)->name('sales.create');
    Route::livewire('/ventes/{sale}', SaleShow::class)->name('sales.show');
    Route::get('/ventes/{sale}/recu', ReceiptController::class)->name('sales.receipt');
});
