<?php

declare(strict_types=1);

namespace App\Modules\Site\Listeners;

use App\Modules\Payments\Events\PaymentSucceeded;
use App\Modules\Site\Actions\MarkOrderPaid;

final readonly class MarkOrderPaidOnPayment
{
    public function __construct(private MarkOrderPaid $markPaid) {}

    public function handle(PaymentSucceeded $event): void
    {
        if ($event->purpose === 'site_order' && $event->purposeReference !== null) {
            $this->markPaid->handle($event->purposeReference, $event->publicId);
        }
    }
}
