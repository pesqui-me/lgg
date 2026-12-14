<?php

declare(strict_types=1);

use App\Modules\Shell\Queries\CommandSearch;
use App\Support\Commands\ClientCommand;
use App\Support\Commands\CommandAction;
use App\Support\Commands\CommandRegistry;

it('rend les gestes dans l\'ordre déclaré par les modules, puis par clé', function (): void {
    $registry = new CommandRegistry;
    $registry->action(
        new CommandAction('b.second', 'b', 'b.route', 'user', order: 20),
        new CommandAction('a.first', 'a', 'a.route', 'user', order: 10),
        new CommandAction('a.second', 'a', 'a.route', 'user', order: 20),
    );
    $registry->client(
        new ClientCommand('sell', 'Vendre à :name', 'sales.create', 'shopping-bag', order: 20),
        new ClientCommand('open', 'Ouvrir :name', 'clients.show', 'user', order: 10),
    );

    expect(array_map(fn (CommandAction $a): string => $a->key, $registry->actions()))->toBe(['a.first', 'a.second', 'b.second'])
        ->and(array_map(fn (ClientCommand $c): string => $c->key, $registry->clientCommands()))->toBe(['open', 'sell']);
});

it('refuse deux gestes avec la même clé', function (): void {
    $registry = new CommandRegistry;
    $registry->action(new CommandAction('sales.create', 'a', 'sales.create', 'user'));

    expect(fn () => $registry->action(new CommandAction('sales.create', 'b', 'sales.create', 'user')))
        ->toThrow(InvalidArgumentException::class);

    $registry->client(new ClientCommand('sell', 'a', 'sales.create', 'user'));
    expect(fn () => $registry->client(new ClientCommand('sell', 'b', 'sales.create', 'user')))
        ->toThrow(InvalidArgumentException::class);
});

it('trouve un libellé quand chaque mot saisi commence un de ses mots, sans accents ni majuscules', function (): void {
    expect(CommandSearch::matchesTerm('nouv cl', 'Nouveau client'))->toBeTrue()
        ->and(CommandSearch::matchesTerm('RELAN', 'Relances'))->toBeTrue()
        ->and(CommandSearch::matchesTerm('reglages', 'Réglages'))->toBeTrue()
        ->and(CommandSearch::matchesTerm('encaisser', 'Nouvelle vente', 'vendre encaisser'))->toBeTrue()
        ->and(CommandSearch::matchesTerm('lient', 'Nouveau client'))->toBeFalse()
        ->and(CommandSearch::matchesTerm('nouv vente', 'Nouveau client'))->toBeFalse()
        ->and(CommandSearch::matchesTerm('  ', 'Nouveau client'))->toBeFalse();
});
