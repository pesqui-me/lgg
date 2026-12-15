<?php

declare(strict_types=1);

namespace App\Modules\Shell\Data;

/**
 * Un geste d'un clic sous la fiche de scan : un lien, la barre de commande ouverte sur le code, ou
 * un geste sur place (annuler la séance, reprendre et entrer).
 */
final readonly class ScanAction
{
    /**
     * @param  string|null  $url  null = ouvre la barre de commande avec $search, ou appelle $call
     * @param  string|null  $call  méthode du composant de scan (« undoEntry », « resumeAndEnter »)
     */
    public function __construct(
        public string $label,
        public string $icon,
        public ?string $url,
        public bool $primary = false,
        public ?string $search = null,
        public ?string $call = null,
    ) {}
}
