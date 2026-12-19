<?php

declare(strict_types=1);

namespace App\Modules\Site\Data;

/**
 * Le bouton principal du site (« Essayer une séance · 2 500 F » ou « Voir les abonnements ») :
 * le texte et l'adresse où il mène.
 */
final readonly class MainButton
{
    public function __construct(
        public string $label,
        public string $url,
    ) {}
}
