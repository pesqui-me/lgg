<?php

declare(strict_types=1);

use App\Modules\Organization\Livewire\OrganizationProfile;
use Illuminate\Support\Facades\Route;

Route::middleware('admin')->prefix('admin')->group(function (): void {
    Route::livewire('/organisation', OrganizationProfile::class)->name('organization.profile');
});
