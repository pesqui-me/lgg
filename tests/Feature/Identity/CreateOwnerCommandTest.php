<?php

declare(strict_types=1);

use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\Staff;
use App\Modules\Identity\Queries\StaffAccess;
use Illuminate\Support\Facades\Mail;

beforeEach(fn () => Mail::fake());

it('crée le premier propriétaire sans mot de passe et affiche son lien', function (): void {
    $this->artisan('identity:create-owner', ['email' => 'Owner@Example.test', 'name' => 'Propriétaire Démo'])
        ->expectsOutputToContain('/invitation/')
        ->assertSuccessful();

    $owner = Staff::query()->where('email', 'owner@example.test')->sole();
    expect($owner->password)->toBeNull()
        ->and(app(StaffAccess::class)->hasRole($owner, Role::Owner))->toBeTrue();
});

it('refuse un second propriétaire par la console', function (): void {
    $this->artisan('identity:create-owner', ['email' => 'owner@example.test', 'name' => 'Propriétaire Démo'])->assertSuccessful();

    $this->artisan('identity:create-owner', ['email' => 'autre@example.test', 'name' => 'Autre Démo'])->assertFailed();
    expect(Staff::query()->count())->toBe(1);
});

it('donne un nouveau lien qui permet de choisir son mot de passe', function (): void {
    $this->artisan('identity:create-owner', ['email' => 'owner@example.test', 'name' => 'Propriétaire Démo'])->assertSuccessful();

    $this->artisan('identity:password-link', ['email' => 'OWNER@example.test'])
        ->expectsOutputToContain('/invitation/')
        ->assertSuccessful();
    $this->artisan('identity:password-link', ['email' => 'inconnu@example.test'])->assertFailed();
});
