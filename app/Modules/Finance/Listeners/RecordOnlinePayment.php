<?php

declare(strict_types=1);

namespace App\Modules\Finance\Listeners;

use App\Modules\Finance\Actions\PostOnlinePayment;
use App\Modules\Payments\Events\PaymentSucceeded;

/** Un paiement en ligne encaissé : la trésorerie le range sur le compte du service. */
final readonly class RecordOnlinePayment
{
    public function __construct(private PostOnlinePayment $post) {}

    public function handle(PaymentSucceeded $event): void
    {
        $this->post->handle($event);
    }
}
