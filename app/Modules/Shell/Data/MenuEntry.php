<?php

declare(strict_types=1);

namespace App\Modules\Shell\Data;

/**
 * Une entrée de menu prête à afficher pour la personne connectée.
 */
final readonly class MenuEntry
{
    public function __construct(
        public string $key,
        public string $label,
        public string $url,
        public string $icon,
        public bool $active,
        public ?int $badge = null,
        public ?string $description = null,
    ) {}
}
