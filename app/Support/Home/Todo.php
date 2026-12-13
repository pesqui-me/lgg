<?php

declare(strict_types=1);

namespace App\Support\Home;

/**
 * Une chose à faire aujourd'hui dans une succursale, avec l'écran où la faire.
 */
final readonly class Todo
{
    /**
     * @param  string  $label  clé de traduction au pluriel (trans_choice), reçoit :count
     * @param  array<string, string|int>  $parameters  paramètres de la route
     * @param  list<string>  $abilities  capacités Gate, une seule suffit (aucune = tout le personnel)
     */
    public function __construct(
        public string $key,
        public string $label,
        public int $count,
        public string $route,
        public array $parameters = [],
        public string $icon = 'circle-alert',
        public int $order = 100,
        public array $abilities = [],
    ) {}
}
