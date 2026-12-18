<?php

declare(strict_types=1);

namespace App\Support\Clients;

use App\Support\Money\Money;
use Carbon\CarbonImmutable;

/**
 * Le droit d'accès d'un client dans une succursale, tel que le voit l'accueil au moment d'un scan :
 * le verdict, ce qui l'explique et l'offre à proposer pour renouveler.
 */
final readonly class AccessCheck
{
    /**
     * @param  string|null  $offerName  formule concernée par le verdict
     * @param  CarbonImmutable|null  $endsOn  dernier jour valable (null = sans fin)
     * @param  int|null  $daysLeft  jours restants après aujourd'hui (actif)
     * @param  int|null  $daysAgo  jours depuis la fin (expiré)
     * @param  CarbonImmutable|null  $startsOn  premier jour (pas encore commencé)
     * @param  CarbonImmutable|null  $pausedUntil  dernier jour de la pause en cours
     * @param  string|null  $elsewhere  nom de la succursale où le client est abonné
     * @param  string|null  $renewOfferCode  offre à revendre ici pour renouveler
     */
    public function __construct(
        public AccessVerdict $verdict,
        public ?string $offerName = null,
        public ?CarbonImmutable $endsOn = null,
        public ?int $daysLeft = null,
        public ?int $daysAgo = null,
        public ?CarbonImmutable $startsOn = null,
        public ?CarbonImmutable $pausedUntil = null,
        public ?string $elsewhere = null,
        public ?string $renewOfferCode = null,
        public ?Money $renewPrice = null,
        /** L'abonnement déjà payé qui s'enchaîne sur celui-ci (« Trimestriel ») ; null s'il n'y en a pas. */
        public ?string $thenOffer = null,
        /** Le dernier jour couvert par la suite déjà payée, sans interruption. */
        public ?CarbonImmutable $thenUntil = null,
        /** Carnet (ou séance) qui sera entamé à l'entrée : séances restantes ; null pour un abonnement. */
        public ?int $sessionsLeft = null,
        public ?int $sessionsTotal = null,
        /** C'est une séance à l'unité qui ouvre la porte aujourd'hui (ni carnet, ni « à renouveler »). */
        public bool $single = false,
        /** Accès bloqué : le motif et qui l'a posé (verdict Blocked). */
        public ?AccessBlockInfo $block = null,
        /** Sous un blocage, ce que diraient ses droits (« actif », « expiré »…). */
        public ?AccessVerdict $beneath = null,
        /** Heures d'accès de la formule (« 6 h – 16 h en semaine ») : verdict OffHours. */
        public ?string $hours = null,
        /** Entrée permise comme visite dans une autre salle ($elsewhere = sa salle). */
        public bool $visit = false,
        /** Visites dans une autre salle : faites ce mois-ci et permises par mois (null = sans objet). */
        public ?int $visitsUsed = null,
        public ?int $visitsAllowed = null,
        /** Invités inclus par mois dans la formule qui ouvre la porte (0 = aucun). */
        public int $guests = 0,
    ) {}

    /**
     * Le même client, accès bloqué : les dates et la formule restent (les jours continuent de
     * compter), le verdict devient « bloqué ».
     */
    public function blocked(AccessBlockInfo $block): self
    {
        return new self(
            AccessVerdict::Blocked,
            $this->offerName,
            $this->endsOn,
            $this->daysLeft,
            $this->daysAgo,
            $this->startsOn,
            $this->pausedUntil,
            $this->elsewhere,
            $this->renewOfferCode,
            $this->renewPrice,
            $this->thenOffer,
            $this->thenUntil,
            $this->sessionsLeft,
            $this->sessionsTotal,
            $this->single,
            $block,
            $this->verdict,
            $this->hours,
            $this->visit,
            $this->visitsUsed,
            $this->visitsAllowed,
            $this->guests,
        );
    }

    /** Le verdict de ses droits, blocage mis à part. */
    public function rights(): AccessVerdict
    {
        return $this->beneath ?? $this->verdict;
    }
}
