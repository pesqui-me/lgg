<?php

declare(strict_types=1);

namespace App\Modules\Finance\Listeners;

use App\Modules\Finance\Actions\PostSalePayment;
use App\Modules\Sales\Events\SalePaymentTaken;

/** Un encaissement à la caisse : la trésorerie le range sur son compte. */
final readonly class RecordSalePayment
{
    public function __construct(private PostSalePayment $post) {}

    public function handle(SalePaymentTaken $event): void
    {
        $this->post->handle($event);
    }
}
