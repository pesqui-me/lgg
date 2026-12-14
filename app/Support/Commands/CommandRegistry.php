<?php

declare(strict_types=1);

namespace App\Support\Commands;

use InvalidArgumentException;

/**
 * Registre de la barre de commande : chaque module y déclare ses gestes et ses recherches au
 * démarrage, comme pour le menu et les accueils.
 */
final class CommandRegistry
{
    /** @var array<string, CommandAction> */
    private array $actions = [];

    /** @var array<string, ClientCommand> */
    private array $clientCommands = [];

    /** @var list<class-string<CommandSource>> */
    private array $sources = [];

    public function action(CommandAction ...$actions): void
    {
        foreach ($actions as $action) {
            if (isset($this->actions[$action->key])) {
                throw new InvalidArgumentException("Geste déjà déclaré : {$action->key}");
            }
            $this->actions[$action->key] = $action;
        }
    }

    public function client(ClientCommand ...$commands): void
    {
        foreach ($commands as $command) {
            if (isset($this->clientCommands[$command->key])) {
                throw new InvalidArgumentException("Geste client déjà déclaré : {$command->key}");
            }
            $this->clientCommands[$command->key] = $command;
        }
    }

    /** @param class-string<CommandSource> $source */
    public function source(string $source): void
    {
        $this->sources[] = $source;
    }

    /** @return list<CommandAction> dans l'ordre */
    public function actions(): array
    {
        $actions = array_values($this->actions);
        usort($actions, fn (CommandAction $a, CommandAction $b): int => [$a->order, $a->key] <=> [$b->order, $b->key]);

        return $actions;
    }

    /** @return list<ClientCommand> dans l'ordre */
    public function clientCommands(): array
    {
        $commands = array_values($this->clientCommands);
        usort($commands, fn (ClientCommand $a, ClientCommand $b): int => [$a->order, $a->key] <=> [$b->order, $b->key]);

        return $commands;
    }

    /** @return list<CommandSource> */
    public function sources(): array
    {
        return array_map(fn (string $class): CommandSource => app($class), $this->sources);
    }
}
