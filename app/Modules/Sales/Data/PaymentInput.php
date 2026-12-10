<?php

declare(strict_types=1);

namespace App\Modules\Sales\Data;

use App\Modules\Sales\Enums\PaymentMethod;

/**
 * Un encaissement saisi à la caisse, en unités mineures.
 */
final readonly class PaymentInput
{
    public function __construct(
        public PaymentMethod $method,
        public int $amountMinor,
        public ?string $reference = null,
    ) {}
}
