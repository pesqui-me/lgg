<?php

declare(strict_types=1);

namespace App\Support\Commands;

/**
 * Un geste proposé par la barre de commande (« Nouvelle vente », « Relances »…), qui ouvre un écran.
 */
final readonly class CommandAction
{
    /**
     * @param  string  $label  clé de traduction
     * @param  array<string, string|int>  $parameters  paramètres de la route
     * @param  list<string>  $abilities  capacités Gate, une seule suffit (aucune = tout le personnel)
     * @param  string|null  $keywords  clé de traduction de mots qui trouvent aussi l'action, séparés par des virgules
     * @param  string|null  $shortcut  raccourci clavier : « mod+shift+s » (mod = Ctrl, ou ⌘ sur Mac)
     * @param  bool  $suggested  proposée quand la barre s'ouvre, avant toute saisie
     * @param  string|null  $termLabel  clé de traduction avec :term : l'action est alors proposée pour
     *                                  toute saisie, qui est passée à la route (« Nouveau client « Kof… » »)
     * @param  string|null  $termParameter  paramètre de route qui reçoit la saisie
     * @param  string|null  $termPattern  expression régulière que la saisie doit suivre pour que l'action
     *                                    soit proposée (un nom ou un téléphone, pas « CAL-1282 »)
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $route,
        public string $icon,
        public array $parameters = [],
        public array $abilities = [],
        public ?string $keywords = null,
        public ?string $shortcut = null,
        public int $order = 100,
        public bool $suggested = false,
        public ?string $termLabel = null,
        public ?string $termParameter = null,
        public ?string $termPattern = null,
    ) {}
}
