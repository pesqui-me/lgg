<?php

declare(strict_types=1);

use App\Support\Home\Figure;
use App\Support\Home\HomeColumn;
use App\Support\Home\HomeKind;
use App\Support\Home\HomePanel;
use App\Support\Home\HomeRegistry;

/**
 * @return list<string>
 */
function homePanelKeys(HomeRegistry $registry, HomeKind $kind, HomeColumn $column, bool $can): array
{
    return array_map(fn (HomePanel $p): string => $p->key, $registry->panels($kind, $column, fn (array $abilities): bool => $can));
}

it('range les blocs par accueil, colonne et ordre, et cache ceux que la personne ne peut pas voir', function (): void {
    $registry = new HomeRegistry;
    $registry->panel(
        new HomePanel('b.second', 'b.second', [HomeKind::Manager], HomeColumn::Main, 20),
        new HomePanel('a.first', 'a.first', [HomeKind::Manager, HomeKind::Desk], HomeColumn::Main, 10),
        new HomePanel('c.side', 'c.side', [HomeKind::Manager], HomeColumn::Side, 10),
        new HomePanel('d.guarded', 'd.guarded', [HomeKind::Manager], HomeColumn::Main, 30, ['sales.view']),
    );

    expect(homePanelKeys($registry, HomeKind::Manager, HomeColumn::Main, true))->toBe(['a.first', 'b.second', 'd.guarded'])
        ->and(homePanelKeys($registry, HomeKind::Manager, HomeColumn::Main, false))->toBe(['a.first', 'b.second'])
        ->and(homePanelKeys($registry, HomeKind::Manager, HomeColumn::Side, true))->toBe(['c.side'])
        ->and(homePanelKeys($registry, HomeKind::Desk, HomeColumn::Main, true))->toBe(['a.first'])
        ->and(homePanelKeys($registry, HomeKind::Owner, HomeColumn::Main, true))->toBe([]);
});

it('refuse deux blocs sous le même nom', function (): void {
    $registry = new HomeRegistry;
    $registry->panel(new HomePanel('a', 'a', [HomeKind::Desk]));

    expect(fn () => $registry->panel(new HomePanel('a', 'b', [HomeKind::Manager])))->toThrow(InvalidArgumentException::class);
});

it('reconnaît un chiffre en argent et en change la valeur sans toucher au reste', function (): void {
    $figure = new Figure('sales.cashed', 'sales::sales.home.figure_cashed', 1500, 'XOF', 10);
    $sum = $figure->withValue(4000);

    expect($figure->isMoney())->toBeTrue()
        ->and((new Figure('sales.count', 'x', 3))->isMoney())->toBeFalse()
        ->and($sum->value)->toBe(4000)
        ->and($sum->currency)->toBe('XOF')
        ->and($sum->order)->toBe(10)
        ->and($figure->value)->toBe(1500);
});
