<?php

declare(strict_types=1);

namespace App\Support\Offers;

/**
 * Ce que la caisse doit savoir d'un client pour lui proposer les offres : s'il est nouveau, s'il a
 * déjà pris sa découverte, et jusqu'à quand son abonnement court (pour enchaîner « à la suite »).
 */
final readonly class HolderStanding
{
    public function __construct(
        /** Jamais eu d'abonnement ni de carnet (une découverte ou une séance ne comptent pas). */
        public bool $isNew = true,
        /** Jour (AAAA-MM-JJ) où il a commencé sa découverte ; null s'il ne l'a pas prise. */
        public ?string $trialOn = null,
        /** Dernier jour couvert par ses abonnements en cours ou à venir ; null s'il n'en a pas. */
        public ?string $coveredUntil = null,
    ) {}
}
