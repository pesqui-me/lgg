<?php

declare(strict_types=1);

namespace App\Modules\Payments;

use App\Modules\Payments\Actions\StartPayment;
use App\Modules\Payments\Contracts\Payments;
use App\Modules\Payments\Data\NewPayment;
use App\Modules\Payments\Queries\ProviderDirectory;

final readonly class PaymentDesk implements Payments
{
    public function __construct(
        private ProviderDirectory $providers,
        private StartPayment $start,
    ) {}

    public function isAvailable(string $currency): bool
    {
        return $this->providers->usable($currency) !== [];
    }

    public function start(NewPayment $request): string
    {
        return route('payments.checkout', $this->start->handle($request));
    }
}
