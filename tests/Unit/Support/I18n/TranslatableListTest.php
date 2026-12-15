<?php

declare(strict_types=1);

use App\Support\I18n\TranslatableList;
use App\Support\I18n\TranslatableListCast;
use Illuminate\Database\Eloquent\Model;

it('garde les lignes non vides, dans l\'ordre, par langue', function (): void {
    $list = TranslatableList::of(['fr' => [' Coach ', '', 'Douches', 3], 'en' => ['   '], 7 => ['x'], 'de' => 'pas une liste']);

    expect($list->values)->toBe(['fr' => ['Coach', 'Douches']])
        ->and($list->has('fr'))->toBeTrue()
        ->and($list->has('en'))->toBeFalse()
        ->and($list->isEmpty())->toBeFalse()
        ->and(TranslatableList::of([])->isEmpty())->toBeTrue();
});

it('lit une langue sans la compléter ligne à ligne par une autre', function (): void {
    config(['app.locale' => 'fr', 'app.fallback_locale' => 'en']);
    $list = TranslatableList::of(['fr' => ['Coach', 'Douches'], 'en' => ['A coach']]);

    expect($list->in('en'))->toBe(['A coach'])
        ->and($list->in('de'))->toBe(['Coach', 'Douches'])
        ->and(TranslatableList::of(['es' => ['Entrenador']])->in('zh'))->toBe(['Entrenador'])
        ->and(TranslatableList::of([])->in('fr'))->toBe([]);
});

it('se range en JSON et s\'enregistre vide comme null', function (): void {
    $cast = new TranslatableListCast;
    $model = new class extends Model {};

    expect($cast->set($model, 'highlights', TranslatableList::of(['fr' => ['', ' ']]), []))->toBeNull()
        ->and($cast->set($model, 'highlights', ['fr' => ['Coach']], []))->toBe('{"fr":["Coach"]}')
        ->and($cast->get($model, 'highlights', '{"fr":["Coach"]}', [])->in('fr'))->toBe(['Coach'])
        ->and($cast->get($model, 'highlights', null, [])->isEmpty())->toBeTrue();
});
