<?php

declare(strict_types=1);

namespace App\Modules\Site\Listeners;

use App\Modules\Clients\Events\ClientErased;
use App\Modules\Site\Actions\ForgetOrderCustomer;

final readonly class ForgetOrdersOnErase
{
    public function __construct(private ForgetOrderCustomer $forget) {}

    public function handle(ClientErased $event): void
    {
        $this->forget->handle($event->personId);
    }
}
