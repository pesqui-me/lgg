<?php

declare(strict_types=1);

namespace App\Modules\Shell\Data;

/**
 * Un geste d'un clic sous la fiche de scan : un lien, ou la barre de commande ouverte sur le code.
 */
final readonly class ScanAction
{
    /**
     * @param  string|null  $url  null = ouvre la barre de commande avec $search
     */
    public function __construct(
        public string $label,
        public string $icon,
        public ?string $url,
        public bool $primary = false,
        public ?string $search = null,
    ) {}
}
