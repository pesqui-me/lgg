<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Listeners;

use App\Modules\Notifications\Actions\ResolveActionItem;
use App\Support\Notifications\ResolvesActionItem;

final readonly class ResolveActionItems
{
    public function __construct(private ResolveActionItem $resolve) {}

    public function handle(ResolvesActionItem $event): void
    {
        $this->resolve->handle($event->resolvedActionKey());
    }
}
