<?php

declare(strict_types=1);

namespace App\Modules\Sales\Queries;

use App\Modules\Entitlements\Contracts\Entitlements;
use App\Modules\Sales\Data\PlanChangeQuote;
use App\Modules\Sales\Models\SalePlanChange;
use App\Support\Money\Money;
use App\Support\Offers\OfferSales;

/**
 * Le changement de formule possible pour ce client, au prix de la nouvelle formule : seulement
 * vers une formule plus chère que ce qu'il a payé, et seulement si l'on sait ce qu'il a payé
 * (au comptoir ou en ligne).
 */
final readonly class PlanChanges
{
    public function __construct(private Entitlements $entitlements, private OfferSales $sales) {}

    public function quote(int $personId, int $branchId, Money $newPrice): ?PlanChangeQuote
    {
        $right = $this->entitlements->changeable($personId, $branchId);
        if ($right === null) {
            return null;
        }
        $paid = $this->sales->paidFor($right->id);
        $currency = $newPrice->currency->code;
        if ($paid === null || $paid->currency->code !== $currency) {
            return new PlanChangeQuote($right, null, Money::of(0, $currency), $right->blocker ?? PlanChangeQuote::UNKNOWN_PRICE);
        }
        $credit = Money::of(SalePlanChange::creditFor($paid->amountMinor, $right->paidDays, $right->creditDays), $currency);
        $refusal = $right->blocker ?? ($newPrice->amountMinor > $paid->amountMinor ? null : PlanChangeQuote::NOT_HIGHER);

        return new PlanChangeQuote($right, $paid, $credit, $refusal);
    }
}
