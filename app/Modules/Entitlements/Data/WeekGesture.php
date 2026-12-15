<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Data;

use Carbon\CarbonImmutable;

/**
 * Un geste de l'équipe dans la semaine, que la direction relit dans le point du lundi : jours
 * offerts, accès bloqué, abonnement annulé, séance rendue après coup, fermeture exceptionnelle,
 * abonnement transféré.
 */
final readonly class WeekGesture
{
    public const string GIFT = 'gift';

    public const string BLOCK = 'block';

    public const string CANCEL = 'cancel';

    public const string SESSION = 'session';

    public const string CLOSURE = 'closure';

    public const string TRANSFER = 'transfer';

    public function __construct(
        public string $type,
        public int $branchId,
        /** Le moment du geste (UTC). */
        public CarbonImmutable $at,
        /** Qui l'a fait ; pour des jours accordés sur demande, la direction. */
        public ?int $by,
        /** Le client ; null pour une fermeture. */
        public ?int $personId = null,
        /** Le gérant qui a demandé les jours, quand la direction les a accordés. */
        public ?int $requestedBy = null,
        /** Jours offerts, ou jours fermés. */
        public int $days = 0,
        /** Le motif tel que noté (libellé déjà traduit, ou texte libre). */
        public string $reason = '',
        public string $offer = '',
        /** Fermeture : premier et dernier jour, abonnements qui reculent. */
        public ?CarbonImmutable $from = null,
        public ?CarbonImmutable $to = null,
        public int $rights = 0,
        /** Transfert : la personne qui reçoit (la même pour un changement de salle) et la salle d'arrivée. */
        public ?int $toPersonId = null,
        public ?int $toBranchId = null,
    ) {}
}
