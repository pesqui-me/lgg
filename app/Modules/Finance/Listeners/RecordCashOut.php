<?php

declare(strict_types=1);

namespace App\Modules\Finance\Listeners;

use App\Modules\Finance\Actions\PostCashOut;
use App\Modules\Sales\Events\CashOutRecorded;

/** Une sortie de caisse : elle rejoint les dépenses de la salle. */
final readonly class RecordCashOut
{
    public function __construct(private PostCashOut $post) {}

    public function handle(CashOutRecorded $event): void
    {
        $this->post->handle($event);
    }
}
