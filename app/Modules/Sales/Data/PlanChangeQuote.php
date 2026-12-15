<?php

declare(strict_types=1);

namespace App\Modules\Sales\Data;

use App\Modules\Entitlements\Data\ChangeableRight;
use App\Support\Money\Money;

/**
 * Ce que vaudrait un changement de formule : l'abonnement remplacé, ce qu'il a coûté, et l'avoir
 * (prix payé ÷ jours achetés × jours restants payés). « refusal » dit pourquoi ce n'est pas
 * possible : une raison de l'abonnement (en pause, commencé aujourd'hui…), un prix inconnu, ou
 * une nouvelle formule qui ne coûte pas plus cher.
 */
final readonly class PlanChangeQuote
{
    public const string UNKNOWN_PRICE = 'unknown_price';

    public const string NOT_HIGHER = 'not_higher';

    public function __construct(
        public ChangeableRight $right,
        public ?Money $paid,
        public Money $credit,
        public ?string $refusal = null,
    ) {}

    public function allowed(): bool
    {
        return $this->refusal === null;
    }
}
