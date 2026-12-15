<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Data;

use Carbon\CarbonImmutable;

/**
 * L'abonnement en cours d'un client, vu pour un changement de formule : combien de jours il a
 * payés, combien il en reste (aujourd'hui compris) et combien la caisse peut rendre en avoir.
 * Les jours offerts et les jours rendus par une fermeture sont ajoutés à la fin : ce sont les
 * derniers qui se consomment, ils ne se rendent jamais en argent.
 */
final readonly class ChangeableRight
{
    public const string STARTED_TODAY = 'started_today';

    public const string PAUSED = 'paused';

    public const string PENDING = 'pending';

    public const string SCHEDULED = 'scheduled';

    public function __construct(
        public int $id,
        public string $publicId,
        public string $offerName,
        public string $offerCode,
        public CarbonImmutable $startsOn,
        public CarbonImmutable $endsOn,
        /** Jours achetés (durée de la formule), sans les jours offerts ni rendus. */
        public int $paidDays,
        /** Jours qui restent, aujourd'hui compris. */
        public int $leftDays,
        /** Jours offerts et jours rendus par une fermeture, dans la fin actuelle. */
        public int $bonusDays,
        /** Jours rendus en avoir : les jours restants payés. */
        public int $creditDays,
        /** Pourquoi ce n'est pas possible maintenant (une des constantes), null = possible. */
        public ?string $blocker = null,
    ) {}

    public function allowed(): bool
    {
        return $this->blocker === null;
    }
}
