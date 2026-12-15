<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Events;

use App\Support\Notifications\ResolvesActionItem;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** La demande de pause a sa réponse (ou le client l'a retirée) : plus rien à traiter. */
final readonly class PauseRequestClosed implements ResolvesActionItem, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public string $requestPublicId) {}

    public function resolvedActionKey(): string
    {
        return PauseRequested::actionKey($this->requestPublicId);
    }
}
