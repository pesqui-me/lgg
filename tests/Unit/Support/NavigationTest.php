<?php

declare(strict_types=1);

use App\Support\Navigation\Navigation;
use App\Support\Navigation\NavItem;
use App\Support\Navigation\NavSection;
use App\Support\Ui\Icons;

it('range les entrées par ordre et filtre par capacité', function (): void {
    $nav = new Navigation;
    $nav->add(
        new NavItem('b', 'b', 'b', 'house', ['voir.b'], order: 20),
        new NavItem('a', 'a', 'a', 'house', order: 10),
        new NavItem('c', 'c', 'c', 'house', ['voir.c'], order: 5),
        new NavItem('r', 'r', 'r', 'house', section: NavSection::Settings),
    );

    $keys = fn (array $items): array => array_map(fn (NavItem $i): string => $i->key, $items);

    expect($keys($nav->visible(NavSection::Main, fn (array $abilities): bool => in_array('voir.b', $abilities, true))))->toBe(['a', 'b'])
        ->and($keys($nav->visible(NavSection::Main, fn (): bool => true)))->toBe(['c', 'a', 'b'])
        ->and($keys($nav->visible(NavSection::Settings, fn (): bool => false)))->toBe(['r']);
});

it('refuse deux entrées avec la même clé', function (): void {
    $nav = new Navigation;
    $nav->add(new NavItem('a', 'a', 'a', 'house'));
    $nav->add(new NavItem('a', 'a', 'a', 'house'));
})->throws(InvalidArgumentException::class);

it('connaît chaque icône utilisée dans le menu', function (): void {
    expect(Icons::exists('house'))->toBeTrue()
        ->and(fn () => Icons::paths('inconnue'))->toThrow(InvalidArgumentException::class);
});
