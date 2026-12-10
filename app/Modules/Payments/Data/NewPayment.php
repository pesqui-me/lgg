<?php

declare(strict_types=1);

namespace App\Modules\Payments\Data;

use App\Support\Money\Money;

/**
 * Demande de paiement faite par un autre module (site public, ventes…).
 */
final readonly class NewPayment
{
    /**
     * @param  array<string, string>  $customer  name, email, phone
     * @param  array<string, mixed>  $metadata
     */
    public function __construct(
        public int $branchId,
        public Money $amount,
        public string $description,
        public string $purpose,
        public ?string $purposeReference = null,
        public ?string $returnUrl = null,
        public array $customer = [],
        public array $metadata = [],
    ) {}
}
