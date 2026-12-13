<?php

declare(strict_types=1);

use App\Modules\Identity\Http\Controllers\LogoutController;
use App\Modules\Identity\Http\Middleware\SetGuestLocale;
use App\Modules\Identity\Livewire\AcceptInvitationPage;
use App\Modules\Identity\Livewire\ForgotPassword;
use App\Modules\Identity\Livewire\Login;
use App\Modules\Identity\Livewire\LoginCode;
use Illuminate\Support\Facades\Route;

Route::middleware('web')->group(function (): void {
    Route::middleware(['guest', SetGuestLocale::class])->group(function (): void {
        Route::livewire('/connexion', Login::class)->name('login');
        Route::livewire('/connexion/code', LoginCode::class)->name('login.code');
        Route::livewire('/mot-de-passe-oublie', ForgotPassword::class)->name('password.request');
        Route::livewire('/invitation/{token}', AcceptInvitationPage::class)->name('invitation.show');
    });

    Route::post('/deconnexion', LogoutController::class)->middleware('auth')->name('logout');
});
