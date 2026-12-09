<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use App\Support\Notifications\ResolvesActionItem;

final readonly class DemoActionResolved implements ResolvesActionItem
{
    public function __construct(public string $actionKey) {}

    public function resolvedActionKey(): string
    {
        return $this->actionKey;
    }
}
