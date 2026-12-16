<?php

declare(strict_types=1);

use App\Modules\Sales\Http\CashOutPhotoController;
use App\Modules\Sales\Http\CashReportController;
use App\Modules\Sales\Http\InvoiceController;
use App\Modules\Sales\Http\InvoiceNormalizeController;
use App\Modules\Sales\Http\PublicInvoiceController;
use App\Modules\Sales\Http\PublicQuoteController;
use App\Modules\Sales\Http\PublicReceiptController;
use App\Modules\Sales\Http\PublicTabController;
use App\Modules\Sales\Http\QuoteController;
use App\Modules\Sales\Http\QuoteEmailController;
use App\Modules\Sales\Http\ReceiptController;
use App\Modules\Sales\Http\ReceiptPrintController;
use App\Modules\Sales\Http\TabStatementController;
use App\Modules\Sales\Livewire\CashDrawerPage;
use App\Modules\Sales\Livewire\QuoteList;
use App\Modules\Sales\Livewire\SaleDesk;
use App\Modules\Sales\Livewire\SaleList;
use App\Modules\Sales\Livewire\SaleShow;
use App\Modules\Sales\Livewire\SalesSettings;
use App\Modules\Sales\Livewire\TabBoard;
use Illuminate\Support\Facades\Route;

Route::middleware('admin')->prefix('admin')->group(function (): void {
    Route::livewire('/ventes', SaleList::class)->name('sales.index');
    Route::livewire('/ventes/nouvelle', SaleDesk::class)->name('sales.create');
    Route::livewire('/ventes/{sale}', SaleShow::class)->name('sales.show');
    Route::get('/ventes/{sale}/recu', ReceiptController::class)->name('sales.receipt');
    Route::post('/ventes/{sale}/recu/impression', ReceiptPrintController::class)->name('sales.receipt.printed');
    // Une facture tirée d'une vente, ou l'avoir qui l'annule, en page A4.
    Route::get('/factures/{invoice}', InvoiceController::class)->name('sales.invoice');
    Route::post('/factures/{invoice}/normaliser', InvoiceNormalizeController::class)->middleware('throttle:10,1')->name('sales.invoice.normalize');
    // Les pro-formas faits à la caisse : la liste, la page A4 (« Transformer en vente »), l'envoi.
    Route::livewire('/pro-forma', QuoteList::class)->name('sales.quotes');
    Route::get('/pro-forma/{quote}', QuoteController::class)->name('sales.quote');
    Route::post('/pro-forma/{quote}/envoi', QuoteEmailController::class)->middleware('throttle:10,1')->name('sales.quote.email');
    // Les ardoises de la salle (accueil) et le relevé d'une ardoise à imprimer.
    Route::livewire('/caisse/ma-caisse', CashDrawerPage::class)->name('drawer.index');
    Route::get('/caisse/sorties/{out}/justificatif', CashOutPhotoController::class)->name('drawer.out_photo');
    Route::get('/caisse/fermetures/{closing}', CashReportController::class)->name('drawer.report');
    Route::livewire('/caisse/ardoises', TabBoard::class)->name('tabs.index');
    Route::get('/caisse/ardoises/{tab}/releve', TabStatementController::class)->name('tabs.statement');
    // Un réglage de la direction (menu Réglages) : le reçu, puis le reste de la caisse.
    Route::livewire('/caisse/reglages', SalesSettings::class)->name('settings.sales');
});

// Le reçu en ligne du client (QR code, WhatsApp, e-mail) : lien signé, sans compte.
Route::middleware(['web', 'signed', 'throttle:60,1'])->get('/recu/{sale}', PublicReceiptController::class)->name('sales.receipt.public');

// L'ardoise en ligne du client (e-mail, WhatsApp) : lien signé, sans compte, toujours à jour.
Route::middleware(['web', 'signed', 'throttle:60,1'])->get('/ardoise/{tab}', PublicTabController::class)->name('tabs.public');

// La facture en ligne, pour la comptabilité de l'entreprise (e-mail, QR code) : lien signé, sans compte.
Route::middleware(['web', 'signed', 'throttle:60,1'])->get('/facture/{invoice}', PublicInvoiceController::class)->name('sales.invoice.public');

// Le pro-forma en ligne, pour l'entreprise (e-mail, QR code) : lien signé, sans compte.
Route::middleware(['web', 'signed', 'throttle:60,1'])->get('/pro-forma/{quote}', PublicQuoteController::class)->name('sales.quote.public');
