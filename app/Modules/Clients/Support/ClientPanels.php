<?php

declare(strict_types=1);

namespace App\Modules\Clients\Support;

/**
 * Point d'extension de la fiche client : chaque module y ajoute son panneau Livewire
 * (droits d'accès, ventes, passages…) sans que le module Clients le connaisse.
 * Le composant reçoit `personId`.
 */
final class ClientPanels
{
    /** @var array<string, string> composant Livewire => permission requise */
    private array $panels = [];

    public function add(string $component, string $permission): void
    {
        $this->panels[$component] = $permission;
    }

    /**
     * @return array<string, string>
     */
    public function all(): array
    {
        return $this->panels;
    }
}
