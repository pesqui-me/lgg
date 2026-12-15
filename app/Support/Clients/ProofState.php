<?php

declare(strict_types=1);

namespace App\Support\Clients;

/**
 * La pièce la plus récente d'un genre sur la fiche : valable si sa date de fin n'est pas passée.
 * Une pièce sans date de fin ne justifie rien : la date dit jusqu'à quand le tarif vaut.
 */
final readonly class ProofState
{
    public function __construct(
        public string $kind,
        public string $label,
        public bool $valid,
        /** AAAA-MM-JJ, ou null pour une pièce sans date. */
        public ?string $expiresOn,
    ) {}
}
