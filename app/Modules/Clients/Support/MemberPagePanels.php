<?php

declare(strict_types=1);

namespace App\Modules\Clients\Support;

/**
 * Point d'extension de la page du client sur son téléphone (/carte/{jeton}) : chaque module y
 * ajoute son bloc Livewire (« Mon abonnement », « Mes venues »…) sans que le module Clients le
 * connaisse. Le composant reçoit `token`, le jeton de la carte, et retrouve le client à chaque
 * requête (un lien remplacé cesse aussitôt de marcher). En haut : ce que le client vient voir ;
 * en bas, après la carte : le reste.
 */
final class MemberPagePanels
{
    public const string TOP = 'top';

    public const string BOTTOM = 'bottom';

    /** @var array<string, string> composant Livewire => zone */
    private array $panels = [];

    public function add(string $component, string $zone = self::TOP): void
    {
        $this->panels[$component] = $zone;
    }

    /**
     * @return list<string>
     */
    public function in(string $zone): array
    {
        return array_keys(array_filter($this->panels, fn (string $z): bool => $z === $zone));
    }
}
