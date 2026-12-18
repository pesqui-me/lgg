<?php

declare(strict_types=1);

namespace App\Support\Access;

use Carbon\CarbonImmutable;

/**
 * Ce que l'accueil doit savoir avant de laisser entrer un client refusé : faut-il le code du
 * gérant, et combien de fois il a déjà été laissé entrer ce mois-ci.
 */
final readonly class LetInRule
{
    public function __construct(
        public bool $needsCode,
        /** Fois laissé entrer ce mois-ci dans cette salle (annulées exceptées). */
        public int $usedThisMonth,
        /** Fois permises sans code par mois (réglage de la salle). */
        public int $free,
        public ?CarbonImmutable $lastOn = null,
        /** Accès bloqué par le gérant : toujours le code. */
        public bool $blocked = false,
    ) {}
}
