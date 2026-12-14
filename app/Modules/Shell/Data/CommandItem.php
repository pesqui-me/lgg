<?php

declare(strict_types=1);

namespace App\Modules\Shell\Data;

/**
 * Une ligne de la barre de commande, prête à afficher.
 */
final readonly class CommandItem
{
    /**
     * @param  string  $tone  couleur de la ligne secondaire : neutral, success, warning ou danger
     * @param  list<string>|null  $shortcut  touches du raccourci (« mod », « shift », une lettre)
     */
    public function __construct(
        public string $title,
        public ?string $subtitle,
        public string $url,
        public string $icon,
        public string $tone = 'neutral',
        public ?string $initials = null,
        public ?array $shortcut = null,
    ) {}
}
