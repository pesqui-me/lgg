<?php

declare(strict_types=1);

use App\Modules\Finance\Livewire\FinanceSettings;
use App\Modules\Finance\Livewire\TreasuryPage;
use Illuminate\Support\Facades\Route;

Route::middleware('admin')->prefix('admin')->group(function (): void {
    Route::livewire('/tresorerie', TreasuryPage::class)->name('finance.index');
    Route::livewire('/tresorerie/reglages', FinanceSettings::class)->name('settings.finance');
});
