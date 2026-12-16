<?php

declare(strict_types=1);

namespace App\Modules\Finance\Events;

use App\Support\Notifications\ResolvesActionItem;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** Une demande retirée par son auteur : l'élément « à traiter » se ferme, sans prévenir personne. */
final readonly class ApprovalClosed implements ResolvesActionItem, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public string $subject, public string $publicId) {}

    public function resolvedActionKey(): string
    {
        return ApprovalAsked::actionKey($this->subject, $this->publicId);
    }
}
