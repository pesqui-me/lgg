<?php

declare(strict_types=1);

namespace App\Modules\Finance\Listeners;

use App\Modules\Finance\Actions\PostCashHandover;
use App\Modules\Sales\Events\CashHandedOver;

/** Des espèces remises à la fermeture d'une caisse : elles passent « en main » (ou au coffre). */
final readonly class RecordCashHandover
{
    public function __construct(private PostCashHandover $post) {}

    public function handle(CashHandedOver $event): void
    {
        $this->post->handle($event);
    }
}
