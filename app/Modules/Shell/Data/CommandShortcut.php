<?php

declare(strict_types=1);

namespace App\Modules\Shell\Data;

/**
 * Un raccourci clavier actif pour la personne connectée : Ctrl (ou ⌘) + Maj + une lettre.
 */
final readonly class CommandShortcut
{
    public function __construct(
        public string $key,
        public string $label,
        public string $url,
    ) {}
}
