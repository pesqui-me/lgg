<?php

declare(strict_types=1);

namespace App\Modules\Clients\Support;

/**
 * Point d'extension de la fiche client : chaque module y ajoute son panneau Livewire
 * (droits d'accès, documents, passages…) sans que le module Clients le connaisse.
 * Le composant reçoit `personId`. La fiche a deux colonnes : la principale (ce qui se vit :
 * formule, journal) et la latérale (ce qu'on consulte : contact, convention, documents).
 */
final class ClientPanels
{
    public const string MAIN = 'main';

    public const string ASIDE = 'aside';

    /** @var array<string, array{permission: string, zone: string}> composant Livewire => réglage */
    private array $panels = [];

    public function add(string $component, string $permission, string $zone = self::MAIN): void
    {
        $this->panels[$component] = ['permission' => $permission, 'zone' => $zone];
    }

    /**
     * Les panneaux d'une colonne, composant => permission requise.
     *
     * @return array<string, string>
     */
    public function in(string $zone): array
    {
        return array_map(
            fn (array $panel): string => $panel['permission'],
            array_filter($this->panels, fn (array $panel): bool => $panel['zone'] === $zone),
        );
    }
}
