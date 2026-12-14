<?php

declare(strict_types=1);

use App\Modules\Clients\Http\Controllers\ClientDocumentController;
use App\Modules\Clients\Http\Controllers\ClientExportController;
use App\Modules\Clients\Http\Controllers\ClientImportPhotoController;
use App\Modules\Clients\Http\Controllers\ClientImportReportController;
use App\Modules\Clients\Http\Controllers\ClientImportStepController;
use App\Modules\Clients\Http\Controllers\ClientImportTemplateController;
use App\Modules\Clients\Http\Controllers\ClientPhotoController;
use App\Modules\Clients\Http\Controllers\ClientRecordController;
use App\Modules\Clients\Http\Controllers\MemberCardPhoneController;
use App\Modules\Clients\Http\Controllers\MemberCardsPrintController;
use App\Modules\Clients\Http\Controllers\PhotoRelayController;
use App\Modules\Clients\Http\Controllers\PreRegistrationPhotoController;
use App\Modules\Clients\Http\Controllers\PreRegistrationPosterController;
use App\Modules\Clients\Http\Controllers\RelayPhoneController;
use App\Modules\Clients\Livewire\ClientForm;
use App\Modules\Clients\Livewire\ClientGroupsSettings;
use App\Modules\Clients\Livewire\ClientImportPage;
use App\Modules\Clients\Livewire\ClientList;
use App\Modules\Clients\Livewire\ClientRegister;
use App\Modules\Clients\Livewire\MemberCardsPage;
use App\Modules\Clients\Livewire\PreRegister;
use App\Modules\Clients\Livewire\PreRegistrationSettings;
use Illuminate\Support\Facades\Route;

Route::middleware('admin')->prefix('admin')->group(function (): void {
    Route::livewire('/clients', ClientList::class)->name('clients.index');
    Route::livewire('/clients/nouveau', ClientRegister::class)->name('clients.create');
    Route::livewire('/clients/cartes', MemberCardsPage::class)->name('clients.cards');
    Route::get('/clients/cartes/imprimer', MemberCardsPrintController::class)->name('clients.cards.print');
    Route::post('/clients/photo-relais', [PhotoRelayController::class, 'store'])->name('clients.relay.open');
    Route::get('/clients/photo-relais/{relay}', [PhotoRelayController::class, 'show'])->name('clients.relay.show');
    Route::get('/clients/photo-relais/{relay}/image', [PhotoRelayController::class, 'image'])->name('clients.relay.image');
    Route::delete('/clients/photo-relais/{relay}', [PhotoRelayController::class, 'destroy'])->name('clients.relay.close');
    Route::livewire('/clients/import', ClientImportPage::class)->name('settings.clients-import');
    Route::get('/clients/import/modele', ClientImportTemplateController::class)->name('settings.clients-import.template');
    Route::post('/clients/import/photos', ClientImportPhotoController::class)->name('settings.clients-import.photo');
    Route::post('/clients/import/{import}/paquet', ClientImportStepController::class)->name('settings.clients-import.step');
    Route::get('/clients/import/{import}/rapport', ClientImportReportController::class)->name('settings.clients-import.report');
    Route::post('/clients/export', ClientExportController::class)->name('clients.export');
    Route::livewire('/clients/conventions', ClientGroupsSettings::class)->name('settings.conventions');
    Route::livewire('/clients/pre-inscription', PreRegistrationSettings::class)->name('settings.pre-registration');
    Route::get('/clients/pre-inscription/affiche/{club}', PreRegistrationPosterController::class)->name('settings.pre-registration.poster');
    Route::get('/clients/pre-inscriptions/{pre}/photo', PreRegistrationPhotoController::class)->name('clients.pre.photo');
    Route::get('/clients/{client}/photo', ClientPhotoController::class)->name('clients.photo');
    Route::get('/clients/{client}/documents/{document}', ClientDocumentController::class)->name('clients.document');
    Route::get('/clients/{client}/dossier', ClientRecordController::class)->name('clients.record');
    Route::livewire('/clients/{client}', ClientForm::class)->name('clients.show');
});

// Téléphone d'un collègue : page sans compte, ouverte par le QR code du poste (lien de 10 minutes).
Route::middleware(['web', 'throttle:30,1'])->group(function (): void {
    Route::get('/photo/{token}', [RelayPhoneController::class, 'show'])->name('clients.relay.phone')->where('token', '[A-Za-z0-9]{40}');
    Route::post('/photo/{token}', [RelayPhoneController::class, 'store'])->name('clients.relay.send')->where('token', '[A-Za-z0-9]{40}');
});

// Pré-inscription du client sur son téléphone, ouverte par l'affiche du club (sans compte).
Route::middleware(['web', 'throttle:60,1'])->group(function (): void {
    Route::livewire('/inscription/{club}', PreRegister::class)->name('clients.pre.form')->where('club', '[A-Za-z0-9_-]{1,20}');
});

// Carte de membre sur le téléphone du client (lien WhatsApp, QR code du verso), sans compte.
Route::middleware(['web', 'throttle:60,1'])->group(function (): void {
    Route::get('/carte/{token}', MemberCardPhoneController::class)->name('clients.card.phone')->where('token', '[A-Za-z2-9]{26}');
});
