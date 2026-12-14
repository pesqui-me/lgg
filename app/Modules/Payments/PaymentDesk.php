<?php

declare(strict_types=1);

namespace App\Modules\Payments;

use App\Modules\Payments\Actions\ForgetPaymentCustomer;
use App\Modules\Payments\Actions\StartPayment;
use App\Modules\Payments\Contracts\Payments;
use App\Modules\Payments\Data\NewPayment;
use App\Modules\Payments\Data\StartedPayment;
use App\Modules\Payments\Queries\ProviderDirectory;

final readonly class PaymentDesk implements Payments
{
    public function __construct(
        private ProviderDirectory $providers,
        private StartPayment $start,
        private ForgetPaymentCustomer $forget,
    ) {}

    public function isAvailable(string $currency): bool
    {
        return $this->providers->usable($currency) !== [];
    }

    public function start(NewPayment $request): StartedPayment
    {
        $payment = $this->start->handle($request);

        return new StartedPayment($payment->public_id, $this->checkoutUrl($payment->public_id));
    }

    public function checkoutUrl(string $publicId): string
    {
        return route('payments.checkout', ['payment' => $publicId]);
    }

    public function forgetCustomer(string $publicId): void
    {
        $this->forget->handle($publicId);
    }
}
