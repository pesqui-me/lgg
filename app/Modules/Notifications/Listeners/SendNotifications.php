<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Listeners;

use App\Modules\Notifications\Actions\Notify;
use App\Support\Notifications\NotifiableEvent;

final readonly class SendNotifications
{
    public function __construct(private Notify $notify) {}

    public function handle(NotifiableEvent $event): void
    {
        $this->notify->handle($event);
    }
}
