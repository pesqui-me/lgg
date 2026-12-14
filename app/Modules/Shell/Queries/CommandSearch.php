<?php

declare(strict_types=1);

namespace App\Modules\Shell\Queries;

use App\Modules\Shell\Data\CommandGroup;
use App\Modules\Shell\Data\CommandItem;
use App\Modules\Shell\Data\CommandShortcut;
use App\Support\Branches\BranchContext;
use App\Support\Commands\CommandAction;
use App\Support\Commands\CommandRegistry;
use App\Support\Commands\CommandResult;
use App\Support\I18n\Translate;
use App\Support\Navigation\Navigation;
use App\Support\Navigation\NavItem;
use App\Support\Navigation\NavSection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Ce que montre la barre de commande pour une saisie : ce que les modules trouvent (clients,
 * ventes…), les gestes sur le premier client trouvé, les actions et les écrans qui correspondent.
 * Rien que la personne connectée ne puisse ouvrir.
 */
final readonly class CommandSearch
{
    /** Lignes trouvées par chaque module, au plus. */
    public const int PER_SOURCE = 5;

    /** Actions et écrans proposés, au plus. */
    public const int ACTIONS = 6;

    public const int MAX_LENGTH = 80;

    public function __construct(
        private CommandRegistry $registry,
        private Navigation $navigation,
        private BranchContext $context,
    ) {}

    /** @return list<CommandGroup> */
    public function run(string $term): array
    {
        $term = trim(mb_substr($term, 0, self::MAX_LENGTH));

        return $term === '' ? $this->suggestions() : $this->matches($term);
    }

    /**
     * Raccourcis clavier que la personne peut utiliser ici.
     *
     * @return list<CommandShortcut>
     */
    public function shortcuts(): array
    {
        $shortcuts = [];
        foreach ($this->allowedActions() as $action) {
            $keys = self::keys($action->shortcut);
            if ($keys === null || $keys[0] !== 'mod' || $keys[1] !== 'shift' || count($keys) !== 3) {
                continue;
            }
            $shortcuts[] = new CommandShortcut($keys[2], Translate::text($action->label), route($action->route, $action->parameters));
        }

        return $shortcuts;
    }

    /** @return list<CommandGroup> */
    private function suggestions(): array
    {
        $actions = array_values(array_filter($this->allowedActions(), fn (CommandAction $a): bool => $a->suggested));

        $groups = [];
        if ($actions !== []) {
            $groups[] = new CommandGroup(
                Translate::text('shell::shell.command.actions'),
                array_map(fn (CommandAction $a): CommandItem => $this->actionItem($a), array_slice($actions, 0, self::ACTIONS)),
            );
        }

        $screens = array_map(fn (NavItem $n): CommandItem => $this->screenItem($n), $this->screens(NavSection::Main));
        if ($screens !== []) {
            $groups[] = new CommandGroup(Translate::text('shell::shell.command.go_to'), $screens);
        }

        return $groups;
    }

    /** @return list<CommandGroup> */
    private function matches(string $term): array
    {
        $branchId = $this->context->id();

        /** @var array<string, array{order: int, items: list<CommandItem>}> $found */
        $found = [];
        $firstClient = null;
        foreach ($this->registry->sources() as $source) {
            foreach (array_slice($source->search($term, $branchId, self::PER_SOURCE), 0, self::PER_SOURCE) as $result) {
                $found[$result->group] ??= ['order' => $result->groupOrder, 'items' => []];
                $found[$result->group]['items'][] = self::resultItem($result);
                if ($firstClient === null && $result->clientCode !== null) {
                    $firstClient = $result;
                }
            }
        }
        uasort($found, fn (array $a, array $b): int => $a['order'] <=> $b['order']);

        $groups = [];
        foreach ($found as $label => $group) {
            $groups[] = new CommandGroup(Translate::text($label), $group['items']);
        }

        $actions = [];
        if ($firstClient !== null) {
            $actions = $this->clientItems($firstClient);
        }
        $matched = [];
        foreach ($this->allowedActions() as $action) {
            if (self::matchesTerm($term, Translate::text($action->label), $action->keywords === null ? '' : Translate::text($action->keywords))) {
                $actions[] = $this->actionItem($action);
                $matched[$action->key] = true;
            }
        }
        // « Nouveau client « Kof… » » : la saisie devient le point de départ, sauf si elle nommait
        // l'action ou était le code exact d'un client trouvé.
        $exactCode = $firstClient !== null && mb_strtoupper(str_replace(' ', '', $term)) === mb_strtoupper((string) $firstClient->clientCode);
        foreach ($exactCode ? [] : $this->allowedActions() as $action) {
            if ($action->termLabel !== null && $action->termParameter !== null && ! isset($matched[$action->key])
                && ($action->termPattern === null || preg_match($action->termPattern, $term) === 1)) {
                $actions[] = $this->actionItem($action, $term);
            }
        }
        if ($actions !== []) {
            $groups[] = new CommandGroup(Translate::text('shell::shell.command.actions'), array_slice($actions, 0, self::ACTIONS));
        }

        $screens = [];
        foreach ([NavSection::Main, NavSection::Settings] as $section) {
            foreach ($this->screens($section) as $item) {
                $description = $item->description === null ? '' : Translate::text($item->description);
                if (self::matchesTerm($term, Translate::text($item->label), $description)) {
                    $screens[] = $this->screenItem($item);
                }
            }
        }
        if ($screens !== []) {
            $groups[] = new CommandGroup(Translate::text('shell::shell.command.go_to'), array_slice($screens, 0, self::ACTIONS));
        }

        return $groups;
    }

    /** @return list<CommandItem> les gestes sur le client trouvé en premier */
    private function clientItems(CommandResult $client): array
    {
        $items = [];
        foreach ($this->registry->clientCommands() as $command) {
            if (! Route::has($command->route) || ($command->abilities !== [] && ! Gate::any($command->abilities))) {
                continue;
            }
            $items[] = new CommandItem(
                Translate::text($command->label, ['name' => $client->title]),
                null,
                route($command->route, [$command->parameter => $client->clientCode]),
                $command->icon,
                shortcut: self::keys($command->shortcut),
            );
        }

        return $items;
    }

    /** @return list<CommandAction> */
    private function allowedActions(): array
    {
        return array_values(array_filter(
            $this->registry->actions(),
            fn (CommandAction $a): bool => Route::has($a->route) && ($a->abilities === [] || Gate::any($a->abilities)),
        ));
    }

    /** @return list<NavItem> */
    private function screens(NavSection $section): array
    {
        return array_values(array_filter(
            $this->navigation->visible($section, fn (array $abilities): bool => Gate::any($abilities)),
            fn (NavItem $item): bool => Route::has($item->route),
        ));
    }

    private function actionItem(CommandAction $action, ?string $term = null): CommandItem
    {
        $parameters = $action->parameters;
        $title = Translate::text($action->label);
        if ($term !== null && $action->termLabel !== null && $action->termParameter !== null) {
            $parameters[$action->termParameter] = $term;
            $title = Translate::text($action->termLabel, ['term' => Str::limit($term, 24)]);
        }

        return new CommandItem($title, null, route($action->route, $parameters), $action->icon, shortcut: self::keys($action->shortcut));
    }

    private function screenItem(NavItem $item): CommandItem
    {
        return new CommandItem(Translate::text($item->label), null, route($item->route), $item->icon);
    }

    private static function resultItem(CommandResult $result): CommandItem
    {
        return new CommandItem($result->title, $result->subtitle, $result->url, $result->icon, $result->tone, $result->initials);
    }

    /**
     * Chaque mot saisi commence un mot du libellé ou des mots-clés, sans tenir compte des accents
     * ni des majuscules : « nouv cl » trouve « Nouveau client ».
     */
    public static function matchesTerm(string $term, string ...$haystacks): bool
    {
        $words = self::words($term);
        if ($words === []) {
            return false;
        }
        $candidates = self::words(implode(' ', $haystacks));

        foreach ($words as $word) {
            $hit = false;
            foreach ($candidates as $candidate) {
                if (str_starts_with($candidate, $word)) {
                    $hit = true;
                    break;
                }
            }
            if (! $hit) {
                return false;
            }
        }

        return true;
    }

    /** @return list<string> */
    private static function words(string $text): array
    {
        $ascii = mb_strtolower(Str::ascii($text));

        return preg_split('/[^a-z0-9]+/', $ascii, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /** @return list<string>|null */
    private static function keys(?string $shortcut): ?array
    {
        if ($shortcut === null || $shortcut === '') {
            return null;
        }

        return explode('+', mb_strtolower($shortcut));
    }
}
