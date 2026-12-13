<?php

declare(strict_types=1);

use App\Modules\Identity\Http\Controllers\LogoutController;
use App\Modules\Identity\Http\Controllers\StationLockController;
use App\Modules\Identity\Http\Controllers\SwitchBranchController;
use App\Modules\Identity\Http\Middleware\SetGuestLocale;
use App\Modules\Identity\Livewire\AcceptInvitationPage;
use App\Modules\Identity\Livewire\Account;
use App\Modules\Identity\Livewire\ForgotPassword;
use App\Modules\Identity\Livewire\Login;
use App\Modules\Identity\Livewire\LoginCode;
use App\Modules\Identity\Livewire\StationLock;
use App\Modules\Identity\Livewire\Stations;
use Illuminate\Support\Facades\Route;

Route::middleware('web')->group(function (): void {
    Route::middleware(['guest', SetGuestLocale::class])->group(function (): void {
        Route::livewire('/connexion', Login::class)->name('login');
        Route::livewire('/connexion/code', LoginCode::class)->name('login.code');
        Route::livewire('/poste', StationLock::class)->name('station.lock');
        Route::livewire('/mot-de-passe-oublie', ForgotPassword::class)->name('password.request');
        Route::livewire('/invitation/{token}', AcceptInvitationPage::class)->name('invitation.show');
    });

    Route::post('/deconnexion', LogoutController::class)->middleware('auth')->name('logout');
    Route::post('/poste/verrouiller', StationLockController::class)->middleware('auth')->name('station.lock_now');
});

Route::middleware('admin')->group(function (): void {
    Route::livewire('/admin/mon-compte', Account::class)->name('account.show');
    Route::livewire('/admin/postes', Stations::class)->name('stations.index');
    Route::post('/admin/succursale', SwitchBranchController::class)->name('branch.switch');
});
