<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Events;

use App\Support\Notifications\ResolvesActionItem;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** La demande de jours offerts a sa réponse (ou elle est retirée) : plus rien à traiter. */
final readonly class GiftRequestClosed implements ResolvesActionItem, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public string $requestPublicId) {}

    public function resolvedActionKey(): string
    {
        return GiftRequested::actionKey($this->requestPublicId);
    }
}
