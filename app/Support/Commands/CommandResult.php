<?php

declare(strict_types=1);

namespace App\Support\Commands;

/**
 * Une chose trouvée par la barre de commande : un client, une vente…
 */
final readonly class CommandResult
{
    /**
     * @param  string  $group  clé de traduction du groupe (« Clients », « Ventes »)
     * @param  string  $tone  neutral, success, warning ou danger : couleur de la ligne secondaire
     * @param  string|null  $initials  pastille à initiales (sinon l'icône)
     * @param  string|null  $clientCode  code du client, pour lui proposer des gestes (vendre…)
     */
    public function __construct(
        public string $group,
        public int $groupOrder,
        public string $title,
        public string $subtitle,
        public string $url,
        public string $icon = 'search',
        public string $tone = 'neutral',
        public ?string $initials = null,
        public ?string $clientCode = null,
    ) {}
}
