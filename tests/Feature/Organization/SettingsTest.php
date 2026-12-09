<?php

declare(strict_types=1);

use App\Modules\Organization\Actions\ResetSetting;
use App\Modules\Organization\Actions\UpdateSetting;
use App\Modules\Organization\Contracts\Settings;
use App\Modules\Organization\Data\SettingDefinition;
use App\Modules\Organization\Enums\SettingScope;
use App\Modules\Organization\Enums\SettingType;
use App\Modules\Organization\Events\SettingChanged;
use App\Modules\Organization\Exceptions\InvalidSetting;
use App\Modules\Organization\SettingsRegistry;
use Illuminate\Support\Facades\Event;

beforeEach(function (): void {
    app(SettingsRegistry::class)->declare(
        new SettingDefinition('demo.digest_at', SettingType::Time, '21:00', SettingScope::Person),
        new SettingDefinition('demo.threshold', SettingType::Integer, 50_000, SettingScope::Branch, min: 0),
    );
});

it('lit la valeur par défaut du module tant que rien n\'est surchargé', function (): void {
    $resolved = app(Settings::class)->resolve('demo.digest_at', branchId: 1, personId: 9);

    expect($resolved->value)->toBe('21:00')
        ->and($resolved->source)->toBeNull();
});

it('prend la valeur la plus proche : personne, puis succursale, puis organisation', function (): void {
    $update = app(UpdateSetting::class);
    $settings = app(Settings::class);

    $update->handle('demo.digest_at', '20:00', SettingScope::Organization);
    $update->handle('demo.digest_at', '22:00', SettingScope::Branch, 1);
    $update->handle('demo.digest_at', '07:30', SettingScope::Person, 9);

    expect($settings->get('demo.digest_at'))->toBe('20:00')
        ->and($settings->get('demo.digest_at', branchId: 2))->toBe('20:00')
        ->and($settings->get('demo.digest_at', branchId: 1))->toBe('22:00')
        ->and($settings->get('demo.digest_at', branchId: 1, personId: 9))->toBe('07:30')
        ->and($settings->resolve('demo.digest_at', branchId: 1)->source)->toBe(SettingScope::Branch);
});

it('revient à la valeur héritée après réinitialisation', function (): void {
    app(UpdateSetting::class)->handle('demo.threshold', 10_000, SettingScope::Organization);
    app(UpdateSetting::class)->handle('demo.threshold', 80_000, SettingScope::Branch, 1);

    app(ResetSetting::class)->handle('demo.threshold', SettingScope::Branch, 1);

    $resolved = app(Settings::class)->resolve('demo.threshold', branchId: 1);
    expect($resolved->value)->toBe(10_000)
        ->and($resolved->source)->toBe(SettingScope::Organization)
        ->and($resolved->isInherited(SettingScope::Branch))->toBeTrue();
});

it('refuse une surcharge plus précise que permis', function (): void {
    app(UpdateSetting::class)->handle('demo.threshold', 1_000, SettingScope::Person, 9);
})->throws(InvalidSetting::class);

it('refuse une valeur du mauvais type ou hors limites', function (mixed $value): void {
    app(UpdateSetting::class)->handle('demo.threshold', $value, SettingScope::Organization);
})->with([['50000'], [-1], [1.5], [null]])->throws(InvalidSetting::class);

it('refuse une heure mal formée', function (): void {
    app(UpdateSetting::class)->handle('demo.digest_at', '25:00', SettingScope::Organization);
})->throws(InvalidSetting::class);

it('exige la succursale visée', function (): void {
    app(UpdateSetting::class)->handle('demo.threshold', 1_000, SettingScope::Branch);
})->throws(InvalidSetting::class);

it('refuse un réglage non déclaré', function (): void {
    app(Settings::class)->get('demo.inconnu');
})->throws(InvalidSetting::class);

it('annonce chaque changement réel, avec l\'ancienne et la nouvelle valeur', function (): void {
    Event::fake([SettingChanged::class]);
    $update = app(UpdateSetting::class);

    $update->handle('demo.threshold', 10_000, SettingScope::Organization, changedBy: 3);
    $update->handle('demo.threshold', 10_000, SettingScope::Organization, changedBy: 3);
    $update->handle('demo.threshold', 20_000, SettingScope::Organization, changedBy: 3);
    app(ResetSetting::class)->handle('demo.threshold', SettingScope::Organization, changedBy: 3);

    Event::assertDispatchedTimes(SettingChanged::class, 3);
    Event::assertDispatched(SettingChanged::class, fn (SettingChanged $e): bool => $e->old === 10_000 && $e->new === 20_000);
    Event::assertDispatched(SettingChanged::class, fn (SettingChanged $e): bool => $e->old === 20_000 && $e->new === null);
});

it('déclare les réglages de l\'organisation', function (): void {
    expect(app(Settings::class)->get('organization.currency'))->toBe('XOF')
        ->and(app(Settings::class)->get('organization.timezone'))->toBe('Africa/Porto-Novo');
});
