<?php

declare(strict_types=1);

namespace App\Support\Offers;

/**
 * Ce qu'une offre a vendu sur une période : nombre de ventes et montant, par succursale.
 */
final readonly class OfferSalesFigure
{
    /**
     * @param  array<int, int>  $byBranch  succursale => montant en unités mineures
     */
    public function __construct(
        public int $count = 0,
        public int $amountMinor = 0,
        public array $byBranch = [],
    ) {}

    public function plus(self $other): self
    {
        $byBranch = $this->byBranch;
        foreach ($other->byBranch as $branchId => $amount) {
            $byBranch[$branchId] = ($byBranch[$branchId] ?? 0) + $amount;
        }

        return new self($this->count + $other->count, $this->amountMinor + $other->amountMinor, $byBranch);
    }
}
