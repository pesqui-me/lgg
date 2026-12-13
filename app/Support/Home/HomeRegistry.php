<?php

declare(strict_types=1);

namespace App\Support\Home;

use InvalidArgumentException;

/**
 * Registre des accueils : chaque module y déclare ses blocs, ses chiffres et ses choses à faire
 * au démarrage. Un module à venir (accès, caisse…) s'y ajoute sans toucher aux autres.
 */
final class HomeRegistry
{
    /** @var array<string, HomePanel> */
    private array $panels = [];

    /** @var list<class-string<FigureSource>> */
    private array $figureSources = [];

    /** @var list<class-string<TodoSource>> */
    private array $todoSources = [];

    public function panel(HomePanel ...$panels): void
    {
        foreach ($panels as $panel) {
            if (isset($this->panels[$panel->key])) {
                throw new InvalidArgumentException("Bloc d'accueil déjà déclaré : {$panel->key}");
            }

            $this->panels[$panel->key] = $panel;
        }
    }

    /** @param class-string<FigureSource> $source */
    public function figures(string $source): void
    {
        $this->figureSources[] = $source;
    }

    /** @param class-string<TodoSource> $source */
    public function todos(string $source): void
    {
        $this->todoSources[] = $source;
    }

    /**
     * Blocs d'un accueil et d'une colonne, dans l'ordre, filtrés par $allows (capacités → visible ?).
     *
     * @param  callable(list<string>): bool  $allows
     * @return list<HomePanel>
     */
    public function panels(HomeKind $kind, HomeColumn $column, callable $allows): array
    {
        $panels = array_values(array_filter(
            $this->panels,
            fn (HomePanel $p): bool => $p->column === $column
                && in_array($kind, $p->kinds, true)
                && ($p->abilities === [] || $allows($p->abilities)),
        ));
        usort($panels, fn (HomePanel $a, HomePanel $b): int => [$a->order, $a->key] <=> [$b->order, $b->key]);

        return $panels;
    }

    /** @return list<FigureSource> */
    public function figureSources(): array
    {
        return array_map(fn (string $class): FigureSource => app($class), $this->figureSources);
    }

    /** @return list<TodoSource> */
    public function todoSources(): array
    {
        return array_map(fn (string $class): TodoSource => app($class), $this->todoSources);
    }
}
