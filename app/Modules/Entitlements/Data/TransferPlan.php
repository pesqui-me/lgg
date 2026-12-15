<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Data;

use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use Carbon\CarbonImmutable;

/**
 * Ce qu'un transfert ferait, calculé avant de confirmer et refait au moment d'écrire.
 *
 * Commencé avant aujourd'hui, l'abonnement s'arrête hier et le nouveau reprend les jours restants
 * (CUT) ; pas encore commencé (ou commencé aujourd'hui), il s'annule et le nouveau reprend tout
 * (WHOLE). Un carnet passe ses séances restantes, avec la même date limite.
 */
final readonly class TransferPlan
{
    public const string CUT = 'cut';

    public const string WHOLE = 'whole';

    public function __construct(
        public string $mode,
        public ?EntitlementRefused $refusal,
        /** Le nouveau droit : premier jour, dernier jour (fermetures de la salle comprises), ou null sans fin. */
        public CarbonImmutable $startsOn,
        public ?CarbonImmutable $endsOn,
        /** Jours repris par un abonnement (avant les fermetures de la salle qui le reçoit). */
        public ?int $days,
        /** Séances reprises par un carnet. */
        public ?int $sessions,
        /** Jours d'une fermeture à venir de la salle de départ : ils ne suivent pas, la salle d'arrivée rend les siens. */
        public int $dropped = 0,
        /** Jours rendus par une fermeture de la salle qui le reçoit. */
        public int $closureDays = 0,
        /** Le nouvel abonnement attend la fin de ce que la personne a déjà. */
        public bool $follows = false,
        /** Le dernier jour de l'ancien droit après l'arrêt (hier) ; null s'il est annulé (WHOLE). */
        public ?CarbonImmutable $oldEnd = null,
    ) {}

    public function allowed(): bool
    {
        return $this->refusal === null;
    }
}
