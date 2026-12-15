<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Queries;

use App\Support\Offers\OfferHolders;

/**
 * Ce qu'il faut savoir d'une vente pour lui appliquer une promotion : qui achète, où (comptoir ou
 * site), avec quel code, et le jour de chaque succursale. « Nouveau client » ne se lit qu'une fois.
 */
final class PromotionContext
{
    private ?bool $newClient = null;

    /**
     * @param  array<int, string>  $days  succursale => aujourd'hui (AAAA-MM-JJ)
     */
    public function __construct(
        public readonly ?int $personId,
        public readonly string $channel,
        public readonly ?string $code,
        public readonly array $days,
    ) {}

    public function isNewClient(): bool
    {
        if ($this->personId === null) {
            return false;
        }

        return $this->newClient ??= ! app()->bound(OfferHolders::class) || app(OfferHolders::class)->isNewClient($this->personId);
    }
}
