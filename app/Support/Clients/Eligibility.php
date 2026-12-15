<?php

declare(strict_types=1);

namespace App\Support\Clients;

/**
 * Ce qu'un client peut faire valoir ce jour-là : sa convention et la dernière pièce de chaque genre.
 */
final readonly class Eligibility
{
    /**
     * @param  array<string, ProofState>  $proofs  genre de pièce => état de la plus récente
     */
    public function __construct(
        public ?int $conventionId = null,
        public array $proofs = [],
    ) {}

    public function hasValidProof(string $kind): bool
    {
        return ($this->proofs[$kind] ?? null)?->valid === true;
    }
}
