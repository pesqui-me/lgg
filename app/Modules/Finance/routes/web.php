<?php

declare(strict_types=1);

use App\Modules\Finance\Http\ExpenseReceiptController;
use App\Modules\Finance\Http\FinanceExportController;
use App\Modules\Finance\Livewire\BillsPage;
use App\Modules\Finance\Livewire\BudgetsPage;
use App\Modules\Finance\Livewire\ExpensesPage;
use App\Modules\Finance\Livewire\FinanceSettings;
use App\Modules\Finance\Livewire\OverviewPage;
use App\Modules\Finance\Livewire\TreasuryPage;
use Illuminate\Support\Facades\Route;

Route::middleware('admin')->prefix('admin')->group(function (): void {
    Route::livewire('/tresorerie/ensemble', OverviewPage::class)->name('finance.overview');
    Route::get('/tresorerie/export', FinanceExportController::class)->name('finance.export');
    Route::livewire('/tresorerie', TreasuryPage::class)->name('finance.index');
    Route::livewire('/tresorerie/depenses', ExpensesPage::class)->name('finance.expenses');
    Route::livewire('/tresorerie/a-payer', BillsPage::class)->name('finance.bills');
    Route::livewire('/tresorerie/budgets', BudgetsPage::class)->name('finance.budgets');
    Route::get('/tresorerie/depenses/{expense}/justificatif', ExpenseReceiptController::class)->name('finance.expense_receipt');
    Route::livewire('/tresorerie/reglages', FinanceSettings::class)->name('settings.finance');
});
