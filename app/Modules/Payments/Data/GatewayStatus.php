<?php

declare(strict_types=1);

namespace App\Modules\Payments\Data;

/**
 * Ce que le fournisseur dit d'une transaction, lu chez lui (jamais d'après le navigateur).
 */
final readonly class GatewayStatus
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public string $reference,
        public bool $paid,
        public bool $failed,
        public string $providerStatus,
        public ?int $amountMinor,
        public ?string $currency,
        public ?string $ourReference,
        public array $payload = [],
    ) {}
}
