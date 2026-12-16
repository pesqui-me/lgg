<?php

declare(strict_types=1);

namespace App\Support\Navigation;

use InvalidArgumentException;

/**
 * Registre des entrées de navigation. Chaque module y déclare les siennes au démarrage ;
 * la coquille de l'application les affiche selon les droits de la personne connectée.
 */
final class Navigation
{
    /** @var array<string, NavItem> */
    private array $items = [];

    public function add(NavItem ...$items): void
    {
        foreach ($items as $item) {
            if (isset($this->items[$item->key])) {
                throw new InvalidArgumentException("Entrée de navigation déjà déclarée : {$item->key}");
            }
            $this->items[$item->key] = $item;
        }
    }

    /**
     * Entrées d'une section, dans l'ordre, filtrées par $allows (capacités → visible ?).
     *
     * @param  callable(list<string>): bool  $allows
     * @return list<NavItem>
     */
    public function visible(NavSection $section, callable $allows): array
    {
        $items = array_values(array_filter(
            $this->items,
            fn (NavItem $item): bool => $item->section === $section
                && ($item->abilities === [] || $allows($item->abilities))
                && ($item->hiddenFor === [] || ! $allows($item->hiddenFor)),
        ));

        usort($items, fn (NavItem $a, NavItem $b): int => [$a->order, $a->key] <=> [$b->order, $b->key]);

        return $items;
    }
}
