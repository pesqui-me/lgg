<?php

declare(strict_types=1);

namespace App\Modules\Sales\Listeners;

use App\Modules\Sales\Events\TabPaid;
use App\Modules\Sales\Jobs\SendTabMail;
use App\Modules\Sales\Queries\ReceiptSettings;

/** Un règlement d'ardoise encaissé : le client reçoit son ardoise à jour par e-mail, si la salle envoie les reçus. */
final readonly class EmailTabReceipt
{
    public function __construct(private ReceiptSettings $settings) {}

    public function handle(TabPaid $event): void
    {
        if ($this->settings->emailAuto($event->branchId)) {
            SendTabMail::dispatch($event->tabId, SendTabMail::PAID, $event->tabPaymentId);
        }
    }
}
