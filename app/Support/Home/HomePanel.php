<?php

declare(strict_types=1);

namespace App\Support\Home;

/**
 * Un bloc d'accueil fourni par un module : un composant Livewire autonome, qui lit ses propres
 * données. La coquille ne fait que les placer, dans l'ordre, selon les droits de la personne.
 */
final readonly class HomePanel
{
    /**
     * @param  string  $component  nom du composant Livewire (ex. « sales.home-my-day »)
     * @param  list<HomeKind>  $kinds  accueils où le bloc apparaît
     * @param  list<string>  $abilities  capacités Gate, une seule suffit (aucune = tout le personnel)
     */
    public function __construct(
        public string $key,
        public string $component,
        public array $kinds,
        public HomeColumn $column = HomeColumn::Main,
        public int $order = 100,
        public array $abilities = [],
    ) {}
}
